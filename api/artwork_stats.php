<?php
/**
 * 画廊 - 热度榜 + 历史对比 API（创新模块2）
 * GET /api/artwork_stats.php
 *
 * 返回：
 *   hotList   本周热度榜（浏览+点赞加权，含与上周对比 trend/diff）
 *   dailyViews 近7天全站作品浏览趋势（个人浏览趋势小图数据）
 *   week      统计区间
 */
require __DIR__ . '/config.php';

$pdo = db();
$now = time();
$weekStart = date('Y-m-d 00:00:00', $now - 6 * 86400);
$weekEnd   = date('Y-m-d 23:59:59', $now);
$prevStart = date('Y-m-d 00:00:00', $now - 13 * 86400);
$prevEnd   = date('Y-m-d 23:59:59', $now - 7 * 86400);

// ===== 本周浏览数（按作品）=====
$stmt = $pdo->prepare(
    "SELECT artwork_id, COUNT(*) AS cnt
     FROM artwork_views
     WHERE viewed_at BETWEEN ? AND ?
     GROUP BY artwork_id"
);
$stmt->execute([$weekStart, $weekEnd]);
$weekViews = [];
foreach ($stmt->fetchAll() as $r) {
    $weekViews[(int)$r['artwork_id']] = (int)$r['cnt'];
}

// 上周浏览数
$stmt = $pdo->prepare(
    "SELECT artwork_id, COUNT(*) AS cnt
     FROM artwork_views
     WHERE viewed_at BETWEEN ? AND ?
     GROUP BY artwork_id"
);
$stmt->execute([$prevStart, $prevEnd]);
$prevViews = [];
foreach ($stmt->fetchAll() as $r) {
    $prevViews[(int)$r['artwork_id']] = (int)$r['cnt'];
}

// 上周作品点赞数
$stmt = $pdo->prepare(
    "SELECT target_id, COUNT(*) AS cnt
     FROM likes
     WHERE target_type = 'artwork' AND created_at BETWEEN ? AND ?
     GROUP BY target_id"
);
$stmt->execute([$prevStart, $prevEnd]);
$prevLikes = [];
foreach ($stmt->fetchAll() as $r) {
    $prevLikes[(int)$r['target_id']] = (int)$r['cnt'];
}

// 本周作品点赞数
$stmt = $pdo->prepare(
    "SELECT target_id, COUNT(*) AS cnt
     FROM likes
     WHERE target_type = 'artwork' AND created_at BETWEEN ? AND ?
     GROUP BY target_id"
);
$stmt->execute([$weekStart, $weekEnd]);
$weekLikes = [];
foreach ($stmt->fetchAll() as $r) {
    $weekLikes[(int)$r['target_id']] = (int)$r['cnt'];
}

// ===== 热度榜：本周浏览 + 点赞*5 加权排序 =====
$stmt = $pdo->prepare(
    "SELECT id, title, image_url FROM artworks
     WHERE status = 'published'
     ORDER BY sort_order ASC, created_at DESC"
);
$stmt->execute();
$works = $stmt->fetchAll();

$hotList = [];
foreach ($works as $w) {
    $id   = (int)$w['id'];
    $cur  = ($weekViews[$id] ?? 0) + ($weekLikes[$id] ?? 0) * 5;
    if ($cur <= 0) continue; // 无热度作品不参与榜单
    $prev  = ($prevViews[$id] ?? 0) + ($prevLikes[$id] ?? 0) * 5;
    $diff  = $cur - $prev;
    $trend = $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'equal');
    $hotList[] = [
        'id'    => $id,
        'title' => $w['title'],
        'image' => $w['image_url'],
        'views' => $weekViews[$id] ?? 0,
        'likes' => $weekLikes[$id] ?? 0,
        'score' => $cur,
        'diff'  => $diff,
        'trend' => $trend,
    ];
}
usort($hotList, fn($a, $b) => $b['score'] - $a['score']);
$hotList = array_slice($hotList, 0, 10);

// 近7天全站浏览趋势
$stmt = $pdo->prepare(
    "SELECT DATE(viewed_at) AS d, COUNT(*) AS cnt
     FROM artwork_views
     WHERE viewed_at BETWEEN ? AND ?
     GROUP BY DATE(viewed_at) ORDER BY d ASC"
);
$stmt->execute([$weekStart, $weekEnd]);
$dailyMap = [];
foreach ($stmt->fetchAll() as $r) {
    $dailyMap[$r['d']] = (int)$r['cnt'];
}
$dailyViews = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', $now - $i * 86400);
    $dailyViews[] = ['date' => $d, 'count' => $dailyMap[$d] ?? 0];
}

json_out(data: [
    'ok'         => true,
    'week'       => ['start' => $weekStart, 'end' => $weekEnd],
    'hotList'    => $hotList,
    'dailyViews' => $dailyViews,
]);
