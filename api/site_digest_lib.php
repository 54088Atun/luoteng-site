<?php
/**
 * api/site_digest_lib.php - 站点公开内容摘要库（供 AI 客服「小筒」等消费）
 *
 * 目的：把站点「已公开」的内容汇总成一段紧凑文本，供 AI 客服回答
 *       「最近有什么作品」「XX 分类下有什么」「有什么小游戏」这类动态问题，
 *       而不必把站内知识写死在 prompt 里（内容更新后无需改代码）。
 *
 * 安全约定（与 ai_guard_lib.php 配合，OWASP LLM01）：
 *   - 渲染出的字段均先经 site_digest_clean() 中和注入特征；
 *   - 调用方必须用 ai_guard_wrap() 包裹，并放在独立消息中，
 *     不得直接拼进 system prompt（这些字段含用户可控文本）。
 *
 * ================== 数据边界（新增数据源前必读） ==================
 * 只允许读取「访客未登录、直接打开页面就能看到」的内容：
 *   [允许] artworks（status='published'）：标题 / 分类 / 标签 / 点赞数 / 评论数 / 作者昵称
 *          —— 作者昵称、点赞与评论数已由 api/get_artworks.php 公开返回，属既有公开信息
 *   [允许] extra_pages（is_active=1）：名称 / 描述 / 链接类型 / key
 *   [允许] banners.json 启用项：标题 / 副标题 / 描述
 *   [允许] changelog、announcements（is_active=1）：标题 / 版本号 / 时间
 *   [允许] nav_items.json 启用项：名称 / 路径
 *   [允许] 分类与标签词表（artwork_categories.json / artwork_tags.json）
 *   [允许] 站点配置中的展示信息：站名、域名、备案号、QQ 群
 *   [允许] 小游戏清单（与 frontend/src/constants/games.js 同源，静态维护）
 *
 * 明确禁止读取（用户隐私 / 非公开内容）：
 *   [禁止] users：email / phone / password / 登录与验证记录等一切非公开字段
 *          （本文件仅取 nickname，且仅因其已在作品列表公开出现）
 *   [禁止] submissions：投稿 payload（含未过审内容、草稿、回收站内容）
 *   [禁止] comments：正文与评论者身份（仅允许取聚合数量）
 *   [禁止] likes / favorites：用户级明细（仅允许取聚合数量）
 *   [禁止] notifications：站内消息（含接收人与内容）
 *   [禁止] confessions / moods：用户 UGC 正文（含匿名投稿标识）
 *   [禁止] visit_logs / mail_logs / error_log / feedback：日志与反馈
 *   [禁止] config/db_config.php、api/ai-keys.local.php 等一切密钥与凭据
 * ==================================================================
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ai_guard_lib.php'; // 提示注入防护：内容字段中和 + 数据块包裹

/**
 * 摘要文本中的内容字段清洗。
 *
 * 进入提示词的字段里，作品标题/标签/作者昵称、小页面名称与描述、以及标签池中
 * 由用户实际使用产生的标签，都可能由投稿用户撰写（虽经审核，但注入语句通常
 * 不属于敏感词，可以顺利通过）。因此统一做一次注入中和，再交给 chatbot.php 包裹。
 *
 * 说明：管理端编写的字段（站点配置、导航、公告等）也会过一遍，属防御纵深；
 * 代价极小（仅替换少数指令型短语），换来的是「任何进入提示词的内容库文本都已被处理」。
 */
function site_digest_clean(string $text, int $maxChars = 0): string {
    return ai_guard_neutralize($text, $maxChars);
}

/**
 * 摘要缓存有效期（秒）。
 * 作品 / 分类标签 / 投稿审核等主要变更路径会通过 cache_delete_prefix('artworks:')
 * 即时失效（见 config.php），此 TTL 只兜底其余低频繁变更源（小页面 / 轮播 / 公告 / 更新日志）。
 */
define('SITE_DIGEST_TTL', 300);

/** 注入 prompt 的摘要文本上限（字符），防止 prompt 无限膨胀 */
define('SITE_DIGEST_MAX_CHARS', 4000);

/** 摘要中列出的作品条数上限（按热度优先，再按时间补足） */
define('SITE_DIGEST_MAX_ARTWORKS', 40);

/**
 * 摘要缓存文件路径。
 *
 * 命名空间带上 DB_NAME：测试站与生产站可能部署在同一台服务器，
 * 若共用同一个临时目录，会互相读到对方的内容摘要。
 */
function site_digest_cache_file(): string {
    $ns = defined('DB_NAME') ? DB_NAME : 'default';
    return sys_get_temp_dir() . '/site_digest_' . md5($ns) . '.json';
}

/**
 * 取站点内容摘要（带缓存）。
 *
 * @param bool $force true 时跳过缓存重建（后台预览 / 排查用）
 * @return array{generated_at:string, site:array, status:array, nav:array, taxonomy:array,
 *               stats:array, artworks:array, extras:array, banners:array,
 *               changelog:array, announcements:array, games:array, errors:array}
 */
function site_digest(bool $force = false): array {
    $file = site_digest_cache_file();
    if (!$force && is_file($file)) {
        $raw = @file_get_contents($file);
        $cached = json_decode((string)$raw, true);
        if (is_array($cached) && isset($cached['generated_at'], $cached['_ts'])
            && (time() - (int)$cached['_ts']) < SITE_DIGEST_TTL) {
            unset($cached['_ts']);
            return $cached;
        }
    }

    $digest = site_digest_build();
    // 构建失败（如 DB 不可用）时不写缓存，避免把空摘要固化 10 分钟
    if (empty($digest['errors'])) {
        $toSave = $digest;
        $toSave['_ts'] = time();
        @file_put_contents($file, json_encode($toSave, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    return $digest;
}

/**
 * 构建站点内容摘要（每次都真实读取，不含缓存逻辑）。
 *
 * 设计原则：**任何单个数据源失败都不影响整体**——统一 try/catch 收集到 errors，
 * 保证 AI 客服在部分表缺失／DB 抖动时仍能正常工作（只是知识少一块）。
 */
function site_digest_build(): array {
    $errors = [];
    $digest = [
        'generated_at'  => date('Y-m-d H:i:s'),
        'site'          => site_digest_site(),
        'status'        => site_digest_status(),
        'nav'           => site_digest_nav(),
        'taxonomy'      => [],
        'stats'         => [],
        'artworks'      => [],
        'extras'        => [],
        'banners'       => [],
        'changelog'     => [],
        'announcements' => [],
        'games'         => site_digest_games(),
        'errors'        => [],
    ];

    // ---- 需要数据库的部分：逐块独立容错 ----
    $pdo = null;
    try {
        $pdo = db();
    } catch (Throwable $e) {
        $errors[] = 'db: ' . $e->getMessage();
    }

    // 分类与标签词表（文件，不依赖 DB）
    try {
        $digest['taxonomy'] = site_digest_taxonomy($pdo);
    } catch (Throwable $e) {
        $errors[] = 'taxonomy: ' . $e->getMessage();
    }

    // 作品清单与统计
    try {
        $works = site_digest_artworks($pdo);
        $digest['artworks'] = $works['items'];
        $digest['stats']    = $works['stats'];
    } catch (Throwable $e) {
        $errors[] = 'artworks: ' . $e->getMessage();
    }

    // 小页面卡片
    try {
        $digest['extras'] = site_digest_extras($pdo);
    } catch (Throwable $e) {
        $errors[] = 'extras: ' . $e->getMessage();
    }

    // 轮播
    try {
        $digest['banners'] = site_digest_banners();
    } catch (Throwable $e) {
        $errors[] = 'banners: ' . $e->getMessage();
    }

    // 更新日志 / 公告
    try {
        $digest['changelog'] = site_digest_table_titles($pdo, 'changelog', 'version', 10);
    } catch (Throwable $e) {
        $errors[] = 'changelog: ' . $e->getMessage();
    }
    try {
        $digest['announcements'] = site_digest_announcements($pdo);
    } catch (Throwable $e) {
        $errors[] = 'announcements: ' . $e->getMessage();
    }

    $digest['errors'] = $errors;
    return $digest;
}

/* ------------------------------------------------------------------ */
/* 各数据源                                                            */
/* ------------------------------------------------------------------ */

/** 站点展示信息（来自 config/site_config.php + site_settings.json 覆盖） */
function site_digest_site(): array {
    $cfg = [];
    $cfgFile = __DIR__ . '/../config/site_config.php';
    if (is_file($cfgFile)) {
        $loaded = require $cfgFile;
        if (is_array($loaded)) $cfg = $loaded;
    }
    // 后台「站点配置」的运行时覆盖（仅取展示字段，忽略其余）
    $settingsFile = __DIR__ . '/../site_settings.json';
    if (is_file($settingsFile)) {
        $s = json_decode((string)@file_get_contents($settingsFile), true);
        if (is_array($s)) {
            foreach (['site_name', 'sub_title', 'domain', 'icp', 'beian_text', 'owner'] as $k) {
                if (!empty($s[$k]) && is_string($s[$k])) $cfg[$k] = $s[$k];
            }
            if (!empty($s['contact_email']) && is_string($s['contact_email'])) {
                $cfg['contact_email'] = $s['contact_email'];
            }
            if (!empty($s['contact_qq_group']) && is_string($s['contact_qq_group'])) {
                $cfg['contact_qq_group'] = $s['contact_qq_group'];
            }
        }
    }
    return [
        'site_name'     => (string)($cfg['site_name'] ?? '陆筒工作室'),
        'sub_title'     => (string)($cfg['sub_title'] ?? ''),
        'domain'        => (string)($cfg['domain'] ?? ''),
        'owner'         => (string)($cfg['owner'] ?? ''),
        'icp'           => (string)($cfg['icp'] ?? ''),
        'beian_text'    => (string)($cfg['beian_text'] ?? ''),
        'contact_qq'    => (string)($cfg['contact_qq_group'] ?? ($cfg['contact']['qq_group'] ?? '')),
        'contact_email' => (string)($cfg['contact_email'] ?? ''),
    ];
}

/** 站点开闭状态（闭站公告属公开信息：访客打开首页即可看到） */
function site_digest_status(): array {
    $out = ['closed' => false, 'announcement' => '', 'resume_at' => null];
    $flagFile = __DIR__ . '/../site_closed.json';
    if (is_file($flagFile)) {
        $flag = json_decode((string)@file_get_contents($flagFile), true);
        if (is_array($flag)) {
            $out['closed']       = !empty($flag['closed']);
            $out['announcement'] = (string)($flag['announcement'] ?? '');
            $out['resume_at']    = $flag['resume_at'] ?? null;
        }
    }
    return $out;
}

/** 前台导航项（启用项） */
function site_digest_nav(): array {
    $fallback = [
        ['label' => '首页', 'path' => '/'],
        ['label' => '作品集', 'path' => '/gallery'],
        ['label' => '小小众页面', 'path' => '/extras'],
        ['label' => '联系我们', 'path' => '/contact'],
    ];
    $file = __DIR__ . '/../nav_items.json';
    if (!is_file($file)) return $fallback;
    $items = json_decode((string)@file_get_contents($file), true);
    if (!is_array($items) || $items === []) return $fallback;
    usort($items, fn($a, $b) => (int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0));
    $out = [];
    foreach ($items as $it) {
        if (empty($it['enabled'])) continue;
        $label = trim((string)($it['label'] ?? ''));
        if ($label === '') continue;
        $out[] = [
            'label' => $label,
            'path'  => (string)($it['path'] ?? ''),
            'url'   => (string)($it['url'] ?? ''),
        ];
    }
    return $out !== [] ? $out : $fallback;
}

/** 分类与标签词表（与 api/artwork_taxonomy.php 同口径） */
function site_digest_taxonomy(?PDO $pdo): array {
    $categories = [];
    $categoriesFile = __DIR__ . '/../artwork_categories.json';
    if (is_file($categoriesFile)) {
        $data = json_decode((string)@file_get_contents($categoriesFile), true);
        if (is_array($data)) {
            foreach ($data as $cat) {
                $name = is_array($cat) ? (string)($cat['name'] ?? '') : (string)$cat;
                $name = trim($name);
                if ($name !== '') $categories[] = $name;
            }
        }
    }
    $categories = array_values(array_unique($categories));
    if ($categories === []) $categories = ['插画', '设计', '漫画', '其他'];

    // 标签：规范池 ∪ 作品实际使用，按使用次数取前 30
    $counts = [];
    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->query("SELECT tags FROM artworks WHERE status = 'published' AND tags IS NOT NULL AND tags != ''");
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $raw) {
                $arr = json_decode((string)$raw, true);
                if (!is_array($arr)) continue;
                foreach ($arr as $t) {
                    $t = trim((string)$t);
                    if ($t !== '') $counts[$t] = ($counts[$t] ?? 0) + 1;
                }
            }
        } catch (Throwable $e) {
            // tags 列可能尚不存在，静默降级为仅规范池
        }
    }
    $pool = [];
    $tagsFile = __DIR__ . '/../artwork_tags.json';
    if (is_file($tagsFile)) {
        $raw = json_decode((string)@file_get_contents($tagsFile), true);
        if (is_array($raw)) {
            foreach ($raw as $item) {
                $name = trim((string)(is_array($item) ? ($item['name'] ?? '') : $item));
                if ($name !== '' && !in_array($name, $pool, true)) $pool[] = $name;
            }
        }
    }
    $tagList = [];
    foreach ($pool as $name) {
        $tagList[$name] = (int)($counts[$name] ?? 0);
    }
    foreach ($counts as $name => $c) {
        if (!isset($tagList[$name])) $tagList[$name] = (int)$c;
    }
    arsort($tagList);

    return [
        'categories' => $categories,
        'tags'       => array_slice(array_keys($tagList), 0, 30),
    ];
}

/**
 * 已发布作品清单 + 统计。
 * 只取公开字段；作者仅取 nickname（已在画廊公开显示）。
 */
function site_digest_artworks(?PDO $pdo): array {
    if (!$pdo instanceof PDO) {
        return ['items' => [], 'stats' => []];
    }
    $likesSub = "SELECT COUNT(*) FROM likes lk WHERE lk.target_type = 'artwork' AND lk.target_id = a.id";
    $cmtsSub  = "SELECT COUNT(*) FROM comments cm WHERE cm.artwork_id = a.id";
    $sql = "SELECT a.id, a.title, a.category, a.tags, a.created_at, u.nickname AS author_name,
                   ($likesSub) AS like_count,
                   ($cmtsSub)  AS comment_count
            FROM artworks a
            LEFT JOIN users u ON u.id = a.author_id
            WHERE a.status = 'published'
            ORDER BY a.sort_order ASC, a.created_at DESC
            LIMIT 200";
    try {
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // 老库无 tags / author_id 列：退回最小字段集
        $rows = $pdo->query("SELECT id, title, category, created_at FROM artworks WHERE status = 'published' ORDER BY created_at DESC LIMIT 200")
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    $items = [];
    $byCategory = [];
    $authorCount = 0;
    foreach ($rows as $r) {
        $tags = [];
        if (!empty($r['tags'])) {
            $decoded = json_decode((string)$r['tags'], true);
            if (is_array($decoded)) {
                $tags = array_values(array_filter(array_map('strval', $decoded)));
            }
        }
        $cat = trim((string)($r['category'] ?? ''));
        if ($cat !== '') $byCategory[$cat] = ($byCategory[$cat] ?? 0) + 1;
        if (!empty($r['author_name'])) $authorCount++;

        $items[] = [
            'id'       => (int)$r['id'],
            'title'    => (string)$r['title'],
            'category' => $cat,
            'tags'     => array_slice($tags, 0, 8),
            'author'   => (string)($r['author_name'] ?? ''), // 仅昵称，公开信息
            'likes'    => (int)($r['like_count'] ?? 0),
            'comments' => (int)($r['comment_count'] ?? 0),
            'date'     => substr((string)($r['created_at'] ?? ''), 0, 10),
        ];
    }

    arsort($byCategory);
    return [
        'items' => $items,
        'stats' => [
            'artwork_total'  => count($items),
            'user_submitted' => $authorCount,
            'by_category'    => $byCategory,
        ],
    ];
}

/** 小页面卡片（启用项） */
function site_digest_extras(?PDO $pdo): array {
    if (!$pdo instanceof PDO) return [];
    $sql = "SELECT `key`, name, description, url, link_type, author_id, u.nickname AS author_name
            FROM extra_pages e
            LEFT JOIN users u ON u.id = e.author_id
            WHERE e.is_active = 1
            ORDER BY e.sort_order DESC, e.id ASC
            LIMIT 60";
    try {
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $rows = $pdo->query("SELECT `key`, name, description, url, link_type FROM extra_pages WHERE is_active = 1 ORDER BY sort_order DESC, id ASC LIMIT 60")
            ->fetchAll(PDO::FETCH_ASSOC);
    }
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'key'     => (string)$r['key'],
            'name'    => (string)$r['name'],
            'desc'    => (string)($r['description'] ?? ''),
            'type'    => ($r['link_type'] ?? 'internal') === 'external' ? 'external' : 'internal',
            'url'     => (string)($r['url'] ?? ''),
            'author'  => (string)($r['author_name'] ?? ''),
        ];
    }
    return $out;
}

/** 首页轮播启用项 */
function site_digest_banners(): array {
    $file = __DIR__ . '/../banners.json';
    if (!is_file($file)) return [];
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data)) return [];
    $out = [];
    foreach ($data as $it) {
        if (empty($it['enabled'])) continue;
        $out[] = [
            'title'    => (string)($it['title'] ?? ''),
            'subtitle' => (string)($it['subtitle'] ?? ''),
            'desc'     => (string)($it['description'] ?? ''),
        ];
    }
    return $out;
}

/** 通用：取某表启用记录的标题清单（changelog） */
function site_digest_table_titles(?PDO $pdo, string $table, string $versionCol = '', int $limit = 10): array {
    if (!$pdo instanceof PDO) return [];
    $limit = max(1, min(50, $limit));
    $cols = 'title' . ($versionCol !== '' ? ", {$versionCol}" : '') . ', created_at';
    $rows = $pdo->query("SELECT {$cols} FROM {$table} WHERE is_active = 1 ORDER BY created_at DESC LIMIT {$limit}")
        ->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'title'   => (string)($r['title'] ?? ''),
            'version' => $versionCol !== '' ? (string)($r[$versionCol] ?? '') : '',
            'date'    => substr((string)($r['created_at'] ?? ''), 0, 10),
        ];
    }
    return $out;
}

/** 公告标题（仅标题与时间，正文不注入，避免 prompt 被长文挤占） */
function site_digest_announcements(?PDO $pdo): array {
    if (!$pdo instanceof PDO) return [];
    $rows = $pdo->query("SELECT title, created_at FROM announcements WHERE is_active = 1 ORDER BY created_at DESC LIMIT 5")
        ->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'title' => (string)($r['title'] ?? ''),
            'date'  => substr((string)($r['created_at'] ?? ''), 0, 10),
        ];
    }
    return $out;
}

/**
 * 小游戏清单。
 * 与 frontend/src/constants/games.js 同源，静态维护；此处改动需同步该文件。
 */
function site_digest_games(): array {
    return [
        ['name' => '贪吃蛇',     'desc' => '控制蛇吃食物变长，避免撞墙或自己', 'path' => '/games'],
        ['name' => '井字棋',     'desc' => '两人轮流下棋，先连成一线获胜',     'path' => '/games'],
        ['name' => '俄罗斯方块', 'desc' => '旋转下落方块，填满一行消除',       'path' => '/games'],
        ['name' => '2048',       'desc' => '滑动合并相同数字直到 2048',        'path' => '/games'],
        ['name' => '泡泡龙',     'desc' => '安静无失败的泡泡消除，休闲解压',   'path' => '/games'],
        ['name' => '一键麻将',   'desc' => '贵阳捉鸡·多规则玩法，需登录，支持联机对战', 'path' => '/games/mahjong'],
    ];
}

/* ------------------------------------------------------------------ */
/* 渲染为 prompt 文本                                                  */
/* ------------------------------------------------------------------ */

/**
 * 把摘要渲染成紧凑文本，供 AI 客服消费。
 *
 * 重要：本函数返回的是**未包裹的原始数据文本**。调用方必须通过
 * `ai_guard_wrap()` 包裹成「不可信数据」块，并放在**独立消息**中，
 * 不得直接拼进 system prompt —— 这些字段含用户可控内容（OWASP LLM01）。
 *
 * 字段已在渲染时逐项经过 `site_digest_clean()` 中和。
 *
 * 预算控制：按「站点信息 → 导航 → 内容统计 → 作品 → 小页面 → 轮播 → 日志/公告 → 游戏」
 * 的优先级顺序填充，累计超过 SITE_DIGEST_MAX_CHARS 即停止追加后续内容，
 * 保证 prompt 长度可控（作品多时只保留前 N 条）。
 */
function site_digest_prompt(array $digest): string {
    $sections = [];

    // 1) 站点信息
    $site = $digest['site'] ?? [];
    $lines = [];
    if (!empty($site['site_name'])) $lines[] = '站点名称：' . $site['site_name'] . ($site['sub_title'] ? '（' . $site['sub_title'] . '）' : '');
    if (!empty($site['domain']))   $lines[] = '线上域名：' . $site['domain'];
    $contact = [];
    if (!empty($site['contact_qq']))    $contact[] = 'QQ 群：' . $site['contact_qq'];
    if (!empty($site['contact_email'])) $contact[] = '联系邮箱：' . $site['contact_email'];
    if ($contact) $lines[] = '联系方式：' . implode('；', $contact);
    if (!empty($site['icp'])) $lines[] = '备案：' . $site['icp'];
    if ($lines) $sections['站点信息'] = $lines;

    // 2) 闭站状态（影响访客能否访问，客服需知情）
    $st = $digest['status'] ?? [];
    if (!empty($st['closed'])) {
        $line = '站点当前处于维护/闭站状态，访客访问会看到维护页';
        if (!empty($st['resume_at']))    $line .= '，预计恢复时间：' . $st['resume_at'];
        if (!empty($st['announcement'])) $line .= '，站长说明：' . mb_substr((string)$st['announcement'], 0, 100);
        $sections['当前状态'] = [$line];
    }

    // 3) 导航
    $nav = $digest['nav'] ?? [];
    if ($nav) {
        $parts = [];
        foreach ($nav as $n) {
            $p = (string)($n['path'] ?? '');
            if ($p === '' && !empty($n['url'])) $p = '外链';
            $parts[] = site_digest_clean((string)$n['label']) . ($p !== '' ? "（{$p}）" : '');
        }
        $sections['导航栏目'] = [implode('、', $parts)];
    }

    // 4) 分类与统计
    $tax = $digest['taxonomy'] ?? [];
    $stats = $digest['stats'] ?? [];
    if (!empty($tax['categories'])) {
        $cats = array_map(fn($c) => site_digest_clean((string)$c), $tax['categories']);
        $sections['作品分类'] = ['全站分类：' . implode('、', $cats)];
    }
    if (!empty($stats['artwork_total'])) {
        $line = '已发布作品共 ' . $stats['artwork_total'] . ' 件';
        if (!empty($stats['user_submitted'])) $line .= '，其中用户投稿 ' . $stats['user_submitted'] . ' 件';
        if (!empty($stats['by_category'])) {
            $pairs = [];
            foreach ($stats['by_category'] as $c => $n) {
                $pairs[] = site_digest_clean((string)$c) . " {$n} 件";
            }
            $line .= '；分布：' . implode('、', $pairs);
        }
        $sections['作品统计'] = [$line];
    }
    if (!empty($tax['tags'])) {
        $tags = array_map(fn($t) => site_digest_clean((string)$t), $tax['tags']);
        $sections['常用标签'] = [implode('、', $tags)];
    }

    // 5) 作品清单（按热度优先）
    $works = $digest['artworks'] ?? [];
    if ($works) {
        $sorted = $works;
        usort($sorted, function (array $a, array $b): int {
            $sa = $a['likes'] * 3 + $a['comments'] * 2;
            $sb = $b['likes'] * 3 + $b['comments'] * 2;
            if ($sa !== $sb) return $sb <=> $sa;
            return strcmp((string)$b['date'], (string)$a['date']);
        });
        $total = count($sorted);
        $sorted = array_slice($sorted, 0, SITE_DIGEST_MAX_ARTWORKS);
        $lines = [];
        foreach ($sorted as $w) {
            $line = '《' . site_digest_clean((string)$w['title'], 60) . '》';
            $cat = site_digest_clean((string)$w['category']);
            if ($cat !== '') $line .= ' · ' . $cat;
            if (!empty($w['tags'])) {
                $wt = array_map(fn($t) => site_digest_clean((string)$t), array_slice($w['tags'], 0, 4));
                $line .= ' · 标签：' . implode('/', $wt);
            }
            $author = site_digest_clean((string)$w['author']);
            if ($author !== '') $line .= ' · 作者：' . $author;
            if ($w['likes'] || $w['comments']) $line .= " · 赞{$w['likes']}/评{$w['comments']}";
            $lines[] = $line;
        }
        // 条数被上限截断时如实说明，避免客服误以为「站内只有这些作品」
        if ($total > count($sorted)) {
            $lines[] = '（站内共 ' . $total . ' 件作品，此处仅列出热度前 ' . count($sorted) . ' 件；'
                . '访客问到未列出的作品时，建议其到作品集页面 /gallery 浏览或用分类/标签筛选）';
        }
        $sections['作品清单（按热度）'] = $lines;
    }

    // 6) 小页面
    $extras = $digest['extras'] ?? [];
    if ($extras) {
        $lines = [];
        foreach ($extras as $e) {
            $line = '「' . site_digest_clean((string)$e['name'], 50) . '」';
            $desc = site_digest_clean((string)$e['desc'], 60);
            if ($desc !== '') $line .= '：' . $desc;
            if ($e['type'] === 'external') $line .= '（外部链接）';
            $lines[] = $line;
        }
        $sections['小页面/互动卡片'] = $lines;
    }

    // 7) 轮播
    $banners = $digest['banners'] ?? [];
    if ($banners) {
        $lines = [];
        foreach ($banners as $b) {
            $title = site_digest_clean((string)$b['title'], 60);
            $subtitle = site_digest_clean((string)$b['subtitle'], 60);
            if ($title === '' && $subtitle === '') continue;
            $line = trim($title . ' ' . $subtitle);
            $bdesc = site_digest_clean((string)$b['desc'], 80);
            if ($bdesc !== '') $line .= '：' . $bdesc;
            $lines[] = $line;
        }
        if ($lines) $sections['首页轮播主题'] = $lines;
    }

    // 8) 更新日志 / 公告
    $logs = $digest['changelog'] ?? [];
    if ($logs) {
        $lines = [];
        foreach ($logs as $l) {
            $ver = site_digest_clean((string)$l['version']);
            $t = site_digest_clean((string)$l['title'], 80);
            $lines[] = ($ver !== '' ? $ver . ' ' : '') . $t . ($l['date'] ? "（{$l['date']}）" : '');
        }
        $sections['最近更新'] = $lines;
    }
    $anns = $digest['announcements'] ?? [];
    if ($anns) {
        $lines = [];
        foreach ($anns as $a) {
            $lines[] = site_digest_clean((string)$a['title'], 80) . ($a['date'] ? "（{$a['date']}）" : '');
        }
        $sections['站内公告'] = $lines;
    }

    // 9) 小游戏
    $games = $digest['games'] ?? [];
    if ($games) {
        $lines = [];
        foreach ($games as $g) {
            $lines[] = "{$g['name']}（{$g['path']}）：{$g['desc']}";
        }
        $sections['小游戏与小页面入口'] = $lines;
    }

    // ---- 按预算拼接 ----
    $out = [];
    $used = 0;
    $truncated = false;
    foreach ($sections as $heading => $lines) {
        $block = "【{$heading}】\n" . implode("\n", $lines);
        if ($used + mb_strlen($block, 'UTF-8') > SITE_DIGEST_MAX_CHARS) {
            $truncated = true;
            break;
        }
        $out[] = $block;
        $used += mb_strlen($block, 'UTF-8') + 1;
    }
    if ($truncated) {
        $out[] = '（更多内容未全部列出，如访客问到未列出的具体作品，可建议其到作品集页面浏览）';
    }
    return implode("\n\n", $out);
}

/**
 * 清理摘要缓存（内容变更后可立即生效，无需等 TTL 到期）。
 * 在作品上下架、分类标签变更等写入路径调用。
 */
function site_digest_flush(): void {
    $file = site_digest_cache_file();
    if (is_file($file)) {
        @unlink($file);
    }
}
