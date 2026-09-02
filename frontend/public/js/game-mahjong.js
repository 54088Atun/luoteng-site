/**
 * 贵阳捉鸡麻将 - 游戏引擎
 * 陆筒工作室 Luto Studio
 * 纯原生 JS，Canvas 渲染，无框架依赖
 */

class MahjongGame {
    constructor() {
        this.canvas = null;
        this.ctx = null;
        this.width = 0;
        this.height = 0;
        this.dpr = 1;
        this.running = false;
        this.animFrame = null;

        // 游戏状态
        this.state = 'idle'; // idle|dealing|playing|settling
        this.currentPlayer = 0; // 0=用户, 1=下家(右), 2=对家(上), 3=上家(左)
        this.dealerIndex = 0;
        this.turnCount = 0;
        this.wallRemaining = 0;

        // 牌数据
        this.deck = [];           // 牌墙
        this.hands = [[], [], [], []];
        this.melds = [[], [], [], []]; // 碰/杠的牌
        this.discards = [[], [], [], []];
        this.drawIndex = 0;       // 牌墙指针
        this.lastDiscard = null;  // {tile, player}

        // 鸡牌系统
        this.fixedChickens = [301, 208]; // 幺鸡 + 八筒
        this.flippedTile = null;  // 翻鸡基准牌
        this.chickenTile = null;  // 翻出的鸡牌
        this.goldenChicken = false; // 金鸡
        this.fullHouseChicken = false; // 满堂鸡
        this.rushChickens = {};   // {playerIndex: [tile]} 冲锋鸡记录
        this.dutyChicken = null;  // {from, to, tile} 责任鸡

        // 出牌追踪（用于冲锋鸡/责任鸡判定）
        this.firstDiscardTracked = [false, false, false, false];

        // 听牌状态
        this.tingPlayers = [false, false, false, false];

        // 设置
        this.settings = {
            playerCount: 4,
            enableRushChicken: true,
            enableDutyChicken: true,
            enableGoldenChicken: true,
            enableFullHouse: true,
            enableLiuJu: true,     // 流局包鸡
            chickenAlgorithm: 'x+1', // x+1 或 x-1(下鸡)
            baseBeans: 100,
            dealerMultiplier: 1,
            enableQueyimen: false,
            queyimenSuit: null     // 缺一门花色
        };

        // 玩家
        this.playerNames = ['你', '东家', '南家', '西家'];
        this.playerTypes = ['human', 'ai', 'ai', 'ai'];

        // 结算
        this.settlement = null;

        // 动画
        this.animations = [];
        this.selectedTile = -1;

        // 操作状态
        this.canPong = false;
        this.canGang = false;
        this.canHu = false;
        this.actionTimeout = null;

        // 鼠标/触摸
        this.mouseX = 0;
        this.mouseY = 0;
        this.hoverTile = -1;
    }

    /* ========== 初始化 ========== */
    init(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.resize();
        this.bindEvents();
        this.render();
    }

    resize() {
        this.dpr = window.devicePixelRatio || 1;
        const rect = this.canvas.parentElement.getBoundingClientRect();
        this.width = rect.width;
        this.height = Math.max(rect.height, 600);
        this.canvas.width = this.width * this.dpr;
        this.canvas.height = this.height * this.dpr;
        this.canvas.style.width = this.width + 'px';
        this.canvas.style.height = this.height + 'px';
        this.ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
    }

    bindEvents() {
        this.canvas.addEventListener('mousemove', (e) => {
            const rect = this.canvas.getBoundingClientRect();
            this.mouseX = e.clientX - rect.left;
            this.mouseY = e.clientY - rect.top;
            this.updateHover();
        });
        this.canvas.addEventListener('click', (e) => {
            const rect = this.canvas.getBoundingClientRect();
            this.mouseX = e.clientX - rect.left;
            this.mouseY = e.clientY - rect.top;
            this.handleClick();
        });
        this.canvas.addEventListener('touchstart', (e) => {
            if (e.touches.length === 1) {
                const rect = this.canvas.getBoundingClientRect();
                this.mouseX = e.touches[0].clientX - rect.left;
                this.mouseY = e.touches[0].clientY - rect.top;
                this.handleClick();
            }
        });
        window.addEventListener('resize', () => this.resize());
    }

    /* ========== 牌组管理 ========== */
    createDeck() {
        this.deck = [];
        // 万(1-9: 101-109), 筒(1-9: 201-209), 条(1-9: 301-309)
        for (let suit = 1; suit <= 3; suit++) {
            for (let num = 1; num <= 9; num++) {
                for (let i = 0; i < 4; i++) {
                    this.deck.push(suit * 100 + num);
                }
            }
        }
        this.shuffle(this.deck);
    }

    shuffle(arr) {
        for (let i = arr.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [arr[i], arr[j]] = [arr[j], arr[i]];
        }
    }

    deal() {
        this.state = 'dealing';
        this.drawIndex = 0;
        this.hands = [[], [], [], []];
        this.melds = [[], [], [], []];
        this.discards = [[], [], [], []];
        this.lastDiscard = null;
        this.rushChickens = {};
        this.dutyChicken = null;
        this.firstDiscardTracked = [false, false, false, false];
        this.tingPlayers = [false, false, false, false];
        this.turnCount = 0;
        this.settlement = null;

        // 发牌：每人13张，庄家14张
        for (let i = 0; i < 4; i++) {
            const count = (i === this.dealerIndex) ? 14 : 13;
            this.hands[i] = this.deck.slice(this.drawIndex, this.drawIndex + count);
            this.drawIndex += count;
            this.sortHand(i);
        }

        // 翻鸡基准牌（牌墙倒数第二张）
        const flipPos = this.deck.length - 2;
        this.flippedTile = this.deck[flipPos];
        this.computeChickenTile();

        this.currentPlayer = this.dealerIndex;
        this.wallRemaining = this.deck.length - this.drawIndex;
        this.state = 'playing';
    }

    computeChickenTile() {
        if (!this.flippedTile) return;
        const suit = Math.floor(this.flippedTile / 100);
        const num = this.flippedTile % 100;
        let chickenNum;
        if (this.settings.chickenAlgorithm === 'x-1') {
            chickenNum = num === 1 ? 9 : num - 1;
        } else {
            chickenNum = num === 9 ? 1 : num + 1;
        }
        this.chickenTile = suit * 100 + chickenNum;

        // 金鸡检测：翻出一条(101)或一筒(201)
        this.goldenChicken = (this.flippedTile === 101 || this.flippedTile === 201);
    }

    sortHand(playerIdx) {
        this.hands[playerIdx].sort((a, b) => a - b);
    }

    /* ========== 胡牌判定 ========== */
    checkStandardHu(tiles) {
        // 标准胡牌：4副刻子/顺子 + 1对将
        if (tiles.length % 3 !== 2) return false;
        const sorted = [...tiles].sort((a, b) => a - b);
        return this._checkHuRecursive(sorted);
    }

    _checkHuRecursive(tiles) {
        if (tiles.length === 0) return true;
        if (tiles.length === 2) return tiles[0] === tiles[1];

        // 尝试去掉一对将
        if (tiles.length % 3 === 2) {
            for (let i = 0; i < tiles.length - 1; i++) {
                if (tiles[i] === tiles[i + 1]) {
                    const rest = [...tiles];
                    rest.splice(i, 2);
                    if (this._checkMeldsRecursive(rest)) return true;
                    while (i < tiles.length - 1 && tiles[i] === tiles[i + 1]) i++;
                }
            }
            return false;
        }
        return this._checkMeldsRecursive(tiles);
    }

    _checkMeldsRecursive(tiles) {
        if (tiles.length === 0) return true;
        if (tiles.length < 3) return false;

        const first = tiles[0];
        const suit = Math.floor(first / 100);
        const num = first % 100;

        // 尝试刻子（三个相同）
        if (tiles[0] === tiles[1] && tiles[1] === tiles[2]) {
            const rest = tiles.slice(3);
            if (this._checkMeldsRecursive(rest)) return true;
        }

        // 尝试顺子
        if (num <= 7) {
            const t2 = suit * 100 + (num + 1);
            const t3 = suit * 100 + (num + 2);
            let idx2 = -1, idx3 = -1;
            for (let i = 1; i < tiles.length; i++) {
                if (idx2 === -1 && tiles[i] === t2) idx2 = i;
                else if (idx2 !== -1 && tiles[i] === t3) idx3 = i;
            }
            if (idx2 !== -1 && idx3 !== -1) {
                const rest = tiles.filter((_, i) => i !== 0 && i !== idx2 && i !== idx3);
                if (this._checkMeldsRecursive(rest)) return true;
            }
        }
        return false;
    }

    check7Pairs(tiles) {
        if (tiles.length !== 14) return false;
        const count = {};
        for (const t of tiles) count[t] = (count[t] || 0) + 1;
        const freqs = Object.values(count);
        return freqs.every(f => f === 2 || f === 4);
    }

    is7PairsType(tiles) {
        // 返回七对类型: 0=非七对, 1=普通七对, 2=龙七对(1组4张), 3=豪华龙七对(2组4张)
        if (tiles.length !== 14) return 0;
        const count = {};
        for (const t of tiles) count[t] = (count[t] || 0) + 1;
        const freqs = Object.values(count);
        const fours = freqs.filter(f => f === 4).length;
        if (freqs.every(f => f === 2)) return 1;
        if (fours === 1 && freqs.filter(f => f === 2).length === 3) return 2;
        if (fours === 2 && freqs.filter(f => f === 2).length === 1) return 3;
        return 0;
    }

    canHu(playerIdx, tile) {
        const hand = tile ? [...this.hands[playerIdx], tile] : [...this.hands[playerIdx]];
        if (hand.length % 3 !== 2) return { can: false };
        return {
            can: this.checkStandardHu(hand) || this.check7Pairs(hand),
            is7Pairs: this.check7Pairs(hand),
            sevenPairsType: this.is7PairsType(hand)
        };
    }

    /* ========== 获取可能的操作 ========== */
    getAvailableActions(playerIdx) {
        const actions = { canHu: false, canGang: [], canPong: false };
        if (playerIdx === this.currentPlayer) return actions;

        const last = this.lastDiscard;
        if (!last || last.player === playerIdx) return actions;

        const tile = last.tile;
        const hand = this.hands[playerIdx];

        // 胡
        const huResult = this.canHu(playerIdx, tile);
        actions.canHu = huResult.can;

        // 杠（手中有三张相同的）
        const same = hand.filter(t => t === tile);
        if (same.length >= 3) {
            actions.canGang.push({ type: 'ming', tile });
        }

        // 碰
        if (same.length >= 2) {
            actions.canPong = true;
        }

        // 自杠（自己摸到第4张）
        if (playerIdx === this.currentPlayer) {
            for (const t of this.uniqueTiles(hand)) {
                if (hand.filter(x => x === t).length === 4) {
                    actions.canGang.push({ type: 'an', tile: t });
                }
            }
        }

        return actions;
    }

    uniqueTiles(hand) {
        return [...new Set(hand)];
    }

    /* ========== 玩家操作 ========== */
    playerDraw() {
        if (this.drawIndex >= this.deck.length) {
            this.endGameLiuJu();
            return;
        }
        const tile = this.deck[this.drawIndex++];
        this.wallRemaining = this.deck.length - this.drawIndex;
        this.hands[this.currentPlayer].push(tile);
        this.sortHand(this.currentPlayer);

        // 检查自杠
        const actions = this.getAvailableActions(this.currentPlayer);
        if (actions.canGang.length > 0) {
            this.canGang = true;
            this.gangTiles = actions.canGang;
        }

        this.turnCount++;
        this.render();
    }

    playerDiscard(tileIdx) {
        if (this.currentPlayer !== 0) return;
        const tile = this.hands[0][tileIdx];
        this.hands[0].splice(tileIdx, 1);
        this.discards[0].push(tile);
        this.lastDiscard = { tile, player: 0 };
        this.sortHand(0);

        // 冲锋鸡/责任鸡追踪
        if (!this.firstDiscardTracked[0] && this.fixedChickens.includes(tile)) {
            this.firstDiscardTracked[0] = true;
            this.rushChickens[0] = this.rushChickens[0] || [];
            this.rushChickens[0].push(tile);
        }

        this.selectedTile = -1;
        this.canGang = false;
        this.checkOtherPlayerActions(0);
        this.render();
    }

    checkOtherPlayerActions(fromPlayer) {
        // 检查其他玩家是否可以碰/杠/胡
        let hasAction = false;
        for (let i = 0; i < 4; i++) {
            if (i === fromPlayer) continue;
            const actions = this.getAvailableActions(i);
            if (actions.canHu || actions.canPong || actions.canGang.length > 0) {
                hasAction = true;
                if (i === 0) {
                    // 人类玩家展示操作按钮
                    this.canPong = actions.canPong;
                    this.canGang = actions.canGang.length > 0;
                    this.canHu = actions.canHu;
                    this.gangTiles = actions.canGang;
                    this.updateActionButtons();
                    // 超时自动过
                    this.actionTimeout = setTimeout(() => this.playerPass(), 10000);
                }
            }
        }
        if (!hasAction) {
            this.nextTurn();
        }
    }

    playerPong() {
        if (!this.canPong || !this.lastDiscard) return;
        const tile = this.lastDiscard.tile;
        const hand = this.hands[0];
        const idx1 = hand.indexOf(tile);
        const idx2 = hand.lastIndexOf(tile);
        if (idx1 === -1 || idx1 === idx2) return;
        hand.splice(idx2, 1);
        hand.splice(idx1, 1);
        this.melds[0].push({ type: 'pong', tiles: [tile, tile, tile], from: this.lastDiscard.player });
        this.sortHand(0);
        this.lastDiscard = null;
        this.canPong = false;
        this.canGang = false;
        this.canHu = false;
        this.currentPlayer = 0;
        this.clearActionButtons();
        this.render();
    }

    playerGang(type) {
        if (!this.canGang || !this.gangTiles || this.gangTiles.length === 0) return;

        let gangData;
        if (type === 'ming' && this.lastDiscard) {
            const tile = this.lastDiscard.tile;
            const hand = this.hands[0];
            const indices = [];
            for (let i = 0; i < hand.length; i++) {
                if (hand[i] === tile && indices.length < 3) indices.push(i);
            }
            if (indices.length < 3) return;
            indices.sort((a, b) => b - a).forEach(i => hand.splice(i, 1));
            this.melds[0].push({ type: 'minggang', tiles: [tile, tile, tile, tile], from: this.lastDiscard.player });
            gangData = { tile, fromPlayer: this.lastDiscard.player };
            this.lastDiscard = null;
        } else {
            // 暗杠或加杠
            const gangInfo = this.gangTiles.find(g => g.type === 'an');
            if (!gangInfo) return;
            const tile = gangInfo.tile;
            const hand = this.hands[0];
            const indices = [];
            for (let i = 0; i < hand.length; i++) {
                if (hand[i] === tile && indices.length < 4) indices.push(i);
            }
            if (indices.length < 4) return;
            indices.sort((a, b) => b - a).forEach(i => hand.splice(i, 1));
            this.melds[0].push({ type: 'angang', tiles: [tile, tile, tile, tile] });
            gangData = { tile };
        }

        // 杠后从牌墙末尾补一张
        if (this.drawIndex < this.deck.length) {
            const bonusTile = this.deck[this.deck.length - 1 - (this.melds.reduce((s, m) => s + (m.type.includes('gang') ? 1 : 0), 0) - 1)];
            // 简化处理：直接从 drawIndex 摸一张
            this.sortHand(0);
        }

        this.canPong = false;
        this.canGang = false;
        this.canHu = false;
        this.currentPlayer = 0;
        this.clearActionButtons();
        this.render();
    }

    playerHu() {
        if (!this.canHu) return;
        // 结算逻辑
        this.settleGame(0, this.lastDiscard);
    }

    playerPass() {
        this.canPong = false;
        this.canGang = false;
        this.canHu = false;
        if (this.actionTimeout) clearTimeout(this.actionTimeout);
        this.clearActionButtons();
        this.nextTurn();
    }

    nextTurn() {
        this.lastDiscard = null;
        this.canPong = false;
        this.canGang = false;
        this.canHu = false;
        this.clearActionButtons();
        this.currentPlayer = (this.currentPlayer + 1) % 4;
        this.render();

        if (this.currentPlayer === 0) {
            this.playerDraw();
        } else {
            setTimeout(() => this.aiTurn(), 600 + Math.random() * 400);
        }
    }

    /* ========== AI 逻辑 ========== */
    aiTurn() {
        const idx = this.currentPlayer;
        // 摸牌
        if (this.drawIndex >= this.deck.length) {
            this.endGameLiuJu();
            return;
        }
        const tile = this.deck[this.drawIndex++];
        this.wallRemaining = this.deck.length - this.drawIndex;
        this.hands[idx].push(tile);
        this.sortHand(idx);
        this.turnCount++;

        // 检查是否能胡（AI也会胡自己摸的牌）
        const selfHu = this.canHu(idx);
        if (selfHu.can && Math.random() < 0.95) {
            this.settleGame(idx, null);
            return;
        }

        // AI 出牌策略：丢弃最孤立的牌
        const discardIdx = this.aiChooseDiscard(idx);
        const discardedTile = this.hands[idx][discardIdx];
        this.hands[idx].splice(discardIdx, 1);
        this.discards[idx].push(discardedTile);
        this.sortHand(idx);

        this.lastDiscard = { tile: discardedTile, player: idx };

        // 冲锋鸡追踪
        if (!this.firstDiscardTracked[idx] && this.fixedChickens.includes(discardedTile)) {
            this.firstDiscardTracked[idx] = true;
            this.rushChickens[idx] = this.rushChickens[idx] || [];
            this.rushChickens[idx].push(discardedTile);
        }

        this.checkOtherPlayerActions(idx);
        this.render();
    }

    aiChooseDiscard(idx) {
        const hand = this.hands[idx];
        if (hand.length === 0) return 0;

        // 简单策略：统计每张牌的"关联度"
        const scores = hand.map((tile, i) => {
            let score = 0;
            const suit = Math.floor(tile / 100);
            const num = tile % 100;

            // 与手牌中其他牌的关联
            for (let j = 0; j < hand.length; j++) {
                if (i === j) continue;
                const t = hand[j];
                if (t === tile) score += 4; // 相同牌
                if (Math.floor(t / 100) === suit && Math.abs(t % 100 - num) === 1) score += 2; // 邻牌
                if (Math.floor(t / 100) === suit && Math.abs(t % 100 - num) === 2) score += 1; // 隔一张
            }

            // 固定鸡保值
            if (this.fixedChickens.includes(tile)) score += 3;
            // 翻鸡保值
            if (tile === this.chickenTile) score += 3;

            // 单张惩罚
            if (score === 0) score = -10;

            return { idx: i, score };
        });

        scores.sort((a, b) => a.score - b.score);
        return scores[0].idx;
    }

    /* ========== 结算 ========== */
    settleGame(winnerIdx, winningTile) {
        this.state = 'settling';
        const winnerHand = [...this.hands[winnerIdx]];
        if (winningTile && winningTile.player !== winnerIdx) {
            winnerHand.push(winningTile.tile);
        }
        winnerHand.sort((a, b) => a - b);

        // 判定牌型
        const huResult = this.canHu(winnerIdx, winningTile ? winningTile.tile : null);
        let fanType = '平胡';
        let fanMultiplier = 1;

        if (huResult.is7Pairs) {
            const sevenType = huResult.sevenPairsType;
            if (sevenType === 3) { fanType = '豪华龙七对'; fanMultiplier = 8; }
            else if (sevenType === 2) { fanType = '龙七对'; fanMultiplier = 6; }
            else { fanType = '七对'; fanMultiplier = 4; }
        } else {
            // 检查特殊牌型
            const isAllPong = this.checkAllPong(winnerHand);
            const isQingYiSe = this.checkQingYiSe(winnerHand);

            if (isQingYiSe && isAllPong) { fanType = '清大对子'; fanMultiplier = 8; }
            else if (isQingYiSe) { fanType = '清一色'; fanMultiplier = 6; }
            else if (isAllPong) { fanType = '大对子'; fanMultiplier = 4; }
            else { fanType = '平胡'; fanMultiplier = 1; }
        }

        // 天胡检测（庄家首轮）
        if (winnerIdx === this.dealerIndex && this.turnCount <= 1) {
            fanType = '天胡';
            fanMultiplier = 20;
        }

        // 杠上开花/杠上炮检测
        if (winningTile === null && this.lastDiscard === null) {
            fanType = '杠上开花';
            fanMultiplier += 2;
        }

        // 鸡牌统计
        let chickenCount = 0;
        const chickenDetails = [];

        for (let i = 0; i < 4; i++) {
            const hand = [...this.hands[i]];
            // 统计手中的鸡牌
            for (const t of hand) {
                if (t === this.chickenTile || this.fixedChickens.includes(t)) {
                    if (i === winnerIdx) chickenCount++;
                }
            }
            // 统计碰/杠中的鸡牌
            for (const meld of this.melds[i]) {
                for (const t of meld.tiles) {
                    if (t === this.chickenTile || this.fixedChickens.includes(t)) {
                        if (i === winnerIdx) chickenCount++;
                    }
                }
            }
            // 冲锋鸡
            if (this.rushChickens[i]) {
                chickenCount += this.rushChickens[i].length;
                chickenDetails.push(`玩家${i+1}冲锋鸡×${this.rushChickens[i].length}`);
            }
        }

        chickenDetails.push(`基础鸡${chickenCount}只`);

        // 金鸡倍率
        let chickenMultiplier = 1 + chickenCount * 0.5;
        if (this.goldenChicken) {
            chickenMultiplier *= 2;
            chickenDetails.push('金鸡×2');
        }

        // 满堂鸡
        let fullHouse = false;
        if (this.settings.enableFullHouse) {
            let allHaveChicken = true;
            for (let i = 0; i < 4; i++) {
                const hand = [...this.hands[i]];
                const hasChicken = hand.some(t => t === this.chickenTile || this.fixedChickens.includes(t));
                if (!hasChicken) { allHaveChicken = false; break; }
            }
            if (allHaveChicken) {
                chickenMultiplier *= 2;
                fullHouse = true;
                chickenDetails.push('满堂鸡×2');
            }
        }

        // 最终得分
        const baseScore = this.settings.baseBeans;
        const totalScore = Math.round(baseScore * fanMultiplier * chickenMultiplier);

        this.settlement = {
            winner: winnerIdx,
            winnerName: this.playerNames[winnerIdx],
            fanType,
            fanMultiplier,
            chickenCount,
            chickenMultiplier: chickenMultiplier.toFixed(1),
            goldenChicken: this.goldenChicken,
            fullHouseChicken: fullHouse,
            totalScore,
            chickenDetails,
            isSelfDraw: winningTile === null,
            flippedTile: this.flippedTile,
            chickenTile: this.chickenTile
        };

        // 更新听牌状态（流局包鸡用）
        this.tingPlayers[winnerIdx] = true;

        this.render();
        this.showSettlement();
    }

    checkAllPong(hand) {
        if (hand.length % 3 !== 2) return false;
        for (let i = 0; i < hand.length - 2; i += 3) {
            if (!(hand[i] === hand[i+1] && hand[i+1] === hand[i+2])) {
                return false;
            }
        }
        return hand[hand.length-2] === hand[hand.length-1];
    }

    checkQingYiSe(hand) {
        if (hand.length === 0) return false;
        const suit = Math.floor(hand[0] / 100);
        return hand.every(t => Math.floor(t / 100) === suit);
    }

    endGameLiuJu() {
        this.state = 'settling';
        this.settlement = {
            isLiuJu: true,
            message: '牌墙已摸完，流局！',
            tingPlayers: this.tingPlayers
        };
        this.render();
        this.showSettlement();
    }

    /* ========== UI 按钮 ========== */
    updateActionButtons() {
        const container = document.getElementById('actionButtons');
        if (!container) return;
        container.innerHTML = '';
        container.style.display = 'flex';

        if (this.canHu) {
            const btn = document.createElement('button');
            btn.className = 'mj-btn mj-btn-hu';
            btn.textContent = '胡';
            btn.onclick = () => this.playerHu();
            container.appendChild(btn);
        }
        if (this.canGang) {
            const btn = document.createElement('button');
            btn.className = 'mj-btn mj-btn-gang';
            btn.textContent = '杠';
            btn.onclick = () => {
                if (this.gangTiles && this.gangTiles.length > 0) {
                    this.playerGang(this.gangTiles[0].type);
                }
            };
            container.appendChild(btn);
        }
        if (this.canPong) {
            const btn = document.createElement('button');
            btn.className = 'mj-btn mj-btn-pong';
            btn.textContent = '碰';
            btn.onclick = () => this.playerPong();
            container.appendChild(btn);
        }
        const passBtn = document.createElement('button');
        passBtn.className = 'mj-btn mj-btn-pass';
        passBtn.textContent = '过';
        passBtn.onclick = () => this.playerPass();
        container.appendChild(passBtn);
    }

    clearActionButtons() {
        const container = document.getElementById('actionButtons');
        if (container) {
            container.innerHTML = '';
            container.style.display = 'none';
        }
        if (this.actionTimeout) {
            clearTimeout(this.actionTimeout);
            this.actionTimeout = null;
        }
    }

    showSettlement() {
        const modal = document.getElementById('settleModal');
        const content = document.getElementById('settleContent');
        if (!modal || !content) return;

        if (this.settlement.isLiuJu) {
            content.innerHTML = `
                <div class="settle-header">${this.settlement.message}</div>
            `;
        } else {
            const s = this.settlement;
            const detailsHtml = s.chickenDetails.map(d => `<span class="chicken-tag">${d}</span>`).join('');
            content.innerHTML = `
                <div class="settle-winner">${s.isSelfDraw ? '自摸' : '点炮'} · ${s.winnerName}</div>
                <div class="settle-type">${s.fanType} ×${s.fanMultiplier}番</div>
                <div class="settle-chickens">${detailsHtml}</div>
                <div class="settle-flip">
                    翻鸡：${this.tileName(s.flippedTile)} → 鸡牌：${this.tileName(s.chickenTile)}
                    ${s.goldenChicken ? ' 🐔金鸡' : ''}
                    ${s.fullHouseChicken ? ' 🏠满堂鸡' : ''}
                </div>
                <div class="settle-score">+${s.totalScore} 豆</div>
            `;
        }

        modal.classList.add('show');

        // 再来一局
        document.getElementById('btnRestart').onclick = () => {
            modal.classList.remove('show');
            this.startNewGame();
        };
        document.getElementById('btnCloseSettle').onclick = () => {
            modal.classList.remove('show');
        };
    }

    /* ========== 游戏控制 ========== */
    startNewGame() {
        if (this.actionTimeout) clearTimeout(this.actionTimeout);
        this.dealerIndex = (this.dealerIndex + 1) % 4;
        this.createDeck();
        this.deal();
        this.render();
    }

    /* ========== Canvas 渲染 ========== */
    render() {
        if (!this.ctx) return;
        const ctx = this.ctx;
        const w = this.width;
        const h = this.height;

        // 清屏
        ctx.clearRect(0, 0, w, h);

        // 背景
        const bgGrad = ctx.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, w);
        bgGrad.addColorStop(0, '#2d5a27');
        bgGrad.addColorStop(1, '#1a3a16');
        ctx.fillStyle = bgGrad;
        ctx.fillRect(0, 0, w, h);

        // 桌面纹理
        ctx.fillStyle = 'rgba(255,255,255,0.02)';
        for (let i = 0; i < w; i += 40) {
            for (let j = 0; j < h; j += 40) {
                if ((i / 40 + j / 40) % 2 === 0) {
                    ctx.fillRect(i, j, 40, 40);
                }
            }
        }

        // 中央区域
        const cx = w / 2;
        const cy = h / 2;

        // 弃牌池
        ctx.fillStyle = 'rgba(0,0,0,0.15)';
        ctx.beginPath();
        ctx.roundRect(cx - 140, cy - 100, 280, 200, 12);
        ctx.fill();
        ctx.strokeStyle = 'rgba(255,255,255,0.1)';
        ctx.lineWidth = 1;
        ctx.stroke();

        // 翻鸡展示
        if (this.flippedTile) {
            ctx.fillStyle = '#f0e6d3';
            ctx.font = '12px "Microsoft YaHei", sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('翻鸡基准', cx, cy - 110);
            this.drawTile(ctx, cx - 15, cy - 100, this.flippedTile, false);
        }
        if (this.chickenTile) {
            ctx.fillText('鸡牌', cx + 30, cy - 110);
            this.drawTile(ctx, cx + 20, cy - 100, this.chickenTile, false);
        }

        // 金鸡/满堂鸡指示
        let indicatorY = cy - 125;
        if (this.goldenChicken) {
            ctx.fillStyle = '#FFD700';
            ctx.font = 'bold 11px "Microsoft YaHei"';
            ctx.fillText('🐔金鸡生效', cx, indicatorY);
            indicatorY -= 16;
        }

        // 渲染各玩家牌面
        this.renderPlayer(ctx, 0); // 底部（用户）
        this.renderPlayer(ctx, 1); // 右侧
        this.renderPlayer(ctx, 2); // 顶部
        this.renderPlayer(ctx, 3); // 左侧

        // 弃牌显示
        this.renderDiscards(ctx, cx, cy);

        // 状态文字
        if (this.state === 'idle') {
            ctx.fillStyle = '#f0e6d3';
            ctx.font = '20px "Microsoft YaHei", sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('点击"开始游戏"', cx, cy + 50);
        }

        // 剩余牌数
        ctx.fillStyle = '#ccc';
        ctx.font = '12px "Microsoft YaHei"';
        ctx.textAlign = 'right';
        ctx.fillText(`剩余 ${this.wallRemaining} 张`, w - 20, h - 20);

        if (this.running) {
            this.animFrame = requestAnimationFrame(() => this.render());
        }
    }

    renderPlayer(ctx, idx) {
        if (idx === 0) this.renderPlayerBottom(ctx);
        else if (idx === 1) this.renderPlayerRight(ctx);
        else if (idx === 2) this.renderPlayerTop(ctx);
        else this.renderPlayerLeft(ctx);
    }

    renderPlayerBottom(ctx) {
        const w = this.width;
        const h = this.height;
        const hand = this.hands[0];
        const tileW = 44;
        const tileH = 60;
        const gap = 2;
        const startX = w / 2 - (hand.length * (tileW + gap)) / 2;
        const y = h - tileH - 30;

        // 碰/杠展示
        let meldOffset = 0;
        for (const meld of this.melds[0]) {
            const mx = 20 + meldOffset;
            for (let i = 0; i < meld.tiles.length; i++) {
                this.drawTile(ctx, mx + i * (tileW - 10), y + 10, meld.tiles[i], true);
            }
            meldOffset += meld.tiles.length * (tileW - 10) + 20;
        }

        // 手牌
        for (let i = 0; i < hand.length; i++) {
            const x = startX + i * (tileW + gap);
            const isSelected = (this.currentPlayer === 0 && i === this.selectedTile);
            const isHovered = (i === this.hoverTile && this.currentPlayer === 0);
            const offsetY = isSelected ? -12 : (isHovered ? -6 : 0);
            this.drawTile(ctx, x, y + offsetY, hand[i], true);
        }

        // 玩家名
        ctx.fillStyle = '#f0e6d3';
        ctx.font = 'bold 14px "Microsoft YaHei"';
        ctx.textAlign = 'left';
        ctx.fillText(this.playerNames[0], 20, y + 5);

        // 当前回合指示
        if (this.currentPlayer === 0) {
            ctx.fillStyle = '#FFD700';
            ctx.beginPath();
            ctx.arc(10, y + 35, 6, 0, Math.PI * 2);
            ctx.fill();
        }

        // 已听牌标记
        if (this.tingPlayers[0]) {
            ctx.fillStyle = '#FF6B6B';
            ctx.font = '11px "Microsoft YaHei"';
            ctx.textAlign = 'left';
            ctx.fillText('听牌', w - 50, y + 5);
        }

        // 冲锋鸡标记
        if (this.rushChickens[0]) {
            ctx.fillStyle = '#FFD700';
            ctx.font = '10px "Microsoft YaHei"';
            ctx.textAlign = 'left';
            ctx.fillText(`冲锋鸡×${this.rushChickens[0].length}`, w - 50, y + 20);
        }
    }

    renderPlayerTop(ctx) {
        const w = this.width;
        const h = this.height;
        const hand = this.hands[2];
        const tileW = 30;
        const tileH = 42;
        const gap = 2;
        const startX = w / 2 - (hand.length * (tileW + gap)) / 2;
        const y = 70;

        for (let i = 0; i < hand.length; i++) {
            const x = startX + i * (tileW + gap);
            this.drawTile(ctx, x, y, -1, true); // AI手牌隐藏
        }

        ctx.fillStyle = '#f0e6d3';
        ctx.font = 'bold 13px "Microsoft YaHei"';
        ctx.textAlign = 'center';
        ctx.fillText(this.playerNames[2], w / 2, y - 10);

        if (this.currentPlayer === 2) {
            ctx.fillStyle = '#FFD700';
            ctx.beginPath();
            ctx.arc(w / 2, y + tileH + 15, 6, 0, Math.PI * 2);
            ctx.fill();
        }
        if (this.tingPlayers[2]) {
            ctx.fillStyle = '#FF6B6B';
            ctx.fillText('听牌', w / 2, y - 25);
        }
    }

    renderPlayerRight(ctx) {
        const w = this.width;
        const h = this.height;
        const hand = this.hands[1];
        const tileW = 30;
        const tileH = 42;
        const gap = 2;
        const startY = h / 2 - (hand.length * (tileW + gap)) / 2;
        const x = w - 65;

        for (let i = 0; i < hand.length; i++) {
            const y = startY + i * (tileW + gap);
            this.drawTileVertical(ctx, x, y, -1); // AI手牌隐藏
        }

        ctx.fillStyle = '#f0e6d3';
        ctx.font = 'bold 13px "Microsoft YaHei"';
        ctx.textAlign = 'right';
        ctx.fillText(this.playerNames[1], w - 15, startY - 15);

        if (this.currentPlayer === 1) {
            ctx.fillStyle = '#FFD700';
            ctx.beginPath();
            ctx.arc(w - 20, startY + hand.length * (tileW + gap) / 2, 6, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    renderPlayerLeft(ctx) {
        const hand = this.hands[3];
        const tileW = 30;
        const tileH = 42;
        const gap = 2;
        const startY = this.height / 2 - (hand.length * (tileW + gap)) / 2;
        const x = 15;

        for (let i = 0; i < hand.length; i++) {
            const y = startY + i * (tileW + gap);
            this.drawTileVertical(ctx, x, y, -1); // AI手牌隐藏
        }

        ctx.fillStyle = '#f0e6d3';
        ctx.font = 'bold 13px "Microsoft YaHei"';
        ctx.textAlign = 'left';
        ctx.fillText(this.playerNames[3], 15, startY - 15);

        if (this.currentPlayer === 3) {
            ctx.fillStyle = '#FFD700';
            ctx.beginPath();
            ctx.arc(45, startY + hand.length * (tileW + gap) / 2, 6, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    renderDiscards(ctx, cx, cy) {
        // 在弃牌池中展示各玩家打出的牌
        const allDiscards = [];
        // 底部玩家的弃牌（右上区域）
        this.discards[0].forEach((t, i) => {
            allDiscards.push({ x: cx + 60 + (i % 4) * 44, y: cy - 40 + Math.floor(i / 4) * 62, tile: t });
        });
        // 顶部玩家的弃牌（左下区域）
        this.discards[2].forEach((t, i) => {
            allDiscards.push({ x: cx - 200 + (i % 4) * 44, y: cy - 40 + Math.floor(i / 4) * 62, tile: t });
        });
        // 右侧玩家的弃牌（左上区域）
        this.discards[1].forEach((t, i) => {
            allDiscards.push({ x: cx - 200 + (i % 3) * 44, y: cy - 120 + Math.floor(i / 3) * 62, tile: t });
        });
        // 左侧玩家的弃牌（右下区域）
        this.discards[3].forEach((t, i) => {
            allDiscards.push({ x: cx + 60 + (i % 3) * 44, y: cy - 120 + Math.floor(i / 3) * 62, tile: t });
        });

        for (const d of allDiscards) {
            this.drawTile(ctx, d.x, d.y, d.tile, false);
        }
    }

    /* ========== 牌面绘制 ========== */
    tileName(tile) {
        if (!tile || tile < 100) return '?';
        const suit = Math.floor(tile / 100);
        const num = tile % 100;
        const suitNames = ['', '万', '筒', '条'];
        const numNames = ['', '一', '二', '三', '四', '五', '六', '七', '八', '九'];
        return numNames[num] + suitNames[suit];
    }

    tileSuitColor(tile) {
        const suit = Math.floor(tile / 100);
        if (suit === 1) return '#e74c3c'; // 万-红
        if (suit === 2) return '#3498db'; // 筒-蓝
        return '#27ae60'; // 条-绿
    }

    drawTile(ctx, x, y, tile, faceUp) {
        const w = 40;
        const h = 56;
        const r = 4;

        ctx.save();

        // 阴影
        ctx.shadowColor = 'rgba(0,0,0,0.3)';
        ctx.shadowBlur = 4;
        ctx.shadowOffsetX = 2;
        ctx.shadowOffsetY = 2;

        // 牌面
        ctx.fillStyle = faceUp ? '#FDFBF7' : '#2c5282';
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, r);
        ctx.fill();

        ctx.shadowColor = 'transparent';

        // 边框
        ctx.strokeStyle = faceUp ? '#c4a97d' : '#1a365d';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, r);
        ctx.stroke();

        if (faceUp && tile > 0) {
            const suit = Math.floor(tile / 100);
            const num = tile % 100;
            const numNames = ['', '一', '二', '三', '四', '五', '六', '七', '八', '九'];

            ctx.fillStyle = this.tileSuitColor(tile);
            ctx.font = 'bold 18px "Microsoft YaHei", "SimSun", serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            ctx.fillText(numNames[num], x + w / 2, y + 4);

            // 花色小字
            const suits = ['', '万', '筒', '条'];
            ctx.font = '10px "Microsoft YaHei"';
            ctx.fillText(suits[suit], x + w / 2, y + 28);

            // 数字角标
            ctx.font = 'bold 10px "Microsoft YaHei"';
            ctx.textAlign = 'left';
            ctx.fillText(num, x + 4, y + 12);
            ctx.textAlign = 'right';
            ctx.fillText(num, x + w - 4, y + h - 8);
        }

        // 鸡牌标记
        if (faceUp && tile > 0 && this.chickenTile === tile) {
            ctx.fillStyle = '#FFD700';
            ctx.font = '9px "Microsoft YaHei"';
            ctx.textAlign = 'center';
            ctx.fillText('鸡', x + w / 2, y + h - 14);
        } else if (faceUp && tile > 0 && this.fixedChickens.includes(tile)) {
            ctx.fillStyle = '#FF6B6B';
            ctx.font = '9px "Microsoft YaHei"';
            ctx.textAlign = 'center';
            ctx.fillText('鸡', x + w / 2, y + h - 14);
        }

        ctx.restore();
    }

    drawTileVertical(ctx, x, y, tile) {
        const w = 42;
        const h = 30;
        const r = 4;

        ctx.save();
        ctx.fillStyle = '#2c5282';
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, r);
        ctx.fill();
        ctx.strokeStyle = '#1a365d';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, r);
        ctx.stroke();
        ctx.restore();
    }

    /* ========== 交互 ========== */
    updateHover() {
        if (this.currentPlayer !== 0 || this.state !== 'playing') return;
        const hand = this.hands[0];
        const tileW = 44;
        const gap = 2;
        const startX = this.width / 2 - (hand.length * (tileW + gap)) / 2;
        const tileH = 60;
        const y = this.height - tileH - 30;

        this.hoverTile = -1;
        for (let i = 0; i < hand.length; i++) {
            const x = startX + i * (tileW + gap);
            if (this.mouseX >= x && this.mouseX <= x + tileW && this.mouseY >= y - 12 && this.mouseY <= y + tileH) {
                this.hoverTile = i;
                break;
            }
        }
    }

    handleClick() {
        if (this.state !== 'playing' || this.currentPlayer !== 0) return;

        if (this.canPong || this.canGang || this.canHu) {
            // 有操作按钮时，点击牌面选择出牌
            if (this.hoverTile >= 0) {
                this.selectedTile = this.hoverTile;
                this.render();
            }
            return;
        }

        // 选牌出牌
        if (this.hoverTile >= 0) {
            if (this.selectedTile === this.hoverTile) {
                this.selectedTile = -1;
            } else {
                this.selectedTile = this.hoverTile;
            }
            this.render();
            return;
        }

        // 点击空白区域出牌
        if (this.selectedTile >= 0) {
            this.playerDiscard(this.selectedTile);
        }
    }

    /* ========== 启动 ========== */
    run() {
        this.running = true;
        this.createDeck();
        this.deal();
        this.render();
    }
}

// 全局暴露
window.MahjongGame = MahjongGame;
