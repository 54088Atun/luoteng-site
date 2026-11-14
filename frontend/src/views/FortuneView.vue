<template>
  <div class="fortune-page">
    <header class="fortune-head">
      <h1 class="fortune-title">每日一筒</h1>
      <p class="fortune-sub">桌上摸一张牌，看看今天的手气。一日一签，不留库存。</p>
    </header>

    <!-- 毛玻璃主卡 -->
    <section class="fortune-card" :class="{ 'is-done': alreadyToday }">
      <div class="card-halo" aria-hidden="true"></div>

      <Transition name="swap" mode="out-in">
        <!-- 未抽：麻将签卡 -->
        <button
          v-if="!drawn && !drawing"
          key="idle"
          type="button"
          class="sign-tile"
          :disabled="alreadyToday && !drawn"
          aria-label="抽取今日麻将签"
          @click="draw"
        >
          <span class="sign-ghost" aria-hidden="true">🀄</span>
          <span class="sign-hint">轻触抽一筒 · 今日运势</span>
        </button>

        <!-- 洗牌中 -->
        <div v-else-if="drawing" key="drawing" class="drawing-zone" aria-hidden="true">
          <div class="wash-tiles"><i></i><i></i><i></i></div>
          <p class="wash-text">正在洗牌，稍候翻牌…</p>
        </div>

        <!-- 抽签结果 -->
        <div v-else-if="drawn" key="result" class="fortune-result">
          <p class="result-date">今日签 · {{ drawn.date }}</p>
          <div class="result-emoji" aria-hidden="true">{{ drawn.emoji }}</div>
          <span class="lvl" :class="`lvl-${drawn.level}`">{{ drawn.label }}</span>
          <p v-for="(line, i) in drawn.text.split('\n')" :key="i" class="result-line">{{ line }}</p>

          <!-- AI 现写签文时才挂标识：signDone 为真代表这段文本由模型生成 -->
          <AiGeneratedBadge v-if="signDone" variant="block" note="现写" />

          <div class="rewrite-row">
            <button
              v-if="!signWriting && !signDone"
              type="button"
              class="rewrite-btn"
              @click="aiWriteSign"
            >
              <span aria-hidden="true">✨</span> AI 现写今日签文
            </button>
            <span v-else-if="signWriting" class="rewrite-busy" aria-label="AI 写签中">✨ 正在落笔…</span>
            <span v-else class="rewrite-done"><span aria-hidden="true">✨</span> 今日签文已由 AI 现写</span>
          </div>

          <div class="ai-area">
            <Transition name="soft" mode="out-in">
              <button
                v-if="!aiLoading && !aiText && !loginTip"
                key="ai-btn"
                type="button"
                class="ai-btn"
                @click="aiExplain"
              >
                <span aria-hidden="true">✨</span> AI 解签
              </button>

              <!-- 逐字渲染：首字到达后转为正文展示，故 loading 分支加 !aiText 让位 -->
              <div v-else-if="aiLoading && !aiText" key="ai-loading" class="ai-loading" aria-label="AI 解签中">
                <span class="ai-dots" aria-hidden="true"></span>
                <span>解签中…</span>
              </div>

              <div v-else-if="loginTip" key="ai-login" class="login-tip">
                <p class="login-msg">想请 AI 写签解签，需要先登录陆筒账号。</p>
                <button type="button" class="btn-login" @click="openLogin">去登录</button>
              </div>

              <div v-else key="ai-text" class="ai-reading">
                <p class="ai-cap"><span aria-hidden="true">✨</span> AI 解签</p>
                <p class="ai-text">{{ aiText }}</p>
                <AiGeneratedBadge variant="block" note="解读" />
                <!-- P2-2：语音播报解签（浏览器原生 TTS，不支持的环境自动隐藏） -->
                <!-- 逐字渲染中文本不完整，播报按钮等收尾后再出现 -->
                <SpeakButton v-if="!aiLoading" :text="aiText" label="听解签" />
              </div>
            </Transition>
          </div>

          <button v-if="alreadyToday" type="button" class="again-btn" @click="draw">
            今日已抽 · 还想再摸一筒？
          </button>
        </div>
      </Transition>

      <!-- 提示条 -->
      <Transition name="soft">
        <p v-if="tipText" class="card-tip" role="status">{{ tipText }}</p>
      </Transition>
    </section>

    <!-- 历史记录 -->
    <section v-if="history.length" class="history-card">
      <div class="history-head">
        <h2 class="history-title">抽签手记</h2>
        <span class="history-count">近 {{ history.length }} 次 · 只存本地</span>
      </div>
      <ol class="history-list">
        <li v-for="(h, i) in history" :key="`${h.date}-${i}`" class="history-item">
          <span class="history-date">{{ h.date }}</span>
          <span class="lvl mini" :class="`lvl-${h.level}`">{{ h.label }}</span>
          <span class="history-text" :title="h.text.split('\n')[0]">{{ h.text.split('\n')[0] }}</span>
        </li>
      </ol>
    </section>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAi } from '@/composables/useAi'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'
import SpeakButton from '@/components/SpeakButton.vue'

type FortuneLevel = 'mild' | 'medium' | 'hot' | 'extreme'

interface Fortune {
  level: FortuneLevel
  label: string
  emoji: string
  text: string
}

interface FortuneHistoryItem extends Fortune {
  date: string
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function isFortuneLevel(value: unknown): value is FortuneLevel {
  return value === 'mild' || value === 'medium' || value === 'hot' || value === 'extreme'
}

function isFortuneHistoryItem(value: unknown): value is FortuneHistoryItem {
  return isRecord(value) &&
    isFortuneLevel(value.level) &&
    typeof value.label === 'string' &&
    typeof value.emoji === 'string' &&
    typeof value.text === 'string' &&
    typeof value.date === 'string'
}

const fortunes: Fortune[] = [
  { level: 'mild', label: '平胡', emoji: '🀄', text: '今日平平，恰似一手平和，不多不少刚刚好。\n放慢半拍，喝杯热茶，别让小事乱了自己的阵脚。' },
  { level: 'medium', label: '断幺九', emoji: '🀫', text: '今日藏着一点小惊喜，好运正拐着弯朝你来。\n先别急着下结论，等一等，自会有人来送牌。' },
  { level: 'medium', label: '对对胡', emoji: '🀙', text: '今日喜事成双，贵人两面。\n手气正旺时记得见好就收，留三分给明天。' },
  { level: 'hot', label: '混一色', emoji: '🀐', text: '今日风向正朝你，专心做一件事就好。\n牌面越简单越有力，意外的收获已在路上。' },
  { level: 'hot', label: '清一色', emoji: '🀀', text: '今日运势拉满，是敢想敢做的一天。\n喜欢就去试，这一把你胡得到最大的那张。' },
  { level: 'extreme', label: '国士无双', emoji: '🀢', text: '今日大吉，宜放手一搏。\n十三面听，百无禁忌，怎么胡都漂亮。' }
]

const route = useRoute()
const router = useRouter()
const { ask } = useAi()

const history = ref<FortuneHistoryItem[]>([])
const drawn = ref<FortuneHistoryItem | null>(null)      // 今日已抽的签（对象含 date/label/text/emoji/level）
const alreadyToday = ref(false)
const drawing = ref(false)
const tipText = ref('')

const aiText = ref('')
const aiLoading = ref(false)
const loginTip = ref(false)

// AI-03：AI 按日期现写今日签文（仅文本生成）
const signWriting = ref(false)
const signDone = ref(false)

let tipTimer: number | null = null

function localDateStr(): string {
  const d = new Date()
  const pad = (n: number): string => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

function readHistory(): void {
  try {
    const raw: unknown = JSON.parse(localStorage.getItem('fortune_history') || '[]')
    history.value = Array.isArray(raw) ? raw.filter(isFortuneHistoryItem).slice(0, 20) : []
  } catch {
    history.value = []
  }
}

function flashTip(text: string): void {
  tipText.value = text
  if (tipTimer !== null) window.clearTimeout(tipTimer)
  tipTimer = window.setTimeout(() => { tipText.value = '' }, 2800)
}

function draw(): void {
  if (alreadyToday.value) {
    flashTip('今天已经抽过啦，把好运留回牌堆，明天再来一筒。')
    return
  }
  if (drawing.value) return

  drawing.value = true
  tipText.value = ''
  window.setTimeout(() => {
    const f = fortunes[Math.floor(Math.random() * fortunes.length)]
    const date = localDateStr()

    try { localStorage.setItem('fortune_draw_date', date) } catch { /* 隐私模式等场景静默 */ }
    history.value.unshift({ date, ...f })
    if (history.value.length > 20) history.value.length = 20
    try { localStorage.setItem('fortune_history', JSON.stringify(history.value)) } catch { /* 同上 */ }

    drawn.value = history.value[0]
    alreadyToday.value = true
    drawing.value = false
    aiText.value = ''
    loginTip.value = false
    signDone.value = false
    signWriting.value = false
  }, 760)
}

async function aiWriteSign(): Promise<void> {
  const current = drawn.value
  if (signWriting.value || !current) return
  const { label } = current
  const date = current.date || localDateStr()
  signWriting.value = true
  signDone.value = false
  loginTip.value = false
  // P0-17 逐字渲染：先清空静态签文，边收边写；失败则回滚成原文，避免留下半句
  const staticText = current.text
  current.text = ''
  const r = await ask(
    '你是陆筒工作室的AI签文写手：风格温柔治愈、带一点麻将趣味，用中文写两行短签文，第一行点题，第二行给一句行动提醒，两行合计不超过40字；不要引号、不要标题、不要解释、不要落款日期。',
    `今天是${date}，抽中麻将签「${label}」。请结合日期即兴现写今日签文。`,
    {
      scene: 'sign',
      onDelta: (d: unknown): void => {
        if (isRecord(d) && typeof d.text === 'string') current.text += d.text
      }
    }
  )
  signWriting.value = false
  if (r.ok && typeof r.text === 'string') {
    current.text = r.text.replace(/\n{2,}/g, '\n').trim()
    // 同步写回本地手记（今天那条），再次打开页面仍是 AI 签文
    const hit = history.value.find((h) => h.date === date)
    if (hit) {
      hit.text = current.text
      try { localStorage.setItem('fortune_history', JSON.stringify(history.value)) } catch { /* 忽略 */ }
    }
    signDone.value = true
  } else if (r.needLogin) {
    current.text = staticText
    loginTip.value = true
  } else {
    current.text = staticText
    flashTip(r.message || 'AI 走神了，稍后再试')
  }
}

function openLogin(): void {
  void router.push({ query: { ...route.query, action: 'login' } })
}

async function aiExplain(): Promise<void> {
  if (aiLoading.value) return
  aiLoading.value = true
  aiText.value = ''
  const { label, text } = drawn.value || {}
  const r = await ask(
    '你是陆筒工作室的AI签文解读师，文风简短温柔、带麻将趣味，输出不超过80字，直接给结果不要前后缀',
    `今日抽到「${label}」：${text}，帮访客写一句今日锦囊或运势提醒。`,
    {
      scene: 'unlock',
      // P0-17 逐字渲染：首字到达即上屏
      onDelta: (d: unknown): void => {
        if (isRecord(d) && typeof d.text === 'string') aiText.value += d.text
      }
    }
  )
  aiLoading.value = false
  if (r.ok && typeof r.text === 'string') {
    aiText.value = r.text
  } else if (r.needLogin) {
    loginTip.value = true
  } else {
    aiText.value = r.message || 'AI 走神了，稍后再试'
  }
}

onMounted(() => {
  readHistory()
  const today = localDateStr()
  // 兼容旧静态页用 toLocaleDateString('zh-CN') 写入的日期（如 2026/9/5）
  const todayCn = new Date().toLocaleDateString('zh-CN')
  const drawDate = localStorage.getItem('fortune_draw_date')
  const hit = history.value.find((h) => h.date === today || h.date === todayCn)
  const drawnToday = drawDate === today || drawDate === todayCn || !!hit
  if (drawnToday) {
    alreadyToday.value = true
    if (hit) drawn.value = hit
    if (drawDate !== today) {
      // 旧格式或缺失时归一化为本地 yyyy-mm-dd，保证次日起逻辑一致
      try { localStorage.setItem('fortune_draw_date', today) } catch { /* 忽略 */ }
    }
  }
})
</script>

<style scoped>
.fortune-page {
  max-width: 520px;
  width: 100%;
  margin: 0 auto;
  padding: 1.25rem 0 3rem;
}

/* ===== 头部 ===== */
.fortune-head {
  text-align: center;
  margin-bottom: 1.6rem;
}

.fortune-title {
  font-size: 1.9rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  color: var(--text);
}

.fortune-sub {
  margin-top: 0.45rem;
  font-size: 0.9rem;
  color: var(--text-dim);
}

/* ===== 毛玻璃主卡 ===== */
.fortune-card {
  position: relative;
  overflow: hidden;
  text-align: center;
  padding: clamp(2.2rem, 7vw, 3.4rem) clamp(1.4rem, 6vw, 2.6rem);
  background: color-mix(in srgb, var(--surface) 60%, transparent);
  -webkit-backdrop-filter: blur(16px) saturate(150%);
  backdrop-filter: blur(16px) saturate(150%);
  border: 1px solid color-mix(in srgb, var(--accent) 22%, var(--border));
  border-radius: calc(var(--radius) + 10px);
  box-shadow: var(--shadow), 0 0 46px -20px var(--accent-glow);
}

.card-halo {
  position: absolute;
  inset: -30% -20% auto;
  height: 85%;
  pointer-events: none;
  background: radial-gradient(120% 95% at 50% 0%, color-mix(in srgb, var(--accent) 13%, transparent) 0%, transparent 62%);
}

.fortune-card > *:not(.card-halo) {
  position: relative;
}

/* 未抽签时整卡轻提示氛围 */
.fortune-card.is-done {
  border-color: color-mix(in srgb, var(--accent) 34%, var(--border));
}

/* ===== 麻将签卡（可点击） ===== */
.sign-tile {
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 0.9rem;
  width: min(230px, 76%);
  aspect-ratio: 4 / 5;
  margin: 0 auto;
  padding: 1.4rem;
  cursor: pointer;
  user-select: none;
  font-family: inherit;
  color: var(--text);
  background:
    linear-gradient(150deg, color-mix(in srgb, var(--surface-hover) 78%, transparent), color-mix(in srgb, var(--surface) 34%, var(--bg)));
  border: 1px solid color-mix(in srgb, var(--accent) 30%, var(--border));
  border-radius: calc(var(--radius) + 6px);
  box-shadow:
    inset 0 1px 0 color-mix(in srgb, var(--bg) 60%, transparent),
    inset 0 -10px 20px -14px color-mix(in srgb, var(--text) 22%, transparent),
    var(--shadow);
  transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1), border-color 0.32s ease, box-shadow 0.32s ease;
}

@media (hover: hover) {
  .sign-tile:hover {
    border-color: color-mix(in srgb, var(--accent) 58%, var(--border));
    box-shadow:
      inset 0 1px 0 color-mix(in srgb, var(--bg) 60%, transparent),
      0 12px 34px -16px var(--accent-glow),
      var(--shadow);
    transform: translateY(-4px) perspective(420px) rotateX(4deg);
  }

  .sign-tile:hover .sign-ghost {
    transform: scale(1.06);
  }
}

.sign-tile:active {
  transform: translateY(1px) scale(0.97);
}

.sign-ghost {
  font-size: 3.6rem;
  line-height: 1;
  filter: drop-shadow(0 6px 14px color-mix(in srgb, var(--accent) 34%, transparent));
  animation: tile-float 4.6s ease-in-out infinite;
  transition: transform 0.32s ease;
}

.sign-hint {
  font-size: 0.86rem;
  letter-spacing: 0.08em;
  color: var(--text-dim);
}

@keyframes tile-float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-5px); }
}

/* ===== 洗牌动画 ===== */
.drawing-zone {
  display: grid;
  justify-items: center;
  gap: 1.1rem;
  padding: 1.2rem 0 0.4rem;
}

.wash-tiles {
  display: flex;
  gap: 0.7rem;
}

.wash-tiles i {
  width: 46px;
  aspect-ratio: 4 / 5;
  display: block;
  border-radius: calc(var(--radius) - 2px);
  background: linear-gradient(150deg, var(--surface-hover), color-mix(in srgb, var(--surface) 40%, var(--bg)));
  border: 1px solid color-mix(in srgb, var(--accent) 26%, var(--border));
  animation: wash-wobble 0.9s ease-in-out infinite;
}

.wash-tiles i:nth-child(2) { animation-delay: 0.15s; }
.wash-tiles i:nth-child(3) { animation-delay: 0.3s; }

@keyframes wash-wobble {
  0%, 100% { transform: translateY(0) rotate(0deg); opacity: 0.7; }
  50% { transform: translateY(-10px) rotate(4deg); opacity: 1; }
}

.wash-text {
  font-size: 0.86rem;
  color: var(--text-dim);
}

/* ===== 抽签结果 ===== */
.fortune-result {
  display: flex;
  flex-direction: column;
  align-items: center;
}

.result-date {
  font-size: 0.76rem;
  letter-spacing: 0.12em;
  color: var(--text-dim);
  text-transform: uppercase;
  margin-bottom: 1rem;
}

.result-emoji {
  display: grid;
  place-items: center;
  width: 92px;
  height: 92px;
  margin-bottom: 1rem;
  font-size: 2.9rem;
  line-height: 1;
  border-radius: 50%;
  background: radial-gradient(80% 80% at 50% 34%, color-mix(in srgb, var(--accent) 18%, transparent), transparent 72%);
  border: 1px solid color-mix(in srgb, var(--accent) 26%, transparent);
  box-shadow: inset 0 0 22px -8px color-mix(in srgb, var(--accent) 40%, transparent);
}

/* ===== level 徽章（金/青低透明度语义色，随明暗经 color-mix 自适应） ===== */
.lvl {
  display: inline-flex;
  align-items: center;
  padding: 0.2em 0.9em;
  border-radius: 999px;
  font-size: 0.84rem;
  font-weight: 600;
  letter-spacing: 0.12em;
  background: var(--lvl-bg);
  color: var(--lvl-fg);
  border: 1px solid var(--lvl-line);
}

.lvl-mild {
  --lvl-bg: rgba(201, 169, 110, 0.15);
  --lvl-line: rgba(201, 169, 110, 0.42);
  --lvl-fg: color-mix(in srgb, #c2a06a 72%, var(--text));
}

.lvl-medium {
  --lvl-bg: rgba(222, 178, 94, 0.17);
  --lvl-line: rgba(222, 178, 94, 0.48);
  --lvl-fg: color-mix(in srgb, #d9b26b 76%, var(--text));
}

.lvl-hot {
  --lvl-bg: rgba(140, 180, 197, 0.16);
  --lvl-line: rgba(140, 180, 197, 0.5);
  --lvl-fg: color-mix(in srgb, #86b6c9 74%, var(--text));
}

.lvl-extreme {
  --lvl-bg: rgba(236, 197, 120, 0.2);
  --lvl-line: rgba(236, 197, 120, 0.55);
  --lvl-fg: color-mix(in srgb, #e8c97e 80%, var(--text));
  box-shadow: 0 0 16px -8px rgba(236, 197, 120, 0.75);
}

.result-line {
  margin-top: 1rem;
  max-width: 34em;
  font-size: 1.02rem;
  line-height: 1.9;
  color: var(--text);
}

/* ===== AI 现写今日签文 ===== */
.rewrite-row {
  margin-top: 1rem;
  min-height: 1.9rem;
}

.rewrite-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35em;
  padding: 0.42em 1.1em;
  font-size: 0.82rem;
  font-weight: 600;
  font-family: inherit;
  color: var(--accent);
  cursor: pointer;
  background: var(--accent-glow);
  border: 1px dashed color-mix(in srgb, var(--accent) 50%, var(--border));
  border-radius: 999px;
  transition: color 0.25s ease, background 0.25s ease, box-shadow 0.25s ease, transform 0.25s ease;
}

@media (hover: hover) {
  .rewrite-btn:hover {
    color: var(--accent-ink);
    background: var(--accent);
    box-shadow: 0 8px 22px -10px var(--accent-glow);
    transform: translateY(-1px);
  }
}

.rewrite-btn:active {
  transform: translateY(0) scale(0.97);
}

.rewrite-busy,
.rewrite-done {
  display: inline-flex;
  align-items: center;
  gap: 0.35em;
  font-size: 0.8rem;
  color: var(--text-dim);
}

.rewrite-done {
  color: color-mix(in srgb, var(--accent2) 86%, var(--text));
}

/* ===== AI 解签 ===== */
.ai-area {
  width: 100%;
  margin-top: 1.6rem;
}

.ai-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.4em;
  padding: 0.6em 1.5em;
  font-size: 0.9rem;
  font-weight: 600;
  font-family: inherit;
  cursor: pointer;
  color: var(--text);
  background: color-mix(in srgb, var(--accent) 9%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 46%, var(--border));
  border-radius: 999px;
  transition: background 0.3s ease, color 0.3s ease, box-shadow 0.3s ease, transform 0.3s ease;
}

@media (hover: hover) {
  .ai-btn:hover {
    color: var(--accent-ink);
    background: var(--accent);
    box-shadow: 0 8px 24px -10px var(--accent-glow);
    transform: translateY(-1px);
  }
}

.ai-btn:active {
  transform: translateY(0) scale(0.97);
}

.ai-loading {
  display: inline-flex;
  align-items: center;
  gap: 0.6em;
  padding: 0.6em 1.4em;
  font-size: 0.9rem;
  color: var(--text-dim);
}

.ai-dots {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--accent);
  box-shadow: 16px 0 0 color-mix(in srgb, var(--accent) 55%, transparent), 32px 0 0 color-mix(in srgb, var(--accent) 25%, transparent);
  animation: dots-hop 1.1s ease-in-out infinite;
}

@keyframes dots-hop {
  0%, 100% { transform: translateY(0); opacity: 0.8; }
  45% { transform: translateY(-4px); opacity: 1; }
}

.login-tip {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 0.75rem;
  padding: 0.8rem 1rem;
  background: color-mix(in srgb, var(--accent) 8%, transparent);
  border: 1px dashed color-mix(in srgb, var(--accent) 40%, var(--border));
  border-radius: var(--radius);
}

.login-msg {
  font-size: 0.86rem;
  color: var(--text-dim);
}

.btn-login {
  padding: 0.38em 1.1em;
  font-size: 0.84rem;
  font-weight: 600;
  font-family: inherit;
  cursor: pointer;
  color: var(--accent-ink);
  background: var(--accent);
  border: none;
  border-radius: 999px;
  transition: filter 0.25s ease, box-shadow 0.25s ease;
}

@media (hover: hover) {
  .btn-login:hover {
    filter: brightness(1.08);
    box-shadow: 0 6px 18px -8px var(--accent-glow);
  }
}

.ai-reading {
  text-align: left;
  padding: 0.9rem 1.1rem;
  background: color-mix(in srgb, var(--accent) 6%, transparent);
  border-left: 3px solid color-mix(in srgb, var(--accent) 70%, var(--border));
  border-radius: 0 var(--radius) var(--radius) 0;
}

.ai-cap {
  font-size: 0.76rem;
  letter-spacing: 0.14em;
  color: var(--accent2);
  margin-bottom: 0.45rem;
}

.ai-text {
  font-size: 0.92rem;
  line-height: 1.95;
  color: var(--text);
  white-space: pre-line;
}

/* 再次抽取的克制提醒 */
.again-btn {
  margin-top: 1.4rem;
  padding: 0.2rem 0.4rem;
  font-size: 0.76rem;
  font-family: inherit;
  color: var(--text-dim);
  background: none;
  border: none;
  border-bottom: 1px dashed color-mix(in srgb, var(--border) 88%, var(--text-dim));
  cursor: pointer;
  transition: color 0.25s ease;
}

@media (hover: hover) {
  .again-btn:hover {
    color: var(--accent);
    border-bottom-color: var(--accent);
  }
}

/* ===== 提示条 ===== */
.card-tip {
  margin-top: 1.1rem;
  display: inline-block;
  padding: 0.5em 1.1em;
  font-size: 0.84rem;
  color: color-mix(in srgb, var(--accent2) 84%, var(--text));
  background: color-mix(in srgb, var(--accent) 8%, transparent);
  border-radius: 999px;
}

/* ===== 抽签手记 ===== */
.history-card {
  margin-top: 1.4rem;
  padding: 1.3rem 1.4rem 1rem;
  background: color-mix(in srgb, var(--surface) 55%, transparent);
  -webkit-backdrop-filter: blur(14px) saturate(140%);
  backdrop-filter: blur(14px) saturate(140%);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: calc(var(--radius) + 6px);
  box-shadow: var(--shadow);
}

.history-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 0.85rem;
}

.history-title {
  font-size: 1rem;
  font-weight: 700;
  letter-spacing: 0.1em;
  color: var(--text);
}

.history-count {
  font-size: 0.72rem;
  color: var(--text-dim);
}

.history-list {
  list-style: none;
}

.history-item {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  padding: 0.52rem 0.1rem;
  font-size: 0.85rem;
  border-bottom: 1px solid color-mix(in srgb, var(--border) 72%, transparent);
}

.history-item:last-child {
  border-bottom: none;
}

.history-date {
  flex: none;
  font-size: 0.76rem;
  font-variant-numeric: tabular-nums;
  color: var(--text-dim);
  min-width: 5.6em;
}

.lvl.mini {
  flex: none;
  font-size: 0.68rem;
  padding: 0.12em 0.6em;
  letter-spacing: 0.08em;
}

.history-text {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--text-dim);
}

/* ===== 过渡 ===== */
.swap-enter-active {
  transition: opacity 0.42s cubic-bezier(0.22, 1, 0.36, 1), transform 0.42s cubic-bezier(0.22, 1, 0.36, 1);
}

.swap-leave-active {
  transition: opacity 0.16s ease;
}

.swap-enter-from {
  opacity: 0;
  transform: translateY(14px) scale(0.97);
}

.swap-leave-to {
  opacity: 0;
}

.soft-enter-active,
.soft-leave-active {
  transition: opacity 0.32s ease, transform 0.32s ease;
}

.soft-enter-from,
.soft-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

/* ===== 响应式 ===== */
@media (max-width: 480px) {
  .fortune-page {
    padding: 0.5rem 0 2.25rem;
  }

  .fortune-title {
    font-size: 1.6rem;
  }

  .sign-ghost {
    font-size: 3rem;
  }

  .result-emoji {
    width: 78px;
    height: 78px;
    font-size: 2.4rem;
  }

  .result-line {
    font-size: 0.95rem;
    line-height: 1.85;
  }

  .history-card {
    padding: 1.1rem 1rem 0.85rem;
  }

  .history-item {
    flex-wrap: wrap;
    row-gap: 0.1rem;
  }

  .history-text {
    flex-basis: 100%;
    margin-left: 0;
  }
}

/* ===== 减弱动效偏好 ===== */
@media (prefers-reduced-motion: reduce) {
  .sign-ghost,
  .wash-tiles i,
  .ai-dots {
    animation: none !important;
  }

  .sign-tile,
  .sign-tile:hover,
  .ai-btn,
  .ai-btn:hover,
  .btn-login {
    transform: none;
    transition: none;
  }

  .swap-enter-active,
  .soft-enter-active {
    transition: opacity 0.18s ease;
  }

  .swap-enter-from {
    transform: none;
  }
}
</style>
