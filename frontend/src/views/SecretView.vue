<template>
  <div class="secret-view">
    <h1 class="visually-hidden">隐藏彩蛋 · 数字自留地</h1>

    <p class="top-tag">Konami 代码有效 · 非请莫入</p>

    <!-- 会话核对中，避免登录用户直刷时闪现「上锁」 -->
    <p v-if="checking" class="checking-note">正在对暗号…</p>

    <!-- 未登录：门还锁着，给出登录按钮（打开全站登录浮层） -->
    <section v-else-if="!auth.isLoggedIn" class="locked glass">
      <div class="lock-visual" aria-hidden="true">
        <span class="lock-halo"></span>
        <span class="lock-disc">🔐</span>
      </div>
      <h2 class="locked-title">还差一把钥匙</h2>
      <p class="locked-text">
        暗号你已经背熟了，这里只对陆筒工作室的自己人敞开。
      </p>
      <p class="locked-text dim">登录只用于推开这扇门，你的心事仍只存在自己的浏览器里。</p>
      <button type="button" class="btn-login" @click="openLogin">登录后进入</button>
    </section>

    <!-- 已登录：自留地正式开张 -->
    <template v-else>
      <header class="hero">
        <div class="treasure" aria-hidden="true">
          <span class="treasure-glow"></span>
          <span class="ring ring-outer"></span>
          <span class="ring ring-inner"></span>
          <span class="sat sat-spicy">🌶️</span>
          <span class="sat sat-mahjong">🀄</span>
          <div class="core">🎁</div>
        </div>

        <h2 class="hero-title">
          你发现了<span class="hl-brand">陆筒工作室</span>的隐藏角落
        </h2>
        <p class="hero-sub">
          一张不会出现在导航里的纸页。没有粉丝数，没有广告位，
          只有一段留给走对暗号的人的安静时间。
        </p>
        <p class="hero-quote">
          <span class="hl-accent">生命在于折腾</span>——我们不是说说而已；<br />
          而<span class="hl-gold">筒是圆的，人生也是圆的</span>，
          绕远路，也总能碰到自己在意的东西。
        </p>
      </header>

      <!-- 复刻入口暗号 -->
      <section class="konami" aria-label="Konami 指令：上 上 下 下 左 右 左 右 B A">
        <p class="konami-hint">能走到这里，说明你不是路过，而是找来的。</p>
        <ul class="key-row">
          <li v-for="(group, gi) in keyGroups" :key="gi" class="key-group">
            <kbd
              v-for="(k, ki) in group"
              :key="ki"
              :class="{ 'key-letter': k === 'B' || k === 'A' }"
            >{{ k }}</kbd>
          </li>
        </ul>
        <p class="konami-note">把这条暗号收好，它只属于能找到这里的人。</p>
      </section>

      <!-- 此刻心情：封存为彩蛋纪念卡（仅本机 localStorage） -->
      <section class="panel glass">
        <div class="panel-head">
          <h3 class="panel-title">此刻心情 · 封存处</h3>
          <p class="panel-desc">
            写一句此刻，封成一枚纪念卡。只存本机，最多 {{ MAX_NOTES }} 张，最新的盖在最上面。
          </p>
        </div>

        <div class="seal-form">
          <div class="seal-field">
            <textarea
              v-model="draft"
              rows="3"
              maxlength="140"
              placeholder="写下此刻的心情，140 字以内…"
              aria-label="此刻心情"
            ></textarea>
            <span class="char-count" :class="{ full: draft.length >= 140 }">
              {{ draft.length }}/140
            </span>
          </div>
          <button
            type="button"
            class="btn-seal"
            :disabled="!draft.trim()"
            @click="sealNow"
          >封存</button>
        </div>

        <p v-if="sealTip" class="panel-tip" :class="{ ok: sealOk }">{{ sealTip }}</p>

        <div v-if="notes.length" class="reveal-row">
          <button type="button" class="btn-reveal" @click="opened = !opened">
            {{ opened ? '收起纪念卡' : `揭开已封存的纪念卡（${notes.length}）` }}
          </button>
        </div>

        <div v-if="opened" class="note-list">
          <p v-if="!notes.length" class="panel-empty">
            还没有封存过任何此刻——第一张，从你写下的这句开始。
          </p>
          <article
            v-for="(note, idx) in notes"
            :key="note.id"
            class="note-card"
            :class="{ fresh: idx === 0 }"
          >
            <div class="note-head">
              <span class="note-date">{{ formatCardDate(note.ts) }}</span>
              <span v-if="idx === 0" class="note-new">最新封存</span>
            </div>
            <p class="note-text">{{ note.text }}</p>
          </article>
          <p v-if="notes.length >= MAX_NOTES" class="panel-hint">
            已满 {{ MAX_NOTES }} 张——再封存一张，最旧的那枚会被轻轻请走。
          </p>
        </div>
      </section>

      <!-- AI：为有缘人留一句 -->
      <section class="panel glass">
        <div class="panel-head">
          <h3 class="panel-title">有缘人留言</h3>
          <p class="panel-desc">这一角偶尔也有别人留下的字，由一位低调写手代笔。</p>
        </div>

        <div class="ai-row">
          <button type="button" class="btn-ai" :disabled="aiLoading" @click="writeBlessing">
            {{ aiLoading ? '写手中…' : '✨ 写句只给有缘人的话' }}
          </button>
          <p v-if="aiError" class="panel-tip">{{ aiError }}</p>
        </div>

        <blockquote v-if="aiLine" class="ai-line">
          <p>{{ aiLine }}</p>
          <footer>—— 藏在角落里的某个人</footer>
          <AiGeneratedBadge variant="block" note="留言" />
        </blockquote>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useAi } from '@/composables/useAi'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'

interface SecretNote {
  id?: string
  text: string
  ts?: string
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function isSecretNote(value: unknown): value is SecretNote {
  return isRecord(value) &&
    (value.id === undefined || typeof value.id === 'string') &&
    typeof value.text === 'string' &&
    (value.ts === undefined || typeof value.ts === 'string')
}

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { ask } = useAi()

// Konami 指令：↑ ↑ ↓ ↓ ← → ← → B A
const keyGroups: string[][] = [
  ['↑', '↑', '↓', '↓'],
  ['←', '→', '←', '→'],
  ['B', 'A']
]

// 本机彩蛋纪念卡：localStorage 持久化，最新在上，最多 5 条
const NOTES_KEY = 'luto_secret_notes'
const MAX_NOTES = 5

const checking = ref(false)
const draft = ref('')
const sealTip = ref('')
const sealOk = ref(false)
const opened = ref(false)
const notes = ref<SecretNote[]>([])

const aiLoading = ref(false)
const aiLine = ref('')
const aiError = ref('')

onMounted(async (): Promise<void> => {
  loadNotes()
  // App 启动时会异步核对会话，此处兜底避免登录用户刷新后短暂看到「上锁」
  if (!auth.user) {
    checking.value = true
    try {
      await auth.checkSession()
    } catch {
      // 保持未登录态即可
    } finally {
      checking.value = false
    }
  }
})

function openLogin(): void {
  void router.push({ query: { ...route.query, action: 'login' } })
}

function loadNotes(): void {
  try {
    const raw = localStorage.getItem(NOTES_KEY)
    if (!raw) {
      notes.value = []
      return
    }
    const arr: unknown = JSON.parse(raw)
    if (!Array.isArray(arr)) {
      notes.value = []
      return
    }
    notes.value = arr
      .filter((n: unknown): n is SecretNote => isSecretNote(n) && n.text.trim().length > 0)
      .slice(0, MAX_NOTES)
  } catch {
    notes.value = []
  }
}

function persistNotes(): void {
  try {
    localStorage.setItem(NOTES_KEY, JSON.stringify(notes.value.slice(0, MAX_NOTES)))
  } catch {
    // 隐私模式等场景下写入失败，仅提示一次
  }
}

function sealNow(): void {
  const text = draft.value.trim()
  if (!text) {
    sealTip.value = '写点什么，再封存。'
    sealOk.value = false
    return
  }
  const card: SecretNote = {
    id: `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 6)}`,
    text,
    ts: new Date().toISOString()
  }
  notes.value = [card, ...notes.value].slice(0, MAX_NOTES)
  persistNotes()
  draft.value = ''
  opened.value = true
  sealTip.value = notes.value.length >= MAX_NOTES
    ? `已封存 · 纪念卡已满 ${MAX_NOTES} 枚，最旧的一枚会被请走`
    : '已封存 · 成了一枚只属于你的彩蛋纪念卡'
  sealOk.value = true
}

function formatCardDate(iso?: string): string {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  return d
    .toLocaleString('zh-CN', {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false
    })
    .replace(/\//g, '.')
}

async function writeBlessing(): Promise<void> {
  if (aiLoading.value) return
  if (!auth.isLoggedIn) {
    openLogin()
    return
  }
  aiLoading.value = true
  aiError.value = ''
  // P0-17 逐字渲染：先清空旧留言，边收边写；失败则回滚旧留住的那句
  const prevLine = aiLine.value
  aiLine.value = ''
  const res = await ask(
    '你是低调又浪漫的隐藏页面写手，30字内中文，不要套话',
    '为这个只给 Konami 有缘人的隐藏角落写一句留言',
    {
      scene: 'secret',
      onDelta: (d: unknown): void => {
        if (isRecord(d) && typeof d.text === 'string') aiLine.value += d.text
      }
    }
  )
  aiLoading.value = false
  if (res.ok && typeof res.text === 'string') {
    aiLine.value = res.text
  } else if (res.needLogin) {
    aiLine.value = prevLine
    openLogin()
  } else {
    aiLine.value = prevLine
    aiError.value = res.message || '写手暂时走神了，再试一次。'
  }
}
</script>

<style scoped>
.secret-view {
  max-width: 820px;
  margin: 0 auto;
  padding: 0.25rem 0.5rem 3rem;
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}

.top-tag {
  text-align: center;
  font-size: 0.78rem;
  letter-spacing: 0.18em;
  color: var(--text-dim);
  margin-bottom: 2.4rem;
}

.checking-note {
  text-align: center;
  color: var(--text-dim);
  font-size: 0.9rem;
  padding: 4rem 0;
}

/* === 玻璃面板通用 === */
.glass {
  width: 100%;
  border-radius: var(--radius);
  background: color-mix(in srgb, var(--surface) 55%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 16%, var(--border));
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(14px) saturate(140%);
  backdrop-filter: blur(14px) saturate(140%);
}

/* === 未登录：上锁 === */
.locked {
  max-width: 460px;
  margin: 2rem auto 0;
  padding: 2.6rem 1.8rem;
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
}

.lock-visual {
  position: relative;
  width: 118px;
  height: 118px;
  display: grid;
  place-items: center;
  margin-bottom: 1.4rem;
}

.lock-halo {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 1px dashed color-mix(in srgb, var(--accent2) 45%, transparent);
  animation: spin 22s linear infinite;
}

.lock-disc {
  width: 76px;
  height: 76px;
  display: grid;
  place-items: center;
  font-size: 2.3rem;
  border-radius: 50%;
  background: linear-gradient(160deg, color-mix(in srgb, var(--surface-hover) 60%, var(--accent2) 10%), var(--surface));
  border: 1px solid color-mix(in srgb, var(--accent2) 40%, var(--border));
  box-shadow: var(--shadow), inset 0 0 18px color-mix(in srgb, var(--accent2) 30%, transparent);
  animation: bob 5s ease-in-out infinite;
}

.locked-title {
  font-size: 1.4rem;
  font-weight: 700;
  margin-bottom: 0.6rem;
}

.locked-text {
  font-size: 0.92rem;
  line-height: 1.8;
  color: var(--text-dim);
  max-width: 30em;
  margin-bottom: 0.4rem;
}

.locked-text.dim {
  font-size: 0.82rem;
  opacity: 0.82;
}

.btn-login {
  margin-top: 1.2rem;
  padding: 0.72rem 2rem;
  border: none;
  border-radius: 999px;
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--accent-ink);
  background: linear-gradient(120deg, var(--accent), var(--accent2));
  box-shadow: 0 6px 18px var(--accent-glow);
  cursor: pointer;
  transition: transform 0.25s ease, box-shadow 0.25s ease, filter 0.25s ease;
}

.btn-login:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 26px var(--accent-glow);
  filter: brightness(1.05);
}

/* === 主视觉：环形辉光中的藏宝 === */
.hero {
  text-align: center;
  margin-bottom: 0.5rem;
}

.treasure {
  position: relative;
  width: clamp(170px, 34vw, 220px);
  aspect-ratio: 1;
  margin: 0 auto 1.7rem;
}

.treasure-glow {
  position: absolute;
  inset: -14%;
  border-radius: 50%;
  background: radial-gradient(circle, var(--accent-glow) 0%, transparent 66%);
  filter: blur(4px);
  animation: breathe 5.5s ease-in-out infinite;
}

.ring {
  position: absolute;
  border-radius: 50%;
}

.ring-outer {
  inset: 0;
  border: 1px dashed color-mix(in srgb, var(--accent) 55%, transparent);
  animation: spin 30s linear infinite;
}

.ring-inner {
  inset: 12%;
  border: 1px solid color-mix(in srgb, var(--accent2) 30%, transparent);
  box-shadow: 0 0 16px color-mix(in srgb, var(--accent2) 12%, transparent);
}

.core {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 44%;
  height: 44%;
  margin: -22% 0 0 -22%;
  display: grid;
  place-items: center;
  font-size: clamp(2.5rem, 6.5vw, 3.2rem);
  border-radius: 50%;
  background: linear-gradient(
    160deg,
    color-mix(in srgb, var(--surface) 78%, var(--accent) 14%),
    var(--surface)
  );
  border: 1px solid color-mix(in srgb, var(--accent) 42%, var(--border));
  box-shadow: var(--shadow), inset 0 0 20px var(--accent-glow);
  z-index: 2;
  animation: bob 6s ease-in-out infinite;
}

.sat {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 2.2rem;
  height: 2.2rem;
  margin: -1.1rem 0 0 -1.1rem;
  display: grid;
  place-items: center;
  font-size: 1.35rem;
  z-index: 1;
  filter: drop-shadow(0 2px 6px var(--accent-glow));
}

.sat-spicy {
  animation: orbit-outer 17s linear infinite;
}

.sat-mahjong {
  animation: orbit-inner 11s linear infinite reverse;
}

@keyframes orbit-outer {
  from {
    transform: rotate(0deg) translateX(clamp(4.2rem, 11vw, 5.4rem)) rotate(0deg);
  }
  to {
    transform: rotate(360deg) translateX(clamp(4.2rem, 11vw, 5.4rem)) rotate(-360deg);
  }
}

@keyframes orbit-inner {
  from {
    transform: rotate(0deg) translateX(clamp(2.9rem, 8vw, 3.7rem)) rotate(0deg);
  }
  to {
    transform: rotate(-360deg) translateX(clamp(2.9rem, 8vw, 3.7rem)) rotate(360deg);
  }
}

@keyframes spin {
  from {
    transform: rotate(0deg);
  }
  to {
    transform: rotate(360deg);
  }
}

@keyframes breathe {
  0%,
  100% {
    opacity: 0.7;
    transform: scale(1);
  }
  50% {
    opacity: 1;
    transform: scale(1.06);
  }
}

@keyframes bob {
  0%,
  100% {
    transform: translateY(0);
  }
  50% {
    transform: translateY(-6px);
  }
}

.hero-title {
  font-size: clamp(1.7rem, 4.6vw, 2.5rem);
  line-height: 1.45;
  font-weight: 800;
  letter-spacing: 0.02em;
  margin-bottom: 1.1rem;
}

.hl-brand {
  background: linear-gradient(100deg, var(--accent), var(--accent2));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  padding: 0 0.12em;
}

.hero-sub {
  max-width: 30em;
  margin: 0 auto 1.1rem;
  font-size: 0.95rem;
  line-height: 1.9;
  color: var(--text-dim);
}

.hero-quote {
  max-width: 30em;
  margin: 0 auto;
  font-size: 0.98rem;
  line-height: 2;
}

.hl-accent {
  color: var(--accent);
  font-weight: 600;
}

.hl-gold {
  color: var(--accent2);
  font-weight: 600;
}

/* === Konami 指令行 === */
.konami {
  text-align: center;
  padding: 2rem 0 2.6rem;
}

.konami-hint {
  font-size: 0.85rem;
  color: var(--text-dim);
  margin-bottom: 1.1rem;
}

.key-row {
  list-style: none;
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 0.9rem;
  flex-wrap: wrap;
  padding: 0;
  margin: 0;
}

.key-group {
  display: flex;
  gap: 0.35rem;
}

.key-group kbd {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 2.15rem;
  height: 2.15rem;
  padding: 0 0.4rem;
  border-radius: 8px;
  font-family: inherit;
  font-size: 0.98rem;
  font-weight: 600;
  color: var(--accent);
  background: color-mix(in srgb, var(--surface-hover) 46%, transparent);
  border: 1px solid color-mix(in srgb, var(--text-dim) 22%, transparent);
  box-shadow: 0 2px 0 color-mix(in srgb, var(--text-dim) 30%, transparent);
  user-select: none;
  transition: transform 0.12s ease, box-shadow 0.12s ease, color 0.2s ease;
}

.key-group kbd:hover {
  transform: translateY(1px);
  box-shadow: 0 1px 0 color-mix(in srgb, var(--text-dim) 30%, transparent);
  color: var(--accent2);
}

.key-group .key-letter {
  color: var(--accent2);
  font-weight: 700;
}

.konami-note {
  margin-top: 1.1rem;
  font-size: 0.78rem;
  letter-spacing: 0.12em;
  color: color-mix(in srgb, var(--text-dim) 78%, transparent);
}

/* === 面板通用头部 === */
.panel {
  max-width: 600px;
  margin: 0 auto 1.6rem;
  padding: 1.7rem 1.7rem 1.8rem;
}

.panel-head {
  margin-bottom: 1.3rem;
}

.panel-title {
  font-size: 1.18rem;
  font-weight: 700;
  margin-bottom: 0.35rem;
  display: inline-block;
  position: relative;
}

.panel-title::after {
  content: '';
  display: block;
  width: 42px;
  height: 2px;
  margin-top: 0.45rem;
  border-radius: 2px;
  background: linear-gradient(90deg, var(--accent), var(--accent2));
}

.panel-desc {
  font-size: 0.86rem;
  line-height: 1.7;
  color: var(--text-dim);
  margin-top: 0.55rem;
}

.panel-tip {
  font-size: 0.84rem;
  color: #d97a6a;
  margin-top: 0.8rem;
}

.panel-tip.ok {
  color: color-mix(in srgb, var(--accent2) 82%, var(--text));
}

.panel-empty {
  font-size: 0.88rem;
  color: var(--text-dim);
  text-align: center;
  padding: 1.4rem 0 0.4rem;
}

.panel-hint {
  font-size: 0.76rem;
  color: var(--text-dim);
  opacity: 0.85;
  text-align: center;
  margin-top: 0.8rem;
}

/* === 封存表单 === */
.seal-form {
  display: flex;
  align-items: flex-end;
  gap: 0.8rem;
}

.seal-field {
  position: relative;
  flex: 1;
  min-width: 0;
}

.seal-field textarea {
  width: 100%;
  padding: 0.8rem 0.9rem 1.6rem;
  resize: vertical;
  min-height: 92px;
  max-height: 220px;
  border-radius: 10px;
  font-family: inherit;
  font-size: 0.95rem;
  line-height: 1.7;
  color: var(--text);
  background: color-mix(in srgb, var(--bg) 46%, transparent);
  border: 1px solid var(--border);
  outline: none;
  transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.seal-field textarea:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 3px var(--accent-glow);
}

.seal-field textarea::placeholder {
  color: color-mix(in srgb, var(--text-dim) 72%, transparent);
}

.char-count {
  position: absolute;
  right: 0.7rem;
  bottom: 0.5rem;
  font-size: 0.72rem;
  color: var(--text-dim);
  pointer-events: none;
}

.char-count.full {
  color: #e07a6a;
}

.btn-seal {
  padding: 0.72rem 1.9rem;
  border: none;
  border-radius: 10px;
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--accent-ink);
  background: var(--accent);
  cursor: pointer;
  white-space: nowrap;
  transition: transform 0.25s ease, opacity 0.25s ease, box-shadow 0.25s ease;
}

.btn-seal:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 8px 18px var(--accent-glow);
  opacity: 0.96;
}

.btn-seal:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

/* === 纪念卡列表 === */
.reveal-row {
  text-align: center;
  margin-top: 1.4rem;
}

.btn-reveal {
  padding: 0.5rem 1.3rem;
  border-radius: 999px;
  font-size: 0.86rem;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 9%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 34%, transparent);
  cursor: pointer;
  transition: border-color 0.25s ease, color 0.25s ease, box-shadow 0.25s ease;
}

.btn-reveal:hover {
  border-color: var(--accent);
  box-shadow: 0 0 14px var(--accent-glow);
  color: var(--accent2);
}

.note-list {
  margin-top: 1.3rem;
  display: flex;
  flex-direction: column;
  gap: 0.7rem;
}

.note-card {
  position: relative;
  padding: 0.9rem 1.05rem 0.95rem 1.3rem;
  border-radius: 12px;
  background: color-mix(in srgb, var(--surface-hover) 42%, transparent);
  border: 1px solid color-mix(in srgb, var(--text-dim) 14%, var(--border));
  animation: card-in 0.4s ease both;
}

.note-card:nth-child(2) {
  animation-delay: 0.04s;
}

.note-card:nth-child(3) {
  animation-delay: 0.08s;
}

.note-card:nth-child(4) {
  animation-delay: 0.12s;
}

.note-card:nth-child(5) {
  animation-delay: 0.16s;
}

.note-card::before {
  content: '';
  position: absolute;
  left: 0.45rem;
  top: 50%;
  transform: translateY(-50%);
  width: 3px;
  height: 62%;
  border-radius: 2px;
  background: color-mix(in srgb, var(--accent2) 42%, transparent);
}

.note-card.fresh {
  border-color: color-mix(in srgb, var(--accent) 46%, var(--border));
  box-shadow: 0 4px 16px var(--accent-glow);
}

.note-card.fresh::before {
  height: 72%;
  background: linear-gradient(180deg, var(--accent), var(--accent2));
  box-shadow: 0 0 8px var(--accent-glow);
}

.note-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.6rem;
  margin-bottom: 0.35rem;
}

.note-date {
  font-size: 0.72rem;
  letter-spacing: 0.04em;
  color: var(--text-dim);
}

.note-new {
  font-size: 0.68rem;
  padding: 0.1rem 0.5rem;
  border-radius: 999px;
  color: var(--accent-ink);
  background: linear-gradient(120deg, var(--accent), var(--accent2));
  opacity: 0.92;
}

.note-text {
  font-size: 0.94rem;
  line-height: 1.75;
  white-space: pre-wrap;
  word-break: break-word;
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

/* === AI 有缘人留言 === */
.ai-row {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.2rem;
}

.btn-ai {
  padding: 0.6rem 1.5rem;
  border-radius: 999px;
  font-size: 0.9rem;
  font-weight: 600;
  color: var(--accent2);
  background: color-mix(in srgb, var(--accent2) 8%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent2) 36%, transparent);
  cursor: pointer;
  transition: transform 0.25s ease, box-shadow 0.25s ease, color 0.25s ease, background 0.25s ease;
}

.btn-ai:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 8px 20px color-mix(in srgb, var(--accent2) 26%, transparent);
  color: var(--text);
  background: color-mix(in srgb, var(--accent2) 14%, transparent);
}

.btn-ai:disabled {
  opacity: 0.6;
  cursor: wait;
}

.ai-line {
  margin-top: 1.2rem;
  padding: 1rem 1.2rem;
  border-left: 3px solid transparent;
  border-image: linear-gradient(180deg, var(--accent), var(--accent2)) 1;
  border-radius: 2px 12px 12px 2px;
  background: color-mix(in srgb, var(--surface-hover) 36%, transparent);
  animation: card-in 0.4s ease both;
}

.ai-line p {
  font-size: 1rem;
  line-height: 1.9;
  color: var(--text);
}

.ai-line footer {
  margin-top: 0.5rem;
  font-size: 0.76rem;
  text-align: right;
  color: var(--text-dim);
  font-style: normal;
}

/* === 响应式 === */
@media (max-width: 640px) {
  .top-tag {
    margin-bottom: 1.8rem;
  }

  .panel {
    padding: 1.35rem 1.1rem 1.4rem;
  }

  .seal-form {
    flex-direction: column;
    align-items: stretch;
  }

  .btn-seal {
    width: 100%;
    padding: 0.68rem 1rem;
  }

  .key-row {
    gap: 0.5rem;
  }

  .key-group {
    gap: 0.22rem;
  }

  .key-group kbd {
    min-width: 1.85rem;
    height: 1.85rem;
    font-size: 0.9rem;
  }

  .locked {
    padding: 2.2rem 1.2rem;
  }
}
</style>
