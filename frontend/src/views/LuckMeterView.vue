<template>
  <div class="luck-meter">
    <h1 class="section-title">牌运测试</h1>
    <p class="meter-tip">
      五道牌桌情境题，测出你的今日牌运；测完还有 AI 牌运师送上暖心点评。
    </p>

    <div class="meter-wrap">
      <div class="meter-deco" aria-hidden="true"></div>

      <transition name="stage" mode="out-in">
        <!-- 答题阶段 -->
        <section v-if="!finished" key="quiz" class="meter-stage">
          <transition name="q" mode="out-in">
            <article :key="currentIdx" class="question-card glass">
              <div class="question-top">
                <span class="q-count">第 {{ currentNo }} / {{ questions.length }} 题</span>
              </div>
              <h2 class="question-text">{{ currentQuestion.q }}</h2>
              <div class="options" :class="{ locked }" role="group" :aria-label="currentQuestion.q">
                <button
                  v-for="(opt, i) in currentQuestion.opts"
                  :key="i"
                  type="button"
                  class="option"
                  :class="{ selected: selectedIdx === i }"
                  :disabled="locked"
                  @click="choose(i)"
                >
                  <span class="option-mark">{{ optionLetters[i] }}</span>
                  <span class="option-label">{{ opt }}</span>
                </button>
              </div>
            </article>
          </transition>
        </section>

        <!-- 结果阶段 -->
        <section v-else key="result" class="meter-stage result-stage">
          <article class="result-card glass">
            <div class="result-emoji" aria-hidden="true">{{ currentResult.emoji }}</div>
            <span class="result-name">{{ currentResult.name }}</span>
            <p class="result-desc">{{ currentResult.desc }}</p>

            <div class="result-score">
              <span class="score-label">牌运指数</span>
              <strong class="score-num">{{ totalScore }}</strong>
              <span class="score-total">/ {{ maxScore }}</span>
            </div>

            <div
              class="meter-bar"
              role="img"
              :aria-label="`牌运指数 ${totalScore}/${maxScore}，运势条 ${barPct}%`"
            >
              <div class="result-fill" :style="{ '--pct': barPct + '%' }"></div>
            </div>

            <button type="button" class="btn-retry" @click="restart">再测一次</button>
          </article>

          <!-- AI 运势点评 -->
          <article class="ai-card glass" aria-live="polite">
            <h3 class="ai-title">
              <span class="ai-sparkle" aria-hidden="true">✨</span>
              AI 运势点评
            </h3>

            <!-- 逐字渲染：首字到达后转正文展示，故 loading 分支加 !aiText 让位 -->
            <div v-if="aiLoading && !aiText" class="ai-loading" role="status">
              <span class="ai-dot" aria-hidden="true"></span>
              <span class="ai-dot" aria-hidden="true"></span>
              <span class="ai-dot" aria-hidden="true"></span>
              点评中…
            </div>

            <template v-else-if="aiText">
              <p class="ai-text">{{ aiText }}</p>
              <AiGeneratedBadge variant="block" note="点评" />
            </template>

            <template v-else-if="aiNeedLogin">
              <p class="ai-note">AI 牌运师要登录才肯开口，去登录一下就能解锁点评 ✨</p>
              <button type="button" class="ai-btn primary" @click="goLogin">去登录</button>
            </template>

            <template v-else-if="aiError">
              <p class="ai-note error">{{ aiError }}</p>
              <button type="button" class="ai-btn" @click="askAi">再试一次</button>
            </template>

            <div v-else class="ai-idle">
              <p class="ai-note">让幽默又温柔的 AI 牌运师，结合麻将给你写一句鼓励。</p>
              <button type="button" class="ai-btn primary" @click="askAi">
                <span class="ai-sparkle" aria-hidden="true">✨</span>
                生成我的运势点评
              </button>
            </div>
          </article>
        </section>
      </transition>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAi } from '@/composables/useAi'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'

interface Question {
  q: string
  opts: string[]
  scores: number[]
}

interface LuckResult {
  max: number
  name: string
  emoji: string
  pct: number
  desc: string
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

const route = useRoute()
const router = useRouter()
const { ask } = useAi()

const optionLetters = ['A', 'B', 'C', 'D']

// 沿用旧题库：5 道麻将情境题，每题 4 选项，得分 0-3
const questions: Question[] = [
  { q: '起手牌很差你会？', opts: ['直接弃胡防守', '看看能不能做七对', '坚持做清一色', '相信自己能逆天改命'], scores: [0, 1, 2, 3] },
  { q: '对家一直碰你的牌你？', opts: ['无所谓，让他碰', '稍微有点不爽', '开始盯他的牌', '心态炸了，乱打'], scores: [0, 1, 2, 3] },
  { q: '上家打出生张你会？', opts: ['谨慎，不碰', '碰了再说', '果断吃进做大牌', '杠！杠上开花'], scores: [0, 1, 2, 3] },
  { q: '听牌时三家都在防守你？', opts: ['改听，灵活应变', '坚持原听牌', '故意放炮引诱', '立直硬刚到底'], scores: [0, 1, 2, 3] },
  { q: '最后一局落后很多你？', opts: ['放平心态随便打', '争取小胡回点血', '搏一把大牌翻盘', '自摸十三幺逆转'], scores: [0, 1, 2, 3] }
]

// 五档结果：0-3 / 4-7 / 8-10 / 11-13 / 14-15（pct 为档位进度条宽度）
const results: LuckResult[] = [
  { max: 3, name: '霉运', emoji: '🀫', pct: 15, desc: '今天牌运不太好，建议少打多观察。放平心态，好运总会来的。' },
  { max: 7, name: '平运', emoji: '🀄', pct: 40, desc: '平平淡淡才是真。今天适合小打小闹，不求大牌只求不点炮。' },
  { max: 10, name: '小吉', emoji: '🀙', pct: 65, desc: '牌运上升中！今天有不错的胡牌机会，保持冷静不要贪心。' },
  { max: 13, name: '中吉', emoji: '🀀', pct: 85, desc: '运势正旺！自摸连连，三家点炮。今天你就是牌桌上的王者。' },
  { max: 15, name: '大吉', emoji: '🀢', pct: 100, desc: '国士无双，牌神附体！你今天摸什么来什么，三家都怕你。去牌局吧！' }
]

const currentIdx = ref(0)
const totalScore = ref(0)
const selectedIdx = ref<number | null>(null)
const locked = ref(false)

// AI 点评状态
const aiLoading = ref(false)
const aiText = ref('')
const aiError = ref('')
const aiNeedLogin = ref(false)

const reduceMotion: boolean =
  typeof window !== 'undefined' &&
  typeof window.matchMedia === 'function' &&
  window.matchMedia('(prefers-reduced-motion: reduce)').matches

let stepTimer: number | null = null

const maxScore = computed<number>(() => questions.length * 3) // 15
const finished = computed<boolean>(() => currentIdx.value >= questions.length)
const currentNo = computed<number>(() => Math.min(currentIdx.value + 1, questions.length))
const currentQuestion = computed<Question>(() => questions[Math.min(currentIdx.value, questions.length - 1)])
const currentResult = computed<LuckResult>(() => results.find((r) => totalScore.value <= r.max) || results[results.length - 1])
const barPct = computed<number>(() => currentResult.value.pct)

function choose(i: number): void {
  if (locked.value || finished.value) return
  selectedIdx.value = i
  totalScore.value += currentQuestion.value.scores[i]
  locked.value = true
  // 稍作停顿展示选中态，随后自动进入下一题
  stepTimer = window.setTimeout(advance, reduceMotion ? 0 : 320)
}

function advance(): void {
  stepTimer = null
  currentIdx.value += 1
  locked.value = false
  selectedIdx.value = null
}

function restart(): void {
  if (stepTimer !== null) {
    window.clearTimeout(stepTimer)
    stepTimer = null
  }
  currentIdx.value = 0
  totalScore.value = 0
  selectedIdx.value = null
  locked.value = false
  aiLoading.value = false
  aiText.value = ''
  aiError.value = ''
  aiNeedLogin.value = false
}

async function askAi(): Promise<void> {
  if (aiLoading.value) return
  aiText.value = ''
  aiError.value = ''
  aiNeedLogin.value = false
  aiLoading.value = true

  const res = await ask(
    '你是幽默又温柔的AI牌运师，80字内，直接输出点评',
    `我的牌运得分是 ${totalScore.value}/15，档位「${currentResult.value.name}」。结合麻将趣味写一句鼓励`,
    {
      scene: 'luck',
      // P0-17 逐字渲染：首字到达即上屏
      onDelta: (d: unknown): void => {
        if (isRecord(d) && typeof d.text === 'string') aiText.value += d.text
      }
    }
  )

  aiLoading.value = false
  if (res.ok && typeof res.text === 'string' && res.text) {
    aiText.value = res.text
  } else if (res.needLogin) {
    aiNeedLogin.value = true
  } else {
    aiError.value = res.message || 'AI 牌运师刚好在洗牌，稍后再试一次吧'
  }
}

function goLogin(): void {
  void router.push({ query: { ...route.query, action: 'login' } })
}

onBeforeUnmount(() => {
  if (stepTimer !== null) {
    window.clearTimeout(stepTimer)
    stepTimer = null
  }
})
</script>

<style scoped>
.luck-meter {
  --card-tint: color-mix(in srgb, var(--accent) 18%, var(--border));
}

.meter-tip {
  text-align: center;
  color: var(--text-dim);
  font-size: 0.9rem;
  margin: -1.2rem 0 1.8rem;
}

.meter-wrap {
  position: relative;
  max-width: 620px;
  margin: 0 auto;
}

/* 装饰光晕：为玻璃卡片提供可模糊的色彩层次（全部由主题变量派生） */
.meter-deco {
  position: absolute;
  inset: -3rem -2.5rem;
  z-index: 0;
  pointer-events: none;
  background:
    radial-gradient(circle at 16% 18%, color-mix(in srgb, var(--accent) 22%, transparent) 0, transparent 58%),
    radial-gradient(circle at 86% 82%, color-mix(in srgb, var(--accent2) 20%, transparent) 0, transparent 58%),
    radial-gradient(circle at 78% 14%, color-mix(in srgb, var(--accent) 12%, transparent) 0, transparent 55%);
}

.meter-stage {
  position: relative;
  z-index: 1;
}

/* 玻璃拟态卡片 */
.glass {
  background: color-mix(in srgb, var(--surface) 60%, transparent);
  -webkit-backdrop-filter: blur(14px);
  backdrop-filter: blur(14px);
  border: 1px solid var(--card-tint);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
}

/* ===== 答题卡 ===== */
.question-card {
  padding: 1.5rem 1.6rem 1.8rem;
}

.question-top {
  display: flex;
  justify-content: flex-end;
  margin-bottom: 1.1rem;
}

.q-count {
  font-size: 0.78rem;
  letter-spacing: 0.05em;
  color: var(--text-dim);
  padding: 0.28rem 0.8rem;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--accent) 34%, var(--border));
  background: color-mix(in srgb, var(--accent) 9%, transparent);
}

.question-text {
  font-size: 1.16rem;
  line-height: 1.6;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 1.35rem;
}

.options {
  display: flex;
  flex-direction: column;
  gap: 0.7rem;
}

.options.locked {
  pointer-events: none;
}

.option {
  position: relative;
  display: flex;
  align-items: center;
  gap: 0.8rem;
  width: 100%;
  padding: 0.85rem 1rem;
  text-align: left;
  font-size: 0.95rem;
  line-height: 1.45;
  color: var(--text);
  cursor: pointer;
  border-radius: 10px;
  border: 1px solid color-mix(in srgb, var(--text-dim) 24%, var(--border));
  background: color-mix(in srgb, var(--surface) 55%, transparent);
  transition: border-color 0.2s ease, background-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
}

.option-mark {
  flex-shrink: 0;
  width: 26px;
  height: 26px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.78rem;
  font-weight: 800;
  border-radius: 8px;
  color: var(--text-dim);
  border: 1px solid color-mix(in srgb, var(--text-dim) 30%, var(--border));
  background: color-mix(in srgb, var(--surface) 75%, transparent);
  transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
}

.option-label {
  flex: 1;
  min-width: 0;
}

@media (hover: hover) {
  .option:hover:not(:disabled) {
    border-color: var(--accent);
    background: color-mix(in srgb, var(--accent) 12%, color-mix(in srgb, var(--surface) 55%, transparent));
  }

  .option:hover:not(:disabled) .option-mark {
    border-color: color-mix(in srgb, var(--accent) 60%, var(--border));
    color: var(--accent);
  }
}

.option:focus-visible {
  outline: none;
  border-color: var(--accent);
  box-shadow: 0 0 0 3px var(--accent-glow);
}

/* 选中态：强调色 */
.option.selected {
  border-color: var(--accent);
  background: linear-gradient(
    135deg,
    color-mix(in srgb, var(--accent) 26%, transparent),
    color-mix(in srgb, var(--accent2) 20%, transparent)
  );
  box-shadow: 0 0 0 1px color-mix(in srgb, var(--accent) 45%, transparent), 0 0 26px var(--accent-glow);
  transform: translateY(-1px);
}

.option.selected .option-mark {
  background: var(--accent);
  border-color: transparent;
  color: var(--accent-ink);
  transform: scale(1.06);
}

.option.selected::after {
  content: '✓';
  font-weight: 900;
  font-size: 0.9rem;
  color: var(--accent);
}

.option:disabled {
  cursor: default;
}

/* ===== 题目切换过渡 ===== */
.q-enter-active,
.q-leave-active {
  transition: opacity 0.22s ease, transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}

.q-enter-from {
  opacity: 0;
  transform: translateX(18px);
}

.q-leave-to {
  opacity: 0;
  transform: translateX(-14px);
}

/* ===== 阶段切换过渡 ===== */
.stage-enter-active,
.stage-leave-active {
  transition: opacity 0.28s ease, transform 0.28s ease;
}

.stage-enter-from {
  opacity: 0;
  transform: translateY(10px);
}

.stage-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}

/* ===== 结果卡 ===== */
.result-stage {
  display: flex;
  flex-direction: column;
  gap: 1.1rem;
}

.result-card {
  padding: 2.2rem 1.6rem 1.9rem;
  text-align: center;
  animation: riseIn 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.result-emoji {
  font-size: 3rem;
  line-height: 1;
}

.result-name {
  display: block;
  margin-top: 0.5rem;
  font-size: clamp(2rem, 9vw, 2.8rem);
  font-weight: 900;
  letter-spacing: 0.06em;
  color: var(--text);
  background-image: linear-gradient(115deg, var(--accent2), var(--accent));
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
}

.result-desc {
  max-width: 34ch;
  margin: 0.7rem auto 0;
  color: var(--text-dim);
  font-size: 0.95rem;
  line-height: 1.8;
}

.result-score {
  display: flex;
  align-items: baseline;
  justify-content: center;
  gap: 0.35rem;
  margin-top: 1.25rem;
  color: var(--text-dim);
  font-size: 0.85rem;
}

.score-num {
  font-size: 1.6rem;
  font-weight: 900;
  color: var(--text);
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.02em;
}

.score-total {
  color: var(--text-dim);
}

.meter-bar {
  max-width: 400px;
  height: 12px;
  margin: 0.7rem auto 0;
  border-radius: 999px;
  overflow: hidden;
  background: color-mix(in srgb, var(--border) 78%, transparent);
  box-shadow: inset 0 1px 2px color-mix(in srgb, var(--text) 10%, transparent);
}

/* 火色渐变：红 → 橙 → 金（非品牌色，仅用于运势条） */
.result-fill {
  --pct: 0%;
  height: 100%;
  width: var(--pct);
  border-radius: inherit;
  background: linear-gradient(90deg, rgba(255, 84, 66, 0.95) 0%, rgba(255, 146, 45, 0.95) 52%, rgba(255, 209, 96, 0.98) 100%);
  box-shadow: 0 0 14px rgba(255, 146, 45, 0.35);
  animation: fillBar 1.15s cubic-bezier(0.22, 1, 0.36, 1) 0.18s both;
}

@keyframes fillBar {
  from {
    width: 0%;
  }
  to {
    width: var(--pct);
  }
}

.btn-retry {
  margin-top: 1.9rem;
  padding: 0.8rem 2.3rem;
  border: none;
  border-radius: 999px;
  background: var(--accent);
  color: var(--accent-ink);
  font-size: 0.95rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  cursor: pointer;
  box-shadow: 0 8px 22px var(--accent-glow);
  transition: transform 0.2s ease, box-shadow 0.2s ease, filter 0.2s ease;
}

@media (hover: hover) {
  .btn-retry:hover {
    transform: translateY(-2px);
    filter: brightness(1.05);
    box-shadow: 0 10px 26px var(--accent-glow);
  }
}

.btn-retry:active {
  transform: translateY(0);
}

.btn-retry:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--text) 22%, transparent), 0 8px 22px var(--accent-glow);
}

/* ===== AI 运势点评卡 ===== */
.ai-card {
  padding: 1.25rem 1.4rem 1.35rem;
  animation: riseIn 0.5s cubic-bezier(0.22, 1, 0.36, 1) 0.12s both;
}

.ai-title {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  font-size: 0.98rem;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 1rem;
}

.ai-sparkle {
  color: var(--accent2);
}

.ai-loading {
  display: flex;
  align-items: center;
  gap: 0.3rem;
  color: var(--text-dim);
  font-size: 0.92rem;
}

.ai-dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--accent);
  animation: aiDot 1s ease-in-out infinite;
}

.ai-dot:nth-child(2) {
  animation-delay: 0.16s;
}

.ai-dot:nth-child(3) {
  animation-delay: 0.32s;
}

@keyframes aiDot {
  0%,
  80%,
  100% {
    opacity: 0.3;
    transform: translateY(0);
  }
  40% {
    opacity: 1;
    transform: translateY(-3px);
  }
}

.ai-text {
  white-space: pre-wrap;
  color: var(--text);
  font-size: 0.95rem;
  line-height: 1.85;
  animation: riseIn 0.35s ease both;
}

.ai-note {
  color: var(--text-dim);
  font-size: 0.9rem;
  line-height: 1.7;
  margin-bottom: 0.9rem;
}

.ai-note.error {
  color: rgba(255, 102, 90, 0.95);
}

.ai-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  padding: 0.62rem 1.4rem;
  border-radius: 10px;
  border: 1px solid color-mix(in srgb, var(--accent) 45%, var(--border));
  background: color-mix(in srgb, var(--accent) 8%, transparent);
  color: var(--text);
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  transition: transform 0.2s ease, border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
}

@media (hover: hover) {
  .ai-btn:hover {
    border-color: var(--accent);
    box-shadow: 0 0 0 1px color-mix(in srgb, var(--accent) 40%, transparent), 0 6px 18px var(--accent-glow);
    transform: translateY(-1px);
  }
}

.ai-btn:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px var(--accent-glow);
}

.ai-btn.primary {
  background: var(--accent);
  border-color: transparent;
  color: var(--accent-ink);
  box-shadow: 0 6px 18px var(--accent-glow);
}

@keyframes riseIn {
  from {
    opacity: 0;
    transform: translateY(16px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

/* 尊重系统减少动画偏好 */
@media (prefers-reduced-motion: reduce) {
  .q-enter-active,
  .q-leave-active,
  .stage-enter-active,
  .stage-leave-active,
  .option,
  .option-mark,
  .btn-retry,
  .ai-btn {
    transition: none;
  }

  .result-card,
  .ai-card,
  .ai-text {
    animation: none;
  }

  .result-fill {
    animation-duration: 0.01ms;
  }

  .ai-dot {
    animation: none;
    opacity: 0.6;
  }
}

/* ===== 响应式 ===== */
@media (max-width: 768px) {
  .meter-tip {
    margin: -0.8rem 0 1.4rem;
    font-size: 0.85rem;
  }

  .meter-deco {
    inset: -1.5rem -1rem;
  }

  .question-card {
    padding: 1.2rem 1.1rem 1.4rem;
  }

  .question-text {
    font-size: 1.05rem;
    margin-bottom: 1.1rem;
  }

  .options {
    gap: 0.6rem;
  }

  .option {
    padding: 0.78rem 0.85rem;
    font-size: 0.92rem;
  }

  .result-card {
    padding: 1.8rem 1.1rem 1.5rem;
  }

  .result-emoji {
    font-size: 2.6rem;
  }

  .result-desc {
    font-size: 0.92rem;
  }

  .ai-card {
    padding: 1.1rem 1.15rem 1.2rem;
  }
}
</style>
