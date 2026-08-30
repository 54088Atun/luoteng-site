<template>
  <component :is="layout">
    <router-view />
  </component>
  <AuthModal />
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import DefaultLayout from '@/layouts/DefaultLayout.vue'
import { useAuthStore } from '@/stores/auth.js'
import AuthModal from '@/components/AuthModal.vue'

const route = useRoute()
const auth = useAuthStore()

// 根据路由元信息切换布局，后续可扩展 AdminLayout / AuthLayout
const layout = computed(() => route.meta.layout || DefaultLayout)

// 应用启动时检查登录态
onMounted(() => {
  auth.checkSession()
})
</script>