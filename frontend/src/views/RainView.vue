<template>
  <div class="rain-view">
    <header class="rain-header">
      <h1 class="section-title">听雨</h1>
      <p class="rain-sub">戴上耳机，把世界调成雨声</p>
    </header>

    <div class="rain-col">
      <section class="player-card">
        <div class="player-icon" :class="{ playing }" aria-hidden="true">{{ activeScene.emoji }}</div>
        <h2 class="player-title">{{ activeScene.title }}</h2>
        <p class="player-desc">{{ activeScene.desc }}</p>

        <button
          type="button"
          class="play-btn"
          :class="{ playing }"
          :aria-label="playing ? '暂停播放' : '开始播放'"
          @click="toggle"
        >
          {{ playing ? '⏸ 暂停' : '▶ 开始' }}
        </button>

        <div class="volume-row">
          <span class="volume-ico" aria-hidden="true">{{ volume > 0 ? '🔊' : '🔇' }}</span>
          <input
            v-model.number="volume"
            class="volume-slider"
            type="range"
            min="0"
            max="100"
            aria-label="音量"
            @input="onVolume"
          />
          <span class="volume-num">{{ volume }}</span>
        </div>

        <div class="scene-chips" aria-label="选择声音场景">
          <button
            v-for="scene in scenes"
            :key="scene.id"
            type="button"
            class="chip"
            :class="{ active: scene.id === activeId }"
            :aria-pressed="scene.id === activeId"
            @click="selectScene(scene.id)"
          >
            <span aria-hidden="true">{{ scene.emoji }}</span>
            {{ scene.label }}
          </button>
        </div>

        <div class="card-divider"></div>

        <button type="button" class="ai-btn" :disabled="aiLoading" @click="writeLine">
          <span class="ai-spark" :class="{ shimmer: aiLoading }" aria-hidden="true">✨</span>
          {{ aiLoading ? '酝酿中…' : '写一句此时的话' }}
        </button>
      </section>

      <div class="phrase-area" aria-live="polite">
        <p v-if="aiLoading" class="phrase phrase-loading">正在酝酿一句安静的话…</p>
        <p v-else-if="aiText" class="phrase phrase-ai">“{{ aiText }}”</p>
        <p v-else class="phrase phrase-local">{{ activeScene.message }}</p>

        <p v-if="aiError && !aiNeedLogin && !aiLoading" class="phrase-error">
          {{ aiError }}
        </p>

        <div v-if="aiNeedLogin" class="login-bar">
          <span>登录后，让 AI 也为你写一句</span>
          <button type="button" class="login-btn" @click="goLogin">去登录</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAi } from '@/composables/useAi.js'

const route = useRoute()
const router = useRouter()
const { ask } = useAi()

const scenes = [
  { id: 'rain', emoji: '🌧️', label: '雨声', title: '雨声', desc: '淅淅沥沥，让心静下来', message: '心烦的时候，听听雨声会好一点' },
  { id: 'thunder', emoji: '⛈️', label: '雷雨', title: '雷雨', desc: '雷鸣雨落，气势磅礴', message: '让雷声盖过一切烦恼' },
  { id: 'fire', emoji: '🔥', label: '篝火', title: '篝火', desc: '噼啪作响，温暖安心', message: '温暖的火光，驱散心里的寒意' },
  { id: 'ocean', emoji: '🌊', label: '海浪', title: '海浪', desc: '潮起潮落，循环往复', message: '海浪冲刷一切，带走所有疲惫' },
  { id: 'cafe', emoji: '☕', label: '咖啡馆', title: '咖啡馆', desc: '杯碟轻响，低声细语', message: '想象坐在安静的咖啡馆，喝一杯热牛奶' }
]

const activeId = ref('rain')
const volume = ref(50)
const playing = ref(false)

const activeScene = computed(() => scenes.find((s) => s.id === activeId.value) || scenes[0])

// ===== AI：写一句此时的话 =====
const aiLoading = ref(false)
const aiText = ref('')
const aiError = ref('')
const aiNeedLogin = ref(false)
let aiSeq = 0 // 防止切换场景 / 卸载后旧请求回写

async function writeLine() {
  if (aiLoading.value) return
  const seq = ++aiSeq
  const scene = activeScene.value
  aiLoading.value = true
  aiText.value = ''
  aiError.value = ''
  aiNeedLogin.value = false
  const res = await ask('你是擅长写氛围短句的文案，30字内中文', `我正听着${scene.label}放松，给我一句安静治愈的话`)
  if (seq !== aiSeq) return
  aiLoading.value = false
  if (res.ok) {
    aiText.value = res.text
  } else if (res.needLogin) {
    aiNeedLogin.value = true
  } else {
    aiError.value = res.message || 'AI 暂时走神了，请稍后再试'
  }
}

function goLogin() {
  router.push({ query: { ...route.query, action: 'login' } })
}

// ===== Web Audio：缓冲合成白噪声场景 =====
// 直接由旧页 rain.html 精简移植；所有音频节点在首次播放（用户手势）时创建。
let ctx = null
let srcNode = null
let srcGain = null

function ensureCtx() {
  if (!ctx) {
    const AC = window.AudioContext || window.webkitAudioContext
    ctx = new AC()
  }
  return ctx
}

function buildNoiseBuffer(audioCtx, type) {
  const bufferSize = 2 * audioCtx.sampleRate
  const buffer = audioCtx.createBuffer(1, bufferSize, audioCtx.sampleRate)
  const data = buffer.getChannelData(0)

  switch (type) {
    case 'thunder':
      for (let i = 0; i < bufferSize; i++) {
        let v = (Math.random() * 2 - 1) * 0.4
        if (Math.random() < 0.0003) v *= 8 // 随机轰鸣大峰值
        data[i] = v
      }
      break
    case 'fire':
      for (let i = 0; i < bufferSize; i++) {
        let v = (Math.random() * 2 - 1) * 0.2
        if (Math.random() < 0.001) v = (Math.random() - 0.5) * 2 // 偶尔噼啪
        data[i] = v
      }
      break
    case 'ocean': {
      // 一阶 IIR 低通近似
      let lastOut = 0
      for (let i = 0; i < bufferSize; i++) {
        const white = (Math.random() * 2 - 1) * 0.3
        lastOut = white + lastOut * 0.95
        data[i] = lastOut * 0.5
      }
      break
    }
    case 'cafe':
      for (let i = 0; i < bufferSize; i++) data[i] = (Math.random() * 2 - 1) * 0.15
      break
    case 'rain':
    default:
      for (let i = 0; i < bufferSize; i++) data[i] = (Math.random() * 2 - 1) * 0.3
      break
  }
  return buffer
}

// 当前声源快速淡出后回收，避免切场景/暂停时的爆音
function fadeOutCurrent() {
  if (!ctx || !srcNode || !srcGain) return
  const old = srcNode
  const gain = srcGain
  srcNode = null
  srcGain = null
  try {
    old.onended = null
    const t = ctx.currentTime
    gain.gain.cancelScheduledValues(t)
    gain.gain.setValueAtTime(Math.max(gain.gain.value, 0.0001), t)
    gain.gain.linearRampToValueAtTime(0, t + 0.08)
    old.stop(t + 0.09)
    old.onended = () => {
      try { old.disconnect() } catch (e) { /* 已关闭 */ }
      try { gain.disconnect() } catch (e) { /* 已关闭 */ }
    }
  } catch (e) {
    try { old.stop() } catch (e2) { /* 已停止 */ }
    try { old.disconnect() } catch (e2) { /* 已关闭 */ }
    try { gain.disconnect() } catch (e2) { /* 已关闭 */ }
  }
}

function playScene(type) {
  const audioCtx = ensureCtx()
  fadeOutCurrent() // 播放中切换场景时，与新声源轻微交叠，实现无缝过渡
  const buffer = buildNoiseBuffer(audioCtx, type)
  const source = audioCtx.createBufferSource()
  const gain = audioCtx.createGain()
  source.buffer = buffer
  source.loop = true
  gain.gain.value = volume.value / 100
  source.connect(gain)
  gain.connect(audioCtx.destination)
  source.start()
  srcNode = source
  srcGain = gain
}

function stopAll() {
  if (srcNode) {
    try { srcNode.onended = null; srcNode.stop() } catch (e) { /* 已停止 */ }
    try { srcNode.disconnect() } catch (e) { /* 已关闭 */ }
    srcNode = null
  }
  if (srcGain) {
    try { srcGain.disconnect() } catch (e) { /* 已关闭 */ }
    srcGain = null
  }
}

async function toggle() {
  if (playing.value) {
    fadeOutCurrent()
    playing.value = false
    return
  }
  // AudioContext 只在播放按钮的用户手势中创建/恢复
  playing.value = true
  try {
    const audioCtx = ensureCtx()
    if (audioCtx.state === 'suspended') await audioCtx.resume()
    if (!playing.value) return // 等待恢复期间已被暂停/卸载
    playScene(activeId.value)
  } catch (e) {
    playing.value = false
  }
}

function onVolume() {
  if (ctx && srcGain) {
    srcGain.gain.setTargetAtTime(Math.max(volume.value, 0) / 100, ctx.currentTime, 0.02)
  }
}

function selectScene(id) {
  if (id === activeId.value) return
  activeId.value = id
  // 清掉旧场景的 AI 结果/请求
  aiSeq++
  aiLoading.value = false
  aiText.value = ''
  aiError.value = ''
  aiNeedLogin.value = false
  // 播放中则无缝切换声源
  if (playing.value) playScene(id)
}

onUnmounted(() => {
  aiSeq++
  playing.value = false
  stopAll()
  if (ctx) {
    const audioCtx = ctx
    ctx = null
    audioCtx.close().catch(() => {})
  }
})
</script>

<style scoped>
.rain-view {
  width: 100%;
  padding: 0.5rem 0 3rem;
}

.rain-header {
  text-align: center;
  margin-bottom: 2rem;
}

.rain-header .section-title {
  margin-bottom: 0.35rem;
}

.rain-sub {
  margin: 0;
  font-size: 0.95rem;
  color: var(--text-dim);
}

.rain-col {
  max-width: 500px;
  margin: 0 auto;
}

/* === 中央玻璃拟态播放卡 === */
.player-card {
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 24%, var(--border));
  border-radius: calc(var(--radius) + 8px);
  padding: 2.5rem 2rem 1.75rem;
  text-align: center;
  -webkit-backdrop-filter: blur(16px) saturate(150%);
  backdrop-filter: blur(16px) saturate(150%);
  box-shadow: var(--shadow);
}

.player-icon {
  display: inline-block;
  font-size: 4rem;
  line-height: 1.15;
  margin-bottom: 1rem;
  filter: drop-shadow(0 10px 22px var(--accent-glow));
  will-change: transform;
}

.player-icon.playing {
  animation: rain-float 3.4s ease-in-out infinite;
}

@keyframes rain-float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-9px); }
}

.player-title {
  font-size: 1.35rem;
  font-weight: 700;
  margin-bottom: 0.3rem;
}

.player-desc {
  color: var(--text-dim);
  font-size: 0.9rem;
}

/* === 主按钮 === */
.play-btn {
  margin-top: 1.5rem;
  min-width: 10.5rem;
  padding: 0.8rem 2.4rem;
  border-radius: 999px;
  border: 1px solid transparent;
  background: var(--accent);
  color: var(--accent-ink);
  font: inherit;
  font-size: 1.05rem;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 6px 20px var(--accent-glow);
  -webkit-tap-highlight-color: transparent;
  transition: box-shadow 0.25s ease, transform 0.25s ease, background-color 0.25s ease, color 0.25s ease, border-color 0.25s ease;
}

.play-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 28px var(--accent-glow);
}

.play-btn:active {
  transform: translateY(0);
}

.play-btn.playing {
  background: var(--surface-hover);
  color: var(--text);
  border-color: color-mix(in srgb, var(--accent) 40%, var(--border));
  box-shadow: none;
}

/* === 音量 === */
.volume-row {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin: 1.6rem auto 0;
  max-width: 280px;
}

.volume-ico {
  font-size: 0.9rem;
  color: var(--text-dim);
}

.volume-slider {
  flex: 1;
  min-width: 0;
  accent-color: var(--accent);
  cursor: pointer;
}

.volume-num {
  width: 2ch;
  text-align: right;
  font-size: 0.8rem;
  color: var(--text-dim);
  font-variant-numeric: tabular-nums;
}

/* === 场景 chip === */
.scene-chips {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 0.55rem;
  margin-top: 1.75rem;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.5rem 0.95rem;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--accent) 30%, var(--border));
  background: transparent;
  color: var(--text-dim);
  font: inherit;
  font-size: 0.85rem;
  cursor: pointer;
  -webkit-tap-highlight-color: transparent;
  transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}

.chip:hover {
  color: var(--text);
  border-color: var(--accent);
}

.chip.active {
  background: var(--accent-glow);
  border-color: var(--accent);
  color: var(--accent);
  box-shadow: 0 0 0 1px var(--accent-glow);
}

/* === AI 增强 === */
.card-divider {
  height: 1px;
  margin: 1.5rem 0 1.1rem;
  background: color-mix(in srgb, var(--border) 82%, transparent);
}

.ai-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.55rem 1.15rem;
  border-radius: 999px;
  border: 1px dashed color-mix(in srgb, var(--accent) 55%, var(--border));
  background: transparent;
  color: var(--text-dim);
  font: inherit;
  font-size: 0.88rem;
  cursor: pointer;
  -webkit-tap-highlight-color: transparent;
  transition: color 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
}

.ai-btn:hover:not(:disabled) {
  color: var(--accent);
  border-color: var(--accent);
  background: var(--accent-glow);
}

.ai-btn:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.ai-spark {
  display: inline-block;
  font-size: 0.95rem;
  line-height: 1;
}

.ai-spark.shimmer {
  animation: spark-shimmer 1.1s ease-in-out infinite;
}

@keyframes spark-shimmer {
  0%, 100% { opacity: 0.4; transform: scale(0.9); }
  50% { opacity: 1; transform: scale(1.2); }
}

/* === 播放卡下的一句话区域 === */
.phrase-area {
  max-width: 500px;
  margin: 1.15rem auto 0;
  min-height: 3.4rem;
  text-align: center;
}

.phrase {
  margin: 0;
  font-size: 0.95rem;
  line-height: 1.75;
  color: var(--text-dim);
}

.phrase-loading {
  color: var(--text-dim);
}

.phrase-ai {
  color: var(--text);
}

.phrase-error {
  margin: 0.6rem 0 0;
  font-size: 0.82rem;
  color: rgba(217, 119, 108, 0.92);
}

.login-bar {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 0.85rem;
  margin-top: 0.9rem;
  padding: 0.65rem 1rem;
  border: 1px solid color-mix(in srgb, var(--accent) 45%, var(--border));
  background: var(--accent-glow);
  border-radius: var(--radius);
  font-size: 0.88rem;
}

.login-btn {
  padding: 0.38rem 1.05rem;
  border: none;
  border-radius: 999px;
  background: var(--accent);
  color: var(--accent-ink);
  font: inherit;
  font-size: 0.85rem;
  font-weight: 700;
  cursor: pointer;
  -webkit-tap-highlight-color: transparent;
}

.play-btn:focus-visible,
.chip:focus-visible,
.ai-btn:focus-visible,
.login-btn:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* === 响应式 === */
@media (max-width: 560px) {
  .rain-view {
    padding-top: 0;
  }

  .player-card {
    padding: 2rem 1.25rem 1.5rem;
  }

  .player-icon {
    font-size: 3.4rem;
  }

  .player-title {
    font-size: 1.2rem;
  }

  .volume-row {
    max-width: 240px;
  }
}

/* === 减少动效偏好 === */
@media (prefers-reduced-motion: reduce) {
  .player-icon.playing,
  .ai-spark.shimmer {
    animation: none;
  }

  .play-btn,
  .chip,
  .ai-btn {
    transition: none;
  }
}
</style>
