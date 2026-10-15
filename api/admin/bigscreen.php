<?php
require __DIR__ . '/../config.php';
require_backend();

/**
 * 后台数据大屏只读统计 API（/admin/bigscreen.php）
 *
 * 与 dashboard.php 的差异：
 *  - 主数据源为 visit_logs（全站浏览流，含匿名访客），dashboard 的 page_visits 仅登录用户；
 *  - 纯只读，无任何写操作；
 *  - visit_logs / ai_usage 任一表未迁移时，对应区块返回 ready=false + 零值，绝不 500。
 *
 * 来源判定口径（referer）：
 *  - 空            → 直接访问（直接输入网址 / 书签 / App 内嵌）
 *  - 本站来源      → 以 / 开头，或以 http(s):// + 当前站点 Host 开头（SPA 内跳转前端会传完整 origin+path）
 *  - 其余          → 站外来源
 */

$pdo = db();

// ---------- 小工具 ----------

function bigscreen_table_exists(PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

/** 近 $days 天日期轴（含今天），基准取 MySQL CURDATE()，避免与 PHP 时区不一致 */
function bigscreen_date_axis(PDO $pdo, int $days = 30): array {
    $today = (string)$pdo->query('SELECT CURDATE()')->fetchColumn(); // 'YYYY-MM-DD'
    $axis = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $axis[] = date('Y-m-d', strtotime($today . " -{$i} day"));
    }
    return $axis;
}

/** 把按日聚合结果补齐成连续日期序列（缺的日子补 0），$keys 为数值列名 */
function bigscreen_fill_days(array $axis, array $rows, array $keys): array {
    $map = [];
    foreach ($rows as $r) {
        $map[substr((string)$r['date'], 0, 10)] = $r;
    }
    $out = [];
    foreach ($axis as $d) {
        $row = ['date' => $d];
        foreach ($keys as $k) {
            $row[$k] = (int)($map[$d][$k] ?? 0);
        }
        $out[] = $row;
    }
    return $out;
}

$axis = bigscreen_date_axis($pdo, 30);

// ================= 一、访问数据（visit_logs：含匿名访客）=================

$visitsReady = bigscreen_table_exists($pdo, 'visit_logs');
$visits = [
    'pv_today' => 0, 'uv_today' => 0,
    'pv_total' => 0, 'uv_total' => 0,
    'daily30'  => [],   // [{date, pv, uv}]
    'hourly'   => [],   // [{hour, cnt}] 0-23
    'top_pages' => [],  // [{page_name, page_url, cnt}] 近 30 日 TOP10
    'sources'  => [],   // [{src: direct/internal/external, cnt}] 近 30 日
    'tracks'   => [],   // 最近 20 条访客轨迹
];

if ($visitsReady) {
    // UV 口径：visitor_key 为空（旧数据）时回退按 IP 去重
    $row = $pdo->query("
        SELECT
            COUNT(*)                                                          AS pv_total,
            SUM(DATE(visited_at) = CURDATE())                                 AS pv_today,
            COUNT(DISTINCT COALESCE(NULLIF(visitor_key, ''), ip))             AS uv_total,
            COUNT(DISTINCT CASE WHEN DATE(visited_at) = CURDATE()
                THEN COALESCE(NULLIF(visitor_key, ''), ip) END)               AS uv_today
        FROM visit_logs
    ")->fetch() ?: [];
    foreach (['pv_today', 'uv_today', 'pv_total', 'uv_total'] as $k) {
        $visits[$k] = (int)($row[$k] ?? 0);
    }

    // 近 30 日 PV / UV 双序列
    $rows = $pdo->query("
        SELECT DATE(visited_at) AS date,
               COUNT(*) AS pv,
               COUNT(DISTINCT COALESCE(NULLIF(visitor_key, ''), ip)) AS uv
        FROM visit_logs
        WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
        GROUP BY DATE(visited_at)
        ORDER BY date
    ")->fetchAll();
    $visits['daily30'] = bigscreen_fill_days($axis, $rows, ['pv', 'uv']);

    // 24 小时分布（近 30 日）
    $rows = $pdo->query("
        SELECT HOUR(visited_at) AS hour, COUNT(*) AS cnt
        FROM visit_logs
        WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
        GROUP BY HOUR(visited_at)
        ORDER BY hour
    ")->fetchAll();
    $hourMap = [];
    foreach ($rows as $r) {
        $hourMap[(int)$r['hour']] = (int)$r['cnt'];
    }
    for ($h = 0; $h < 24; $h++) {
        $visits['hourly'][] = ['hour' => $h, 'cnt' => $hourMap[$h] ?? 0];
    }

    // 热门页面 TOP10（近 30 日，含匿名访客）
    $visits['top_pages'] = $pdo->query("
        SELECT page_name, page_url, COUNT(*) AS cnt
        FROM visit_logs
        WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
        GROUP BY page_name, page_url
        ORDER BY cnt DESC
        LIMIT 10
    ")->fetchAll();

    // 来源分布（近 30 日）：直接 / 站内 / 站外
    // Host 取当前请求的 Host（站点经同一 vhost 回源，Host 即站点域名）
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $stmt = $pdo->prepare("
        SELECT CASE
            WHEN referer IS NULL OR referer = '' THEN 'direct'
            WHEN referer LIKE '/%' THEN 'internal'
            WHEN referer LIKE CONCAT('http://',  ?, '%') THEN 'internal'
            WHEN referer LIKE CONCAT('https://', ?, '%') THEN 'internal'
            ELSE 'external'
        END AS src, COUNT(*) AS cnt
        FROM visit_logs
        WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
        GROUP BY src
    ");
    $stmt->execute([$host, $host]);
    $visits['sources'] = $stmt->fetchAll();

    // 访客轨迹：最近 20 条（不含 IP / UA，避免大屏暴露敏感字段）
    $visits['tracks'] = $pdo->query("
        SELECT v.visitor_key, v.page_name, v.page_url, v.visited_at,
               v.user_id, u.nickname
        FROM visit_logs v
        LEFT JOIN users u ON v.user_id = u.id
        ORDER BY v.visited_at DESC, v.id DESC
        LIMIT 20
    ")->fetchAll();
    foreach ($visits['tracks'] as &$t) {
        $t['is_login'] = (int)($t['user_id'] ?? 0) > 0 ? 1 : 0;
    }
    unset($t);
}

// ================= 二、内容趋势（作品 / 评论，近 30 日）=================

$artRows = $pdo->query("
    SELECT DATE(created_at) AS date, COUNT(*) AS cnt
    FROM artworks
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date
")->fetchAll();

$commentRows = $pdo->query("
    SELECT DATE(created_at) AS date, COUNT(*) AS cnt
    FROM comments
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date
")->fetchAll();

// 两个表分别按轴填充后，按日期对齐合并成一条双序列
$artFilled   = bigscreen_fill_days($axis, array_map(fn($r) => ['date' => $r['date'], 'cnt' => $r['cnt']], $artRows), ['cnt']);
$cmtFilled   = bigscreen_fill_days($axis, array_map(fn($r) => ['date' => $r['date'], 'cnt' => $r['cnt']], $commentRows), ['cnt']);
$contentDaily30 = [];
foreach ($artFilled as $i => $a) {
    $contentDaily30[] = [
        'date'     => $a['date'],
        'artworks' => $a['cnt'],
        'comments' => $cmtFilled[$i]['cnt'],
    ];
}

// 今日新增（KPI 用）
$todayArtworks = (int)$pdo->query('SELECT COUNT(*) FROM artworks WHERE DATE(created_at) = CURDATE()')->fetchColumn();
$todayComments = (int)$pdo->query('SELECT COUNT(*) FROM comments WHERE DATE(created_at) = CURDATE()')->fetchColumn();

// ================= 三、AI 调用（ai_usage）=================
// 口径与 dashboard.php 一致：cache_hit=1 表示本地缓存命中、未调上游，
// 其 latency 为本地读取耗时，统计耗时分布时必须排除。

$aiReady = bigscreen_table_exists($pdo, 'ai_usage');
$ai = [
    'today' => 0, 'total' => 0, 'failed' => 0, 'ok_rate' => 0.0,
    'latency_buckets' => [
        ['label' => '<0.5s',  'cnt' => 0],
        ['label' => '0.5-1s', 'cnt' => 0],
        ['label' => '1-3s',   'cnt' => 0],
        ['label' => '3-10s',  'cnt' => 0],
        ['label' => '>10s',   'cnt' => 0],
    ],
    'scene_dist' => [],
];

if ($aiReady) {
    $cols = $pdo->query('SHOW COLUMNS FROM ai_usage')->fetchAll(PDO::FETCH_COLUMN);
    $hasCacheHit = in_array('cache_hit', $cols, true);
    $hitCond = $hasCacheHit ? 'cache_hit = 0' : '1 = 1';

    $row = $pdo->query("
        SELECT COUNT(*) AS total,
               SUM(DATE(created_at) = CURDATE()) AS today,
               SUM(ok = 0) AS failed
        FROM ai_usage
    ")->fetch() ?: [];
    $ai['total']  = (int)($row['total'] ?? 0);
    $ai['today']  = (int)($row['today'] ?? 0);
    $ai['failed'] = (int)($row['failed'] ?? 0);
    $ai['ok_rate'] = $ai['total'] > 0 ? round(($ai['total'] - $ai['failed']) * 100 / $ai['total'], 1) : 0.0;

    // 上游耗时分桶（排除本地缓存命中）
    $row = $pdo->query("
        SELECT
            SUM(latency_ms < 500)                            AS b1,
            SUM(latency_ms >= 500   AND latency_ms < 1000)   AS b2,
            SUM(latency_ms >= 1000  AND latency_ms < 3000)   AS b3,
            SUM(latency_ms >= 3000  AND latency_ms < 10000)  AS b4,
            SUM(latency_ms >= 10000)                         AS b5
        FROM ai_usage
        WHERE {$hitCond}
    ")->fetch() ?: [];
    foreach (['b1', 'b2', 'b3', 'b4', 'b5'] as $i => $k) {
        $ai['latency_buckets'][$i]['cnt'] = (int)($row[$k] ?? 0);
    }

    // 场景调用分布
    $ai['scene_dist'] = $pdo->query('
        SELECT scene, COUNT(*) AS cnt
        FROM ai_usage
        GROUP BY scene
        ORDER BY cnt DESC
    ')->fetchAll();
}

// ================= 输出 =================

json_out(['ok' => true, 'data' => [
    'generated_at'   => date('Y-m-d H:i:s'),
    'visits_ready'   => $visitsReady,
    'ai_ready'       => $aiReady,
    'kpi' => [
        'pv_today'       => $visits['pv_today'],
        'uv_today'       => $visits['uv_today'],
        'pv_total'       => $visits['pv_total'],
        'uv_total'       => $visits['uv_total'],
        'ai_today'       => $ai['today'],
        'artworks_today' => $todayArtworks,
        'comments_today' => $todayComments,
    ],
    'visits'   => $visits,
    'content'  => [
        'daily30'        => $contentDaily30,
        'artworks_today' => $todayArtworks,
        'comments_today' => $todayComments,
    ],
    'ai' => $ai,
]]);
