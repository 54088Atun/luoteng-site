<template>
  <div class="message-bell">
    <!-- 铃铛按钮：未读红点数字（>99 显示 99+） -->
    <button
      type="button"
      class="bell-btn"
      :class="{ 'is-open': open }"
      :aria-expanded="open ? 'true' : 'false'"
      aria-label="消息通知"
      @click.stop="togglePanel"
    >
      <span class="bell-icon" aria-hidden="true">🔔</span>
      <span v-if="unread > 0" class="bell-badge">{{ unreadText }}</span>
    </button>

    <!-- 下拉面板（弹层，无 Element Plus） -->
    <div v-if="open" class="bell-panel" @click.stop>
      <header class="panel-head">
        <span class="panel-title">消息</span>
        <button type="button" class="panel-link" @click="markAllRead">全部已读</button>
        <button type="button" class="panel-close" aria-label="关闭面板" @click="closePanel">✕</button>
      </header>

      <p v-if="loading && !items.length" class="panel-state">加载中…</p>
      <p v-else-if="!items.length" class="panel-state">暂无消息</p>
      <ul v-else class="panel-list">
        <li v-for="item in items" :key="item.id" class="bell-row">
          <button
            type="button"
            class="bell-item"
            :class="{ 'is-unread': isUnreadItem(item) }"
            @click="openItem(item)"
          >
            <span class="bell-item-top">
              <span class="bell-chip" :class="'chip--' + chipType(item.kind)">{{ chipText(item.kind) }}</span>
              <span class="bell-time">{{ fmtTime(item.created_at) }}</span>
            </span>
            <span class="bell-item-title">
              <span v-if="isUnreadItem(item)" class="bell-dot" aria-hidden="true"></span>
              <span class="bell-item-title-text">{{ item.title }}</span>
            </span>
            <span v-if="item.content" class="bell-item-content">{{ item.content }}</span>
          </button>
        </li>
      </ul>

      <footer class="panel-foot">
      <button type="button" class="panel-link" @click="goAll">查看全部消息 →</button>
    </footer>
  </div>

  <!-- 新消息即时提示 -->
  <transition name="toast">
    <button v-if="toastVisible" type="button" class="bell-toast" @click="goAll">
      <span class="toast-icon" aria-hidden="true">🔔</span>
      <span class="toast-text">你有新的站内消息</span>
    </button>
  </transition>
</div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useNotificationsApi } from '@/api/notifications'

/** 站内消息项（后端字段命名不完全统一，读取处均做兼容） */
interface NotificationItem {
  id: number | string
  is_read?: number | string | boolean
  read?: number | string | boolean
  link?: string
  kind?: string
  title?: string
  content?: string
  created_at?: string
}

const auth = useAuthStore()
const router = useRouter()
const api = useNotificationsApi()

const open = ref(false)
const items = ref<NotificationItem[]>([])
const unread = ref(0)
const loading = ref(false)
const toastVisible = ref(false)
let lastUnread: number | null = null // null = 首次加载不提示
let toastTimer: ReturnType<typeof setTimeout> | null = null

const unreadText = computed(() => (unread.value > 99 ? '99+' : String(unread.value)))

// ---- 工具：兼容后端可能的返回结构 ----
function pickList(res: unknown): NotificationItem[] {
  if (!res) return []
  if (Array.isArray(res)) return res as NotificationItem[]
  const r = res as { items?: unknown; data?: unknown; list?: unknown }
  if (Array.isArray(r.items)) return r.items as NotificationItem[]
  const d = r.data
  if (Array.isArray(d)) return d as NotificationItem[]
  if (d && typeof d === 'object' && Array.isArray((d as { items?: unknown }).items)) {
    return (d as { items: NotificationItem[] }).items
  }
  if (Array.isArray(r.list)) return r.list as NotificationItem[]
  return []
}

// is_read: 0 / false / '0' 视为未读；read 字段兼容
function isUnreadItem(it?: NotificationItem | null): boolean {
  if (!it) return false
  const isRead = it.is_read !== undefined ? it.is_read : it.read
  if (typeof isRead === 'boolean') return !isRead
  if (typeof isRead === 'number') return isRead !== 1
  if (typeof isRead === 'string') return isRead !== '1' && isRead.toLowerCase() !== 'true'
  return false
}

function chipType(kind?: string): string {
  return kind === 'announcement' || kind === 'submission' ? kind : 'default'
}

function chipText(kind?: string): string {
  if (kind === 'announcement') return '公告'
  if (kind === 'submission') return '投稿'
  return kind ? String(kind) : '消息'
}

// 相对时间：刚刚 / x 分钟前 / x 小时前 / 昨天，否则 yyyy-mm-dd hh:mm
function fmtTime(t?: string): string {
  if (!t) return ''
  const d = new Date(String(t).replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return String(t).substring(0, 16)
  const diff = Date.now() - d.getTime()
  if (diff >= 0 && diff < 60e3) return '刚刚'
  if (diff >= 0 && diff < 3600e3) return Math.floor(diff / 60e3) + ' 分钟前'
  if (diff >= 0 && diff < 86400e3) return Math.floor(diff / 3600e3) + ' 小时前'
  if (diff >= 0 && diff < 172800e3) return '昨天'
  const p = (n: number): string => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}

// ---- 数据拉取 ----
async function loadRecent(): Promise<void> {
  if (!auth.isLoggedIn) return
  try {
    const res = await api.list({ page: 1, per_page: 8 })
    items.value = pickList(res).slice(0, 8)
  } catch {
    /* 静默失败，保留旧数据 */
  }
}

async function refreshUnread(): Promise<void> {
  if (!auth.isLoggedIn) return
  try {
    const res = await api.unreadCount()
    const c = Number(res?.count ?? res?.data?.count ?? res?.total ?? res?.unread ?? 0)
    const next = Number.isFinite(c) && c > 0 ? Math.floor(c) : 0
    // 未读数相对上次上升（排除面板打开/主动操作场景）→ 弹出即时提示
    if (lastUnread !== null && next > lastUnread && !open.value) {
      showToast()
    }
    lastUnread = next
    unread.value = next
  } catch {
    /* 静默失败 */
  }
}

function showToast(): void {
  toastVisible.value = true
  if (toastTimer) clearTimeout(toastTimer)
  toastTimer = setTimeout(() => {
    toastVisible.value = false
  }, 4000)
}

function hideToast(): void {
  toastVisible.value = false
  if (toastTimer) {
    clearTimeout(toastTimer)
    toastTimer = null
  }
}

async function refreshAll(): Promise<void> {
  loading.value = true
  try {
    await Promise.all([refreshUnread(), loadRecent()])
  } finally {
    loading.value = false
  }
}

// ---- 轮询（30s 刷新未读数） ----
let pollTimer: ReturnType<typeof setInterval> | null = null
function startPoll(): void {
  stopPoll()
  pollTimer = setInterval(refreshUnread, 30000)
}
function stopPoll(): void {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

// ---- 面板开合 ----
function togglePanel(): void {
  open.value = !open.value
  // 每次展开都拉最新未读与消息（点过已读后计数即时修正）
  if (open.value) refreshAll()
}

function closePanel(): void {
  open.value = false
}

function onDocClick(): void {
  if (open.value) open.value = false
}

// ---- 操作 ----
async function markAllRead(): Promise<void> {
  try {
    await api.markAllRead()
  } catch {
    /* 静默失败 */
  }
  unread.value = 0
  lastUnread = 0
  hideToast()
  items.value.forEach((it) => {
    it.is_read = 1
  })
}

async function openItem(item?: NotificationItem): Promise<void> {
  if (!item) return
  if (isUnreadItem(item)) {
    try {
      await api.markRead(item.id)
    } catch {
      /* 静默失败 */
    }
    item.is_read = 1
    const u = Math.max(0, (lastUnread ?? unread.value) - 1)
    lastUnread = u
    unread.value = u
  }
  hideToast()
  closePanel()
  if (item.link) router.push(item.link)
  else router.push('/messages')
}

function goAll(): void {
  hideToast()
  closePanel()
  router.push('/messages')
}

// ---- 生命周期 ----
// MessageBell 自身不做登录判断（父级 v-if 控制），但等 auth.user 出现后再拉取
watch(
    () => auth.isLoggedIn,
    (logged) => {
      if (logged) {
        refreshAll()
        startPoll()
      } else {
        stopPoll()
        open.value = false
        items.value = []
        unread.value = 0
        lastUnread = null
        hideToast()
      }
    }
  )

  onMounted(() => {
    document.addEventListener('click', onDocClick)
    if (auth.isLoggedIn) {
      refreshAll()
      startPoll()
    }
  })

  onBeforeUnmount(() => {
    document.removeEventListener('click', onDocClick)
    stopPoll()
    if (toastTimer) {
      clearTimeout(toastTimer)
      toastTimer = null
    }
  })
</script>

<style scoped>
.message-bell {
  position: relative;
  display: inline-flex;
  flex: none;
}

/* === 铃铛按钮 === */
.bell-btn {
  position: relative;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 17px;
  line-height: 1;
  padding: 0;
  cursor: pointer;
  transition: color var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft),
    background var(--dur-base) var(--ease-soft);
}

.bell-icon {
  line-height: 1;
}

.bell-btn:hover,
.bell-btn.is-open {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 55%, var(--border));
  background: color-mix(in srgb, var(--accent) 12%, transparent);
}

/* 未读红点数字 */
.bell-badge {
  position: absolute;
  top: -5px;
  right: -5px;
  min-width: 17px;
  height: 17px;
  padding: 0 4px;
  border-radius: 999px;
  background: var(--state-error);
  color: var(--bg);
  font-size: 10px;
  font-weight: 700;
  font-style: normal;
  line-height: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 0 0 2px var(--bg);
}

/* === 下拉面板（玻璃卡片） === */
.bell-panel {
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  z-index: 1000;
  width: 320px;
  display: flex;
  flex-direction: column;
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow);
  overflow: hidden;
  color: var(--text);
  animation: bell-in var(--dur-fast) ease-out;
}

@keyframes bell-in {
  from {
    opacity: 0;
    transform: translateY(-6px) scale(0.98);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.panel-head {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 0.65rem 0.9rem;
  border-bottom: 1px solid var(--border);
}

.panel-title {
  font-weight: 700;
  font-size: 0.95rem;
  margin-right: auto;
}

/* 链接样式的文本按钮 */
.panel-link {
  border: none;
  background: none;
  padding: 0;
  font-size: 0.78rem;
  color: var(--accent);
  cursor: pointer;
  font-family: inherit;
  transition: color var(--dur-fast) var(--ease-soft);
}

.panel-link:hover {
  color: var(--accent2);
}

.panel-close {
  width: 22px;
  height: 22px;
  border: none;
  border-radius: 50%;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.8rem;
  line-height: 1;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: color var(--dur-fast) var(--ease-soft), background var(--dur-fast) var(--ease-soft);
}

.panel-close:hover {
  color: var(--text);
  background: color-mix(in srgb, var(--surface-hover) 70%, transparent);
}

.panel-state {
  padding: 2.2rem 1rem;
  text-align: center;
  color: var(--text-dim);
  font-size: 0.88rem;
}

/* 消息列表 */
.panel-list {
  list-style: none;
  margin: 0;
  padding: 0;
  max-height: 380px;
  overflow-y: auto;
  -webkit-overflow-scrolling: touch;
}

.bell-row {
  border-bottom: 1px solid var(--border);
}

.bell-row:last-child {
  border-bottom: none;
}

.bell-item {
  display: block;
  width: 100%;
  text-align: left;
  background: transparent;
  border: none;
  padding: 0.7rem 0.9rem;
  color: var(--text);
  font-family: inherit;
  cursor: pointer;
  transition: background var(--dur-fast) var(--ease-soft);
}

.bell-item.is-unread {
  background: color-mix(in srgb, var(--accent) 7%, transparent);
}

.bell-item:hover,
.bell-item.is-unread:hover {
  background: color-mix(in srgb, var(--surface-hover) 62%, transparent);
}

.bell-item-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.3rem;
}

/* 类型 chip */
.bell-chip {
  display: inline-block;
  flex: none;
  padding: 1px 8px;
  border-radius: 999px;
  font-size: 0.66rem;
  font-weight: 600;
  line-height: 1.6;
  border: 1px solid;
}

.chip--announcement,
.chip--default {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 35%, var(--border));
  background: color-mix(in srgb, var(--accent) 12%, transparent);
}

.chip--submission {
  color: var(--lic-attribution);
  border-color: color-mix(in srgb, var(--lic-attribution) 38%, transparent);
  background: var(--lic-attribution-bg);
}

.bell-time {
  flex: none;
  font-size: 0.68rem;
  color: var(--text-dim);
}

.bell-item-title {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  min-width: 0;
  font-size: 0.9rem;
  font-weight: 700;
  line-height: 1.45;
  margin-bottom: 0.2rem;
}

.bell-item-title-text {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* 未读点 */
.bell-dot {
  flex: none;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--accent);
}

.bell-item-content {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  font-size: 0.78rem;
  line-height: 1.55;
  color: var(--text-dim);
  white-space: pre-line;
  word-break: break-word;
}

.panel-foot {
  padding: 0.5rem 0.9rem 0.6rem;
  text-align: center;
  border-top: 1px solid var(--border);
}

/* === 新消息即时提示 === */
.bell-toast {
  position: fixed;
  top: 76px;
  right: 20px;
  z-index: 2000;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.7rem 1.1rem;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--accent) 45%, var(--border));
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(14px) saturate(160%);
  backdrop-filter: blur(14px) saturate(160%);
  color: var(--text);
  font-size: 0.9rem;
  font-weight: 600;
  font-family: inherit;
  cursor: pointer;
  box-shadow: var(--shadow);
  animation: toast-in 0.28s ease-out;
}

.bell-toast:hover {
  border-color: var(--accent);
}

.toast-icon {
  color: var(--accent);
}

.toast-text {
  white-space: nowrap;
}

.toast-enter-active,
.toast-leave-active {
  transition: opacity 0.24s ease, transform 0.24s ease;
}

.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

@keyframes toast-in {
  from {
    opacity: 0;
    transform: translateY(-8px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.bell-btn:focus-visible,
.panel-link:focus-visible,
.panel-close:focus-visible,
.bell-item:focus-visible,
.bell-toast:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
  .bell-btn,
  .panel-link,
  .panel-close,
  .bell-item,
  .bell-toast,
  .toast-enter-active,
  .toast-leave-active {
    transition: none;
  }

  .bell-panel,
  .bell-toast {
    animation: none;
  }
}

@media (max-width: 768px) {
  .bell-toast {
    top: auto;
    bottom: 18px;
    right: 16px;
    left: 16px;
    justify-content: center;
    font-size: 0.85rem;
  }
}

/* === 移动端：面板固定近顶部居中/右侧 === */
@media (max-width: 768px) {
  .bell-panel {
    position: fixed;
    top: 64px;
    right: 16px;
    left: 16px;
    margin: 0 auto;
    width: auto;
    max-width: calc(100vw - 32px);
    max-height: calc(100vh - 96px);
    animation: bell-in-m var(--dur-fast) ease-out;
  }

  @keyframes bell-in-m {
    from {
      opacity: 0;
    }
    to {
      opacity: 1;
    }
  }
}
</style>
