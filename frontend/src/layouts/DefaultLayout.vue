<template>
  <div class="app-wrapper">
    <div class="bg-particles"></div>
    <!-- 背景烟花：仅氛围型页面启用（专注页/游戏页排除） -->
    <Fireworks :active="ambientFireworks" />
    <NavBar />
    <main class="main-content" :class="{ 'main-content--wide': isWideLayout }">
      <!-- 页面切换过渡（F-06）：直接渲染匹配路由组件，保证过渡可靠触发 -->
      <transition name="page" mode="out-in">
        <component :is="viewComponent" v-if="viewComponent" :key="route.path" />
      </transition>
    </main>
    <FooterBar />
    <MobileTabBar />
    <ChatBot />
    <BackToTop />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import NavBar from '@/components/NavBar.vue'
import FooterBar from '@/components/FooterBar.vue'
import MobileTabBar from '@/components/MobileTabBar.vue'
import ChatBot from '@/components/ChatBot.vue'
import BackToTop from '@/components/BackToTop.vue'
import Fireworks from '@/components/Fireworks.vue'

const route = useRoute()

// 前台各路由均为单层记录，取匹配链末端组件的 default 导出
const viewComponent = computed(() => {
  const matched = route.matched
  const last = matched[matched.length - 1]
  return (last && last.components && last.components.default) || null
})

// 主页为编辑式全宽版式（自带 1440 版心与左右留白），需脱离全局窄容器；
// 其余页面保持原有 1100px 居中容器不变。
const isWideLayout = computed(() => route.path === '/')

// 背景烟花开关：需要专注/安静/游戏操作体验的页面关闭，其余氛围型页面开启
const AMBIENT_EXCLUDE = ['/games', '/extras/rain', '/admin']
const ambientFireworks = computed(() => {
  const p = route.path
  return !AMBIENT_EXCLUDE.some((prefix) => p.startsWith(prefix))
})

// ---- 卡片 spotlight：鼠标在 .fx-card 上移动时写入 --mx/--my，供全局光晕使用 ----
// 事件委托 + 仅 hover 设备注册，避免触摸设备与减少动效偏好下的无效开销
let spotlightHandler: ((_e: PointerEvent) => void) | null = null

onMounted(() => {
  const canHover = window.matchMedia && window.matchMedia('(hover: hover)').matches
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (!canHover || reduceMotion) return

  spotlightHandler = (e: PointerEvent) => {
    const target = e.target as Element | null
    const card = target && target.closest ? (target.closest('.fx-card') as HTMLElement | null) : null
    if (!card) return
    const rect = card.getBoundingClientRect()
    card.style.setProperty('--mx', `${e.clientX - rect.left}px`)
    card.style.setProperty('--my', `${e.clientY - rect.top}px`)
  }
  document.addEventListener('pointermove', spotlightHandler, { passive: true })
})

onUnmounted(() => {
  if (spotlightHandler) {
    document.removeEventListener('pointermove', spotlightHandler)
    spotlightHandler = null
  }
})
</script>

<style scoped>
.app-wrapper {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  position: relative;
}

.main-content {
  flex: 1;
  padding: 2rem 1rem;
  max-width: 1100px;
  width: 100%;
  margin: 0 auto;
}

/* 主页：全宽承载编辑式栅格，内边距与版心由页面自身控制 */
.main-content--wide {
  max-width: none;
  margin: 0;
  padding: 0;
}

@media (max-width: 768px) {
  .main-content {
    padding: 1rem 0.75rem 2rem;
  }

  .main-content--wide {
    padding: 0;
  }
}

/* 移动端固定四格 tab：在整个文档流末尾补等高空间，保证页脚最后一行不被遮挡 */
@media (max-width: 639px) {
  .app-wrapper {
    padding-bottom: calc(var(--mobile-tabbar-height, 64px) + env(safe-area-inset-bottom));
  }
}
</style>
