<?php
/**
 * 麻将 - 战绩统计 API（创新模块1：战绩周榜 + 变化趋势）
 * GET /api/mj/stats.php?days=7
 *
 * 返回：
 *   ok        成功标记
 *   week      统计区间 [start, end]
 *   topWinners 近7天胡牌次数榜（含周环比趋势 up/down/equal）
 *   streaks    连庄纪录（同一房间连续胡牌 TOP5）
 *   hottest    最热牌局（番数/特色牌 TOP5）
 *   daily      近7天每日胡牌数（趋势小图数据）
 */
require_once __DIR__ . '/config.php';

auth(); // 需登录

$days = isset($_GET['days']) ? max(1, min(30, (int)$_GET['days'])) : 7;

$db = db();
$now = time();
$weekStart = date('Y-m-d 00:00:00', $now - ($days - 1) * 86400);
$weekEnd   = date('Y-m-d 23:59:59', $now);

// ===== 1. 近7天胡牌次数榜（按玩家）=====
$stmt = $db->prepare(
    "SELECT winner_uid, winner_name, COUNT(*) AS cnt
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ?
       AND winner_uid > 0
     GROUP BY winner_uid, winner_name
     ORDER BY cnt DESC
     LIMIT 10"
);
$stmt->execute([$weekStart, $weekEnd]);
$winners = $stmt->fetchAll();

// 上周同期对比（用于周环比）
$prevStart = date('Y-m-d 00:00:00', $now - (2 * $days - 1) * 86400);
$prevEnd   = date('Y-m-d 23:59:59', $now - $days * 86400);
$stmt = $db->prepare(
    "SELECT winner_uid, COUNT(*) AS cnt
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ?
       AND winner_uid > 0
     GROUP BY winner_uid"
);
$stmt->execute([$prevStart, $prevEnd]);
$prevCounts = [];
foreach ($stmt->fetchAll() as $r) {
    $prevCounts[(int)$r['winner_uid']] = (int)$r['cnt'];
}

$topWinners = [];
foreach ($winners as $i => $w) {
    $uid    = (int)$w['winner_uid'];
    $cur    = (int)$w['cnt'];
    $prev   = $prevCounts[$uid] ?? 0;
    $diff   = $cur - $prev;
    $trend  = $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'equal');
    $topWinners[] = [
        'rank'  => $i + 1,
        'uid'   => $uid,
        'name'  => $w['winner_name'],
        'count' => $cur,
        'prev'  => $prev,
        'diff'  => $diff,
        'trend' => $trend,
    ];
}

// ===== 2. 连庄纪录（同一房间按时间序连续胡牌同一人）=====
$stmt = $db->prepare(
    "SELECT room_id, winner_uid, winner_name, created_at
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ?
       AND winner_uid > 0
     ORDER BY room_id, created_at ASC"
);
$stmt->execute([$weekStart, $weekEnd]);
$games = $stmt->fetchAll();

$streaks = []; // room => ['uid'=>, 'name'=>, 'count'=>]
$curRoom = null; $curUid = null; $curCount = 0; $curName = '';
foreach ($games as $g) {
    $room = $g['room_id'];
    $uid  = (int)$g['winner_uid'];
    if ($room !== $curRoom || $uid !== $curUid) {
        if ($curUid !== null && $curCount > 1) {
            $key = $curRoom . ':' . $curUid;
            if (!isset($streaks[$key]) || $curCount > $streaks[$key]['count']) {
                $streaks[$key] = ['uid' => $curUid, 'name' => $curName, 'count' => $curCount];
            }
        }
        $curRoom = $room; $curUid = $uid; $curCount = 1; $curName = $g['winner_name'];
    } else {
        $curCount++;
    }
}
if ($curUid !== null && $curCount > 1) {
    $key = $curRoom . ':' . $curUid;
    if (!isset($streaks[$key]) || $curCount > $streaks[$key]['count']) {
        $streaks[$key] = ['uid' => $curUid, 'name' => $curName, 'count' => $curCount];
    }
}
// 按连庄次数排序取 TOP5
usort($streaks, fn($a, $b) => $b['count'] - $a['count']);
$streaks = array_slice(array_values($streaks), 0, 5);

// ===== 3. 最热牌局（番数高 / 特色牌）=====
$stmt = $db->prepare(
    "SELECT room_id, winner_name, fan_type, fan_multiplier, chicken_count,
            golden_chicken, full_house, is_self_draw, created_at
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ?
       AND winner_uid > 0
     ORDER BY (fan_multiplier + chicken_count * 0.5 + golden_chicken * 2 + full_house * 3) DESC
     LIMIT 5"
);
$stmt->execute([$weekStart, $weekEnd]);
$hottest = [];
foreach ($stmt->fetchAll() as $r) {
    $hottest[] = [
        'room'       => $r['room_id'],
        'winner'     => $r['winner_name'],
        'fan_type'   => $r['fan_type'],
        'fan'        => (int)$r['fan_multiplier'],
        'chicken'    => (int)$r['chicken_count'],
        'golden'     => (int)$r['golden_chicken'],
        'full_house' => (int)$r['full_house'],
        'self_draw'  => (int)$r['is_self_draw'],
        'time'       => $r['created_at'],
    ];
}

// ===== 4. 每日趋势 =====
$daily = [];
$stmt = $db->prepare(
    "SELECT DATE(created_at) AS d, COUNT(*) AS cnt
     FROM " . TABLE_GAMES . "
     WHERE created_at BETWEEN ? AND ?
     GROUP BY DATE(created_at) ORDER BY d ASC"
);
$stmt->execute([$weekStart, $weekEnd]);
$dailyMap = [];
foreach ($stmt->fetchAll() as $r) {
    $dailyMap[$r['d']] = (int)$r['cnt'];
}
for ($i = 0; $i < $days; $i++) {
    $d = date('Y-m-d', $now - ($days - 1 - $i) * 86400);
    $daily[] = ['date' => $d, 'count' => $dailyMap[$d] ?? 0];
}

json([
    'ok'         => true,
    'week'       => ['start' => $weekStart, 'end' => $weekEnd],
    'topWinners' => $topWinners,
    'streaks'    => $streaks,
    'hottest'    => $hottest,
    'daily'      => $daily,
]);
