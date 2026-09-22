<?php
/**
 * 陆筒工作室开放 API - 麻将战绩排行榜（创新模块5）
 * GET /api/open/leaderboard.php
 *
 * 公开只读接口，无需登录即可调用；可选 API Key 提升配额与字段完整度。
 *
 * 参数：
 *   days  统计天数（1~90，默认 7）
 *   key   可选 API Key（通过管理后台申请；不传则走匿名低配额）
 *   type  榜单类型：winners(胡牌榜,默认) | hottest(最热牌局) | streaks(连庄纪录)
 *
 * 返回：JSON
 *   { ok, source, type, days, generated_at, data: [...] }
 *
 * 鉴权说明见接入文档：/pages/api-docs.html
 */
require_once __DIR__ . '/../../config.php';

// 匿名限流：每 IP 每分钟 30 次
// 走 client_ip()：接入 CDN 后若直读 REMOTE_ADDR，所有访客会共用回源节点 IP 而互相误伤
ratelimit('open_api_' . client_ip(), 30, 60);

$openKey = 'LUTO_OPEN_API_KEY';           // 从环境变量或配置读取
$expected = getenv($openKey) ?: (defined('OPEN_API_KEY') ? OPEN_API_KEY : '');

$hasKey  = false;
$given   = trim((string)($_GET['key'] ?? ''));
if ($expected !== '' && $given !== '' && hash_equals($expected, $given)) {
    $hasKey = true;
}

$days = isset($_GET['days']) ? max(1, min(90, (int)$_GET['days'])) : 7;
$type = (string)($_GET['type'] ?? 'winners');
if (!in_array($type, ['winners', 'hottest', 'streaks'], true)) {
    json_out(['ok' => false, 'msg' => 'type 参数仅支持 winners/hottest/streaks'], 400);
}

$pdo = db();
$now = time();
$start = date('Y-m-d 00:00:00', $now - ($days - 1) * 86400);
$end   = date('Y-m-d 23:59:59', $now);

$data = [];

if ($type === 'winners') {
    $stmt = $pdo->prepare(
        "SELECT winner_uid, winner_name, COUNT(*) AS cnt
         FROM game_mj_games
         WHERE created_at BETWEEN ? AND ? AND winner_uid > 0
         GROUP BY winner_uid, winner_name
         ORDER BY cnt DESC
         LIMIT " . ($hasKey ? 50 : 20)
    );
    $stmt->execute([$start, $end]);
    $data = $stmt->fetchAll();
    foreach ($data as &$r) {
        $r['wins'] = (int)$r['cnt'];
        unset($r['cnt']);
        $r['name'] = $r['winner_name'];
        unset($r['winner_name'], $r['winner_uid']);
    }
    unset($r);
} elseif ($type === 'hottest') {
    $stmt = $pdo->prepare(
        "SELECT winner_name, fan_type, fan_multiplier, chicken_count,
                golden_chicken, full_house, is_self_draw, created_at
         FROM game_mj_games
         WHERE created_at BETWEEN ? AND ? AND winner_uid > 0
         ORDER BY (fan_multiplier + chicken_count * 0.5 + golden_chicken * 2 + full_house * 3) DESC
         LIMIT " . ($hasKey ? 20 : 10)
    );
    $stmt->execute([$start, $end]);
    foreach ($stmt->fetchAll() as $r) {
        $data[] = [
            'winner'      => $r['winner_name'],
            'fan_type'    => $r['fan_type'],
            'fan'         => (int)$r['fan_multiplier'],
            'chicken'     => (int)$r['chicken_count'],
            'golden'      => (int)$r['golden_chicken'],
            'full_house'  => (int)$r['full_house'],
            'self_draw'   => (int)$r['is_self_draw'],
            'time'        => $r['created_at'],
        ];
    }
} else { // streaks
    $stmt = $pdo->prepare(
        "SELECT room_id, winner_uid, winner_name, created_at
         FROM game_mj_games
         WHERE created_at BETWEEN ? AND ? AND winner_uid > 0
         ORDER BY room_id, created_at ASC"
    );
    $stmt->execute([$start, $end]);
    $streaks = [];
    $curRoom = null; $curUid = null; $curCount = 0; $curName = '';
    foreach ($stmt->fetchAll() as $g) {
        $room = $g['room_id'];
        $uid  = (int)$g['winner_uid'];
        if ($room !== $curRoom || $uid !== $curUid) {
            if ($curUid !== null && $curCount > 1) {
                $key = $curRoom . ':' . $curUid;
                if (!isset($streaks[$key]) || $curCount > $streaks[$key]['count']) {
                    $streaks[$key] = ['name' => $curName, 'count' => $curCount];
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
            $streaks[$key] = ['name' => $curName, 'count' => $curCount];
        }
    }
    usort($streaks, fn($a, $b) => $b['count'] - $a['count']);
    $data = array_slice(array_values($streaks), 0, $hasKey ? 20 : 10);
}

json_out([
    'ok'           => true,
    'source'       => 'luoteng.top 陆筒工作室',
    'type'         => $type,
    'days'         => $days,
    'authenticated'=> $hasKey,
    'generated_at' => date('Y-m-d H:i:s'),
    'data'         => $data,
]);
