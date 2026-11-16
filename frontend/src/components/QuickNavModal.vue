<template>
  <!-- 快捷导航触发按钮（放于主导航栏，F-09 Command+K） -->
  <button
    class="quick-trigger"
    type="button"
    aria-label="快捷导航 (Ctrl/⌘ + K)"
    :title="'快捷导航 ' + hintText"
    @click="open = true"
  >
    <svg class="quick-trigger-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <circle cx="11" cy="11" r="7"></circle>
      <line x1="21" y1="21" x2="16.5" y2="16.5"></line>
    </svg>
    <kbd v-if="!isTouch" class="quick-trigger-kbd">{{ hintText }}</kbd>
  </button>

  <!-- 搜索面板 -->
  <Teleport to="body">
    <Transition name="qn">
      <div v-if="open" class="qn-root" role="dialog" aria-modal="true" aria-label="快捷导航" @keydown.stop>
        <div class="qn-mask" @click="close"></div>
        <div class="qn-panel" role="search">
          <div class="qn-input-wrap">
            <svg class="qn-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="11" cy="11" r="7"></circle>
              <line x1="21" y1="21" x2="16.5" y2="16.5"></line>
            </svg>
            <input
              ref="inputEl"
              v-model="query"
              class="qn-input"
              type="text"
              placeholder="搜索页面、素材或知识…"
              aria-label="搜索页面"
              autocomplete="off"
              spellcheck="false"
              @keydown="onInputKeydown"
              @input="activeIndex = 0"
            />
            <button class="qn-esc" type="button" aria-label="关闭" @click="close">Esc</button>
          </div>

          <ul class="qn-list" role="listbox" aria-label="搜索结果">
            <li v-if="searchLoading" class="qn-loading">正在搜索内容…</li>
            <li v-if="!entries.length && !searchLoading" class="qn-empty">
              {{ query.trim() ? '没有匹配的页面或内容' : '试试「作品」「游戏」「日志」' }}
            </li>
            <li
              v-for="(item, i) in entries"
              :key="item.key"
              role="option"
              :aria-selected="i === activeIndex"
              :class="['qn-item', { active: i === activeIndex }]"
              @mouseenter="activeIndex = i"
              @mousedown.prevent="go(item)"
            >
              <span class="qn-item-icon" aria-hidden="true">{{ item.icon }}</span>
              <span class="qn-item-text">
                <!-- 只对本组件内静态 NAV_ITEMS 的 name 做高亮；highlight() 除插入固定 <mark> 标签外不引入任何外部输入 -->
                <!-- eslint-disable-next-line vue/no-v-html -->
                <span v-if="item.kind === 'nav'" class="qn-item-name" v-html="highlight(item.title)"></span>
                <span v-else class="qn-item-name">{{ item.title }}</span>
                <span class="qn-item-en">{{ item.subtitle }}</span>
              </span>
              <span class="qn-item-key">{{ item.kind === 'nav' ? '↵' : item.kind === 'asset' ? '素材' : '知识' }}</span>
            </li>
          </ul>

          <footer class="qn-footer">
            <span><kbd>↑</kbd><kbd>↓</kbd> 选择</span>
            <span><kbd>↵</kbd> 跳转</span>
            <span><kbd>Esc</kbd> 关闭</span>
            <span class="qn-footer-brand">⌘K 随时唤起</span>
          </footer>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useGlobalSearch } from '@/composables/useGlobalSearch'

/** 快捷导航项 */
interface NavItem {
  path: string
  name: string
  en: string
  icon: string
  keywords: string
  requiresAuth?: boolean
  adminOnly?: boolean
}

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const open = ref(false)
const { query, loading: searchLoading, result: searchResult, clear: clearSearch } = useGlobalSearch()
const activeIndex = ref(0)
const inputEl = ref<HTMLInputElement | null>(null)
const isTouch = typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(pointer: coarse)').matches
const hintText = isTouch ? '搜索' : '⌘K'

/* 可跳转页面清单（含中文/英文/拼音关键词，便于模糊命中） */
const NAV_ITEMS: NavItem[] = [
  { path: '/', name: '首页', en: 'Home', icon: '🏠', keywords: '主页 开始 home index' },
  { path: '/assets', name: '素材库', en: 'Assets', icon: '🖼️', keywords: '素材 图片 许可 assets license' },
  { path: '/assistant', name: '小筒助手', en: 'Assistant', icon: '💬', keywords: '助手 ai 小筒 对话 agent assistant 找图 许可' },
  { path: '/kb', name: '知识库', en: 'KB', icon: '📚', keywords: '知识 文章 条目 kb knowledge' },
  { path: '/extras', name: '小玩意', en: 'Extras', icon: '🧩', keywords: '小页面 趣味 集合 extras mini' },
  { path: '/extras/confession', name: '告白墙', en: 'Confession', icon: '💌', keywords: '告白 表白 情书 confession love' },
  { path: '/extras/moodboard', name: '心情板', en: 'Moodboard', icon: '🌈', keywords: '心情 情绪 心情板 mood' },
  { path: '/contact', name: '联系我们', en: 'Contact', icon: '✉️', keywords: '联系 邮箱 反馈 关于 contact about mail' },
  { path: '/games', name: '游戏中心', en: 'Games', icon: '🎮', keywords: '小游戏 游戏 合集 game play' },
  { path: '/games/mahjong', name: '麻将大厅', en: 'Mahjong', icon: '🀄', keywords: '麻将 捉鸡 大厅 mahjong mj', requiresAuth: true },
  { path: '/changelog', name: '更新日志', en: 'Changelog', icon: '📜', keywords: '更新 日志 版本 发布 changelog history' },
  { path: '/profile', name: '个人中心', en: 'Profile', icon: '👤', keywords: '个人 账号 资料 我的 profile me', requiresAuth: true },
  { path: '/admin', name: '管理后台', en: 'Admin', icon: '🛠️', keywords: '后台 管理 数据 admin', adminOnly: true }
]

const visibleItems = computed(() =>
  NAV_ITEMS.filter((item) => {
    if (item.adminOnly && !auth.canAccessAdmin) return false
    if (item.requiresAuth && !auth.isLoggedIn) return false
    return true
  })
)

const filtered = computed(() => {
  const q = query.value.trim().toLowerCase()
  if (!q) return visibleItems.value
  return visibleItems.value.filter((item) =>
    `${item.name} ${item.en} ${item.keywords}`.toLowerCase().includes(q)
  )
})

/** 面板条目：页面导航 + 素材命中 + 知识命中，统一键盘选择 */
interface PaletteEntry {
  key: string
  kind: 'nav' | 'asset' | 'kb'
  title: string
  subtitle: string
  icon: string
  to: string
}

const entries = computed<PaletteEntry[]>(() => {
  const navs: PaletteEntry[] = filtered.value.map((item) => ({
    key: 'nav:' + item.path,
    kind: 'nav',
    title: item.name,
    subtitle: item.en,
    icon: item.icon,
    to: item.path
  }))
  if (!query.value.trim()) return navs

  const assets: PaletteEntry[] = searchResult.value.assets.map((a) => ({
    key: 'asset:' + a.id,
    kind: 'asset',
    title: a.title,
    subtitle: `${a.topic?.name || '素材'} · ${a.source_name}`,
    icon: '🖼️',
    to: '/assets/' + a.id
  }))
  const kbs: PaletteEntry[] = searchResult.value.kb.map((k) => ({
    key: 'kb:' + k.id,
    kind: 'kb',
    title: k.title,
    subtitle: k.summary || '知识条目',
    icon: '📚',
    to: '/kb/' + k.id
  }))
  return [...navs, ...assets, ...kbs]
})

watch(entries, () => {
  activeIndex.value = 0
})

/* 高亮命中的中文/英文片段 */
function highlight(text: string): string {
  const q = query.value.trim()
  if (!q) return text
  const lower = text.toLowerCase()
  const idx = lower.indexOf(q.toLowerCase())
  if (idx < 0) return text
  return (
    text.slice(0, idx) +
    `<mark>${text.slice(idx, idx + q.length)}</mark>` +
    text.slice(idx + q.length)
  )
}

function openPanel(): void {
  open.value = true
  activeIndex.value = 0
  nextTick(() => {
    inputEl.value?.focus()
    inputEl.value?.select()
  })
}

function close(): void {
  open.value = false
  clearSearch()
}

function go(item: PaletteEntry): void {
  close()
  router.push(item.to)
}

function onInputKeydown(e: KeyboardEvent): void {
  const list = entries.value
  if (e.key === 'ArrowDown') {
    e.preventDefault()
    activeIndex.value = list.length ? (activeIndex.value + 1) % list.length : 0
  } else if (e.key === 'ArrowUp') {
    e.preventDefault()
    activeIndex.value = list.length ? (activeIndex.value - 1 + list.length) % list.length : 0
  } else if (e.key === 'Enter') {
    e.preventDefault()
    const target = list[activeIndex.value] || list[0]
    if (target) go(target)
  } else if (e.key === 'Escape') {
    e.preventDefault()
    close()
  }
}

/* 全局快捷键：Ctrl/⌘+K 或 /（不在输入框内时） */
function isTypingTarget(el?: Element | null): boolean {
  if (!el) return false
  const tag = el.tagName
  const contentEditable = el instanceof HTMLElement && el.isContentEditable
  return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || contentEditable
}

function onGlobalKeydown(e: KeyboardEvent): void {
  const mod = e.ctrlKey || e.metaKey
  if (mod && (e.key === 'k' || e.key === 'K')) {
    e.preventDefault()
    if (open.value) close()
    else openPanel()
    return
  }
  if (open.value && e.key === 'Escape') {
    e.preventDefault()
    close()
    return
  }
  if (!open.value && e.key === '/' && !isTypingTarget(e.target as Element | null)) {
    e.preventDefault()
    openPanel()
  }
}

watch(() => route.fullPath, () => {
  if (open.value) close()
})

onMounted(() => {
  window.addEventListener('keydown', onGlobalKeydown, true)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onGlobalKeydown, true)
})
</script>

<style scoped>
/* 触发按钮：与主题切换按钮并排的入口 */
.quick-trigger {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  height: 34px;
  padding: 0 0.6rem;
  border: 1px solid var(--line);
  border-radius: 4px;
  background: transparent;
  color: var(--text-dim);
  cursor: pointer;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out);
  font-family: inherit;
}

.quick-trigger:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.quick-trigger-icon {
  width: 15px;
  height: 15px;
}

.quick-trigger-kbd {
  font-family: var(--font-mono);
  font-size: 0.7rem;
  color: var(--text-3);
  border: 1px solid var(--line);
  border-radius: 3px;
  padding: 0 0.3rem;
  line-height: 1.5;
  background: var(--bg);
}

/* 中窄屏隐藏快捷键提示：避免工具簇过宽挤压顶栏导航 */
@media (max-width: 1100px) {
  .quick-trigger-kbd {
    display: none;
  }
}

/* ---------- 面板浮层 ---------- */
.qn-root {
  position: fixed;
  inset: 0;
  z-index: 2000;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding: min(18vh, 120px) 1rem 1rem;
}

.qn-mask {
  position: absolute;
  inset: 0;
  background: rgba(8, 10, 14, 0.45);
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
}

.qn-panel {
  position: relative;
  width: min(580px, 100%);
  max-height: min(560px, 78vh);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 16px;
  box-shadow: 0 24px 80px rgba(0, 0, 0, 0.28);
  color: var(--text);
}

/* 输入行 */
.qn-input-wrap {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 0.9rem 1rem;
  border-bottom: 1px solid var(--border);
}

.qn-search-icon {
  width: 18px;
  height: 18px;
  color: var(--text-dim);
  flex-shrink: 0;
}

.qn-input {
  flex: 1;
  min-width: 0;
  border: none;
  outline: none;
  background: transparent;
  color: var(--text);
  font-size: 1.02rem;
  font-family: inherit;
}

.qn-input::placeholder {
  color: var(--text-dim);
  opacity: 0.7;
}

.qn-esc {
  flex-shrink: 0;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--bg);
  color: var(--text-dim);
  font-size: 0.7rem;
  font-family: inherit;
  padding: 0.15rem 0.5rem;
  cursor: pointer;
}

.qn-esc:hover {
  color: var(--accent);
  border-color: var(--accent);
}

/* 结果列表 */
.qn-list {
  list-style: none;
  margin: 0;
  padding: 0.5rem;
  overflow-y: auto;
  max-height: min(420px, 60vh);
}

.qn-item {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.6rem 0.75rem;
  border-radius: 10px;
  cursor: pointer;
  user-select: none;
  transition: background-color 0.12s ease;
}

.qn-item.active {
  background: color-mix(in srgb, var(--accent) 14%, transparent);
}

.qn-item-icon {
  font-size: 1.15rem;
  width: 26px;
  text-align: center;
  flex-shrink: 0;
}

.qn-item-text {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  line-height: 1.35;
}

.qn-item-name {
  font-size: 0.95rem;
  color: var(--text);
}

.qn-item-name :deep(mark) {
  background: transparent;
  color: var(--accent);
  font-weight: 700;
}

.qn-item-en {
  font-size: 0.72rem;
  color: var(--text-dim);
  letter-spacing: 0.02em;
}

.qn-item-key {
  color: var(--text-dim);
  font-size: 0.75rem;
  opacity: 0;
  transition: opacity 0.15s ease;
}

.qn-item.active .qn-item-key {
  opacity: 1;
}

.qn-empty {
  padding: 1.4rem 0.75rem;
  text-align: center;
  color: var(--text-dim);
  font-size: 0.88rem;
}

.qn-loading {
  padding: 0.4rem 0.75rem;
  color: var(--text-3);
  font-size: 0.76rem;
}

/* 底部提示 */
.qn-footer {
  display: flex;
  align-items: center;
  gap: 0.9rem;
  padding: 0.6rem 1rem;
  border-top: 1px solid var(--border);
  color: var(--text-dim);
  font-size: 0.72rem;
  flex-wrap: wrap;
}

.qn-footer kbd {
  font-family: inherit;
  font-size: 0.68rem;
  border: 1px solid var(--border);
  border-radius: 4px;
  padding: 0.05rem 0.35rem;
  margin: 0 0.15rem;
  background: var(--bg);
  color: var(--text);
}

.qn-footer-brand {
  margin-left: auto;
  color: var(--accent);
}

/* 动画 */
.qn-enter-active,
.qn-leave-active {
  transition: opacity 0.2s ease;
}

.qn-enter-active .qn-panel,
.qn-leave-active .qn-panel {
  transition: transform 0.2s cubic-bezier(0.2, 0.7, 0.3, 1), opacity 0.2s ease;
}

.qn-enter-from,
.qn-leave-to {
  opacity: 0;
}

.qn-enter-from .qn-panel,
.qn-leave-to .qn-panel {
  transform: translateY(-10px) scale(0.985);
  opacity: 0;
}

/* 动效降级 */
@media (prefers-reduced-motion: reduce) {
  .qn-mask,
  .qn-panel {
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
  }

  .qn-enter-active,
  .qn-leave-active,
  .qn-enter-active .qn-panel,
  .qn-leave-active .qn-panel {
    transition: none;
  }
}

/* 触屏 / 窄屏：面板上滑贴近底部 */
@media (pointer: coarse) {
  .qn-root {
    align-items: flex-end;
    padding: 0;
  }

  .qn-panel {
    width: 100%;
    max-height: 78vh;
    border-radius: 18px 18px 0 0;
  }

  .qn-enter-from .qn-panel,
  .qn-leave-to .qn-panel {
    transform: translateY(24px);
  }
}

/* ---------- 极光玻璃皮肤 ---------- */
.quick-trigger {
  border: 1px solid var(--glass-line);
  border-radius: 999px;
  background: var(--glass-bg-soft);
  -webkit-backdrop-filter: blur(12px);
  backdrop-filter: blur(12px);
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
}

.quick-trigger:hover {
  border-color: color-mix(in srgb, var(--accent) 55%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 9%, transparent);
}

.quick-trigger-kbd {
  border-color: var(--glass-line);
  background: transparent;
  color: var(--text-3);
}

.qn-mask {
  background: rgba(3, 5, 16, 0.72);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
}

/* 面板：一块悬在极光之上的玻璃 */
.qn-panel {
  border: 1px solid var(--glass-line);
  border-radius: 20px;
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(28px) saturate(160%);
  backdrop-filter: blur(28px) saturate(160%);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 50px 100px -50px rgba(0, 0, 0, 0.95),
    0 0 80px -40px color-mix(in srgb, var(--accent) 60%, transparent);
}

.qn-input-wrap {
  border-bottom: 1px solid var(--line);
  padding: 1rem 1.1rem;
}

.qn-input {
  font-size: 1.05rem;
}

.qn-input-wrap:focus-within .qn-search-icon {
  color: var(--accent);
}

.qn-esc,
.qn-footer kbd {
  border-color: var(--glass-line);
  border-radius: 8px;
  background: color-mix(in srgb, var(--surface) 55%, transparent);
}

.qn-item {
  border-radius: 12px;
  transition: background-color var(--dur-fast) var(--ease-out), color var(--dur-fast) var(--ease-out);
}

.qn-item.active {
  background: color-mix(in srgb, var(--accent) 16%, transparent);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--accent) 30%, transparent);
}

.qn-item-name mark {
  color: var(--accent2);
}

.qn-footer {
  border-top: 1px solid var(--line);
}
</style>
