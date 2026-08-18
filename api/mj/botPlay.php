<?php
/**
 * AI自动出牌
 * POST /api/mj/botPlay.php
 * 参数: room_id
 * 
 * 当轮到AI时，后端自动摸牌+出牌
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/GameEngine.php';
$uid = auth();

$roomId = post('room_id', '');

$db = db();

$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ? AND status = 'playing'");
$room->execute([$roomId]);
$room = $room->fetch();
if (!$room) json(['ok' => false, 'error' => '游戏不存在']);

$players = $db->prepare("SELECT uid, position, is_bot FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
$players->execute([$roomId]);
$players = $players->fetchAll();

$state = json_decode($room['state_json'], true);
$engine = new GameEngine($state);
$cp = $state['currentPlayer'];

// 确认当前玩家是AI
$isBot = false;
foreach ($players as $p) { if ((int)$p['position'] === $cp) { $isBot = (bool)$p['is_bot']; break; } }
if (!$isBot) json(['ok' => false, 'error' => '不是AI的回合']);

// 如果有人在等待操作，AI先判断是否要碰/杠/胡
if ($state['activeActions']) {
    $botActions = array_filter($state['activeActions'], function($a) use ($cp) { return $a['player'] === $cp; });
    if (!empty($botActions)) {
        // AI有一定概率碰/杠/胡
        $rand = mt_rand(1, 100);
        $hasHu = array_filter($botActions, fn($a) => $a['type'] === 'hu');
        $hasGang = array_filter($botActions, fn($a) => $a['type'] === 'gang');
        $hasPeng = array_filter($botActions, fn($a) => $a['type'] === 'pong');
        
        if (!empty($hasHu) && $rand <= 70) {
            // 胡
            $state['settled'] = true;
            $state['winner'] = $cp;
            $state['winningTile'] = $state['lastDiscard']['tile'];
            $state['isSelfDraw'] = false;
            $state['activeActions'] = null;
            $settlement = $engine->calculateSettlement($cp, $state['lastDiscard']['tile']);
            $state['settlement'] = $settlement;
            
            $db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'finished', state_json = ? WHERE id = ?")
                ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
            filterHands($state, $players, $uid);
            json(['ok' => true, 'state' => $state]);
        } elseif (!empty($hasPeng) && $rand <= 50) {
            // 碰
            $tile = $state['lastDiscard']['tile'];
            $hand = &$state['hands'][$cp];
            $c = 0;
            for ($i = count($hand)-1; $i >= 0; $i--) { if ($hand[$i]===$tile && $c<2) { array_splice($hand,$i,1); $c++; } }
            $state['melds'][$cp][] = ['type'=>'pong','tiles'=>[$tile,$tile,$tile],'from'=>$state['lastDiscard']['player']];
            $state['lastDiscard'] = null;
            $state['currentPlayer'] = $cp;
            $state['activeActions'] = null;
            
            $db->prepare("UPDATE " . TABLE_ROOMS . " SET state_json = ? WHERE id = ?")
                ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
            filterHands($state, $players, $uid);
            json(['ok' => true, 'state' => $state]);
        } else {
            // 过
            $state['activeActions'] = null;
            // 轮到下一个
            $state['currentPlayer'] = ($cp + 1) % count($players);
            $state['lastDiscard'] = null;
            $state['turnCount']++;
            
            $db->prepare("UPDATE " . TABLE_ROOMS . " SET state_json = ? WHERE id = ?")
                ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
            filterHands($state, $players, $uid);
            json(['ok' => true, 'state' => $state]);
        }
    } else {
        filterHands($state, $players, $uid);
        json(['ok' => true, 'state' => $state]);
    }
    exit;
}

// AI摸牌
if ($engine->settleIfExhausted($players)) {
    // 牌墙已空：统一荒庄结算（B1）
    $settlement = $state['settlement'];

    $db->prepare("INSERT INTO " . TABLE_GAMES . " (room_id, winner_uid, winner_name, fan_type, fan_multiplier, chicken_count, chicken_multiplier, golden_chicken, full_house, is_self_draw, score_details) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([
            $roomId, 0, '荒庄', '荒庄', 0,
            0, 0.0,
            $settlement['dealerContinue'] ? 1 : 0, 0,
            0, json_encode($settlement, JSON_UNESCAPED_UNICODE)
        ]);

    foreach ($settlement['scores'] as $pos => $score) {
        $score = (int)$score;
        if ($score === 0) continue;
        $targetUid = (int)($players[$pos]['uid'] ?? 0);
        if ($targetUid <= 0) continue;
        $db->prepare("INSERT INTO " . TABLE_USERS . " (uid, beans) VALUES (?, ?) ON DUPLICATE KEY UPDATE beans = beans + ?")
            ->execute([$targetUid, $score, $score]);
    }

    $db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'finished', state_json = ? WHERE id = ?")
        ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
    filterHands($state, $players, $uid);
    json(['ok' => true, 'state' => $state, 'status' => 'finished']);
}

$state['hands'][$cp][] = $state['deck'][$state['drawIndex']];
$state['drawIndex']++;
sort($state['hands'][$cp]);
$state['turnCount']++;

// AI判断是否自摸胡牌
$hand = $state['hands'][$cp];
$meldTiles = [];
foreach ($state['melds'][$cp] as $m) { $meldTiles = array_merge($meldTiles, $m['tiles']); }
$fullHand = array_merge($hand, $meldTiles);
if ($engine->canHu($fullHand) && mt_rand(1,100) <= 70) {
    $state['settled'] = true;
    $state['winner'] = $cp;
    $state['winningTile'] = end($hand);
    $state['isSelfDraw'] = true;
    $state['activeActions'] = null;
    $settlement = $engine->calculateSettlement($cp, end($hand));
    $state['settlement'] = $settlement;
    $db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'finished', state_json = ? WHERE id = ?")
        ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
    filterHands($state, $players, $uid);
    json(['ok' => true, 'state' => $state]);
}

// AI出牌：智能出牌算法（向听数+安全牌评估）
$settings = json_decode($room['settings'], true) ?: [];
$difficulty = $settings['difficulty'] ?? 'normal';
$discard = $engine->selectDiscard($hand, $state['melds'][$cp], $difficulty);
$idx = array_search($discard, $state['hands'][$cp]);
array_splice($state['hands'][$cp], $idx, 1);
$state['discards'][$cp][] = $discard;
$state['lastDiscard'] = ['tile'=>$discard, 'player'=>$cp];

// 冲锋鸡追踪
$fixedChickens = [301, 208];
if (!$state['firstDiscardTracked'][$cp] && in_array($discard, $fixedChickens)) {
    $state['firstDiscardTracked'][$cp] = true;
    $state['rushChickens'][$cp][] = $discard;
}

// 检查其他玩家反应
$state['activeActions'] = $engine->checkActions($cp, $players);

$db->prepare("UPDATE " . TABLE_ROOMS . " SET state_json = ?, updated_at = NOW() WHERE id = ?")
    ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
filterHands($state, $players, $uid);
json(['ok' => true, 'state' => $state]);

