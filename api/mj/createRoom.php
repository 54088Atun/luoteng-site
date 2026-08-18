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
