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
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import NavBar from '@/components/NavBar.vue'
import FooterBar from '@/components/FooterBar.vue'
import ChatBot from '@/components/ChatBot.vue'
import BackToTop from '@/components/BackToTop.vue'

const route = useRoute()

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
