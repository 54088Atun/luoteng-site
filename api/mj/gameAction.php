<?php
/**
 * 游戏操作（摸牌/出牌/碰/杠/胡/过/报听）
 * POST /api/mj/gameAction.php
 * 参数: room_id, action(draw/discard/peng/gang/hu/pass/ting), tile(可选), gang_type(可选)
 * 
 * 后端计算所有牌面状态并写入 state_json
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/GameEngine.php';
$uid = auth();

$roomId = post('room_id', '');
$action = post('action', '');
$tile = (int)(post('tile', 0));

$db = db();

$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ? AND status = 'playing'");
$room->execute([$roomId]);
$room = $room->fetch();
if (!$room) json(['ok' => false, 'error' => '游戏不存在']);

$players = $db->prepare("SELECT uid, position, is_bot FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
$players->execute([$roomId]);
$players = $players->fetchAll();

// 找到玩家位置
$myPos = -1;
foreach ($players as $p) { if ((int)$p['uid'] === $uid) { $myPos = (int)$p['position']; break; } }
if ($myPos === -1) json(['ok' => false, 'error' => '不在房间']);

$state = json_decode($room['state_json'], true);
$engine = new GameEngine($state);

switch ($action) {
    case 'draw':
        if ($state['currentPlayer'] !== $myPos) json(['ok' => false, 'error' => '还没到你']);
        if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
            json(['ok' => false, 'error' => '报听后请等待系统自动摸打']);
        }

        // 牌墙已空：触发荒庄结算（B1），与 WS 路径保持一致
        if ($engine->settleIfExhausted($players)) {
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

            $db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'finished', state_json = ?, updated_at = NOW() WHERE id = ?")
                ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
            filterHands($state, $players, $uid);
            json(['ok' => true, 'state' => $state, 'status' => 'finished']);
        }

        $drawnTile = (int)$state['deck'][$state['drawIndex']];
        $state['hands'][$myPos][] = $drawnTile;
        $state['drawIndex']++;
        sort($state['hands'][$myPos]);
        $state['lastDrawnTile'] = ['player' => $myPos, 'tile' => $drawnTile];
        $state['turnCount']++;
        $state['turnDrawn'] = true;

        // 报听后摸到非胡牌必须打出
        if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
            $drawnTile = $state['hands'][$myPos][count($state['hands'][$myPos]) - 1];
            $tingTiles = $state['tingTiles'][$myPos] ?? [];
            if (in_array($drawnTile, $tingTiles, true)) {
                $state['canSelfDrawHu'] = ['player' => $myPos, 'tile' => $drawnTile];
            } else {
                $state['mustDiscardTile'] = ['player' => $myPos, 'tile' => $drawnTile];
            }
            break;
        }
        break;

    case 'discard':
        if ($state['currentPlayer'] !== $myPos) json(['ok' => false, 'error' => '还没到你']);
        if (!in_array($tile, $state['hands'][$myPos])) json(['ok' => false, 'error' => '手牌中没有此牌']);

        $mustDiscard = $state['mustDiscardTile'] ?? null;
        if ($mustDiscard && $mustDiscard['player'] === $myPos && $tile !== $mustDiscard['tile']) {
            json(['ok' => false, 'error' => '报听后只能打出刚摸到的牌']);
        }

        // 出牌视为放弃本回合自摸机会
        if (!empty($state['canSelfDrawHu']) && $state['canSelfDrawHu']['player'] === $myPos) {
            unset($state['canSelfDrawHu']);
        }

        $idx = array_search($tile, $state['hands'][$myPos]);
        array_splice($state['hands'][$myPos], $idx, 1);
        $state['discards'][$myPos][] = $tile;
        $state['lastDiscard'] = ['tile' => $tile, 'player' => $myPos];
        $state['lastDrawnTile'] = null;
        unset($state['mustDiscardTile']);

        // 仅杠后立即出牌保留 lastGang（热炮），否则清除
        $lastGang = $state['lastGang'] ?? null;
        if (!$lastGang || (int)$lastGang['player'] !== $myPos) {
            $state['lastGang'] = null;
        }

        // 冲锋鸡追踪
        $fixedChickens = [301, 208];
        if (!$state['firstDiscardTracked'][$myPos] && in_array($tile, $fixedChickens)) {
            $state['firstDiscardTracked'][$myPos] = true;
            $state['rushChickens'][$myPos][] = $tile;
        }

        // 检查其他玩家动作
        $state['activeActions'] = $engine->checkActions($myPos, $players);
        break;

    case 'peng':
        $last = $state['lastDiscard'];
        if (!$last || $last['player'] === $myPos) json(['ok' => false, 'error' => '无法碰']);
        if ($tile !== $last['tile']) json(['ok' => false, 'error' => '碰的牌不匹配']);

        // 报听后不能进行碰操作
        if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
            json(['ok' => false, 'error' => '报听后不能碰牌']);
        }

        // 移除手牌中两张相同牌
        $hand = &$state['hands'][$myPos];
        $count = 0;
        for ($i = count($hand) - 1; $i >= 0; $i--) {
            if ($hand[$i] === $tile && $count < 2) { array_splice($hand, $i, 1); $count++; }
        }
        $state['melds'][$myPos][] = ['type' => 'pong', 'tiles' => [$tile, $tile, $tile], 'from' => $last['player']];
        $state['lastDiscard'] = null;
        $state['lastDrawnTile'] = null;
        $state['lastGang'] = null;
        $state['currentPlayer'] = $myPos;
        $state['activeActions'] = null;
        break;

    case 'gang':
        $last = $state['lastDiscard'];
        if (!$last || $last['player'] === $myPos) json(['ok' => false, 'error' => '无法杠']);
        if ($tile !== $last['tile']) json(['ok' => false, 'error' => '杠的牌不匹配']);

        // 报听后不能进行杠操作（涉及换牌）
        if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
            json(['ok' => false, 'error' => '报听后不能杠牌']);
        }

        // 移除手牌中三张相同牌
        $hand = &$state['hands'][$myPos];
        $count = 0;
        for ($i = count($hand) - 1; $i >= 0; $i--) {
            if ($hand[$i] === $tile && $count < 3) { array_splice($hand, $i, 1); $count++; }
        }
        $state['melds'][$myPos][] = ['type' => 'gang', 'tiles' => [$tile, $tile, $tile, $tile], 'from' => $last['player']];
        $state['lastDiscard'] = null;
        $state['currentPlayer'] = $myPos;
        $state['activeActions'] = null;
        $state['lastGang'] = ['player' => $myPos, 'tile' => $tile, 'type' => 'ming'];

        // 记录杠牌鸡
        $engine->recordGangChicken($myPos, $tile);

        // 大明杠补牌
        if ($state['drawIndex'] < count($state['deck'])) {
            $replacementTile = (int)$state['deck'][$state['drawIndex']];
            $state['hands'][$myPos][] = $replacementTile;
            $state['drawIndex']++;
            sort($state['hands'][$myPos]);
            $state['lastDrawnTile'] = ['player' => $myPos, 'tile' => $replacementTile];
        }
        break;

    case 'bugang':
        if ($state['currentPlayer'] !== $myPos) json(['ok' => false, 'error' => '还没到你']);
        if (empty($state['turnDrawn'])) json(['ok' => false, 'error' => '请先摸牌']);
        if (!in_array($tile, $state['hands'][$myPos], true)) json(['ok' => false, 'error' => '手牌中没有此牌']);

        // 报听后不能补杠
        if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
            json(['ok' => false, 'error' => '报听后不能杠牌']);
        }

        // 查找已有的碰副露
        $pongIdx = -1;
        foreach (($state['melds'][$myPos] ?? []) as $idx => $m) {
            if (($m['type'] ?? '') === 'pong' && count($m['tiles'] ?? []) === 3 && $m['tiles'][0] === $tile) {
                $pongIdx = $idx;
                break;
            }
        }
        if ($pongIdx < 0) json(['ok' => false, 'error' => '没有该牌的碰副露，无法补杠']);

        // 移除手牌中一张
        $hand = &$state['hands'][$myPos];
        for ($i = count($hand) - 1; $i >= 0; $i--) {
            if ($hand[$i] === $tile) { array_splice($hand, $i, 1); break; }
        }

        // 升级副露为杠
        $state['melds'][$myPos][$pongIdx] = ['type' => 'gang', 'tiles' => [$tile, $tile, $tile, $tile], 'from' => ($state['melds'][$myPos][$pongIdx]['from'] ?? null)];
        $state['lastDiscard'] = null;
        $state['lastGang'] = ['player' => $myPos, 'tile' => $tile, 'type' => 'bugang'];
        $state['currentPlayer'] = $myPos;

        // 记录杠牌鸡
        $engine->recordGangChicken($myPos, $tile);

        // 补杠后从牌墙末尾补牌
        if ($state['drawIndex'] < count($state['deck'])) {
            $replacementTile = (int)$state['deck'][$state['drawIndex']];
            $state['hands'][$myPos][] = $replacementTile;
            $state['drawIndex']++;
            sort($state['hands'][$myPos]);
            $state['lastDrawnTile'] = ['player' => $myPos, 'tile' => $replacementTile];
        }
        $state['turnDrawn'] = true;

        // 抢杠胡检查
        $state['activeActions'] = $engine->checkRobGangActions($myPos, $tile, $players);
        break;

    case 'ting':
        if ($state['currentPlayer'] !== $myPos) json(['ok' => false, 'error' => '还没到你']);
        if (in_array($myPos, $state['tingPlayers'] ?? [], true)) json(['ok' => false, 'error' => '已经报听']);
        if (!$engine->isPlayerTing($myPos)) json(['ok' => false, 'error' => '当前未听牌，不能报听']);

        $tingTiles = $engine->getTingTiles($myPos);
        if (empty($tingTiles)) json(['ok' => false, 'error' => '当前未听牌，不能报听']);

        $state['tingPlayers'][] = $myPos;
        $state['tingTiles'][$myPos] = $tingTiles;

        // 报听后若已摸到非胡牌，必须打出
        if (!empty($state['hands'][$myPos])) {
            $lastDrawn = $state['hands'][$myPos][count($state['hands'][$myPos]) - 1];
            if (!in_array($lastDrawn, $tingTiles, true)) {
                $state['mustDiscardTile'] = ['player' => $myPos, 'tile' => $lastDrawn];
            }
        }
        break;

    case 'hu':
        $state['settled'] = true;
        $last = $state['lastDiscard'] ?? null;
        $lastGang = $state['lastGang'] ?? null;
        $winningTile = null;
        $isSelfDraw = false;
        $isHotPao = false;
        $isRobGang = false;
        $hotPaoPlayer = null;
        $robbedPlayer = null;

        // 判定胡牌来源
        if ($lastGang && ($lastGang['type'] ?? '') === 'bugang') {
            // 抢杠胡
            $isRobGang = true;
            $robbedPlayer = (int)$lastGang['player'];
            $winningTile = (int)$lastGang['tile'];
        } elseif ($last && $lastGang && (int)$lastGang['player'] === (int)$last['player']) {
            // 热炮：杠后立即出牌被胡
            $isHotPao = true;
            $hotPaoPlayer = (int)$last['player'];
            $winningTile = (int)$last['tile'];
        } elseif ($last) {
            $winningTile = (int)$last['tile'];
        } else {
            $isSelfDraw = true;
            if (!empty($state['canSelfDrawHu']) && $state['canSelfDrawHu']['player'] === $myPos) {
                $winningTile = (int)$state['canSelfDrawHu']['tile'];
            }
        }

        // 无豆必须自摸校验（热炮、抢杠胡除外）
        if (!$isSelfDraw && !$isHotPao && !$isRobGang) {
            $settings = $engine->getSettings();
            if (!empty($settings['rules']['requireMeldForDiscardHu']) && !$engine->hasMeld($myPos)) {
                json(['ok' => false, 'error' => '无豆不能胡点炮']);
            }
        }

        // 杀报：普通点炮者已报听，按报听番数结算
        $isKillTing = false;
        $tingPlayer = null;
        if (!$isSelfDraw && !$isHotPao && !$isRobGang && $last) {
            $discarder = (int)$last['player'];
            if (in_array($discarder, $state['tingPlayers'] ?? [], true)) {
                $isKillTing = true;
                $tingPlayer = $discarder;
            }
        }

        $state['winner'] = $myPos;
        $state['winningTile'] = $winningTile;
        $state['isSelfDraw'] = $isSelfDraw || $isRobGang;
        $state['activeActions'] = null;
        $state['lastDrawnTile'] = null;

        // 结算计算
        if ($isRobGang && $robbedPlayer !== null) {
            $settlement = $engine->buildRobGangSettlement($myPos, $robbedPlayer, $winningTile);
        } elseif ($isHotPao && $hotPaoPlayer !== null) {
            $settlement = $engine->buildHotPaoSettlement($myPos, $hotPaoPlayer, $winningTile);
        } elseif ($isKillTing && $tingPlayer !== null) {
            $settlement = $engine->buildKillTingSettlement($tingPlayer, $myPos, $winningTile);
            if ($settlement === null) {
                $settlement = $engine->calculateSettlement($myPos, $winningTile);
                $isKillTing = false;
            }
        } else {
            $settlement = $engine->calculateSettlement($myPos, $winningTile);
        }
        $state['settlement'] = $settlement;

        // 写入数据库结算记录
        $db->prepare("INSERT INTO " . TABLE_GAMES . " 
            (room_id, winner_uid, winner_name, fan_type, fan_multiplier, chicken_count, chicken_multiplier, 
             golden_chicken, full_house, is_self_draw, score_details)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([
                $roomId, $uid, '玩家', $settlement['fanType'], $settlement['fanMultiplier'],
                $settlement['chickenCount'], $settlement['chickenMultiplierReal'],
                $settlement['goldenChicken'] ? 1 : 0, $settlement['fullHouseChicken'] ? 1 : 0,
                $settlement['isSelfDraw'] ? 1 : 0, json_encode($settlement, JSON_UNESCAPED_UNICODE)
            ]);

        // 更新所有玩家豆子（按 scoreDeltas 赔付）
        $scoreDeltas = $settlement['scoreDeltas'] ?? [];
        foreach ($scoreDeltas as $pos => $delta) {
            $delta = (int)$delta;
            if ($delta === 0) continue;
            $targetUid = (int)($players[$pos]['uid'] ?? 0);
            if ($targetUid <= 0) continue;
            $db->prepare("INSERT INTO " . TABLE_USERS . " (uid, beans) VALUES (?, ?) ON DUPLICATE KEY UPDATE beans = beans + ?")
                ->execute([$targetUid, $delta, $delta]);
        }

        $db->prepare("UPDATE " . TABLE_ROOMS . " SET status = 'finished', state_json = ? WHERE id = ?")
            ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
        break;

    case 'pass':
        $state['activeActions'] = null;
        $engine->advanceTurn($players);
        break;

    default:
        json(['ok' => false, 'error' => '未知操作']);
}

if ($action !== 'hu') {
    $db->prepare("UPDATE " . TABLE_ROOMS . " SET state_json = ?, updated_at = NOW() WHERE id = ?")
        ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
}

// P1a: 过滤手牌，仅返回当前玩家的完整手牌
filterHands($state, $players, $uid);

json(['ok' => true, 'state' => $state]);
