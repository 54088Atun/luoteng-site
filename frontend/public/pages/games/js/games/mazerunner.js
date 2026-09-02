/**
 * 迷宫游戏逻辑
 */

class MazeRunner {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.size = 15;
        this.cellSize = 0;
        this.maze = [];
        this.player = { x: 0, y: 0 };
        this.steps = 0;
        this.startTime = 0;
        this.timer = 0;
        this.timerInterval = null;
        this.gameStarted = false;
        this.completed = false;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('mazerunner');
        document.getElementById('highScore').textContent = this.highScore;
        this.generateMaze();
        this.setupEventListeners();
    }

    adjustCanvasSize() {
        const container = this.canvas.parentElement;
        const maxWidth = Math.min(400, container.clientWidth - 32);
        this.canvas.width = maxWidth;
        this.canvas.height = maxWidth;
        this.cellSize = Math.floor(maxWidth / this.size);
    }

    generateMaze() {
        this.maze = Array(this.size).fill(null).map(() => Array(this.size).fill(1));
        this.player = { x: 0, y: 0 };
        this.steps = 0;
        this.gameStarted = false;
        document.getElementById('steps').textContent = '0';
        
        // 使用递归回溯算法生成迷宫
        const stack = [{ x: 0, y: 0 }];
        this.maze[0][0] = 0;

        while (stack.length > 0) {
            const current = stack[stack.length - 1];
            const neighbors = this.getNeighbors(current.x, current.y);

            if (neighbors.length > 0) {
                const next = neighbors[Math.floor(Math.random() * neighbors.length)];
                const wallX = current.x + (next.x - current.x) / 2;
                const wallY = current.y + (next.y - current.y) / 2;
                
                this.maze[next.y][next.x] = 0;
                this.maze[wallY][wallX] = 0;
                stack.push(next);
            } else {
                stack.pop();
            }
        }

        // 确保出口可达
        this.maze[this.size - 1][this.size - 1] = 0;
        
        this.draw();
    }

    getNeighbors(x, y) {
        const neighbors = [];
        const directions = [
            { dx: 0, dy: -2 }, { dx: 2, dy: 0 },
            { dx: 0, dy: 2 }, { dx: -2, dy: 0 }
        ];

        directions.forEach(dir => {
            const nx = x + dir.dx;
            const ny = y + dir.dy;
            if (nx >= 0 && nx < this.size && ny >= 0 && ny < this.size && this.maze[ny][nx] === 1) {
                neighbors.push({ x: nx, y: ny });
            }
        });

        return neighbors;
    }

    move(dx, dy) {
        if (this.completed) return;

        if (!this.gameStarted) {
            this.gameStarted = true;
            this.startTime = Date.now();
            this.timerInterval = setInterval(() => {
                this.timer = Math.floor((Date.now() - this.startTime) / 1000);
                document.getElementById('timer').textContent = Utils.formatTime(this.timer);
            }, 1000);
        }

        const newX = this.player.x + dx;
        const newY = this.player.y + dy;

        if (newX >= 0 && newX < this.size && newY >= 0 && newY < this.size && this.maze[newY][newX] === 0) {
            this.player.x = newX;
            this.player.y = newY;
            this.steps++;
            document.getElementById('steps').textContent = this.steps;
            audioManager.playSound('move');

            if (newX === this.size - 1 && newY === this.size - 1) {
                this.complete();
            }

            this.draw();
        }
    }

    complete() {
        this.completed = true;
        clearInterval(this.timerInterval);
        
        const timeBonus = Math.max(0, 500 - this.timer * 5);
        const stepsBonus = Math.max(0, 300 - this.steps * 2);
        const score = 1000 + timeBonus + stepsBonus;

        GameModal.show({
            title: '恭喜通关',
            message: `用时: ${Utils.formatTime(this.timer)}<br>步数: ${this.steps}<br>得分: <span class="highlight">${score}</span>`,
            type: 'success'
        });
        
        audioManager.playSound('success');

        if (score > this.highScore) {
            this.highScore = score;
            LocalStorageManager.saveHighScore('mazerunner', score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('mazerunner', score);
    }

    draw() {
        this.ctx.fillStyle = '#000';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        this.ctx.fillStyle = '#fff';
        for (let y = 0; y < this.size; y++) {
            for (let x = 0; x < this.size; x++) {
                if (this.maze[y][x] === 0) {
                    this.ctx.fillRect(x * this.cellSize, y * this.cellSize, this.cellSize, this.cellSize);
                }
            }
        }

        // 绘制起点
        this.ctx.fillStyle = '#0f0';
        this.ctx.fillRect(0, 0, this.cellSize, this.cellSize);

        // 绘制终点
        this.ctx.fillStyle = '#f00';
        this.ctx.fillRect((this.size - 1) * this.cellSize, (this.size - 1) * this.cellSize, this.cellSize, this.cellSize);

        // 绘制玩家
        this.ctx.fillStyle = '#00f';
        this.ctx.beginPath();
        this.ctx.arc(
            this.player.x * this.cellSize + this.cellSize / 2,
            this.player.y * this.cellSize + this.cellSize / 2,
            this.cellSize / 3,
            0,
            Math.PI * 2
        );
        this.ctx.fill();
    }

    setupEventListeners() {
        document.addEventListener('keydown', (e) => {
            const keyMap = {
                'ArrowUp': { dx: 0, dy: -1 },
                'ArrowDown': { dx: 0, dy: 1 },
                'ArrowLeft': { dx: -1, dy: 0 },
                'ArrowRight': { dx: 1, dy: 0 }
            };
            
            if (keyMap[e.key]) {
                e.preventDefault();
                this.move(keyMap[e.key].dx, keyMap[e.key].dy);
            }
        });

        document.querySelectorAll('.touch-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const dirMap = {
                    'up': { dx: 0, dy: -1 },
                    'down': { dx: 0, dy: 1 },
                    'left': { dx: -1, dy: 0 },
                    'right': { dx: 1, dy: 0 }
                };
                const dir = dirMap[btn.dataset.direction];
                if (dir) this.move(dir.dx, dir.dy);
            });
        });

        document.getElementById('newMazeBtn').addEventListener('click', () => {
            audioManager.playSound('click');
            clearInterval(this.timerInterval);
            this.generateMaze();
        });
    }
}

let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new MazeRunner();
    });
} else {
    game = new MazeRunner();
}

