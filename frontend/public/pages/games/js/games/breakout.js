/**
 * 打砖块游戏逻辑
 */

class Breakout {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.paddle = { x: 250, width: 100, height: 10 };
        this.ball = { x: 300, y: 300, radius: 8, dx: 1, dy: -1 };
        this.bricks = [];
        this.score = 0;
        this.level = 1;
        this.gameRunning = false;
        this.gameLoop = null;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('breakout');
        document.getElementById('highScore').textContent = this.highScore;
        this.createBricks();
        this.setupEventListeners();
        this.draw();
    }

    adjustCanvasSize() {
        const container = this.canvas.parentElement;
        const maxWidth = Math.min(480, container.clientWidth - 32);
        this.canvas.width = maxWidth;
        this.canvas.height = Math.round(maxWidth * 0.85);
    }

    createBricks() {
        this.bricks = [];
        const rows = 5;
        const cols = 8;
        const brickWidth = (this.canvas.width - 40) / cols;
        const brickHeight = 20;
        const colors = ['#e74c3c', '#e67e22', '#f39c12', '#2ecc71', '#3498db'];

        for (let row = 0; row < rows; row++) {
            for (let col = 0; col < cols; col++) {
                this.bricks.push({
                    x: col * brickWidth + 20,
                    y: row * brickHeight + 50,
                    width: brickWidth - 4,
                    height: brickHeight - 4,
                    color: colors[row],
                    points: (rows - row) * 10
                });
            }
        }
    }

    startGame() {
        if (this.gameRunning) return;
        
        this.gameRunning = true;
        audioManager.playSound('click');
        this.gameLoop = requestAnimationFrame(() => this.update());
    }

    update() {
        if (!this.gameRunning) return;

        // 更新球的位置
        this.ball.x += this.ball.dx;
        this.ball.y += this.ball.dy;

        // 球与左右边界碰撞
        if (this.ball.x - this.ball.radius < 0 || this.ball.x + this.ball.radius > this.canvas.width) {
            this.ball.dx = -this.ball.dx;
            audioManager.playSound('collision');
        }

        // 球与顶部边界碰撞
        if (this.ball.y - this.ball.radius < 0) {
            this.ball.dy = -this.ball.dy;
            audioManager.playSound('collision');
        }

        // 球与挡板碰撞
        if (this.ball.y + this.ball.radius > this.canvas.height - 30 &&
            this.ball.x > this.paddle.x &&
            this.ball.x < this.paddle.x + this.paddle.width) {
            const hitPos = (this.ball.x - (this.paddle.x + this.paddle.width / 2)) / (this.paddle.width / 2);
            this.ball.dy = -Math.abs(this.ball.dy);
            this.ball.dx = hitPos * 5;
            audioManager.playSound('collect');
            AnimUtils.flash(this.canvas, '#fff', 1);
        }

        // 球与砖块碰撞（倒序遍历避免跳过相邻砖块）
        for (let index = this.bricks.length - 1; index >= 0; index--) {
            const brick = this.bricks[index];
            if (this.ball.x + this.ball.radius > brick.x &&
                this.ball.x - this.ball.radius < brick.x + brick.width &&
                this.ball.y + this.ball.radius > brick.y &&
                this.ball.y - this.ball.radius < brick.y + brick.height) {
                this.bricks.splice(index, 1);
                this.score += brick.points;
                document.getElementById('score').textContent = this.score;
                this.ball.dy = -this.ball.dy;
                audioManager.playSound('explosion');
                AnimUtils.particleBurst(brick.x + brick.width/2, brick.y + brick.height/2, brick.color, 6, this.canvas.parentElement);

                if (this.bricks.length === 0) {
                    this.nextLevel();
                }
            }
        }

        // 球掉到底部
        if (this.ball.y > this.canvas.height) {
            this.endGame();
            return;
        }

        this.draw();
        if (this.gameRunning) {
            this.gameLoop = requestAnimationFrame(() => this.update());
        }
    }

    nextLevel() {
        this.level++;
        document.getElementById('level').textContent = this.level;
        this.ball.dx *= 1.1;
        this.ball.dy *= 1.1;
        this.ball.x = this.canvas.width / 2;
        this.ball.y = this.canvas.height / 2;
        this.createBricks();
        audioManager.playSound('success');
    }

    endGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        if (this.keyboardInterval) {
            clearInterval(this.keyboardInterval);
            this.keyboardInterval = null;
        }
        
        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'error'
        });
        
        audioManager.playSound('fail');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('breakout', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('breakout', this.score);
    }

    restart() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        if (this.keyboardInterval) {
            clearInterval(this.keyboardInterval);
            this.keyboardInterval = null;
        }
        this.score = 0;
        this.level = 1;
        this.ball = { x: this.canvas.width / 2, y: this.canvas.height / 2, radius: 8, dx: 1, dy: -1 };
        this.paddle.x = this.canvas.width / 2 - this.paddle.width / 2;
        document.getElementById('score').textContent = '0';
        document.getElementById('level').textContent = '1';
            audioManager.playSound('click');
        this.createBricks();
        this.draw();
    }

    draw() {
        // 清空画布
        this.ctx.fillStyle = '#000';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制砖块
        this.bricks.forEach(brick => {
            this.ctx.fillStyle = brick.color;
            this.ctx.fillRect(brick.x, brick.y, brick.width, brick.height);
        });

        // 绘制挡板
        this.ctx.fillStyle = '#fff';
        this.ctx.fillRect(this.paddle.x, this.canvas.height - 20, this.paddle.width, this.paddle.height);

        // 绘制球
        this.ctx.fillStyle = '#fff';
        this.ctx.beginPath();
        this.ctx.arc(this.ball.x, this.ball.y, this.ball.radius, 0, Math.PI * 2);
        this.ctx.fill();
    }

    setupEventListeners() {
        // 移动挡板通用函数
        const movePaddle = (clientX) => {
            const rect = this.canvas.getBoundingClientRect();
            this.paddle.x = clientX - rect.left - this.paddle.width / 2;
            this.paddle.x = Math.max(0, Math.min(this.canvas.width - this.paddle.width, this.paddle.x));
        };

        // 鼠标控制
        this.canvas.addEventListener('mousemove', (e) => {
            movePaddle(e.clientX);
        });

        // 触摸控制
        this.canvas.addEventListener('touchmove', (e) => {
            e.preventDefault();
            movePaddle(e.touches[0].clientX);
        }, { passive: false });

        this.canvas.addEventListener('touchstart', (e) => {
            e.preventDefault();
            movePaddle(e.touches[0].clientX);
        }, { passive: false });

        // 键盘控制
        let keys = {};
        document.addEventListener('keydown', (e) => {
            keys[e.key] = true;
        });

        document.addEventListener('keyup', (e) => {
            keys[e.key] = false;
        });

        this.keyboardInterval = setInterval(() => {
            if (keys['ArrowLeft']) {
                this.paddle.x = Math.max(0, this.paddle.x - 5);
            }
            if (keys['ArrowRight']) {
                this.paddle.x = Math.min(this.canvas.width - this.paddle.width, this.paddle.x + 5);
            }
        }, 30);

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
        game = new Breakout();
    });
} else {
    game = new Breakout();
}

