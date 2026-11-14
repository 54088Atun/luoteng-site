<template>
  <div class="count-page">
    <h1 class="section-title">摸牌倒计时</h1>
    <p class="page-sub">到点开牌，别让麻友三缺一久等。</p>

    <!-- 毛玻璃主卡 -->
    <section class="count-card" aria-label="牌局开始倒计时">
      <p class="clock-label">{{ statusText }}</p>

      <div
        class="count-display"
        :class="{ 'is-done': isDone, 'is-empty': !hasTarget }"
      >{{ displayText }}</div>

      <!-- 倒计时下方的麻将谐音梗轮播 -->
      <transition name="joke">
        <p :key="joke" class="joke-line" :class="{ hint: !hasTarget }">{{ joke }}</p>
      </transition>

      <!-- 控制区 -->
      <div class="controls">
        <input
          v-model="draft"
          type="datetime-local"
          class="target-input"
          aria-label="选择开牌时刻"
        />
        <button class="btn btn-primary" :disabled="!draft" @click="applyDraft">设置</button>
        <button class="btn btn-ghost" @click="resetTarget">重置</button>
      </div>

      <!-- 快捷预设 -->
      <div class="presets" aria-label="快捷预设时长">
        <button
          v-for="p in PRESETS"
          :key="p.minutes"
          class="preset-btn"
          :class="{ active: activeMinutes === p.minutes }"
          @click="quickSet(p.minutes)"
        >{{ p.label }}</button>
      </div>

      <!-- AI 提醒签 -->
      <div class="ai-zone">
        <button class="ai-btn" :disabled="aiBusy" @click="askBless">
          <span class="ai-spark" aria-hidden="true">✨</span>
          {{ aiBusy ? '签文正在路上…' : '求个提醒签' }}
        </button>
        <template v-if="aiText">
          <p class="ai-bless">{{ aiText }}</p>
          <AiGeneratedBadge variant="block" note="提醒签" />
        </template>
        <p v-else-if="aiNeedLogin" class="ai-notice">登录后就能求一张 AI 提醒签。</p>
        <button v-if="aiNeedLogin" class="ai-login-btn" @click="goLogin">去登录</button>
        <p v-else-if="aiNotice" class="ai-notice">{{ aiNotice }}</p>
      </div>
    </section>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAi } from '@/composables/useAi'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'

const STORAGE_KEY = 'stomach_clock_target' // 沿用旧版页面 key,兼容历史数据

const PRESETS = [
  { minutes: 30, label: '30分钟' },
  { minutes: 60, label: '1小时' },
  { minutes: 180, label: '3小时' },
  { minutes: 480, label: '8小时' }
]

// 麻将谐音梗:开牌前轮播的小乐子
const JOKES = [
  '心里早“胡”了千百回，就等上桌真胡一把。',
  '“碰”到你这位麻友，这局运气先拉满。',
  '好运气正在“發”功，牌桌就差你归位。',
  '人还没到，耳朵先“听”见了洗牌声。',
  '万事俱备只欠“東”风，三缺一就等你了。',
  '先在心里“摸”个八万，再在桌上摸清一色。',
  '“吃”点好的再来，赢得更从容。',
  '手气这东西，等的人多了自然就“胡”。'
]
const IDLE_JOKE = '定好开牌时刻，这里会轮播一句麻将谐音梗。'

const route = useRoute()
const router = useRouter()
const { ask } = useAi()

const now = ref<number>(Date.now())
const targetIso = ref<string>('') // 空串 = 未设置;存 ISO(兼容旧数据)
const draft = ref<string>('') // datetime-local 输入框值(本地时间字符串)
const activeMinutes = ref<number | null>(null)
const joke = ref<string>(IDLE_JOKE)

const aiBusy = ref<boolean>(false)
const aiText = ref<string>('')
const aiNotice = ref<string>('')
const aiNeedLogin = ref<boolean>(false)

let tickTimer: number | null = null
let jokeTimer: number | null = null

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

/* ---------- 派生状态 ---------- */
const hasTarget = computed<boolean>(() => !!targetIso.value)
const targetTime = computed<number>(() => (hasTarget.value ? new Date(targetIso.value).getTime() : 0))
const isDone = computed<boolean>(() => hasTarget.value && targetTime.value - now.value <= 0)
const countingActive = computed<boolean>(() => hasTarget.value && !isDone.value)

const statusText = computed<string>(() => {
  if (!hasTarget.value) return '先选个开牌时刻吧'
  if (isDone.value) return '牌局开始！'
  return '距离牌局开始还有'
})

const displayText = computed<string>(() => {
  if (!hasTarget.value) return '--:--:--'
  const diff = targetTime.value - now.value
  if (diff <= 0) return '胡了！'
  const h = Math.floor(diff / 3600000)
  const m = Math.floor((diff % 3600000) / 60000)
  const s = Math.floor((diff % 60000) / 1000)
  const pad = (n: number): string => String(n).padStart(2, '0')
  return `${pad(h)}:${pad(m)}:${pad(s)}`
})

/* ---------- 时刻读写 ---------- */
function toLocalInputValue(date: Date): string {
  const pad = (n: number): string => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}` +
    `T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

function saveTarget(iso: string): void {
  targetIso.value = iso
  try {
    localStorage.setItem(STORAGE_KEY, iso)
  } catch {
    /* 隐私模式等场景下静默降级 */
  }
}

function loadTarget(): void {
  let raw: string | null = null
  try {
    raw = localStorage.getItem(STORAGE_KEY)
  } catch {
    raw = null
  }
  if (!raw) return
  const t = new Date(raw).getTime()
  if (Number.isNaN(t)) {
    try {
      localStorage.removeItem(STORAGE_KEY)
    } catch {
      /* ignore */
    }
    return
  }
  targetIso.value = raw
  draft.value = toLocalInputValue(new Date(t))
  // 若目标恰为某档预设时长,恢复对应高亮
  const diffMin = Math.round((t - Date.now()) / 60000)
  const hit = PRESETS.find((p) => Math.abs(diffMin - p.minutes) <= 3)
  activeMinutes.value = hit ? hit.minutes : null
}

function rollJoke(): void {
  joke.value = JOKES[Math.floor(Math.random() * JOKES.length)]
}

/* ---------- 控制操作 ---------- */
function applyDraft(): void {
  const val = (draft.value || '').trim()
  if (!val) return
  const d = new Date(val)
  if (Number.isNaN(d.getTime())) return
  saveTarget(d.toISOString())
  draft.value = toLocalInputValue(d)
  activeMinutes.value = null
  rollJoke()
}

function quickSet(minutes: number): void {
  const d = new Date(Date.now() + minutes * 60000)
  saveTarget(d.toISOString())
  draft.value = toLocalInputValue(d)
  activeMinutes.value = minutes
  rollJoke()
}

function resetTarget(): void {
  try {
    localStorage.removeItem(STORAGE_KEY)
  } catch {
    /* ignore */
  }
  targetIso.value = ''
  draft.value = ''
  activeMinutes.value = null
  joke.value = IDLE_JOKE
  clearAiResult()
}

/* ---------- AI 提醒签 ---------- */
function clearAiResult(): void {
  aiText.value = ''
  aiNotice.value = ''
  aiNeedLogin.value = false
}

async function askBless(): Promise<void> {
  if (aiBusy.value) return
  aiBusy.value = true
  clearAiResult()

  let scene: string
  if (!hasTarget.value || isDone.value) {
    scene = '已经可以开局了'
  } else {
    const minutes = Math.max(1, Math.ceil((targetTime.value - Date.now()) / 60000))
    scene = `离牌局开始还有约${minutes}分钟`
  }

  const res = await ask(
    '你是麻将局老友，40字内自然俏皮一句话',
    `${scene}，给玩家一句开牌前的提醒/祝福`,
    {
      scene: 'countdown',
      // P0-17 逐字渲染：正文块由 aiText 驱动，首字到达即上屏
      onDelta: (d: unknown): void => {
        if (isRecord(d) && typeof d.text === 'string') aiText.value += d.text
      }
    }
  )
  aiBusy.value = false

  if (res.ok) {
    aiText.value = res.text ?? ''
  } else if (res.needLogin) {
    aiNotice.value = res.message || '请先登录后再使用 AI 能力'
    aiNeedLogin.value = true
  } else {
    aiNotice.value = res.message || 'AI 暂时走神了，稍后再来一颗。'
  }
}

function goLogin(): void {
  router.push({ query: { ...route.query, action: 'login' } })
}

/* ---------- 生命周期 ---------- */
function onStorage(e: StorageEvent): void {
  if (e.key !== STORAGE_KEY) return
  loadTarget()
}

function toggleJokeTimer(on: boolean): void {
  if (jokeTimer) {
    clearInterval(jokeTimer)
    jokeTimer = null
  }
  if (on) {
    rollJoke()
    jokeTimer = window.setInterval(rollJoke, 7000)
  }
}

watch(countingActive, (on) => toggleJokeTimer(on))

watch(isDone, (done) => {
  if (done) activeMinutes.value = null
})

onMounted(() => {
  now.value = Date.now()
  loadTarget()
  tickTimer = window.setInterval(() => {
    now.value = Date.now()
  }, 1000)
  if (countingActive.value) toggleJokeTimer(true)
  window.addEventListener('storage', onStorage)
})

onUnmounted(() => {
  if (tickTimer) window.clearInterval(tickTimer)
  if (jokeTimer) window.clearInterval(jokeTimer)
  window.removeEventListener('storage', onStorage)
})
</script>

<style scoped>
.count-page {
  padding-bottom: 1rem;
}

.page-sub {
  text-align: center;
  color: var(--text-dim);
  font-size: 0.92rem;
  margin: -1.2rem 0 1.75rem;
}

/* === 毛玻璃主卡 === */
.count-card {
  max-width: 520px;
  margin: 0 auto;
  padding: 2.6rem 1.9rem 1.7rem;
  text-align: center;
  background: color-mix(in srgb, var(--surface) 56%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 16%, var(--border));
  border-radius: calc(var(--radius) + 6px);
  box-shadow: var(--shadow), 0 0 0 1px rgba(255, 255, 255, 0.04) inset;
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

.clock-label {
  font-size: 0.95rem;
  color: var(--text-dim);
  margin-bottom: 0.9rem;
  letter-spacing: 0.08em;
}

.count-display {
  min-height: 1.15em;
  font-size: clamp(3rem, 12.5vw, 5rem);
  font-weight: 800;
  line-height: 1.12;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.04em;
  color: var(--accent);
  text-shadow: 0 0 26px var(--accent-glow), 0 0 64px var(--accent-glow);
  transition: color 0.3s ease, text-shadow 0.3s ease;
}

.count-display.is-empty {
  color: var(--text-dim);
  text-shadow: none;
  font-weight: 600;
}

/* 归零后:主文字轻微 pulse */
.count-display.is-done {
  color: var(--accent);
  text-shadow: 0 0 18px var(--accent-glow), 0 0 52px var(--accent-glow);
  animation: countPulse 2.2s ease-in-out infinite;
}

@keyframes countPulse {
  0%,
  100% {
    transform: scale(1);
    opacity: 1;
  }
  50% {
    transform: scale(1.045);
    opacity: 0.82;
  }
}

/* === 谐音梗轮播 === */
.joke-line {
  margin: 1.35rem auto 1.6rem;
  max-width: 92%;
  font-size: 0.88rem;
  color: var(--text-dim);
  line-height: 1.7;
  min-height: 1.5em;
}

.joke-line.hint {
  color: color-mix(in srgb, var(--text-dim) 72%, var(--border));
}

.joke-enter-active,
.joke-leave-active {
  transition: opacity 0.45s ease, transform 0.45s ease;
}

.joke-enter-from {
  opacity: 0;
  transform: translateY(4px);
}

.joke-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

/* === 控制区 === */
.controls {
  display: flex;
  gap: 0.6rem;
  justify-content: center;
  align-items: center;
  flex-wrap: wrap;
}

.target-input {
  flex: 1;
  min-width: 0;
  max-width: 210px;
  padding: 0.55rem 0.7rem;
  border-radius: 10px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  font: inherit;
  font-size: 0.9rem;
  color-scheme: light;
  outline: none;
  transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
}

.target-input::-webkit-calendar-picker-indicator {
  cursor: pointer;
  opacity: 0.75;
}

.target-input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 3px var(--accent-glow);
}

/* 跟随站点明暗主题,原生控件配色同步 */
:global(html[data-theme='dark']) .target-input {
  color-scheme: dark;
}

.btn {
  padding: 0.55rem 1.25rem;
  border-radius: 10px;
  border: 1px solid transparent;
  font: inherit;
  font-size: 0.9rem;
  cursor: pointer;
  white-space: nowrap;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease,
    box-shadow 0.2s ease, transform 0.2s ease;
}

.btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.btn-primary {
  background: var(--accent);
  color: var(--accent-ink);
  font-weight: 700;
}

.btn-primary:hover:not(:disabled) {
  box-shadow: 0 0 16px var(--accent-glow);
  transform: translateY(-1px);
}

.btn-ghost {
  border-color: var(--border);
  background: transparent;
  color: var(--text);
}

.btn-ghost:hover {
  border-color: var(--accent);
  color: var(--accent);
}

/* === 快捷预设 === */
.presets {
  display: flex;
  justify-content: center;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 1rem;
}

.preset-btn {
  padding: 0.42rem 1rem;
  border-radius: 999px;
  font-size: 0.82rem;
  border: 1px solid var(--border);
  background: transparent;
  color: var(--text-dim);
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease,
    box-shadow 0.2s ease;
}

.preset-btn:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.preset-btn.active {
  background: var(--accent);
  border-color: transparent;
  color: var(--accent-ink);
  font-weight: 700;
  box-shadow: 0 0 14px var(--accent-glow);
}

/* === AI 提醒签(卡底) === */
.ai-zone {
  margin-top: 1.6rem;
  padding-top: 1.15rem;
  border-top: 1px dashed color-mix(in srgb, var(--border) 88%, transparent);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
}

.ai-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.45rem 1.1rem;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--accent) 38%, var(--border));
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  color: var(--text);
  font: inherit;
  font-size: 0.85rem;
  cursor: pointer;
  transition: border-color 0.2s ease, box-shadow 0.2s ease, color 0.2s ease,
    transform 0.2s ease;
}

.ai-btn:hover:not(:disabled) {
  border-color: var(--accent);
  color: var(--accent);
  box-shadow: 0 0 14px var(--accent-glow);
  transform: translateY(-1px);
}

.ai-btn:disabled {
  opacity: 0.6;
  cursor: wait;
}

.ai-spark {
  font-size: 0.95rem;
  line-height: 1;
}

.ai-bless {
  font-size: 0.85rem;
  line-height: 1.7;
  color: var(--accent2);
  max-width: 90%;
  margin: 0.1rem 0 0.15rem;
  animation: aiIn 0.45s ease both;
}

@keyframes aiIn {
  from {
    opacity: 0;
    transform: translateY(3px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.ai-notice {
  font-size: 0.82rem;
  color: var(--text-dim);
  margin: 0;
}

.ai-login-btn {
  padding: 0.4rem 1.05rem;
  border-radius: 999px;
  border: none;
  background: var(--accent);
  color: var(--accent-ink);
  font: inherit;
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer;
  transition: box-shadow 0.2s ease, transform 0.2s ease;
}

.ai-login-btn:hover {
  box-shadow: 0 0 14px var(--accent-glow);
  transform: translateY(-1px);
}

/* === 移动端 === */
@media (max-width: 520px) {
  .count-card {
    padding: 2rem 1.1rem 1.4rem;
  }

  .count-display {
    font-size: clamp(2.6rem, 15vw, 3.4rem);
  }

  .controls {
    gap: 0.5rem;
  }

  .target-input {
    max-width: 100%;
    flex-basis: 100%;
    order: 0;
  }

  .target-input + .btn {
    order: 1;
  }

  .btn-ghost {
    order: 1;
  }
}

/* === 减少动效偏好 === */
@media (prefers-reduced-motion: reduce) {
  .count-display.is-done {
    animation: none;
  }

  .ai-bless {
    animation: none;
  }

  .joke-enter-active,
  .joke-leave-active {
    transition: none;
  }

  .btn,
  .preset-btn,
  .ai-btn,
  .target-input {
    transition: none;
  }
}
</style>
