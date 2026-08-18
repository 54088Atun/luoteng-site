<?php
/**
 * 开始游戏（洗牌发牌）
 * POST /api/mj/startGame.php
 * 参数: room_id
 * 
 * 后端生成牌墙、发牌、确定翻鸡牌，写入 state_json。
 * 支持首局开局与已结束房间的续局重开，庄家按上一局 settlement.nextDealer 继承。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/GameEngine.php';
$uid = auth();

$roomId = post('room_id', '');

$db = db();

$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ?");
$room->execute([$roomId]);
$room = $room->fetch();

if (!$room) json(['ok' => false, 'error' => '房间不存在']);
if ($room['owner_uid'] != $uid) json(['ok' => false, 'error' => '只有房主可以开始']);
if ($room['status'] !== 'waiting' && $room['status'] !== 'finished') {
    json(['ok' => false, 'error' => '游戏已开始']);
}

// 获取玩家
$players = $db->prepare("SELECT * FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
$players->execute([$roomId]);
$players = $players->fetchAll();

if (count($players) < 2) json(['ok' => false, 'error' => '至少需要2名玩家']);

// 不够4人用AI补齐
while (count($players) < 4) {
    $pos = count($players);
    $db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, nickname, is_bot, is_ready) VALUES (?, ?, ?, ?, 1, 1)")
        ->execute([$roomId, 10000 + $pos, $pos, 'AI-' . ['东家','南家','西家','北家'][$pos]]);
    $players = $db->prepare("SELECT * FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
    $players->execute([$roomId]);
    $players = $players->fetchAll();
}

$settings = json_decode($room['settings'], true) ?: [];

// 续局时读取上一局状态以继承庄家
$prevState = null;
if ($room['status'] === 'finished' && !empty($room['state_json'])) {
    $prevState = json_decode($room['state_json'], true);
}

$state = GameEngine::initNewGame($players, $settings, $prevState);

$db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'playing', state_json = ?, updated_at = NOW() WHERE id = ?")
    ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);

// P1a: 过滤手牌，仅返回当前玩家的完整手牌
filterHands($state, $players, $uid);

json(['ok' => true, 'dealer' => $state['dealerIndex'], 'roundNo' => $state['roundNo'], 'state' => $state]);
