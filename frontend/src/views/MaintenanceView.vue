<template>
  <div class="mnt">
    <!-- 氛围背景 -->
    <div class="mnt-bg" aria-hidden="true">
      <span class="orb orb-a"></span>
      <span class="orb orb-b"></span>
      <span class="orb orb-c"></span>
      <span class="grid"></span>
    </div>

    <main class="mnt-body">
      <!-- 品牌 -->
      <header class="mnt-brand">
        <div class="mnt-logo">
          <img src="/images/logo2D.png" alt="陆筒分享" decoding="async" />
        </div>
        <div class="mnt-brand-text">
          <strong>陆筒分享</strong>
          <span>Luto Share</span>
        </div>
      </header>

      <!-- 主卡 -->
      <section class="mnt-card" :class="{ 'has-countdown': resumeTarget }">
        <div class="mnt-icon" aria-hidden="true">
          <svg viewBox="0 0 48 48" width="46" height="46" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
            <g class="gear">
              <circle cx="24" cy="24" r="7" />
              <path d="M24 4v6M24 38v6M4 24h6M38 24h6M10 10l4 4M34 34l4 4M38 10l-4 4M14 34l-4 4" />
            </g>
            <circle cx="24" cy="24" r="2.6" fill="currentColor" stroke="none" />
          </svg>
        </div>

        <p class="mnt-eyebrow">Scheduled Maintenance</p>
        <h1 class="mnt-title">网站升级维护中</h1>
        <p class="mnt-sub">系统正在进行优化，稍后即恢复访问</p>

        <!-- 自定义公告 -->
        <p v-if="state.announcement" class="mnt-announce">{{ state.announcement }}</p>

        <!-- 分段倒计时 -->
        <template v-if="resumeTarget">
          <div class="mnt-countdown" role="timer" :aria-label="`预计恢复倒计时 ${countdownText}`">
            <div v-for="seg in segments" :key="seg.label" class="cd-seg" :class="{ ghost: seg.ghost }">
              <span class="cd-num">{{ seg.value }}</span>
              <span class="cd-label">{{ seg.label }}</span>
            </div>
          </div>
          <p class="mnt-resume-line">
            预计恢复 <b>{{ resumeClock }}</b>
            <span class="mnt-dot"></span>
            <span>{{ countdownText }}</span>
          </p>
        </template>
        <p v-else class="mnt-resume-line idle">
          <span class="spinner" aria-hidden="true"></span>
          正在加紧处理，请稍候回来看看
        </p>

        <div class="mnt-actions">
          <router-link to="/" class="mnt-home">返回首页</router-link>
        </div>

        <!-- 等待间隙 · 公益轻量入口 -->
        <div class="welfare">
          <button type="button" class="welfare-toggle" :aria-expanded="welfareOpen" @click="welfareOpen = !welfareOpen">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.7-10-9.3C.4 8.6 2.3 5 5.7 5c2 0 3.4 1.1 4.3 2.5h4c.9-1.4 2.3-2.5 4.3-2.5 3.4 0 5.3 3.6 3.7 6.7C19.5 16.3 12 21 12 21z"/></svg>
            <span>{{ welfareOpen ? '收起公益信息' : '等待时，帮一个孩子回家' }}</span>
            <svg v-if="!welfareOpen" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><polyline points="6 9 12 15 18 9" /></svg>
          </button>
          <transition name="welfare">
            <div v-show="welfareOpen" class="welfare-panel">
              <p class="welfare-desc">您的一次转发，都可能点亮一个家庭团圆的希望。以下公益组织长期接收寻亲信息：</p>
              <div class="welfare-links">
                <a v-for="item in WELFARE" :key="item.url" :href="item.url" target="_blank" rel="noopener">{{ item.name }}</a>
              </div>
            </div>
          </transition>
        </div>
      </section>

      <footer class="mnt-foot">
        <p class="mnt-thanks">感谢您的理解与温情守候</p>
        <router-link v-if="!state.adminBypass" to="/admin/login" class="mnt-admin">管理员入口</router-link>
      </footer>
    </main>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useMaintenance } from '@/composables/useMaintenance'

const WELFARE = [
  { name: '宝贝回家寻亲网', url: 'https://www.baobeihuijia.com/' },
  { name: '让爱回家公益', url: 'https://www.rangaihuijia.com/' },
  { name: '腾讯联合公益', url: 'https://gongyi.qq.com/' },
  { name: '404寻亲计划', url: 'https://volunteer.cdn-go.cn/404/latest/404.html' }
]

const router = useRouter()
const { state, load } = useMaintenance()
const welfareOpen = ref(false)

const now = ref(Date.now())
let timer: ReturnType<typeof setInterval> | null = null

function parseDT(s?: string | null): Date | null {
  if (!s) return null
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/.exec(String(s))
  if (!m) return null
  const d = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0))
  return isNaN(d.getTime()) ? null : d
}

const resumeTarget = computed(() => parseDT(state.resumeAt))

const pad = (n: number): string => String(n).padStart(2, '0')

const segments = computed(() => {
  const t = resumeTarget.value
  if (!t) return []
  let ms = t.getTime() - now.value
  if (ms < 0) ms = 0
  const totalSec = Math.floor(ms / 1000)
  const d = Math.floor(totalSec / 86400)
  const h = Math.floor((totalSec % 86400) / 3600)
  const m = Math.floor((totalSec % 3600) / 60)
  const s = totalSec % 60
  const list = [
    { label: '天', value: pad(d), ghost: false },
    { label: '时', value: pad(h), ghost: false },
    { label: '分', value: pad(m), ghost: false },
    { label: '秒', value: pad(s), ghost: false }
  ]
  // 不足一天时弱化「天」格
  if (d <= 0) list[0].ghost = true
  return list
})

const resumeClock = computed(() => {
  const t = resumeTarget.value
  if (!t) return ''
  return `${pad(t.getHours())}:${pad(t.getMinutes())}`
})

const countdownText = computed(() => {
  const t = resumeTarget.value
  if (!t) return ''
  const ms = t.getTime() - now.value
  if (ms <= 0) return '即将恢复，请稍候'
  const mins = Math.max(1, Math.ceil(ms / 60000))
  if (mins >= 60) {
    const h = Math.floor(mins / 60)
    return h >= 24 ? `${Math.floor(h / 24)} 天 ${h % 24} 小时后` : `${h} 小时后`
  }
  return `${mins} 分钟后`
})

// 站点重新开放 → 自动回首页
let pollTimer: ReturnType<typeof setInterval> | null = null
async function tick(): Promise<void> {
  now.value = Date.now()
  await load(true)
  if (!state.closed) {
    router.replace('/')
  }
}

onMounted(async () => {
  await load(true)
  if (!state.closed) router.replace('/')
  timer = setInterval(() => { now.value = Date.now() }, 1000)
  pollTimer = setInterval(tick, 15000)
})

onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
  if (pollTimer) clearInterval(pollTimer)
})
</script>

<style scoped>
.mnt {
  position: fixed;
  inset: 0;
  z-index: 9999;
  overflow-y: auto;
  color: var(--text);
  background:
    radial-gradient(900px 420px at 12% 0%, color-mix(in srgb, var(--accent) 18%, transparent), transparent 60%),
    radial-gradient(820px 460px at 100% 100%, color-mix(in srgb, var(--accent2) 18%, transparent), transparent 55%),
    var(--bg);
}

/* 氛围光斑 + 细网格 */
.mnt-bg {
  position: absolute;
  inset: 0;
  overflow: hidden;
  pointer-events: none;
}

.orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(10px);
  opacity: 0.5;
}

.orb-a {
  width: 340px;
  height: 340px;
  left: -90px;
  top: -90px;
  background: radial-gradient(circle, color-mix(in srgb, var(--accent) 45%, transparent), transparent 70%);
  animation: float 11s ease-in-out infinite;
}

.orb-b {
  width: 300px;
  height: 300px;
  right: -80px;
  bottom: -80px;
  background: radial-gradient(circle, color-mix(in srgb, var(--accent2) 40%, transparent), transparent 70%);
  animation: float 13s ease-in-out infinite reverse;
}

.orb-c {
  width: 160px;
  height: 160px;
  left: 58%;
  top: 12%;
  background: radial-gradient(circle, color-mix(in srgb, var(--accent) 30%, transparent), transparent 70%);
  animation: float 9s ease-in-out infinite;
}

@keyframes float {
  0%, 100% { transform: translate(0, 0) scale(1); }
  50% { transform: translate(26px, -20px) scale(1.06); }
}

.grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, var(--text) 5%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, var(--text) 5%, transparent) 1px, transparent 1px);
  background-size: 42px 42px;
  mask-image: radial-gradient(ellipse at center, color-mix(in srgb, var(--text) 70%, transparent), transparent 80%);
  -webkit-mask-image: radial-gradient(ellipse at center, color-mix(in srgb, var(--text) 70%, transparent), transparent 80%);
}

.mnt-body {
  position: relative;
  min-height: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 1.4rem 1rem 1.2rem;
}

.mnt-brand {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: auto 0 1.4rem;
}

.mnt-logo img {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  object-fit: cover;
  box-shadow: 0 4px 16px -4px var(--accent-glow);
  border: 2px solid color-mix(in srgb, var(--accent) 30%, transparent);
}

.mnt-brand-text {
  display: flex;
  flex-direction: column;
  line-height: 1.25;
}

.mnt-brand-text strong {
  font-size: 1.02rem;
  color: var(--text);
}

.mnt-brand-text span {
  font-size: 0.68rem;
  letter-spacing: 2px;
  color: var(--text-dim);
  text-transform: uppercase;
}

/* 玻璃主卡 */
.mnt-card {
  width: 100%;
  max-width: 640px;
  padding: 2.2rem 1.8rem 1.6rem;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
  text-align: center;
}

.mnt-icon {
  width: 76px;
  height: 76px;
  margin: 0 auto 1rem;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 22px;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 20%, transparent);
}

.gear {
  transform-origin: center;
  animation: spin 9s linear infinite;
}

@keyframes spin {
  to { transform: rotate(360deg); }
}

.mnt-eyebrow {
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 4px;
  text-transform: uppercase;
  color: var(--accent2);
  margin-bottom: 0.4rem;
}

.mnt-title {
  font-size: 1.85rem;
  font-weight: 800;
  color: var(--text);
  letter-spacing: 1px;
}

.mnt-sub {
  margin-top: 0.5rem;
  font-size: 0.96rem;
  color: var(--text-dim);
}

.mnt-announce {
  margin: 1rem auto 0;
  max-width: 480px;
  font-size: 0.9rem;
  color: var(--text);
  background: color-mix(in srgb, var(--accent2) 8%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent2) 22%, transparent);
  border-radius: 14px;
  padding: 0.65rem 1rem;
  line-height: 1.7;
  word-break: break-word;
}

/* 分段倒计时 */
.mnt-countdown {
  display: flex;
  justify-content: center;
  gap: 12px;
  margin: 1.5rem auto 0.9rem;
}

.cd-seg {
  min-width: 68px;
  padding: 0.7rem 0.4rem 0.55rem;
  border-radius: 16px;
  background: color-mix(in srgb, var(--bg) 72%, transparent);
  border: 1px solid var(--border);
  transition: opacity 0.3s;
}

.cd-seg.ghost {
  opacity: 0.32;
}

.cd-num {
  display: block;
  font-size: 1.9rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: 1px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  line-height: 1.1;
}

.cd-label {
  display: block;
  margin-top: 2px;
  font-size: 0.72rem;
  color: var(--text-dim);
}

.mnt-resume-line {
  font-size: 0.9rem;
  color: var(--text-dim);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
}

.mnt-resume-line b {
  color: var(--text);
  font-size: 1.05rem;
  font-variant-numeric: tabular-nums;
}

.mnt-dot {
  width: 3px;
  height: 3px;
  border-radius: 50%;
  background: var(--text-dim);
}

.mnt-resume-line.idle {
  margin-top: 1.4rem;
  gap: 10px;
}

.spinner {
  width: 14px;
  height: 14px;
  border-radius: 50%;
  border: 2px solid var(--border);
  border-top-color: var(--accent);
  animation: spin 0.9s linear infinite;
}

.mnt-actions {
  display: flex;
  justify-content: center;
  margin-top: 1.4rem;
}

.mnt-home {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 180px;
  min-height: 46px;
  padding: 0 1.8rem;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  box-shadow: 0 12px 28px -14px var(--accent-glow);
  font-size: 0.95rem;
  font-weight: 700;
  text-decoration: none;
  transition:
    transform var(--dur-base) var(--ease-soft),
    box-shadow var(--dur-base) var(--ease-soft);
}

.mnt-home:hover {
  transform: translateY(-2px);
  box-shadow: 0 16px 32px -14px var(--accent-glow);
}

/* 公益 */
.welfare {
  margin-top: 1.5rem;
  border-top: 1px dashed var(--border);
  padding-top: 0.8rem;
}

.welfare-toggle {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: none;
  border: none;
  font-size: 0.82rem;
  font-weight: 600;
  color: var(--accent2);
  cursor: pointer;
  padding: 4px 8px;
  border-radius: 999px;
  transition: background 0.2s;
}

.welfare-toggle:hover {
  background: color-mix(in srgb, var(--accent2) 10%, transparent);
}

.welfare-panel {
  margin-top: 0.8rem;
  padding: 0.9rem 1rem;
  border-radius: 16px;
  background: color-mix(in srgb, var(--bg) 70%, transparent);
  border: 1px solid var(--border);
}

.welfare-desc {
  font-size: 0.82rem;
  color: var(--text-dim);
  line-height: 1.7;
  margin-bottom: 0.7rem;
}

.welfare-links {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 8px;
}

.welfare-links a {
  font-size: 0.8rem;
  font-weight: 600;
  color: var(--accent);
  text-decoration: none;
  border: 1px solid color-mix(in srgb, var(--accent) 30%, transparent);
  padding: 0.35rem 0.8rem;
  border-radius: 999px;
  transition: all 0.2s;
}

.welfare-links a:hover {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
}

.welfare-enter-active,
.welfare-leave-active {
  transition: opacity 0.25s ease, transform 0.25s ease;
}

.welfare-enter-from,
.welfare-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

.mnt-foot {
  margin: 0 0 auto;
  padding-top: 1.4rem;
  text-align: center;
}

.mnt-thanks {
  font-size: 0.88rem;
  color: var(--text-dim);
  letter-spacing: 3px;
  margin-bottom: 0.6rem;
}

.mnt-admin {
  font-size: 0.76rem;
  color: var(--text-dim);
  text-decoration: none;
  border-bottom: 1px dashed var(--border);
  padding-bottom: 1px;
}

.mnt-admin:hover {
  color: var(--accent);
  border-color: var(--accent);
}

.mnt-home:focus-visible,
.welfare-toggle:focus-visible,
.welfare-links a:focus-visible,
.mnt-admin:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 3px;
}

@media (max-width: 520px) {
  .mnt-card {
    padding: 1.6rem 1rem 1.2rem;
  }
  .mnt-title {
    font-size: 1.45rem;
  }
  .mnt-home {
    width: 100%;
  }
  .cd-seg {
    min-width: 56px;
  }
  .cd-num {
    font-size: 1.5rem;
  }
  .mnt-countdown {
    gap: 8px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .gear,
  .orb,
  .spinner {
    animation: none;
  }

  .mnt-home,
  .welfare-toggle,
  .welfare-links a {
    transition: none;
  }

  .mnt-home:hover {
    transform: none;
  }
}
</style>
