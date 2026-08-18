<?php
/**
 * setup_game_1human.php - 创建 1 真人 + 3 AI 的对局（完整验证 AI 自动出牌链路）
 * 运行：/www/server/php/82/bin/php /www/wwwroot/luoteng.top/ws/setup_game_1human.php [房间号]
 * 默认：BOT77，uidA=5(唯一真人) + 3 AI
 * 前置：房间须已存在且 status=waiting/finished（前端创建房号即可）
 */
require_once __DIR__ . '/../api/mj/config.php';
require_once __DIR__ . '/../api/mj/GameEngine.php';
$roomId = $argv[1] ?? 'BOT77';
$uidA   = 5;   // 唯一真人
$db = db();
$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ?");
$room->execute([$roomId]);
$room = $room->fetch();
if (!$room) { echo "房间 $roomId 不存在\n"; exit; }
if ($room['status'] !== 'waiting' && $room['status'] !== 'finished') { echo "房间 $roomId 非 waiting/finished（当前 {$room['status']}），无法开局\n"; exit; }

// 续局时读取上一局状态以继承庄家
$prevState = null;
if ($room['status'] === 'finished' && !empty($room['state_json'])) {
    $prevState = json_decode($room['state_json'], true);
}

// 重置玩家：清空后加入 uidA + 3 AI
$db->prepare("DELETE FROM " . TABLE_PLAYERS . " WHERE room_id = ?")->execute([$roomId]);
$db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, is_ready) VALUES (?, ?, 0, 1)")->execute([$roomId, $uidA]);
$db->prepare("UPDATE " . TABLE_ROOMS . " SET owner_uid = ?, player_count = 1 WHERE id = ?")->execute([$uidA, $roomId]);
// 补 AI 到 4 人（position 1/2/3）
$names = ['东家', '南家', '西家', '北家'];
for ($pos = 1; $pos < 4; $pos++) {
    $db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, nickname, is_bot, is_ready) VALUES (?, ?, ?, ?, 1, 1)")
        ->execute([$roomId, 10000 + $pos, $pos, 'AI-' . $names[$pos]]);
}
$players = $db->prepare("SELECT * FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
$players->execute([$roomId]);
$players = $players->fetchAll();

$settings = json_decode($room['settings'], true) ?: [];
$state = GameEngine::initNewGame($players, $settings, $prevState);

$db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'playing', state_json = ?, updated_at = NOW() WHERE id = ?")
    ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);

// 打印结果
$posToUid = [];
foreach ($players as $p) $posToUid[(int)$p['position']] = (int)$p['uid'];
echo "=== 开局成功 ===\n";
echo "房间: $roomId  status=playing  第 {$state['roundNo']} 局\n";
echo "庄家(dealer)=位置{$state['dealerIndex']} (uid=" . ($posToUid[$state['dealerIndex']] ?? '?') . ")\n";
echo "翻鸡牌: " . ($state['flippedTile'] ?? '未翻') . "  鸡牌: " . ($state['chickenTile'] ?? '未翻') . "\n";
foreach ($players as $p) {
    $pos = (int)$p['position'];
    $u = (int)$p['uid'];
    $isBot = $p['is_bot'] ? 'AI' : '真人';
    echo "  位置$pos: uid=$u ($isBot) 手牌=" . count($state['hands'][$pos]) . " 张" . ($state['dealerIndex'] === $pos ? "  ← currentPlayer" : "") . "\n";
}
