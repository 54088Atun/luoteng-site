/**
 * 吃豆人游戏逻辑（简化版）
 */

class Pacman {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.gridSize = 20;
        this.tileCount = this.canvas.width / this.gridSize;
        this.pacman = { x: 10, y: 10, direction: 'right', nextDirection: 'right' };
        this.dots = [];
        this.ghosts = [];
        this.score = 0;
        this.lives = 3;
        this.gameRunning = false;
        this.gameLoop = null;
        this.wallGrid = null;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('pacman');
        document.getElementById('highScore').textContent = this.highScore;
        this.createLevel();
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

    createLevel() {
        this.dots = [];
        // 创建墙壁网格：1=墙，0=路
        this.wallGrid = Array(this.tileCount).fill(null).map(() => Array(this.tileCount).fill(0));
        
        // 设置边界为墙
        for (let i = 0; i < this.tileCount; i++) {
            this.wallGrid[0][i] = 1;
            this.wallGrid[this.tileCount - 1][i] = 1;
            this.wallGrid[i][0] = 1;
            this.wallGrid[i][this.tileCount - 1] = 1;
        }
        
        for (let y = 1; y < this.tileCount - 1; y++) {
            for (let x = 1; x < this.tileCount - 1; x++) {
                if (Math.random() > 0.15) {
                    // 通路，放置豆子
                    this.dots.push({ x, y });
                } else {
                    // 墙壁
                    this.wallGrid[y][x] = 1;
                }
            }
        }
        
        // 确保出生点和附近位置是通路
        this.wallGrid[10][10] = 0;
        this.wallGrid[8][8] = 0;
        this.wallGrid[12][8] = 0;

        this.ghosts = [
            { x: 8, y: 8, dx: 1, dy: 0 },
            { x: 12, y: 8, dx: -1, dy: 0 }
        ];
    }

    startGame() {
        if (this.gameRunning) return;
        
        this.gameRunning = true;
        audioManager.playSound('click');
        this.gameLoop = setInterval(() => {
            this.update();
            this.draw();
        }, 200);
    }

    update() {
        // 移动吃豆人
        const dirs = {
            'up': { dx: 0, dy: -1 },
            'down': { dx: 0, dy: 1 },
            'left': { dx: -1, dy: 0 },
            'right': { dx: 1, dy: 0 }
        };

        const dir = dirs[this.pacman.nextDirection];
        const newX = this.pacman.x + dir.dx;
        const newY = this.pacman.y + dir.dy;

        if (newX >= 0 && newX < this.tileCount && newY >= 0 && newY < this.tileCount && !this.wallGrid[newY][newX]) {
            this.pacman.x = newX;
            this.pacman.y = newY;
            this.pacman.direction = this.pacman.nextDirection;
        }

        // 检查吃豆子
        this.dots = this.dots.filter(dot => {
            if (dot.x === this.pacman.x && dot.y === this.pacman.y) {
                this.score += 10;
                document.getElementById('score').textContent = this.score;
                audioManager.playSound('collect');
                return false;
            }
            return true;
        });

        // 检查完成
        if (this.dots.length === 0) {
            this.complete();
        }

        // 移动敌人
        this.ghosts.forEach(ghost => {
            if (Math.random() < 0.3) {
                const directions = [
                    { dx: 1, dy: 0 }, { dx: -1, dy: 0 },
                    { dx: 0, dy: 1 }, { dx: 0, dy: -1 }
                ];
                const dir = directions[Math.floor(Math.random() * directions.length)];
                ghost.dx = dir.dx;
                ghost.dy = dir.dy;
            }

            const newGX = ghost.x + ghost.dx;
            const newGY = ghost.y + ghost.dy;

            if (newGX >= 0 && newGX < this.tileCount && newGY >= 0 && newGY < this.tileCount && !this.wallGrid[newGY][newGX]) {
                ghost.x = newGX;
                ghost.y = newGY;
            } else {
                ghost.dx = -ghost.dx;
                ghost.dy = -ghost.dy;
            }

            // 碰撞检测
            if (ghost.x === this.pacman.x && ghost.y === this.pacman.y) {
                this.lives--;
                document.getElementById('lives').textContent = this.lives;
                if (this.lives <= 0) {
                    this.endGame();
                } else {
                    this.pacman.x = 10;
                    this.pacman.y = 10;
                    audioManager.playSound('fail');
                }
            }
        });
    }

    complete() {
        this.gameRunning = false;
        clearInterval(this.gameLoop);
        
        GameModal.show({
            title: '恭喜通关',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'success'
        });
        
        audioManager.playSound('success');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('pacman', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('pacman', this.score);
    }

    endGame() {
        this.gameRunning = false;
        clearInterval(this.gameLoop);
        
        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'error'
        });
        
        audioManager.playSound('fail');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('pacman', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('pacman', this.score);
    }

    draw() {
        this.ctx.fillStyle = '#000';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制墙壁
        if (this.wallGrid) {
            this.ctx.fillStyle = '#1a1a6e';
            for (let y = 0; y < this.tileCount; y++) {
                for (let x = 0; x < this.tileCount; x++) {
                    if (this.wallGrid[y][x]) {
                        this.ctx.fillRect(x * this.gridSize, y * this.gridSize, this.gridSize, this.gridSize);
                    }
                }
            }
        }

        // 绘制豆子
        this.ctx.fillStyle = '#fff';
        this.dots.forEach(dot => {
            this.ctx.beginPath();
            this.ctx.arc(
                dot.x * this.gridSize + this.gridSize / 2,
                dot.y * this.gridSize + this.gridSize / 2,
                3,
                0,
                Math.PI * 2
            );
            this.ctx.fill();
        });

        // 绘制吃豆人
        this.ctx.fillStyle = '#FFD700';
        this.ctx.beginPath();
        this.ctx.arc(
            this.pacman.x * this.gridSize + this.gridSize / 2,
            this.pacman.y * this.gridSize + this.gridSize / 2,
            this.gridSize / 2 - 2,
            0,
            Math.PI * 2
        );
        this.ctx.fill();

        // 绘制敌人
        this.ghosts.forEach(ghost => {
            this.ctx.fillStyle = '#f00';
            this.ctx.fillRect(
                ghost.x * this.gridSize + 2,
                ghost.y * this.gridSize + 2,
                this.gridSize - 4,
                this.gridSize - 4
            );
        });
    }

    changeDirection(direction) {
        this.pacman.nextDirection = direction;
    }

    restart() {
        this.gameRunning = false;
        clearInterval(this.gameLoop);
        this.score = 0;
        this.lives = 3;
        this.pacman = { x: 10, y: 10, direction: 'right', nextDirection: 'right' };
        document.getElementById('score').textContent = '0';
        document.getElementById('lives').textContent = '3';
            audioManager.playSound('click');
        this.createLevel();
        this.draw();
    }

    setupEventListeners() {
        document.addEventListener('keydown', (e) => {
            const keyMap = {
                'ArrowUp': 'up',
                'ArrowDown': 'down',
                'ArrowLeft': 'left',
                'ArrowRight': 'right'
            };
            
            if (keyMap[e.key]) {
                e.preventDefault();
                this.changeDirection(keyMap[e.key]);
                if (!this.gameRunning) {
                    this.startGame();
                }
            }
        });

        document.querySelectorAll('.touch-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                this.changeDirection(btn.dataset.direction);
                if (!this.gameRunning) {
                    this.startGame();
                }
            });
        });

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
        game = new Pacman();
    });
} else {
    game = new Pacman();
}

