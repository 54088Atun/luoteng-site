/**
 * 接水果游戏逻辑
 */

class FruitCatcher {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.basket = { x: 250, width: 100, height: 20 };
        this.fruits = [];
        this.score = 0;
        this.lives = 3;
        this.gameRunning = false;
        this.gameLoop = null;
        this.fruitInterval = null;
        this.fruitsMissed = 0;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('fruitcatcher');
        document.getElementById('highScore').textContent = this.highScore;
        this.setupEventListeners();
        this.draw();
    }

    adjustCanvasSize() {
        const container = this.canvas.parentElement;
        const maxWidth = Math.min(600, container.clientWidth - 32);
        this.canvas.width = maxWidth;
        this.canvas.height = Math.round(maxWidth * 2 / 3);
    }

    startGame() {
        if (this.gameRunning) return;
        
        this.gameRunning = true;
        this.score = 0;
        this.lives = 3;
        this.fruitsMissed = 0;
        this.fruits = [];
        document.getElementById('score').textContent = '0';
        document.getElementById('lives').textContent = '3';
        audioManager.playSound('click');
        
        this.gameLoop = requestAnimationFrame(() => this.update());
        this.fruitInterval = setInterval(() => {
            if (this.gameRunning) {
                this.addFruit();
            }
        }, 1500);
    }

    addFruit() {
        const fruits = ['🍎', '🍌', '🍇', '🍊', '🍓'];
        this.fruits.push({
            x: Math.random() * (this.canvas.width - 40) + 20,
            y: -40,
            emoji: fruits[Math.floor(Math.random() * fruits.length)],
            speed: 2 + Math.random() * 2,
            points: 10
        });
    }

    update() {
        if (!this.gameRunning) return;

        // 更新水果位置
        this.fruits.forEach((fruit, index) => {
            fruit.y += fruit.speed;

            // 检查是否接住
            if (fruit.y > this.canvas.height - 40 &&
                fruit.x > this.basket.x &&
                fruit.x < this.basket.x + this.basket.width) {
                this.score += fruit.points;
                document.getElementById('score').textContent = this.score;
                this.fruits.splice(index, 1);
                audioManager.playSound('collect');
                return;
            }

            // 检查是否掉落
            if (fruit.y > this.canvas.height) {
                this.fruits.splice(index, 1);
                this.fruitsMissed++;
                this.lives--;
                document.getElementById('lives').textContent = this.lives;
                audioManager.playSound('fail');

                if (this.lives <= 0) {
                    this.endGame();
                    return;
                }
            }
        });

        this.draw();
        if (this.gameRunning) {
            this.gameLoop = requestAnimationFrame(() => this.update());
        }
    }

    draw() {
        // 清空画布
        this.ctx.fillStyle = '#87CEEB';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制水果
        this.fruits.forEach(fruit => {
            this.ctx.font = '30px Arial';
            this.ctx.fillText(fruit.emoji, fruit.x, fruit.y);
        });

        // 绘制篮子
        this.ctx.fillStyle = '#8B4513';
        this.ctx.fillRect(this.basket.x, this.canvas.height - 30, this.basket.width, this.basket.height);
    }

    endGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        clearInterval(this.fruitInterval);
        
        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'error'
        });
        
        audioManager.playSound('fail');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('fruitcatcher', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('fruitcatcher', this.score);
    }

    restart() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        clearInterval(this.fruitInterval);
            audioManager.playSound('click');
        this.startGame();
    }

    setupEventListeners() {
        // 鼠标控制
        this.canvas.addEventListener('mousemove', (e) => {
            const rect = this.canvas.getBoundingClientRect();
            this.basket.x = e.clientX - rect.left - this.basket.width / 2;
            this.basket.x = Math.max(0, Math.min(this.canvas.width - this.basket.width, this.basket.x));
        });

        // 键盘控制
        let keys = {};
        document.addEventListener('keydown', (e) => {
            keys[e.key] = true;
        });

        document.addEventListener('keyup', (e) => {
            keys[e.key] = false;
        });

        setInterval(() => {
            if (keys['ArrowLeft']) {
                this.basket.x = Math.max(0, this.basket.x - 5);
            }
            if (keys['ArrowRight']) {
                this.basket.x = Math.min(this.canvas.width - this.basket.width, this.basket.x + 5);
            }
        }, 16);

        document.getElementById('startBtn').addEventListener('click', () => {
            this.startGame();
        });

        document.getElementById('restartBtn').addEventListener('click', () => {
            this.restart();
        });
    }
}

let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new FruitCatcher();
    });
} else {
    game = new FruitCatcher();
}

