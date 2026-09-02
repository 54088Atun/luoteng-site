/**
 * 记忆翻牌游戏逻辑
 */

class MemoryMatch {
    constructor() {
        this.cards = [];
        this.flippedCards = [];
        this.matchedPairs = 0;
        this.moves = 0;
        this.startTime = 0;
        this.timer = 0;
        this.timerInterval = null;
        this.gameStarted = false;
        this.init();
    }

    init() {
        this.highScore = LocalStorageManager.getHighScore('memorymatch');
        document.getElementById('highScore').textContent = this.highScore;
        this.createCards();
        this.setupEventListeners();
    }

    createCards() {
        const symbols = ['🐶', '🐱', '🐭', '🐹', '🐰', '🦊', '🐻', '🐼'];
        const cards = [...symbols, ...symbols]; // 每张卡片两张
        this.shuffle(cards);

        const grid = document.getElementById('memoryGrid');
        grid.innerHTML = '';
        this.cards = [];

        cards.forEach((symbol, index) => {
            const card = document.createElement('div');
            card.className = 'memory-card';
            card.dataset.index = index;
            card.dataset.symbol = symbol;
            
            const cardBack = document.createElement('div');
            cardBack.className = 'card-back';
            cardBack.textContent = '?';
            
            const cardFront = document.createElement('div');
            cardFront.className = 'card-front';
            cardFront.textContent = symbol;
            
            card.appendChild(cardBack);
            card.appendChild(cardFront);
            card.addEventListener('click', () => this.flipCard(index));
            
            grid.appendChild(card);
            this.cards.push({
                element: card,
                symbol: symbol,
                flipped: false,
                matched: false
            });
        });
    }

    shuffle(array) {
        for (let i = array.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [array[i], array[j]] = [array[j], array[i]];
        }
    }

    flipCard(index) {
        const card = this.cards[index];
        
        if (card.flipped || card.matched || this.flippedCards.length >= 2) {
            return;
        }

        if (!this.gameStarted) {
            this.startGame();
        }

        card.flipped = true;
        card.element.classList.add('flipped');
        this.flippedCards.push(index);
        audioManager.playSound('click');

        if (this.flippedCards.length === 2) {
            this.moves++;
            document.getElementById('moves').textContent = this.moves;
            this.checkMatch();
        }
    }

    checkMatch() {
        const [index1, index2] = this.flippedCards;
        const card1 = this.cards[index1];
        const card2 = this.cards[index2];

        if (card1.symbol === card2.symbol) {
            // 匹配成功
            card1.matched = true;
            card2.matched = true;
            card1.element.classList.add('matched');
            card2.element.classList.add('matched');
            this.matchedPairs++;
            audioManager.playSound('success');

            if (this.matchedPairs === 8) {
                setTimeout(() => this.endGame(), 500);
            } else {
                this.flippedCards = [];
            }
        } else {
            // 不匹配，翻回去
            setTimeout(() => {
                card1.flipped = false;
                card2.flipped = false;
                card1.element.classList.remove('flipped');
                card2.element.classList.remove('flipped');
                this.flippedCards = [];
                audioManager.playSound('fail');
            }, 1000);
        }
    }

    startGame() {
        this.gameStarted = true;
        this.startTime = Date.now();
        this.timerInterval = setInterval(() => {
            this.timer = Math.floor((Date.now() - this.startTime) / 1000);
            document.getElementById('timer').textContent = Utils.formatTime(this.timer);
        }, 1000);
    }

    endGame() {
        clearInterval(this.timerInterval);
        const timeBonus = Math.max(0, 300 - this.timer * 10);
        const movesBonus = Math.max(0, 200 - this.moves * 5);
        const score = 1000 + timeBonus + movesBonus;
        GameModal.show({
            title: '恭喜完成',
            message: `用时: ${Utils.formatTime(this.timer)}<br>翻牌: ${this.moves}次<br>得分: <span class="highlight">${score}</span>`,
            type: 'success'
        });
        // 保存最高分
        if (score > this.highScore) {
            this.highScore = score;
            LocalStorageManager.saveHighScore('memorymatch', score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        // 保存到排行榜
        leaderboardManager.addScore('memorymatch', score);
    }

    restart() {
        clearInterval(this.timerInterval);
        this.flippedCards = [];
        this.matchedPairs = 0;
        this.moves = 0;
        this.timer = 0;
        this.gameStarted = false;
        document.getElementById('moves').textContent = '0';
        document.getElementById('timer').textContent = '0';
            audioManager.playSound('click');
        this.createCards();
    }

    setupEventListeners() {
        document.getElementById('restartBtn').addEventListener('click', () => {
            this.restart();
        });
    }
}

// 初始化游戏
let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new MemoryMatch();
    });
} else {
    game = new MemoryMatch();
}

