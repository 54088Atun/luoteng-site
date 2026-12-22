<template>
  <section class="kb-page">
    <header class="kb-toolbar">
      <div class="kb-title">
        <h1>知识库</h1>
        <p aria-live="polite">{{ resultSummary }}</p>
      </div>

      <div class="kb-toolbar__controls">
        <label class="kb-search">
          <svg viewBox="0 0 24 24" width="17" height="17" fill="none" aria-hidden="true">
            <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2" />
            <path d="m20 20-3.2-3.2" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
          </svg>
          <input
            v-model.trim="q"
            type="search"
            placeholder="搜索标题 / 摘要…"
            aria-label="搜索知识库标题与摘要"
            @keyup.enter="applySearch"
          />
        </label>
      </div>
    </header>

    <div class="kb-layout">
      <!-- PC / 平板侧栏：仅有接口真实支持的「内容类型」维度，不放置不存在的分类/难度筛选 -->
      <aside class="kb-sidebar" aria-label="知识库筛选">
        <div class="filter-panel">
          <div class="filter-panel__head">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" aria-hidden="true">
              <path d="M4 6h16M7 12h10M10 18h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            </svg>
            <span>筛选</span>
            <span v-if="activeFilterCount" class="filter-panel__count">{{ activeFilterCount }}</span>
          </div>

          <section class="filter-group">
            <h2 class="filter-group__title">内容类型</h2>
            <div class="filter-chip-grid">
              <button
                type="button"
                class="filter-chip"
                :class="{ 'is-active': !type }"
                :aria-pressed="!type"
                @click="selectType('')"
              >
                全部
              </button>
              <button
                v-for="t in TYPE_OPTIONS"
                :key="t.code"
                type="button"
                class="filter-chip"
                :class="{ 'is-active': type === t.code }"
                :aria-pressed="type === t.code"
                @click="selectType(t.code)"
              >
                {{ t.label }}
              </button>
            </div>
          </section>

          <button type="button" class="filter-reset" @click="clearFilters">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true">
              <path d="M3 12a9 9 0 1 0 3-6.7L3 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
              <path d="M3 4v4h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            重置筛选
          </button>
        </div>
      </aside>

      <div class="kb-main">
        <!-- 移动端 / 窄屏：类型横滑 chips，维度少，不再放「高级筛选」空面板 -->
        <div class="kb-mobilebar">
          <div class="kb-chiprow" role="group" aria-label="快捷类型筛选">
            <button
              type="button"
              class="filter-chip"
              :class="{ 'is-active': !type }"
              :aria-pressed="!type"
              @click="selectType('')"
            >
              全部
            </button>
            <button
              v-for="t in TYPE_OPTIONS"
              :key="`m-${t.code}`"
              type="button"
              class="filter-chip"
              :class="{ 'is-active': type === t.code }"
              :aria-pressed="type === t.code"
              @click="selectType(t.code)"
            >
              {{ t.label }}
            </button>
          </div>
        </div>

        <div v-if="loading && !list.length" class="kb-grid" aria-busy="true" aria-label="知识库加载中">
          <div v-for="n in 9" :key="n" class="kb-skeleton-card">
            <span class="kb-skeleton-chip"></span>
            <span class="kb-skeleton-line kb-skeleton-line--title"></span>
            <span class="kb-skeleton-line"></span>
            <span class="kb-skeleton-line kb-skeleton-line--short"></span>
          </div>
        </div>

        <div v-else-if="error && !list.length" class="kb-empty" role="alert">
          <div class="kb-empty__icon" aria-hidden="true">!</div>
          <h2>知识库加载失败</h2>
          <p>{{ error }}</p>
          <button type="button" class="kb-empty__clear" @click="reload">重新加载</button>
        </div>

        <div v-else-if="!list.length" class="kb-empty">
          <div class="kb-empty__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
              <path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5v-15Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
              <path d="M4 20.5A2.5 2.5 0 0 1 6.5 18H20" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
              <path d="M8 7.5h8M8 11h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </svg>
          </div>
          <h2>没有匹配的知识条目</h2>
          <p>试试更换关键词，或清除内容类型筛选。</p>
          <button type="button" class="kb-empty__clear" @click="clearFilters">清除筛选</button>
        </div>

        <div v-else class="kb-grid">
          <router-link v-for="item in list" :key="item.id" :to="`/kb/${item.id}`" class="kb-card">
            <div class="kb-card__head">
              <span class="kb-card__type">{{ kbTypeLabel(item.type) }}</span>
              <span v-if="item.license_name" class="kb-card__lic">{{ item.license_name }}</span>
            </div>
            <h3 class="kb-card__title">{{ item.title }}</h3>
            <p v-if="item.summary" class="kb-card__sum">{{ item.summary }}</p>
            <div v-if="visibleTags(item).length" class="kb-card__tags">
              <span v-for="t in visibleTags(item)" :key="t" class="kb-tag">{{ t }}</span>
              <span v-if="tagCount(item) > MAX_TAGS" class="kb-tag kb-tag--more">+{{ tagCount(item) - MAX_TAGS }}</span>
            </div>
          </router-link>
        </div>

        <!-- 追加加载：与素材库一致的「加载更多 + 哨兵观察」，按钮兜底 -->
        <div v-if="hasMore" ref="moreRef" class="kb__more">
          <p v-if="error && list.length" class="kb__more-error">{{ error }}</p>
          <button type="button" class="kb__loadmore" :disabled="loadingMore" @click="loadMore">
            {{ loadingMore ? '正在加载…' : '加载更多' }}
          </button>
        </div>
        <p v-else-if="list.length" class="kb__end">已加载全部 {{ total }} 条</p>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useKbApi, kbTypeLabel } from '@/api/kb'
import { useSeo } from '@/composables/useSeo'

/** 列表卡片用到的条目字段（接口返回的子集） */
interface KbEntry {
  id: number
  type: string
  title: string
  summary?: string | null
  tags?: string[] | null
  license_name?: string | null
}

type KbTypeCode = 'knowledge' | 'tutorial' | 'case' | 'faq'

/** 与 api/kb.php 白名单一致的四种内容类型；后端暂无分类/主题/难度字段 */
const TYPE_OPTIONS: { code: KbTypeCode; label: string }[] = [
  { code: 'knowledge', label: '知识点' },
  { code: 'tutorial', label: '教程' },
  { code: 'case', label: '案例' },
  { code: 'faq', label: '问答' }
]
const TYPE_CODES = new Set<string>(TYPE_OPTIONS.map((t) => t.code))

const MAX_TAGS = 3
const LIMIT = 12

const { getEntries } = useKbApi()
const route = useRoute()
const router = useRouter()

useSeo(() => ({
  description: '知识库：词条、古籍与公版书、开放教材与教程，每条都标来源、许可与引用格式，可直接复制引用。',
  path: '/kb'
}))

const list = ref<KbEntry[]>([])
const total = ref(0)
const page = ref(1)
const totalPages = ref(1)
const loading = ref(false)
const loadingMore = ref(false)
const error = ref('')

const q = ref('')
const type = ref('')

const moreRef = ref<HTMLElement | null>(null)
let observer: IntersectionObserver | null = null

const hasMore = computed<boolean>(() => page.value < totalPages.value)
const activeFilterCount = computed<number>(() => (type.value ? 1 : 0))

const resultSummary = computed<string>(() => {
  if (loading.value && !list.value.length) return '正在加载知识条目…'
  if (error.value && !list.value.length) return '知识库暂时不可用'
  const typeLabel = type.value ? kbTypeLabel(type.value) : '全部类型'
  return `${total.value} 条 · ${typeLabel}`
})

function tagCount(item: KbEntry): number {
  return Array.isArray(item.tags) ? item.tags.length : 0
}

function visibleTags(item: KbEntry): string[] {
  return (Array.isArray(item.tags) ? item.tags : []).slice(0, MAX_TAGS)
}

function normalizeType(value: unknown): string {
  return typeof value === 'string' && TYPE_CODES.has(value) ? value : ''
}

async function fetchPage(targetPage: number, append = false): Promise<void> {
  if (append) {
    loadingMore.value = true
  } else {
    loading.value = true
  }
  error.value = ''
  try {
    const res = await getEntries({
      page: targetPage,
      limit: LIMIT,
      q: q.value,
      type: type.value
    })
    if (!res || res.success === false) {
      error.value = (res && res.message) || '加载失败'
      if (!append) list.value = []
      return
    }
    const data = res.data || {}
    const rows: KbEntry[] = data.list || []
    list.value = append ? [...list.value, ...rows] : rows
    total.value = data.total || 0
    totalPages.value = data.totalPages || 1
    page.value = targetPage
  } catch {
    error.value = '加载失败，请稍后重试'
    if (!append) list.value = []
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

/** 搜索/切换类型后把可分享状态同步到 URL；相同值会被 route query watcher 拦截 */
function syncQuery(): void {
  const query: Record<string, string> = {}
  if (q.value) query.q = q.value
  if (type.value) query.type = type.value
  void router.replace({ path: '/kb', query })
}

function applySearch(): void {
  syncQuery()
  void fetchPage(1)
}

function selectType(code: string): void {
  if (type.value === code) return
  type.value = code
  syncQuery()
  void fetchPage(1)
}

function clearFilters(): void {
  q.value = ''
  type.value = ''
  void router.replace({ path: '/kb' })
  void fetchPage(1)
}

function reload(): void {
  void fetchPage(1)
}

function loadMore(): void {
  if (!hasMore.value || loadingMore.value) return
  void fetchPage(page.value + 1, true)
}

/** 浏览器前进后退或首页带 q 跳入时，同步本地状态并重新加载 */
watch(
  () => [route.query.q, route.query.type] as const,
  ([nextQRaw, nextTypeRaw]) => {
    const nextQ = typeof nextQRaw === 'string' ? nextQRaw : ''
    const nextType = normalizeType(nextTypeRaw)
    if (nextQ === q.value && nextType === type.value) return
    q.value = nextQ
    type.value = nextType
    void fetchPage(1)
  }
)

/** 哨兵随 hasMore 挂载/卸载；rootMargin 提前 300px 预取 */
watch(
  hasMore,
  async (more) => {
    await nextTick()
    observer?.disconnect()
    observer = null
    if (!more || !moreRef.value || !('IntersectionObserver' in window)) return
    observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) loadMore()
      },
      { rootMargin: '300px 0px' }
    )
    observer.observe(moreRef.value)
  },
  { flush: 'post' }
)

onMounted(() => {
  q.value = typeof route.query.q === 'string' ? route.query.q : ''
  type.value = normalizeType(route.query.type)
  void fetchPage(1)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  observer = null
})
</script>

<style scoped>
.kb-page {
  display: flex;
  flex-direction: column;
  gap: 18px;
  max-width: none;
  margin: 0 auto;
  padding: 8px 0 64px;
}

/* ---------------- 顶部：标题计数 + 搜索 ---------------- */
.kb-toolbar {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
  flex-wrap: wrap;
}

.kb-title h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.kb-title p {
  margin: 0;
  color: var(--text-3);
  font-size: 14px;
  font-variant-numeric: tabular-nums;
}

.kb-toolbar__controls {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  flex: 1 1 420px;
  flex-wrap: wrap;
}

.kb-search {
  position: relative;
  flex: 1 1 260px;
  max-width: 430px;
}

.kb-search svg {
  position: absolute;
  top: 50%;
  left: 14px;
  color: var(--text-3);
  transform: translateY(-50%);
  pointer-events: none;
}

.kb-search input {
  width: 100%;
  height: 42px;
  padding: 0 14px 0 40px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--text);
  font-size: 14px;
  transition:
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.kb-search input:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 62%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent);
}

/* ---------------- 布局：240px 侧栏 + 卡片网格 ---------------- */
.kb-layout {
  display: grid;
  grid-template-columns: 240px minmax(0, 1fr);
  align-items: start;
  gap: 24px;
}

.kb-sidebar {
  position: sticky;
  top: 84px;
  min-width: 0;
}

.kb-main {
  display: flex;
  flex-direction: column;
  min-width: 0;
  gap: 16px;
}

.filter-panel {
  padding: 18px 16px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

.filter-panel__head {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 14px;
  font-size: 16px;
  font-weight: 800;
}

.filter-panel__count {
  display: inline-grid;
  place-items: center;
  min-width: 20px;
  height: 20px;
  padding: 0 6px;
  border-radius: var(--radius-pill);
  background: var(--accent);
  color: var(--accent-ink);
  font-size: 12px;
  font-weight: 800;
}

.filter-group {
  padding: 14px 0;
  border-top: 1px solid var(--line);
}

.filter-group:first-of-type {
  padding-top: 0;
  border-top: 0;
}

.filter-group__title {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 12px;
  font-size: 14px;
  font-weight: 800;
}

.filter-group__title::before {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--accent);
  box-shadow: 0 0 10px color-mix(in srgb, var(--accent) 80%, transparent);
  content: '';
}

.filter-chip-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.filter-chip {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 34px;
  padding: 7px 13px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text-dim);
  font-size: 13px;
  font-weight: 700;
  line-height: 1.1;
  white-space: nowrap;
  cursor: pointer;
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    color var(--dur-fast, 160ms) var(--ease-out, ease),
    background-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.filter-chip:hover {
  color: var(--text);
  border-color: color-mix(in srgb, var(--accent) 46%, var(--glass-line));
  transform: translateY(-1px);
}

.filter-chip.is-active {
  color: var(--accent-ink);
  border-color: transparent;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  box-shadow: 0 12px 28px -16px color-mix(in srgb, var(--accent) 95%, transparent);
}

.filter-chip:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.filter-reset {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  min-height: 42px;
  margin-top: 16px;
  border: 0;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
  transition: transform var(--dur-fast, 160ms) var(--ease-out, ease);
}

.filter-reset:hover {
  transform: translateY(-1px);
}

.filter-reset:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------------- 移动端横向筛选 ---------------- */
.kb-mobilebar {
  display: none;
  align-items: center;
  gap: 10px;
}

.kb-chiprow {
  display: flex;
  flex: 1;
  min-width: 0;
  gap: 8px;
  padding: 2px 2px 8px;
  overflow-x: auto;
  scroll-snap-type: x proximity;
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}

.kb-chiprow::-webkit-scrollbar {
  display: none;
}

.kb-chiprow .filter-chip {
  scroll-snap-align: start;
}

/* ---------------- 知识卡片网格（无封面，纯文字卡，桌面 3 列） ---------------- */
.kb-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 18px;
}

.kb-card {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
  padding: 18px 18px 16px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  color: inherit;
  text-decoration: none;
  -webkit-backdrop-filter: blur(16px) saturate(150%);
  backdrop-filter: blur(16px) saturate(150%);
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.kb-card:hover {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  box-shadow: 0 22px 48px -28px color-mix(in srgb, var(--accent) 70%, transparent);
  transform: translateY(-2px);
}

.kb-card:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.kb-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.kb-card__type {
  flex: 0 0 auto;
  padding: 3px 11px;
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--accent) 13%, transparent);
  color: var(--accent);
  font-size: 12px;
  font-weight: 800;
  line-height: 1.4;
}

.kb-card__lic {
  min-width: 0;
  overflow: hidden;
  color: var(--text-3);
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.kb-card__title {
  margin: 0;
  color: var(--text);
  font-size: 16px;
  font-weight: 800;
  line-height: 1.45;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.kb-card__sum {
  margin: 0;
  color: var(--text-dim);
  font-size: 13.5px;
  line-height: 1.65;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.kb-card__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: auto;
  padding-top: 2px;
}

.kb-tag {
  max-width: 100%;
  padding: 2px 9px;
  border-radius: var(--radius-pill);
  background: var(--surface-hover);
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.5;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.kb-tag--more {
  background: transparent;
  border: 1px solid var(--line);
}

/* ---------------- 骨架卡 ---------------- */
.kb-skeleton-card {
  display: flex;
  flex-direction: column;
  gap: 11px;
  min-height: 168px;
  padding: 18px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
}

.kb-skeleton-chip {
  width: 58px;
  height: 22px;
  border-radius: var(--radius-pill);
  background: var(--surface-hover);
}

.kb-skeleton-line {
  display: block;
  height: 12px;
  border-radius: var(--radius-pill);
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: kbShimmer 1.4s linear infinite;
}

.kb-skeleton-line--title {
  width: 86%;
  height: 16px;
}

.kb-skeleton-line--short {
  width: 58%;
}

@keyframes kbShimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---------------- 空/错状态与加载更多 ---------------- */
.kb-empty {
  margin: 8px 0 24px;
  padding: clamp(38px, 6vw, 72px) 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  text-align: center;
}

.kb-empty__icon {
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  margin: 0 auto 16px;
  border: 1px solid color-mix(in srgb, var(--accent) 34%, transparent);
  border-radius: 20px;
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--accent);
  font-size: 28px;
  font-weight: 900;
}

.kb-empty h2 {
  margin: 0 0 8px;
  font-size: 22px;
}

.kb-empty p {
  max-width: 420px;
  margin: 0 auto 20px;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.7;
}

.kb-empty__clear {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 42px;
  padding: 0 24px;
  border: 0;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.kb-empty__clear:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.kb__more {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  margin-top: 28px;
}

.kb__more-error {
  margin: 0;
  color: var(--text-dim);
  font-size: 13px;
}

.kb__loadmore {
  min-height: 42px;
  padding: 0 24px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--text);
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
}

.kb__loadmore:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.kb__end {
  padding-top: 24px;
  margin: 0;
  color: var(--text-3);
  font-size: 13px;
  text-align: center;
}

/* ---------------- 响应式 ---------------- */
@media (max-width: 1024px) {
  .kb-layout {
    grid-template-columns: minmax(0, 1fr);
  }

  .kb-sidebar {
    display: none;
  }

  .kb-mobilebar {
    display: flex;
  }

  .kb-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 768px) {
  .kb-page {
    gap: 14px;
    padding-top: 4px;
  }

  .kb-toolbar {
    align-items: stretch;
  }

  .kb-toolbar__controls {
    flex-basis: 100%;
    justify-content: stretch;
  }

  .kb-search {
    max-width: none;
  }

  .kb-grid {
    gap: 12px;
  }

  .kb-chiprow .filter-chip {
    min-height: 40px;
  }
}

@media (max-width: 480px) {
  .kb-title h1 {
    font-size: 27px;
  }

  /* 窄屏单列：纯文字卡信息密度高，单列比双列更可读、触摸目标更宽 */
  .kb-grid {
    grid-template-columns: minmax(0, 1fr);
    gap: 10px;
  }

  .kb-card {
    padding: 16px 15px 14px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .kb-skeleton-line {
    animation: none;
  }

  .filter-chip,
  .filter-reset,
  .kb-card {
    transition: none;
  }
}
</style>
