/**
 * 贪吃蛇游戏逻辑
 */

class Snake {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.gridSize = 20;
        this.tileCount = this.canvas.width / this.gridSize;
        
        this.snake = [{ x: 10, y: 10 }];
        this.dx = 0;
        this.dy = 0;
        this.food = { x: 15, y: 15 };
        this.score = 0;
        this.gameRunning = false;
        this.gameLoop = null;
        this.lastTime = 0;
        this.speed = 150;
        
        this.init();
    }

    init() {
        // 响应式调整画布大小
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('snake');
        document.getElementById('highScore').textContent = this.highScore;
        this.setupEventListeners();
        this.draw();
    }

    adjustCanvasSize() {
        const container = this.canvas.parentElement;
        const maxWidth = Math.min(400, container.clientWidth - 32);
        this.canvas.width = maxWidth;
        this.canvas.height = maxWidth;
        this.tileCount = Math.floor(maxWidth / this.gridSize);
    }

    startGame() {
        if (this.gameRunning) return;
        
        this.gameRunning = true;
        this.snake = [{ x: 10, y: 10 }];
        this.dx = 0;
        this.dy = 0;
        this.score = 0;
        this.lastTime = 0;
        this.generateFood();
        document.getElementById('score').textContent = '0';
        document.getElementById('length').textContent = '3';
        audioManager.playSound('click');
        
        this.gameLoop = requestAnimationFrame((ts) => this._gameLoop(ts));
    }

    _gameLoop(timestamp) {
        if (!this.gameRunning) return;
        if (!this.lastTime) this.lastTime = timestamp;
        const elapsed = timestamp - this.lastTime;
        if (elapsed >= this.speed) {
            this.lastTime = timestamp - (elapsed % this.speed);
            this.update();
        }
        this.draw();
        this.gameLoop = requestAnimationFrame((ts) => this._gameLoop(ts));
    }

    pauseGame() {
        if (!this.gameRunning) return;
        
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        audioManager.playSound('click');
    }

    update() {
        if (!this.gameRunning) return;

        const head = { x: this.snake[0].x + this.dx, y: this.snake[0].y + this.dy };

        // 检查碰撞
        if (head.x < 0 || head.x >= this.tileCount || head.y < 0 || head.y >= this.tileCount) {
            this.endGame();
            return;
        }

        if (this.snake.some(segment => segment.x === head.x && segment.y === head.y)) {
            this.endGame();
            return;
        }

        this.snake.unshift(head);

        // 检查是否吃到食物
        if (head.x === this.food.x && head.y === this.food.y) {
            this.score += 10;
            document.getElementById('score').textContent = this.score;
            document.getElementById('length').textContent = this.snake.length;
            audioManager.playSound('collect');
            const fx = this.food.x * this.gridSize + this.gridSize / 2;
            const fy = this.food.y * this.gridSize + this.gridSize / 2;
            AnimUtils.particleBurst(fx, fy, '#e74c3c', 8, this.canvas.parentElement);
            AnimUtils.scoreFloat(fx, fy - 10, '+10', '#ff0');
            AnimUtils.flash(this.canvas, '#50c878', 1);
            this.generateFood();
        } else {
            this.snake.pop();
        }
    }

    generateFood() {
        do {
            this.food = {
                x: Math.floor(Math.random() * this.tileCount),
                y: Math.floor(Math.random() * this.tileCount)
            };
        } while (this.snake.some(segment => segment.x === this.food.x && segment.y === this.food.y));
    }

    draw() {
        // 清空画布
        this.ctx.fillStyle = '#000';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制网格
        this.ctx.strokeStyle = '#1a1a1a';
        this.ctx.lineWidth = 1;
        for (let i = 0; i <= this.tileCount; i++) {
            const pos = i * this.gridSize;
            this.ctx.beginPath();
            this.ctx.moveTo(pos, 0);
            this.ctx.lineTo(pos, this.canvas.height);
            this.ctx.stroke();
            this.ctx.beginPath();
            this.ctx.moveTo(0, pos);
            this.ctx.lineTo(this.canvas.width, pos);
            this.ctx.stroke();
        }

        // 绘制蛇
        this.ctx.fillStyle = '#50c878';
        this.snake.forEach((segment, index) => {
            if (index === 0) {
                this.ctx.fillStyle = '#4a90e2'; // 蛇头
            } else {
                this.ctx.fillStyle = '#50c878'; // 蛇身
            }
            this.ctx.fillRect(
                segment.x * this.gridSize + 1,
                segment.y * this.gridSize + 1,
                this.gridSize - 2,
                this.gridSize - 2
            );
        });

        // 绘制食物
        this.ctx.fillStyle = '#e74c3c';
        this.ctx.fillRect(
            this.food.x * this.gridSize + 1,
            this.food.y * this.gridSize + 1,
            this.gridSize - 2,
            this.gridSize - 2
        );
    }

    changeDirection(direction) {
        const directions = {
            up: { dx: 0, dy: -1 },
            down: { dx: 0, dy: 1 },
            left: { dx: -1, dy: 0 },
            right: { dx: 1, dy: 0 }
        };

        const newDir = directions[direction];
        if (newDir && !(newDir.dx === -this.dx && newDir.dy === -this.dy)) {
            if (!this.gameRunning) {
                this.startGame();
            }
            this.dx = newDir.dx;
            this.dy = newDir.dy;
        }
    }

    endGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        
        AudioManager._soundShake = true;
        AnimUtils.shake(this.canvas, 400);
        const cx = this.canvas.width / 2;
        const cy = this.canvas.height / 2;
        AnimUtils.particleBurst(cx, cy, '#e74c3c', 20, this.canvas.parentElement);
        
        audioManager.playSound('fail');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('snake', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('snake', this.score);

        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'error'
        });
    }

    setupEventListeners() {
        // 键盘控制
        document.addEventListener('keydown', (e) => {
            const keyMap = {
                'ArrowUp': 'up',
                'ArrowDown': 'down',
                'ArrowLeft': 'left',
                'ArrowRight': 'right',
                'w': 'up',
                's': 'down',
                'a': 'left',
                'd': 'right'
            };
            
            if (keyMap[e.key]) {
                e.preventDefault();
                this.changeDirection(keyMap[e.key]);
            }
        });

        // 触摸控制
        document.querySelectorAll('.touch-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const direction = btn.dataset.direction;
                this.changeDirection(direction);
            });
        });

        // 触摸滑动
        let touchStartX = 0;
        let touchStartY = 0;
        this.canvas.addEventListener('touchstart', (e) => {
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        });

        this.canvas.addEventListener('touchend', (e) => {
            if (!touchStartX || !touchStartY) return;
            
            const touchEndX = e.changedTouches[0].clientX;
            const touchEndY = e.changedTouches[0].clientY;
            
            const diffX = touchEndX - touchStartX;
            const diffY = touchEndY - touchStartY;
            
            if (Math.abs(diffX) > Math.abs(diffY)) {
                this.changeDirection(diffX > 0 ? 'right' : 'left');
            } else {
                this.changeDirection(diffY > 0 ? 'down' : 'up');
            }
            
            touchStartX = 0;
            touchStartY = 0;
        });

        document.getElementById('startBtn').addEventListener('click', () => {
            this.startGame();
        });

        document.getElementById('pauseBtn').addEventListener('click', () => {
            this.pauseGame();
        });
    }
}

// 初始化游戏
let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new Snake();
    });
} else {
    game = new Snake();
}

