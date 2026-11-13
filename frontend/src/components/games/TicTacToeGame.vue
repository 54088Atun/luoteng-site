<template>
  <div class="tictactoe-game">
    <div class="game-header">
      <div class="mode-switch">
        <button
          class="mode-btn"
          :class="{ active: gameMode === 'ai' }"
          @click="setMode('ai')"
        >
          🤖 对战云AI
        </button>
        <button
          class="mode-btn"
          :class="{ active: gameMode === 'player' }"
          @click="setMode('player')"
        >
          👥 双人对战
        </button>
      </div>
      <div class="score-board">
        <div class="score-item x">
          <span class="score-label">X 胜利</span>
          <span class="score-value">{{ xWins }}</span>
        </div>
        <div class="score-item turn" :class="currentPlayer.toLowerCase()">
          <span class="score-label">当前</span>
          <span class="score-value">{{ currentPlayer }}</span>
        </div>
        <div class="score-item o">
          <span class="score-label">O 胜利</span>
          <span class="score-value">{{ oWins }}</span>
        </div>
      </div>
    </div>

    <div class="board">
      <button
        v-for="(cell, i) in board"
        :key="i"
        class="cell"
        :class="[cell.toLowerCase(), { disabled: !!cell || gameOver || isAIThinking }]"
        :disabled="!!cell || gameOver || isAIThinking"
        @click="handleClick(i)"
      >
        {{ cell }}
      </button>
    </div>

    <div v-if="message" class="status-message" :class="messageType">
      {{ message }}
    </div>

    <button class="restart-btn" @click="reset">
      🔄 重新开始
    </button>

    <div class="game-instructions">
      <h4>游戏说明</h4>
      <ul>
        <li>轮流在 3×3 网格中放置 X 和 O</li>
        <li>先连成一条线（横、竖、斜）的玩家获胜</li>
        <li>AI 模式由本地简单算法对战，响应快速</li>
      </ul>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useLeaderboardApi } from '@/api/leaderboard'
import { useGameStorage } from '@/composables/useGameStorage'

type Player = 'X' | 'O'
type GameMode = 'ai' | 'player'
type Winner = Player | 'draw'

const { submitScore } = useLeaderboardApi()
const { addScore } = useGameStorage()

const board = ref<string[]>(Array(9).fill(''))
const currentPlayer = ref<Player>('X')
const gameMode = ref<GameMode>('ai')
const gameOver = ref(false)
const isAIThinking = ref(false)
const xWins = ref(0)
const oWins = ref(0)
const message = ref('')
const messageType = ref('')

const STORAGE_KEY = 'tictactoe_stats'

const winningLines: number[][] = [
  [0, 1, 2], [3, 4, 5], [6, 7, 8],
  [0, 3, 6], [1, 4, 7], [2, 5, 8],
  [0, 4, 8], [2, 4, 6]
]

onMounted(() => {
  loadStats()
})

function loadStats(): void {
  try {
    const stats = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}')
    xWins.value = stats.xWins || 0
    oWins.value = stats.oWins || 0
  } catch {
    xWins.value = 0
    oWins.value = 0
  }
}

function saveStats(): void {
  localStorage.setItem(STORAGE_KEY, JSON.stringify({
    xWins: xWins.value,
    oWins: oWins.value
  }))
}

function setMode(mode: GameMode): void {
  gameMode.value = mode
  reset()
}

function handleClick(index: number): void {
  if (board.value[index] || gameOver.value || isAIThinking.value) return

  board.value[index] = currentPlayer.value

  if (checkWinner()) {
    endGame(currentPlayer.value)
    return
  }

  if (isBoardFull()) {
    endGame('draw')
    return
  }

  currentPlayer.value = currentPlayer.value === 'X' ? 'O' : 'X'

  if (gameMode.value === 'ai' && currentPlayer.value === 'O') {
    isAIThinking.value = true
    setTimeout(aiMove, 350)
  }
}

function aiMove(): void {
  const emptyCells = board.value
    .map((c, i) => (c === '' ? i : null))
    .filter((i): i is number => i !== null)
  if (emptyCells.length === 0 || gameOver.value) {
    isAIThinking.value = false
    return
  }

  // 简单策略：优先获胜、阻止对手、占中心、随机
  const move = findBestMove(emptyCells)
  board.value[move] = 'O'

  if (checkWinner()) {
    endGame('O')
    isAIThinking.value = false
    return
  }

  if (isBoardFull()) {
    endGame('draw')
    isAIThinking.value = false
    return
  }

  currentPlayer.value = 'X'
  isAIThinking.value = false
}

function findBestMove(emptyCells: number[]): number {
  // 检查是否能赢
  for (const i of emptyCells) {
    board.value[i] = 'O'
    const win = checkWinner()
    board.value[i] = ''
    if (win) return i
  }

  // 阻止 X 获胜
  for (const i of emptyCells) {
    board.value[i] = 'X'
    const win = checkWinner()
    board.value[i] = ''
    if (win) return i
  }

  // 优先中心、角、边
  const preferred = [4, 0, 2, 6, 8, 1, 3, 5, 7]
  for (const i of preferred) {
    if (emptyCells.includes(i)) return i
  }

  return emptyCells[0]
}

function checkWinner(): boolean {
  return winningLines.some(([a, b, c]) =>
    Boolean(board.value[a]) && board.value[a] === board.value[b] && board.value[a] === board.value[c]
  )
}

function isBoardFull(): boolean {
  return board.value.every(cell => cell !== '')
}

function endGame(winner: Winner): void {
  gameOver.value = true
  isAIThinking.value = false

  if (winner === 'draw') {
    message.value = '平局！双方不分胜负'
    messageType.value = 'info'
  } else {
    if (winner === 'X') xWins.value++
    else oWins.value++
    saveStats()
    message.value = `玩家 ${winner} 获胜！`
    messageType.value = winner === 'X' ? 'success' : 'warning'
    // 人机模式（玩家执 X）获胜 → 累计胜局同步本地榜与账号月度榜
    if (gameMode.value === 'ai' && winner === 'X' && xWins.value > 0) {
      addScore('tictactoe', 1)
      submitScore('tictactoe', xWins.value)
    }
  }
}

function reset(): void {
  board.value = Array(9).fill('')
  currentPlayer.value = 'X'
  gameOver.value = false
  isAIThinking.value = false
  message.value = ''
}
</script>

<style scoped>
.tictactoe-game {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 1.5rem;
  padding: 1rem;
  color: var(--text);
  max-width: 520px;
  margin: 0 auto;
}

.game-header {
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.mode-switch {
  display: flex;
  gap: 0.5rem;
  justify-content: center;
}

.mode-btn {
  padding: 0.55rem 1rem;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text-dim);
  cursor: pointer;
  transition: all 0.25s;
  font-size: 0.85rem;
}

.mode-btn:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.mode-btn.active {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
  box-shadow: 0 0 16px var(--accent-glow);
}

.score-board {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  gap: 0.75rem;
  align-items: center;
}

.score-item {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 0.75rem 1rem;
  text-align: center;
}

.score-item.turn {
  border-color: var(--accent);
  box-shadow: 0 0 12px var(--accent-glow);
}

.score-label {
  display: block;
  font-size: 0.7rem;
  color: var(--text-dim);
  margin-bottom: 0.25rem;
}

.score-value {
  display: block;
  font-size: 1.4rem;
  font-weight: 700;
}

.score-item.x .score-value {
  color: #5b8fb9;
}

.score-item.o .score-value {
  color: #c9a96e;
}

.board {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 10px;
  width: min(320px, 90vw);
  aspect-ratio: 1;
}

.cell {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  color: var(--text);
  font-size: 2.5rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s ease;
  display: flex;
  align-items: center;
  justify-content: center;
}

.cell:hover:not(:disabled) {
  border-color: var(--accent);
  transform: scale(1.02);
  box-shadow: 0 0 16px var(--accent-glow);
}

.cell.x {
  color: #5b8fb9;
}

.cell.o {
  color: #c9a96e;
}

.cell:disabled {
  cursor: default;
}

.status-message {
  padding: 0.75rem 1.5rem;
  border-radius: var(--radius);
  font-weight: 600;
  text-align: center;
}

.status-message.success {
  background: rgba(91, 143, 185, 0.15);
  color: #5b8fb9;
}

.status-message.warning {
  background: rgba(201, 169, 110, 0.15);
  color: #c9a96e;
}

.status-message.info {
  background: var(--surface);
  color: var(--text-dim);
}

.restart-btn {
  padding: 0.7rem 1.75rem;
  border-radius: 999px;
  border: 1px solid var(--accent);
  background: transparent;
  color: var(--accent);
  cursor: pointer;
  font-weight: 600;
  transition: all 0.25s;
}

.restart-btn:hover {
  background: var(--accent);
  color: var(--accent-ink);
  box-shadow: 0 0 20px var(--accent-glow);
}

.game-instructions {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1rem 1.25rem;
  width: 100%;
}

.game-instructions h4 {
  font-size: 0.95rem;
  margin-bottom: 0.5rem;
}

.game-instructions ul {
  padding-left: 1.25rem;
  color: var(--text-dim);
  font-size: 0.85rem;
  line-height: 1.7;
}

@media (max-width: 480px) {
  .cell {
    font-size: 1.8rem;
  }

  .score-value {
    font-size: 1.1rem;
  }
}
</style>
