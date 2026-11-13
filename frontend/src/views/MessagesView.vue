<template>
  <div class="messages-view">
    <header class="mv-head">
      <div class="mv-head-text">
        <h1 class="mv-title">我的消息</h1>
        <p class="mv-subtitle">站内公告与投稿审核通知，都会出现在这里</p>
      </div>
      <button
        v-if="auth.isLoggedIn && total > 0"
        type="button"
        class="mv-markall"
        :disabled="marking"
        @click="markAllRead"
      >
        {{ marking ? '处理中…' : '全部已读' }}
      </button>
    </header>

    <!-- 未登录门禁 -->
    <section v-if="!auth.isLoggedIn" class="mv-gate">
      <p class="mv-gate-text">请先登录后查看我的消息</p>
      <button type="button" class="mv-btn-primary" @click="goLogin">去登录</button>
    </section>

    <template v-else>
      <!-- 分类 Tab（原生按钮） -->
      <nav class="mv-tabs" role="tablist" aria-label="消息分类">
        <button
          v-for="t in tabs"
          :key="t.kind"
          type="button"
          role="tab"
          class="mv-tab"
          :class="{ active: activeKind === t.kind }"
          :aria-selected="activeKind === t.kind ? 'true' : 'false'"
          @click="switchTab(t.kind)"
        >
          {{ t.label }}
        </button>
      </nav>

      <p v-if="loading && !items.length" class="mv-state">加载中…</p>
      <section v-else-if="!items.length" class="mv-empty">
        <p>{{ emptyText }}</p>
      </section>

      <template v-else>
        <!-- 消息卡片列表 -->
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
              <span class="mv-item-title">{{ item.title }}</span>
              <p
                v-if="item.content"
                class="mv-item-content"
                :class="{ expanded: expandedId === item.id }"
              >
                {{ item.content }}
              </p>
            </button>
          </li>
        </ul>

        <!-- 分页：总数提示 + 加载更多 -->
        <footer class="mv-pager">
          <span class="mv-total">共 {{ total }} 条消息</span>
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
  max-width: 760px;
  width: 100%;
  margin: 0 auto;
  padding: 0.25rem 0 3rem;
}

/* === 页头 === */
.mv-head {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
  padding: 0.25rem 0 1.3rem;
}

.mv-title {
  font-size: 1.9rem;
  line-height: 1.25;
  margin-bottom: 0.25rem;
  color: var(--text);
}

.mv-subtitle {
  font-size: 0.9rem;
  color: var(--text-dim);
  margin: 0;
}

.mv-markall {
  padding: 0.45rem 1.1rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.85rem;
  cursor: pointer;
  transition: color var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft);
}

.mv-markall:hover:not(:disabled) {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 55%, var(--border));
}

.mv-markall:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

/* === 分类 Tab === */
.mv-tabs {
  display: flex;
  gap: 0.25rem;
  border-bottom: 1px solid var(--border);
  margin-bottom: 1.3rem;
  overflow-x: auto;
}

.mv-tab {
  padding: 0.6rem 1.05rem;
  border: none;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.95rem;
  font-family: inherit;
  cursor: pointer;
  white-space: nowrap;
  transition: color var(--dur-base) var(--ease-soft);
}

.mv-tab:hover {
  color: var(--text);
}

.mv-tab.active {
  color: var(--accent);
  border-bottom-color: var(--accent);
  font-weight: 600;
}

/* === 状态 / 空态 === */
.mv-state,
.mv-empty {
  padding: 3.5rem 1rem;
  text-align: center;
  color: var(--text-dim);
  font-size: 0.95rem;
}

/* === 消息卡片列表 === */
.mv-list {
  list-style: none;
  margin: 0;
  padding: 0;
}

.mv-item {
  margin-bottom: 0.8rem;
}

.mv-item-main {
  position: relative;
  display: block;
  width: 100%;
  text-align: left;
  font-family: inherit;
  color: var(--text);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1rem 1.1rem;
  cursor: pointer;
  transition: border-color var(--dur-base) var(--ease-soft),
    background var(--dur-base) var(--ease-soft),
    box-shadow var(--dur-base) var(--ease-soft);
}

.mv-item-main:hover {
  border-color: color-mix(in srgb, var(--accent) 45%, var(--border));
  background: color-mix(in srgb, var(--surface-hover) 60%, transparent);
}

/* 未读高亮：左侧主题色竖条 + 背景微亮 */
.mv-item.is-unread .mv-item-main {
  border-color: color-mix(in srgb, var(--accent) 30%, var(--border));
  background: color-mix(in srgb, var(--accent) 6%, var(--surface));
}

.mv-item.is-unread .mv-item-main::before {
  content: '';
  position: absolute;
  left: 0;
  top: 14px;
  bottom: 14px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: var(--accent);
}

.mv-item-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.6rem;
  margin-bottom: 0.45rem;
}

.mv-chip {
  display: inline-block;
  flex: none;
  padding: 1px 9px;
  border-radius: 999px;
  font-size: 0.68rem;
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
  color: #b45309;
  border-color: rgba(180, 83, 9, 0.4);
  background: rgba(180, 83, 9, 0.12);
}

html[data-theme='dark'] .chip--submission {
  color: #f0b35a;
  border-color: rgba(240, 179, 90, 0.4);
  background: rgba(240, 179, 90, 0.13);
}

.mv-item-time {
  flex: none;
  font-size: 0.74rem;
  color: var(--text-dim);
}

.mv-item-title {
  display: block;
  font-size: 1.02rem;
  font-weight: 700;
  line-height: 1.45;
  margin-bottom: 0.35rem;
  color: var(--text);
  word-break: break-word;
}

/* 内容摘要：多行 pre-line，默认最多 2 行省略；点击后展开全文 */
.mv-item-content {
  margin: 0;
  font-size: 0.88rem;
  line-height: 1.65;
  color: var(--text-dim);
  white-space: pre-line;
  word-break: break-word;
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
}

.mv-item-content.expanded {
  -webkit-line-clamp: unset;
  overflow: visible;
}

/* === 分页 === */
.mv-pager {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 1rem;
  flex-wrap: wrap;
  padding: 1.5rem 0 0.5rem;
}

.mv-total {
  font-size: 0.84rem;
  color: var(--text-dim);
}

.mv-loadmore {
  padding: 0.55rem 1.6rem;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--accent) 45%, var(--border));
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  color: var(--accent);
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  transition: background var(--dur-base) var(--ease-soft),
    color var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft);
}

.mv-loadmore:hover:not(:disabled) {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  border-color: transparent;
  color: var(--accent-ink);
}

.mv-loadmore:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.mv-end {
  font-size: 0.82rem;
  color: var(--text-dim);
}

/* === 登录门禁 === */
.mv-gate {
  background: var(--surface);
  border: 1px dashed var(--border);
  border-radius: var(--radius);
  text-align: center;
  padding: 3.5rem 1.5rem;
  color: var(--text-dim);
}

.mv-gate-text {
  font-size: 1rem;
  margin-bottom: 1.5rem;
}

.mv-btn-primary {
  padding: 0.6rem 1.8rem;
  border: none;
  border-radius: 999px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.95rem;
  font-weight: 600;
  cursor: pointer;
  transition: opacity var(--dur-base) var(--ease-soft);
}

.mv-btn-primary:hover {
  opacity: 0.92;
}

/* === 移动端适配 === */
@media (max-width: 768px) {
  .mv-head {
    align-items: center;
    padding-bottom: 1rem;
  }

  .mv-title {
    font-size: 1.5rem;
  }

  .mv-subtitle {
    font-size: 0.8rem;
  }

  .mv-tabs {
    margin-bottom: 1rem;
  }

  .mv-tab {
    padding: 0.55rem 0.9rem;
    font-size: 0.9rem;
  }

  .mv-item-main {
    padding: 0.85rem 0.95rem;
  }

  .mv-item-title {
    font-size: 0.95rem;
  }

  .mv-item-content {
    font-size: 0.84rem;
  }
}

@media (max-width: 480px) {
  .messages-view {
    padding: 0 0.15rem 2rem;
  }

  .mv-head {
    align-items: stretch;
    padding-bottom: 0.85rem;
    gap: 0.7rem;
  }

  .mv-title {
    font-size: 1.35rem;
  }

  .mv-subtitle {
    font-size: 0.78rem;
    line-height: 1.5;
  }

  .mv-markall {
    width: 100%;
    text-align: center;
    padding: 0.5rem 0.9rem;
    font-size: 0.82rem;
  }

  .mv-tabs {
    gap: 0;
    margin-bottom: 0.9rem;
  }

  .mv-tab {
    flex: 1;
    text-align: center;
    padding: 0.55rem 0.4rem;
    font-size: 0.85rem;
  }

  .mv-state,
  .mv-empty {
    padding: 2.5rem 0.75rem;
    font-size: 0.88rem;
  }

  .mv-item {
    margin-bottom: 0.6rem;
  }

  .mv-item-main {
    padding: 0.8rem 0.85rem;
    border-radius: 12px;
  }

  .mv-item.is-unread .mv-item-main::before {
    top: 11px;
    bottom: 11px;
  }

  .mv-item-title {
    font-size: 0.92rem;
    margin-bottom: 0.3rem;
  }

  .mv-item-content {
    font-size: 0.82rem;
  }

  .mv-chip {
    font-size: 0.64rem;
    padding: 1px 7px;
  }

  .mv-item-time {
    font-size: 0.7rem;
  }

  .mv-pager {
    gap: 0.6rem;
    padding-top: 1.1rem;
  }

  .mv-loadmore {
    width: 100%;
    padding: 0.55rem 1rem;
    font-size: 0.86rem;
  }

  .mv-gate {
    padding: 2.5rem 1rem;
  }

  .mv-gate-text {
    font-size: 0.92rem;
  }

  .mv-btn-primary {
    width: 100%;
    padding: 0.6rem 1.2rem;
    font-size: 0.9rem;
  }
}
</style>
