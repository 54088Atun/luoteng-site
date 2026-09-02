/**
 * 跳一跳游戏逻辑
 */

class JumpGame {
    constructor() {
        this.canvas = document.getElementById('gameCanvas');
        this.ctx = this.canvas.getContext('2d');
        this.player = { x: 200, y: 500, width: 30, height: 30 };
        this.platforms = [];
        this.power = 0;
        this.charging = false;
        this.score = 0;
        this.gameRunning = false;
        this.gameLoop = null;
        this.init();
    }

    init() {
        this.adjustCanvasSize();
        window.addEventListener('resize', () => this.adjustCanvasSize());
        
        this.highScore = LocalStorageManager.getHighScore('jumpgame');
        document.getElementById('highScore').textContent = this.highScore;
        this.createInitialPlatforms();
        this.setupEventListeners();
        this.draw();
    }

    adjustCanvasSize() {
        const container = this.canvas.parentElement;
        const maxWidth = Math.min(400, container.clientWidth - 32);
        this.canvas.width = maxWidth;
        this.canvas.height = Math.round(maxWidth * 1.5);
    }

    createInitialPlatforms() {
        this.platforms = [
            { x: 150, y: 550, width: 100 },
            { x: 250, y: 450, width: 80 },
            { x: 100, y: 350, width: 90 }
        ];
    }

    startGame() {
        if (this.gameRunning) return;
        
        this.gameRunning = true;
        this.score = 0;
        this.player = { x: 200, y: 500, width: 30, height: 30 };
        this.createInitialPlatforms();
        document.getElementById('score').textContent = '0';
        audioManager.playSound('click');
        this.gameLoop = requestAnimationFrame(() => this.update());
    }

    charge() {
        if (!this.gameRunning) {
            this.startGame();
        }
        this.charging = true;
    }

    release() {
        if (!this.charging) return;
        
        this.charging = false;
        const jumpDistance = this.power * 2;
        const targetX = this.player.x + jumpDistance;
        
        // 检查是否有平台在目标位置
        const targetPlatform = this.platforms.find(p => 
            targetX >= p.x && targetX <= p.x + p.width && p.y < this.player.y
        );

        if (targetPlatform) {
            this.player.x = targetX;
            this.player.y = targetPlatform.y - this.player.height;
            this.score++;
            document.getElementById('score').textContent = this.score;
            audioManager.playSound('success');
            
            // 生成新平台
            this.generateNewPlatform();
        } else {
            this.endGame();
        }
        
        this.power = 0;
    }

    generateNewPlatform() {
        const lastPlatform = this.platforms[this.platforms.length - 1];
        const newX = Math.random() * (this.canvas.width - 100) + 50;
        const newY = lastPlatform.y - 100 - Math.random() * 50;
        const newWidth = 60 + Math.random() * 60;
        
        this.platforms.push({ x: newX, y: newY, width: newWidth });
        
        // 移除离开屏幕的平台
        this.platforms = this.platforms.filter(p => p.y < this.canvas.height + 100);
    }

    update() {
        if (!this.gameRunning) return;

        if (this.charging) {
            this.power = Math.min(100, this.power + 2);
        }

        this.draw();
        if (this.gameRunning) {
            this.gameLoop = requestAnimationFrame(() => this.update());
        }
    }

    draw() {
        // 清空画布
        this.ctx.fillStyle = '#87CEEB';
        this.ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);

        // 绘制平台
        this.ctx.fillStyle = '#8B4513';
        this.platforms.forEach(platform => {
            this.ctx.fillRect(platform.x, platform.y, platform.width, 20);
        });

        // 绘制玩家
        this.ctx.fillStyle = '#FF6347';
        this.ctx.fillRect(this.player.x, this.player.y, this.player.width, this.player.height);

        // 绘制蓄力条
        if (this.charging) {
            this.ctx.fillStyle = '#FFD700';
            this.ctx.fillRect(50, this.canvas.height - 30, this.power * 3, 20);
            this.ctx.strokeStyle = '#000';
            this.ctx.strokeRect(50, this.canvas.height - 30, 300, 20);
        }
    }

    endGame() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        
        GameModal.show({
            title: '游戏结束',
            message: `得分: <span class="highlight">${this.score}</span>`,
            type: 'error'
        });
        
        audioManager.playSound('fail');

        if (this.score > this.highScore) {
            this.highScore = this.score;
            LocalStorageManager.saveHighScore('jumpgame', this.score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('jumpgame', this.score);
    }

    restart() {
        this.gameRunning = false;
        cancelAnimationFrame(this.gameLoop);
        this.power = 0;
        this.charging = false;
            audioManager.playSound('click');
        this.startGame();
    }

    setupEventListeners() {
        this.canvas.addEventListener('mousedown', () => {
            this.charge();
        });

        this.canvas.addEventListener('mouseup', () => {
            this.release();
        });

        this.canvas.addEventListener('touchstart', (e) => {
            e.preventDefault();
            this.charge();
        });

        this.canvas.addEventListener('touchend', (e) => {
            e.preventDefault();
            this.release();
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
        game = new JumpGame();
    });
} else {
    game = new JumpGame();
}

