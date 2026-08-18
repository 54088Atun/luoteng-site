<?php
/**
 * 添加人机队友
 * POST /api/mj/addBot.php
 * 参数: room_id, position(可选，默认自动找空位)
 */
require_once __DIR__ . '/config.php';
$uid = auth();

$roomId = post('room_id', '');
$position = (int)post('position', -1);

if (!$roomId) {
    json(['ok' => false, 'error' => '缺少房间号']);
}

$db = db();

$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ?");
$room->execute([$roomId]);
$room = $room->fetch();

if (!$room) {
    json(['ok' => false, 'error' => '房间不存在']);
}
if ($room['status'] !== 'waiting') {
    json(['ok' => false, 'error' => '游戏已开始']);
}
if ((int)$room['owner_uid'] !== $uid) {
    json(['ok' => false, 'error' => '只有房主可以添加人机']);
}

$maxPlayers = (int)($room['max_players'] ?? 4);
if ($maxPlayers <= 0) $maxPlayers = 4;

$takenStmt = $db->prepare("SELECT `position` FROM " . TABLE_PLAYERS . " WHERE room_id = ?");
$takenStmt->execute([$roomId]);
$taken = $takenStmt->fetchAll(PDO::FETCH_COLUMN);

if ($position >= 0) {
    if ($position >= $maxPlayers) {
        json(['ok' => false, 'error' => '无效座位']);
    }
    if (in_array($position, $taken, true)) {
        json(['ok' => false, 'error' => '该座位已有人']);
    }
} else {
    $position = -1;
    for ($i = 0; $i < $maxPlayers; $i++) {
        if (!in_array($i, $taken, true)) {
            $position = $i;
            break;
        }
    }
    if ($position < 0) {
        json(['ok' => false, 'error' => '房间已满']);
    }
}

$windNames = ['东家', '南家', '西家', '北家'];
$wind = $windNames[$position] ?? '';
$nickname = 'AI-' . $wind;
// 使用负数 uid，避免与真实用户冲突；同一房间内 position 唯一，故 uid 也唯一
$botUid = -(1000 + $position);

try {
    $db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, `position`, nickname, is_bot, is_ready) VALUES (?, ?, ?, ?, 1, 1)")
        ->execute([$roomId, $botUid, $position, $nickname]);
} catch (PDOException $e) {
    json(['ok' => false, 'error' => '添加人机失败：' . $e->getMessage()]);
}

$db->prepare("UPDATE " . TABLE_ROOMS . " SET player_count = player_count + 1 WHERE id = ?")
    ->execute([$roomId]);

json([
    'ok' => true,
    'position' => $position,
    'nickname' => $nickname,
    'message' => $nickname . ' 已加入房间'
]);
