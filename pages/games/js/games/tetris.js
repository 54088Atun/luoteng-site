/**
 * 俄罗斯方块游戏逻辑
 */

class Tetris {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.gridSize = 30;
        this.cols = 10;
        this.rows = 20;
        this.grid = Array(this.rows).fill(null).map(() => Array(this.cols).fill(0));
        this.pieces = [
            [[1,1,1,1]], // I
            [[1,1],[1,1]], // O
            [[0,1,0],[1,1,1]], // T
            [[0,1,1],[1,1,0]], // S
            [[1,1,0],[0,1,1]], // Z
            [[1,0,0],[1,1,1]], // J
            [[0,0,1],[1,1,1]]  // L
        ];
        this.colors = ['#000', '#00f', '#0f0', '#f00', '#ff0', '#0ff', '#f0f', '#fff'];
        this.currentPiece = null;
        this.currentX = 0;
        this.currentY = 0;
        this.score = 0;
        this.level = 1;
        this.lines = 0;
        this.gameRunning = false;
        this.gameLoop = null;
        this.dropInterval = null;
        this.lastTime = 0;
        this.speed = 1000;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('tetris');
        document.getElementById('highScore').textContent = this.highScore;
        this.setupEventListeners();
        this.draw();
    }

    adjustCanvasSize() {
        const container = this.canvas.parentElement;
        const maxWidth = Math.min(300, container.clientWidth - 32);
        this.canvas.width = maxWidth;
        this.canvas.height = maxWidth * 2;
    }

    startGame() {
        if (this.gameRunning) return;
        
        this.gameRunning = true;
        this.grid = Array(this.rows).fill(null).map(() => Array(this.cols).fill(0));
        this.score = 0;
        this.level = 1;
        this.lines = 0;
        this.lastTime = 0;
        document.getElementById('score').textContent = '0';
        document.getElementById('level').textContent = '1';
        audioManager.playSound('click');
        this.spawnPiece();
        this.speed = Math.max(100, 1000 - (this.level - 1) * 100);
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
        if (this.gameRunning) {
            this.gameRunning = false;
            cancelAnimationFrame(this.gameLoop);
            this.gameLoop = null;
            audioManager.playSound('click');
        }
    }

    resumeGame() {
        if (!this.gameRunning && this.currentPiece) {
            this.gameRunning = true;
            this.lastTime = 0;
            this.speed = Math.max(100, 1000 - (this.level - 1) * 100);
            this.gameLoop = requestAnimationFrame((ts) => this._gameLoop(ts));
            this.draw();
            audioManager.playSound('click');
        }
    }

    spawnPiece() {
        const pieceIndex = Math.floor(Math.random() * this.pieces.length);
        this.currentPiece = this.pieces[pieceIndex].map(row => [...row]);
        this.currentX = Math.floor(this.cols / 2) - Math.floor(this.currentPiece[0].length / 2);
        this.currentY = 0;
        
        if (this.checkCollision()) {
            this.endGame();
        }
    }

    checkCollision() {
        for (let y = 0; y < this.currentPiece.length; y++) {
            for (let x = 0; x < this.currentPiece[y].length; x++) {
                if (this.currentPiece[y][x]) {
                    const newX = this.currentX + x;
                    const newY = this.currentY + y;
                    
                    if (newX < 0 || newX >= this.cols || newY >= this.rows) {
                        return true;
                    }
                    
                    if (newY >= 0 && this.grid[newY][newX]) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    placePiece() {
        for (let y = 0; y < this.currentPiece.length; y++) {
            for (let x = 0; x < this.currentPiece[y].length; x++) {
                if (this.currentPiece[y][x]) {
                    const gridY = this.currentY + y;
                    const gridX = this.currentX + x;
                    if (gridY >= 0) {
                        this.grid[gridY][gridX] = 1;
                    }
                }
            }
        }
        this.clearLines();
        this.spawnPiece();
    }

    clearLines() {
        let linesCleared = 0;
        for (let y = this.rows - 1; y >= 0; y--) {
            if (this.grid[y].every(cell => cell !== 0)) {
                this.grid.splice(y, 1);
                this.grid.unshift(Array(this.cols).fill(0));
                linesCleared++;
                y++;
            }
        }
        
        if (linesCleared > 0) {
            this.lines += linesCleared;
            const points = [0, 100, 300, 500, 800];
            this.score += points[linesCleared] * this.level;
            this.level = Math.floor(this.lines / 10) + 1;
            document.getElementById('score').textContent = this.score;
            document.getElementById('level').textContent = this.level;
            audioManager.playSound(linesCleared >= 4 ? 'combo' : 'success');
            const cx = this.canvas.parentElement.offsetWidth / 2;
            const cy = this.canvas.parentElement.offsetHeight / 2;
            AnimUtils.particleBurst(cx, cy, '#0f0', linesCleared * 10, this.canvas.parentElement);
            AnimUtils.scoreFloat(cx, cy, `\u00d7${linesCleared}`, '#ff0');
            this.speed = Math.max(100, 1000 - (this.level - 1) * 100);
        }
    }

    rotatePiece() {
        const rotated = this.currentPiece[0].map((_, i) =>
            this.currentPiece.map(row => row[i]).reverse()
        );
        const original = this.currentPiece;
        this.currentPiece = rotated;
        
        if (this.checkCollision()) {
            this.currentPiece = original;
        } else {
            audioManager.playSound('move');
        }
    }

    movePiece(dx, dy) {
        this.currentX += dx;
        this.currentY += dy;
        
        if (this.checkCollision()) {
            this.currentX -= dx;
            this.currentY -= dy;
            
            if (dy > 0) {
                AnimUtils.flash(this.canvas, '#0f0', 1);
                audioManager.playSound('drop');
                this.placePiece();
            }
            return false;
        }
        
        if (dx !== 0) {
            audioManager.playSound('move');
        }
        return true;
    }

    update() {
        if (!this.gameRunning) return;
        
        if (!this.movePiece(0, 1)) {
            // 无法下移，放置方块
        }
        
        this.draw();
    }

    draw() {
        // 清空画布
        this.ctx.fillStyle = '#000';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制网格
        this.ctx.strokeStyle = '#333';
        for (let i = 0; i <= this.cols; i++) {
            this.ctx.beginPath();
            this.ctx.moveTo(i * this.gridSize, 0);
            this.ctx.lineTo(i * this.gridSize, this.canvas.height);
            this.ctx.stroke();
        }
        for (let i = 0; i <= this.rows; i++) {
            this.ctx.beginPath();
            this.ctx.moveTo(0, i * this.gridSize);
            this.ctx.lineTo(this.canvas.width, i * this.gridSize);
            this.ctx.stroke();
        }

        // 绘制已放置的方块
        this.ctx.fillStyle = '#0f0';
        for (let y = 0; y < this.rows; y++) {
            for (let x = 0; x < this.cols; x++) {
                if (this.grid[y][x]) {
                    this.ctx.fillRect(x * this.gridSize + 1, y * this.gridSize + 1, this.gridSize - 2, this.gridSize - 2);
                }
            }
        }

        // 绘制当前方块
        if (this.currentPiece) {
            this.ctx.fillStyle = '#00f';
            for (let y = 0; y < this.currentPiece.length; y++) {
                for (let x = 0; x < this.currentPiece[y].length; x++) {
                    if (this.currentPiece[y][x]) {
                        const drawX = (this.currentX + x) * this.gridSize + 1;
                        const drawY = (this.currentY + y) * this.gridSize + 1;
                        this.ctx.fillRect(drawX, drawY, this.gridSize - 2, this.gridSize - 2);
                    }
                }
            }
        }
    }

    endGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        
        AnimUtils.shake(this.canvas, 400);
        
        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'error'
        });
        
        audioManager.playSound('gameOver');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('tetris', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('tetris', this.score);
    }

    setupEventListeners() {
        document.addEventListener('keydown', (e) => {
            if (!this.gameRunning && e.key !== ' ') return;
            
            switch(e.key) {
                case 'ArrowLeft':
                    e.preventDefault();
                    this.movePiece(-1, 0);
                    break;
                case 'ArrowRight':
                    e.preventDefault();
                    this.movePiece(1, 0);
                    break;
                case 'ArrowDown':
                    e.preventDefault();
                    this.movePiece(0, 1);
                    break;
                case 'ArrowUp':
                case ' ':
                    e.preventDefault();
                    this.rotatePiece();
                    break;
            }
            this.draw();
        });

        document.getElementById('rotateBtn').addEventListener('click', () => {
            if (!this.gameRunning) return;
            this.rotatePiece();
            this.draw();
        });

        document.querySelectorAll('.touch-btn[data-action]').forEach(btn => {
            btn.addEventListener('click', () => {
                const action = btn.dataset.action;
                if (action === 'left') this.movePiece(-1, 0);
                if (action === 'right') this.movePiece(1, 0);
                if (action === 'down') this.movePiece(0, 1);
                this.draw();
            });
        });

        document.getElementById('startBtn').addEventListener('click', () => {
            this.startGame();
        });

        document.getElementById('pauseBtn').addEventListener('click', () => {
            if (this.gameRunning) {
                this.pauseGame();
            } else {
                this.resumeGame();
            }
        });
    }
}

let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new Tetris();
    });
} else {
    game = new Tetris();
}

