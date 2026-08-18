/**
 * 弹球游戏逻辑
 */

class Pong {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.paddleHeight = 80;
        this.paddleWidth = 10;
        this.playerY = 160;
        this.aiY = 160;
        this.ball = { x: 300, y: 200, radius: 10, dx: 5, dy: 5 };
        this.playerScore = 0;
        this.aiScore = 0;
        this.gameRunning = false;
        this.gameLoop = null;
        this.keyboardInterval = null;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        const highScoreEl = document.getElementById('highScore');
        if (highScoreEl) {
            this.highScore = LocalStorageManager.getHighScore('pong');
            highScoreEl.textContent = this.highScore;
        } else {
            this.highScore = 0;
        }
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
        this.resetBall();
        audioManager.playSound('click');
        this.gameLoop = requestAnimationFrame(() => this.update());
    }

    pauseGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        audioManager.playSound('click');
    }

    resetBall() {
        this.ball.x = this.canvas.width / 2;
        this.ball.y = this.canvas.height / 2;
        this.ball.dx = (Math.random() > 0.5 ? 1 : -1) * 5;
        this.ball.dy = (Math.random() * 2 - 1) * 5;
    }

    update() {
        if (!this.gameRunning) return;

        // 更新球的位置
        this.ball.x += this.ball.dx;
        this.ball.y += this.ball.dy;

        // 球与上下边界碰撞
        if (this.ball.y - this.ball.radius < 0 || this.ball.y + this.ball.radius > this.canvas.height) {
            this.ball.dy = -this.ball.dy;
            audioManager.playSound('move');
        }

        // 球与玩家挡板碰撞
        if (this.ball.x - this.ball.radius < this.paddleWidth &&
            this.ball.y > this.playerY &&
            this.ball.y < this.playerY + this.paddleHeight) {
            this.ball.dx = -this.ball.dx;
            this.ball.x = this.paddleWidth + this.ball.radius;
            audioManager.playSound('collision');
        }

        // 球与AI挡板碰撞
        if (this.ball.x + this.ball.radius > this.canvas.width - this.paddleWidth &&
            this.ball.y > this.aiY &&
            this.ball.y < this.aiY + this.paddleHeight) {
            this.ball.dx = -this.ball.dx;
            this.ball.x = this.canvas.width - this.paddleWidth - this.ball.radius;
            audioManager.playSound('collision');
        }

        // AI移动
        const aiCenter = this.aiY + this.paddleHeight / 2;
        if (aiCenter < this.ball.y - 10) {
            this.aiY += 4;
        } else if (aiCenter > this.ball.y + 10) {
            this.aiY -= 4;
        }

        // 限制AI挡板位置
        this.aiY = Math.max(0, Math.min(this.canvas.height - this.paddleHeight, this.aiY));

        // 检查得分
        if (this.ball.x < 0) {
            this.aiScore++;
            document.getElementById('aiScore').textContent = this.aiScore;
            AnimUtils.particleBurst(this.canvas.width, this.ball.y, '#e74c3c', 12, this.canvas.parentElement);
            AnimUtils.scoreFloat(this.canvas.width * 0.9, this.ball.y, '+1', '#f00');
            this.checkWin();
            this.resetBall();
            audioManager.playSound('fail');
        } else if (this.ball.x > this.canvas.width) {
            this.playerScore++;
            document.getElementById('playerScore').textContent = this.playerScore;
            AnimUtils.particleBurst(0, this.ball.y, '#2ecc71', 12, this.canvas.parentElement);
            AnimUtils.scoreFloat(10, this.ball.y, '+1', '#0f0');
            this.checkWin();
            this.resetBall();
            audioManager.playSound('success');
        }

        this.draw();
        if (this.gameRunning) {
            this.gameLoop = requestAnimationFrame(() => this.update());
        }
    }

    checkWin() {
        if (this.playerScore >= 5) {
            this.endGame('玩家');
        } else if (this.aiScore >= 5) {
            this.endGame('AI');
        }
    }

    endGame(winner) {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        if (this.keyboardInterval) {
            clearInterval(this.keyboardInterval);
            this.keyboardInterval = null;
        }
        
        audioManager.playSound('success');
        if (winner === '玩家') {
            leaderboardManager.addScore('pong', this.playerScore);
        }
        GameModal.show({
            title: `${winner} 获胜`,
            message: winner === '玩家' ? `得分: <span class="highlight">${this.playerScore}</span>` : '再接再厉！',
            type: 'success'
        });
    }

    restart() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        this.playerScore = 0;
        this.aiScore = 0;
        this.playerY = 160;
        this.aiY = 160;
        document.getElementById('playerScore').textContent = '0';
        document.getElementById('aiScore').textContent = '0';
            this.resetBall();
        this.draw();
    }

    draw() {
        // 清空画布
        this.ctx.fillStyle = '#000';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制中线
        this.ctx.strokeStyle = '#fff';
        this.ctx.setLineDash([5, 5]);
        this.ctx.beginPath();
        this.ctx.moveTo(this.canvas.width / 2, 0);
        this.ctx.lineTo(this.canvas.width / 2, this.canvas.height);
        this.ctx.stroke();
        this.ctx.setLineDash([]);

        // 绘制挡板
        this.ctx.fillStyle = '#fff';
        this.ctx.fillRect(0, this.playerY, this.paddleWidth, this.paddleHeight);
        this.ctx.fillRect(this.canvas.width - this.paddleWidth, this.aiY, this.paddleWidth, this.paddleHeight);

        // 绘制球
        this.ctx.beginPath();
        this.ctx.arc(this.ball.x, this.ball.y, this.ball.radius, 0, Math.PI * 2);
        this.ctx.fill();
    }

    setupEventListeners() {
        // 移动挡板通用函数（垂直方向）
        const movePaddle = (clientY) => {
            const rect = this.canvas.getBoundingClientRect();
            const y = clientY - rect.top;
            this.playerY = Math.max(0, Math.min(this.canvas.height - this.paddleHeight, y - this.paddleHeight / 2));
        };

        // 鼠标控制
        this.canvas.addEventListener('mousemove', (e) => {
            movePaddle(e.clientY);
        });

        // 触摸控制
        this.canvas.addEventListener('touchmove', (e) => {
            e.preventDefault();
            movePaddle(e.touches[0].clientY);
        }, { passive: false });

        this.canvas.addEventListener('touchstart', (e) => {
            e.preventDefault();
            movePaddle(e.touches[0].clientY);
        }, { passive: false });

        // 键盘控制
        let keys = {};
        document.addEventListener('keydown', (e) => {
            keys[e.key] = true;
            if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
                e.preventDefault();
            }
        });

        document.addEventListener('keyup', (e) => {
            keys[e.key] = false;
        });

        this.keyboardInterval = setInterval(() => {
            if (keys['ArrowUp']) {
                this.playerY = Math.max(0, this.playerY - 5);
            }
            if (keys['ArrowDown']) {
                this.playerY = Math.min(this.canvas.height - this.paddleHeight, this.playerY + 5);
            }
        }, 16);

        document.getElementById('startBtn').addEventListener('click', () => {
            this.startGame();
        });

        document.getElementById('pauseBtn').addEventListener('click', () => {
            this.pauseGame();
        });
    }
}

let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new Pong();
    });
} else {
    game = new Pong();
}

