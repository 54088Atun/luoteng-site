/**
 * 井字棋游戏逻辑
 */

class TicTacToe {
    constructor() {
        this.board = Array(9).fill('');
        this.currentPlayer = 'X';
        this.gameMode = 'player'; // 'player' or 'ai'
        this.gameOver = false;
        this.isAIThinking = false; // 防止重复调用 AI
        this.xWins = 0;
        this.oWins = 0;
        this.init();
    }

    init() {
        this.loadStats();
        this.renderBoard();
        this.setupEventListeners();
        this.updateDisplay();
    }

    loadStats() {
        const stats = JSON.parse(localStorage.getItem('tictactoe_stats') || '{"xWins":0,"oWins":0}');
        this.xWins = stats.xWins || 0;
        this.oWins = stats.oWins || 0;
    }

    saveStats() {
        localStorage.setItem('tictactoe_stats', JSON.stringify({
            xWins: this.xWins,
            oWins: this.oWins
        }));
    }

    renderBoard() {
        const boardEl = document.getElementById('board');
        boardEl.innerHTML = '';
        this.board.forEach((cell, index) => {
            const cellEl = document.createElement('div');
            cellEl.className = `cell ${cell.toLowerCase()}`;
            cellEl.textContent = cell;
            if (cell || this.gameOver) {
                cellEl.classList.add('disabled');
            }
            cellEl.addEventListener('click', () => this.handleCellClick(index));
            boardEl.appendChild(cellEl);
        });
    }

    handleCellClick(index) {
        if (this.board[index] || this.gameOver) return;

        this.board[index] = this.currentPlayer;
        audioManager.playSound('click');
        this.renderBoard();

        if (this.checkWinner()) {
            this.endGame(this.currentPlayer);
            return;
        }

        if (this.isBoardFull()) {
            this.endGame('draw');
            return;
        }

        this.currentPlayer = this.currentPlayer === 'X' ? 'O' : 'X';
        this.updateDisplay();

        // AI回合
        if (this.gameMode === 'ai' && this.currentPlayer === 'O' && !this.gameOver) {
            setTimeout(() => this.aiMove(), 300);
        }
    }

    aiMove() {
        if (this.isAIThinking) return;
        this.isAIThinking = true;

        setTimeout(() => {
            const emptyCells = [];
            this.board.forEach((cell, i) => { if (cell === '') emptyCells.push(i); });
            if (emptyCells.length === 0 || this.gameOver) {
                this.isAIThinking = false;
                return;
            }
            const randomIndex = emptyCells[Math.floor(Math.random() * emptyCells.length)];
            this.board[randomIndex] = 'O';
            this.renderBoard();

            if (this.checkWinner()) {
                this.endGame('O');
                this.isAIThinking = false;
                return;
            }
            if (this.isBoardFull()) {
                this.endGame('draw');
                this.isAIThinking = false;
                return;
            }
            this.currentPlayer = 'X';
            this.updateDisplay();
            this.isAIThinking = false;
        }, 300);
    }

    checkWinner() {
        const lines = [
            [0, 1, 2], [3, 4, 5], [6, 7, 8],
            [0, 3, 6], [1, 4, 7], [2, 5, 8],
            [0, 4, 8], [2, 4, 6]
        ];
        return lines.some(([a, b, c]) =>
            this.board[a] && this.board[a] === this.board[b] && this.board[a] === this.board[c]
        );
    }

    isBoardFull() {
        return this.board.every(cell => cell !== '');
    }

    endGame(winner) {
        this.gameOver = true;
        this.isAIThinking = false;

        if (winner === 'draw') {
            audioManager.playSound('fail');
            GameModal.show({
                title: '平局',
                message: '双方不分胜负！',
                type: 'info'
            });
        } else {
            audioManager.playSound('success');
            if (winner === 'X') {
                this.xWins++;
            } else {
                this.oWins++;
            }
            this.saveStats();
            this.updateDisplay();
            const score = winner === 'X' ? this.xWins : this.oWins;
            leaderboardManager.addScore('tictactoe', score);
            GameModal.show({
                title: `玩家 ${winner} 获胜`,
                message: `胜利次数: <span class="highlight">${score}</span>`,
                type: 'success'
            });
        }
    }

    reset() {
        this.board = Array(9).fill('');
        this.currentPlayer = 'X';
        this.gameOver = false;
        this.isAIThinking = false;
        document.getElementById('gameStatus').style.display = 'none';
        this.renderBoard();
        this.updateDisplay();
    }

    updateDisplay() {
        document.getElementById('currentPlayer').textContent = this.currentPlayer;
        document.getElementById('xWins').textContent = this.xWins;
        document.getElementById('oWins').textContent = this.oWins;
    }

    setupEventListeners() {
        document.getElementById('restartBtn').addEventListener('click', () => {
            audioManager.playSound('click');
            this.reset();
        });

        document.getElementById('vsAIBtn').addEventListener('click', () => {
            audioManager.playSound('click');
            this.gameMode = 'ai';
            this.reset();
        });

        document.getElementById('vsPlayerBtn').addEventListener('click', () => {
            audioManager.playSound('click');
            this.gameMode = 'player';
            this.reset();
        });
    }
}

// 初始化游戏
let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new TicTacToe();
    });
} else {
    game = new TicTacToe();
}

