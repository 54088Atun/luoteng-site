<template>
  <template v-if="bootReady">
    <!-- 全站闭站：前台任意页面都由维护页接管（后台 /admin 保留，供管理员操作/登录） -->
    <MaintenanceView v-if="showMaintenance" />
    <template v-else>
      <div v-if="isAdminOnClosedSite" class="mnt-admin-flag">
        ⚠ 网站维护中 · 仅管理员可见
      </div>
      <component :is="layout" v-if="layout">
        <router-view v-slot="{ Component: ViewComponent }">
          <transition name="page" mode="out-in">
            <component :is="ViewComponent" v-if="ViewComponent" :key="route.path" />
          </transition>
        </router-view>
      </component>
      <router-view v-else />
      <AuthModal />
      <AnnouncementModal />
      <MaintenanceNotice />
      <ToastHost />
    </template>
  </template>
</template>

<script setup lang="ts">
import { computed, ref, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import DefaultLayout from '@/layouts/DefaultLayout.vue'
import MaintenanceView from '@/views/MaintenanceView.vue'
import { useAuthStore } from '@/stores/auth'
import { useSiteMeta } from '@/composables/useSiteMeta'
import { useMaintenance } from '@/composables/useMaintenance'
import AuthModal from '@/components/AuthModal.vue'
import AnnouncementModal from '@/components/AnnouncementModal.vue'
import MaintenanceNotice from '@/components/MaintenanceNotice.vue'
import ToastHost from '@/components/ToastHost.vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const mnt = useMaintenance()
const { state, load } = mnt
const bootReady = ref(false)

// 根据路由元信息切换布局；显式 null 表示不使用任何布局
const layout = computed(() => {
  if (route.meta.layout === null) return null
  return route.meta.layout || DefaultLayout
})

const isAdminArea = computed(() => route.path.startsWith('/admin'))

// 闭站时前台全量进入维护页；后台路径始终可用（含管理员登录页）
const showMaintenance = computed(
  () => state.closed && !state.adminBypass && !isAdminArea.value
)

// 管理员（可绕过）停留在前台时显示顶部提示条
const isAdminOnClosedSite = computed(
  () => state.closed && state.adminBypass && !isAdminArea.value
)

// 站点全局 meta（favicon / SEO）随后台配置同步
useSiteMeta()

// 彩蛋：全局 Konami 代码 ↑↑↓↓←→←→BA → 隐藏小页面
const KONAMI = ['ArrowUp', 'ArrowUp', 'ArrowDown', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'ArrowLeft', 'ArrowRight', 'b', 'a']
let konamiIdx = 0
function onKeydown(e: KeyboardEvent) {
  // 兼容非标准/合成事件：e.key 可能缺失（如某些浏览器扩展注入），直接忽略
  if (!e || typeof e.key !== 'string' || e.key === '') return
  const k = e.key.length === 1 ? e.key.toLowerCase() : e.key
  if (k === KONAMI[konamiIdx]) {
    konamiIdx++
    if (konamiIdx === KONAMI.length) {
      konamiIdx = 0
      if (!route.path.startsWith('/extras/secret') && !route.path.startsWith('/admin')) {
        window.scrollTo(0, 0)
        router.push('/extras/secret')
      }
    }
  } else {
    konamiIdx = k === 'ArrowUp' ? 1 : 0
  }
}

// 应用启动时检查登录态 + 拉取维护状态；每 15 秒轮询，后台开关即时生效
let mntTimer: ReturnType<typeof setInterval> | null = null
function onFocus() {
  load(true)
}

// 页面级维护仅限制普通访客；管理员/超管可正常预览（与全站闭站 bypass 一致）
const isMntBypass = () => ['super_admin', 'admin'].includes(auth.user?.role || '')

// 全局入口点击拦截：被维护开关关闭的页面入口不跳转，改为弹出「正在维护」提示
function onEntryClick(e: MouseEvent) {
  if (!state.ready || isMntBypass()) return
  const target = e.target as Element | null
  // 跳过维护提示弹窗内部与后台入口
  if (target?.closest('.pg-notice-mask')) return
  const link = target?.closest('a[href]') as HTMLAnchorElement | null
  if (!link) return
  const href = link.getAttribute('href') || ''
  // 外链 / 锚点 / 纯前端文件直接放行
  if (/^(https?:)?\/\//i.test(href) || href === '#' || href.startsWith('javascript:')) return

  let key = link.dataset?.mntKey || null
  if (!key) key = mnt.keyForHref(href)
  if (!key) return

  // 首页作品集区块整体关闭时，区块内卡片全部拦截
  if (link.closest('#gallery') && state.gallery === false) key = 'gallery'
  if (key === 'gallery') {
    if (state.gallery === false) {
      e.preventDefault()
      e.stopPropagation()
      mnt.openPageNotice('gallery')
    }
    return
  }
  if (!mnt.pageOpen(key)) {
    e.preventDefault()
    e.stopPropagation()
    mnt.openPageNotice(key)
  }
}

onMounted(async () => {
  auth.checkSession()
  await load()
  bootReady.value = true
  window.addEventListener('focus', onFocus)
  document.addEventListener('click', onEntryClick, true)
  document.addEventListener('keydown', onKeydown)
  mntTimer = setInterval(() => load(true), 15000)
})

onBeforeUnmount(() => {
  window.removeEventListener('focus', onFocus)
  document.removeEventListener('click', onEntryClick, true)
  document.removeEventListener('keydown', onKeydown)
  if (mntTimer) clearInterval(mntTimer)
})
</script>

<!-- 页面切换过渡（F-06）：柔和淡入 + 轻微上移，与全站动效基调一致 -->
<style>
.page-enter-active,
.page-leave-active {
  transition:
    opacity var(--dur-slow) var(--ease-soft),
    transform var(--dur-slow) var(--ease-soft);
  will-change: opacity, transform;
}

.page-enter-from {
  opacity: 0;
  transform: translateY(12px) scale(0.998);
}

.page-leave-to {
  opacity: 0;
  transform: translateY(-6px);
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

<style scoped>
.mnt-admin-flag {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 9990;
  text-align: center;
  padding: 6px;
  font-size: 13px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
}
</style>
