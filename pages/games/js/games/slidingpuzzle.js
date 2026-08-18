/**
 * 拼图游戏逻辑
 */

class SlidingPuzzle {
    constructor() {
        this.size = 4;
        this.grid = [];
        this.emptyPos = { row: 3, col: 3 };
        this.moves = 0;
        this.startTime = 0;
        this.timer = 0;
        this.timerInterval = null;
        this.gameStarted = false;
        this.init();
    }

    init() {
        this.highScore = LocalStorageManager.getHighScore('slidingpuzzle');
        document.getElementById('highScore').textContent = this.highScore;
        this.newGame();
        this.setupEventListeners();
    }

    newGame() {
        // 创建有序数组
        const numbers = [];
        for (let i = 1; i < 16; i++) {
            numbers.push(i);
        }
        numbers.push(0); // 空格

        // 打乱数组（确保可解）
        let inversions = 0;
        do {
            this.shuffle(numbers);
            inversions = this.countInversions(numbers);
        } while (inversions % 2 !== 0 || numbers[numbers.length - 1] !== 0);

        // 转换为网格
        this.grid = [];
        for (let row = 0; row < this.size; row++) {
            this.grid[row] = [];
            for (let col = 0; col < this.size; col++) {
                const index = row * this.size + col;
                this.grid[row][col] = numbers[index];
                if (numbers[index] === 0) {
                    this.emptyPos = { row, col };
                }
            }
        }

        this.moves = 0;
        this.timer = 0;
        this.gameStarted = false;
        document.getElementById('moves').textContent = '0';
        document.getElementById('timer').textContent = '0';
        clearInterval(this.timerInterval);
        this.render();
    }

    shuffle(array) {
        for (let i = array.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [array[i], array[j]] = [array[j], array[i]];
        }
    }

    countInversions(array) {
        let count = 0;
        for (let i = 0; i < array.length - 1; i++) {
            for (let j = i + 1; j < array.length; j++) {
                if (array[i] > array[j] && array[i] !== 0 && array[j] !== 0) {
                    count++;
                }
            }
        }
        return count;
    }

    canMove(row, col) {
        const dr = Math.abs(row - this.emptyPos.row);
        const dc = Math.abs(col - this.emptyPos.col);
        return (dr === 1 && dc === 0) || (dr === 0 && dc === 1);
    }

    move(row, col) {
        if (!this.canMove(row, col)) return;

        if (!this.gameStarted) {
            this.gameStarted = true;
            this.startTime = Date.now();
            this.timerInterval = setInterval(() => {
                this.timer = Math.floor((Date.now() - this.startTime) / 1000);
                document.getElementById('timer').textContent = Utils.formatTime(this.timer);
            }, 1000);
        }

        // 交换
        [this.grid[this.emptyPos.row][this.emptyPos.col], this.grid[row][col]] =
            [this.grid[row][col], this.grid[this.emptyPos.row][this.emptyPos.col]];
        
        this.emptyPos = { row, col };
        this.moves++;
        document.getElementById('moves').textContent = this.moves;
        audioManager.playSound('move');

        this.checkWin();
        this.render();
    }

    checkWin() {
        let expected = 1;
        for (let row = 0; row < this.size; row++) {
            for (let col = 0; col < this.size; col++) {
                if (row === this.size - 1 && col === this.size - 1) {
                    if (this.grid[row][col] !== 0) return;
                } else {
                    if (this.grid[row][col] !== expected) return;
                    expected++;
                }
            }
        }

        // 完成
        clearInterval(this.timerInterval);
        const timeBonus = Math.max(0, 500 - this.timer * 5);
        const movesBonus = Math.max(0, 300 - this.moves * 2);
        const score = 1000 + timeBonus + movesBonus;

        GameModal.show({
            title: '恭喜通关',
            message: `用时: ${Utils.formatTime(this.timer)}<br>移动: ${this.moves}次<br>得分: <span class="highlight">${score}</span>`,
            type: 'success'
        });
        
        audioManager.playSound('success');

        if (score > this.highScore) {
            this.highScore = score;
            LocalStorageManager.saveHighScore('slidingpuzzle', score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('slidingpuzzle', score);
    }

    render() {
        const gridEl = document.getElementById('puzzleGrid');
        gridEl.innerHTML = '';

        for (let row = 0; row < this.size; row++) {
            for (let col = 0; col < this.size; col++) {
                const piece = document.createElement('div');
                piece.className = 'puzzle-piece';
                const value = this.grid[row][col];
                
                if (value === 0) {
                    piece.classList.add('empty');
                    piece.textContent = '';
                } else {
                    piece.textContent = value;
                    if (this.canMove(row, col)) {
                        piece.style.cursor = 'pointer';
                        piece.addEventListener('click', () => this.move(row, col));
                    }
                }

                gridEl.appendChild(piece);
            }
        }
    }

    setupEventListeners() {
        document.getElementById('restartBtn').addEventListener('click', () => {
            audioManager.playSound('click');
            this.newGame();
        });
    }
}

let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new SlidingPuzzle();
    });
} else {
    game = new SlidingPuzzle();
}

