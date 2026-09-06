<?php
/**
 * 创建房间
 * POST /api/mj/createRoom.php
 * 参数: game_type, room_type(默认private), settings(JSON)
 */
require_once __DIR__ . '/config.php';
$uid = auth();

$gameType = post('game_type', 'guizhou');
$roomType = post('room_type', 'private');
$settings = post('settings', '{}');

$validTypes = ['guizhou', 'chongqing', 'chengdu', 'guangdong', 'beifang'];
if (!in_array($gameType, $validTypes)) {
    json(['ok' => false, 'error' => '无效的游戏类型']);
}

$db = db();

// 快速匹配撮合：优先加入一个同玩法、仍在等待、未满员的匹配房，
// 让同时点匹配的玩家落进同一桌；加入成功则无需扣豆建房。
if ($roomType === 'match') {
    for ($try = 0; $try < 3; $try++) {
        $cand = $db->prepare(
            "SELECT r.id, r.max_players FROM " . TABLE_ROOMS . " r"
            . " WHERE r.game_type = ? AND r.room_type = 'match' AND r.status = 'waiting'"
            . " AND r.player_count < r.max_players"
            . " AND NOT EXISTS (SELECT 1 FROM " . TABLE_PLAYERS . " p WHERE p.room_id = r.id AND p.uid = ?)"
            . " ORDER BY r.player_count DESC, r.created_at ASC LIMIT 1"
        );
        $cand->execute([$gameType, $uid]);
        $room = $cand->fetch();
        if (!$room) break;

        // 乐观抢占：仅当仍可加入时计数 +1，防止并发超员
        $grab = $db->prepare(
            "UPDATE " . TABLE_ROOMS . " SET player_count = player_count + 1"
            . " WHERE id = ? AND status = 'waiting' AND player_count < max_players"
        );
        $grab->execute([$room['id']]);
        if ($grab->rowCount() < 1) continue;

        $targetRoomId = $room['id'];
        $maxP = (int)($room['max_players'] ?? 4);
        if ($maxP <= 0) $maxP = 4;

        $posStmt = $db->prepare("SELECT position FROM " . TABLE_PLAYERS . " WHERE room_id = ?");
        $posStmt->execute([$targetRoomId]);
        $taken = $posStmt->fetchAll(PDO::FETCH_COLUMN);
        $pos = -1;
        for ($i = 0; $i < $maxP; $i++) {
            if (!in_array($i, $taken, true)) { $pos = $i; break; }
        }
        if ($pos < 0) continue;

        $db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, is_ready) VALUES (?, ?, ?, 1)")
            ->execute([$targetRoomId, $uid, $pos]);

        json([
            'ok' => true,
            'room_id' => $targetRoomId,
            'game_type' => $gameType,
            'room_type' => 'match',
            'matched' => true,
            'position' => $pos
        ]);
    }
}

// 匹配房扣豆
if ($roomType === 'match') {
    $db->beginTransaction();
    $user = $db->prepare("SELECT beans FROM " . TABLE_USERS . " WHERE uid = ? FOR UPDATE");
    $user->execute([$uid]);
    $row = $user->fetch();
    
    if (!$row || $row['beans'] < 10) {
        $db->rollBack();
        json(['ok' => false, 'error' => '麻将豆不足，至少需要10豆']);
    }
    
    $db->prepare("UPDATE " . TABLE_USERS . " SET beans = beans - 10 WHERE uid = ?")->execute([$uid]);
    $db->commit();
}

// 生成房间号
do {
    $roomId = randStr(6);
    $check = $db->prepare("SELECT COUNT(*) AS c FROM " . TABLE_ROOMS . " WHERE id = ?");
    $check->execute([$roomId]);
} while ($check->fetch()['c'] > 0);

// 创建房间
$db->prepare("INSERT INTO " . TABLE_ROOMS . " (id, game_type, owner_uid, room_type, settings, state_json) VALUES (?, ?, ?, ?, ?, '{}')")
    ->execute([$roomId, $gameType, $uid, $roomType, $settings]);

// 房主加入
$db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, is_ready) VALUES (?, ?, 0, 1)")
    ->execute([$roomId, $uid]);

json([
    'ok' => true,
    'room_id' => $roomId,
    'game_type' => $gameType,
    'room_type' => $roomType
]);
