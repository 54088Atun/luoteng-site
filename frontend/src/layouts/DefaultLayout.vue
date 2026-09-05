<template>
  <div class="app-wrapper">
    <div class="bg-particles"></div>
    <NavBar />
    <main class="main-content">
      <!-- 页面切换过渡（F-06）：直接渲染匹配路由组件，保证过渡可靠触发 -->
      <transition name="page" mode="out-in">
        <component :is="viewComponent" v-if="viewComponent" :key="route.path" />
      </transition>
    </main>
    <FooterBar />
    <ChatBot />
    <BackToTop />
    <MaintenanceOverlay />
  </div>
</template>

<script setup>
import { computed, onMounted, onBeforeUnmount } from 'vue'
import { useRoute } from 'vue-router'
import NavBar from '@/components/NavBar.vue'
import FooterBar from '@/components/FooterBar.vue'
import ChatBot from '@/components/ChatBot.vue'
import BackToTop from '@/components/BackToTop.vue'
import MaintenanceOverlay from '@/components/MaintenanceOverlay.vue'
import { useMaintenance } from '@/composables/useMaintenance.js'

const route = useRoute()
const { load } = useMaintenance()

// 进入前台即拉取一次闭站 / 维护开关状态（幂等，模块级缓存）
// 窗口重新聚焦 + 30s 轮询强刷，保证后台开关在前台及时生效
let mntTimer = null
onMounted(() => {
  load()
  window.addEventListener('focus', onFocusRefresh)
  mntTimer = setInterval(() => load(true), 30000)
})

onBeforeUnmount(() => {
  window.removeEventListener('focus', onFocusRefresh)
  if (mntTimer) clearInterval(mntTimer)
})

function onFocusRefresh() {
  load(true)
}

// 前台各路由均为单层记录，取匹配链末端组件的 default 导出
const viewComponent = computed(() => {
  const matched = route.matched
  const last = matched[matched.length - 1]
  return (last && last.components && last.components.default) || null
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

@media (max-width: 768px) {
  .main-content {
    padding: 1rem 0.75rem 2rem;
  }
}
</style>
