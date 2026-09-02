/**
 * 赛车游戏逻辑
 */

class Racer {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.car = { x: 175, width: 50, height: 80 };
        this.obstacles = [];
        this.coins = [];
        this.distance = 0;
        this.coinsCollected = 0;
        this.gameRunning = false;
        this.gameLoop = null;
        this.spawnInterval = null;
        this.touchMoveDirection = null;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('racer');
        document.getElementById('highScore').textContent = this.highScore;
        this.setupEventListeners();
        this.draw();
    }

    adjustCanvasSize() {
        const container = this.canvas.parentElement;
        const maxWidth = Math.min(400, container.clientWidth - 32);
        this.canvas.width = maxWidth;
        this.canvas.height = Math.round(maxWidth * 1.5);
    }

    startGame() {
        if (this.gameRunning) return;
        
        this.gameRunning = true;
        this.car.x = 175;
        this.obstacles = [];
        this.coins = [];
        this.distance = 0;
        this.coinsCollected = 0;
        document.getElementById('distance').textContent = '0';
        document.getElementById('coins').textContent = '0';
        audioManager.playSound('click');
        
        // 清理旧interval防止重复累积
        if (this.spawnInterval) {
            clearInterval(this.spawnInterval);
        }
        
        this.gameLoop = requestAnimationFrame(() => this.update());
        
        this.spawnInterval = setInterval(() => {
            if (this.gameRunning) {
                if (Math.random() < 0.3) {
                    this.obstacles.push({
                        x: Math.random() * (this.canvas.width - 50),
                        y: -50,
                        width: 50,
                        height: 50
                    });
                }
                if (Math.random() < 0.2) {
                    this.coins.push({
                        x: Math.random() * (this.canvas.width - 30),
                        y: -30,
                        width: 30,
                        height: 30
                    });
                }
            }
        }, 2000);
    }

    update() {
        if (!this.gameRunning) return;

        if (this.touchMoveDirection) {
            this.move(this.touchMoveDirection);
        }

        this.distance += 1;
        document.getElementById('distance').textContent = Math.floor(this.distance / 10);

        // 更新障碍物
        this.obstacles.forEach((obstacle, index) => {
            obstacle.y += 5;

            // 碰撞检测
            if (obstacle.x < this.car.x + this.car.width &&
                obstacle.x + obstacle.width > this.car.x &&
                obstacle.y < this.canvas.height &&
                obstacle.y + obstacle.height > this.canvas.height - 100) {
                this.endGame();
                return;
            }

            if (obstacle.y > this.canvas.height) {
                this.obstacles.splice(index, 1);
            }
        });

        // 更新金币
        this.coins.forEach((coin, index) => {
            coin.y += 5;

            // 收集检测
            if (coin.x < this.car.x + this.car.width &&
                coin.x + coin.width > this.car.x &&
                coin.y > this.canvas.height - 100 &&
                coin.y < this.canvas.height) {
                this.coinsCollected++;
                document.getElementById('coins').textContent = this.coinsCollected;
                this.coins.splice(index, 1);
                audioManager.playSound('collect');
                return;
            }

            if (coin.y > this.canvas.height) {
                this.coins.splice(index, 1);
            }
        });

        this.draw();
        if (this.gameRunning) {
            this.gameLoop = requestAnimationFrame(() => this.update());
        }
    }

    draw() {
        // 清空画布
        this.ctx.fillStyle = '#333';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制道路标记
        this.ctx.strokeStyle = '#fff';
        this.ctx.setLineDash([20, 20]);
        this.ctx.lineWidth = 3;
        this.ctx.beginPath();
        this.ctx.moveTo(this.canvas.width / 2, 0);
        this.ctx.lineTo(this.canvas.width / 2, this.canvas.height);
        this.ctx.stroke();
        this.ctx.setLineDash([]);

        // 绘制障碍物
        this.ctx.fillStyle = '#f00';
        this.obstacles.forEach(obstacle => {
            this.ctx.fillRect(obstacle.x, obstacle.y, obstacle.width, obstacle.height);
        });

        // 绘制金币
        this.ctx.fillStyle = '#FFD700';
        this.coins.forEach(coin => {
            this.ctx.beginPath();
            this.ctx.arc(
                coin.x + coin.width / 2,
                coin.y + coin.height / 2,
                coin.width / 2,
                0,
                Math.PI * 2
            );
            this.ctx.fill();
        });

        // 绘制车辆
        this.ctx.fillStyle = '#4a90e2';
        this.ctx.fillRect(
            this.car.x,
            this.canvas.height - 100,
            this.car.width,
            this.car.height
        );
    }

    move(direction) {
        if (direction === 'left') {
            this.car.x = Math.max(0, this.car.x - 10);
        } else if (direction === 'right') {
            this.car.x = Math.min(this.canvas.width - this.car.width, this.car.x + 10);
        }
    }

    endGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        if (this.spawnInterval) {
            clearInterval(this.spawnInterval);
            this.spawnInterval = null;
        }
        
        const score = Math.floor(this.distance / 10) + this.coinsCollected * 50;
        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${score}</span>`,
            type: 'error'
        });
    }

    restart() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
            audioManager.playSound('click');
        this.startGame();
    }

    setupEventListeners() {
        let keys = {};
        document.addEventListener('keydown', (e) => {
            keys[e.key] = true;
            if (e.key === 'ArrowLeft' || e.key === 'a' || e.key === 'A') {
                this.move('left');
            }
            if (e.key === 'ArrowRight' || e.key === 'd' || e.key === 'D') {
                this.move('right');
            }
        });

        document.addEventListener('keyup', (e) => {
            keys[e.key] = false;
        });

        document.getElementById('startBtn').addEventListener('click', () => {
            this.startGame();
        });

        document.getElementById('restartBtn').addEventListener('click', () => {
            this.restart();
        });

        // 触摸方向键
        const touchLeft = document.getElementById('touchLeft');
        const touchRight = document.getElementById('touchRight');

        touchLeft.addEventListener('touchstart', (e) => {
            e.preventDefault();
            this.touchMoveDirection = 'left';
        });
        touchLeft.addEventListener('touchend', (e) => {
            e.preventDefault();
            this.touchMoveDirection = null;
        });
        touchLeft.addEventListener('touchcancel', (e) => {
            this.touchMoveDirection = null;
        });

        touchRight.addEventListener('touchstart', (e) => {
            e.preventDefault();
            this.touchMoveDirection = 'right';
        });
        touchRight.addEventListener('touchend', (e) => {
            e.preventDefault();
            this.touchMoveDirection = null;
        });
        touchRight.addEventListener('touchcancel', (e) => {
            this.touchMoveDirection = null;
        });
    }
}

let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new Racer();
    });
} else {
    game = new Racer();
}

