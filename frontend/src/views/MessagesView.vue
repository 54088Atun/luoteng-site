<template>
  <section class="messages-view">
    <h1 class="section-title">我的消息</h1>

    <div class="mv-shell">
      <section v-if="!auth.isLoggedIn" class="mv-gate">
        <span class="mv-gate-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 8h18c0-1-3-1-3-8ZM10 20h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </span>
        <h2>登录后查看消息</h2>
        <p>站内公告与投稿审核通知，都会出现在这里。</p>
        <button type="button" class="mv-btn-primary" @click="goLogin">去登录</button>
      </section>

      <template v-else>
        <section class="mv-overview" aria-label="消息概览">
          <div class="mv-identity">
            <span class="mv-avatar" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 8h18c0-1-3-1-3-8ZM10 20h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </span>
            <div class="mv-identity-text">
              <h2>消息通知</h2>
              <p>站内公告与投稿审核进度，统一在这里查收。</p>
            </div>
          </div>

          <div class="mv-stat-grid">
            <div class="mv-stat">
              <strong>{{ total }}</strong>
              <span>当前分类</span>
            </div>
            <div class="mv-stat">
              <strong>{{ unreadLoaded }}</strong>
              <span>已加载未读</span>
            </div>
          </div>

          <button
            v-if="total > 0"
            type="button"
            class="mv-markall"
            :disabled="marking"
            @click="markAllRead"
          >
            {{ marking ? '处理中…' : '全部已读' }}
          </button>
        </section>

        <nav class="mv-tabs" role="tablist" aria-label="消息分类">
          <button
            v-for="t in tabs"
            :key="t.kind"
            type="button"
            role="tab"
            class="mv-tab"
            :class="{ active: activeKind === t.kind }"
            :aria-selected="activeKind === t.kind"
            @click="switchTab(t.kind)"
          >
            {{ t.label }}
          </button>
        </nav>

        <div v-if="loading && !items.length" class="mv-state" aria-live="polite">加载中…</div>
        <section v-else-if="!items.length" class="mv-empty">
          <span class="mv-empty-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
              <path d="M4 6h16v12H4V6Zm0 1 8 6 8-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </span>
          <h2>{{ emptyText }}</h2>
          <p>新消息到达后，会按时间顺序显示在这里。</p>
        </section>

        <template v-else>
          <ul class="mv-list">
            <li
              v-for="item in items"
              :key="item.id"
              class="mv-item"
              :class="{ 'is-unread': isUnreadItem(item) }"
            >
              <button type="button" class="mv-item-main" @click="openMessage(item)">
                <span class="mv-item-head">
                  <span class="mv-chip" :class="'chip--' + chipType(item.kind)">{{ chipText(item.kind) }}</span>
                  <span class="mv-item-time">{{ fmtTime(item.created_at) }}</span>
                </span>
                <span class="mv-item-title-row">
                  <span v-if="isUnreadItem(item)" class="mv-unread-dot" aria-hidden="true"></span>
                  <span class="mv-item-title">{{ item.title }}</span>
                </span>
                <span
                  v-if="item.content"
                  class="mv-item-content"
                  :class="{ expanded: expandedId === item.id }"
                >
                  {{ item.content }}
                </span>
              </button>
            </li>
          </ul>

          <footer class="mv-pager">
            <span class="mv-total">已显示 {{ items.length }} / {{ total }} 条</span>
            <button
              v-if="hasMore"
              type="button"
              class="mv-loadmore"
              :disabled="loadingMore"
              @click="loadMore"
            >
              {{ loadingMore ? '加载中…' : '加载更多' }}
            </button>
            <span v-else class="mv-end">已全部加载</span>
          </footer>
        </template>
      </template>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useNotificationsApi } from '@/api/notifications'

/** 站内消息项（后端字段命名不完全统一，读取处均做兼容） */
interface MessageItem {
  id: number | string
  is_read?: number | string | boolean
  read?: number | string | boolean
  link?: string
  kind?: string
  title?: string
  content?: string
  created_at?: string
}

const PAGE_SIZE = 10

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const api = useNotificationsApi()

type MessageKind = '' | 'announcement' | 'submission'

const activeKind = ref<MessageKind>('')
const items = ref<MessageItem[]>([])
const total = ref(0)
const page = ref(1)
const loading = ref(false)
const loadingMore = ref(false)
const expandedId = ref<number | string | null>(null)
const marking = ref(false)

const tabs: Array<{ kind: MessageKind; label: string }> = [
  { kind: '', label: '全部' },
  { kind: 'announcement', label: '公告' },
  { kind: 'submission', label: '投稿审核' }
]

const EMPTY_TEXT: Record<string, string> = {
  '': '暂无消息', announcement: '暂无公告', submission: '暂无投稿审核消息'
}
const emptyText = computed(() => EMPTY_TEXT[activeKind.value] || '暂无消息')
const hasMore = computed(() => items.value.length < total.value)
const unreadLoaded = computed(() => items.value.filter((item) => isUnreadItem(item)).length)

// ---- 工具：兼容后端可能的返回结构 ----
function pickList(res: unknown): MessageItem[] {
  if (!res) return []
  if (Array.isArray(res)) return res as MessageItem[]
  const r = res as { items?: unknown; data?: unknown; list?: unknown }
  if (Array.isArray(r.items)) return r.items as MessageItem[]
  const d = r.data
  if (Array.isArray(d)) return d as MessageItem[]
  if (d && typeof d === 'object' && Array.isArray((d as { items?: unknown }).items)) {
    return (d as { items: MessageItem[] }).items
  }
  if (Array.isArray(r.list)) return r.list as MessageItem[]
  return []
}

function pickTotal(res: unknown): number {
  if (!res) return 0
  const r = res as { total?: unknown; count?: unknown; data?: { total?: unknown; count?: unknown } | null }
  const t = Number(r.total ?? r.count ?? r.data?.total ?? r.data?.count ?? 0)
  return Number.isFinite(t) && t >= 0 ? t : 0
}

// is_read: 0 / false / '0' 视为未读；read 字段兼容
function isUnreadItem(it?: MessageItem | null): boolean {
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

// ---- 数据加载 ----
async function load(reset: boolean = false): Promise<void> {
  if (!auth.isLoggedIn) return
  if (reset) {
    page.value = 1
    loading.value = true
  } else {
    loadingMore.value = true
  }
  try {
    const res = await api.list({ page: page.value, per_page: PAGE_SIZE, kind: activeKind.value })
    const arr = pickList(res)
    if (reset) items.value = arr
    else items.value = items.value.concat(arr)
    const t = pickTotal(res)
    total.value = Math.max(t, items.value.length)
  } catch {
    /* 静默失败，保留现有列表 */
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

function loadMore(): void {
  if (loadingMore.value || !hasMore.value) return
  page.value += 1
  load(false)
}

function switchTab(kind: MessageKind): void {
  if (kind === activeKind.value) return
  activeKind.value = kind
  expandedId.value = null
  items.value = []
  total.value = 0
  load(true)
}

// ---- 操作 ----
async function markAllRead(): Promise<void> {
  if (!window.confirm('确认将所有消息标记为已读吗？')) return
  marking.value = true
  try {
    await api.markAllRead()
    items.value.forEach((it) => {
      it.is_read = 1
    })
    await load(true)
  } catch {
    /* 静默失败 */
  } finally {
    marking.value = false
  }
}

async function openMessage(item?: MessageItem): Promise<void> {
  if (!item) return
  // 未读 → 先标已读
  if (isUnreadItem(item)) {
    try {
      await api.markRead(item.id)
    } catch {
      /* 静默失败 */
    }
    item.is_read = 1
  }
  // 有跳转链接：直达对应内容
  if (item.link) {
    router.push(item.link)
    return
  }
  // 无链接：仅标已读并展开 / 收起详情
  expandedId.value = expandedId.value === item.id ? null : item.id
}

function goLogin(): void {
  router.push({ query: { ...route.query, action: 'login', redirect: '/messages' } })
}

// 登录状态就绪后再拉取（登录后重新进入本页同样生效）
watch(
  () => auth.isLoggedIn,
  (logged) => {
    if (logged && !items.value.length) load(true)
  }
)

onMounted(() => {
  if (auth.isLoggedIn) load(true)
})
</script>

<style scoped>
.messages-view {
  max-width: 880px;
  margin: 0 auto;
  padding: 8px 0 64px;
}

.section-title {
  margin-bottom: 24px;
}

.mv-shell {
  display: flex;
  flex-direction: column;
  gap: 18px;
}

/* 个人中心式概览头卡 */
.mv-overview {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 24px;
  padding: 24px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(16px) saturate(150%);
  backdrop-filter: blur(16px) saturate(150%);
}

.mv-identity {
  display: flex;
  align-items: center;
  gap: 16px;
  min-width: 0;
}

.mv-avatar {
  display: grid;
  place-items: center;
  flex: 0 0 64px;
  width: 64px;
  height: 64px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  box-shadow: 0 0 0 5px color-mix(in srgb, var(--accent) 12%, transparent);
}

.mv-identity-text {
  min-width: 0;
}

.mv-identity-text h2 {
  margin: 0 0 6px;
  color: var(--text);
  font-size: 20px;
  line-height: 1.3;
}

.mv-identity-text p {
  margin: 0;
  color: var(--text-3);
  font-size: 13px;
  line-height: 1.6;
}

.mv-stat-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(78px, 1fr));
  gap: 10px;
}

.mv-stat {
  min-width: 82px;
  padding: 11px 14px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-md);
  background: color-mix(in srgb, var(--surface) 68%, transparent);
  text-align: center;
}

.mv-stat strong {
  display: block;
  margin-bottom: 3px;
  color: var(--accent);
  font-size: 24px;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
}

.mv-stat span {
  color: var(--text-3);
  font-size: 12px;
  white-space: nowrap;
}

.mv-markall,
.mv-btn-primary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 42px;
  padding: 0 20px;
  border: 0;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  white-space: nowrap;
  cursor: pointer;
  box-shadow: 0 16px 36px -22px color-mix(in srgb, var(--accent) 95%, transparent);
  transition:
    transform var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
}

.mv-markall:hover:not(:disabled),
.mv-btn-primary:hover {
  transform: translateY(-1px);
  box-shadow: 0 20px 40px -20px color-mix(in srgb, var(--accent) 95%, transparent);
}

.mv-markall:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

/* 分类胶囊 */
.mv-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.mv-tab {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 40px;
  padding: 8px 22px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text-dim);
  font-family: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition:
    transform var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out);
}

.mv-tab:hover {
  color: var(--text);
  border-color: color-mix(in srgb, var(--accent) 46%, var(--glass-line));
  transform: translateY(-1px);
}

.mv-tab.active {
  color: var(--accent-ink);
  border-color: transparent;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 12px 28px -16px color-mix(in srgb, var(--accent) 95%, transparent);
}

/* 消息流 */
.mv-list {
  display: grid;
  gap: 12px;
  list-style: none;
  margin: 0;
  padding: 0;
}

.mv-item-main {
  position: relative;
  display: block;
  width: 100%;
  padding: 18px 20px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  color: var(--text);
  font-family: inherit;
  text-align: left;
  cursor: pointer;
  -webkit-backdrop-filter: blur(14px) saturate(145%);
  backdrop-filter: blur(14px) saturate(145%);
  transition:
    transform var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
}

.mv-item-main:hover {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  box-shadow: 0 22px 48px -28px color-mix(in srgb, var(--accent) 70%, transparent);
  transform: translateY(-2px);
}

.mv-item.is-unread .mv-item-main {
  border-color: color-mix(in srgb, var(--accent) 42%, var(--glass-line));
  background:
    linear-gradient(110deg, color-mix(in srgb, var(--accent) 9%, transparent), transparent 58%),
    var(--glass-bg);
}

.mv-item-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 10px;
}

.mv-chip {
  display: inline-flex;
  align-items: center;
  flex: none;
  min-height: 22px;
  padding: 1px 9px;
  border: 1px solid;
  border-radius: var(--radius-pill);
  font-size: 11px;
  font-weight: 700;
  line-height: 1.5;
}

.chip--announcement,
.chip--default {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 35%, var(--glass-line));
  background: color-mix(in srgb, var(--accent) 12%, transparent);
}

.chip--submission {
  color: var(--lic-attribution);
  border-color: color-mix(in srgb, var(--lic-attribution) 38%, transparent);
  background: var(--lic-attribution-bg);
}

.mv-item-time {
  flex: none;
  color: var(--text-3);
  font-family: var(--font-mono);
  font-size: 12px;
}

.mv-item-title-row {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  margin-bottom: 7px;
}

.mv-unread-dot {
  flex: none;
  width: 8px;
  height: 8px;
  margin-top: 7px;
  border-radius: 50%;
  background: var(--accent);
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--accent) 12%, transparent);
}

.mv-item-title {
  flex: 1;
  min-width: 0;
  color: var(--text);
  font-size: 16px;
  font-weight: 800;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.mv-item-content {
  display: -webkit-box;
  margin: 0;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.7;
  white-space: pre-line;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
}

.mv-item-content.expanded {
  -webkit-line-clamp: unset;
  overflow: visible;
}

/* 分页 */
.mv-pager {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 14px;
  flex-wrap: wrap;
  padding: 4px 0 0;
}

.mv-total,
.mv-end {
  color: var(--text-3);
  font-size: 13px;
}

.mv-loadmore {
  min-height: 42px;
  padding: 0 24px;
  border: 1px solid color-mix(in srgb, var(--accent) 45%, var(--glass-line));
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  color: var(--accent);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  transition:
    color var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    background var(--dur-fast) var(--ease-out);
}

.mv-loadmore:hover:not(:disabled) {
  color: var(--accent-ink);
  border-color: transparent;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
}

.mv-loadmore:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

/* 空态与登录门禁 */
.mv-state,
.mv-empty,
.mv-gate {
  padding: clamp(38px, 6vw, 64px) 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  color: var(--text-dim);
  text-align: center;
}

.mv-empty-icon,
.mv-gate-icon {
  display: grid;
  place-items: center;
  width: 60px;
  height: 60px;
  margin: 0 auto 16px;
  border: 1px solid color-mix(in srgb, var(--accent) 34%, transparent);
  border-radius: 18px;
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--accent);
}

.mv-empty h2,
.mv-gate h2 {
  margin: 0 0 8px;
  color: var(--text);
  font-size: 20px;
}

.mv-empty p,
.mv-gate p {
  margin: 0 auto 20px;
  color: var(--text-3);
  font-size: 14px;
  line-height: 1.7;
}

.mv-markall:focus-visible,
.mv-btn-primary:focus-visible,
.mv-tab:focus-visible,
.mv-item-main:focus-visible,
.mv-loadmore:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 3px;
}

@media (max-width: 640px) {
  .messages-view {
    padding-top: 4px;
  }

  .section-title {
    margin-bottom: 18px;
  }

  .mv-shell {
    gap: 14px;
  }

  .mv-overview {
    grid-template-columns: minmax(0, 1fr);
    gap: 18px;
    padding: 20px;
  }

  .mv-stat-grid {
    width: 100%;
  }

  .mv-markall {
    width: 100%;
    min-height: 44px;
  }

  .mv-tab {
    min-height: 42px;
    padding-inline: 18px;
  }

  .mv-item-main {
    padding: 16px;
  }

  .mv-loadmore,
  .mv-btn-primary {
    min-height: 44px;
  }
}

@media (max-width: 380px) {
  .mv-overview {
    padding: 17px;
  }

  .mv-avatar {
    flex-basis: 56px;
    width: 56px;
    height: 56px;
  }

  .mv-identity-text h2 {
    font-size: 18px;
  }

  .mv-tabs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .mv-tab {
    padding-inline: 8px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .mv-markall,
  .mv-btn-primary,
  .mv-tab,
  .mv-item-main,
  .mv-loadmore {
    transition: none;
  }

  .mv-markall:hover:not(:disabled),
  .mv-btn-primary:hover,
  .mv-tab:hover,
  .mv-item-main:hover {
    transform: none;
  }
}
</style>
