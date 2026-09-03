<template>
  <component :is="layout" v-if="layout">
    <router-view />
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
import AuthModal from '@/components/AuthModal.vue'
import AnnouncementModal from '@/components/AnnouncementModal.vue'

const route = useRoute()
const auth = useAuthStore()

// 根据路由元信息切换布局；显式 null 表示不使用任何布局
const layout = computed(() => {
  if (route.meta.layout === null) return null
  return route.meta.layout || DefaultLayout
})

// 应用启动时检查登录态
onMounted(() => {
  auth.checkSession()
})
</script>
