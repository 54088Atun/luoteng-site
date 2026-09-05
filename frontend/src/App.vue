<template>
  <component :is="layout" v-if="layout">
    <router-view v-slot="{ Component: ViewComponent }">
      <transition name="page" mode="out-in" @before-leave="onTl('leave')" @before-enter="onTl('enter')" @after-leave="onTl('after-leave')" @after-enter="onTl('after-enter')">
        <component :is="ViewComponent" v-if="ViewComponent" :key="route.path" />
      </transition>
    </router-view>
  </component>
  <router-view v-else />
  <AuthModal />
  <AnnouncementModal />
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import DefaultLayout from '@/layouts/DefaultLayout.vue'
import { useAuthStore } from '@/stores/auth.js'
import { useSiteMeta } from '@/composables/useSiteMeta.js'
import AuthModal from '@/components/AuthModal.vue'
import AnnouncementModal from '@/components/AnnouncementModal.vue'

const route = useRoute()
const auth = useAuthStore()

// 根据路由元信息切换布局；显式 null 表示不使用任何布局
const layout = computed(() => {
  if (route.meta.layout === null) return null
  return route.meta.layout || DefaultLayout
})

// 站点全局 meta（favicon / SEO）随后台配置同步
useSiteMeta()

// 应用启动时检查登录态
onMounted(() => {
  auth.checkSession()
})
</script>

<!-- 页面切换过渡（F-06）：柔和淡入 + 轻微上移，与全站动效基调一致 -->
<style>
.page-enter-active,
.page-leave-active {
  transition: opacity 0.18s ease-out, transform 0.18s ease-out;
  will-change: opacity, transform;
}

.page-enter-from {
  opacity: 0;
  transform: translateY(8px);
}

.page-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

@media (prefers-reduced-motion: reduce) {
  .page-enter-active,
  .page-leave-active {
    transition: none;
    will-change: auto;
  }

  .page-enter-from,
  .page-leave-to {
    opacity: 1;
    transform: none;
  }
}
</style>
