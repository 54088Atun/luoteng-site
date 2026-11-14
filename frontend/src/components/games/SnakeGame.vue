<template>
  <div class="snake-game">
    <!-- 顶部状态栏 -->
    <div class="snake-hud">
      <div class="hud-item">
        <span class="hud-label">得分</span>
        <span class="hud-value">{{ score }}</span>
      </div>
      <div class="hud-item">
        <span class="hud-label">长度</span>
        <span class="hud-value">{{ game.snake.length }}</span>
      </div>
      <div class="hud-item">
        <span class="hud-label">速度</span>
        <span class="hud-value">{{ speedTier }}</span>
      </div>
      <div class="hud-item">
        <span class="hud-label">最高分</span>
        <span class="hud-value" :class="{ 'is-record': score > 0 && score >= highScore }">
          {{ highScore }}
        </span>
      </div>
      <div class="hud-actions">
        <button
          class="icon-btn"
          :class="{ off: !soundOn }"
          :title="soundOn ? '关闭音效' : '开启音效'"
          @click="toggleSound"
        >
          {{ soundOn ? '🔊' : '🔇' }}
        </button>
        <button
          class="icon-btn"
          :class="{ off: !musicOn }"
          :title="musicOn ? '关闭背景音乐' : '开启背景音乐'"
          @click="toggleMusic"
        >
          {{ musicOn ? '🎵' : '🚫' }}
        </button>
      </div>
    </div>

    <!-- 画布舞台 -->
    <div class="snake-stage">
      <canvas ref="canvasRef" class="snake-canvas" aria-label="贪吃蛇游戏画布"></canvas>

      <!-- 游戏状态覆盖层 -->
      <div v-if="state !== 'running'" class="snake-overlay" :class="overlayType">
        <template v-if="state === 'idle'">
          <p class="overlay-title">🐍 贪吃蛇</p>
          <p class="overlay-tip">方向键 / WASD 或滑动屏幕控制</p>
          <button class="overlay-btn" @click="startGame">开始游戏</button>
        </template>

        <template v-else-if="state === 'paused'">
          <p class="overlay-title">已暂停</p>
          <button class="overlay-btn" @click="resumeGame">继续游戏</button>
        </template>

        <template v-else-if="state === 'over'">
          <p class="overlay-title">游戏结束</p>
          <p class="overlay-score">
            得分 <span class="score-num">{{ score }}</span>
          </p>
          <p v-if="isNewRecord" class="record-badge">🏆 新纪录！</p>
          <p v-else class="overlay-tip">最高分 {{ highScore }}</p>
          <button class="overlay-btn" @click="startGame">再来一局</button>
        </template>
      </div>
    </div>

    <!-- 方向控制（触摸屏显示） -->
    <div class="touch-controls">
      <div class="dpad-row">
        <button class="dpad-btn" aria-label="向上" @click="changeDirection('up')">▲</button>
      </div>
      <div class="dpad-row">
        <button class="dpad-btn" aria-label="向左" @click="changeDirection('left')">◀</button>
        <button class="dpad-btn" aria-label="暂停或继续" @click="togglePause">
          {{ state === 'paused' ? '▶' : '⏸' }}
        </button>
        <button class="dpad-btn" aria-label="向右" @click="changeDirection('right')">▶</button>
      </div>
      <div class="dpad-row">
        <button class="dpad-btn" aria-label="向下" @click="changeDirection('down')">▼</button>
      </div>
    </div>

    <p class="keyboard-hint">键盘：方向键或 WASD 控制方向 · 空格暂停</p>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import { useGameCanvas } from '@/composables/useGameCanvas'
import { useGameStorage } from '@/composables/useGameStorage'
import { useLeaderboardApi } from '@/api/leaderboard'

const { getHighScore, saveHighScore, addScore, getSettings, saveSettings } = useGameStorage()
const { submitScore } = useLeaderboardApi()

type GameState = 'idle' | 'running' | 'paused' | 'over'
type Direction = 'up' | 'down' | 'left' | 'right'

interface Point {
  x: number
  y: number
}

interface DirectionVector {
  dx: number
  dy: number
}

interface SnakeGameSnapshot {
  snake: Point[]
  dx: number
  dy: number
  pendingDir: DirectionVector | null
  food: Point | null
  tickAcc: number
  speed: number
}

const canvasRef = ref<HTMLCanvasElement | null>(null)
const {
  ctx,
  dpr,
  beginFrame,
  onFrame,
  start: startLoop,
  stop: stopLoop,
  resize
} = useGameCanvas(canvasRef)

// 移动间隔基准（毫秒）：最初 150 过快，曾降为 750；现按反馈上调 1/3 → 560ms/格
const BASE_SPEED = 560
// 随长度加速：每多 1 节间隔减少 8ms（长 3 起步）
const SPEED_DECAY = 8
// 最快兜底间隔：140ms/格
const MIN_SPEED = 140
const SOUNDS = {
  click: '/pages/games/audio/sounds/click.ogg',
  collect: '/pages/games/audio/sounds/collect.ogg',
  fail: '/pages/games/audio/sounds/fail.ogg'
} as const
type SoundName = keyof typeof SOUNDS

// 游戏状态（响应式仅用于 HUD / 覆盖层，逐帧高频数据走闭包）
const state = ref<GameState>('idle')
const score = ref<number>(0)
const highScore = ref<number>(0)
const isNewRecord = ref<boolean>(false)
const soundOn = ref<boolean>(true)
const musicOn = ref<boolean>(false)
let sfxVolume = 0.7
let bgmVolume = 0.5

// 背景音乐（循环播放共享 BGM，音量走全局设置）
let bgm: HTMLAudioElement | null = null
function startMusic(): void {
  if (!musicOn.value || state.value !== 'running') return
  if (!bgm) {
    bgm = new Audio('/pages/games/audio/music/bgm-game.mp3')
    bgm.loop = true
  }
  bgm.volume = bgmVolume
  bgm.play().catch(() => {})
}
function stopMusic(): void {
  if (!bgm) return
  bgm.pause()
  bgm.currentTime = 0
}

// 速度档位（用于 HUD 直观展示“越长越快”）
const speedTier = computed<string>(() => {
  const grown = game.snake.length - 3
  if (grown < 0) return '慢'
  const interval = Math.max(MIN_SPEED, BASE_SPEED - grown * SPEED_DECAY)
  if (interval >= BASE_SPEED - 8) return '慢'
  if (interval >= 400) return '中'
  if (interval >= 240) return '快'
  return '极速'
})

// 非响应式游戏快照（避免逐帧触发 Vue 更新）
const game = reactive<SnakeGameSnapshot>({
  snake: [],
  dx: 0,
  dy: 0,
  pendingDir: null,
  food: null,
  tickAcc: 0,
  speed: BASE_SPEED
})

// 固定网格数量：画布放大后按单元格等比放大（21×21，中心 10,10）
const tileCount = 21
let removeFrame: (() => void) | null = null
const colorTheme = { snake: '#4a90e2', body: '#3fae6a', bodyAlt: '#50c878', food: '#e74c3c' }

const overlayType = computed<string>(() => {
  if (state.value === 'over') return 'is-over'
  if (state.value === 'paused') return 'is-paused'
  return 'is-idle'
})

/* ---------------- 音频 ---------------- */
function applyVolumeSettings(): void {
  const s = getSettings()
  soundOn.value = s.soundEnabled !== false
  musicOn.value = s.musicEnabled !== false
  sfxVolume = Math.min(1, Math.max(0, s.soundVolume ?? 0.7))
  bgmVolume = Math.min(1, Math.max(0, s.musicVolume ?? 0.5))
  if (bgm) bgm.volume = bgmVolume
}

function persistAudio(): void {
  const s = getSettings()
  s.soundEnabled = soundOn.value
  s.musicEnabled = musicOn.value
  s.soundVolume = sfxVolume
  s.musicVolume = bgmVolume
  saveSettings(s)
}

function toggleSound(): void {
  soundOn.value = !soundOn.value
  persistAudio()
}

function toggleMusic(): void {
  musicOn.value = !musicOn.value
  persistAudio()
  if (musicOn.value) startMusic()
  else stopMusic()
}

function playSound(name: SoundName): void {
  if (!soundOn.value) return
  try {
    const audio = new Audio(SOUNDS[name])
    audio.volume = sfxVolume
    audio.play().catch(() => {})
  } catch {
    // 忽略音频异常
  }
}

/* ---------------- 游戏逻辑 ---------------- */
// 随长度递增的速度：越长越快，触底为 MIN_SPEED
function currentSpeed(): number {
  const grown = game.snake.length - 3 // 出生长度 3
  return Math.max(MIN_SPEED, BASE_SPEED - grown * SPEED_DECAY)
}

function seedDefault(): void {
  const startX = Math.floor(tileCount / 2)
  const startY = Math.floor(tileCount / 2)
  game.snake = [
    { x: startX, y: startY },
    { x: startX - 1, y: startY },
    { x: startX - 2, y: startY }
  ]
  game.dx = 1
  game.dy = 0
}

function resetGame(): void {
  seedDefault()
  game.pendingDir = null
  game.tickAcc = 0
  game.speed = BASE_SPEED
  score.value = 0
  isNewRecord.value = false
  spawnFood()
}

function spawnFood(): void {
  const empty: Point[] = []
  const occupied = new Set(game.snake.map((s) => `${s.x},${s.y}`))
  for (let y = 0; y < tileCount; y++) {
    for (let x = 0; x < tileCount; x++) {
      if (!occupied.has(`${x},${y}`)) empty.push({ x, y })
    }
  }
  if (empty.length === 0) return // 棋盘填满视为通关
  game.food = empty[Math.floor(Math.random() * empty.length)]
}

function startGame(): void {
  resetGame()
  state.value = 'running'
  playSound('click')
  startLoop()
  startMusic()
}

function resumeGame(): void {
  state.value = 'running'
  startLoop()
  startMusic()
}

function pauseGame(): void {
  if (state.value !== 'running') return
  state.value = 'paused'
  stopLoop()
  stopMusic()
  playSound('click')
}

function togglePause(): void {
  if (state.value === 'running') pauseGame()
  else if (state.value === 'paused') resumeGame()
}

function changeDirection(dir: Direction): void {
  const dirs: Record<Direction, DirectionVector> = {
    up: { dx: 0, dy: -1 },
    down: { dx: 0, dy: 1 },
    left: { dx: -1, dy: 0 },
    right: { dx: 1, dy: 0 }
  }
  const nd = dirs[dir]
  if (!nd) return
  // 一格一转向：防止同帧内多次按键导致蛇反向自杀
  if (game.pendingDir) return
  if (nd.dx === -game.dx && nd.dy === -game.dy) return
  if (state.value === 'idle' || state.value === 'over') {
    // 老版本行为：空闲/结束时按方向直接开局，但保持友好，直接开始
    return
  }
  game.pendingDir = nd
}

function tick(): void {
  // 每次位移前按最新长度刷新速度，实现“越长越快”
  game.speed = currentSpeed()
  if (game.pendingDir) {
    game.dx = game.pendingDir.dx
    game.dy = game.pendingDir.dy
    game.pendingDir = null
  }

  const head = { x: game.snake[0].x + game.dx, y: game.snake[0].y + game.dy }

  // 撞墙
  if (head.x < 0 || head.x >= tileCount || head.y < 0 || head.y >= tileCount) {
    endGame()
    return
  }
  // 撞自己
  if (game.snake.some((s) => s.x === head.x && s.y === head.y)) {
    endGame()
    return
  }

  game.snake.unshift(head)

  if (game.food && head.x === game.food.x && head.y === game.food.y) {
    score.value += 10
    playSound('collect')
    spawnFood()
  } else {
    game.snake.pop()
  }
}

function endGame(): void {
  stopLoop()
  stopMusic()
  state.value = 'over'
  playSound('fail')
  if (score.value > highScore.value) {
    highScore.value = score.value
    saveHighScore('snake', score.value)
    isNewRecord.value = true
  }
  addScore('snake', score.value)
  // 同步账号月度榜（未登录会被服务端忽略，不影响本地）
  submitScore('snake', score.value)
}

/* ---------------- 渲染 ---------------- */
function draw(): void {
  const c = ctx.value
  if (!c) return
  beginFrame()

  // CSS 尺寸 = 物理像素 ÷ dpr（beginFrame 已按 dpr 缩放坐标系）
  const cssSize = c.canvas.width / dpr.value
  const cell = cssSize / tileCount // 单元格尺寸随画布等比放大

  // 背景
  c.fillStyle = '#10151f'
  c.fillRect(0, 0, cssSize, cssSize)

  // 棋盘网格
  c.strokeStyle = 'rgba(255,255,255,0.05)'
  c.lineWidth = 1
  c.beginPath()
  for (let i = 0; i <= tileCount; i++) {
    const pos = i * cell
    c.moveTo(pos, 0)
    c.lineTo(pos, cssSize)
    c.moveTo(0, pos)
    c.lineTo(cssSize, pos)
  }
  c.stroke()

  // 空闲预览：初始未开局时先铺一条演示蛇与食物（覆盖层为半透明，隐约可见）
  if (state.value === 'idle' && game.snake.length === 0) {
    seedDefault()
    spawnFood()
  }

  // 食物（带光晕的圆点）
  if (game.food) {
    const fx = game.food.x * cell + cell / 2
    const fy = game.food.y * cell + cell / 2
    const pulse = 0.5 + 0.5 * Math.sin(performance.now() / 200)
    c.fillStyle = `rgba(231, 76, 60, ${0.18 + 0.12 * pulse})`
    c.beginPath()
    c.arc(fx, fy, cell * 0.62, 0, Math.PI * 2)
    c.fill()
    c.fillStyle = colorTheme.food
    c.beginPath()
    c.arc(fx, fy, cell * 0.34, 0, Math.PI * 2)
    c.fill()
  }

  // 蛇身（间隔交替色 + 圆角）
  game.snake.forEach((seg, i) => {
    const isHead = i === 0
    c.fillStyle = isHead ? colorTheme.snake : i % 2 === 0 ? colorTheme.body : colorTheme.bodyAlt
    const pad = Math.max(1, cell * (isHead ? 0.05 : 0.08))
    roundRect(
      seg.x * cell + pad,
      seg.y * cell + pad,
      cell - pad * 2,
      cell - pad * 2,
      isHead ? cell * 0.3 : cell * 0.24
    )
    c.fill()
  })

  // 蛇头朝向眼睛
  if (game.snake.length) {
    const hx = game.snake[0].x * cell + cell / 2
    const hy = game.snake[0].y * cell + cell / 2
    c.fillStyle = '#ffffff'
    const ex = game.dx * cell * 0.16
    const ey = game.dy * cell * 0.16
    const px = -game.dy * cell * 0.18
    const py = game.dx * cell * 0.18
    const er = Math.max(2, cell * 0.13)
    ;[
      [hx + ex + px, hy + ey + py],
      [hx + ex - px, hy + ey - py]
    ].forEach(([x, y]) => {
      c.beginPath()
      c.arc(x, y, er, 0, Math.PI * 2)
      c.fill()
    })
  }
}

function roundRect(x: number, y: number, w: number, h: number, r: number): void {
  const c = ctx.value
  if (!c) return
  const rr = Math.min(r, w / 2, h / 2)
  c.beginPath()
  c.moveTo(x + rr, y)
  c.arcTo(x + w, y, x + w, y + h, rr)
  c.arcTo(x + w, y + h, x, y + h, rr)
  c.arcTo(x, y + h, x, y, rr)
  c.arcTo(x, y, x + w, y, rr)
  c.closePath()
}

/* ---------------- 帧循环 ---------------- */
function onGameFrame(_ts: number, delta: number): void {
  if (state.value === 'running') {
    // 使用真实帧间隔（ms），避免高刷新率下游戏加速
    game.tickAcc += Math.min(delta, 100)
    while (game.tickAcc >= game.speed && state.value === 'running') {
      game.tickAcc -= game.speed
      tick()
    }
  }
  draw()
}

/* ---------------- 输入 ---------------- */
function onKeydown(e: KeyboardEvent): void {
  const map: Record<string, Direction> = {
    ArrowUp: 'up',
    ArrowDown: 'down',
    ArrowLeft: 'left',
    ArrowRight: 'right',
    w: 'up',
    W: 'up',
    s: 'down',
    S: 'down',
    a: 'left',
    A: 'left',
    d: 'right',
    D: 'right'
  }
  const dirKey = map[e.key]
  if (dirKey) {
    e.preventDefault()
    // 空闲 / 结束时按方向 = 开局（延续旧版手感）
    if (state.value === 'idle' || state.value === 'over') {
      startGame()
      const dirs: Record<Direction, DirectionVector> = { up: { dx: 0, dy: -1 }, down: { dx: 0, dy: 1 }, left: { dx: -1, dy: 0 }, right: { dx: 1, dy: 0 } }
      const nd = dirs[dirKey]
      if (nd && !(nd.dx === -game.dx && nd.dy === -game.dy)) {
        game.pendingDir = nd
      }
      return
    }
    changeDirection(dirKey)
  } else if (e.code === 'Space') {
    e.preventDefault()
    if (state.value === 'idle' || state.value === 'over') startGame()
    else togglePause()
  }
}

function onSettingsStorage(e: StorageEvent): void {
  if (e.key !== 'gameSettings') return
  applyVolumeSettings()
  if (musicOn.value && state.value === 'running') startMusic()
  else if (!musicOn.value) stopMusic()
}

function onVisibilityChange(): void {
  if (document.hidden && state.value === 'running') pauseGame()
}

let touchStart: Point | null = null
function onTouchStart(e: TouchEvent): void {
  const t = e.touches[0]
  touchStart = { x: t.clientX, y: t.clientY }
}
function onTouchEnd(e: TouchEvent): void {
  if (!touchStart) return
  const t = e.changedTouches[0]
  const dx = t.clientX - touchStart.x
  const dy = t.clientY - touchStart.y
  touchStart = null
  if (Math.abs(dx) < 12 && Math.abs(dy) < 12) return
  const dir = Math.abs(dx) > Math.abs(dy) ? (dx > 0 ? 'right' : 'left') : dy > 0 ? 'down' : 'up'
  if (state.value === 'idle' || state.value === 'over') {
    startGame()
    changeDirection(dir)
    return
  }
  changeDirection(dir)
}

/* ---------------- 生命周期 ---------------- */
onMounted(() => {
  applyVolumeSettings()
  highScore.value = getHighScore('snake')
  resize()
  removeFrame = onFrame(onGameFrame)
  window.addEventListener('keydown', onKeydown)
  window.addEventListener('storage', onSettingsStorage)
  document.addEventListener('visibilitychange', onVisibilityChange)
  const canvas = canvasRef.value
  if (canvas) {
    canvas.addEventListener('touchstart', onTouchStart, { passive: true })
    canvas.addEventListener('touchend', onTouchEnd, { passive: true })
  }
  // 首帧画布背景（避免空白闪烁）
  requestAnimationFrame(draw)
})

onBeforeUnmount(() => {
  stopLoop()
  stopMusic()
  window.removeEventListener('keydown', onKeydown)
  window.removeEventListener('storage', onSettingsStorage)
  document.removeEventListener('visibilitychange', onVisibilityChange)
  const canvas = canvasRef.value
  if (canvas) {
    canvas.removeEventListener('touchstart', onTouchStart)
    canvas.removeEventListener('touchend', onTouchEnd)
  }
  if (removeFrame) removeFrame()
})
</script>

<style scoped>
.snake-game {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.85rem;
  padding: 0.75rem;
  color: var(--text);
  max-width: 1180px;
  width: 100%;
  margin: 0 auto;
  box-sizing: border-box;
}

.snake-hud {
  width: 100%;
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 0.5rem;
  align-items: stretch;
}

.hud-item {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 0.5rem 0.75rem;
  text-align: center;
  min-width: 0;
}

.hud-label {
  display: block;
  font-size: 0.7rem;
  color: var(--text-dim);
}

.hud-value {
  display: block;
  font-size: 1.25rem;
  font-weight: 700;
  line-height: 1.3;
  color: var(--text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.hud-value.is-record {
  color: #c9a96e;
}

.hud-actions {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
}

.icon-btn {
  width: auto;
  min-width: 64px;
  height: 100%;
  min-height: 42px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface);
  cursor: pointer;
  font-size: 1.1rem;
  transition: all 0.2s;
}

.icon-btn.off {
  opacity: 0.45;
}

.icon-btn:hover {
  border-color: var(--accent);
  background: var(--surface-hover);
}

.snake-stage {
  position: relative;
  width: 100%;
  max-width: 1120px; /* 原 420px 约 2.7 倍，可按容器继续等比放大 */
  aspect-ratio: 1;
  border-radius: var(--radius);
  overflow: hidden;
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
}

.snake-canvas {
  display: block;
  width: 100%;
  height: 100%;
  background: #10151f;
}

.snake-overlay {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.75rem;
  text-align: center;
  backdrop-filter: blur(3px);
  background: rgba(10, 14, 20, 0.62);
  color: #eef2f7;
  padding: 1rem;
}

.overlay-title {
  font-size: 1.4rem;
  font-weight: 700;
  margin: 0;
}

.overlay-tip {
  font-size: 0.85rem;
  opacity: 0.75;
  margin: 0;
}

.overlay-score {
  font-size: 1rem;
  margin: 0;
}

.score-num {
  font-size: 2.2rem;
  font-weight: 800;
  color: #ffd76a;
  vertical-align: middle;
}

.record-badge {
  font-size: 1rem;
  font-weight: 700;
  color: #ffd76a;
  margin: 0;
  animation: popIn 0.4s ease;
}

@keyframes popIn {
  0% {
    transform: scale(0.6);
    opacity: 0;
  }
  100% {
    transform: scale(1);
    opacity: 1;
  }
}

.overlay-btn {
  margin-top: 0.25rem;
  padding: 0.7rem 2.2rem;
  border: none;
  border-radius: 999px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: #10151f;
  font-weight: 700;
  font-size: 1rem;
  cursor: pointer;
  transition: transform 0.2s, box-shadow 0.2s;
}

.overlay-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 20px rgba(140, 180, 197, 0.35);
}

.touch-controls {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.3rem;
}

.dpad-row {
  display: flex;
  gap: 0.3rem;
}

.dpad-btn {
  width: 52px;
  height: 44px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface);
  color: var(--text);
  font-size: 0.95rem;
  cursor: pointer;
  user-select: none;
  transition: all 0.15s;
}

.dpad-btn:active {
  background: var(--accent);
  color: #10151f;
  transform: scale(0.94);
}

.keyboard-hint {
  font-size: 0.75rem;
  color: var(--text-dim);
  margin: 0;
}

@media (hover: hover) and (pointer: fine) {
  .touch-controls {
    display: none;
  }
}

@media (max-width: 430px) {
  .snake-hud {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.35rem;
  }

  .hud-value {
    font-size: 1.05rem;
  }
}
</style>
