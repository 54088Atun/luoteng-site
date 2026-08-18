/**
 * 2048游戏逻辑
 */

class Game2048 {
    constructor() {
        this.grid = Array(4).fill(null).map(() => Array(4).fill(0));
        this.score = 0;
        this.mergedCells = [];
        this.init();
    }

    init() {
        this.highScore = LocalStorageManager.getHighScore('game2048');
        document.getElementById('highScore').textContent = this.highScore;
        this.addRandomTile();
        this.addRandomTile();
        this.render();
        this.setupEventListeners();
    }

    addRandomTile() {
        const emptyCells = [];
        for (let i = 0; i < 4; i++) {
            for (let j = 0; j < 4; j++) {
                if (this.grid[i][j] === 0) {
                    emptyCells.push({ row: i, col: j });
                }
            }
        }

        if (emptyCells.length > 0) {
            const cell = emptyCells[Math.floor(Math.random() * emptyCells.length)];
            this.grid[cell.row][cell.col] = Math.random() < 0.9 ? 2 : 4;
        }
    }

    move(direction) {
        this.mergedCells = [];
        const prevGrid = this.grid.map(row => [...row]);
        let moved = false;

        if (direction === 'left') {
            moved = this.moveLeft();
        } else if (direction === 'right') {
            moved = this.moveRight();
        } else if (direction === 'up') {
            moved = this.moveUp();
        } else if (direction === 'down') {
            moved = this.moveDown();
        }

        if (moved) {
            this.addRandomTile();
            this.render();
            audioManager.playSound('move');
            this._animateMerges();

            if (this.checkWin()) {
                this.showMessage('恭喜！你达到了2048！', 'success');
            } else if (this.checkGameOver()) {
                this.showMessage('游戏结束！无法继续移动', 'error');
            }
        }
    }

    moveLeft() {
        let moved = false;
        for (let i = 0; i < 4; i++) {
            const row = this.grid[i].filter(val => val !== 0);
            const newRow = [];
            
            for (let j = 0; j < row.length; j++) {
                if (j < row.length - 1 && row[j] === row[j + 1]) {
                    newRow.push(row[j] * 2);
                    this.score += row[j] * 2;
                    this.mergedCells.push({ row: i, col: newRow.length - 1, value: row[j] * 2 });
                    j++;
                    moved = true;
                } else {
                    newRow.push(row[j]);
                    if (j !== newRow.length - 1) moved = true;
                }
            }
            
            while (newRow.length < 4) {
                newRow.push(0);
            }
            
            this.grid[i] = newRow;
        }
        if (moved) {
            document.getElementById('score').textContent = this.score;
        }
        return moved;
    }

    moveRight() {
        let moved = false;
        for (let i = 0; i < 4; i++) {
            const row = this.grid[i].filter(val => val !== 0);
            const newRow = [];
            
            for (let j = row.length - 1; j >= 0; j--) {
                if (j > 0 && row[j] === row[j - 1]) {
                    newRow.unshift(row[j] * 2);
                    this.score += row[j] * 2;
                    this.mergedCells.push({ row: i, col: 4 - newRow.length, value: row[j] * 2 });
                    j--;
                    moved = true;
                } else {
                    newRow.unshift(row[j]);
                    if (j !== row.length - 1) moved = true;
                }
            }
            
            while (newRow.length < 4) {
                newRow.unshift(0);
            }
            
            this.grid[i] = newRow;
        }
        if (moved) {
            document.getElementById('score').textContent = this.score;
        }
        return moved;
    }

    moveUp() {
        this.transpose();
        const moved = this.moveLeft();
        this.transpose();
        return moved;
    }

    moveDown() {
        this.transpose();
        const moved = this.moveRight();
        this.transpose();
        return moved;
    }

    transpose() {
        for (let i = 0; i < 4; i++) {
            for (let j = i + 1; j < 4; j++) {
                [this.grid[i][j], this.grid[j][i]] = [this.grid[j][i], this.grid[i][j]];
            }
        }
    }

    checkWin() {
        return this.grid.some(row => row.some(cell => cell === 2048));
    }

    _animateMerges() {
        this.mergedCells.forEach(({row, col, value}) => {
            const tiles = document.querySelectorAll('#grid .tile');
            const idx = row * 4 + col;
            if (tiles[idx]) {
                AnimUtils.popIn(tiles[idx], 250);
                const rect = tiles[idx].getBoundingClientRect();
                const containerRect = tiles[idx].parentElement.getBoundingClientRect();
                AnimUtils.scoreFloat(
                    rect.left - containerRect.left + rect.width / 2,
                    rect.top - containerRect.top,
                    `+${value}`,
                    '#ff0'
                );
            }
            audioManager.playSound('combo');
        });
    }

    checkGameOver() {
        // 检查是否有空格
        if (this.grid.some(row => row.some(cell => cell === 0))) {
            return false;
        }

        // 检查是否可以合并
        for (let i = 0; i < 4; i++) {
            for (let j = 0; j < 4; j++) {
                if ((i < 3 && this.grid[i][j] === this.grid[i + 1][j]) ||
                    (j < 3 && this.grid[i][j] === this.grid[i][j + 1])) {
                    return false;
                }
            }
        }

        return true;
    }

    render() {
        const gridEl = document.getElementById('grid');
        gridEl.innerHTML = '';
        
        for (let i = 0; i < 4; i++) {
            for (let j = 0; j < 4; j++) {
                const tile = document.createElement('div');
                tile.className = 'tile';
                const value = this.grid[i][j];
                tile.dataset.value = value || '';
                tile.textContent = value || '';
                gridEl.appendChild(tile);
            }
        }
    }

    showMessage(text, type) {
        const modalType = type === 'success' ? 'success' : 'error';
        const modalTitle = type === 'success' ? '恭喜' : '游戏结束';
        GameModal.show({
            title: modalTitle,
            message: text,
            type: modalType
        });
        if (type === 'success') {
            audioManager.playSound('success');
            if (this.score > this.highScore) {
                this.highScore = this.score;
                LocalStorageManager.saveHighScore('game2048', this.score);
                document.getElementById('highScore').textContent = this.highScore;
            }
            leaderboardManager.addScore('game2048', this.score);
        } else {
            audioManager.playSound('fail');
        }
    }

    restart() {
        this.grid = Array(4).fill(null).map(() => Array(4).fill(0));
        this.score = 0;
        document.getElementById('score').textContent = '0';
            audioManager.playSound('click');
        this.addRandomTile();
        this.addRandomTile();
        this.render();
    }

    setupEventListeners() {
        let touchStartX = 0;
        let touchStartY = 0;

        document.addEventListener('keydown', (e) => {
            const keyMap = {
                'ArrowUp': 'up',
                'ArrowDown': 'down',
                'ArrowLeft': 'left',
                'ArrowRight': 'right'
            };
            
            if (keyMap[e.key]) {
                e.preventDefault();
                this.move(keyMap[e.key]);
            }
        });

        document.querySelectorAll('.touch-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                this.move(btn.dataset.direction);
            });
        });

        const container = document.querySelector('.game-2048-container');
        container.addEventListener('touchstart', (e) => {
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        });

        container.addEventListener('touchend', (e) => {
            if (!touchStartX || !touchStartY) return;
            
            const diffX = e.changedTouches[0].clientX - touchStartX;
            const diffY = e.changedTouches[0].clientY - touchStartY;
            
            if (Math.abs(diffX) > Math.abs(diffY)) {
                this.move(diffX > 0 ? 'right' : 'left');
            } else {
                this.move(diffY > 0 ? 'down' : 'up');
            }
            
            touchStartX = 0;
            touchStartY = 0;
        });

        document.getElementById('restartBtn').addEventListener('click', () => {
            this.restart();
        });
    }
}

// 初始化游戏
let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new Game2048();
    });
} else {
    game = new Game2048();
}

