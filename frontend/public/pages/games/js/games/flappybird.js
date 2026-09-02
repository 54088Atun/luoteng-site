/**
 * Flappy Bird游戏逻辑
 */

class FlappyBird {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.bird = { x: 100, y: 250, width: 30, height: 30, velocity: 0 };
        this.gravity = 0.117;
        this.jumpPower = -4;
        this.pipes = [];
        this.score = 0;
        this.gameRunning = false;
        this.gameLoop = null;
        this.pipeInterval = null;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('flappybird');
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
        this.bird = { x: 100, y: 250, width: 30, height: 30, velocity: 0 };
        this.pipes = [];
        this.score = 0;
        document.getElementById('score').textContent = '0';
        audioManager.playSound('click');
        
        this.gameLoop = requestAnimationFrame(() => this.update());
        this.pipeInterval = setInterval(() => {
            if (this.gameRunning) {
                this.addPipe();
            }
        }, 2000);
    }

    jump() {
        if (!this.gameRunning) {
            this.startGame();
        }
        this.bird.velocity = this.jumpPower;
        audioManager.playSound('move');
    }

    addPipe() {
        const gap = 150;
        const minHeight = 50;
        const maxHeight = this.canvas.height - gap - minHeight;
        const topHeight = Math.random() * (maxHeight - minHeight) + minHeight;
        
        this.pipes.push({
            x: this.canvas.width,
            topHeight: topHeight,
            bottomY: topHeight + gap,
            width: 50,
            passed: false
        });
    }

    update() {
        if (!this.gameRunning) return;

        // 更新小鸟
        this.bird.velocity += this.gravity;
        this.bird.y += this.bird.velocity;

        // 更新管道
        this.pipes.forEach(pipe => {
            pipe.x -= 3;

            // 检查得分
            if (!pipe.passed && pipe.x + pipe.width < this.bird.x) {
                pipe.passed = true;
                this.score++;
                document.getElementById('score').textContent = this.score;
                audioManager.playSound('collect');
            }
        });

        // 移除离开屏幕的管道
        this.pipes = this.pipes.filter(pipe => pipe.x + pipe.width > 0);

        // 碰撞检测
        if (this.bird.y + this.bird.height > this.canvas.height || this.bird.y < 0) {
            this.endGame();
            return;
        }

        this.pipes.forEach(pipe => {
            if (this.bird.x < pipe.x + pipe.width &&
                this.bird.x + this.bird.width > pipe.x &&
                (this.bird.y < pipe.topHeight || this.bird.y + this.bird.height > pipe.bottomY)) {
                this.endGame();
                return;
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

        // 绘制地面
        this.ctx.fillStyle = '#8B4513';
        this.ctx.fillRect(0, this.canvas.height - 20, this.canvas.width, 20);

        // 绘制管道
        this.ctx.fillStyle = '#228B22';
        this.pipes.forEach(pipe => {
            this.ctx.fillRect(pipe.x, 0, pipe.width, pipe.topHeight);
            this.ctx.fillRect(pipe.x, pipe.bottomY, pipe.width, this.canvas.height - pipe.bottomY);
        });

        // 绘制小鸟
        this.ctx.fillStyle = '#FFD700';
        this.ctx.beginPath();
        this.ctx.arc(this.bird.x + this.bird.width / 2, this.bird.y + this.bird.height / 2, this.bird.width / 2, 0, Math.PI * 2);
        this.ctx.fill();
        
        // 绘制眼睛
        this.ctx.fillStyle = '#000';
        this.ctx.beginPath();
        this.ctx.arc(this.bird.x + this.bird.width / 2 + 5, this.bird.y + this.bird.height / 2 - 5, 3, 0, Math.PI * 2);
        this.ctx.fill();
    }

    endGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        clearInterval(this.pipeInterval);
        
        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'error'
        });
        
        audioManager.playSound('fail');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('flappybird', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('flappybird', this.score);
    }

    restart() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        clearInterval(this.pipeInterval);
            audioManager.playSound('click');
        this.startGame();
    }

    setupEventListeners() {
        document.addEventListener('keydown', (e) => {
            if (e.key === ' ' || e.key === 'ArrowUp') {
                e.preventDefault();
                this.jump();
            }
        });

        this.canvas.addEventListener('click', () => {
            this.jump();
        });

        this.canvas.addEventListener('touchstart', (e) => {
            e.preventDefault();
            this.jump();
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
        game = new FlappyBird();
    });
} else {
    game = new FlappyBird();
}

