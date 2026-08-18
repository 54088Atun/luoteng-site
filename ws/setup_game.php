<?php
/**
 * setup_game.php - P3 联调开局脚本（直接 DB 构造 playing 状态，复用 startGame.php 逻辑）
 * 运行：/www/server/php/82/bin/php /www/wwwroot/luoteng.top/ws/setup_game.php [房间号]
 * 默认：DUNH77，uidA=2(房主) + uidB=5(第二玩家) + 补 2 个 AI
 */

require_once __DIR__ . '/../api/mj/config.php';

$roomId = $argv[1] ?? 'DUNH77';
$uidA   = 2;   // 房主
$uidB   = 5;   // 第二真实玩家

$db = db();

$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ?");
$room->execute([$roomId]);
$room = $room->fetch();
if (!$room) { echo "房间 $roomId 不存在\n"; exit; }
if ($room['status'] !== 'waiting') { echo "房间 $roomId 非 waiting（当前 {$room['status']}），无法开局\n"; exit; }

// 重置玩家：清空后加入 uidA + uidB
$db->prepare("DELETE FROM " . TABLE_PLAYERS . " WHERE room_id = ?")->execute([$roomId]);
$db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, is_ready) VALUES (?, ?, 0, 1)")->execute([$roomId, $uidA]);
$db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, is_ready) VALUES (?, ?, 1, 1)")->execute([$roomId, $uidB]);
$db->prepare("UPDATE " . TABLE_ROOMS . " SET owner_uid = ?, player_count = 2 WHERE id = ?")->execute([$uidA, $roomId]);

// 补 AI 到 4 人
$players = $db->prepare("SELECT * FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
$players->execute([$roomId]);
$players = $players->fetchAll();
while (count($players) < 4) {
    $pos = count($players);
    $db->prepare("INSERT INTO " . TABLE_PLAYERS . " (room_id, uid, position, nickname, is_bot, is_ready) VALUES (?, ?, ?, ?, 1, 1)")
        ->execute([$roomId, 10000 + $pos, $pos, 'AI-' . ['东家', '南家', '西家', '北家'][$pos]]);
    $players = $db->prepare("SELECT * FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
    $players->execute([$roomId]);
    $players = $players->fetchAll();
}

// 生成牌墙 108 张
$deck = [];
for ($suit = 1; $suit <= 3; $suit++) {
    for ($num = 1; $num <= 9; $num++) {
        for ($i = 0; $i < 4; $i++) $deck[] = $suit * 100 + $num;
    }
}
shuffle($deck);

// 随机庄家
$dealer = array_rand($players);
$drawIdx = 0;

// 发牌
$hands = [];
foreach ($players as $i => $p) {
    $count = ($i === $dealer) ? 14 : 13;
    $hands[] = array_slice($deck, $drawIdx, $count);
    $drawIdx += $count;
    sort($hands[$i]);
}

// 翻鸡基准牌
$flipIdx = count($deck) - 2;
$flippedTile = $deck[$flipIdx];
$suit = intdiv($flippedTile, 100);
$num = $flippedTile % 100;
$settings = json_decode($room['settings'], true) ?: [];
$algo = $settings['chickenAlgorithm'] ?? 'x+1';
$chickenNum = ($algo === 'x-1') ? ($num === 1 ? 9 : $num - 1) : ($num === 9 ? 1 : $num + 1);
$chickenTile = $suit * 100 + $chickenNum;
$goldenChicken = ($flippedTile === 101 || $flippedTile === 201);

$state = [
    'deck' => $deck,
    'drawIndex' => $drawIdx,
    'dealerIndex' => $dealer,
    'currentPlayer' => $dealer,
    'turnCount' => 0,
    'hands' => $hands,
    'melds' => [[], [], [], []],
    'discards' => [[], [], [], []],
    'lastDiscard' => null,
    'flippedTile' => $flippedTile,
    'chickenTile' => $chickenTile,
    'goldenChicken' => $goldenChicken,
    'rushChickens' => [[], [], [], []],
    'firstDiscardTracked' => [false, false, false, false],
    'activeActions' => null,
    'settled' => false
];

$db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'playing', state_json = ?, updated_at = NOW() WHERE id = ?")
    ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);

// 打印结果
$posToUid = [];
foreach ($players as $p) $posToUid[(int)$p['position']] = (int)$p['uid'];
echo "=== 开局成功 ===\n";
echo "房间: $roomId  status=playing\n";
echo "庄家(dealer)=位置$dealer (uid=" . ($posToUid[$dealer] ?? '?') . ")\n";
echo "翻鸡牌: $flippedTile  鸡牌: $chickenTile\n";
foreach ($players as $p) {
    $pos = (int)$p['position'];
    $u = (int)$p['uid'];
    $isBot = $p['is_bot'] ? 'AI' : '真人';
    echo "  位置$pos: uid=$u ($isBot) 手牌=" . count($hands[$pos]) . " 张" . ($dealer === $pos ? "  ← currentPlayer" : "") . "\n";
}
