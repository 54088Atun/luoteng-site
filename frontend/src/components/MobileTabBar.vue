<template>
  <nav class="mobile-tabbar" aria-label="移动端主导航">
    <RouterLink
      v-for="tab in tabs"
      :key="tab.key"
      :to="tab.to"
      class="mobile-tabbar__item"
      :class="{ 'is-active': isActive(tab) }"
      :aria-current="isActive(tab) ? 'page' : undefined"
    >
      <svg class="mobile-tabbar__icon" viewBox="0 0 24 24" width="23" height="23" fill="none" aria-hidden="true">
        <template v-if="tab.key === 'assets'">
          <rect x="3.5" y="4.5" width="17" height="15" rx="3" stroke="currentColor" stroke-width="1.9" />
          <circle cx="8.6" cy="9.4" r="1.5" fill="currentColor" />
          <path d="m4.5 17 4.4-4.2 3.3 3.1 2.7-2.4 4.6 4.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
        </template>
        <template v-else-if="tab.key === 'kb'">
          <path d="M4.5 5.8A2.8 2.8 0 0 1 7.3 3H20v15.5H7.4a2.9 2.9 0 0 0-2.9 2.9V5.8Z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" />
          <path d="M4.5 18.4A2.9 2.9 0 0 1 7.4 15.5H20" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
          <path d="M8.2 7.2h7.5M8.2 10.4h5.2" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
        </template>
        <template v-else-if="tab.key === 'extras'">
          <path d="M12 3.8 13.9 9l5.2 1.9-5.2 1.9L12 18l-1.9-5.2L4.9 10.9 10.1 9 12 3.8Z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" />
          <path d="M18.4 15.6 19.2 18l2.4.8-2.4.8-.8 2.4-.8-2.4-2.4-.8 2.4-.8.8-2.4Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
        </template>
        <template v-else>
          <circle cx="12" cy="8" r="3.6" stroke="currentColor" stroke-width="1.9" />
          <path d="M5.2 20a6.8 6.8 0 0 1 13.6 0" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
        </template>
      </svg>
      <span class="mobile-tabbar__label">{{ tab.label }}</span>
      <span class="mobile-tabbar__dot" aria-hidden="true"></span>
    </RouterLink>
  </nav>
</template>

<script setup lang="ts">
import { useRoute } from 'vue-router'

type TabKey = 'assets' | 'kb' | 'extras' | 'profile'

interface MobileTab {
  key: TabKey
  label: string
  to: string
  /** 前缀匹配；“我的”同时承接消息中心等个人子路径 */
  prefixes: string[]
}

const route = useRoute()

const tabs: MobileTab[] = [
  { key: 'assets', label: '素材', to: '/assets', prefixes: ['/assets'] },
  { key: 'kb', label: '知识', to: '/kb', prefixes: ['/kb'] },
  { key: 'extras', label: '小玩意', to: '/extras', prefixes: ['/extras'] },
  { key: 'profile', label: '我的', to: '/profile', prefixes: ['/profile', '/messages'] }
]

function isActive(tab: MobileTab): boolean {
  const path = route.path
  return tab.prefixes.some((prefix) => path === prefix || path.startsWith(`${prefix}/`))
}
</script>

<style>
/* 供布局、聊天浮球、回到顶部与详情操作条共享同一个移动端底栏高度 */
:root {
  --mobile-tabbar-height: 64px;
}

@media (min-width: 640px) {
  :root {
    --mobile-tabbar-height: 0px;
  }
}
</style>

<style scoped>
.mobile-tabbar {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 90;
  display: none;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  height: calc(var(--mobile-tabbar-height) + env(safe-area-inset-bottom));
  padding-bottom: env(safe-area-inset-bottom);
  border-top: 1px solid var(--glass-line);
  background:
    linear-gradient(180deg, color-mix(in srgb, var(--surface) 82%, transparent) 0%, color-mix(in srgb, var(--bg) 94%, transparent) 100%);
  box-shadow: 0 -18px 48px -30px rgba(0, 0, 0, 0.85);
  -webkit-backdrop-filter: blur(20px) saturate(155%);
  backdrop-filter: blur(20px) saturate(155%);
}

.mobile-tabbar__item {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  min-width: 0;
  min-height: 48px;
  padding: 7px 4px 5px;
  color: var(--text-dim);
  text-decoration: none;
  -webkit-tap-highlight-color: transparent;
  transition:
    color var(--dur-fast, 160ms) var(--ease-out, ease),
    transform var(--dur-fast, 160ms) var(--ease-out, ease);
}

.mobile-tabbar__item:active {
  transform: scale(0.96);
}

.mobile-tabbar__icon {
  flex: 0 0 auto;
}

.mobile-tabbar__label {
  overflow: hidden;
  max-width: 100%;
  font-size: 11px;
  font-weight: 700;
  line-height: 1.1;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mobile-tabbar__dot {
  position: absolute;
  top: 4px;
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: var(--accent);
  opacity: 0;
  transform: translateY(3px);
  transition:
    opacity var(--dur-fast, 160ms) var(--ease-out, ease),
    transform var(--dur-fast, 160ms) var(--ease-out, ease);
  box-shadow: 0 0 10px color-mix(in srgb, var(--accent) 80%, transparent);
}

.mobile-tabbar__item.is-active {
  color: var(--accent);
}

.mobile-tabbar__item.is-active .mobile-tabbar__label {
  font-weight: 900;
}

.mobile-tabbar__item.is-active .mobile-tabbar__dot {
  opacity: 1;
  transform: translateY(0);
}

.mobile-tabbar__item:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: -3px;
  border-radius: var(--radius-md, 14px);
}

@media (max-width: 639px) {
  .mobile-tabbar {
    display: grid;
  }
}

@media (prefers-reduced-motion: reduce) {
  .mobile-tabbar__item,
  .mobile-tabbar__dot {
    transition: none;
  }

  .mobile-tabbar__item:active {
    transform: none;
  }
}
</style>
