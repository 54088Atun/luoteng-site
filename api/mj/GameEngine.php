<?php
/**
 * GameEngine - 麻将游戏引擎（纯逻辑，无DB操作）
 *
 * 包含牌型判定、动作检测、结算计算等所有游戏状态逻辑。
 * 构造函数接受 state 引用，所有方法通过引用直接操作游戏状态。
 */

class GameEngine {
    /** @var array 游戏状态引用 */
    private $state;

    /**
     * @param array &$state 游戏状态数组（引用传递）
     */
    /** 默认房间规则配置 */
    private static array $defaultSettings = [
        'chickenAlgorithm' => 'x+1',
        'baseScore'        => 100,
        'fanMultipliers'   => [
            'pinghu'          => 1,
            'qidui'           => 4,
            'longQidui'       => 6,
            'haoHuaLongQidui' => 8,
            'daDuizi'         => 4,
            'qingYiSe'        => 6,
            'qingDaDuizi'     => 8,
            'tianHu'          => 20,
        ],
        'chicken' => [
            'flipAt'               => 'on_hu', // 翻鸡时机：start | on_hu
            'algorithm'            => 'x+1',   // 上下鸡算法
            'goldenTiles'          => [101, 308], // 幺鸡、八筒
            'goldenOneEnabled'     => true,    // 其他一（条一、筒一）是否算金鸡
            'goldenOneTiles'       => [201, 301],
            'goldenMultiplier'     => 2,       // 幺鸡/八筒倍率
            'goldenOneMultiplier'  => 2,       // 其他一倍率
            'multiplierPerChicken' => 0.5,
            'fullHouseMultiplier'  => 2,
            'fixedChickens'        => [301, 208], // 冲锋鸡
        ],
        'draw' => [
            'basePenalty' => 100,
        ],
        'enabledHands' => [
            'qidui'    => true,
            'qingYiSe' => true,
            'daDuizi'  => true,
            'tianHu'   => true,
        ],
        'rules' => [
            'requireMeldForDiscardHu' => true, // 无豆必须自摸
        ],
        'baoJi' => [
            'enabled' => true, // 未听者包鸡
        ],
        'gangChicken' => [
            'enabled' => true, // 杠牌鸡
        ],
    ];

    public function __construct(&$state) {
        $this->state = &$state;
    }

    /**
     * 初始化一局新游戏状态（支持首局/续局）
     * @param array      $players   玩家列表（按 position 排序）
     * @param array      $settings  房间规则设置
     * @param array|null $prevState 上一局状态（含 settlement.nextDealer 时连庄）
     * @return array 新游戏状态
     */
    public static function initNewGame(array $players, array $settings, ?array $prevState = null): array {
        $playerCount = count($players);

        // 生成牌墙 108 张
        $deck = [];
        for ($suit = 1; $suit <= 3; $suit++) {
            for ($num = 1; $num <= 9; $num++) {
                for ($i = 0; $i < 4; $i++) {
                    $deck[] = $suit * 100 + $num;
                }
            }
        }
        shuffle($deck);

        // 确定庄家：续局沿用上一局结算结果，首局随机
        $prevSettlement = $prevState['settlement'] ?? null;
        if (!empty($prevSettlement) && isset($prevSettlement['nextDealer']) && $prevSettlement['nextDealer'] >= 0 && $prevSettlement['nextDealer'] < $playerCount) {
            $dealer = (int)$prevSettlement['nextDealer'];
        } else {
            $dealer = array_rand($players);
        }

        $drawIdx = 0;
        $hands = [];
        $melds = [];
        $discards = [];
        foreach ($players as $i => $p) {
            $count = ($i === $dealer) ? 14 : 13;
            $hands[] = array_slice($deck, $drawIdx, $count);
            $drawIdx += $count;
            sort($hands[$i]);
            $melds[] = [];
            $discards[] = [];
        }

        $roundNo = 1;
        if (!empty($prevState['roundNo'])) {
            $roundNo = (int)$prevState['roundNo'] + 1;
        }

        return [
            'deck'                => $deck,
            'drawIndex'           => $drawIdx,
            'dealerIndex'         => $dealer,
            'currentPlayer'       => $dealer,
            'turnCount'           => 0,
            'roundNo'             => $roundNo,
            'hands'               => $hands,
            'melds'               => $melds,
            'discards'            => $discards,
            'lastDiscard'         => null,
            'flippedTile'         => null,
            'chickenTile'         => null,
            'goldenChicken'       => false,
            'rushChickens'        => [[], [], [], []],
            'firstDiscardTracked' => [false, false, false, false],
            'activeActions'       => null,
            'settled'             => false,
            'turnDrawn'           => true, // 庄家已多一张牌，视为已摸牌
            'canSelfDrawHu'       => null,
            'settings'            => $settings,
            // 报听/锁定手牌相关字段（D3 使用）
            'tingPlayers'         => [],
            'lockedHands'         => [],
            'tingTiles'           => [],
            'gangChickens'        => [[], [], [], []],
            'invalidGangs'        => [],
            'lastGang'            => null,
            'lastDrawnTile'       => null,
        ];
    }

    /**
     * 获取合并后的房间规则配置
     */
    public static function defaultSettings(): array {
        return self::$defaultSettings;
    }

    public function getSettings(): array {
        $s = $this->state['settings'] ?? [];
        if (!is_array($s)) $s = [];

        $defaults = self::$defaultSettings;
        // 兼容旧配置：顶层 chickenAlgorithm 映射到 chicken.algorithm
        if (!empty($s['chickenAlgorithm'])) {
            $defaults['chicken']['algorithm'] = $s['chickenAlgorithm'];
        }
        $merged = array_replace_recursive($defaults, $s);
        // 再次确保顶层 chickenAlgorithm 生效（当未传 chicken.algorithm 时）
        if (!empty($s['chickenAlgorithm']) && empty($s['chicken']['algorithm'])) {
            $merged['chicken']['algorithm'] = $s['chickenAlgorithm'];
        }
        return $merged;
    }

    // ============================================================
    // 鸡牌逻辑
    // ============================================================

    /**
     * 翻鸡牌（上下鸡）：有人胡牌后从牌墙下一张翻出，按算法确定鸡牌
     * @return bool 是否成功翻牌
     */
    public function flipChicken(): bool {
        if (!empty($this->state['flippedTile'])) {
            return true; // 已经翻过
        }
        $settings = $this->getSettings();
        if (($settings['chicken']['flipAt'] ?? 'on_hu') !== 'on_hu') {
            return false; // 开局翻鸡，不在此处翻
        }
        $drawIndex = $this->state['drawIndex'] ?? 0;
        $deck = $this->state['deck'] ?? [];
        if ($drawIndex >= count($deck)) {
            return false; // 牌墙已空
        }
        $flippedTile = (int)$deck[$drawIndex];
        $this->state['drawIndex'] = $drawIndex + 1;
        $this->state['flippedTile'] = $flippedTile;

        $suit = intdiv($flippedTile, 100);
        $num = $flippedTile % 100;
        $algo = $settings['chicken']['algorithm'] ?? 'x+1';
        $chickenNum = ($algo === 'x-1') ? ($num === 1 ? 9 : $num - 1) : ($num === 9 ? 1 : $num + 1);
        $this->state['chickenTile'] = $suit * 100 + $chickenNum;
        $this->state['goldenChicken'] = $this->isGoldenTile($flippedTile, $settings);
        return true;
    }

    /**
     * 判断翻出的牌是否为金鸡
     */
    private function isGoldenTile(int $tile, array $settings): bool {
        $cfg = $settings['chicken'];
        if (in_array($tile, $cfg['goldenTiles'] ?? [], true)) return true;
        if (!empty($cfg['goldenOneEnabled']) && in_array($tile, $cfg['goldenOneTiles'] ?? [], true)) return true;
        return false;
    }

    /**
     * 获取当前生效的鸡牌列表（固定鸡 + 翻出的鸡）
     */
    public function getChickenTiles(): array {
        $settings = $this->getSettings();
        $chickens = $settings['chicken']['fixedChickens'] ?? [];
        if (!empty($this->state['chickenTile'])) {
            $chickens[] = (int)$this->state['chickenTile'];
        }
        return array_values(array_unique($chickens));
    }

    /**
     * 判断一张牌是否为当前鸡牌
     */
    public function isChickenTile(int $tile): bool {
        return in_array($tile, $this->getChickenTiles(), true);
    }

    /**
     * 记录杠牌鸡：每次玩家杠牌时调用
     */
    public function recordGangChicken(int $player, int $tile): void {
        if (!isset($this->state['gangChickens']) || !is_array($this->state['gangChickens'])) {
            $this->state['gangChickens'] = [[], [], [], []];
        }
        $this->state['gangChickens'][$player][] = $tile;
    }

    /**
     * 计算某玩家已亮出的鸡牌数量（弃牌 + 副露，热炮/抢杠失效的杠不计入）
     * 注：杠牌鸡已包含在副露中，不再额外重复计数
     */
    public function countExposedChickens(int $player): int {
        $chickens = $this->getChickenTiles();
        $invalidMap = $this->buildInvalidGangMap($player);
        $count = 0;
        foreach (($this->state['discards'][$player] ?? []) as $t) {
            if (in_array($t, $chickens, true)) $count++;
        }
        foreach (($this->state['melds'][$player] ?? []) as $meld) {
            foreach ($meld['tiles'] ?? [] as $t) {
                if (in_array($t, $chickens, true)) {
                    if (!empty($invalidMap[$t])) {
                        $invalidMap[$t]--;
                        continue;
                    }
                    $count++;
                }
            }
        }
        return $count;
    }

    /**
     * 获取某玩家已亮出的鸡牌明细
     */
    public function getExposedChickenTiles(int $player): array {
        $chickens = $this->getChickenTiles();
        $invalidMap = $this->buildInvalidGangMap($player);
        $tiles = [];
        foreach (($this->state['discards'][$player] ?? []) as $t) {
            if (in_array($t, $chickens, true)) $tiles[] = $t;
        }
        foreach (($this->state['melds'][$player] ?? []) as $meld) {
            foreach ($meld['tiles'] ?? [] as $t) {
                if (in_array($t, $chickens, true)) {
                    if (!empty($invalidMap[$t])) {
                        $invalidMap[$t]--;
                        continue;
                    }
                    $tiles[] = $t;
                }
            }
        }
        return $tiles;
    }

    /**
     * 计算杠牌鸡数量（仅用于结算展示）
     */
    public function countGangChickenTiles(int $player): int {
        $chickens = $this->getChickenTiles();
        $invalidMap = $this->buildInvalidGangMap($player);
        $count = 0;
        foreach (($this->state['melds'][$player] ?? []) as $meld) {
            if (($meld['type'] ?? '') !== 'gang') continue;
            foreach ($meld['tiles'] ?? [] as $t) {
                if (in_array($t, $chickens, true)) {
                    if (!empty($invalidMap[$t])) {
                        $invalidMap[$t]--;
                        continue;
                    }
                    $count++;
                }
            }
        }
        return $count;
    }

    /**
     * 构建失效杠牌映射：player => [tile => 剩余扣除张数]
     */
    private function buildInvalidGangMap(int $player): array {
        $map = [];
        foreach (($this->state['invalidGangs'] ?? []) as $ig) {
            $p = $ig['player'] ?? -1;
            $t = $ig['tile'] ?? 0;
            if ($p === $player && $t > 0) {
                $map[$t] = ($map[$t] ?? 0) + 4; // 一个杠含 4 张
            }
        }
        return $map;
    }

    /**
     * 计算包鸡赔付（未听者向听者赔付已亮出的鸡牌）
     * @param int $winnerIdx 作为听牌基准的获胜玩家 position
     * @return array ['deltas'=>[...], 'details'=>[...], 'unit'=>int]
     */
    public function calculateBaoJiDeltas(int $winnerIdx): array {
        $playerCount = count($this->state['hands'] ?? []);
        $deltas = array_fill(0, $playerCount, 0);
        $details = [];
        $settings = $this->getSettings();
        if (empty($settings['baoJi']['enabled']) || $playerCount === 0) {
            return ['deltas' => $deltas, 'details' => $details, 'unit' => 0];
        }

        $tingPositions = [];
        for ($i = 0; $i < $playerCount; $i++) {
            if ($i === $winnerIdx || in_array($i, $this->state['tingPlayers'] ?? [], true)) {
                $tingPositions[] = $i;
            }
        }
        $tingPositions = array_values(array_unique($tingPositions));
        if (empty($tingPositions)) {
            return ['deltas' => $deltas, 'details' => $details, 'unit' => 0];
        }

        $baseBeans = (int)$settings['baseScore'];
        $chickenCfg = $settings['chicken'];
        $perChickenUnit = $baseBeans * (float)($chickenCfg['multiplierPerChicken'] ?? 0.5);
        if (!empty($this->state['goldenChicken'])) {
            $gm = (float)($chickenCfg['goldenMultiplier'] ?? 2);
            if (!empty($chickenCfg['goldenOneEnabled']) && in_array($this->state['flippedTile'], $chickenCfg['goldenOneTiles'] ?? [], true)) {
                $gm = (float)($chickenCfg['goldenOneMultiplier'] ?? $gm);
            }
            $perChickenUnit *= $gm;
        }
        $perChickenUnit = (int)round($perChickenUnit);

        foreach (range(0, $playerCount - 1) as $p) {
            if (in_array($p, $tingPositions, true)) continue;
            $exposed = $this->countExposedChickens($p);
            if ($exposed <= 0) continue;
            $payPerTing = $exposed * $perChickenUnit;
            foreach ($tingPositions as $t) {
                $deltas[$p] -= $payPerTing;
                $deltas[$t] += $payPerTing;
            }
            $details[] = [
                'from' => $p,
                'exposed' => $exposed,
                'tiles' => $this->getExposedChickenTiles($p),
                'perTing' => $payPerTing,
                'tingPositions' => $tingPositions,
            ];
        }

        return ['deltas' => $deltas, 'details' => $details, 'unit' => $perChickenUnit];
    }

    // ============================================================
    // 动作检测
    // ============================================================

    /**
     * 判断玩家是否已有副露（碰/杠），用于“无豆必须自摸”
     */
    public function hasMeld(int $player): bool {
        return !empty($this->state['melds'][$player]);
    }

    /**
     * 检查某玩家出牌后，其他玩家可执行的动作（胡/杠/碰）
     * 若无可用动作，自动推进到下一玩家回合
     *
     * @param int   $fromPlayer 出牌玩家的 position
     * @param array $players    玩家列表（含 is_bot）
     * @return array|null 动作列表 [{player, type, tile?}]，无动作返回 null
     */
    public function checkActions($fromPlayer, $players) {
        $last = $this->state['lastDiscard'];
        if (!$last) return null;
        $tile = $last['tile'];
        $actions = [];

        $settings = $this->getSettings();
        $requireMeld = !empty($settings['rules']['requireMeldForDiscardHu']);

        // 热炮：本张是玩家杠后立即打出的牌
        $lastGang = $this->state['lastGang'] ?? null;
        $isHotPao = $lastGang && (int)$lastGang['player'] === $fromPlayer;

        for ($i = 0; $i < count($players); $i++) {
            if ($i === $fromPlayer) continue;
            $hand = $this->state['hands'][$i];
            $same = array_filter($hand, fn($t) => $t === $tile);
            $sameCount = count($same);

            // 胡（点炮）
            if ($this->canHu(array_merge($hand, [$tile]))) {
                // 无豆必须自摸：没有副露的玩家不能胡点炮（热炮/抢杠除外）
                if (!$requireMeld || $this->hasMeld($i) || $isHotPao) {
                    $action = ['player' => $i, 'type' => 'hu'];
                    if ($isHotPao) {
                        $action['hotPao'] = true;
                    }
                    $actions[] = $action;
                }
            }
            // 杠
            if ($sameCount >= 3) {
                $actions[] = ['player' => $i, 'type' => 'gang', 'tile' => $tile];
            }
            // 碰
            if ($sameCount >= 2) {
                $actions[] = ['player' => $i, 'type' => 'pong'];
            }
        }

        if (empty($actions)) {
            $this->advanceTurn($players);
            return null;
        }
        return $actions;
    }

    /**
     * 检查补杠后可被抢胡的玩家
     * @param int   $gangPlayer 执行补杠的玩家
     * @param int   $tile       补杠的牌
     * @param array $players    玩家列表
     * @return array|null
     */
    public function checkRobGangActions(int $gangPlayer, int $tile, array $players) {
        $actions = [];
        $settings = $this->getSettings();
        $requireMeld = !empty($settings['rules']['requireMeldForDiscardHu']);

        for ($i = 0; $i < count($players); $i++) {
            if ($i === $gangPlayer) continue;
            $hand = $this->state['hands'][$i];
            if ($this->canHu(array_merge($hand, [$tile]))) {
                // 抢杠胡允许所有玩家胡牌（不受无豆限制）
                $actions[] = ['player' => $i, 'type' => 'hu', 'robGang' => true, 'tile' => $tile];
            }
        }
        return empty($actions) ? null : $actions;
    }

    /**
     * 推进到下一玩家回合
     */
    public function advanceTurn($players) {
        $this->state['lastDiscard'] = null;
        $this->state['lastGang'] = null;
        $this->state['currentPlayer'] = ($this->state['currentPlayer'] + 1) % count($players);
        $this->state['turnCount']++;
    }

    // ============================================================
    // 胡牌判定
    // ============================================================

    /**
     * 判断手牌是否能胡
     * @param array $tiles 手牌数组（含 melds 展开后的牌）
     * @return bool
     */
    public function canHu($tiles) {
        if (count($tiles) % 3 !== 2) return false;
        sort($tiles);
        return $this->checkHuRec($tiles);
    }

    /**
     * 胡牌递归判定 —— 先尝试取出将牌（对子），再验证剩余是否能组成面子
     */
    private function checkHuRec($tiles) {
        if (empty($tiles)) return true;
        if (count($tiles) === 2) return $tiles[0] === $tiles[1];

        if (count($tiles) % 3 === 2) {
            for ($i = 0; $i < count($tiles) - 1; $i++) {
                if ($tiles[$i] === $tiles[$i + 1]) {
                    $rest = $tiles;
                    array_splice($rest, $i, 2);
                    if ($this->checkMeldsRec($rest)) return true;
                    while ($i < count($tiles) - 1 && $tiles[$i] === $tiles[$i + 1]) $i++;
                }
            }
            return false;
        }
        return $this->checkMeldsRec($tiles);
    }

    /**
     * 面子递归判定 —— 尝试取出刻子或顺子
     */
    private function checkMeldsRec($tiles) {
        if (empty($tiles)) return true;
        if (count($tiles) < 3) return false;

        $first = $tiles[0];
        $suit = intdiv($first, 100);
        $num = $first % 100;

        // 尝试取刻子
        if ($tiles[0] === $tiles[1] && $tiles[1] === $tiles[2]) {
            $rest = array_slice($tiles, 3);
            if ($this->checkMeldsRec($rest)) return true;
        }

        // 尝试取顺子（num 1-7 才有可能）
        if ($num <= 7) {
            $t2 = $suit * 100 + ($num + 1);
            $t3 = $suit * 100 + ($num + 2);
            $idx2 = array_search($t2, $tiles);
            $idx3 = array_search($t3, $tiles);
            if ($idx2 !== false && $idx3 !== false) {
                $rest = $tiles;
                unset($rest[0], $rest[$idx2], $rest[$idx3]);
                if ($this->checkMeldsRec(array_values($rest))) return true;
            }
        }
        return false;
    }

    // ============================================================
    // 牌型判定（结算用）
    // ============================================================

    /**
     * 判断是否为七对子牌型
     * @param array $tiles 14 张手牌
     */
    public function is7Pairs($tiles) {
        if (count($tiles) !== 14) return false;
        $count = array_count_values($tiles);
        $freqs = array_values($count);
        return count(array_filter($freqs, fn($f) => $f % 2 !== 0)) === 0;
    }

    /**
     * 获取七对子类型
     * @param array $tiles 14 张手牌
     * @return int 1=普通七对, 2=龙七对, 3=豪华龙七对
     */
    public function get7PairsType($tiles) {
        $count = array_count_values($tiles);
        $fours = count(array_filter($count, fn($c) => $c === 4));
        if ($fours === 2) return 3;
        if ($fours === 1) return 2;
        return 1;
    }

    /**
     * 判断是否为大对子（所有面子都是刻子）
     * @param array $tiles 手牌（已排序）
     */
    public function checkAllPong($tiles) {
        if (count($tiles) % 3 !== 2) return false;
        for ($i = 0; $i < count($tiles) - 1; $i += 3) {
            if ($tiles[$i] !== $tiles[$i + 1] || $tiles[$i + 1] !== $tiles[$i + 2]) return false;
        }
        return $tiles[count($tiles) - 2] === $tiles[count($tiles) - 1];
    }

    /**
     * 判断是否为清一色（所有牌同花色）
     * @param array $tiles 手牌
     */
    public function checkQingYiSe($tiles) {
        if (empty($tiles)) return false;
        $suit = intdiv($tiles[0], 100);
        foreach ($tiles as $t) {
            if (intdiv($t, 100) !== $suit) return false;
        }
        return true;
    }

    // ============================================================
    // AI 智能出牌
    // ============================================================

    /**
     * 计算手牌的向听数（距离听牌还差几步）
     * 0=已听牌（再摸一张就能胡），-1=已胡牌，N>0=还需N步
     *
     * 使用贪婪面子提取 + 七对子路径双通道评估
     *
     * @param array $hand 手牌数组（含已排序的 tile 值）
     * @return int 向听数，-1 表示已胡
     */
    public function calculateXiangTing($hand) {
        $total = count($hand);
        if ($total === 0) return 6;

        // 已胡的直接返回 -1
        if ($this->canHu($hand)) return -1;

        // 转换手牌为 27 格计数数组（花色1/2/3 × 数字1-9）
        $counts = array_fill(0, 27, 0);
        foreach ($hand as $tile) {
            $idx = $this->tileToIndex($tile);
            if ($idx >= 0 && $idx < 27) $counts[$idx]++;
        }

        // 路径1：普通手牌向听（4面子+1雀头）
        $normal = $this->normalShanten($counts, $total);

        // 路径2：七对子向听
        $seven = $this->sevenPairsShanten($counts);

        return min($normal, $seven);
    }

    /**
     * 核心出牌选择：从手牌中选出最优丢弃的牌
     *
     * 策略：逐一尝试丢弃每张牌，计算余牌的向听数，选出使向听数最小（或保持）的牌。
     * 同等向听数时按难度加入防守权重。
     *
     * @param array  $hand      当前手牌数组
     * @param array  $melds     已碰/杠的副露列表 [{type, tiles, from}, ...]
     * @param string $difficulty 难度：easy / normal / hard
     * @return int  选定的出牌 tile 值
     */
    public function selectDiscard($hand, $melds, $difficulty = 'normal') {
        $n = count($hand);
        if ($n === 0) return 0;
        if ($n === 1) return $hand[0];

        // 展开副露的牌，合并到手牌中计算完整向听数
        $meldTiles = [];
        foreach ($melds as $m) {
            $meldTiles = array_merge($meldTiles, $m['tiles']);
        }

        $bestTile = $hand[0];
        $bestScore = PHP_INT_MAX;   // 向听数，越小越好
        $bestSafety = PHP_INT_MAX;  // 安全值，越小越安全（同向听时用）

        // 收集弃牌历史：所有玩家的丢弃牌 + 最后出的牌
        $discardHistory = $this->getDiscardHistory();

        // 去重手牌（相同牌只需评估一次）
        $evaluated = [];

        foreach ($hand as $tile) {
            if (isset($evaluated[$tile])) continue;
            $evaluated[$tile] = true;

            // 模拟丢弃：构建去除该牌后的手牌
            $remain = [];
            $removed = false;
            foreach ($hand as $t) {
                if (!$removed && $t === $tile) { $removed = true; continue; }
                $remain[] = $t;
            }

            // 完整手牌（剩余手牌 + 副露展开）
            $fullRemain = array_merge($remain, $meldTiles);
            $shanten = $this->calculateXiangTing($fullRemain);

            // 安全分：0=非常安全，越高越危险
            $safety = $this->tileDangerScore($tile, $discardHistory);

            // 难度权重
            $score = $shanten;
            if ($difficulty === 'hard') {
                // 困难：加入安全惩罚（危险牌加 0.5 向听等效）
                $score = $shanten + $safety * 0.5;
            } elseif ($difficulty === 'normal') {
                // 普通：同等向听时优先安全牌
                // 用浮点微调保证安全牌优先
                $score = $shanten + $safety * 0.001;
            }
            // 简单：纯向听数，不加入安全

            if ($score < $bestScore || ($score == $bestScore && $safety < $bestSafety)) {
                $bestScore = $score;
                $bestSafety = $safety;
                $bestTile = $tile;
            }
        }

        return $bestTile;
    }

    // ----------------------------------------------------------
    // 内部辅助：向听计算
    // ----------------------------------------------------------

    /**
     * 麻将牌值 → 27 格索引
     * 花色1（万）: 索引 0-8, 牌值 101-109
     * 花色2（条）: 索引 9-17, 牌值 201-209
     * 花色3（筒）: 索引 18-26, 牌值 301-309
     */
    private function tileToIndex($tile) {
        $suit = intdiv($tile, 100) - 1;
        $num = $tile % 100 - 1;
        return $suit * 9 + $num;
    }

    /**
     * 27 格索引 → 麻将牌值
     */
    private function indexToTile($idx) {
        $suit = intdiv($idx, 9) + 1;
        $num = ($idx % 9) + 1;
        return $suit * 100 + $num;
    }

    /**
     * 普通手牌向听数（4面子+1雀头路径）
     */
    private function normalShanten($counts, $total) {
        // 面子数上限 = floor(total/3)，雀头最多1个
        $maxMelds = intdiv($total, 3);

        // 贪婪提取完整面子 + 数对子
        $groups = 0;
        $hasPair = false;
        $work = $counts; // 拷贝

        // 第一趟：提取刻子
        for ($i = 0; $i < 27; $i++) {
            while ($work[$i] >= 3 && $groups < 4) {
                $work[$i] -= 3;
                $groups++;
            }
        }

        // 第二趟：提取顺子
        for ($i = 0; $i < 27; $i++) {
            $suit = intdiv($i, 9);
            $num = $i % 9;
            while ($num <= 6 && $work[$i] >= 1 && $work[$i+1] >= 1 && $work[$i+2] >= 1 && $groups < 4) {
                $work[$i]--;
                $work[$i+1]--;
                $work[$i+2]--;
                $groups++;
            }
        }

        // 第三趟：查雀头
        for ($i = 0; $i < 27; $i++) {
            if ($work[$i] >= 2) { $hasPair = true; break; }
        }

        // 第四趟：统计剩余中的"搭子"（2张同牌 或 2张连续 都是半个面子）
        $partials = 0;
        for ($i = 0; $i < 27; $i++) {
            $suit = intdiv($i, 9);
            $num = $i % 9;
            // 2张同牌 → 搭子（缺1张成刻子）
            if ($work[$i] >= 2 && $groups + $partials < 4) { $partials++; $work[$i] -= 2; }
            // 2张连续 → 搭子（缺1张成顺子）
            if ($num <= 7 && $work[$i] >= 1 && $work[$i+1] >= 1 && $groups + $partials < 4) {
                $partials++; $work[$i]--; $work[$i+1]--;
            }
        }

        $score = $groups * 2 + $partials + ($hasPair ? 1 : 0);
        return max(0, 8 - $score);
    }

    /**
     * 七对子路径向听数
     */
    private function sevenPairsShanten($counts) {
        $pairCount = 0;
        $singleCount = 0;
        foreach ($counts as $c) {
            if ($c >= 2) { $pairCount++; $singleCount += ($c - 2); }
            elseif ($c === 1) { $singleCount++; }
        }
        // 需要 7 对，已有 pairCount 对 + singleCount 张可凑对
        $need = 7 - $pairCount;
        // 每张单牌需要配对，额外需要的牌数 = max(0, need*2 - singleCount)
        // 向听 = 需要换的牌数 = need（每对需要至少2张或1张已有+1张新）
        return max(0, 6 - $pairCount);
    }

    // ----------------------------------------------------------
    // 内部辅助：安全评估
    // ----------------------------------------------------------

    /**
     * 收集所有玩家的弃牌历史（用于安全评估）
     */
    private function getDiscardHistory() {
        $all = [];
        foreach (($this->state['discards'] ?? []) as $discards) {
            $all = array_merge($all, $discards);
        }
        if (!empty($this->state['lastDiscard'])) {
            $all[] = $this->state['lastDiscard']['tile'];
        }
        return $all;
    }

    /**
     * 评估一张牌的"危险程度"
     * 0 = 安全（已被多人丢弃无反应），越高越危险
     *
     * @param int   $tile    待评估的牌
     * @param array $history 所有弃牌历史
     * @return float 0-1 之间的危险分值
     */
    private function tileDangerScore($tile, $history) {
        $idx = $this->tileToIndex($tile);
        if ($idx < 0) return 0.5;

        // 统计该牌及相邻牌在弃牌历史中的出现次数
        $nearDiscardCount = 0;
        $exactDiscardCount = 0;

        foreach ($history as $t) {
            if ($t === $tile) $exactDiscardCount++;
            $ti = $this->tileToIndex($t);
            if ($ti >= 0 && abs($ti - $idx) <= 2 && intdiv($ti, 9) === intdiv($idx, 9)) {
                $nearDiscardCount++;
            }
        }

        $totalDiscards = count($history) ?: 1;

        // 该牌未被丢弃过 → 较危险（可能在对手手中）
        // 该牌已被丢弃多次 → 较安全（对手不需要）
        $safety = min(1.0, ($exactDiscardCount + $nearDiscardCount * 0.3) / max(1, $totalDiscards * 0.1));

        return 1.0 - $safety; // 翻转：0=安全，1=危险
    }

    // ============================================================
    // 结算计算
    // ============================================================

    /**
     * 计算胡牌结算结果
     *
     * @param int      $winnerIdx   赢家 position
     * @param int|null $winningTile 胡的那张牌（点炮时为最后出的牌）
     * @return array 结算数据
     */
    public function calculateSettlement($winnerIdx, $winningTile) {
        $settings = $this->getSettings();

        // 胡牌后翻鸡（上下鸡）
        $this->flipChicken();

        $fm = $settings['fanMultipliers'];
        $enabled = $settings['enabledHands'];

        $hand = $this->state['hands'][$winnerIdx];
        // 点炮时加入赢张计算牌型（自摸时赢张已在手牌中）
        if ($winningTile && empty($this->state['isSelfDraw'])) {
            $hand[] = $winningTile;
        }
        sort($hand);

        // 牌型判定（按 settings 驱动）
        $fanType = '平胡';
        $fanMultiplier = (int)$fm['pinghu'];

        if (!empty($enabled['qidui']) && $this->is7Pairs($hand)) {
            $sevenType = $this->get7PairsType($hand);
            if ($sevenType === 3)       { $fanType = '豪华龙七对'; $fanMultiplier = (int)$fm['haoHuaLongQidui']; }
            elseif ($sevenType === 2)   { $fanType = '龙七对';     $fanMultiplier = (int)$fm['longQidui']; }
            else                        { $fanType = '七对';       $fanMultiplier = (int)$fm['qidui']; }
        } else {
            $isAllPong = !empty($enabled['daDuizi']) && $this->checkAllPong($hand);
            $isQingYiSe = !empty($enabled['qingYiSe']) && $this->checkQingYiSe($hand);
            if ($isQingYiSe && $isAllPong)  { $fanType = '清大对子'; $fanMultiplier = (int)$fm['qingDaDuizi']; }
            elseif ($isQingYiSe)            { $fanType = '清一色';   $fanMultiplier = (int)$fm['qingYiSe']; }
            elseif ($isAllPong)             { $fanType = '大对子';   $fanMultiplier = (int)$fm['daDuizi']; }
        }

        // 天胡
        if (!empty($enabled['tianHu']) && $winnerIdx === $this->state['dealerIndex'] && $this->state['turnCount'] <= 1) {
            $fanType = '天胡';
            $fanMultiplier = (int)$fm['tianHu'];
        }

        // 鸡牌统计
        $chickenCfg = $settings['chicken'];
        $chickens = [];
        if (!empty($this->state['chickenTile'])) {
            $chickens[] = $this->state['chickenTile'];
        }
        $chickens = array_merge($chickens, $chickenCfg['fixedChickens']);
        $chickens = array_unique($chickens);
        $chickenCount = 0;
        foreach ($this->state['hands'][$winnerIdx] as $t) {
            if (in_array($t, $chickens)) $chickenCount++;
        }
        foreach ($this->state['melds'][$winnerIdx] as $meld) {
            foreach ($meld['tiles'] as $t) {
                if (in_array($t, $chickens)) $chickenCount++;
            }
        }
        if (!empty($this->state['rushChickens'][$winnerIdx])) {
            $chickenCount += count($this->state['rushChickens'][$winnerIdx]);
        }

        $chickenMultiplier = 1 + $chickenCount * (float)$chickenCfg['multiplierPerChicken'];
        $appliedGoldenMultiplier = null;
        if (!empty($this->state['goldenChicken'])) {
            $gm = (float)($chickenCfg['goldenMultiplier'] ?? 2);
            // 其他一（条一、筒一）使用独立倍率
            if (!empty($chickenCfg['goldenOneEnabled']) && in_array($this->state['flippedTile'], $chickenCfg['goldenOneTiles'] ?? [], true)) {
                $gm = (float)($chickenCfg['goldenOneMultiplier'] ?? $gm);
            }
            $chickenMultiplier *= $gm;
            $appliedGoldenMultiplier = $gm;
        }

        // 满堂鸡
        $fullHouse = false;
        $allHave = true;
        for ($i = 0; $i < 4; $i++) {
            $has = false;
            foreach ($this->state['hands'][$i] as $t) {
                if (in_array($t, $chickens)) { $has = true; break; }
            }
            if (!$has) { $allHave = false; break; }
        }
        if ($allHave) { $chickenMultiplier *= (float)$chickenCfg['fullHouseMultiplier']; $fullHouse = true; }

        $baseBeans = (int)$settings['baseScore'];
        $huScore = round($baseBeans * $fanMultiplier * $chickenMultiplier);
        $playerCount = count($this->state['hands'] ?? []);

        // 分数变化初始化
        $scoreDeltas = array_fill(0, $playerCount, 0);

        // 胡牌支付
        if (!empty($this->state['isSelfDraw'])) {
            for ($i = 0; $i < $playerCount; $i++) {
                if ($i === $winnerIdx) continue;
                $scoreDeltas[$i] -= $huScore;
                $scoreDeltas[$winnerIdx] += $huScore;
            }
        } else {
            $discarder = (int)($this->state['lastDiscard']['player'] ?? -1);
            if ($discarder >= 0 && $discarder < $playerCount && $discarder !== $winnerIdx) {
                $scoreDeltas[$discarder] -= $huScore;
                $scoreDeltas[$winnerIdx] += $huScore;
            }
        }

        // 包鸡：未听者向听者赔付已亮出的鸡牌
        $baoJi = $this->calculateBaoJiDeltas($winnerIdx);
        $baoJiDetails = $baoJi['details'];
        for ($i = 0; $i < $playerCount; $i++) {
            $scoreDeltas[$i] += $baoJi['deltas'][$i];
        }

        // 赢家净得分
        $totalScore = $scoreDeltas[$winnerIdx] ?? $huScore;

        // 杠牌鸡统计（仅展示，不重复参与计分）
        $gangChickenCount = 0;
        for ($i = 0; $i < $playerCount; $i++) {
            $gangChickenCount += $this->countGangChickenTiles($i);
        }

        // 庄家连庄规则：赢家是庄家则连庄，否则赢家做庄
        $nextDealer = $winnerIdx;
        if ($playerCount > 0) {
            $dealerIdx = (int)($this->state['dealerIndex'] ?? 0);
            if ($winnerIdx === $dealerIdx) {
                $nextDealer = $dealerIdx; // 庄家连庄
            } else {
                $nextDealer = $winnerIdx; // 赢家做庄
            }
        }

        return [
            'fanType'               => $fanType,
            'fanMultiplier'         => $fanMultiplier,
            'chickenCount'          => $chickenCount,
            'chickenMultiplier'     => number_format($chickenMultiplier, 1),
            'chickenMultiplierReal' => $chickenMultiplier,
            'goldenChicken'         => $this->state['goldenChicken'],
            'goldenTile'            => $this->state['flippedTile'],
            'goldenMultiplier'      => $appliedGoldenMultiplier,
            'fullHouseChicken'      => $fullHouse,
            'huScore'               => $huScore,
            'totalScore'            => $totalScore,
            'scoreDeltas'           => $scoreDeltas,
            'baoJiDetails'          => $baoJiDetails,
            'baoJiUnit'             => $baoJi['unit'],
            'gangChickenCount'      => $gangChickenCount,
            'isSelfDraw'            => !empty($this->state['isSelfDraw']),
            'flippedTile'           => $this->state['flippedTile'],
            'chickenTile'           => $this->state['chickenTile'],
            'dealerIndex'           => $this->state['dealerIndex'],
            'nextDealer'            => $nextDealer,
        ];
    }

    // ============================================================
    // 荒庄与听牌判断
    // ============================================================

    /**
     * 判断玩家是否听牌（向听数为 0，再摸一张可胡）
     * @param int $player 玩家 position
     * @return bool
     */
    public function isPlayerTing($player) {
        $hand  = $this->state['hands'][$player] ?? [];
        $melds = $this->state['melds'][$player] ?? [];
        $meldTiles = [];
        foreach ($melds as $m) {
            $meldTiles = array_merge($meldTiles, $m['tiles']);
        }
        $full = array_merge($hand, $meldTiles);
        return $this->calculateXiangTing($full) === 0;
    }

    /**
     * 计算玩家的听牌张（所有能让手牌胡的牌）
     * @param int $player 玩家 position
     * @return int[]
     */
    public function getTingTiles($player): array {
        $hand  = $this->state['hands'][$player] ?? [];
        $melds = $this->state['melds'][$player] ?? [];
        $meldTiles = [];
        foreach ($melds as $m) {
            $meldTiles = array_merge($meldTiles, $m['tiles']);
        }
        $base = array_merge($hand, $meldTiles);
        $ting = [];
        for ($suit = 1; $suit <= 3; $suit++) {
            for ($num = 1; $num <= 9; $num++) {
                $tile = $suit * 100 + $num;
                if ($this->canHu(array_merge($base, [$tile]))) {
                    $ting[] = $tile;
                }
            }
        }
        return array_values(array_unique($ting));
    }

    /**
     * 计算报听玩家的最大可能结算（用于杀报）
     * 对每位报听玩家的所有听牌张分别模拟胡牌，取最高分。
     * @param int $tingPlayer 报听玩家 position
     * @return array|null 最高结算数据，不可胡则返回 null
     */
    public function calculateTingSettlement($tingPlayer) {
        $tingTiles = $this->state['tingTiles'][$tingPlayer] ?? $this->getTingTiles($tingPlayer);
        if (empty($tingTiles)) return null;

        $best = null;
        foreach ($tingTiles as $tile) {
            $settlement = $this->calculateSettlement($tingPlayer, $tile);
            if ($best === null || $settlement['totalScore'] > $best['totalScore']) {
                $best = $settlement;
                $best['winningTileForTing'] = $tile;
            }
        }
        return $best;
    }

    /**
     * 重新计算杀报结算：按报听玩家的牌型算番，但实际由点炮者（报听玩家）赔付实际胡牌者
     * @param int      $tingPlayer   报听且点炮的玩家 position
     * @param int      $actualWinner 实际胡牌玩家 position
     * @param int|null $winningTile  胡牌张
     * @return array|null
     */
    public function buildKillTingSettlement($tingPlayer, $actualWinner, $winningTile = null) {
        $settlement = $this->calculateTingSettlement($tingPlayer);
        if ($settlement === null) return null;

        $playerCount = count($this->state['hands'] ?? []);
        $scoreDeltas = array_fill(0, $playerCount, 0);
        $huScore = $settlement['huScore'] ?? $settlement['totalScore'];

        // 实际胡牌者从报听点炮者处赢得 huScore
        $scoreDeltas[$actualWinner] += $huScore;
        $scoreDeltas[$tingPlayer]   -= $huScore;

        // 包鸡以实际胡牌者为听牌基准重新计算
        $baoJi = $this->calculateBaoJiDeltas($actualWinner);
        for ($i = 0; $i < $playerCount; $i++) {
            $scoreDeltas[$i] += $baoJi['deltas'][$i];
        }

        $settlement['scoreDeltas']    = $scoreDeltas;
        $settlement['baoJiDetails']   = $baoJi['details'];
        $settlement['baoJiUnit']      = $baoJi['unit'];
        $settlement['totalScore']     = $scoreDeltas[$actualWinner];
        $settlement['isKillTing']     = true;
        $settlement['killTingPlayer'] = $tingPlayer;
        $settlement['actualWinner']   = $actualWinner;
        $settlement['winningTile']    = $winningTile;
        $settlement['nextDealer']     = $actualWinner;

        return $settlement;
    }

    /**
     * 标记某玩家的杠牌失效（热炮/抢杠胡），并移除对应的杠牌鸡记录
     */
    public function invalidateGang(int $player, int $tile): void {
        $this->state['invalidGangs'][] = ['player' => $player, 'tile' => $tile];
        if (!empty($this->state['gangChickens'][$player]) && is_array($this->state['gangChickens'][$player])) {
            for ($i = count($this->state['gangChickens'][$player]) - 1; $i >= 0; $i--) {
                if ($this->state['gangChickens'][$player][$i] === $tile) {
                    array_splice($this->state['gangChickens'][$player], $i, 1);
                    break;
                }
            }
        }
    }

    /**
     * 重新计算热炮结算：杠后立即出牌点炮，该杠失效且额外赔付底分
     * @param int      $winnerIdx    胡牌玩家 position
     * @param int      $hotPaoPlayer 点热炮玩家 position
     * @param int|null $winningTile  胡牌张
     * @return array
     */
    public function buildHotPaoSettlement($winnerIdx, $hotPaoPlayer, $winningTile = null) {
        $lastGang = $this->state['lastGang'] ?? null;
        if ($lastGang && (int)$lastGang['player'] === $hotPaoPlayer) {
            $this->invalidateGang($hotPaoPlayer, (int)$lastGang['tile']);
        }
        $settlement = $this->calculateSettlement($winnerIdx, $winningTile);
        $playerCount = count($this->state['hands'] ?? []);
        $scoreDeltas = $settlement['scoreDeltas'] ?? array_fill(0, $playerCount, 0);
        $settings = $this->getSettings();
        $penalty = (int)$settings['baseScore']; // 热炮额外赔付 1 倍底分
        $scoreDeltas[$hotPaoPlayer] -= $penalty;
        $scoreDeltas[$winnerIdx]    += $penalty;
        $settlement['scoreDeltas']  = $scoreDeltas;
        $settlement['totalScore']   = $scoreDeltas[$winnerIdx];
        $settlement['isHotPao']     = true;
        $settlement['hotPaoPlayer'] = $hotPaoPlayer;
        $settlement['winningTile']  = $winningTile;
        return $settlement;
    }

    /**
     * 重新计算抢杠胡结算：被抢杠者包三家，按自摸计算
     * @param int      $winnerIdx    胡牌玩家 position
     * @param int      $robbedPlayer 被抢杠玩家 position
     * @param int|null $winningTile  胡牌张
     * @return array
     */
    public function buildRobGangSettlement($winnerIdx, $robbedPlayer, $winningTile = null) {
        $lastGang = $this->state['lastGang'] ?? null;
        if ($lastGang && (int)$lastGang['player'] === $robbedPlayer) {
            $this->invalidateGang($robbedPlayer, (int)$lastGang['tile']);
        }
        // 抢杠胡按自摸结算
        $this->state['isSelfDraw'] = true;
        $settlement = $this->calculateSettlement($winnerIdx, $winningTile);
        $playerCount = count($this->state['hands'] ?? []);
        $huScore = $settlement['huScore'] ?? $settlement['totalScore'];
        // 被抢杠者包三家：支付赢家相当于自摸总额
        $robAmount = $huScore * max(1, $playerCount - 1);
        $scoreDeltas = array_fill(0, $playerCount, 0);
        $scoreDeltas[$winnerIdx]    += $robAmount;
        $scoreDeltas[$robbedPlayer] -= $robAmount;
        // 包鸡以赢家为听牌基准重新计算
        $baoJi = $this->calculateBaoJiDeltas($winnerIdx);
        for ($i = 0; $i < $playerCount; $i++) {
            $scoreDeltas[$i] += $baoJi['deltas'][$i];
        }
        $settlement['scoreDeltas']  = $scoreDeltas;
        $settlement['baoJiDetails'] = $baoJi['details'];
        $settlement['baoJiUnit']    = $baoJi['unit'];
        $settlement['totalScore']   = $scoreDeltas[$winnerIdx];
        $settlement['isRobGang']    = true;
        $settlement['robbedPlayer'] = $robbedPlayer;
        $settlement['winningTile']  = $winningTile;
        $settlement['isSelfDraw']   = true;
        $settlement['nextDealer']   = $winnerIdx;
        return $settlement;
    }

    /**
     * 荒庄结算（黄庄/流局）
     * 规则：全听 → 本局作废、庄家连庄；有人未听 → 未听者赔付听牌者基础分
     * @param array $players 玩家列表
     * @return array 荒庄结算数据
     */
    public function calculateDrawSettlement($players) {
        $tingList    = [];
        $notTingList = [];
        $playerCount = count($players);
        for ($i = 0; $i < $playerCount; $i++) {
            if ($this->isPlayerTing($i)) {
                $tingList[] = $i;
            } else {
                $notTingList[] = $i;
            }
        }
        $allTing = empty($notTingList);

        // B2 读取房间规则：每位未听者向每位听者赔付基础分
        $settings = $this->getSettings();
        $scores = array_fill(0, $playerCount, 0);
        $basePenalty = (int)($settings['draw']['basePenalty'] ?? 100);
        if (!$allTing) {
            foreach ($notTingList as $notTing) {
                foreach ($tingList as $ting) {
                    $scores[$notTing] -= $basePenalty;
                    $scores[$ting]    += $basePenalty;
                }
            }
        }

        // 荒庄连庄规则：全部听牌则庄家连庄；有人未听则庄家下庄，顺时针下家做庄
        $dealerIdx = (int)($this->state['dealerIndex'] ?? 0);
        if ($allTing) {
            $nextDealer = $dealerIdx;
        } else {
            $nextDealer = ($dealerIdx + 1) % $playerCount;
        }

        return [
            'type'           => 'draw',
            'allTing'        => $allTing,
            'tingList'       => $tingList,
            'notTingList'    => $notTingList,
            'dealerContinue' => $allTing,
            'nextDealer'     => $nextDealer,
            'scores'         => $scores,
            'basePenalty'    => $basePenalty,
            'dealerIndex'    => $dealerIdx,
        ];
    }

    /**
     * 检查牌墙是否已空，若已空则执行荒庄结算并修改 state
     * @param array $players 玩家列表
     * @return bool 是否触发了荒庄结算
     */
    public function settleIfExhausted($players) {
        if (($this->state['drawIndex'] ?? 0) < count($this->state['deck'] ?? [])) {
            return false;
        }

        $settlement = $this->calculateDrawSettlement($players);
        $this->state['settled'] = true;
        $this->state['settlement'] = $settlement;
        $this->state['winner'] = null;
        $this->state['winningTile'] = null;
        $this->state['isSelfDraw'] = false;
        $this->state['activeActions'] = null;
        return true;
    }
}
