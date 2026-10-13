<?php
/**
 * api/ai_tools_lib.php - 站点数据工具层（Function Calling，供 AI 客服「小筒」按需调用）
 *
 * 目的（对应优化方案 P0-12）：
 *   把「站点公开内容」封装成若干个**可被模型按需调用**的工具，替代目前
 *   「每次都把整份站点摘要塞进上下文」的做法：
 *     - 省 token：模型只在真正需要时才取数据（问「最近有什么作品」才调工具）；
 *     - 更准确：可取到摘要里没有的细节（某件作品的点赞数、某游戏的月榜）；
 *     - 可观测：每次调用都有名字与耗时，可在前端呈现为「工具胶囊」（P0-18）。
 *
 * ================== 数据边界（新增工具前必读） ==================
 * 本文件与 api/site_digest_lib.php 共用同一条边界：只允许读取「访客不登录、
 * 直接打开页面就能看到」的内容。禁止读取任何用户隐私字段。
 *
 * [允许]
 *   - artworks（status='published'）：id / 标题 / 描述(截断) / 分类 / 标签 / 点赞数 / 评论数 / 作者昵称 / 日期
 *          —— 这些字段 api/get_artworks.php、api/get_artwork.php 均已公开返回
 *   - game_leaderboard（当月）：昵称 / 分数 / 月份 —— api/leaderboard.php 已公开返回
 *   - announcements（is_active=1）：标题 / 正文(截断) / 时间 —— api/announcement.php 已公开返回
 *   - game_mj_rooms（麻将房间）：状态 / 人数 / 上限 / 类型
 *          —— **仅登录用户可查**，且非房间成员只返回聚合字段（不含他人昵称与 uid）
 *
 * [禁止]（与 site_digest_lib.php 完全一致，勿放宽）
 *   - users：email / phone / password / 登录与验证记录
 *   - submissions / comments 正文 / confessions / moods / notifications
 *   - likes / favorites 的用户级明细（仅允许聚合数量）
 *   - game_mj_players 的 uid 列表（除“是否本人”以外的成员身份）
 *   - visit_logs / mail_logs / error_log / feedback / 一切密钥与凭据
 * ==================================================================
 *
 * 安全约定：
 *   1. 所有进入提示词的文本字段先经 site_digest_clean()（= ai_guard_neutralize）中和，
 *      调用方再经 ai_guard_wrap() 作为独立消息投喂（OWASP LLM01：结构化隔离）。
 *   2. 本文件**所有函数绝不抛异常**：工具失败只返回 ok=false + error，由调用方决定
 *      是继续对话还是兜底，绝不能因为一个数据源抖动而中断整个对话流。
 *   3. 结果体积有硬上限（AI_TOOL_MAX_CHARS），超出即截断并置 truncated，防止
 *      单次工具调用把上下文顶爆。
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/site_digest_lib.php'; // 复用公开字段口径与 site_digest_clean()
require_once __DIR__ . '/ai_guard_lib.php';    // ai_guard_neutralize()

/** 单次工具返回的条目默认上限 */
define('AI_TOOL_DEFAULT_ITEMS', 6);
/** 单次工具返回的条目硬上限（模型给再大的 limit 也不越过） */
define('AI_TOOL_MAX_ITEMS', 20);
/** 单条长文本（作品描述 / 公告正文）截断上限（字符） */
define('AI_TOOL_TEXT_LIMIT', 180);
/** 单次工具结果渲染成文本后的上限（字符），超出即截断 */
define('AI_TOOL_MAX_CHARS', 2200);

/**
 * 麻将表名（与 api/mj/config.php 的 TABLE_ROOMS / TABLE_PLAYERS 保持一致）。
 *
 * 这里用「带保护的定义 + 同名同值」而不是 require api/mj/config.php：
 * 后者会在加载时直接发 CORS 头、预检分支 exit，并定义硬编码 JWT_SECRET，
 * 作为被 chatbot 引入的公共库，不应带入这些副作用。
 */
if (!defined('AI_TOOL_TABLE_ROOMS')) {
    define('AI_TOOL_TABLE_ROOMS', 'game_mj_rooms');
}
if (!defined('AI_TOOL_TABLE_PLAYERS')) {
    define('AI_TOOL_TABLE_PLAYERS', 'game_mj_players');
}

/**
 * 榜单允许的游戏 key（与 api/leaderboard.php 的 $ALLOWED_GAMES 同源）。
 * 改动需同步该文件与 frontend 侧游戏常量。
 */
function ai_tools_allowed_games(): array {
    return ['snake', 'tetris', 'minesweeper', 'flappybird', 'spaceshooter',
        'racer', 'fruitcatcher', 'whackamole', 'tictactoe', 'chess',
        'mahjong', '2048', 'bubbles', 'breakout', 'memory', 'puzzle', 'pacman'];
}

/* ------------------------------------------------------------------ */
/* 1. 工具定义（OpenAI 兼容的 function calling schema）                */
/* ------------------------------------------------------------------ */

/**
 * 返回可用的工具定义数组，直接放入上游请求体的 tools 字段。
 *
 * @return array<int, array{type:string, function:array}>
 */
function ai_tools_definitions(): array {
    return [
        [
            'type' => 'function',
            'function' => [
                'name'        => 'search_artworks',
                'description' => '按关键词、分类或标签检索站点已发布的作品，返回标题、分类、标签、作者昵称与点赞评论数。访客询问「有什么作品」「XX 分类下有什么」「XX 标签的作品」时调用。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'keyword'  => ['type' => 'string', 'description' => '关键词，匹配作品标题、分类或标签；留空表示不限'],
                        'category' => ['type' => 'string', 'description' => '限定分类名称，如「插画」；留空表示不限'],
                        'tag'      => ['type' => 'string', 'description' => '限定标签，如「治愈」；留空表示不限'],
                        'limit'    => ['type' => 'integer', 'description' => '返回条数，默认 6，最多 20'],
                    ],
                    'required' => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'get_artwork_detail',
                'description' => '按作品 id 取单件作品的详情（标题、描述、分类、标签、作者昵称、点赞数、评论数、发布日期）。已知作品 id 或访客追问某件作品细节时调用。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => '作品 id（正整数）'],
                    ],
                    'required' => ['id'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'list_rankings',
                'description' => '查看榜单。type=game 取某款游戏的当月分数榜（需同时给 key，如 snake、2048、mahjong）；type=artwork 取作品热度榜（按点赞数）。访客问「排行榜」「谁的分数最高」「哪件作品最受欢迎」时调用。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'type'  => ['type' => 'string', 'description' => '榜单类型', 'enum' => ['game', 'artwork']],
                        'key'   => ['type' => 'string', 'description' => 'type=game 时的游戏 key（snake / tetris / tictactoe / chess / mahjong / 2048 / bubbles 等）'],
                        'month' => ['type' => 'string', 'description' => 'type=game 时的月份，格式 YYYY-MM；留空取当月'],
                        'limit' => ['type' => 'integer', 'description' => '返回条数，默认 6，最多 20'],
                    ],
                    'required' => ['type'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'get_announcements',
                'description' => '获取站点当前生效的公告（标题、正文摘要、发布时间）。访客问「有什么公告」「最近更新了什么」「站点通知」时调用。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => '返回条数，默认 5，最多 20'],
                    ],
                    'required' => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'check_mahjong_room_status',
                'description' => '查询一键麻将某个房间的当前状态（是否在等待、几人、上限几人、房间类型）。需访客已登录。仅返回聚合信息，不返回其他玩家的身份。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'room_id' => ['type' => 'string', 'description' => '房间号，6 位左右的字母数字组合'],
                    ],
                    'required' => ['room_id'],
                ],
            ],
        ],
    ];
}

/** 当前可用工具名清单（用于白名单校验模型返回的 function.name） */
function ai_tools_names(): array {
    return array_map(static fn(array $d): string => (string)$d['function']['name'], ai_tools_definitions());
}

/* ------------------------------------------------------------------ */
/* 2. 调度入口                                                          */
/* ------------------------------------------------------------------ */

/**
 * 执行一次工具调用。
 *
 * 本函数**绝不抛异常**：任何失败都以 ok=false + error 返回，让调用方继续对话。
 *
 * @param string $name 工具名（会做白名单校验）
 * @param array  $args 模型给出的参数（不可信，逐个白名单取值 + 类型钳制）
 * @param array  $ctx  运行上下文，支持 user_id（当前登录用户，用于麻将房间查询）
 * @return array{ok:bool,name:string,args:array,ms:int,count:int,payload:array,error:string,truncated:bool}
 */
function ai_tools_dispatch(string $name, array $args, array $ctx = []): array {
    $t0 = ai_tools_now_ms();

    $result = [
        'ok'        => false,
        'name'      => $name,
        'args'      => [],
        'ms'        => 0,
        'count'     => 0,
        'payload'   => [],
        'error'     => '',
        'truncated' => false,
    ];

    if (!in_array($name, ai_tools_names(), true)) {
        $result['error'] = '未知工具';
        $result['ms'] = ai_tools_now_ms() - $t0;
        return $result;
    }

    try {
        switch ($name) {
            case 'search_artworks':
                $result = ai_tool_search_artworks($args, $result);
                break;
            case 'get_artwork_detail':
                $result = ai_tool_get_artwork_detail($args, $result);
                break;
            case 'list_rankings':
                $result = ai_tool_list_rankings($args, $result);
                break;
            case 'get_announcements':
                $result = ai_tool_get_announcements($args, $result);
                break;
            case 'check_mahjong_room_status':
                $result = ai_tool_check_mahjong_room_status($args, $result, $ctx);
                break;
        }
    } catch (Throwable $e) {
        // 数据源异常（表缺失 / DB 抖动 / 列不存在）一律降级为「本次工具无结果」
        $result['ok']    = false;
        $result['error'] = '工具执行失败';
        $result['payload'] = [];
        error_log('[AI_TOOL] ' . $name . ' 失败: ' . $e->getMessage());
    }

    $result['ms'] = ai_tools_now_ms() - $t0;
    return $result;
}

/**
 * 把工具结果渲染成投喂给模型的文本（紧凑 JSON，已中和、已限长）。
 *
 * 调用方必须再经 ai_guard_wrap() 包裹，并放在**独立消息**中
 * （工具结果含用户投稿内容，属不可信数据）。
 */
function ai_tools_result_text(array $result): string {
    if (empty($result['ok'])) {
        $msg = (string)($result['error'] ?? '');
        $msg = $msg !== '' ? $msg : '本次没有取到数据';
        return '工具 ' . (string)($result['name'] ?? '') . ' 未返回结果：' . $msg;
    }

    $payload = $result['payload'] ?? [];
    $items = $payload['items'] ?? [];

    // 逐条裁剪，直到整体长度可控（先丢尾部条目，再兜底硬截断）
    if (is_array($items) && count($items) > 1) {
        while (count($items) > 1) {
            $probe = $payload;
            $probe['items'] = $items;
            if (mb_strlen((string)json_encode($probe, JSON_UNESCAPED_UNICODE), 'UTF-8') <= AI_TOOL_MAX_CHARS) {
                break;
            }
            array_pop($items);
            $result['truncated'] = true;
        }
        $payload['items'] = $items;
    }

    $text = (string)json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($text === '') {
        $text = '{}';
    }
    if (mb_strlen($text, 'UTF-8') > AI_TOOL_MAX_CHARS) {
        $text = mb_strimwidth($text, 0, AI_TOOL_MAX_CHARS, '…', 'UTF-8');
        $result['truncated'] = true;
    }
    return $text;
}

/**
 * 生成给前端「工具胶囊」用的短标签（P0-18）。
 * 只描述调用了什么、命中多少条，不含被检出的正文内容。
 */
function ai_tools_summary_line(string $name, array $args, array $result): string {
    $ok = !empty($result['ok']);
    $n  = (int)($result['count'] ?? 0);

    $label = match ($name) {
        'search_artworks'          => '检索作品',
        'get_artwork_detail'       => '读取作品 #' . (int)($args['id'] ?? 0),
        'list_rankings'            => '查询榜单',
        'get_announcements'        => '读取公告',
        'check_mahjong_room_status' => '查询麻将房间',
        default                    => '调用工具',
    };

    if (!$ok) {
        return $label . ' · 无结果';
    }
    // 详情/房间类是单条对象，列表类才有条数概念
    if (in_array($name, ['search_artworks', 'get_announcements'], true)) {
        return $label . ' · ' . $n . ' 条';
    }
    if ($name === 'list_rankings') {
        return $label . ' · ' . $n . ' 名';
    }
    return $label . ' · 完成';
}

/**
 * 从工具结果里抽取「回答依据」来源（P0-7 前端溯源）。
 *
 * 只提取**标题级**信息（标题 / 链接 / 一行摘要），不回显工具返回的正文——
 * 与 ai_tools_result_text 的边界一致：来源列表只作可点击索引，不给注入内容展示位。
 * 返回结构对齐前端 AiSourceList 的 { kind, title, href, snippet }。
 *
 * 仅对「内容型」工具有意义：search_artworks / get_artwork_detail（作品）、
 * get_announcements（公告）；榜单、房间状态等不产出来源。
 *
 * @return list<array{kind:string,title:string,href:string,snippet:string}>
 */
function ai_tool_sources(string $name, array $result): array {
    if (empty($result['ok'])) return [];
    $p = $result['payload'] ?? null;
    if (!is_array($p)) return [];

    $out = [];

    if ($name === 'search_artworks' || $name === 'get_artwork_detail') {
        // search_artworks → payload.items[]；get_artwork_detail → payload.item（单件）
        if (isset($p['items']) && is_array($p['items'])) {
            $items = $p['items'];
        } elseif (isset($p['item']) && is_array($p['item'])) {
            $items = [$p['item']];
        } else {
            $items = [];
        }
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $title = ai_tool_clean((string)($it['title'] ?? ''), 40);
            if ($title === '') continue;
            $id   = (int)($it['id'] ?? 0);
            $bits = [];
            if (!empty($it['category'])) $bits[] = (string)$it['category'];
            $tags = is_array($it['tags'] ?? null) ? array_map('strval', $it['tags']) : [];
            if ($tags !== []) $bits[] = implode('·', array_slice($tags, 0, 3));
            $out[] = [
                'kind'    => 'artwork',
                'title'   => $title,
                'href'    => $id > 0 ? '/artwork/' . $id : '',
                'snippet' => implode(' · ', $bits),
            ];
        }
    } elseif ($name === 'get_announcements') {
        $items = is_array($p['items'] ?? null) ? $p['items'] : [];
        foreach (array_slice($items, 0, 3) as $it) {
            if (!is_array($it)) continue;
            $title = ai_tool_clean((string)($it['title'] ?? ''), 40);
            if ($title === '') continue;
            // 公告无独立路由（首页弹层展示），故不给 href，仅作标题索引
            $out[] = [
                'kind'    => 'announcement',
                'title'   => $title,
                'href'    => '',
                'snippet' => ai_tool_clean((string)($it['date'] ?? ''), 12),
            ];
        }
    }

    return $out;
}

/**
 * P1-11 生成式 UI：把工具结果转成**结构化 UI 块**（而不是只回一段文字）。
 *
 * 与 ai_tool_sources() 的分工：
 *   - sources：标题级「依据」索引，供 P0-7 溯源展示；
 *   - ui_blocks：可供前端**渲染成卡片 / 列表**的数据（作品卡片、热度榜、公告列表）。
 *
 * 安全边界：只透出**已公开**的标题级字段（标题 / 分类 / 标签 / 热度 / 站内链接），
 * 不含正文、邮箱、用户信息；每块限量，避免客服弹窗里堆成一片。
 * 前端只按 type 白名单渲染，未知 type 一律忽略（老前端遇新块不崩）。
 */
function ai_tool_ui_blocks(string $name, array $result): array {
    if (empty($result['ok'])) return [];
    $p = $result['payload'] ?? null;
    if (!is_array($p)) return [];

    // 作品卡片：search_artworks → payload.items[]；get_artwork_detail → payload.item（单件）
    if ($name === 'search_artworks' || $name === 'get_artwork_detail') {
        if (isset($p['items']) && is_array($p['items'])) {
            $raw = $p['items'];
        } elseif (isset($p['item']) && is_array($p['item'])) {
            $raw = [$p['item']];
        } else {
            $raw = [];
        }
        $items = [];
        foreach ($raw as $it) {
            if (!is_array($it)) continue;
            $title = ai_tool_clean((string)($it['title'] ?? ''), 40);
            if ($title === '') continue;
            $id   = (int)($it['id'] ?? 0);
            $tags = is_array($it['tags'] ?? null) ? array_map('strval', $it['tags']) : [];
            $items[] = [
                'id'       => $id,
                'title'    => $title,
                'category' => ai_tool_clean((string)($it['category'] ?? ''), 16),
                'tags'     => array_slice($tags, 0, 3),
                'likes'    => (int)($it['likes'] ?? 0),
                'url'      => $id > 0 ? '/artwork/' . $id : '',
            ];
            if (count($items) >= 6) break;
        }
        return $items === [] ? [] : [['type' => 'artwork_cards', 'title' => '相关作品', 'items' => $items]];
    }

    // 热度排行
    if ($name === 'list_rankings') {
        $raw = is_array($p['items'] ?? null) ? $p['items'] : [];
        $items = [];
        foreach ($raw as $it) {
            if (!is_array($it)) continue;
            $title = ai_tool_clean((string)($it['title'] ?? ''), 40);
            if ($title === '') continue;
            $id = (int)($it['id'] ?? 0);
            $items[] = [
                'rank'  => (int)($it['rank'] ?? (count($items) + 1)),
                'title' => $title,
                'likes' => (int)($it['likes'] ?? 0),
                'url'   => $id > 0 ? '/artwork/' . $id : '',
            ];
            if (count($items) >= 6) break;
        }
        return $items === [] ? [] : [['type' => 'ranking_list', 'title' => '热度排行', 'items' => $items]];
    }

    // 公告列表（公告无独立路由，只给标题与日期）
    if ($name === 'get_announcements') {
        $raw = is_array($p['items'] ?? null) ? $p['items'] : [];
        $items = [];
        foreach ($raw as $it) {
            if (!is_array($it)) continue;
            $title = ai_tool_clean((string)($it['title'] ?? ''), 40);
            if ($title === '') continue;
            $items[] = [
                'title' => $title,
                'date'  => ai_tool_clean((string)($it['date'] ?? ''), 12),
            ];
            if (count($items) >= 5) break;
        }
        return $items === [] ? [] : [['type' => 'announcement_list', 'title' => '站点公告', 'items' => $items]];
    }

    return [];
}

/** 毫秒时间戳（本文件不依赖 ai_usage_lib，避免工具层被度量模块耦合） */
function ai_tools_now_ms(): int {
    return (int)round(microtime(true) * 1000);
}

/**
 * 取站点摘要里的作品清单。
 *
 * ⚠️ 形状兼容（本函数存在的唯一原因）：
 *   site_digest_build() 把作品列表**直接**放在 $digest['artworks']（是一个列表），
 *   而 site_digest_artworks() 的原始返回值是 ['items'=>[], 'stats'=>[]]。
 *   此前的实现只认 ['items']，于是 $digest['artworks']['items'] 恒为 null，
 *   检索工具**永远返回 0 条**（静默失效：不报错，只是没结果）。
 *   这里同时兼容两种形状，避免再次踩到同一坑。
 */
function ai_tools_digest_artworks(array $digest): array {
    $a = $digest['artworks'] ?? null;
    if (!is_array($a)) return [];
    if (isset($a['items']) && is_array($a['items'])) return $a['items'];
    return $a;
}

/* ------------------------------------------------------------------ */
/* 3. 参数钳制小工具                                                    */
/* ------------------------------------------------------------------ */

/** 取字符串参数并做长度裁剪（模型给的参数不可信） */
function ai_tool_arg_str(array $args, string $key, int $maxChars = 60): string {
    $v = $args[$key] ?? '';
    if (!is_scalar($v)) return '';
    return trim(mb_strimwidth((string)$v, 0, $maxChars, '', 'UTF-8'));
}

/** 取整数参数并钳制到区间 */
function ai_tool_arg_int(array $args, string $key, int $default, int $min, int $max): int {
    $v = $args[$key] ?? null;
    if (!is_numeric($v)) return $default;
    return max($min, min($max, (int)$v));
}

/** 文本字段统一中和 + 截断（所有进提示词的文本都要过这一道） */
function ai_tool_clean(string $text, int $maxChars = 0): string {
    return site_digest_clean($text, $maxChars);
}

/* ------------------------------------------------------------------ */
/* 4. 各工具实现                                                        */
/* ------------------------------------------------------------------ */

/**
 * search_artworks —— 复用 site_digest() 的公开作品清单（含 300s 缓存）做筛选。
 *
 * 为什么不再写一条 SQL：site_digest_artworks() 已经固定了「只取 status='published'
 * 的公开字段」这一口径，并处理了老库缺列（tags / author_id）的降级。
 * 复用它可以保证工具层与摘要层的隐私边界永远一致，不会出现「一处收窄、一处放宽」。
 */
function ai_tool_search_artworks(array $args, array $result): array {
    $result['args'] = [
        'keyword'  => ai_tool_arg_str($args, 'keyword', 40),
        'category' => ai_tool_arg_str($args, 'category', 20),
        'tag'      => ai_tool_arg_str($args, 'tag', 20),
        'limit'    => ai_tool_arg_int($args, 'limit', AI_TOOL_DEFAULT_ITEMS, 1, AI_TOOL_MAX_ITEMS),
    ];
    $limit = $result['args']['limit'];

    $digest = site_digest();
    $items  = ai_tools_digest_artworks($digest);

    $kw  = mb_strtolower($result['args']['keyword']);
    $cat = $result['args']['category'];
    $tag = $result['args']['tag'];

    $matched = [];
    foreach ($items as $it) {
        $title = (string)($it['title'] ?? '');
        $icat  = (string)($it['category'] ?? '');
        $itags = is_array($it['tags'] ?? null) ? $it['tags'] : [];

        if ($cat !== '' && mb_strtolower($icat) !== mb_strtolower($cat)) continue;
        if ($tag !== '' && !in_array($tag, array_map('strval', $itags), true)) continue;
        if ($kw !== '') {
            $hay = mb_strtolower($title . ' ' . $icat . ' ' . implode(' ', array_map('strval', $itags)));
            if (mb_strpos($hay, $kw) === false) continue;
        }
        $matched[] = $it;
    }

    $out = [];
    foreach (array_slice($matched, 0, $limit) as $it) {
        $out[] = [
            'id'       => (int)($it['id'] ?? 0),
            'title'    => ai_tool_clean((string)($it['title'] ?? ''), 80),
            'category' => ai_tool_clean((string)($it['category'] ?? ''), 20),
            'tags'     => array_map(static fn($t) => ai_tool_clean((string)$t, 16), array_slice((array)($it['tags'] ?? []), 0, 6)),
            'author'   => ai_tool_clean((string)($it['author'] ?? ''), 24),
            'likes'    => (int)($it['likes'] ?? 0),
            'comments' => (int)($it['comments'] ?? 0),
            'date'     => (string)($it['date'] ?? ''),
        ];
    }

    $total = count($matched);
    $cap   = is_array($digest['stats']['artwork_total'] ?? null) ? (int)$digest['stats']['artwork_total'] : count($items);

    $result['ok']      = true;
    $result['count']   = count($out);
    $result['payload'] = [
        'tool'      => 'search_artworks',
        'matched'   => $total,          // 命中的总条数
        'shown'     => count($out),     // 本次返回条数
        'site_total' => $cap,           // 站点已发布作品总数
        'items'     => $out,
    ];
    if ($total === 0) {
        $result['payload']['note'] = '没有匹配的作品，可换关键词或去掉筛选条件';
    }
    return $result;
}

/**
 * get_artwork_detail —— 单件作品详情。
 *
 * 直接查库（而不是从摘要里找）：摘要只保留前 200 条作品，且不含描述。
 * 字段口径与 api/get_artwork.php 的公开分支一致（仅 status='published'）。
 */
function ai_tool_get_artwork_detail(array $args, array $result): array {
    $id = ai_tool_arg_int($args, 'id', 0, 0, PHP_INT_MAX);
    $result['args'] = ['id' => $id];
    if ($id <= 0) {
        $result['error'] = '作品 id 无效';
        return $result;
    }

    $pdo = db();
    $row = null;
    try {
        $stmt = $pdo->prepare(
            'SELECT a.id, a.title, a.description, a.category, a.tags, a.created_at, u.nickname AS author_name
             FROM artworks a
             LEFT JOIN users u ON u.id = a.author_id
             WHERE a.id = ? AND a.status = \'published\''
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        // 老库无 tags / author_id 列：退回最小字段集
        $stmt = $pdo->prepare("SELECT id, title, description, category, created_at FROM artworks WHERE id = ? AND status = 'published'");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$row) {
        $result['ok']      = true;
        $result['count']   = 0;
        $result['payload'] = ['tool' => 'get_artwork_detail', 'id' => $id, 'note' => '作品不存在或未发布'];
        return $result;
    }

    // 聚合数量（不含任何用户级明细）
    $likes = 0;
    $cmts  = 0;
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM likes WHERE target_type = 'artwork' AND target_id = ?");
        $stmt->execute([(string)$id]);
        $likes = (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM comments WHERE artwork_id = ?');
        $stmt->execute([$id]);
        $cmts = (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        // 计数表缺失时保持 0，不影响详情主体
    }

    $tags = [];
    if (!empty($row['tags'])) {
        $decoded = json_decode((string)$row['tags'], true);
        if (is_array($decoded)) {
            $tags = array_slice(array_values(array_filter(array_map('strval', $decoded))), 0, 8);
        }
    }

    $result['ok']    = true;
    $result['count'] = 1;
    $result['payload'] = [
        'tool' => 'get_artwork_detail',
        'item' => [
            'id'       => (int)$row['id'],
            'title'    => ai_tool_clean((string)$row['title'], 80),
            'desc'     => ai_tool_clean((string)($row['description'] ?? ''), AI_TOOL_TEXT_LIMIT),
            'category' => ai_tool_clean((string)($row['category'] ?? ''), 20),
            'tags'     => array_map(static fn($t) => ai_tool_clean((string)$t, 16), $tags),
            'author'   => ai_tool_clean((string)($row['author_name'] ?? ''), 24),
            'likes'    => $likes,
            'comments' => $cmts,
            'date'     => substr((string)($row['created_at'] ?? ''), 0, 10),
        ],
    ];
    return $result;
}

/**
 * list_rankings —— 榜单。
 *   type=game   ：game_leaderboard 当月（或指定月）分数榜，字段与 api/leaderboard.php 一致
 *   type=artwork：作品热度榜（按点赞数，取自公开作品清单）
 */
function ai_tool_list_rankings(array $args, array $result): array {
    $type  = ai_tool_arg_str($args, 'type', 16);
    $key   = ai_tool_arg_str($args, 'key', 24);
    $month = ai_tool_arg_str($args, 'month', 7);
    $limit = ai_tool_arg_int($args, 'limit', AI_TOOL_DEFAULT_ITEMS, 1, AI_TOOL_MAX_ITEMS);
    $result['args'] = ['type' => $type, 'key' => $key, 'month' => $month, 'limit' => $limit];

    if ($type === 'artwork') {
        $digest = site_digest();
        $items  = ai_tools_digest_artworks($digest);
        usort($items, static fn($a, $b) => (int)($b['likes'] ?? 0) <=> (int)($a['likes'] ?? 0));

        $out = [];
        $rank = 1;
        foreach (array_slice($items, 0, $limit) as $it) {
            $out[] = [
                'rank'  => $rank++,
                'id'    => (int)($it['id'] ?? 0),
                'title' => ai_tool_clean((string)($it['title'] ?? ''), 60),
                'likes' => (int)($it['likes'] ?? 0),
            ];
        }
        $result['ok']    = true;
        $result['count'] = count($out);
        $result['payload'] = [
            'tool'  => 'list_rankings',
            'type'  => 'artwork',
            'label' => '作品热度榜（按点赞数）',
            'items' => $out,
        ];
        return $result;
    }

    if ($type !== 'game') {
        $result['error'] = 'type 只能是 game 或 artwork';
        return $result;
    }

    if ($key === '' || !in_array($key, ai_tools_allowed_games(), true)) {
        $result['ok']    = true;
        $result['count'] = 0;
        $result['payload'] = [
            'tool'      => 'list_rankings',
            'type'      => 'game',
            'note'      => '请指定有效的游戏 key',
            'games'     => ai_tools_allowed_games(),
        ];
        return $result;
    }

    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT COALESCE(u.nickname, lb.username) AS name, lb.score
         FROM game_leaderboard lb
         LEFT JOIN users u ON u.id = lb.user_id
         WHERE lb.game = ? AND lb.month_key = ?
         ORDER BY lb.score DESC
         LIMIT ' . (int)$limit
    );
    $stmt->execute([$key, $month]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $out = [];
    $rank = 1;
    foreach ($rows as $r) {
        $out[] = [
            'rank'  => $rank++,
            'name'  => ai_tool_clean((string)($r['name'] ?? ''), 24),
            'score' => (int)($r['score'] ?? 0),
        ];
    }

    $result['ok']    = true;
    $result['count'] = count($out);
    $result['payload'] = [
        'tool'  => 'list_rankings',
        'type'  => 'game',
        'game'  => $key,
        'month' => $month,
        'items' => $out,
    ];
    if (!$out) {
        $result['payload']['note'] = '该游戏本月还没有上榜记录';
    }
    return $result;
}

/**
 * get_announcements —— 生效公告（标题 + 正文摘要 + 时间）。
 * 正文截断到 AI_TOOL_TEXT_LIMIT，避免长公告挤占上下文。
 */
function ai_tool_get_announcements(array $args, array $result): array {
    $limit = ai_tool_arg_int($args, 'limit', 5, 1, AI_TOOL_MAX_ITEMS);
    $result['args'] = ['limit' => $limit];

    $pdo = db();
    $stmt = $pdo->prepare('SELECT title, content, created_at FROM announcements WHERE is_active = 1 ORDER BY created_at DESC LIMIT ' . (int)$limit);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'title'   => ai_tool_clean((string)($r['title'] ?? ''), 80),
            'content' => ai_tool_clean((string)($r['content'] ?? ''), AI_TOOL_TEXT_LIMIT),
            'date'    => substr((string)($r['created_at'] ?? ''), 0, 10),
        ];
    }

    $result['ok']    = true;
    $result['count'] = count($out);
    $result['payload'] = ['tool' => 'get_announcements', 'items' => $out];
    if (!$out) {
        $result['payload']['note'] = '当前没有生效中的公告';
    }
    return $result;
}

/**
 * check_mahjong_room_status —— 麻将房间状态（需登录）。
 *
 * 隐私边界（本工具最敏感）：
 *   - 未登录 → 直接拒绝（房间信息仅对已登录访客开放）；
 *   - 已登录但**不是房间成员** → 只返回聚合字段（状态 / 人数 / 上限 / 类型），
 *     不返回任何其他玩家昵称、uid、房主 uid；
 *   - 是房间成员 → 额外返回是否本人为房主与当前人数（成员在大厅/房间内本就看得到）。
 */
function ai_tool_check_mahjong_room_status(array $args, array $result, array $ctx = []): array {
    $roomId = ai_tool_arg_str($args, 'room_id', 12);
    $result['args'] = ['room_id' => $roomId];

    $uid = (int)($ctx['user_id'] ?? 0);
    if ($uid <= 0) {
        $result['error'] = '查询房间状态需要先登录';
        return $result;
    }
    if (!preg_match('/^[A-Za-z0-9]{4,12}$/', $roomId)) {
        $result['error'] = '房间号格式不正确';
        return $result;
    }

    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, game_type, status, room_type, owner_uid, player_count, max_players FROM ' . AI_TOOL_TABLE_ROOMS . ' WHERE id = ?');
    $stmt->execute([$roomId]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$room) {
        $result['ok']    = true;
        $result['count'] = 0;
        $result['payload'] = ['tool' => 'check_mahjong_room_status', 'room_id' => $roomId, 'note' => '房间不存在或已结束'];
        return $result;
    }

    $isMember = false;
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM ' . AI_TOOL_TABLE_PLAYERS . ' WHERE room_id = ? AND uid = ? LIMIT 1');
        $stmt->execute([$roomId, $uid]);
        $isMember = (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        // 成员表异常时按「非成员」处理（更保守的一侧）
    }

    $statusMap = ['waiting' => '等待中', 'playing' => '游戏中', 'finished' => '已结束'];
    $status = (string)($room['status'] ?? '');

    $item = [
        'room_id'      => (string)$room['id'],
        'status'       => $statusMap[$status] ?? $status,
        'player_count' => (int)($room['player_count'] ?? 0),
        'max_players'  => (int)($room['max_players'] ?? 0),
        'room_type'    => (string)($room['room_type'] ?? ''),
        'is_member'    => $isMember,
    ];
    if ($isMember) {
        $item['is_owner'] = ((int)($room['owner_uid'] ?? 0) === $uid);
    }

    $result['ok']    = true;
    $result['count'] = 1;
    $result['payload'] = ['tool' => 'check_mahjong_room_status', 'item' => $item];
    return $result;
}
