<template>
  <div class="game-center">
    <nav class="game-navbar">
      <span class="game-brand">🎮 游戏中心</span>
      <ul class="game-nav-links">
        <li><router-link to="/">🏠 返回首页</router-link></li>
        <li><a href="#" @click.prevent="showLeaderboard">📊 排行榜</a></li>
        <li><a href="#" @click.prevent="showSettings">⚙️ 设置</a></li>
      </ul>
      <div v-if="auth.isLoggedIn && auth.user" class="game-user">
        <img v-if="userAvatar" class="user-avatar" :src="userAvatar" alt="头像" decoding="async" />
        <span v-else class="user-avatar-placeholder">{{ userInitial }}</span>
        <span>{{ displayName }}</span>
      </div>
    </nav>

    <div class="game-center-content">
      <div class="hero-section">
        <h1 class="hero-title">经典小游戏</h1>
        <p class="hero-subtitle">精选 HTML5 小游戏集合，随时随地享受游戏乐趣</p>
      </div>

      <div v-if="!auth.isLoggedIn" class="login-hint">
        <p>登录后可访问所有游戏</p>
        <button class="btn-primary" @click="openLogin">去登录</button>
      </div>

      <template v-else>
        <div class="controls-section">
          <button class="control-btn" @click="toggleSound">
            <span>{{ soundEnabled ? '🔊' : '🔇' }}</span>
            <span>音效: {{ soundEnabled ? '开' : '关' }}</span>
          </button>
          <button class="control-btn" @click="toggleMusic">
            <span>{{ musicEnabled ? '🎵' : '🚫' }}</span>
            <span>音乐: {{ musicEnabled ? '开' : '关' }}</span>
          </button>
        </div>

        <div class="stats-section">
          <div class="stat-card">
            <div class="stat-value">{{ totalGames }}</div>
            <div class="stat-label">游戏总数</div>
          </div>
          <div class="stat-card">
            <div class="stat-value">{{ formatNumber(totalScore) }}</div>
            <div class="stat-label">总最高分</div>
          </div>
          <div class="stat-card">
            <div class="stat-value">{{ playedGames }}</div>
            <div class="stat-label">已玩游戏</div>
          </div>
        </div>

        <div class="game-filter" role="group" aria-label="游戏分类筛选">
          <button
            v-for="cat in categories"
            :key="cat"
            :class="['filter-chip', { active: currentFilter === cat }]"
            @click="setFilter(cat)"
          >
            {{ cat || '全部' }}
          </button>
        </div>

        <div class="games-grid">
          <router-link
            v-for="game in filteredGames"
            :key="game.id"
            :to="`/games/${game.id}`"
            class="game-card"
          >
            <div class="game-card-icon">{{ game.icon }}</div>
            <div class="game-card-title">{{ game.name }}</div>
            <div class="game-card-description">{{ game.description }}</div>
            <div class="game-card-score">最高分: {{ formatNumber(getHighScore(game.id)) }}</div>
          </router-link>
        </div>

        <div class="hero-section" style="margin-top: 3rem;">
          <h2 class="hero-title">🀄 特色游戏</h2>
          <p class="hero-subtitle">地方特色玩法，不一样的游戏体验</p>
        </div>
        <div class="games-grid featured-grid">
          <router-link :to="`/games/${MAHJONG.id}`" class="game-card">
            <div class="game-card-icon">{{ MAHJONG.icon }}</div>
            <div class="game-card-title">{{ MAHJONG.name }}</div>
            <div class="game-card-description">{{ MAHJONG.description }}</div>
            <div class="game-card-score">最高分: {{ formatNumber(getHighScore(MAHJONG.id)) }}</div>
          </router-link>
        </div>
      </template>
    </div>

    <!-- 排行榜模态框（账号月度榜） -->
    <div v-if="leaderboardVisible" class="game-modal" @click.self="closeLeaderboard">
      <div class="modal-content">
        <div class="modal-header">
          <h2>📊 排行榜</h2>
          <button class="modal-close" @click="closeLeaderboard">&times;</button>
        </div>
        <p class="lb-tip">
          {{ monthLabel }} 月度榜 · 同账号同游戏仅计当月最高分，登录后自动同步
        </p>
        <div ref="leaderboardContent" class="leaderboard-content">
          <div v-for="game in allLeaderboardGames" :key="game.id" class="leaderboard-game">
            <h3>{{ game.icon }} {{ game.name }}</h3>
            <template v-if="serverBoards[game.lb]">
              <div v-if="serverBoards[game.lb].list.length > 0" class="lb-list">
                <div
                  v-for="record in serverBoards[game.lb].list"
                  :key="'s' + record.rank"
                  class="lb-card"
                  :class="{ me: record.is_me }"
                >
                  <span class="lb-rank">{{ record.rank }}</span>
                  <span class="lb-name">{{ record.username }}</span>
                  <span class="lb-score">{{ formatNumber(record.score) }}</span>
                  <span v-if="record.is_me" class="lb-me">我</span>
                </div>
              </div>
              <p v-else class="lb-empty">
                {{ game.lb === 'mahjong' ? '在线牌局战绩不并入单机月度榜' : '本月暂无记录' }}
              </p>
              <p v-if="serverBoards[game.lb].myRank" class="lb-mine">我的排名：第 {{ serverBoards[game.lb].myRank }} 名</p>
            </template>
            <p v-else class="lb-empty">加载中…</p>
          </div>
        </div>
      </div>
    </div>

    <!-- 设置模态框 -->
    <div v-if="settingsVisible" class="game-modal" @click.self="closeSettings">
      <div class="modal-content">
        <div class="modal-header">
          <h2>⚙️ 设置</h2>
          <button class="modal-close" @click="closeSettings">&times;</button>
        </div>
        <div class="settings-content">
          <div class="settings-row">
            <label>音效音量: {{ Math.round(soundVolume * 100) }}%</label>
            <input v-model.number="soundVolume" type="range" min="0" max="1" step="0.01" @input="updateSettings" />
          </div>
          <div class="settings-row">
            <label>音乐音量: {{ Math.round(musicVolume * 100) }}%</label>
            <input v-model.number="musicVolume" type="range" min="0" max="1" step="0.01" @input="updateSettings" />
          </div>
          <button class="btn-danger" @click="clearAllData">清除所有数据</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useGameStorage } from '@/composables/useGameStorage'
import { GAMES, MAHJONG, GAME_IDS } from '@/constants/games'
import type { GameItem } from '@/constants/games'
import type { GameSettings } from '@/composables/useGameStorage'
import { useLeaderboardApi, currentMonthKey } from '@/api/leaderboard'
import { useToast } from '@/composables/useToast'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { getMonthly } = useLeaderboardApi()
const {
  getSettings, saveSettings, setPlayerName, getHighScore, getAllScores, clearAll, formatNumber
} = useGameStorage()
const toast = useToast()

interface ServerLeaderboardRecord {
  rank: number
  username: string
  score: number
  is_me: boolean
}

interface ServerBoard {
  list: ServerLeaderboardRecord[]
  myRank: number | null
  loaded: boolean
}

const currentFilter = ref<string>('')
const leaderboardVisible = ref<boolean>(false)
const settingsVisible = ref<boolean>(false)
const leaderboardContent = ref<HTMLElement | null>(null)
const categories = ['', '休闲', '益智']

// 服务端账号月度榜（按服务端游戏名 game.lb 缓存）
const serverBoards = reactive<Record<string, ServerBoard>>({})
const monthKey = currentMonthKey()
const monthLabel = `${monthKey.slice(0, 4)} 年 ${parseInt(monthKey.slice(5, 7), 10)} 月`

const settings = ref<GameSettings>(getSettings())
const soundEnabled = ref<boolean>(settings.value.soundEnabled)
const musicEnabled = ref<boolean>(settings.value.musicEnabled)
const soundVolume = ref<number>(settings.value.soundVolume)
const musicVolume = ref<number>(settings.value.musicVolume)

let lbScrollTimer: number | null = null

const displayName = computed<string>(() => auth.user?.nickname || auth.user?.username || '玩家')
const userInitial = computed<string>(() => displayName.value.charAt(0))
const userAvatar = computed<string>(() => {
  const avatar = auth.user?.avatar
  if (!avatar) return ''
  if (avatar.startsWith('/') || avatar.startsWith('http')) return avatar
  if (avatar.includes('/')) return '/' + avatar
  return '/uploads/avatars/' + avatar
})

const filteredGames = computed<GameItem[]>(() => {
  if (!currentFilter.value) return GAMES
  return GAMES.filter(g => g.category === currentFilter.value)
})

const totalGames = computed<number>(() => GAMES.length)
const allScores = computed<Record<string, number>>(() => getAllScores(GAME_IDS))
const totalScore = computed<number>(() => Object.values(allScores.value).reduce((a, b) => a + b, 0))
const playedGames = computed<number>(() => Object.values(allScores.value).filter(s => s > 0).length)

const allLeaderboardGames = computed<GameItem[]>(() => [...GAMES, MAHJONG])

function openLogin(): void {
  router.push({ query: { ...route.query, action: 'login' } })
}

function setFilter(cat: string): void {
  currentFilter.value = cat
}

function updateSettings(): void {
  const next: GameSettings = {
    soundEnabled: soundEnabled.value,
    musicEnabled: musicEnabled.value,
    soundVolume: soundVolume.value,
    musicVolume: musicVolume.value
  }
  settings.value = next
  saveSettings(next)
  applyBgmVolume()
  if (!musicEnabled.value) stopBgm()
}

function toggleSound(): void {
  soundEnabled.value = !soundEnabled.value
  updateSettings()
}

function toggleMusic(): void {
  musicEnabled.value = !musicEnabled.value
  updateSettings()
  if (musicEnabled.value) startBgm() // 处于点击手势内，可直接播放
}

function syncSettingsFromStore(): void {
  const s = getSettings()
  soundEnabled.value = s.soundEnabled
  musicEnabled.value = s.musicEnabled
  soundVolume.value = s.soundVolume
  musicVolume.value = s.musicVolume
  applyBgmVolume()
}

/* ---- 主页循环背景音乐（与各游戏共享 gameSettings，bgm-main.mp3） ---- */
const BGM_SRC = '/pages/games/audio/music/bgm-main.mp3'
let bgm: HTMLAudioElement | null = null
let bgmStarted = false
let wakeAttached = false

function applyBgmVolume(): void {
  if (bgm) bgm.volume = musicVolume.value
}
function startBgm(): void {
  if (!musicEnabled.value || bgmStarted) return
  if (!bgm) {
    bgm = new Audio(BGM_SRC)
    bgm.loop = true
  }
  bgm.volume = musicVolume.value
  bgmStarted = true
  bgm.play().catch(() => {
    bgmStarted = false // 浏览器拦截时等待下次交互再试
  })
}
function stopBgm(): void {
  if (!bgm) return
  bgm.pause()
  bgm.currentTime = 0
  bgmStarted = false
}
// 自动播放限制：开启状态下等首次用户交互后再响
function onFirstInteract(): void {
  wakeAttached = false
  document.removeEventListener('pointerdown', onFirstInteract)
  document.removeEventListener('keydown', onFirstInteract)
  document.removeEventListener('touchstart', onFirstInteract)
  startBgm()
}
function attachWakeListener(): void {
  if (wakeAttached || !musicEnabled.value) return
  wakeAttached = true
  document.addEventListener('pointerdown', onFirstInteract)
  document.addEventListener('keydown', onFirstInteract)
  document.addEventListener('touchstart', onFirstInteract)
}
function onAudioStorage(e: StorageEvent): void {
  if (e.key !== 'gameSettings') return
  syncSettingsFromStore()
  if (!musicEnabled.value) stopBgm()
  else if (!bgmStarted) attachWakeListener() // 别处重新开启：等本页下一次交互再响
}

function showLeaderboard(): void {
  leaderboardVisible.value = true
  refreshBoards()
  startLeaderboardScroll()
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function parseLeaderboardRecord(value: unknown): ServerLeaderboardRecord | null {
  if (!isRecord(value)) return null
  if (typeof value.rank !== 'number' || typeof value.username !== 'string' || typeof value.score !== 'number') return null
  return {
    rank: value.rank,
    username: value.username,
    score: value.score,
    is_me: value.is_me === true
  }
}

function parseServerBoard(value: unknown): Omit<ServerBoard, 'loaded'> {
  if (!isRecord(value)) return { list: [], myRank: null }
  const list = Array.isArray(value.data)
    ? value.data.map(parseLeaderboardRecord).filter((record): record is ServerLeaderboardRecord => record !== null)
    : []
  const myRank = typeof value.my_rank === 'number' && Number.isFinite(value.my_rank) ? value.my_rank : null
  return { list, myRank }
}

async function refreshBoards(): Promise<void> {
  const games = allLeaderboardGames.value
  await Promise.all(
    games.map(async (game) => {
      try {
        const response: unknown = await getMonthly(game.lb, monthKey)
        const board = parseServerBoard(response)
        serverBoards[game.lb] = { ...board, loaded: true }
      } catch {
        serverBoards[game.lb] = { list: [], myRank: null, loaded: true }
      }
    })
  )
}

function closeLeaderboard(): void {
  leaderboardVisible.value = false
  stopLeaderboardScroll()
}

function showSettings(): void {
  syncSettingsFromStore()
  settingsVisible.value = true
}

function closeSettings(): void {
  settingsVisible.value = false
}

function clearAllData(): void {
  if (!confirm('确定要清除所有游戏数据吗？此操作不可恢复！')) return
  clearAll()
  syncSettingsFromStore()
  toast.success('数据已清除')
}

function lbStep(): void {
  const sc = leaderboardContent.value
  if (!sc) return
  if (sc.scrollHeight > sc.clientHeight + 4) {
    if (sc.scrollTop + sc.clientHeight >= sc.scrollHeight - 4) {
      sc.scrollTop = 0
    } else {
      sc.scrollTop += 1
    }
  }
  lbScrollTimer = window.setTimeout(lbStep, 60)
}

function startLeaderboardScroll(): void {
  stopLeaderboardScroll()
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (reduceMotion) return
  lbStep()
}

function stopLeaderboardScroll(): void {
  if (lbScrollTimer) {
    window.clearTimeout(lbScrollTimer)
    lbScrollTimer = null
  }
}

function onLeaderboardHover(): void {
  stopLeaderboardScroll()
}

function onLeaderboardLeave(): void {
  if (leaderboardVisible.value) startLeaderboardScroll()
}

watch(leaderboardContent, (el) => {
  if (!el) return
  el.addEventListener('mouseenter', onLeaderboardHover)
  el.addEventListener('mouseleave', onLeaderboardLeave)
  el.addEventListener('touchstart', onLeaderboardHover, { passive: true })
  el.addEventListener('touchend', onLeaderboardLeave)
})

watch(() => auth.user, (user) => {
  if (user) setPlayerName(user.nickname || user.username || '')
}, { immediate: true })

onMounted(() => {
  if (auth.user) setPlayerName(auth.user.nickname || auth.user.username || '')
  attachWakeListener()
  window.addEventListener('storage', onAudioStorage)
})

onUnmounted(() => {
  stopLeaderboardScroll()
  stopBgm()
  if (wakeAttached) {
    document.removeEventListener('pointerdown', onFirstInteract)
    document.removeEventListener('keydown', onFirstInteract)
    document.removeEventListener('touchstart', onFirstInteract)
  }
  window.removeEventListener('storage', onAudioStorage)
})
</script>

<style scoped>
.game-center {
  --gc-text: var(--text);
  --gc-text-dim: var(--text-dim);
  --gc-glass: color-mix(in srgb, var(--surface) 66%, transparent);
  --gc-surface: var(--gc-glass);
  --gc-border: var(--border);
  --gc-accent: var(--accent);
  --gc-secondary: #50c878;
  min-height: 100vh;
  /* 主站同款氛围光斑 + 底色：让玻璃卡片有东西可透可磨 */
  background:
    radial-gradient(ellipse 55% 40% at 10% 6%, color-mix(in srgb, var(--accent) 11%, transparent) 0%, transparent 62%),
    radial-gradient(ellipse 50% 38% at 92% 12%, color-mix(in srgb, var(--accent2) 11%, transparent) 0%, transparent 62%),
    radial-gradient(ellipse 70% 55% at 85% 95%, color-mix(in srgb, var(--accent) 8%, transparent) 0%, transparent 60%),
    var(--bg);
  color: var(--text);
}

/* 与主站 F-07 一致的玻璃拟态表面 */
.game-navbar,
.login-hint,
.stat-card,
.game-card,
.modal-content,
.leaderboard-game {
  -webkit-backdrop-filter: blur(16px) saturate(150%);
  backdrop-filter: blur(16px) saturate(150%);
  border-color: color-mix(in srgb, var(--gc-accent) 20%, var(--gc-border));
}

.game-navbar {
  display: flex;
  align-items: center;
  gap: 1.5rem;
  padding: 1rem 2rem;
  border-bottom: 1px solid var(--gc-border);
  background: var(--gc-surface);
  flex-wrap: wrap;
}

.game-brand {
  font-weight: 700;
  font-size: 1.1rem;
}

.game-nav-links {
  display: flex;
  gap: 1.25rem;
  list-style: none;
  margin: 0;
  padding: 0;
}

.game-nav-links a {
  color: var(--gc-text-dim);
  text-decoration: none;
  font-size: 0.9rem;
}

.game-nav-links a:hover {
  color: var(--gc-accent);
}

.game-user {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-left: auto;
  font-size: 0.9rem;
  color: var(--gc-text);
}

.user-avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  object-fit: cover;
  border: 2px solid var(--gc-accent);
  background: var(--gc-surface);
}

.user-avatar-placeholder {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.9rem;
  font-weight: bold;
  border: 2px solid var(--gc-accent);
}

.game-center-content {
  max-width: 1100px;
  margin: 0 auto;
  padding: 2rem 1rem 4rem;
}

.hero-section {
  text-align: center;
  padding: 2rem 1rem;
  margin-bottom: 1.5rem;
}

.hero-title {
  font-size: 2rem;
  margin-bottom: 0.5rem;
}

.hero-subtitle {
  color: var(--gc-text-dim);
  font-size: 0.95rem;
}

.login-hint {
  text-align: center;
  background: var(--gc-surface);
  border: 1px solid var(--gc-border);
  border-radius: var(--radius);
  padding: 2rem;
  max-width: 400px;
  margin: 0 auto;
}

.login-hint p {
  color: var(--gc-text-dim);
  margin-bottom: 1rem;
}

.controls-section {
  display: flex;
  justify-content: center;
  gap: 1rem;
  margin-bottom: 1.5rem;
}

.control-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.6rem 1rem;
  border-radius: 8px;
  border: 1px solid var(--gc-border);
  background: var(--gc-surface);
  color: var(--gc-text);
  cursor: pointer;
  transition: all 0.2s;
}

.control-btn:hover {
  border-color: var(--gc-accent);
  color: var(--gc-accent);
}

.stats-section {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1rem;
  margin-bottom: 1.5rem;
}

.stat-card {
  background: var(--gc-surface);
  border: 1px solid var(--gc-border);
  border-radius: var(--radius);
  padding: 1rem;
  text-align: center;
}

.stat-value {
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--gc-accent);
  margin-bottom: 0.25rem;
}

.stat-label {
  font-size: 0.8rem;
  color: var(--gc-text-dim);
}

.game-filter {
  display: flex;
  justify-content: center;
  gap: 0.5rem;
  flex-wrap: wrap;
  margin-bottom: 1.5rem;
}

.filter-chip {
  padding: 0.45rem 1rem;
  border-radius: 999px;
  border: 1px solid var(--gc-border);
  background: var(--gc-surface);
  color: var(--gc-text-dim);
  cursor: pointer;
  transition: all 0.2s;
}

.filter-chip.active,
.filter-chip:hover {
  border-color: var(--gc-accent);
  color: var(--gc-accent);
}

.games-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 1rem;
}

.featured-grid {
  max-width: 500px;
  margin: 0 auto;
}

.game-card {
  background: var(--gc-surface);
  border: 1px solid var(--gc-border);
  border-radius: var(--radius);
  padding: 1rem;
  text-align: center;
  color: var(--gc-text);
  text-decoration: none;
  transition: all 0.3s;
  cursor: pointer;
}

.game-card:hover {
  border-color: var(--gc-accent);
  box-shadow: 0 0 24px color-mix(in srgb, var(--gc-accent) 15%, transparent);
  transform: translateY(-2px);
}

.game-card-icon {
  font-size: 2rem;
  margin-bottom: 0.5rem;
}

.game-card-title {
  font-weight: 700;
  font-size: 0.95rem;
  margin-bottom: 0.35rem;
}

.game-card-description {
  font-size: 0.75rem;
  color: var(--gc-text-dim);
  margin-bottom: 0.5rem;
  line-height: 1.4;
  min-height: 2.8em;
}

.game-card-score {
  font-size: 0.8rem;
  color: var(--gc-secondary);
  font-weight: 600;
}

.game-modal {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.6);
  z-index: 200;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}

.modal-content {
  background: var(--gc-surface);
  border: 1px solid var(--gc-border);
  border-radius: var(--radius);
  width: 560px;
  max-width: 90vw;
  max-height: 80vh;
  display: flex;
  flex-direction: column;
}

.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1rem 1.25rem;
  border-bottom: 1px solid var(--gc-border);
}

.modal-header h2 {
  font-size: 1.1rem;
  margin: 0;
}

.modal-close {
  background: none;
  border: none;
  color: var(--gc-text-dim);
  font-size: 1.5rem;
  cursor: pointer;
  line-height: 1;
}

.modal-close:hover {
  color: var(--gc-text);
}

.leaderboard-content {
  padding: 1.25rem;
  overflow-y: auto;
  max-height: 55vh;
  scroll-behavior: auto;
}

.leaderboard-content::-webkit-scrollbar {
  width: 6px;
}

.leaderboard-content::-webkit-scrollbar-track {
  background: transparent;
}

.leaderboard-content::-webkit-scrollbar-thumb {
  background: color-mix(in srgb, var(--gc-accent) 45%, transparent);
  border-radius: 3px;
}

.leaderboard-game {
  margin-bottom: 1.5rem;
}

.leaderboard-game h3 {
  margin-bottom: 0.75rem;
  font-size: 1rem;
}

.lb-tip {
  margin: 0;
  padding: 0.4rem 1.25rem 0;
  font-size: 0.78rem;
  color: var(--gc-text-dim);
}

.lb-list {
  display: flex;
  flex-direction: column;
}

.lb-card {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.55rem 0.2rem;
  border-bottom: 1px solid var(--gc-border);
}

.lb-card.me {
  background: color-mix(in srgb, var(--gc-accent) 12%, transparent);
  border-radius: 8px;
  padding-left: 0.5rem;
  padding-right: 0.5rem;
  margin: 0 -0.5rem;
}

.lb-me {
  margin-left: auto;
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--gc-accent);
  border: 1px solid var(--gc-accent);
  border-radius: 999px;
  padding: 0.05rem 0.5rem;
}

.lb-mine {
  margin: 0.5rem 0 0;
  font-size: 0.78rem;
  color: var(--gc-accent);
}

.lb-empty {
  margin: 0;
  font-size: 0.85rem;
  color: var(--gc-text-dim);
}

.lb-card:last-child {
  border-bottom: none;
}

.lb-rank {
  width: 26px;
  height: 26px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(80, 200, 120, 0.15);
  color: var(--gc-secondary);
  font-weight: bold;
  font-size: 0.8rem;
  flex-shrink: 0;
}

.lb-name {
  flex: 1;
  min-width: 0;
  font-size: 0.9rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.lb-score {
  color: var(--gc-secondary);
  font-weight: bold;
  font-size: 0.9rem;
  flex-shrink: 0;
}

.lb-empty {
  color: var(--gc-text-dim);
  font-size: 0.85rem;
}

.settings-content {
  padding: 1.25rem;
}

.settings-row {
  margin-bottom: 1.25rem;
}

.settings-row label {
  display: block;
  margin-bottom: 0.5rem;
  font-size: 0.9rem;
}

.settings-row input[type='range'] {
  width: 100%;
}

.btn-danger {
  padding: 0.6rem 1rem;
  border-radius: 8px;
  border: none;
  background: #c0392b;
  color: var(--bg);
  cursor: pointer;
}

.btn-primary {
  padding: 0.6rem 1.25rem;
  border-radius: 8px;
  background: var(--gc-accent);
  color: var(--bg);
  border: none;
  font-weight: 600;
  cursor: pointer;
}

@media (max-width: 768px) {
  .game-navbar {
    padding: 1rem;
    gap: 0.75rem;
  }

  .game-brand {
    font-size: 1rem;
  }

  .game-nav-links {
    gap: 0.75rem;
    margin-left: auto;
  }

  .game-nav-links a {
    font-size: 0.8rem;
  }

  .game-user {
    display: none;
  }

  .game-center-content {
    padding: 1rem 0.75rem 3rem;
  }

  .hero-section {
    padding: 1.25rem 0.5rem;
    margin-bottom: 1rem;
  }

  .hero-title {
    font-size: 1.6rem;
  }

  .hero-subtitle {
    font-size: 0.85rem;
  }

  .controls-section {
    gap: 0.5rem;
    margin-bottom: 1rem;
  }

  .control-btn {
    padding: 0.5rem 0.75rem;
    font-size: 0.85rem;
  }

  .stats-section {
    grid-template-columns: repeat(3, 1fr);
    gap: 0.5rem;
    margin-bottom: 1rem;
  }

  .stat-card {
    padding: 0.75rem 0.25rem;
  }

  .stat-value {
    font-size: 1.1rem;
  }

  .stat-label {
    font-size: 0.7rem;
  }

  .games-grid {
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 8px;
  }

  .featured-grid {
    max-width: none;
    grid-template-columns: 1fr;
    margin-top: 0.5rem;
  }

  .game-card {
    padding: 0.6rem 0.2rem 0.5rem;
    border-radius: 10px;
  }

  .game-card-icon {
    font-size: 1.7rem;
    line-height: 1;
    margin-bottom: 0.35rem;
  }

  .game-card-title {
    font-size: 0.68rem;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .game-card-description {
    display: none;
  }

  .game-card-score {
    font-size: 0.58rem;
    margin-top: 0.3rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  /* 特色麻将卡：整行宽布局，压缩为左右排版的高密度卡 */
  .featured-grid .game-card {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    text-align: left;
    padding: 0.8rem 0.9rem;
  }

  .featured-grid .game-card-icon {
    font-size: 2.2rem;
    margin-bottom: 0;
    flex: none;
  }

  .featured-grid .game-card-description {
    display: block;
    font-size: 0.75rem;
    min-height: auto;
    margin: 0.1rem 0 0.15rem;
    color: var(--gc-text-dim);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .featured-grid .game-card-title {
    font-size: 0.95rem;
  }

  .featured-grid .game-card-score {
    margin-top: 0;
    font-size: 0.68rem;
  }

  .modal-content {
    width: 100%;
    max-width: none;
    max-height: 85vh;
    border-radius: var(--radius) var(--radius) 0 0;
    margin-top: auto;
  }
}

/* ---------- 极光玻璃皮肤 ---------- */
/* 页面自己的氛围底改成极光：不再叠一层独立底色，交给全站背景层 */
.game-center {
  min-height: 100vh;
  background: radial-gradient(
    ellipse 70% 42% at 50% 0%,
    color-mix(in srgb, var(--accent) 12%, transparent) 0%,
    transparent 62%
  );
}

.game-navbar {
  border-bottom: 1px solid var(--glass-line);
  background: var(--glass-bg);
}

.hero-title {
  font-size: clamp(1.9rem, 3.2vw, 2.5rem);
  font-weight: 800;
  letter-spacing: -0.025em;
  background: linear-gradient(100deg, var(--text) 8%, var(--accent) 58%, var(--accent2));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.hero-subtitle {
  color: var(--text-dim);
}

/* 统计卡：三块小玻璃，数值用渐变字 */
.stat-card {
  border: 1px solid var(--glass-line);
  border-radius: 16px;
  background: var(--glass-bg-soft);
  box-shadow: inset 0 1px 0 var(--glass-highlight);
}

.stat-value {
  font-size: 1.65rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  background: linear-gradient(120deg, var(--accent), var(--accent2));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.stat-label {
  color: var(--text-3);
}

.filter-chip {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg-soft);
  -webkit-backdrop-filter: blur(12px);
  backdrop-filter: blur(12px);
  transition:
    color var(--dur-base) var(--ease-out),
    border-color var(--dur-base) var(--ease-out),
    background-color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out);
}

.filter-chip.active {
  border-color: transparent;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  box-shadow: 0 10px 24px -14px color-mix(in srgb, var(--accent) 95%, transparent);
}

/* 游戏卡：玻璃砖 + 悬停发光抬升 */
.game-card {
  border: 1px solid var(--glass-line);
  border-radius: 16px;
  background: var(--glass-bg-soft);
  box-shadow: inset 0 1px 0 var(--glass-highlight);
  transition:
    border-color var(--dur-base) var(--ease-out),
    background-color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out),
    transform var(--dur-base) var(--ease-spring);
}

.game-card:hover {
  transform: translateY(-4px);
  border-color: color-mix(in srgb, var(--accent) 44%, transparent);
  background: color-mix(in srgb, var(--surface) 52%, transparent);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 24px 48px -32px rgba(0, 0, 0, 0.85),
    0 0 34px -16px color-mix(in srgb, var(--accent) 60%, transparent);
}

.game-card-icon {
  filter: drop-shadow(0 6px 14px color-mix(in srgb, var(--accent) 32%, transparent));
}

.game-card-title {
  letter-spacing: -0.01em;
}

.game-card-description {
  color: var(--text-3);
}

.game-card-score {
  color: var(--accent2);
}

.control-btn {
  border-radius: 999px;
  border-color: var(--glass-line);
  background: var(--glass-bg-soft);
}

.login-hint,
.modal-content {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg);
  border-radius: 20px;
  box-shadow: 0 40px 80px -50px rgba(0, 0, 0, 0.95);
}

.btn-primary {
  border-radius: 999px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
}

.btn-danger {
  border-radius: 999px;
  background: color-mix(in srgb, var(--state-error) 82%, transparent);
  color: #fff;
}

.lb-card.me {
  border-radius: 10px;
}
</style>
