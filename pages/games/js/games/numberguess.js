/**
 * 猜数字游戏逻辑
 */

class NumberGuess {
    constructor() {
        this.min = 1;
        this.max = 100;
        this.targetNumber = 0;
        this.attempts = 0;
        this.guesses = [];
        this.gameOver = false;
        this.init();
    }

    init() {
        this.highScore = LocalStorageManager.getHighScore('numberguess');
        document.getElementById('highScore').textContent = this.highScore;
        this.newGame();
        this.setupEventListeners();
    }

    newGame() {
        this.targetNumber = Math.floor(Math.random() * (this.max - this.min + 1)) + this.min;
        this.attempts = 0;
        this.guesses = [];
        this.gameOver = false;
        document.getElementById('gameStatus').style.display = 'none';
        document.getElementById('guessesList').innerHTML = '';
        document.getElementById('attempts').textContent = '0';
        document.getElementById('guessInput').value = '';
        document.getElementById('guessInput').focus();
        audioManager.playSound('click');
    }

    makeGuess() {
        if (this.gameOver) return;

        const input = document.getElementById('guessInput');
        const guess = parseInt(input.value, 10);

        if (isNaN(guess) || guess < this.min || guess > this.max) {
            alert(`请输入 ${this.min} 到 ${this.max} 之间的数字！`);
            return;
        }

        this.attempts++;
        this.guesses.push(guess);
        document.getElementById('attempts').textContent = this.attempts;

        const guessesList = document.getElementById('guessesList');
        const guessItem = document.createElement('div');
        guessItem.className = 'guess-item';

        if (guess === this.targetNumber) {
            // 猜中了
            guessItem.className += ' correct';
            guessItem.innerHTML = `
                <span>🎉 第 ${this.attempts} 次猜测: ${guess}</span>
                <span style="font-weight: bold; color: var(--secondary-color);">正确！</span>
            `;
            guessesList.insertBefore(guessItem, guessesList.firstChild);
            
            this.endGame();
        } else if (guess > this.targetNumber) {
            // 太高
            guessItem.className += ' high';
            guessItem.innerHTML = `
                <span>第 ${this.attempts} 次猜测: ${guess}</span>
                <span style="color: var(--warning-color);">太高了 ⬇️</span>
            `;
            guessesList.insertBefore(guessItem, guessesList.firstChild);
            audioManager.playSound('fail');
        } else {
            // 太低
            guessItem.className += ' low';
            guessItem.innerHTML = `
                <span>第 ${this.attempts} 次猜测: ${guess}</span>
                <span style="color: var(--primary-color);">太低了 ⬆️</span>
            `;
            guessesList.insertBefore(guessItem, guessesList.firstChild);
            audioManager.playSound('fail');
        }

        input.value = '';
        input.focus();
    }

    endGame() {
        this.gameOver = true;
        const score = Math.max(100, 1000 - (this.attempts - 1) * 50);
        GameModal.show({
            title: '恭喜猜中',
            message: `用了 ${this.attempts} 次猜中了数字！<br>得分: <span class="highlight">${score}</span>`,
            type: 'success'
        });
        audioManager.playSound('success');

        // 保存最高分
        if (score > this.highScore) {
            this.highScore = score;
            LocalStorageManager.saveHighScore('numberguess', score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        // 保存到排行榜
        leaderboardManager.addScore('numberguess', score);
    }

    setupEventListeners() {
        document.getElementById('guessBtn').addEventListener('click', () => {
            this.makeGuess();
        });

        document.getElementById('guessInput').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                this.makeGuess();
            }
        });

        document.getElementById('newGameBtn').addEventListener('click', () => {
            audioManager.playSound('click');
            this.newGame();
        });
    }
}

// 初始化游戏
let game;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        game = new NumberGuess();
    });
} else {
    game = new NumberGuess();
}

