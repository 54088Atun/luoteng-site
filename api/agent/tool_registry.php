<?php
/**
 * api/agent/tool_registry.php —— Agent 工具白名单（W8）
 *
 * 定位：前台「小筒」在 W8 只允许 4 个只读工具。写操作（建合集 / 导出 / 生成图）
 * 留到后续版本，且必须登录 + 二次确认，本文件刻意不提供。
 *
 *   search_assets  q / kind / license / commercial / ratio / limit
 *   get_asset      id
 *   check_license  asset_id | license_code
 *   search_kb      q / topic / limit
 *
 * 统一返回形状（调用方据此回灌模型 + 生成 SSE 帧）：
 *   [
 *     'ok'      => bool,
 *     'data'    => array,              // 结构化结果（可直接进 ui 块）
 *     'refs'    => array,              // 来源卡片 [{kind,id,title,href,snippet}]
 *     'summary' => string,             // 给模型读的一段事实摘要（短）
 *     'ui'      => array,              // {blocks:[...]}，前端生成式 UI
 *     'error'   => string,             // ok=false 时的稳定错误码
 *   ]
 *
 * 安全约定：
 *   1. 只读：不写库、不外呼、不返回用户隐私字段。
 *   2. 文本字段一律经 ai_guard_neutralize() 中和（标题/摘要视为不可信输入）。
 *   3. 入参先过白名单与长度校验，非法参数返回 ok=false，不抛异常。
 *   4. 工具内部不依赖前端传入的身份/权限（前台工具全部公开可读）。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../license_lib.php';
require_once __DIR__ . '/../ai_guard_lib.php';

/** 单次工具返回条目默认值 / 硬上限 */
const AGENT_TOOL_DEFAULT_ITEMS = 8;
const AGENT_TOOL_MAX_ITEMS     = 12;
/** 单条文本（标题/摘要）进入摘要与 UI 前的截断上限（字符） */
const AGENT_TOOL_TEXT_LIMIT    = 120;

/** 可对外的素材状态（与 api/assets.php 同口径） */
const AGENT_ASSET_PUBLIC_STATUS = "('license_checked','published')";

/** 可对外公开的知识条目状态（与 api/kb.php 同口径） */
const AGENT_KB_PUBLIC_STATUS = "('published')";

/** 允许的素材类型 */
function agent_tool_kinds(): array
{
    return ['photo', 'illustration', 'icon', 'texture', 'model', 'audio', 'video', 'other'];
}

/** 允许的宽高比（比值 + 绝对容差） */
function agent_tool_ratios(): array
{
    return [
        '16:9' => 16 / 9,
        '4:3'  => 4 / 3,
        '3:2'  => 3 / 2,
        '1:1'  => 1.0,
        '2:3'  => 2 / 3,
        '3:4'  => 3 / 4,
        '9:16' => 9 / 16,
    ];
}

/** 允许的知识条目类型 */
function agent_tool_kb_topics(): array
{
    return ['knowledge', 'tutorial', 'case', 'faq'];
}

/* ------------------------------------------------------------------ */
/* 1. 工具定义（OpenAI function calling schema）                        */
/* ------------------------------------------------------------------ */

/**
 * @return array<int, array{type:string, function:array}>
 */
function agent_tool_definitions(): array
{
    return [
        [
            'type' => 'function',
            'function' => [
                'name'        => 'search_assets',
                'description' => '检索站点已发布的素材（图片/图标/纹理等），可按关键词、类型、许可、是否可商用、宽高比筛选。用户找图、找素材、要求「可商用」「16:9」时调用。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'q'          => ['type' => 'string', 'description' => '关键词，匹配素材标题；留空表示不限，最多 80 字'],
                        'kind'       => ['type' => 'string', 'description' => '素材类型：photo/illustration/icon/texture/model/audio/video；留空表示不限'],
                        'license'    => ['type' => 'string', 'description' => '许可代码，如 cc0 / pd / apache-2 / by；留空表示不限'],
                        'commercial' => ['type' => 'integer', 'description' => '1=只看可商用（commercial_ok 且 tier<=1），0=不限'],
                        'ratio'      => ['type' => 'string', 'description' => '宽高比：16:9 / 4:3 / 3:2 / 1:1 / 2:3 / 3:4 / 9:16；留空表示不限'],
                        'limit'      => ['type' => 'integer', 'description' => '返回条数，默认 8，最多 12'],
                    ],
                    'required'   => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'get_asset',
                'description' => '按素材 id 取详情：标题、作者、尺寸、许可卡（能否商用/是否需署名/署名文本）、标签与来源链接。已知 id 或用户追问某张图时调用。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => '素材 id（正整数）'],
                    ],
                    'required'   => ['id'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'check_license',
                'description' => '查询许可条款事实：能否商用、是否必须署名、能否下载/打包、署名文本是什么。用户问「这张能商用吗」「怎么署名」「能印在包装上吗」时调用。只给条款事实，不给法律结论。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'asset_id'     => ['type' => 'integer', 'description' => '素材 id；与 license_code 二选一'],
                        'license_code' => ['type' => 'string', 'description' => '许可代码，如 cc0 / by；与 asset_id 二选一'],
                    ],
                    'required'   => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'search_kb',
                'description' => '检索站点知识库（许可说明、教程、案例、FAQ），返回条目摘要与链接，用于回答「怎么用」「许可是什么」一类问题。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'q'     => ['type' => 'string', 'description' => '关键词，匹配标题/摘要；留空表示不限'],
                        'topic' => ['type' => 'string', 'description' => '条目类型：knowledge/tutorial/case/faq；留空表示不限'],
                        'limit' => ['type' => 'integer', 'description' => '返回条数，默认 5，最多 8'],
                    ],
                    'required'   => [],
                ],
            ],
        ],
    ];
}

/** 工具展示名（SSE tool_call.label 用，前端不自行翻译） */
function agent_tool_label(string $name): string
{
    $map = [
        'search_assets' => '检索素材',
        'get_asset'     => '读取素材详情',
        'check_license' => '核对许可',
        'search_kb'     => '检索知识库',
    ];
    return $map[$name] ?? $name;
}

/* ------------------------------------------------------------------ */
/* 2. 入口：白名单 + 参数校验 + 分发                                     */
/* ------------------------------------------------------------------ */

/**
 * 执行一次工具调用。任何异常都收敛为 ok=false，避免单步失败中断整轮。
 *
 * @param array $args 模型给出的参数（已 json_decode 为数组）
 */
function agent_tool_dispatch(string $name, array $args, ?PDO $pdo = null): array
{
    $allowed = ['search_assets', 'get_asset', 'check_license', 'search_kb'];
    if (!in_array($name, $allowed, true)) {
        return agent_tool_fail('tool_not_allowed', '该工具不在白名单内');
    }

    try {
        $pdo = $pdo ?: db();
    } catch (Throwable $e) {
        error_log('[AGENT_TOOL] db 不可用：' . $e->getMessage());
        return agent_tool_fail('db_unavailable', '素材库暂时不可用');
    }

    try {
        switch ($name) {
            case 'search_assets':
                return agent_tool_search_assets($args, $pdo);
            case 'get_asset':
                return agent_tool_get_asset($args, $pdo);
            case 'check_license':
                return agent_tool_check_license($args, $pdo);
            case 'search_kb':
                return agent_tool_search_kb($args, $pdo);
        }
    } catch (Throwable $e) {
        error_log('[AGENT_TOOL] ' . $name . ' 失败：' . $e->getMessage());
        return agent_tool_fail('tool_error', '这一步没有查到结果');
    }

    return agent_tool_fail('tool_not_allowed', '该工具不在白名单内');
}

/** 失败结果（形状与成功一致，调用方无需分支） */
function agent_tool_fail(string $code, string $msg): array
{
    return [
        'ok'      => false,
        'data'    => [],
        'refs'    => [],
        'summary' => $msg,
        'ui'      => ['blocks' => []],
        'error'   => $code,
    ];
}

/* ------------------------------------------------------------------ */
/* 3. 具体工具实现                                                      */
/* ------------------------------------------------------------------ */

/** 入参字符串清洗：去控制字符 + 长度上限 */
function agent_tool_arg_text(array $args, string $key, int $max = 80): string
{
    if (!isset($args[$key]) || !is_scalar($args[$key])) {
        return '';
    }
    $v = ai_guard_neutralize(trim((string)$args[$key]), $max);
    return trim($v);
}

/** 入参整数清洗 */
function agent_tool_arg_int(array $args, string $key, int $default = 0): int
{
    if (!isset($args[$key]) || !is_numeric($args[$key])) {
        return $default;
    }
    return (int)$args[$key];
}

/** 素材行 → UI/模型共用摘要 */
function agent_tool_asset_summary(array $r): string
{
    $dims = ($r['width'] !== null && $r['height'] !== null) ? $r['width'] . '×' . $r['height'] : '尺寸未知';
    $flags = [];
    $flags[] = !empty($r['commercial_ok']) ? '可商用' : '不可商用';
    $flags[] = !empty($r['attribution_required']) ? '需署名' : '无需署名';
    return $r['title'] . '（' . $r['license_name'] . '，' . implode('，', $flags) . '，' . $dims . '，作者：' . ($r['author'] !== null && $r['author'] !== '' ? $r['author'] : '未标注') . '）';
}

/**
 * search_assets：按 §9 排序（质量分优先；关键词 ≥2 字时先按标题相关度）。
 */
function agent_tool_search_assets(array $args, PDO $pdo): array
{
    $q          = agent_tool_arg_text($args, 'q', 80);
    $kind       = agent_tool_arg_text($args, 'kind', 16);
    $license    = agent_tool_arg_text($args, 'license', 32);
    $commercial = agent_tool_arg_int($args, 'commercial', 0) === 1 ? 1 : 0;
    $ratioKey   = agent_tool_arg_text($args, 'ratio', 8);
    $limit      = agent_tool_arg_int($args, 'limit', AGENT_TOOL_DEFAULT_ITEMS);
    $limit      = min(AGENT_TOOL_MAX_ITEMS, max(1, $limit));

    if ($kind !== '' && !in_array($kind, agent_tool_kinds(), true)) {
        return agent_tool_fail('bad_arg', '不认识的素材类型');
    }
    $ratios = agent_tool_ratios();
    if ($ratioKey !== '' && !isset($ratios[$ratioKey])) {
        return agent_tool_fail('bad_arg', '不支持的宽高比');
    }

    $where  = ['a.status IN ' . AGENT_ASSET_PUBLIC_STATUS];
    $params = [];

    if ($q !== '') {
        $where[]  = 'a.title LIKE ?';
        $params[] = '%' . $q . '%';
    }
    if ($kind !== '') {
        $where[]  = 'a.kind = ?';
        $params[] = $kind;
    }
    if ($license !== '') {
        $where[]  = 'a.license_code = ?';
        $params[] = $license;
    }
    if ($commercial === 1) {
        $where[] = 'l.commercial_ok = 1 AND l.tier <= 1';
    }
    if ($ratioKey !== '') {
        // 宽高比按「目标比值 ±3%」判定；缺尺寸的素材不参与比值筛选。
        // 用比例区间而不是 ABS(width/height - r) 比较，避免大图小图的绝对误差不一致。
        $r     = $ratios[$ratioKey];
        $delta = $r * 0.03;
        $where[]  = 'a.width IS NOT NULL AND a.height > 0 AND (a.width / a.height) BETWEEN ? AND ?';
        $params[] = $r - $delta;
        $params[] = $r + $delta;
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);
    $order    = ' ORDER BY a.quality_score DESC, a.id DESC';
    $listParams = $params;

    // ngram 最小分词为 2 字；单字 MATCH 恒为 0，直接按质量分排
    if ($q !== '' && mb_strlen($q, 'UTF-8') >= 2) {
        $order      = ' ORDER BY MATCH(a.title) AGAINST (? IN NATURAL LANGUAGE MODE) DESC, a.quality_score DESC, a.id DESC';
        $listParams[] = $q;
    }

    $sql = 'SELECT a.id, a.title, a.author, a.kind, a.license_code, a.license_url, a.source_url,
                   a.thumb_path, a.width, a.height, a.bytes, a.mime,
                   s.name AS source_name,
                   l.name AS license_name, l.commercial_ok, l.attribution_required, l.tier
            FROM assets a
            JOIN sources s ON s.id = a.source_id
            JOIN licenses l ON l.code = a.license_code'
        . $whereSql . $order . ' LIMIT ' . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($listParams);
    $rows = $stmt->fetchAll();

    // 命中总数（用于「有多少条」这类回答，附加同一个 WHERE）
    $countStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM assets a JOIN sources s ON s.id = a.source_id JOIN licenses l ON l.code = a.license_code' . $whereSql
    );
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $items = [];
    $refs  = [];
    $lines = [];
    foreach ($rows as $r) {
        $item = [
            'id'                   => (int)$r['id'],
            'title'                => ai_guard_neutralize((string)$r['title'], AGENT_TOOL_TEXT_LIMIT),
            'author'               => $r['author'] === null ? null : ai_guard_neutralize((string)$r['author'], 64),
            'kind'                 => (string)$r['kind'],
            'width'                => $r['width'] === null ? null : (int)$r['width'],
            'height'               => $r['height'] === null ? null : (int)$r['height'],
            'bytes'                => $r['bytes'] === null ? null : (int)$r['bytes'],
            'mime'                 => $r['mime'] === null ? null : (string)$r['mime'],
            'thumb_path'           => $r['thumb_path'] === null ? null : (string)$r['thumb_path'],
            'license_code'         => (string)$r['license_code'],
            'license_name'         => (string)$r['license_name'],
            'license_url'          => (string)($r['license_url'] ?? ''),
            'commercial_ok'        => (int)$r['commercial_ok'] === 1,
            'attribution_required' => (int)$r['attribution_required'] === 1,
            'tier'                 => (int)$r['tier'],
            'source_name'          => (string)$r['source_name'],
            'source_url'           => (string)$r['source_url'],
            'href'                 => '/assets/' . (int)$r['id'],
        ];
        $items[] = $item;
        $refs[] = [
            'kind'    => 'asset',
            'id'      => $item['id'],
            'title'   => $item['title'],
            'href'    => $item['href'],
            'snippet' => $item['license_name'] . ' · ' . $item['source_name'],
        ];
        $lines[] = agent_tool_asset_summary($r);
    }

    if ($items === []) {
        return [
            'ok'      => true,
            'data'    => ['total' => 0, 'items' => []],
            'refs'    => [],
            'summary' => '没有符合条件的素材（共 0 条）。',
            'ui'      => ['blocks' => [['type' => 'asset_cards', 'title' => '没有找到匹配素材', 'items' => []]]],
            'error'   => '',
        ];
    }

    return [
        'ok'      => true,
        'data'    => ['total' => $total, 'items' => $items],
        'refs'    => $refs,
        'summary' => '命中 ' . $total . ' 条，返回前 ' . count($items) . ' 条：' . implode('；', $lines),
        'ui'      => ['blocks' => [['type' => 'asset_cards', 'title' => '检索结果（' . count($items) . ' 条）', 'items' => $items]]],
        'error'   => '',
    ];
}

/**
 * get_asset：单条素材详情（含许可卡）。
 */
function agent_tool_get_asset(array $args, PDO $pdo): array
{
    $id = agent_tool_arg_int($args, 'id', 0);
    if ($id <= 0) {
        return agent_tool_fail('bad_arg', '缺少素材 id');
    }

    $stmt = $pdo->prepare(
        'SELECT a.*, s.code AS source_code, s.name AS source_name, s.homepage AS source_homepage
         FROM assets a JOIN sources s ON s.id = a.source_id
         WHERE a.id = ? AND a.status IN ' . AGENT_ASSET_PUBLIC_STATUS . ' LIMIT 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return agent_tool_fail('not_found', '素材不存在或未公开');
    }

    $stmt = $pdo->prepare('SELECT variant, format, width, height, bytes, path FROM asset_files WHERE asset_id = ? ORDER BY FIELD(variant, "original", "preview", "thumb"), width DESC');
    $stmt->execute([$id]);
    $files = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT t.name, t.slug FROM asset_tags at JOIN tags t ON t.id = at.tag_id WHERE at.asset_id = ? ORDER BY t.name');
    $stmt->execute([$id]);
    $tags = $stmt->fetchAll();
    // 受控题材单独给出，普通标签里不再重复出现「风景/人物」这类题材名
    $topicName = null;
    $tags = array_values(array_filter($tags, static function (array $t) use (&$topicName): bool {
        if (strncmp((string)$t['slug'], 'topic-', 6) === 0) {
            if ($topicName === null) $topicName = (string)$t['name'];
            return false;
        }
        return true;
    }));

    $license = license_view($row);

    $item = [
        'id'               => (int)$row['id'],
        'title'            => ai_guard_neutralize((string)$row['title'], 200),
        'author'           => $row['author'] === null ? null : ai_guard_neutralize((string)$row['author'], 64),
        'kind'             => (string)$row['kind'],
        'width'            => $row['width'] === null ? null : (int)$row['width'],
        'height'           => $row['height'] === null ? null : (int)$row['height'],
        'bytes'            => $row['bytes'] === null ? null : (int)$row['bytes'],
        'mime'             => $row['mime'] === null ? null : (string)$row['mime'],
        'thumb_path'       => $row['thumb_path'] === null ? null : (string)$row['thumb_path'],
        'license_code'     => (string)$row['license_code'],
        'license_name'     => (string)$license['name'],
        'license_url'      => (string)$license['license_url'],
        'commercial_ok'    => (bool)$license['commercial'],
        'attribution_required' => (bool)$license['attribution'],
        'attribution_text' => (string)$license['attribution_text'],
        'tier'             => license_tier((string)$row['license_code']),
        'source_name'      => (string)$row['source_name'],
        'source_url'       => (string)$row['source_url'],
        'href'             => '/assets/' . (int)$row['id'],
        'tags'             => array_map(static fn(array $t): string => (string)$t['name'], $tags),
        'topic'            => $topicName,
        'files'            => array_map(static fn(array $f): array => [
            'variant' => (string)$f['variant'],
            'format'  => (string)$f['format'],
            'width'   => $f['width'] === null ? null : (int)$f['width'],
            'height'  => $f['height'] === null ? null : (int)$f['height'],
            'bytes'   => $f['bytes'] === null ? null : (int)$f['bytes'],
            'path'    => (string)$f['path'],
        ], $files),
    ];

    // 摘要里必须带编号：否则回答模型会把「素材 3334」与详情卡上的标题当成两条不同素材
    $dims = ($item['width'] !== null && $item['height'] !== null) ? $item['width'] . '×' . $item['height'] : '尺寸未知';
    $summary = '素材 #' . $item['id'] . ' ' . $item['title']
        . '（' . $license['name']
        . '，' . ($item['commercial_ok'] ? '可商用' : '不可商用')
        . '，' . ($item['attribution_required'] ? '需署名' : '无需署名')
        . '，' . $dims
        . '，作者：' . ($item['author'] !== null && $item['author'] !== '' ? $item['author'] : '未标注')
        . '）'
        . '；可下载：' . ($license['download'] ? '是' : '否')
        . '；可打包导出：' . ($license['exportable'] ? '是' : '否')
        . ($license['attribution_text'] !== '' ? '；署名：' . $license['attribution_text'] : '');

    return [
        'ok'      => true,
        'data'    => ['asset' => $item],
        'refs'    => [[
            'kind'    => 'asset',
            'id'      => $item['id'],
            'title'   => $item['title'],
            'href'    => $item['href'],
            'snippet' => $license['name'] . ' · ' . $item['source_name'],
        ]],
        'summary' => $summary,
        'ui'      => ['blocks' => [['type' => 'asset_card', 'title' => $item['title'], 'items' => [$item]]]],
        'error'   => '',
    ];
}

/**
 * check_license：只陈述许可条款事实，不给法律结论。
 */
function agent_tool_check_license(array $args, PDO $pdo): array
{
    $assetId = agent_tool_arg_int($args, 'asset_id', 0);
    $code    = agent_tool_arg_text($args, 'license_code', 32);

    $asset = null;
    if ($assetId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id, title, author, license_code, license_url, source_url
             FROM assets WHERE id = ? AND status IN ' . AGENT_ASSET_PUBLIC_STATUS . ' LIMIT 1'
        );
        $stmt->execute([$assetId]);
        $asset = $stmt->fetch() ?: null;
        if ($asset === null) {
            return agent_tool_fail('not_found', '素材不存在或未公开');
        }
        $code = (string)$asset['license_code'];
    }

    if ($code === '') {
        return agent_tool_fail('bad_arg', '需要 asset_id 或 license_code');
    }

    $row = license_row($code);
    if ($row['code'] === 'unknown' && $code !== 'unknown') {
        return agent_tool_fail('unknown_license', '许可代码不在字典内');
    }

    $download   = license_allows_download($code);
    $exportable = license_allows_export($code);
    $paid       = license_allows_paid($code);
    $credit     = $asset !== null
        ? license_attribution($asset)
        : ((int)$row['attribution_required'] === 1 && $row['template'] !== null ? (string)$row['template'] : '');

    $facts = [
        'commercial_ok' => (int)$row['commercial_ok'] === 1,
        'attribution_required' => (int)$row['attribution_required'] === 1,
        'share_alike'   => (int)$row['share_alike'] === 1,
        'download_ok'   => $download,
        'export_ok'     => $exportable,
        'paid_ok'       => $paid,
        'tier'          => (int)$row['tier'],
    ];

    $lines = [];
    $lines[] = '许可：' . $row['name'] . '（L' . (int)$row['tier'] . '）';
    $lines[] = $facts['commercial_ok'] ? '可商用' : '不可商用';
    $lines[] = $facts['attribution_required']
        ? ('需署名' . ($credit !== '' ? '：' . $credit : ''))
        : '无需署名';
    if ($facts['share_alike']) {
        $lines[] = '要求相同方式共享（衍生作品需沿用同一许可）';
    }
    $lines[] = $download ? '允许站内下载' : '不提供站内下载（仅外链查看）';
    $lines[] = $exportable ? '可打包导出' : '不可打包导出';

    $notes = [];
    if ((int)$row['tier'] >= 4) {
        $notes[] = '该许可不允许商用，不能用于广告、商品包装等商业场景。';
    } elseif (!$facts['commercial_ok']) {
        $notes[] = '该许可未授权商业用途。';
    }
    if ($facts['attribution_required'] && $credit === '') {
        $notes[] = '需要署名，但当前条目缺少完整作者/来源信息，使用前请联系人工核对。';
    }
    if ($asset !== null && $asset['source_url'] === '') {
        $notes[] = '缺少来源链接，无法核对授权链。';
    }
    $notes[] = '以上为按许可条款整理的事实说明，不构成法律意见；用于风险较高的商业场景时请咨询专业人士。';

    $title = $asset !== null ? (string)$asset['title'] : $row['name'];
    $ref = $asset !== null
        ? ['kind' => 'asset', 'id' => (int)$asset['id'], 'title' => ai_guard_neutralize($title, AGENT_TOOL_TEXT_LIMIT), 'href' => '/assets/' . (int)$asset['id'], 'snippet' => $row['name']]
        : ['kind' => 'license', 'id' => 0, 'title' => (string)$row['name'], 'href' => (string)($asset['license_url'] ?? ''), 'snippet' => 'L' . (int)$row['tier']];

    return [
        'ok'      => true,
        'data'    => [
            'license' => [
                'code'                 => (string)$row['code'],
                'name'                 => (string)$row['name'],
                'tier'                 => (int)$row['tier'],
                'commercial_ok'        => $facts['commercial_ok'],
                'attribution_required' => $facts['attribution_required'],
                'share_alike'          => $facts['share_alike'],
                'download_ok'          => $download,
                'export_ok'            => $exportable,
                'paid_ok'              => $paid,
                'attribution_text'     => $credit,
                'license_url'          => (string)($asset['license_url'] ?? ''),
            ],
            'asset_id' => $asset !== null ? (int)$asset['id'] : null,
            'notes'    => $notes,
        ],
        'refs'    => [$ref],
        'summary' => implode('；', $lines) . '。' . implode(' ', $notes),
        'ui'      => ['blocks' => [[
            'type'  => 'license_card',
            'title' => $title,
            'items' => [[
                'license_name'         => (string)$row['name'],
                'commercial_ok'        => $facts['commercial_ok'],
                'attribution_required' => $facts['attribution_required'],
                'attribution_text'     => $credit,
                'download_ok'          => $download,
                'export_ok'            => $exportable,
                'notes'                => $notes,
            ]],
        ]]],
        'error'   => '',
    ];
}

/**
 * search_kb：知识库检索（标题 + 摘要 LIKE，条目量级小，足够）。
 */
function agent_tool_search_kb(array $args, PDO $pdo): array
{
    $q     = agent_tool_arg_text($args, 'q', 80);
    $topic = agent_tool_arg_text($args, 'topic', 16);
    $limit = agent_tool_arg_int($args, 'limit', 5);
    $limit = min(8, max(1, $limit));

    if ($topic !== '' && !in_array($topic, agent_tool_kb_topics(), true)) {
        return agent_tool_fail('bad_arg', '不认识的知识库类型');
    }

    $where  = ['k.status IN ' . AGENT_KB_PUBLIC_STATUS];
    $params = [];
    if ($q !== '') {
        $where[]  = '(k.title LIKE ? OR k.summary LIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
    if ($topic !== '') {
        $where[]  = 'k.type = ?';
        $params[] = $topic;
    }

    $selectSql = 'SELECT k.id, k.type, k.title, k.summary, k.author, k.license_code, k.published_at,
                         l.name AS license_name
                  FROM kb_entries k
                  LEFT JOIN licenses l ON l.code = k.license_code';

    $sql = $selectSql
        . ' WHERE ' . implode(' AND ', $where)
        . ' ORDER BY k.published_at DESC, k.id DESC LIMIT ' . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // 整句检索常为 0（模型把「CC0 和 CC BY 许可有什么区别」当成一个词）。
    // 这时按连接词/空格拆词再 OR 一次，避免明明有「开放许可速查」却回答「无覆盖」。
    if ($rows === [] && $q !== '') {
        $parts = preg_split('/[\s,，、\/]+/u', $q) ?: [];
        $stop  = ['有什么', '什么', '区别', '怎么', '如何', '哪个', '是否', '可以', '能', '吗', '的'];
        $tokens = [];
        foreach ($parts as $p) {
            // 去掉词尾的问法（「许可有什么区别」→「许可」），保留核心名词
            $p = trim(preg_replace('/(有什么|是什么|有什么区别|什么|区别|怎么|如何|吗|呢)+$/u', '', trim($p)) ?? $p);
            if (mb_strlen($p, 'UTF-8') < 2 || in_array($p, $stop, true)) {
                continue;
            }
            $tokens[] = $p;
        }
        $tokens = array_slice(array_values(array_unique($tokens)), 0, 3);

        if ($tokens !== []) {
            $subWhere  = ['k.status IN ' . AGENT_KB_PUBLIC_STATUS];
            $subParams = [];
            if ($topic !== '') {
                $subWhere[]  = 'k.type = ?';
                $subParams[] = $topic;
            }
            $ors = [];
            foreach ($tokens as $t) {
                $ors[]       = '(k.title LIKE ? OR k.summary LIKE ?)';
                $subParams[] = '%' . $t . '%';
                $subParams[] = '%' . $t . '%';
            }
            $subWhere[] = '(' . implode(' OR ', $ors) . ')';

            $stmt2 = $pdo->prepare(
                $selectSql . ' WHERE ' . implode(' AND ', $subWhere)
                . ' ORDER BY k.published_at DESC, k.id DESC LIMIT ' . $limit
            );
            $stmt2->execute($subParams);
            $rows = $stmt2->fetchAll();
        }
    }

    $items = [];
    $refs  = [];
    $lines = [];
    foreach ($rows as $r) {
        $item = [
            'id'           => (int)$r['id'],
            'type'         => (string)$r['type'],
            'title'        => ai_guard_neutralize((string)$r['title'], 200),
            'summary'      => ai_guard_neutralize((string)($r['summary'] ?? ''), 300),
            'author'       => $r['author'] === null ? null : (string)$r['author'],
            'license_code' => (string)($r['license_code'] ?? ''),
            'license_name' => (string)($r['license_name'] ?? ''),
            'published_at' => (string)($r['published_at'] ?? ''),
            'href'         => '/kb/' . (int)$r['id'],
        ];
        $items[] = $item;
        $refs[] = [
            'kind'    => 'kb',
            'id'      => $item['id'],
            'title'   => $item['title'],
            'href'    => $item['href'],
            'snippet' => $item['summary'],
        ];
        $lines[] = $item['title'] . '：' . mb_substr($item['summary'], 0, 60, 'UTF-8');
    }

    if ($items === []) {
        return [
            'ok'      => true,
            'data'    => ['items' => []],
            'refs'    => [],
            'summary' => '知识库没有覆盖这个问题。',
            'ui'      => ['blocks' => [['type' => 'kb_cards', 'title' => '知识库无覆盖', 'items' => []]]],
            'error'   => '',
        ];
    }

    return [
        'ok'      => true,
        'data'    => ['items' => $items],
        'refs'    => $refs,
        'summary' => '命中 ' . count($items) . ' 条知识条目：' . implode('；', $lines),
        'ui'      => ['blocks' => [['type' => 'kb_cards', 'title' => '知识库结果（' . count($items) . ' 条）', 'items' => $items]]],
        'error'   => '',
    ];
}
