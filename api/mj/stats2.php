<?php
/**
 * 麻将 - 牌谱数据分析 API（创新模块4）
 * GET /api/mj/stats2.php?days=30
 *
 * 返回：
 *   winTypes      和牌类型分布（自摸/点炮/荒庄等）
 *   fanTypeDist   番型分布 TOP
 *   selfDrawRate  自摸率
 *   goldenRate    金鸡率
 *   fullHouseRate  满堂红率
 *   dailyWin      每日胡牌数（近 N 天）
 *   summary       汇总统计（总牌局数/胡牌数/平均番数）
 */
require_once __DIR__ . '/config.php';

auth(); // 需登录

$days = isset($_GET['days']) ? max(7, min(90, (int)$_GET['days'])) : 30;

$db = db();
$now = time();
$start = date('Y-m-d 00:00:00', $now - ($days - 1) * 86400);
$end   = date('Y-m-d 23:59:59', $now);

// ===== 1. 汇总 =====
$stmt = $db->prepare(
    "SELECT COUNT(*) AS total,
            SUM(winner_uid > 0) AS win_count,
            SUM(is_self_draw) AS self_draw,
            SUM(golden_chicken) AS golden,
            SUM(full_house) AS full_house,
            SUM(fan_multiplier) AS fan_sum
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ?"
);
$stmt->execute([$start, $end]);
$s = $stmt->fetch();
$total = (int)$s['total'];
$winCount = (int)$s['win_count'];

// ===== 2. 和牌类型分布（自摸/点炮/其他）=====
$stmt = $db->prepare(
    "SELECT is_self_draw, COUNT(*) AS cnt
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ? AND winner_uid > 0
     GROUP BY is_self_draw"
);
$stmt->execute([$start, $end]);
$winTypes = ['self_draw' => 0, 'discard' => 0];
foreach ($stmt->fetchAll() as $r) {
    if ((int)$r['is_self_draw'] === 1) $winTypes['self_draw'] = (int)$r['cnt'];
    else $winTypes['discard'] = (int)$r['cnt'];
}

// ===== 3. 番型分布 TOP8 =====
$stmt = $db->prepare(
    "SELECT fan_type, COUNT(*) AS cnt
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ? AND winner_uid > 0 AND fan_type <> ''
     GROUP BY fan_type ORDER BY cnt DESC LIMIT 8"
);
$stmt->execute([$start, $end]);
$fanTypeDist = [];
foreach ($stmt->fetchAll() as $r) {
    $fanTypeDist[] = ['type' => $r['fan_type'], 'count' => (int)$r['cnt']];
}

// ===== 4. 每日胡牌数 =====
$stmt = $db->prepare(
    "SELECT DATE(created_at) AS d, COUNT(*) AS cnt
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ? AND winner_uid > 0
     GROUP BY DATE(created_at) ORDER BY d ASC"
);
$stmt->execute([$start, $end]);
$dailyMap = [];
foreach ($stmt->fetchAll() as $r) {
    $dailyMap[$r['d']] = (int)$r['cnt'];
}
$dailyWin = [];
for ($i = 0; $i < $days; $i++) {
    $d = date('Y-m-d', $now - ($days - 1 - $i) * 86400);
    $dailyWin[] = ['date' => $d, 'count' => $dailyMap[$d] ?? 0];
}

json([
    'ok'            => true,
    'days'          => $days,
    'summary'       => [
        'total'      => $total,
        'win_count'  => $winCount,
        'avg_fan'    => $winCount > 0 ? round((float)$s['fan_sum'] / $winCount, 1) : 0,
        'self_draw'  => (int)$s['self_draw'],
        'golden'     => (int)$s['golden'],
        'full_house' => (int)$s['full_house'],
    ],
    'winTypes'      => $winTypes,
    'fanTypeDist'   => $fanTypeDist,
    'dailyWin'      => $dailyWin,
]);
