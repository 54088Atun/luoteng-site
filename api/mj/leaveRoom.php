<?php
/**
 * 离开房间 / 强退
 * POST /api/mj/leaveRoom.php
 * 参数: room_id
 */
require_once __DIR__ . '/config.php';
$uid = auth();

$roomId = post('room_id', '');

$db = db();

$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ?");
$room->execute([$roomId]);
$room = $room->fetch();

if (!$room) json(['ok' => false, 'error' => '房间不存在']);

// 匹配房未开始退还豆子
if ($room['room_type'] === 'match' && $room['status'] !== 'playing') {
    $db->prepare("UPDATE " . TABLE_USERS . " SET beans = beans + 10 WHERE uid = ?")->execute([$uid]);
}

// 删除玩家记录
$db->prepare("DELETE FROM " . TABLE_PLAYERS . " WHERE room_id = ? AND uid = ?")->execute([$roomId, $uid]);

// 更新人数
$count = $db->prepare("SELECT COUNT(*) AS c FROM " . TABLE_PLAYERS . " WHERE room_id = ?");
$count->execute([$roomId]);
$remaining = $count->fetch()['c'];

if ($remaining == 0) {
    $db->prepare("DELETE FROM " . TABLE_ROOMS . " WHERE id = ?")->execute([$roomId]);
} else {
    $db->prepare("UPDATE " . TABLE_ROOMS . " SET player_count = ? WHERE id = ?")->execute([$remaining, $roomId]);

    // 如果房主离开，优先转移给真实玩家；只剩人机则删除房间
    if ($room['owner_uid'] == $uid && $remaining > 0) {
        $new = $db->prepare("SELECT uid FROM " . TABLE_PLAYERS . " WHERE room_id = ? AND is_bot = 0 LIMIT 1");
        $new->execute([$roomId]);
        $newOwner = $new->fetchColumn();
        if ($newOwner) {
            $db->prepare("UPDATE " . TABLE_ROOMS . " SET owner_uid = ? WHERE id = ?")->execute([$newOwner, $roomId]);
        } else {
            $db->prepare("DELETE FROM " . TABLE_ROOMS . " WHERE id = ?")->execute([$roomId]);
        }
    }
}

json(['ok' => true]);
