<?php
/**
 * 加入房间
 * POST /api/mj/joinRoom.php
 * 参数: room_id
 */
require_once __DIR__ . '/config.php';
$uid = auth();

$roomId = post('room_id', '');

$db = db();

// 查房间
$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ?");
$room->execute([$roomId]);
$room = $room->fetch();

if (!$room) json(['ok' => false, 'error' => '房间不存在']);
if ($room['status'] !== 'waiting') json(['ok' => false, 'error' => '游戏已开始']);

// 检查是否已在房间
$check = $db->prepare("SELECT * FROM " . TABLE_PLAYERS . " WHERE room_id = ? AND uid = ?");
$check->execute([$roomId, $uid]);
if ($check->fetch()) json(['ok' => false, 'error' => '已在房间中']);

// 检查人数
$count = $db->prepare("SELECT COUNT(*) AS c FROM " . TABLE_PLAYERS . " WHERE room_id = ?");
$count->execute([$roomId]);
if ($count->fetch()['c'] >= $room['max_players']) {
    json(['ok' => false, 'error' => '房间已满']);
}

// 找一个空位（0-3）
$positions = $db->prepare("SELECT position FROM " . TABLE_PLAYERS . " WHERE room_id = ?");
$positions->execute([$roomId]);
$taken = $positions->fetchAll(PDO::FETCH_COLUMN);
for ($pos = 0; $pos < $room['max_players']; $pos++) {
    if (!in_array($pos, $taken)) {
        $db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position) VALUES (?, ?, ?)")
            ->execute([$roomId, $uid, $pos]);
        
        $db->prepare("UPDATE " . TABLE_ROOMS . " SET player_count = player_count + 1 WHERE id = ?")
            ->execute([$roomId]);
        
        json(['ok' => true, 'room_id' => $roomId, 'position' => $pos]);
    }
}

json(['ok' => false, 'error' => '没有空位']);
