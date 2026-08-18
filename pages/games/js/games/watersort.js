/**
 * 倒水谜题游戏逻辑
 */

class WaterSort {
    constructor() {
        this.tubes = [];
        this.selectedTube = null;
        this.moves = 0;
        this.colors = ['#e74c3c', '#3498db', '#2ecc71', '#f39c12', '#9b59b6', '#1abc9c'];
        this.init();
    }

    init() {
        this.highScore = LocalStorageManager.getHighScore('watersort');
        document.getElementById('highScore').textContent = this.highScore;
        this.newGame();
        this.setupEventListeners();
    }

    newGame() {
        this.moves = 0;
        document.getElementById('moves').textContent = '0';
        this.selectedTube = null;

        // 创建初始状态：4个有颜色的试管 + 2个空试管
        this.tubes = [];
        const colors = [...this.colors.slice(0, 4), ...this.colors.slice(0, 4)]; // 每种颜色2个
        this.shuffle(colors);

        // 分配到4个试管中，每个4层
        for (let i = 0; i < 4; i++) {
            this.tubes.push(colors.slice(i * 4, (i + 1) * 4));
        }

        // 添加2个空试管
        this.tubes.push([], []);

        this.render();
    }

    shuffle(array) {
        for (let i = array.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [array[i], array[j]] = [array[j], array[i]];
        }
    }

    canPour(fromIndex, toIndex) {
        const fromTube = this.tubes[fromIndex];
        const toTube = this.tubes[toIndex];

        if (fromTube.length === 0) return false;
        if (toTube.length >= 4) return false;

        const topColor = fromTube[fromTube.length - 1];
        // 只统计顶层连续相同颜色的数量（从顶部向下数）
        let sameColorCount = 0;
        for (let i = fromTube.length - 1; i >= 0; i--) {
            if (fromTube[i] === topColor) {
                sameColorCount++;
            } else {
                break;
            }
        }

        // 可以倒入的条件：目标试管为空，或者顶部颜色相同且空间足够
        if (toTube.length === 0) return true;
        if (toTube[toTube.length - 1] === topColor) {
            // 确保目标管有足够空间容纳倒入的连续同色液体
            return toTube.length + sameColorCount <= 4;
        }

        return false;
    }

    pour(fromIndex, toIndex) {
        if (!this.canPour(fromIndex, toIndex)) return false;

        const fromTube = this.tubes[fromIndex];
        const toTube = this.tubes[toIndex];
        const topColor = fromTube[fromTube.length - 1];

        // 倒出所有相同颜色的液体
        while (fromTube.length > 0 && fromTube[fromTube.length - 1] === topColor && toTube.length < 4) {
            toTube.push(fromTube.pop());
        }

        this.moves++;
        document.getElementById('moves').textContent = this.moves;
        audioManager.playSound('move');

        this.checkWin();
        this.render();
        return true;
    }

    checkWin() {
        // 检查是否所有试管都是同色或空
        for (const tube of this.tubes) {
            if (tube.length > 0) {
                const color = tube[0];
                if (!tube.every(c => c === color) || tube.length !== 4) {
                    return;
                }
            }
        }

        // 完成
        const score = Math.max(100, 1000 - this.moves * 10);

        GameModal.show({
            title: '恭喜通关',
            message: `操作: ${this.moves}次<br>得分: <span class="highlight">${score}</span>`,
            type: 'success'
        });
        
        audioManager.playSound('success');

        if (score > this.highScore) {
            this.highScore = score;
            LocalStorageManager.saveHighScore('watersort', score);
            document.getElementById('highScore').textContent = this.highScore;
        }

        leaderboardManager.addScore('watersort', score);
    }

    selectTube(index) {
        if (this.selectedTube === null) {
            if (this.tubes[index].length > 0) {
                this.selectedTube = index;
                audioManager.playSound('click');
            }
        } else {
            if (this.selectedTube === index) {
                this.selectedTube = null;
            } else {
                if (this.pour(this.selectedTube, index)) {
                    this.selectedTube = null;
                } else {
                    this.selectedTube = index;
                    audioManager.playSound('fail');
                }
            }
        }
        this.render();
    }

    render() {
        const container = document.getElementById('tubesContainer');
        container.innerHTML = '';

        this.tubes.forEach((tube, index) => {
            const tubeEl = document.createElement('div');
            tubeEl.className = 'tube';
            if (this.selectedTube === index) {
                tubeEl.classList.add('selected');
            }

            tube.forEach(color => {
                const layer = document.createElement('div');
                layer.className = 'liquid-layer';
                layer.style.backgroundColor = color;
                tubeEl.appendChild(layer);
            });

            tubeEl.addEventListener('click', () => this.selectTube(index));
            container.appendChild(tubeEl);
        });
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
        game = new WaterSort();
    });
} else {
    game = new WaterSort();
}

