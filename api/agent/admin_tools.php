<?php
/**
 * api/agent/admin_tools.php —— 后台「筒长」工具白名单（W8）
 *
 * 定位：后台运营 Agent 只做「看数据 + 出初筛/周报」，本文件全部工具只读：
 *   asset_stats          素材库概况（状态 / 许可 / 来源 / 投稿积压）
 *   audit_batch          许可与元数据缺失初筛（不写库、不改状态）
 *   weekly_report        运营周报（采集 / 投稿 / 导出 / Agent 消耗）
 *   search_assets_admin  后台素材检索（可含草稿/待复核等非公开状态）
 *
 * 刻意不提供 run_ingest / bulk_tag 等写操作：方案 §10.6 要求写操作必须
 * super_admin + 二次确认，属于后续版本；v1 先保证「能看清现状」。
 *
 * 返回形状与前台 tool_registry 一致：{ok,data,refs,summary,ui,error}，
 * ui 块类型为 stat_cards / audit_list / asset_rows / report_card。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai_guard_lib.php';

const ADMIN_TOOL_DEFAULT_ITEMS = 20;
const ADMIN_TOOL_MAX_ITEMS     = 50;

/** 素材状态 → 中文（与 assets.status ENUM 对齐） */
function admin_tool_status_labels(): array
{
    return [
        'discovered'      => '已发现',
        'fetched'         => '已抓取',
        'normalized'      => '已标准化',
        'license_checked' => '许可已核',
        'tagged'          => '已打标',
        'needs_review'    => '待复核',
        'published'       => '已发布',
        'blocked'         => '已拦截',
        'taken_down'      => '已下架',
    ];
}

/** 可对外的素材状态（与前台一致） */
const ADMIN_TOOL_PUBLIC_STATUS = "('license_checked','published')";

/* ------------------------------------------------------------------ */
/* 1. 工具定义                                                          */
/* ------------------------------------------------------------------ */

/**
 * @return array<int, array{type:string, function:array}>
 */
function admin_agent_tool_definitions(): array
{
    return [
        [
            'type' => 'function',
            'function' => [
                'name'        => 'asset_stats',
                'description' => '读取素材库概况：总量、已发布/许可已核数量、可商用数量、近 N 天新增、许可与来源分布、待审投稿数。用户问「素材库现在什么情况」「这周新增多少」时调用。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'days' => ['type' => 'integer', 'description' => '统计窗口天数，默认 7，最多 90'],
                    ],
                    'required'   => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'audit_batch',
                'description' => '对已发布/许可已核素材做只读初筛：作者缺失、来源链接缺失、许可缺失或高风险（tier>=4）。只列问题清单，不改状态。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'issue' => ['type' => 'string', 'description' => 'missing_author / missing_source / license_risk / all（默认 all）'],
                        'limit' => ['type' => 'integer', 'description' => '返回条数，默认 20，最多 50'],
                    ],
                    'required'   => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'weekly_report',
                'description' => '生成运营周报的数据底稿：近 N 天素材新增、采集抓取/接收/拦截、投稿审核、导出包、Agent 运行次数与成本、知识库已发布数。只读统计，不写报告文件。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'days' => ['type' => 'integer', 'description' => '统计窗口天数，默认 7，最多 90'],
                    ],
                    'required'   => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name'        => 'search_assets_admin',
                'description' => '后台检索素材（可包含未公开状态），按标题关键词、状态、类型、许可筛选，返回 id、标题、状态、作者、许可与来源。',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'q'       => ['type' => 'string', 'description' => '标题关键词，留空表示不限'],
                        'status'  => ['type' => 'string', 'description' => '素材状态，如 published / needs_review / blocked；留空表示不限'],
                        'kind'    => ['type' => 'string', 'description' => 'photo / illustration / icon / texture / model / audio / video / other'],
                        'license' => ['type' => 'string', 'description' => '许可代码，如 cc0 / by'],
                        'limit'   => ['type' => 'integer', 'description' => '返回条数，默认 20，最多 50'],
                    ],
                    'required'   => [],
                ],
            ],
        ],
    ];
}

/** 工具展示名（SSE tool_call.label） */
function admin_agent_tool_label(string $name): string
{
    $map = [
        'asset_stats'        => '读取素材概况',
        'audit_batch'        => '许可初筛',
        'weekly_report'      => '汇总运营周报',
        'search_assets_admin' => '检索素材',
    ];
    return $map[$name] ?? $name;
}

/* ------------------------------------------------------------------ */
/* 2. 分发                                                              */
/* ------------------------------------------------------------------ */

function admin_agent_tool_dispatch(string $name, array $args, ?PDO $pdo = null): array
{
    $allowed = ['asset_stats', 'audit_batch', 'weekly_report', 'search_assets_admin'];
    if (!in_array($name, $allowed, true)) {
        return admin_tool_fail('tool_not_allowed', '该工具不在后台白名单内');
    }

    try {
        $pdo = $pdo ?: db();
    } catch (Throwable $e) {
        error_log('[ADMIN_AGENT_TOOL] db 不可用：' . $e->getMessage());
        return admin_tool_fail('db_unavailable', '数据库暂时不可用');
    }

    try {
        switch ($name) {
            case 'asset_stats':
                return admin_tool_asset_stats($args, $pdo);
            case 'audit_batch':
                return admin_tool_audit_batch($args, $pdo);
            case 'weekly_report':
                return admin_tool_weekly_report($args, $pdo);
            case 'search_assets_admin':
                return admin_tool_search_assets($args, $pdo);
        }
    } catch (Throwable $e) {
        error_log('[ADMIN_AGENT_TOOL] ' . $name . ' 失败：' . $e->getMessage());
        return admin_tool_fail('tool_error', '这一步没有查到结果');
    }

    return admin_tool_fail('tool_not_allowed', '该工具不在后台白名单内');
}

function admin_tool_fail(string $code, string $msg): array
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
/* 3. 入参清洗                                                          */
/* ------------------------------------------------------------------ */

function admin_tool_text(array $args, string $key, int $max = 80): string
{
    if (!isset($args[$key]) || !is_scalar($args[$key])) return '';
    return trim(ai_guard_neutralize(trim((string)$args[$key]), $max));
}

function admin_tool_int(array $args, string $key, int $default = 0): int
{
    return isset($args[$key]) && is_numeric($args[$key]) ? (int)$args[$key] : $default;
}

function admin_tool_window_days(array $args): int
{
    return min(90, max(1, admin_tool_int($args, 'days', 7)));
}

/** 统计窗口内的计数（interval 不允许占位符时用整数拼接，已强转） */
function admin_tool_count_since(PDO $pdo, string $sql, int $days): int
{
    $stmt = $pdo->prepare($sql . ' AND created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)');
    $stmt->execute();
    return (int)$stmt->fetchColumn();
}

/* ------------------------------------------------------------------ */
/* 4. 具体工具                                                          */
/* ------------------------------------------------------------------ */

function admin_tool_asset_stats(array $args, PDO $pdo): array
{
    $days = admin_tool_window_days($args);
    $labels = admin_tool_status_labels();

    $byStatus = [];
    foreach ($pdo->query('SELECT status, COUNT(*) c FROM assets GROUP BY status')->fetchAll() as $r) {
        $byStatus[(string)$r['status']] = (int)$r['c'];
    }
    $total = array_sum($byStatus);
    $public = ($byStatus['published'] ?? 0) + ($byStatus['license_checked'] ?? 0);

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM assets a JOIN licenses l ON l.code = a.license_code
         WHERE a.status IN ' . ADMIN_TOOL_PUBLIC_STATUS . ' AND l.commercial_ok = 1 AND l.tier <= 1'
    );
    $stmt->execute();
    $commercial = (int)$stmt->fetchColumn();

    $added = admin_tool_count_since($pdo, 'SELECT COUNT(*) FROM assets WHERE 1=1', $days);

    $stmt = $pdo->prepare(
        'SELECT a.license_code AS code, COALESCE(l.name, a.license_code) AS name, COUNT(*) c
         FROM assets a LEFT JOIN licenses l ON l.code = a.license_code
         GROUP BY a.license_code, l.name ORDER BY c DESC LIMIT 6'
    );
    $stmt->execute();
    $licenses = [];
    foreach ($stmt->fetchAll() as $r) {
        $licenses[] = ['code' => (string)$r['code'], 'name' => (string)$r['name'], 'count' => (int)$r['c']];
    }

    $stmt = $pdo->prepare(
        'SELECT s.name, COUNT(*) c FROM assets a JOIN sources s ON s.id = a.source_id
         GROUP BY s.id, s.name ORDER BY c DESC LIMIT 6'
    );
    $stmt->execute();
    $sources = [];
    foreach ($stmt->fetchAll() as $r) {
        $sources[] = ['name' => (string)$r['name'], 'count' => (int)$r['c']];
    }

    $pendingSubs = (int)$pdo->query("SELECT COUNT(*) FROM asset_submissions WHERE status = 'pending'")->fetchColumn();

    $items = [
        ['label' => '素材总量', 'value' => $total, 'hint' => '全部状态'],
        ['label' => '公开可见', 'value' => $public, 'hint' => '许可已核 + 已发布'],
        ['label' => '可商用', 'value' => $commercial, 'hint' => 'commercial_ok 且 tier ≤ 1'],
        ['label' => $days . ' 天新增', 'value' => $added, 'hint' => '按入库时间'],
        ['label' => '待审投稿', 'value' => $pendingSubs, 'hint' => 'asset_submissions.pending'],
    ];

    $statusText = [];
    foreach ($byStatus as $k => $v) {
        $statusText[] = ($labels[$k] ?? $k) . ' ' . $v;
    }
    $licText = array_map(static fn(array $l): string => $l['name'] . ' ' . $l['count'], $licenses);
    $srcText = array_map(static fn(array $s): string => $s['name'] . ' ' . $s['count'], $sources);

    return [
        'ok'      => true,
        'data'    => [
            'total' => $total,
            'public' => $public,
            'commercial' => $commercial,
            'added' => $added,
            'days' => $days,
            'by_status' => $byStatus,
            'licenses' => $licenses,
            'sources' => $sources,
            'pending_submissions' => $pendingSubs,
        ],
        'refs'    => [],
        'summary' => '素材总量 ' . $total . '，公开 ' . $public . '，可商用 ' . $commercial
            . '，近 ' . $days . ' 天新增 ' . $added . '，待审投稿 ' . $pendingSubs . '。'
            . '状态分布：' . implode('，', $statusText) . '。'
            . '许可 Top：' . implode('，', $licText) . '。'
            . '来源 Top：' . implode('，', $srcText) . '。',
        'ui'      => ['blocks' => [['type' => 'stat_cards', 'title' => '素材库概况', 'items' => $items]]],
        'error'   => '',
    ];
}

function admin_tool_audit_batch(array $args, PDO $pdo): array
{
    $issue = admin_tool_text($args, 'issue', 32);
    if (!in_array($issue, ['', 'all', 'missing_author', 'missing_source', 'license_risk'], true)) {
        return admin_tool_fail('bad_arg', '不支持的初筛类型');
    }
    $limit = min(ADMIN_TOOL_MAX_ITEMS, max(1, admin_tool_int($args, 'limit', ADMIN_TOOL_DEFAULT_ITEMS)));

    $conds = [
        'missing_author' => "(a.author IS NULL OR a.author = '')",
        'missing_source' => "(a.source_url IS NULL OR a.source_url = '')",
        'license_risk'   => "(a.license_code IS NULL OR a.license_code = '' OR l.code IS NULL OR l.tier >= 4)",
    ];
    $where = ['a.status IN ' . ADMIN_TOOL_PUBLIC_STATUS];
    if ($issue !== '' && $issue !== 'all') {
        $where[] = $conds[$issue];
    } else {
        $where[] = '(' . implode(' OR ', array_values($conds)) . ')';
    }

    $stmt = $pdo->prepare(
        'SELECT a.id, a.title, a.author, a.license_code, a.source_url, a.status,
                l.name AS license_name, l.tier
         FROM assets a LEFT JOIN licenses l ON l.code = a.license_code
         WHERE ' . implode(' AND ', $where)
        . ' ORDER BY a.id DESC LIMIT ' . $limit
    );
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $labels = admin_tool_status_labels();
    $items = [];
    $refs  = [];
    $lines = [];
    foreach ($rows as $r) {
        $issues = [];
        if (trim((string)($r['author'] ?? '')) === '') $issues[] = '作者缺失';
        if (trim((string)($r['source_url'] ?? '')) === '') $issues[] = '来源缺失';
        if (trim((string)($r['license_code'] ?? '')) === '' || $r['license_name'] === null || (int)$r['tier'] >= 4) {
            $issues[] = '许可风险';
        }
        $items[] = [
            'id'           => (int)$r['id'],
            'title'        => ai_guard_neutralize((string)$r['title'], 120),
            'status'       => (string)$r['status'],
            'status_label' => $labels[(string)$r['status']] ?? (string)$r['status'],
            'license_name' => (string)($r['license_name'] ?? '许可不明'),
            'issues'       => $issues,
            'href'         => '/assets/' . (int)$r['id'],
        ];
        $refs[] = [
            'kind'    => 'asset',
            'id'      => (int)$r['id'],
            'title'   => ai_guard_neutralize((string)$r['title'], 80),
            'href'    => '/assets/' . (int)$r['id'],
            'snippet' => implode('、', $issues),
        ];
        $lines[] = '#' . (int)$r['id'] . ' ' . $r['title'] . '（' . implode('、', $issues) . '）';
    }

    if ($items === []) {
        return [
            'ok'      => true,
            'data'    => ['items' => [], 'issue' => $issue !== '' ? $issue : 'all'],
            'refs'    => [],
            'summary' => '当前没有发现符合条件的许可/元数据问题。',
            'ui'      => ['blocks' => [['type' => 'audit_list', 'title' => '未发现待处理项', 'items' => []]]],
            'error'   => '',
        ];
    }

    return [
        'ok'      => true,
        'data'    => ['items' => $items, 'issue' => $issue !== '' ? $issue : 'all'],
        'refs'    => $refs,
        'summary' => '初筛命中 ' . count($items) . ' 条（最多显示 ' . $limit . ' 条）：' . implode('；', $lines),
        'ui'      => ['blocks' => [['type' => 'audit_list', 'title' => '初筛结果（' . count($items) . ' 条）', 'items' => $items]]],
        'error'   => '',
    ];
}

function admin_tool_weekly_report(array $args, PDO $pdo): array
{
    $days = admin_tool_window_days($args);
    $labels = admin_tool_status_labels();

    $added = admin_tool_count_since($pdo, 'SELECT COUNT(*) FROM assets WHERE 1=1', $days);
    // 「公开可见」包含 license_checked（前台已展示）与 published（人工上架），
    // 只数 published 会出现「3232 条公开可见、已发布 0」这种看着像 bug 的口径。
    $publicTotal = (int)$pdo->query(
        'SELECT COUNT(*) FROM assets WHERE status IN ' . ADMIN_TOOL_PUBLIC_STATUS
    )->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(fetched),0) f, COALESCE(SUM(accepted),0) a, COALESCE(SUM(blocked),0) b
         FROM ingest_jobs WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
    );
    $stmt->execute();
    $ingest = $stmt->fetch() ?: ['f' => 0, 'a' => 0, 'b' => 0];

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(status = \'approved\'),0) approved, COALESCE(SUM(status = \'rejected\'),0) rejected
         FROM asset_submissions WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
    );
    $stmt->execute();
    $subs = $stmt->fetch() ?: ['approved' => 0, 'rejected' => 0];
    $pendingSubs = (int)$pdo->query("SELECT COUNT(*) FROM asset_submissions WHERE status = 'pending'")->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) packs, COALESCE(SUM(item_count),0) items
         FROM export_packs WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
    );
    $stmt->execute();
    $exports = $stmt->fetch() ?: ['packs' => 0, 'items' => 0];

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) runs, COALESCE(SUM(cost_yuan),0) cost, COALESCE(AVG(step_count),0) steps
         FROM agent_runs WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
    );
    $stmt->execute();
    $agents = $stmt->fetch() ?: ['runs' => 0, 'cost' => 0, 'steps' => 0];

    $stmt = $pdo->prepare(
        'SELECT agent, COUNT(*) c FROM agent_runs
         WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)
         GROUP BY agent'
    );
    $stmt->execute();
    $agentSplit = [];
    foreach ($stmt->fetchAll() as $r) {
        $agentSplit[(string)$r['agent']] = (int)$r['c'];
    }

    $kbPublished = (int)$pdo->query("SELECT COUNT(*) FROM kb_entries WHERE status = 'published'")->fetchColumn();

    $items = [
        ['label' => '素材新增', 'value' => $added, 'hint' => '近 ' . $days . ' 天入库'],
        ['label' => '公开可见总数', 'value' => $publicTotal, 'hint' => '许可已核 + 已发布'],
        ['label' => '采集抓取', 'value' => (int)$ingest['f'], 'hint' => 'fetched'],
        ['label' => '采集接收', 'value' => (int)$ingest['a'], 'hint' => 'accepted'],
        ['label' => '采集拦截', 'value' => (int)$ingest['b'], 'hint' => 'blocked'],
        ['label' => '投稿通过 / 驳回', 'value' => (int)$subs['approved'] . ' / ' . (int)$subs['rejected'], 'hint' => '近 ' . $days . ' 天'],
        ['label' => '待审投稿', 'value' => $pendingSubs, 'hint' => '当前积压'],
        ['label' => '导出包 / 素材', 'value' => (int)$exports['packs'] . ' / ' . (int)$exports['items'], 'hint' => '近 ' . $days . ' 天'],
        ['label' => 'Agent 运行', 'value' => (int)$agents['runs'], 'hint' => '前台 ' . ($agentSplit['front'] ?? 0) . ' / 后台 ' . ($agentSplit['admin'] ?? 0)],
        ['label' => 'Agent 成本', 'value' => '¥' . number_format((float)$agents['cost'], 4), 'hint' => '估算值'],
        ['label' => '知识库已发布', 'value' => $kbPublished, 'hint' => '当前累计'],
    ];

    $statusDist = [];
    foreach ($pdo->query('SELECT status, COUNT(*) c FROM assets GROUP BY status')->fetchAll() as $r) {
        $statusDist[] = ($labels[(string)$r['status']] ?? (string)$r['status']) . ' ' . (int)$r['c'];
    }

    return [
        'ok'      => true,
        'data'    => [
            'days' => $days,
            'assets_added' => $added,
            'assets_public' => $publicTotal,
            'ingest' => [
                'fetched' => (int)$ingest['f'],
                'accepted' => (int)$ingest['a'],
                'blocked' => (int)$ingest['b'],
            ],
            'submissions' => [
                'approved' => (int)$subs['approved'],
                'rejected' => (int)$subs['rejected'],
                'pending' => $pendingSubs,
            ],
            'exports' => ['packs' => (int)$exports['packs'], 'items' => (int)$exports['items']],
            'agent' => ['runs' => (int)$agents['runs'], 'cost' => round((float)$agents['cost'], 4), 'avg_steps' => round((float)$agents['steps'], 2)],
            'kb_published' => $kbPublished,
        ],
        'refs'    => [],
        'summary' => '近 ' . $days . ' 天：素材新增 ' . $added . '，采集抓取 ' . (int)$ingest['f']
            . ' / 接收 ' . (int)$ingest['a'] . ' / 拦截 ' . (int)$ingest['b']
            . '，投稿通过 ' . (int)$subs['approved'] . ' / 驳回 ' . (int)$subs['rejected'] . '（待审 ' . $pendingSubs . '）'
            . '，导出 ' . (int)$exports['packs'] . ' 包 / ' . (int)$exports['items'] . ' 张'
            . '，Agent 运行 ' . (int)$agents['runs'] . ' 次（前台 ' . ($agentSplit['front'] ?? 0) . ' / 后台 ' . ($agentSplit['admin'] ?? 0) . '），估算成本 ¥' . number_format((float)$agents['cost'], 4)
            . '；素材状态：' . implode('，', $statusDist) . '。',
        'ui'      => ['blocks' => [[
            'type'  => 'report_card',
            'title' => '运营周报数据（近 ' . $days . ' 天）',
            'items' => $items,
        ]]],
        'error'   => '',
    ];
}

function admin_tool_search_assets(array $args, PDO $pdo): array
{
    $q       = admin_tool_text($args, 'q', 80);
    $status  = admin_tool_text($args, 'status', 24);
    $kind    = admin_tool_text($args, 'kind', 16);
    $license = admin_tool_text($args, 'license', 32);
    $limit   = min(ADMIN_TOOL_MAX_ITEMS, max(1, admin_tool_int($args, 'limit', ADMIN_TOOL_DEFAULT_ITEMS)));

    $labels = admin_tool_status_labels();
    if ($status !== '' && !isset($labels[$status])) {
        return admin_tool_fail('bad_arg', '不认识的素材状态');
    }
    $kinds = ['photo', 'illustration', 'icon', 'texture', 'model', 'audio', 'video', 'other'];
    if ($kind !== '' && !in_array($kind, $kinds, true)) {
        return admin_tool_fail('bad_arg', '不认识的素材类型');
    }

    $where  = ['1=1'];
    $params = [];
    if ($q !== '') {
        $where[]  = 'a.title LIKE ?';
        $params[] = '%' . $q . '%';
    }
    if ($status !== '') {
        $where[]  = 'a.status = ?';
        $params[] = $status;
    }
    if ($kind !== '') {
        $where[]  = 'a.kind = ?';
        $params[] = $kind;
    }
    if ($license !== '') {
        $where[]  = 'a.license_code = ?';
        $params[] = $license;
    }

    $sql = 'SELECT a.id, a.title, a.author, a.status, a.kind, a.license_code, a.created_at,
                   l.name AS license_name, s.name AS source_name
            FROM assets a
            LEFT JOIN licenses l ON l.code = a.license_code
            JOIN sources s ON s.id = a.source_id
            WHERE ' . implode(' AND ', $where)
        . ' ORDER BY a.id DESC LIMIT ' . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $items = [];
    $lines = [];
    foreach ($rows as $r) {
        $items[] = [
            'id'           => (int)$r['id'],
            'title'        => ai_guard_neutralize((string)$r['title'], 120),
            'status'       => (string)$r['status'],
            'status_label' => $labels[(string)$r['status']] ?? (string)$r['status'],
            'kind'         => (string)$r['kind'],
            'author'       => $r['author'] === null ? '' : (string)$r['author'],
            'license_name' => (string)($r['license_name'] ?? ''),
            'source_name'  => (string)$r['source_name'],
            'created_at'   => (string)$r['created_at'],
            'href'         => '/assets/' . (int)$r['id'],
        ];
        $lines[] = '#' . (int)$r['id'] . ' ' . $r['title'] . '（' . ($labels[(string)$r['status']] ?? $r['status']) . '）';
    }

    if ($items === []) {
        return [
            'ok'      => true,
            'data'    => ['items' => []],
            'refs'    => [],
            'summary' => '没有符合条件的素材。',
            'ui'      => ['blocks' => [['type' => 'asset_rows', 'title' => '没有匹配素材', 'items' => []]]],
            'error'   => '',
        ];
    }

    return [
        'ok'      => true,
        'data'    => ['items' => $items],
        'refs'    => [],
        'summary' => '命中 ' . count($items) . ' 条：' . implode('；', $lines),
        'ui'      => ['blocks' => [['type' => 'asset_rows', 'title' => '检索结果（' . count($items) . ' 条）', 'items' => $items]]],
        'error'   => '',
    ];
}
