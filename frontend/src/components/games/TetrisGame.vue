<template>
  <div class="tetris-game">
    <!-- 顶部状态栏 -->
    <div class="tetris-hud">
      <div class="hud-item">
        <span class="hud-label">得分</span>
        <span class="hud-value">{{ score }}</span>
      </div>
      <div class="hud-item">
        <span class="hud-label">行数</span>
        <span class="hud-value">{{ rows }}</span>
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

    <!-- 游戏主体：棋盘 + 预览/方向控制 -->
    <div class="tetris-body">
      <div class="tetris-stage">
        <canvas ref="canvasRef" class="tetris-canvas" aria-label="俄罗斯方块游戏画布"></canvas>

        <!-- 游戏状态覆盖层 -->
        <div v-if="state !== 'running'" class="tetris-overlay" :class="overlayType">
          <template v-if="state === 'idle'">
            <p class="overlay-title">🧩 俄罗斯方块</p>
            <p class="overlay-tip">方向键移动 · 上键旋转 · 空格开始/暂停</p>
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

      <!-- 右侧：下一个预览 + 触摸控制 -->
      <div class="tetris-side">
        <p class="next-title">下一个</p>
        <div class="next-box">
          <canvas ref="upcomingRef" class="next-canvas" aria-label="下一个方块预览"></canvas>
        </div>

        <div class="touch-controls" aria-label="触摸控制">
          <div class="dpad-row">
            <button class="dpad-btn" aria-label="向左" @click="actLeft">◀</button>
            <button class="dpad-btn" aria-label="暂停或继续" @click="togglePause">
              {{ state === 'paused' ? '▶' : '⏸' }}
            </button>
            <button class="dpad-btn" aria-label="向右" @click="actRight">▶</button>
          </div>
          <div class="dpad-row">
            <button class="dpad-btn" aria-label="旋转" @click="actRotate">↻</button>
            <button class="dpad-btn" aria-label="加速下落" @click="actDrop">▼</button>
            <button class="dpad-btn" aria-label="结束本局" @click="actEnd">⏹</button>
          </div>
        </div>
      </div>
    </div>

    <p class="keyboard-hint">键盘：方向键移动 · 上键旋转 · 空格开始/暂停 · Esc 结束</p>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useGameCanvas } from '@/composables/useGameCanvas'
import { useGameStorage } from '@/composables/useGameStorage'
import { useLeaderboardApi } from '@/api/leaderboard'

const { getHighScore, saveHighScore, addScore, getSettings, saveSettings } = useGameStorage()
const { submitScore } = useLeaderboardApi()

/* ---------------- 基础常量 ---------------- */
type GameState = 'idle' | 'running' | 'paused' | 'over'
type PieceKey = 'i' | 'j' | 'l' | 'o' | 's' | 't' | 'z'
type BoardCell = PieceKey | null

interface Piece {
  type: PieceKey
  x: number
  y: number
  dir: number
}

interface PieceDefinition {
  size: number
  blocks: number[]
  type: PieceKey
}

const NX = 10 // 棋盘列数
const NY = 20 // 棋盘行数
const NU = 5  // 预览区格数
const SOUNDS = {
  click: '/pages/games/audio/sounds/click.ogg',
  move: '/pages/games/audio/sounds/move.ogg',
  collect: '/pages/games/audio/sounds/success.ogg',
  fail: '/pages/games/audio/sounds/fail.ogg'
} as const
type SoundName = keyof typeof SOUNDS
// 方块配色（深色舞台高对比）
const PIECE_COLORS: Record<PieceKey, string> = {
  i: '#00e0c6', j: '#4a90e2', l: '#f5a623',
  o: '#f7d154', s: '#4ec66b', t: '#a06bdd', z: '#ef5b5b'
}
// 各形状：4 个旋转位图（16bit = 4x4），沿用经典定义
const PIECES: Record<PieceKey, PieceDefinition> = {
  i: { size: 4, blocks: [0x0f00, 0x2222, 0x00f0, 0x4444], type: 'i' },
  j: { size: 3, blocks: [0x44c0, 0x8e00, 0x6440, 0x0e20], type: 'j' },
  l: { size: 3, blocks: [0x4460, 0x0e80, 0xc440, 0x2e00], type: 'l' },
  o: { size: 2, blocks: [0xcc00, 0xcc00, 0xcc00, 0xcc00], type: 'o' },
  s: { size: 3, blocks: [0x06c0, 0x8c40, 0x6c00, 0x4620], type: 's' },
  t: { size: 3, blocks: [0x0e40, 0x4c40, 0x4e00, 0x4640], type: 't' },
  z: { size: 3, blocks: [0x0c60, 0x4c80, 0xc600, 0x2640], type: 'z' }
}
const PIECE_KEYS: PieceKey[] = ['i', 'j', 'l', 'o', 's', 't', 'z']

/* ---------------- 界面状态 ---------------- */
const state = ref<GameState>('idle')
const score = ref<number>(0)
const rows = ref<number>(0)
const highScore = ref<number>(0)
const isNewRecord = ref<boolean>(false)
const soundOn = ref<boolean>(true)
const musicOn = ref<boolean>(false)
let sfxVolume = 0.7
let bgmVolume = 0.5
let bgm: HTMLAudioElement | null = null

const overlayType = computed<string>(() => {
  if (state.value === 'over') return 'is-over'
  if (state.value === 'paused') return 'is-paused'
  return 'is-idle'
})

/* ---------------- 非响应式游戏内部状态 ---------------- */
const board: BoardCell[][] = [] // board[x][y] = pieceType 或 null
let current: Piece | null = null
let next: Piece | null = null
let pieceBag: PieceKey[] = []
let dt = 0            // 重力计时（秒）
let dropStep = 0.6    // 当前每格下落秒数
let playing = false   // 与 state 同步的低开销标志
let sfxLast: Partial<Record<SoundName, number>> = {} // 音效限流

const canvasRef = ref<HTMLCanvasElement | null>(null)
const upcomingRef = ref<HTMLCanvasElement | null>(null)
const {
  ctx,
  beginFrame,
  onFrame,
  start: startLoop,
  stop: stopLoop,
  resize: resizeMain
} = useGameCanvas(canvasRef)
const {
  ctx: nctx,
  dpr: ndpr,
  resize: resizeNext
} = useGameCanvas(upcomingRef)
// 画布单元格物理尺寸（CSS 像素）
let cellW = 1
let cellH = 1
let nextCell = 1

/* ---------------- 音频（与主站共享 gameSettings） ---------------- */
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
function playSfx(name: SoundName): void {
  if (!soundOn.value) return
  const now = performance.now()
  if (name === 'move' && now - (sfxLast.move || 0) < 320) return // 方向/下落音限流
  sfxLast[name] = now
  try {
    const audio = new Audio(SOUNDS[name])
    audio.volume = sfxVolume
    audio.play().catch(() => {})
  } catch {
    // 忽略音频异常
  }
}

/* ---------------- 棋盘与方块工具 ---------------- */
function clearBoard(): void {
  board.length = 0
  for (let x = 0; x < NX; x++) {
    board[x] = []
    for (let y = 0; y < NY; y++) board[x][y] = null
  }
}
function getBlock(x: number, y: number): BoardCell {
  return board[x] ? board[x][y] || null : null
}
function setBlock(x: number, y: number, type: PieceKey): void {
  if (!board[x]) board[x] = []
  board[x][y] = type
}
// 遍历方块 type 在 (x, y, dir) 占据的每个格
function eachCell(typeKey: PieceKey, x: number, y: number, dir: number, fn: (_x: number, _y: number) => void): void {
  const mask = PIECES[typeKey].blocks[dir]
  let row = 0
  let col = 0
  for (let bit = 0x8000; bit > 0; bit >>= 1) {
    if (mask & bit) fn(x + col, y + row)
    if (++col === 4) {
      col = 0
      ++row
    }
  }
}
function fits(typeKey: PieceKey, x: number, y: number, dir: number): boolean {
  let ok = true
  eachCell(typeKey, x, y, dir, (gx, gy) => {
    if (gx < 0 || gx >= NX || gy < 0 || gy >= NY || getBlock(gx, gy)) ok = false
  })
  return ok
}
function placePiece(p: Piece): void {
  eachCell(p.type, p.x, p.y, p.dir, (gx, gy) => setBlock(gx, gy, p.type))
}
// 7-bag 随机
function nextPieceKey(): PieceKey {
  if (!pieceBag.length) pieceBag = [...PIECE_KEYS].sort(() => Math.random() - 0.5)
  const key = pieceBag.pop()
  if (key === undefined) throw new Error('方块袋不能为空')
  return key
}
function makePiece(): Piece {
  const key = nextPieceKey()
  return { type: key, x: Math.floor((NX - PIECES[key].size) / 2), y: 0, dir: 0 }
}

/* ---------------- 游戏流程 ---------------- */
function resetGame(): void {
  clearBoard()
  current = makePiece()
  next = makePiece()
  dt = 0
  score.value = 0
  rows.value = 0
  isNewRecord.value = false
  dropStep = 0.6
}
function startGame(): void {
  resetGame()
  playing = true
  state.value = 'running'
  playSfx('click')
  startLoop()
  startMusic()
}
function resumeGame(): void {
  playing = true
  state.value = 'running'
  startLoop()
  startMusic()
}
function pauseGame(): void {
  if (state.value !== 'running') return
  playing = false
  state.value = 'paused'
  stopLoop()
  stopMusic()
  playSfx('click')
}
function togglePause(): void {
  if (state.value === 'running') pauseGame()
  else if (state.value === 'paused') resumeGame()
}
function lose(): void {
  playing = false
  state.value = 'over'
  stopLoop()
  stopMusic()
  playSfx('fail')
  recordEnd(score.value)
}
function recordEnd(finalScore: number): void {
  if (!finalScore || finalScore <= 0) return
  if (finalScore > highScore.value) {
    highScore.value = finalScore
    saveHighScore('tetris', finalScore)
    isNewRecord.value = true
  }
  addScore('tetris', finalScore)
  submitScore('tetris', finalScore) // 同步账号月度榜（未登录被忽略）
}

/* ---------------- 操作（键盘 / 触摸共用） ---------------- */
function ensureStarted(): boolean {
  if (state.value === 'idle' || state.value === 'over') {
    startGame()
    return true
  }
  return false
}
function move(dirX: number, dirY: number): boolean {
  const piece = current
  if (!playing || !piece) return false
  const nx = piece.x + dirX
  const ny = piece.y + dirY
  if (fits(piece.type, nx, ny, piece.dir)) {
    piece.x = nx
    piece.y = ny
    return true
  }
  return false
}
function rotate(): boolean | undefined {
  const piece = current
  if (!playing || !piece) return
  const nd = (piece.dir + 1) % 4
  // 简单踢墙：原地 / 左移一格 / 右移一格
  const kicks = [0, -1, 1]
  for (let i = 0; i < kicks.length; i++) {
    const kx = piece.x + kicks[i]
    if (fits(piece.type, kx, piece.y, nd)) {
      piece.x = kx
      piece.dir = nd
      return true
    }
  }
  return false
}
// 消行：返回消除行数
function removeFullRows(): number {
  const fullRows: number[] = []
  for (let y = 0; y < NY; y++) {
    let complete = true
    for (let x = 0; x < NX; x++) {
      if (!getBlock(x, y)) {
        complete = false
        break
      }
    }
    if (complete) fullRows.push(y)
  }
  if (!fullRows.length) return 0
  const fullSet = new Set(fullRows)
  const kept: number[] = []
  for (let y = 0; y < NY; y++) if (!fullSet.has(y)) kept.push(y)
  const nextBoard: BoardCell[][] = []
  for (let x = 0; x < NX; x++) {
    const col = new Array<BoardCell>(NY).fill(null)
    let w = NY - 1
    for (let i = kept.length - 1; i >= 0; i--) {
      col[w--] = board[x] ? board[x][kept[i]] || null : null
    }
    nextBoard[x] = col
  }
  board.length = 0
  for (let x = 0; x < NX; x++) board[x] = nextBoard[x]
  return fullRows.length
}
function spawnNext(): void {
  current = next
  next = makePiece()
}
// 自然下落一步：落不了则锁定、消行并生成新方块
function stepDown(): void {
  const piece = current
  if (!playing || !piece) return
  if (move(0, 1)) return
  // 锁定当前方块
  placePiece(piece)
  playSfx('move')
  const cleared = removeFullRows()
  if (cleared > 0) {
    rows.value += cleared
    score.value += 100 * Math.pow(2, cleared - 1)
    dropStep = Math.max(0.1, 0.6 - rows.value * 0.005)
    playSfx('collect')
  } else {
    score.value += 10
  }
  spawnNext()
  const spawned = current
  if (!spawned || !fits(spawned.type, spawned.x, spawned.y, spawned.dir)) lose()
}

// 触摸按钮（未开始时先开局）
function actLeft(): void {
  if (ensureStarted()) return
  if (move(-1, 0)) playSfx('move')
}
function actRight(): void {
  if (ensureStarted()) return
  if (move(1, 0)) playSfx('move')
}
function actRotate(): void {
  if (ensureStarted()) return
  if (rotate()) playSfx('click')
}
function actDrop(): void {
  if (ensureStarted()) return
  stepDown()
}
function actEnd(): void {
  if (state.value === 'running') lose()
}

/* ---------------- 帧循环 ---------------- */
function onGameFrame(_ts: number, delta: number): void {
  if (playing) {
    dt += Math.min(delta, 100) / 1000
    while (playing && dt >= dropStep) {
      dt -= dropStep
      stepDown()
    }
  }
  drawMainScene()
  drawUpcoming()
}
function drawMainScene(): void {
  const c = ctx.value
  const canvas = canvasRef.value
  if (!c || !canvas) return
  beginFrame()
  const cssW = canvas.clientWidth
  const cssH = canvas.clientHeight
  cellW = cssW / NX
  cellH = cssH / NY

  // 背景
  c.fillStyle = '#10151f'
  c.fillRect(0, 0, cssW, cssH)

  // 微弱网格
  c.strokeStyle = 'rgba(255,255,255,0.045)'
  c.lineWidth = 1
  c.beginPath()
  for (let x = 1; x < NX; x++) {
    c.moveTo(Math.round(x * cellW) + 0.5, 0)
    c.lineTo(Math.round(x * cellW) + 0.5, cssH)
  }
  for (let y = 1; y < NY; y++) {
    c.moveTo(0, Math.round(y * cellH) + 0.5)
    c.lineTo(cssW, Math.round(y * cellH) + 0.5)
  }
  c.stroke()

  // 已落定方块
  for (let y = 0; y < NY; y++) {
    for (let x = 0; x < NX; x++) {
      const t = getBlock(x, y)
      if (t) drawBlockCell(c, x * cellW, y * cellH, cellW, cellH, t)
    }
  }
  // 当前下落方块
  if (playing && current) {
    const piece = current
    eachCell(piece.type, piece.x, piece.y, piece.dir, (gx, gy) => {
      if (gy >= 0) drawBlockCell(c, gx * cellW, gy * cellH, cellW, cellH, piece.type)
    })
  }
}
function drawUpcoming(): void {
  const c = nctx.value
  const piece = next
  const el = upcomingRef.value
  if (!c || !piece || !el) return
  const size = el.clientWidth
  nextCell = size / NU
  c.setTransform(ndpr.value, 0, 0, ndpr.value, 0, 0)
  c.clearRect(0, 0, size, size)
  const p = PIECES[piece.type]
  const off = (NU - p.size) / 2
  eachCell(piece.type, off, off, piece.dir, (gx, gy) => {
    drawBlockCell(c, gx * nextCell, gy * nextCell, nextCell, nextCell, piece.type)
  })
}
function drawBlockCell(c: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, type: PieceKey): void {
  const inset = Math.max(1, Math.min(w, h) * 0.05)
  const r = Math.max(2, Math.min(w, h) * 0.14)
  c.fillStyle = PIECE_COLORS[type] || '#8cb4c5'
  roundRectPath(c, x + inset / 2, y + inset / 2, w - inset, h - inset, r)
  c.fill()
  // 顶部高光 + 内描边，放大后仍保持立体细节
  c.strokeStyle = 'rgba(255,255,255,0.18)'
  c.lineWidth = Math.max(1, Math.min(w, h) * 0.03)
  roundRectPath(c, x + inset / 2, y + inset / 2, w - inset, h - inset, r)
  c.stroke()
  c.fillStyle = 'rgba(255,255,255,0.22)'
  roundRectPath(c, x + inset, y + inset, w - inset * 2, Math.max(1, (h - inset * 2) * 0.18), r * 0.6)
  c.fill()
}
function roundRectPath(c: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number): void {
  const rr = Math.min(r, w / 2, h / 2)
  c.beginPath()
  c.moveTo(x + rr, y)
  c.arcTo(x + w, y, x + w, y + h, rr)
  c.arcTo(x + w, y + h, x, y + h, rr)
  c.arcTo(x, y + h, x, y, rr)
  c.arcTo(x, y, x + w, y, rr)
  c.closePath()
}

/* ---------------- 输入 ---------------- */
function onKeydown(e: KeyboardEvent): void {
  const key = e.key
  if (key === ' ') {
    e.preventDefault()
    if (state.value === 'idle' || state.value === 'over') startGame()
    else togglePause()
    return
  }
  if (state.value === 'running' && e.key === 'Escape') {
    e.preventDefault()
    lose()
    return
  }
  const dirMap: Record<string, [number, number]> = {
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
    ArrowDown: [0, 1],
    a: [-1, 0], A: [-1, 0],
    d: [1, 0], D: [1, 0],
    s: [0, 1], S: [0, 1]
  }
  if (key === 'ArrowUp' || key === 'w' || key === 'W') {
    e.preventDefault()
    if (state.value === 'running' && rotate()) playSfx('click')
    return
  }
  const d = dirMap[key]
  if (d) {
    e.preventDefault()
    if (state.value !== 'running') return
    if (move(d[0], d[1])) playSfx('move')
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

/* ---------------- 生命周期 ---------------- */
onMounted(() => {
  applyVolumeSettings()
  highScore.value = getHighScore('tetris')
  resetGame() // 让“下一个”预览有内容
  removeFrameCb = onFrame(onGameFrame)
  // next 画布由独立 useGameCanvas 负责尺寸（ResizeObserver），主循环统一绘制
  window.addEventListener('keydown', onKeydown)
  window.addEventListener('storage', onSettingsStorage)
  document.addEventListener('visibilitychange', onVisibilityChange)
  resizeMain()
  resizeNext()
  requestAnimationFrame(drawMainScene)
  requestAnimationFrame(drawUpcoming)
})

let removeFrameCb: (() => void) | null = null
onBeforeUnmount(() => {
  stopLoop()
  stopMusic()
  playing = false
  window.removeEventListener('keydown', onKeydown)
  window.removeEventListener('storage', onSettingsStorage)
  document.removeEventListener('visibilitychange', onVisibilityChange)
  if (removeFrameCb) removeFrameCb()
})
</script>

<style scoped>
.tetris-game {
  /* 画布基准宽：原静态版最大 200px，此处 3 倍封顶 600px（10×20 格 → 60px/格）
     高度受视口约束但允许少量滚动，与贪吃蛇大画布体感一致 */
  --tw: min(600px, max(240px, calc((100vh - 150px) * 0.5)), 92vw);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.85rem;
  padding: 0.75rem;
  color: var(--text);
  width: 100%;
  margin: 0 auto;
  box-sizing: border-box;
}

.tetris-hud {
  width: 100%;
  max-width: calc(var(--tw) * 1.52);
  display: grid;
  grid-template-columns: repeat(3, 1fr);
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

/* 主体：左棋盘 + 右预览 */
.tetris-body {
  display: flex;
  justify-content: center;
  align-items: flex-start;
  gap: clamp(10px, 1.2rem, 22px);
  width: 100%;
  flex-wrap: wrap;
}

.tetris-stage {
  position: relative;
  flex: 0 1 auto;
  width: var(--tw);
  aspect-ratio: 1 / 2;
  border-radius: var(--radius);
  overflow: hidden;
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  background: #10151f;
}

.tetris-canvas {
  display: block;
  width: 100%;
  height: 100%;
}

.tetris-overlay {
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

/* 右侧面板 */
.tetris-side {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.75rem;
  width: calc(var(--tw) * 0.5);
  min-width: 128px;
}

.next-title {
  margin: 0;
  color: var(--text-dim);
  font-size: 0.8rem;
  letter-spacing: 0.14em;
}

.next-box {
  width: 100%;
  aspect-ratio: 1;
  background: #10151f;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  overflow: hidden;
  box-shadow: var(--shadow);
}

.next-canvas {
  display: block;
  width: 100%;
  height: 100%;
}

/* 触摸控制 */
.touch-controls {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.3rem;
  margin-top: auto;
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

/* 窄屏：棋盘全宽，预览与按键放到下方一行 */
@media (max-width: 700px) {
  .tetris-side {
    flex-direction: row;
    flex-wrap: wrap;
    justify-content: center;
    width: 100%;
  }

  .next-box {
    width: 120px;
  }

  .next-title {
    display: none;
  }
}

@media (max-width: 430px) {
  .tetris-hud {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.35rem;
  }

  .hud-value {
    font-size: 1.05rem;
  }
}
</style>
