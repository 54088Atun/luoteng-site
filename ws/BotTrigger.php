<?php
/**
 * BotTrigger - AI 自动出牌触发器
 *
 * 职责：在每次状态广播后检查是否有 AI 需要自动行动，并通过 Workerman Timer
 * 延迟触发 AI 的摸牌 / 出牌 / 碰 / 杠 / 胡，模拟真实玩家节奏。
 *
 * 关键设计：
 * 1. checkAndTrigger 是唯一入口（由 MessageHandler 在玩家操作后调用），负责
 *    判断当前回合是否轮到 AI，并防重触发。
 * 2. 碰 / 杠后 AI 只出牌不摸牌（executeBotDiscardOnly），修复原实现的"多摸一张"。
 * 3. AI 摸牌后执行自摸胡判断（canHu）。
 * 4. AI 响应 activeActions 时优先 hu > gang > pong。
 */

require_once __DIR__ . '/../api/mj/config.php';
require_once __DIR__ . '/../api/mj/GameEngine.php';

class BotTrigger
{
    /** @var RoomManager */
    private RoomManager $roomManager;

    /** @var array 防重标记：key => true */
    private array $pendingTimers = [];

    public function __construct(RoomManager $roomManager)
    {
        $this->roomManager = $roomManager;
    }

    /**
     * 主入口：检查当前回合是否需要 AI 行动
     * @param string $roomId
     */
    public function checkAndTrigger(string $roomId): void
    {
        $state = $this->roomManager->getRoomState($roomId);
        if (!$state || !empty($state['settled'])) {
            return;
        }

        // 有可响应动作时，让能响应的 AI 处理
        if (!empty($state['activeActions'])) {
            $this->checkActionBots($roomId, $state);
            return;
        }

        $playerIndex = (int)($state['currentPlayer'] ?? -1);
        if ($playerIndex < 0 || !$this->roomManager->isBot($roomId, $playerIndex)) {
            return;
        }

        // 防重：同一 AI 同一 turnCount 只触发一次
        $turnCount = (int)($state['turnCount'] ?? 0);
        $key = "turn:{$roomId}:{$playerIndex}:{$turnCount}";
        if (isset($this->pendingTimers[$key])) {
            return;
        }
        $this->pendingTimers[$key] = true;

        \Workerman\Timer::add(mt_rand(500, 1200) / 1000, function () use ($roomId, $playerIndex, $key) {
            unset($this->pendingTimers[$key]);

            $st = $this->roomManager->getRoomState($roomId);
            if (!$st || !empty($st['settled'])) {
                return;
            }
            if ((int)($st['currentPlayer'] ?? -1) !== $playerIndex) {
                return;
            }
            if (!empty($st['activeActions'])) {
                return;
            }

            // 已摸牌则直接出牌，否则执行摸牌+出牌
            if (!empty($st['turnDrawn'])) {
                $this->executeBotDiscardOnly($roomId, $playerIndex, $st);
            } else {
                $this->executeBotTurn($roomId, $playerIndex, $st);
            }
        }, [], false);
    }

    /**
     * 处理 activeActions 中的 AI 响应（碰 / 杠 / 胡）
     */
    private function checkActionBots(string $roomId, array $state): void
    {
        $actions = $state['activeActions'] ?? [];
        if (empty($actions)) {
            return;
        }

        // 全局只选一个优先级最高的 AI 响应：hu > gang > pong（一张牌仅一个响应者）
        $priority = ['hu' => 3, 'gang' => 2, 'pong' => 1];
        $best = null;

        foreach ($actions as $act) {
            $idx = (int)($act['player'] ?? -1);
            if ($idx < 0 || !$this->roomManager->isBot($roomId, $idx)) {
                continue;
            }
            if ($best === null || ($priority[$act['type'] ?? ''] ?? 0) > ($priority[$best['type'] ?? ''] ?? 0)) {
                $best = $act;
            }
        }

        if ($best !== null) {
            $this->scheduleBotAction($roomId, (int)$best['player'], $best);
        }
    }

    /**
     * 延迟执行单个 AI 响应动作
     */
    private function scheduleBotAction(string $roomId, int $idx, array $act): void
    {
        $state = $this->roomManager->getRoomState($roomId);
        $turnCount = (int)($state['turnCount'] ?? 0);
        $key = "act:{$roomId}:{$idx}:{$turnCount}:{$act['type']}";
        if (isset($this->pendingTimers[$key])) {
            return;
        }
        $this->pendingTimers[$key] = true;

        \Workerman\Timer::add(mt_rand(400, 900) / 1000, function () use ($roomId, $idx, $act, $key) {
            unset($this->pendingTimers[$key]);

            $st = $this->roomManager->getRoomState($roomId);
            if (!$st || !empty($st['settled'])) {
                return;
            }

            // 确认该动作仍在 activeActions 中（可能已被其他 AI 抢先处理）
            $found = false;
            foreach ($st['activeActions'] ?? [] as $a) {
                if ((int)$a['player'] === $idx && $a['type'] === $act['type']) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return;
            }

            switch ($act['type']) {
                case 'hu':
                    $this->executeBotHu($roomId, $idx, $st);
                    break;
                case 'gang':
                    $this->executeBotGang($roomId, $idx, $st);
                    break;
                case 'pong':
                    $this->executeBotPeng($roomId, $idx, $st);
                    break;
            }
        }, [], false);
    }

    /**
     * AI 正常回合：摸牌 → 自摸判断 → 报听判断 → 出牌
     */
    private function executeBotTurn(string $roomId, int $playerIndex, array $state): void
    {
        $players = $this->roomManager->getPlayers($roomId);
        $engine = new GameEngine($state);

        // 报听后由系统代为摸打，此处不处理
        if (in_array($playerIndex, $state['tingPlayers'] ?? [], true)) {
            return;
        }

        // 摸牌
        $drawn = null;
        if (($state['drawIndex'] ?? 0) < count($state['deck'] ?? [])) {
            $drawn = (int)$state['deck'][$state['drawIndex']];
            $state['hands'][$playerIndex][] = $drawn;
            $state['drawIndex']++;
            sort($state['hands'][$playerIndex]);
            $state['lastDrawnTile'] = ['player' => $playerIndex, 'tile' => $drawn];
            $state['turnCount'] = (int)($state['turnCount'] ?? 0) + 1;
            $state['turnDrawn'] = true;
        }

        // 牌墙已空：荒庄结算
        if ($drawn === null) {
            $this->handleDrawSettlement($roomId, $playerIndex, $state);
            return;
        }

        // 补杠判断：有碰副露且摸到/持有第四张时优先补杠
        $bugangTile = $this->findBuGangTile($state, $playerIndex);
        if ($bugangTile !== null) {
            $didBuGang = $this->executeBotBuGang($roomId, $playerIndex, $state, $bugangTile);
            if ($didBuGang) {
                return;
            }
        }

        // 自摸胡判断（展开副露后判断，兼容碰/杠过的 AI）
        $fullTiles = $state['hands'][$playerIndex] ?? [];
        foreach ($state['melds'][$playerIndex] ?? [] as $m) {
            $fullTiles = array_merge($fullTiles, (array)($m['tiles'] ?? []));
        }
        if ($engine->canHu($fullTiles)) {
            $this->executeBotHu($roomId, $playerIndex, $state, true, $drawn);
            return;
        }

        // 报听判断：听牌后自动报听并锁定手牌
        if ($engine->isPlayerTing($playerIndex)) {
            $this->executeBotTing($roomId, $playerIndex, $state, $drawn);
            return;
        }

        $this->doBotDiscard($roomId, $playerIndex, $state, $players);
    }

    /**
     * 查找 AI 可补杠的牌（已有碰副露且手牌有第四张）
     */
    private function findBuGangTile(array $state, int $playerIndex): ?int
    {
        $hand = $state['hands'][$playerIndex] ?? [];
        $handCount = array_count_values($hand);
        foreach (($state['melds'][$playerIndex] ?? []) as $m) {
            if (($m['type'] ?? '') === 'pong' && count($m['tiles'] ?? []) === 3) {
                $tile = $m['tiles'][0];
                if (!empty($handCount[$tile])) {
                    return $tile;
                }
            }
        }
        return null;
    }

    /**
     * AI 执行补杠
     * @return bool 是否继续流程（true=已广播，false=继续正常出牌）
     */
    private function executeBotBuGang(string $roomId, int $playerIndex, array $state, int $tile): bool
    {
        $players = $this->roomManager->getPlayers($roomId);
        $engine = new GameEngine($state);

        // 报听后不能补杠
        if (in_array($playerIndex, $state['tingPlayers'] ?? [], true)) {
            return false;
        }

        // 查找已有的碰副露
        $pongIdx = -1;
        foreach (($state['melds'][$playerIndex] ?? []) as $idx => $m) {
            if (($m['type'] ?? '') === 'pong' && count($m['tiles'] ?? []) === 3 && $m['tiles'][0] === $tile) {
                $pongIdx = $idx;
                break;
            }
        }
        if ($pongIdx < 0) {
            return false;
        }

        // 移除手牌中一张
        $hand = $state['hands'][$playerIndex] ?? [];
        for ($i = count($hand) - 1; $i >= 0; $i--) {
            if ($hand[$i] === $tile) {
                array_splice($hand, $i, 1);
                break;
            }
        }
        $state['hands'][$playerIndex] = $hand;

        // 升级副露为杠
        $state['melds'][$playerIndex][$pongIdx] = ['type' => 'gang', 'tiles' => [$tile, $tile, $tile, $tile], 'from' => ($state['melds'][$playerIndex][$pongIdx]['from'] ?? null)];
        $state['lastDiscard'] = null;
        $state['lastGang'] = ['player' => $playerIndex, 'tile' => $tile, 'type' => 'bugang'];
        $state['currentPlayer'] = $playerIndex;

        // 记录杠牌鸡
        $engine->recordGangChicken($playerIndex, $tile);

        // 补杠后从牌墙末尾补牌
        if (($state['drawIndex'] ?? 0) < count($state['deck'] ?? [])) {
            $replacementTile = (int)$state['deck'][$state['drawIndex']];
            $state['hands'][$playerIndex][] = $replacementTile;
            $state['drawIndex']++;
            sort($state['hands'][$playerIndex]);
            $state['lastDrawnTile'] = ['player' => $playerIndex, 'tile' => $replacementTile];
        }
        $state['turnDrawn'] = true;

        // 抢杠胡检查
        $state['activeActions'] = $engine->checkRobGangActions($playerIndex, $tile, $players);

        $this->roomManager->updateRoomState($roomId, $state);
        $this->roomManager->broadcastStateSync($roomId, $state, $players);

        echo "[BotTrigger] AI position={$playerIndex} 补杠 tile={$tile}, activeActions=" . json_encode($state['activeActions'], JSON_UNESCAPED_UNICODE) . "\n";

        // 有人能抢杠，等待响应
        if (!empty($state['activeActions'])) {
            $this->checkActionBots($roomId, $state);
            return true;
        }

        // 无人抢杠，继续出牌
        $this->scheduleBotDiscard($roomId, $playerIndex);
        return true;
    }

    /**
     * 荒庄结算（AI 摸牌触发或流程兜底）
     */
    private function handleDrawSettlement(string $roomId, int $playerIndex, array $state): void
    {
        $players = $this->roomManager->getPlayers($roomId);
        $engine = new GameEngine($state);

        if (!$engine->settleIfExhausted($players)) {
            // 保险：理论上不会走到这里
            echo "[BotTrigger] AI position={$playerIndex} 触发荒庄但牌墙未空\n";
            return;
        }

        $settlement = $state['settlement'];
        $db = db();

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
            $targetUid = $this->roomManager->getUidByIndex($roomId, $pos);
            if ($targetUid === null) continue;
            $db->prepare("INSERT INTO " . TABLE_USERS . " (uid, beans) VALUES (?, ?) ON DUPLICATE KEY UPDATE beans = beans + ?")
                ->execute([$targetUid, $score, $score]);
        }

        $this->roomManager->updateRoomStatus($roomId, 'finished');
        $this->roomManager->updateRoomState($roomId, $state);
        $this->roomManager->broadcastStateSync($roomId, $state, $players, 'finished');

        echo "[BotTrigger] AI position={$playerIndex} 荒庄结算 " . json_encode($settlement, JSON_UNESCAPED_UNICODE) . "\n";
    }

    /**
     * 碰 / 杠后 AI 只出牌不摸牌
     */
    private function executeBotDiscardOnly(string $roomId, int $playerIndex, array $state): void
    {
        $players = $this->roomManager->getPlayers($roomId);
        $this->doBotDiscard($roomId, $playerIndex, $state, $players);
    }

    /**
     * AI 报听：锁定手牌，摸到非胡牌必须打出
     */
    private function executeBotTing(string $roomId, int $playerIndex, array $state, ?int $drawn): void
    {
        $engine = new GameEngine($state);
        $players = $this->roomManager->getPlayers($roomId);

        $tingTiles = $engine->getTingTiles($playerIndex);
        if (empty($tingTiles)) {
            // 不应发生，兜底正常出牌
            $this->doBotDiscard($roomId, $playerIndex, $state, $players);
            return;
        }

        $state['tingPlayers'][] = $playerIndex;
        $state['tingTiles'][$playerIndex] = $tingTiles;

        // 刚摸到的牌是胡牌，直接自摸胡
        if ($drawn !== null && in_array($drawn, $tingTiles, true)) {
            $this->executeBotHu($roomId, $playerIndex, $state, true, $drawn);
            return;
        }

        // 刚摸到的非胡牌必须打出
        if ($drawn !== null) {
            $state['mustDiscardTile'] = ['player' => $playerIndex, 'tile' => $drawn];
        }

        $this->roomManager->updateRoomState($roomId, $state);
        $this->roomManager->broadcastStateSync($roomId, $state, $players);

        echo "[BotTrigger] AI position={$playerIndex} 报听 tiles=" . json_encode($tingTiles, JSON_UNESCAPED_UNICODE) . "\n";

        if ($drawn !== null) {
            $this->doBotDiscard($roomId, $playerIndex, $state, $players);
        }
    }

    /**
     * 公共出牌逻辑：选牌 → 落状态 → 广播 → 递归
     */
    private function doBotDiscard(string $roomId, int $playerIndex, array $state, array $players): void
    {
        $engine = new GameEngine($state);

        $hand = $state['hands'][$playerIndex] ?? [];
        $melds = $state['melds'][$playerIndex] ?? [];

        // 报听后必须打出系统指定的摸到的牌
        $mustDiscard = $state['mustDiscardTile'] ?? null;
        if ($mustDiscard && $mustDiscard['player'] === $playerIndex) {
            $tileToDiscard = $mustDiscard['tile'];
            unset($state['mustDiscardTile']);
        } else {
            $tileToDiscard = $engine->selectDiscard($hand, $melds, 'normal');
            if ($tileToDiscard === 0 || $tileToDiscard === null || !in_array($tileToDiscard, $hand, true)) {
                $tileToDiscard = $hand[0] ?? null;
            }
        }

        if ($tileToDiscard === null || $tileToDiscard === 0) {
            echo "[BotTrigger] AI position={$playerIndex} 手牌为空，无法出牌\n";
            return;
        }

        $idx = array_search($tileToDiscard, $hand, true);
        if ($idx === false) {
            return;
        }
        array_splice($hand, $idx, 1);
        $state['hands'][$playerIndex] = $hand;
        $state['discards'][$playerIndex][] = $tileToDiscard;
        $state['lastDiscard'] = ['tile' => $tileToDiscard, 'player' => $playerIndex];
        $state['lastDrawnTile'] = null;

        // 仅杠后立即出牌保留 lastGang（热炮），否则清除
        $lastGang = $state['lastGang'] ?? null;
        if (!$lastGang || (int)$lastGang['player'] !== $playerIndex) {
            $state['lastGang'] = null;
        }

        // 冲锋鸡判定
        $fixedChickens = [301, 208];
        if (empty($state['firstDiscardTracked'][$playerIndex]) && in_array($tileToDiscard, $fixedChickens, true)) {
            $state['firstDiscardTracked'][$playerIndex] = true;
            $state['rushChickens'][$playerIndex][] = $tileToDiscard;
        }

        // 检查其他玩家响应
        $state['activeActions'] = $engine->checkActions($playerIndex, $players);
        $state['turnDrawn'] = false; // 出牌后轮到下家摸牌

        $this->roomManager->updateRoomState($roomId, $state);
        $this->roomManager->broadcastStateSync($roomId, $state, $players);

        $actDesc = empty($state['activeActions'])
            ? '无'
            : json_encode($state['activeActions'], JSON_UNESCAPED_UNICODE);
        echo "[BotTrigger] AI position={$playerIndex} 出牌 tile={$tileToDiscard}, activeActions={$actDesc}\n";

        // 递归推进
        if (!empty($state['activeActions'])) {
            $this->checkActionBots($roomId, $state);
        } else {
            $this->checkAndTrigger($roomId);
        }
    }

    /**
     * 碰后延迟出牌（碰不摸牌、不补牌）
     */
    private function scheduleBotDiscard(string $roomId, int $playerIndex): void
    {
        \Workerman\Timer::add(mt_rand(400, 900) / 1000, function () use ($roomId, $playerIndex) {
            $st = $this->roomManager->getRoomState($roomId);
            if (!$st || !empty($st['settled'])) {
                return;
            }
            if ((int)($st['currentPlayer'] ?? -1) !== $playerIndex) {
                return;
            }
            if (!empty($st['activeActions'])) {
                return;
            }
            $this->executeBotDiscardOnly($roomId, $playerIndex, $st);
        }, [], false);
    }

    /**
     * AI 碰（响应 activeActions 的 pong）
     */
    private function executeBotPeng(string $roomId, int $playerIndex, array $state): void
    {
        $last = $state['lastDiscard'] ?? null;
        if (!$last || (int)$last['player'] === $playerIndex) {
            return;
        }
        $tile = (int)$last['tile'];

        $hand = $state['hands'][$playerIndex] ?? [];
        $same = array_filter($hand, fn($t) => $t === $tile);
        if (count($same) < 2) {
            return;
        }

        $removed = 0;
        for ($i = count($hand) - 1; $i >= 0 && $removed < 2; $i--) {
            if ($hand[$i] === $tile) {
                array_splice($hand, $i, 1);
                $removed++;
            }
        }
        $state['hands'][$playerIndex] = $hand;
        $state['melds'][$playerIndex][] = ['type' => 'pong', 'tiles' => [$tile, $tile, $tile], 'from' => (int)$last['player']];
        $state['lastDiscard'] = null;
        $state['lastDrawnTile'] = null;
        $state['currentPlayer'] = $playerIndex;
        $state['activeActions'] = null;
        $state['turnDrawn'] = true; // 碰后进入出牌阶段

        $players = $this->roomManager->getPlayers($roomId);
        $this->roomManager->updateRoomState($roomId, $state);
        $this->roomManager->broadcastStateSync($roomId, $state, $players);

        echo "[BotTrigger] AI position={$playerIndex} 碰 tile={$tile}\n";

        // 碰后只出牌不摸牌
        $this->scheduleBotDiscard($roomId, $playerIndex);
    }

    /**
     * AI 杠（响应 activeActions 的 gang，杠后补一张牌再出牌）
     */
    private function executeBotGang(string $roomId, int $playerIndex, array $state): void
    {
        $last = $state['lastDiscard'] ?? null;
        if (!$last || (int)$last['player'] === $playerIndex) {
            return;
        }
        $tile = (int)$last['tile'];

        $hand = $state['hands'][$playerIndex] ?? [];
        $same = array_filter($hand, fn($t) => $t === $tile);
        if (count($same) < 3) {
            return;
        }

        $removed = 0;
        for ($i = count($hand) - 1; $i >= 0 && $removed < 3; $i--) {
            if ($hand[$i] === $tile) {
                array_splice($hand, $i, 1);
                $removed++;
            }
        }
        $state['hands'][$playerIndex] = $hand;
        $state['melds'][$playerIndex][] = ['type' => 'gang', 'tiles' => [$tile, $tile, $tile, $tile], 'from' => (int)$last['player']];
        $state['lastDiscard'] = null;
        $state['currentPlayer'] = $playerIndex;
        $state['activeActions'] = null;
        $state['lastGang'] = ['player' => $playerIndex, 'tile' => $tile, 'type' => 'ming'];

        // 记录杠牌鸡
        $engine->recordGangChicken($playerIndex, $tile);

        // 大明杠补牌
        if (($state['drawIndex'] ?? 0) < count($state['deck'] ?? [])) {
            $replacementTile = (int)$state['deck'][$state['drawIndex']];
            $state['hands'][$playerIndex][] = $replacementTile;
            $state['drawIndex']++;
            sort($state['hands'][$playerIndex]);
            $state['lastDrawnTile'] = ['player' => $playerIndex, 'tile' => $replacementTile];
        }
        $state['turnDrawn'] = true; // 杠后补牌，进入出牌阶段

        $players = $this->roomManager->getPlayers($roomId);
        $this->roomManager->updateRoomState($roomId, $state);
        $this->roomManager->broadcastStateSync($roomId, $state, $players);

        echo "[BotTrigger] AI position={$playerIndex} 杠 tile={$tile}\n";

        // 杠后只出牌不摸牌（补牌已在上面完成）
        $this->scheduleBotDiscard($roomId, $playerIndex);
    }

    /**
     * AI 胡牌（点炮胡 / 自摸胡）
     */
    private function executeBotHu(string $roomId, int $playerIndex, array $state, bool $isSelfDraw = false, ?int $winningTile = null): void
    {
        $last = $state['lastDiscard'] ?? null;
        $lastGang = $state['lastGang'] ?? null;
        if ($winningTile === null) {
            $winningTile = $last ? (int)$last['tile'] : null;
        }

        // 热炮 / 抢杠胡判定
        $isHotPao = false;
        $isRobGang = false;
        $hotPaoPlayer = null;
        $robbedPlayer = null;
        if (!$isSelfDraw && $lastGang) {
            if (($lastGang['type'] ?? '') === 'bugang') {
                $isRobGang = true;
                $robbedPlayer = (int)$lastGang['player'];
                $winningTile = (int)$lastGang['tile'];
            } elseif ((int)$lastGang['player'] === (int)$last['player']) {
                $isHotPao = true;
                $hotPaoPlayer = (int)$last['player'];
            }
        }

        $state['settled'] = true;
        $state['winner'] = $playerIndex;
        $state['winningTile'] = $winningTile;
        $state['isSelfDraw'] = $isSelfDraw || $isRobGang;
        $state['activeActions'] = null;
        $state['lastDrawnTile'] = null;

        $engine = new GameEngine($state);

        // 杀报：普通点炮者已报听，按报听番数结算（热炮/抢杠胡不算杀报）
        $isKillTing = false;
        $tingPlayer = null;
        if (!$isSelfDraw && !$isHotPao && !$isRobGang && $last) {
            $discarder = (int)$last['player'];
            if (in_array($discarder, $state['tingPlayers'] ?? [], true)) {
                $isKillTing = true;
                $tingPlayer = $discarder;
            }
        }

        // 结算计算
        if ($isRobGang && $robbedPlayer !== null) {
            $settlement = $engine->buildRobGangSettlement($playerIndex, $robbedPlayer, $winningTile);
        } elseif ($isHotPao && $hotPaoPlayer !== null) {
            $settlement = $engine->buildHotPaoSettlement($playerIndex, $hotPaoPlayer, $winningTile);
        } elseif ($isKillTing && $tingPlayer !== null) {
            $settlement = $engine->calculateTingSettlement($tingPlayer);
            if ($settlement === null) {
                $settlement = $engine->calculateSettlement($playerIndex, $winningTile);
                $isKillTing = false;
            } else {
                $settlement['isKillTing'] = true;
                $settlement['killTingPlayer'] = $tingPlayer;
                $settlement['actualWinner'] = $playerIndex;
            }
        } else {
            $settlement = $engine->calculateSettlement($playerIndex, $winningTile);
        }
        $state['settlement'] = $settlement;

        $db = db();
        $players = $this->roomManager->getPlayers($roomId);
        $winnerUid = $this->roomManager->getUidByIndex($roomId, $playerIndex);

        $db->prepare("INSERT INTO " . TABLE_GAMES . " (room_id, winner_uid, winner_name, fan_type, fan_multiplier, chicken_count, chicken_multiplier, golden_chicken, full_house, is_self_draw, score_details) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([
                $roomId, $winnerUid, 'AI', $settlement['fanType'], $settlement['fanMultiplier'],
                $settlement['chickenCount'], $settlement['chickenMultiplierReal'],
                $settlement['goldenChicken'] ? 1 : 0, $settlement['fullHouseChicken'] ? 1 : 0,
                $settlement['isSelfDraw'] ? 1 : 0, json_encode($settlement, JSON_UNESCAPED_UNICODE)
            ]);

        // 按 scoreDeltas 赔付所有玩家
        $scoreDeltas = $settlement['scoreDeltas'] ?? [];
        foreach ($scoreDeltas as $pos => $delta) {
            $delta = (int)$delta;
            if ($delta === 0) continue;
            $targetUid = $this->roomManager->getUidByIndex($roomId, $pos);
            if ($targetUid === null) continue;
            $db->prepare("INSERT INTO " . TABLE_USERS . " (uid, beans) VALUES (?, ?) ON DUPLICATE KEY UPDATE beans = beans + ?")
                ->execute([$targetUid, $delta, $delta]);
        }

        $this->roomManager->updateRoomStatus($roomId, 'finished');
        $this->roomManager->updateRoomState($roomId, $state);
        $this->roomManager->broadcastStateSync($roomId, $state, $players, 'finished');

        echo "[BotTrigger] AI position={$playerIndex} 胡牌 tile={$winningTile} isSelfDraw=" . ($state['isSelfDraw'] ? 1 : 0) . "\n";
    }
}
