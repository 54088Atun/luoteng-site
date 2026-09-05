<template>
  <transition name="mnt-fade">
    <div v-if="blocked" class="mnt-page">
      <div class="mnt-inner">
        <header class="mnt-head">
          <img src="/images/logo2D.png" alt="陆筒工作室" class="mnt-logo" />
          <span class="mnt-brand">陆筒工作室<small>Luto Studio</small></span>
        </header>

        <section class="mnt-card">
          <div class="mnt-title-row">
            <svg class="mnt-cog" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            <h1 class="mnt-title">网站升级维护中</h1>
          </div>
          <p class="mnt-sub">系统正在进行优化，稍后即恢复访问</p>

          <p v-if="state.announcement" class="mnt-announce">{{ state.announcement }}</p>

          <div class="mnt-divider"><span></span></div>

          <!-- 爱心公益区（参考 404 寻亲计划模式：等待间隙帮助扩散寻亲信息） -->
          <div class="love-block">
            <div class="love-title">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.7-10-9.3C.4 8.6 2.3 5 5.7 5c2 0 3.4 1.1 4.3 2.5h4c.9-1.4 2.3-2.5 4.3-2.5 3.4 0 5.3 3.6 3.7 6.7C19.5 16.3 12 21 12 21z"/></svg>
              传递爱心 · 寻找走失儿童
            </div>
            <p class="love-desc">
              在我们短暂分别的这几分钟里，您可以帮助扩散寻亲信息。<br />
              您的每一次关注，都可能是一个家庭团圆的希望。
            </p>
            <div class="love-links">
              <a
                v-for="item in WELFARE"
                :key="item.url"
                :href="item.url"
                target="_blank"
                rel="noopener"
                class="love-btn"
              >{{ item.name }}</a>
            </div>
          </div>

          <!-- 预计恢复时间 -->
          <div v-if="resumeTime" class="mnt-resume">
            <span class="resume-label">预计恢复时间</span>
            <span class="resume-time">{{ resumeTime }}</span>
            <span class="resume-count">{{ countdownText }}</span>
          </div>
        </section>

        <footer class="mnt-foot">
          <p class="mnt-thanks">感谢您的理解与温情守候</p>
          <router-link to="/admin/login" class="mnt-admin">管理员入口</router-link>
        </footer>
      </div>
    </div>
  </transition>
</template>

<script setup>
import { computed, ref, onMounted, onBeforeUnmount } from 'vue'
import { useMaintenance } from '@/composables/useMaintenance.js'

// 公益寻亲链接（参考 404 寻亲计划）
const WELFARE = [
  { name: '宝贝回家寻亲网', url: 'https://www.baobeihuijia.com/' },
  { name: '让爱回家公益', url: 'https://www.rangaihuijia.com/' },
  { name: '腾讯联合公益', url: 'https://gongyi.qq.com/' },
  { name: '404寻亲计划', url: 'https://volunteer.cdn-go.cn/404/latest/404.html' }
]

const { state, load, siteBlocked } = useMaintenance()
const blocked = computed(() => siteBlocked())

const now = ref(Date.now())
let timer = null

// 解析 'YYYY-MM-DD HH:MM:SS'（兼容 Safari：不用 new Date(str)）
function parseDT(s) {
  if (!s) return null
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/.exec(String(s))
  if (!m) return null
  const d = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0))
  return isNaN(d.getTime()) ? null : d
}

const target = computed(() => parseDT(state.resumeAt))

// 预计恢复时刻 HH:MM
const resumeTime = computed(() => {
  if (!target.value) return ''
  const h = String(target.value.getHours()).padStart(2, '0')
  const min = String(target.value.getMinutes()).padStart(2, '0')
  return `${h}:${min}`
})

// 剩余时间文案
const countdownText = computed(() => {
  if (!target.value) return ''
  const remainMs = target.value.getTime() - now.value
  if (remainMs <= 0) return '即将恢复，请稍候刷新'
  const mins = Math.max(1, Math.ceil(remainMs / 60000))
  if (mins >= 60) {
    const h = Math.floor(mins / 60)
    const m = mins % 60
    return m ? `约剩 ${h} 小时 ${m} 分` : `约剩 ${h} 小时`
  }
  return `约剩 ${mins} 分钟`
})

onMounted(() => {
  load()
  timer = setInterval(() => { now.value = Date.now() }, 30000)
})

onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
})
</script>

<style scoped>
/* 全屏维护页：不透出背后的站点内容，视觉上等同独立页面 */
.mnt-page {
  position: fixed;
  inset: 0;
  z-index: 10000;
  overflow-y: auto;
  background:
    radial-gradient(1200px 500px at 15% -5%, rgba(255, 190, 150, 0.35), transparent 60%),
    radial-gradient(900px 480px at 110% 15%, rgba(255, 214, 170, 0.4), transparent 55%),
    linear-gradient(160deg, #fdf6ec 0%, #fbf0e6 45%, #f8e9dd 100%);
}

.mnt-inner {
  min-height: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 1.6rem 1rem 1.4rem;
}

/* 顶部品牌 */
.mnt-head {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 1.6rem;
}

.mnt-logo {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  object-fit: cover;
  border: 2px solid rgba(255, 255, 255, 0.8);
  box-shadow: 0 2px 8px rgba(160, 100, 60, 0.18);
}

.mnt-brand {
  font-size: 1.05rem;
  font-weight: 700;
  color: #6b4a35;
  display: flex;
  flex-direction: column;
  line-height: 1.2;
}

.mnt-brand small {
  font-size: 0.68rem;
  font-weight: 600;
  color: #b08a68;
  letter-spacing: 1px;
}

/* 主卡片 */
.mnt-card {
  width: 100%;
  max-width: 620px;
  background: rgba(255, 253, 250, 0.92);
  border: 1px solid rgba(214, 160, 120, 0.35);
  border-radius: 22px;
  padding: 1.9rem 1.7rem 1.6rem;
  box-shadow: 0 18px 50px -18px rgba(140, 80, 40, 0.28);
  text-align: center;
}

.mnt-title-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
}

.mnt-cog {
  color: #d98b4f;
  animation: mnt-spin 8s linear infinite;
}

@keyframes mnt-spin {
  to { transform: rotate(360deg); }
}

.mnt-title {
  font-size: 1.65rem;
  font-weight: 800;
  color: #4c3626;
  margin: 0;
  letter-spacing: 1px;
}

.mnt-sub {
  margin: 0.55rem 0 0;
  font-size: 0.98rem;
  color: #8a6a52;
}

.mnt-announce {
  margin: 0.9rem 0 0;
  font-size: 0.9rem;
  color: #6e513b;
  background: #fbeedf;
  border: 1px solid #f0d6b8;
  border-radius: 12px;
  padding: 0.6rem 0.9rem;
  line-height: 1.7;
  word-break: break-word;
}

.mnt-divider {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 1.15rem 0;
}

.mnt-divider::before,
.mnt-divider::after {
  content: '';
  flex: 1;
  height: 1px;
  background: #edd9c4;
}

.mnt-divider span {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #e0a46e;
}

/* 爱心公益区 */
.love-block {
  background: linear-gradient(160deg, #fff5f0, #ffece2);
  border: 1px solid #ffd3c0;
  border-radius: 16px;
  padding: 1.1rem 1.1rem 1.2rem;
}

.love-title {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 1.08rem;
  font-weight: 800;
  color: #d5543e;
}

.love-title svg {
  color: #e2604a;
}

.love-desc {
  font-size: 0.88rem;
  color: #9a5f4b;
  line-height: 1.85;
  margin: 0.5rem 0 0.85rem;
}

.love-links {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 8px;
}

.love-btn {
  display: inline-block;
  font-size: 0.82rem;
  font-weight: 600;
  color: #fff;
  background: linear-gradient(135deg, #e5664d, #d5543e);
  padding: 0.45rem 0.85rem;
  border-radius: 999px;
  text-decoration: none;
  box-shadow: 0 3px 10px -2px rgba(213, 84, 62, 0.5);
  transition: transform 0.2s, box-shadow 0.2s;
}

.love-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 16px -2px rgba(213, 84, 62, 0.6);
}

/* 预计恢复 */
.mnt-resume {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-top: 1.1rem;
  font-size: 0.88rem;
}

.resume-label {
  color: #8a6a52;
}

.resume-time {
  font-size: 1.25rem;
  font-weight: 800;
  color: #4c3626;
  font-variant-numeric: tabular-nums;
}

.resume-count {
  color: #d5543e;
  font-weight: 600;
  background: #fff0ea;
  border: 1px solid #ffd9cb;
  padding: 0.2rem 0.7rem;
  border-radius: 999px;
  font-variant-numeric: tabular-nums;
}

/* 底部 */
.mnt-foot {
  margin-top: auto;
  padding-top: 1.6rem;
  text-align: center;
}

.mnt-thanks {
  font-size: 0.92rem;
  color: #9a7a5e;
  letter-spacing: 2px;
  margin: 0 0 0.5rem;
}

.mnt-admin {
  font-size: 0.78rem;
  color: #b08a68;
  text-decoration: none;
  border-bottom: 1px dashed #d0b094;
  padding-bottom: 1px;
}

.mnt-admin:hover {
  color: #d5543e;
  border-color: #d5543e;
}

.mnt-fade-enter-active,
.mnt-fade-leave-active {
  transition: opacity 0.3s ease;
}

.mnt-fade-enter-from,
.mnt-fade-leave-to {
  opacity: 0;
}

@media (max-width: 520px) {
  .mnt-card {
    padding: 1.3rem 1rem 1.2rem;
    border-radius: 18px;
  }
  .mnt-title {
    font-size: 1.35rem;
  }
  .love-desc br {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .mnt-cog {
    animation: none;
  }
}
</style>
