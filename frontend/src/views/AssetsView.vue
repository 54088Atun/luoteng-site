<template>
  <section class="assets">
    <header class="assets-toolbar">
      <div class="assets-title">
        <h1>素材库</h1>
        <p aria-live="polite">{{ resultSummary }}</p>
      </div>

      <div class="assets-toolbar__controls">
        <label class="assets-search">
          <svg viewBox="0 0 24 24" width="17" height="17" fill="none" aria-hidden="true">
            <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2" />
            <path d="m20 20-3.2-3.2" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
          </svg>
          <input
            v-model.trim="q"
            type="search"
            placeholder="搜索素材标题…"
            aria-label="搜索素材标题"
            @keyup.enter="applySearch"
          />
        </label>

        <select v-model="sort" class="assets-sort" aria-label="排序方式" @change="search">
          <option value="latest">按入库时间倒序</option>
          <option value="quality">质量优先</option>
          <option value="relevance" title="需关键词至少 2 个字，否则按质量优先">相关度优先</option>
        </select>

        <router-link class="assets-submit" to="/assets/submit">投稿素材 →</router-link>
      </div>
    </header>

    <div class="assets-layout">
      <!-- PC / 平板侧栏：许可类型固定在第一组，来源与分类收起 -->
      <aside class="assets-sidebar" aria-label="素材筛选">
        <div class="filter-panel">
          <div class="filter-panel__head">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" aria-hidden="true">
              <path d="M4 6h16M7 12h10M10 18h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            </svg>
            <span>筛选</span>
            <span v-if="activeFilterCount" class="filter-panel__count">{{ activeFilterCount }}</span>
          </div>

          <section class="filter-group">
            <h2 class="filter-group__title">许可类型</h2>
            <div class="filter-chip-grid">
              <button
                type="button"
                class="filter-chip"
                :class="{ 'is-active': !license && !commercial }"
                :aria-pressed="!license && !commercial"
                @click="selectAllQuick"
              >
                全部
              </button>
              <button
                type="button"
                class="filter-chip filter-chip--commercial"
                :class="{ 'is-active': commercial }"
                :aria-pressed="commercial"
                @click="selectCommercial"
              >
                可商用
              </button>
              <button
                v-for="item in licenseOptions"
                :key="item.code"
                type="button"
                class="filter-chip"
                :class="{ 'is-active': license === item.code }"
                :aria-pressed="license === item.code"
                @click="selectLicense(item.code)"
              >
                {{ item.label }}
              </button>
            </div>
          </section>

          <section class="filter-group">
            <details class="filter-details">
              <summary>
                <span>来源</span>
                <svg class="filter-details__chevron" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true">
                  <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </summary>
              <div class="filter-radio-list">
                <button
                  type="button"
                  class="filter-radio"
                  :class="{ 'is-active': !source }"
                  @click="selectSource('')"
                >
                  <span>全部来源</span>
                </button>
                <button
                  v-for="item in filters.sources"
                  :key="item.code"
                  type="button"
                  class="filter-radio"
                  :class="{ 'is-active': source === item.code }"
                  @click="selectSource(item.code)"
                >
                  <span>{{ item.name || item.code }}</span>
                  <em>{{ item.count }}</em>
                </button>
              </div>
            </details>
          </section>

          <section class="filter-group">
            <details class="filter-details" open>
              <summary>
                <span>分类与比例</span>
                <svg class="filter-details__chevron" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true">
                  <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </summary>
              <div class="filter-fields">
                <label>
                  <span>素材类型</span>
                  <select v-model="kind" @change="search">
                    <option value="">全部类型</option>
                    <option v-for="k in kindOptions" :key="k.code" :value="k.code">
                      {{ kindLabel(k.code) }}<template v-if="k.count">（{{ k.count }}）</template>
                    </option>
                  </select>
                </label>
                <label>
                  <span>题材</span>
                  <select v-model="topic" @change="search">
                    <option value="">全部题材</option>
                    <option v-for="t in topicOptions" :key="t.code" :value="t.code">
                      {{ t.name || t.code }}<template v-if="t.count">（{{ t.count }}）</template>
                    </option>
                  </select>
                </label>
                <label>
                  <span>画面比例</span>
                  <select v-model="ratio" @change="search">
                    <option value="">全部比例</option>
                    <option value="landscape">横图</option>
                    <option value="portrait">竖图</option>
                    <option value="square">方图</option>
                    <option value="wide">超宽（≥2:1）</option>
                  </select>
                </label>
              </div>
            </details>
          </section>

          <button type="button" class="filter-reset" @click="clearFilters">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true">
              <path d="M12 3l2.2 4.6 5 .7-3.6 3.5.9 5-4.5-2.4-4.5 2.4.9-5L4.8 8.3l5-.7L12 3Z" fill="currentColor" />
            </svg>
            重置筛选
          </button>
        </div>
      </aside>

      <div class="assets-main">
        <!-- 移动端 / 窄屏：许可筛选横向滑动，高级筛选展开 -->
        <div class="assets-mobilebar">
          <div class="assets-chiprow" role="group" aria-label="快捷许可筛选">
            <button
              type="button"
              class="filter-chip"
              :class="{ 'is-active': !license && !commercial }"
              @click="selectAllQuick"
            >
              全部
            </button>
            <button
              type="button"
              class="filter-chip filter-chip--commercial"
              :class="{ 'is-active': commercial }"
              @click="selectCommercial"
            >
              可商用
            </button>
            <button
              v-for="item in licenseOptions"
              :key="`m-${item.code}`"
              type="button"
              class="filter-chip"
              :class="{ 'is-active': license === item.code }"
              @click="selectLicense(item.code)"
            >
              {{ item.label }}
            </button>
          </div>
          <button
            type="button"
            class="assets-mobilefilter-toggle"
            :aria-expanded="mobileFiltersOpen"
            aria-controls="assets-mobile-advanced"
            @click="mobileFiltersOpen = !mobileFiltersOpen"
          >
            筛选
          </button>
        </div>

        <div v-show="mobileFiltersOpen" id="assets-mobile-advanced" class="assets-mobile-advanced">
          <label>
            <span>来源</span>
            <select v-model="source" @change="applySearch">
              <option value="">全部来源</option>
              <option v-for="item in filters.sources" :key="`ms-${item.code}`" :value="item.code">
                {{ item.name || item.code }}（{{ item.count }}）
              </option>
            </select>
          </label>
          <label>
            <span>类型</span>
            <select v-model="kind" @change="applySearch">
              <option value="">全部类型</option>
              <option v-for="k in kindOptions" :key="`mk-${k.code}`" :value="k.code">{{ kindLabel(k.code) }}</option>
            </select>
          </label>
          <label>
            <span>题材</span>
            <select v-model="topic" @change="applySearch">
              <option value="">全部题材</option>
              <option v-for="t in topicOptions" :key="`mt-${t.code}`" :value="t.code">{{ t.name || t.code }}</option>
            </select>
          </label>
          <label>
            <span>比例</span>
            <select v-model="ratio" @change="applySearch">
              <option value="">全部比例</option>
              <option value="landscape">横图</option>
              <option value="portrait">竖图</option>
              <option value="square">方图</option>
              <option value="wide">超宽（≥2:1）</option>
            </select>
          </label>
          <button type="button" class="assets-mobileclear" @click="clearFilters">清除筛选</button>
        </div>

        <div v-if="loading" class="assets-grid" aria-busy="true" aria-label="素材加载中">
          <div v-for="n in 12" :key="n" class="assets-skeleton-card">
            <div class="assets-skeleton-card__media"></div>
            <div class="assets-skeleton-card__body">
              <span class="assets-skeleton-line assets-skeleton-line--title"></span>
              <span class="assets-skeleton-line"></span>
              <span class="assets-skeleton-line assets-skeleton-line--short"></span>
            </div>
          </div>
        </div>

        <div v-else-if="error && !list.length" class="assets-empty" role="alert">
          <div class="assets-empty__icon" aria-hidden="true">!</div>
          <h2>素材加载失败</h2>
          <p>{{ error }}</p>
          <button type="button" class="assets-empty__clear" @click="search">重新加载</button>
        </div>

        <div v-else-if="!list.length" class="assets-empty">
          <div class="assets-empty__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
              <rect x="3" y="4" width="18" height="16" rx="3" stroke="currentColor" stroke-width="1.8" />
              <circle cx="8.5" cy="9.5" r="1.6" fill="currentColor" />
              <path d="m4 17 5-4 4 3 3-2.5 4 3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </div>
          <h2>没有匹配的素材</h2>
          <p>试试减少许可、来源或题材条件，或更换关键词。</p>
          <button type="button" class="assets-empty__clear" @click="clearFilters">清除筛选</button>
        </div>

        <div v-else class="assets-grid">
          <AssetCard
            v-for="item in list"
            :id="item.id"
            :key="item.id"
            :title="item.title"
            :thumb="cardThumb(item)"
            :licenses="mapLicenseTypes(item)"
            :source="item.source_name || item.author || '未知来源'"
            :date="formatMonth(item.created_at)"
          />
        </div>

        <!-- 无限滚动：滚到底自动追加；按钮兜底，观察器不可用时仍能继续加载 -->
        <div v-if="hasMore" ref="moreRef" class="assets__more">
          <p v-if="error && list.length" class="assets__more-error">{{ error }}</p>
          <button type="button" class="assets__loadmore" :disabled="loadingMore" @click="loadMore">
            {{ loadingMore ? '正在加载…' : '加载更多' }}
          </button>
        </div>
        <p v-else-if="list.length" class="assets__end">已加载全部 {{ total }} 件</p>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAssetApi, assetPreview } from '@/api/assets'
import { useSeo } from '@/composables/useSeo'
import type { AssetLike, AssetFilterOption, AssetFilterSets } from '@/api/assets'
import AssetCard from '@/components/AssetCard.vue'
import type { LicenseType } from '@/components/LicenseBadge.vue'

/** 列表卡片用到的素材字段 */
interface AssetRow extends AssetLike {
  id: number
  title: string
  kind: string
  author?: string | null
  source_name?: string | null
  created_at?: string | null
  commercial_ok?: boolean
  attribution_required?: boolean
}

const { getAssets, getAssetFilters } = useAssetApi()
const route = useRoute()
const router = useRouter()

useSeo(() => ({
  description: '开放素材库：收录图片、插画、图标、纹理等内容，支持按题材、比例、类型、许可和来源筛选；详情页集中展示商用、署名与引用信息，符合条件的素材可打包导出并附授权清单。',
  path: '/assets'
}))

const list = ref<AssetRow[]>([])
const total = ref(0)
const page = ref(1)
const totalPages = ref(1)
const loading = ref(false)
const loadingMore = ref(false)
const error = ref('')

/** 还有下一页才显示「加载更多」，也是无限滚动的判定条件 */
const hasMore = computed<boolean>(() => page.value < totalPages.value)

const filters = ref<AssetFilterSets>({ licenses: [], sources: [], kinds: [], topics: [] })

const q = ref('')
const kind = ref('')
const topic = ref('')
const ratio = ref('')
const license = ref('')
const source = ref('')
const sort = ref('latest')
const commercial = ref(false)
const mobileFiltersOpen = ref(false)

const KIND_LABELS: Record<string, string> = {
  photo: '图片',
  illustration: '插画',
  icon: '图标',
  texture: '纹理',
  model: '模型',
  audio: '音频',
  video: '视频',
  other: '其他'
}

const SORT_LABELS: Record<string, string> = {
  latest: '按入库时间倒序',
  quality: '质量优先',
  relevance: '按相关度优先'
}

const sortLabel = computed<string>(() => SORT_LABELS[sort.value] || SORT_LABELS.latest)

const resultSummary = computed<string>(() => {
  if (loading.value && !list.value.length) return '正在加载素材…'
  if (error.value && !list.value.length) return '素材暂时不可用'
  return `${total.value} 件 · ${sortLabel.value}`
})

/** 类型下拉以接口计数为准；接口未返回时按八种形式补齐，保证首屏可用 */
const kindOptions = computed<AssetFilterOption[]>(() => {
  if (filters.value.kinds.length) return filters.value.kinds
  return Object.keys(KIND_LABELS).map((code) => ({ code, count: 0 }))
})

/** 题材下拉固定展示接口返回的受控题材；未加载时为空 */
const topicOptions = computed<AssetFilterOption[]>(() => filters.value.topics)

function licenseShortLabel(code: string, name?: string | null): string {
  switch (code) {
    case 'cc0':
      return 'CC0 免署名'
    case 'pd':
      return '公共领域'
    case 'by':
      return 'CC BY 需署名'
    case 'by-sa':
      return 'CC BY-SA'
    case 'apache-2':
      return 'Apache-2.0'
    default:
      return name || code
  }
}

const LICENSE_PRIORITY: Record<string, number> = {
  cc0: 1,
  by: 2,
  'by-sa': 3,
  pd: 4,
  'apache-2': 5
}

interface LicenseChip {
  code: string
  label: string
  count?: number
}

/** 许可 chips 以接口 facet 为准；URL 带入但 facet 尚未返回的 code（如 by）也保留，避免首页胶囊落到无激活态 */
const licenseOptions = computed<LicenseChip[]>(() => {
  const map = new Map<string, LicenseChip>()
  for (const item of filters.value.licenses) {
    map.set(item.code, {
      code: item.code,
      label: licenseShortLabel(item.code, item.name),
      count: item.count
    })
  }
  if (license.value && !map.has(license.value)) {
    map.set(license.value, { code: license.value, label: licenseShortLabel(license.value) })
  }
  return [...map.values()].sort((a, b) => {
    const pa = LICENSE_PRIORITY[a.code] ?? 90
    const pb = LICENSE_PRIORITY[b.code] ?? 90
    return pa === pb ? a.code.localeCompare(b.code) : pa - pb
  })
})

const activeFilterCount = computed<number>(
  () =>
    Number(Boolean(q.value)) +
    Number(Boolean(kind.value)) +
    Number(Boolean(topic.value)) +
    Number(Boolean(ratio.value)) +
    Number(Boolean(license.value)) +
    Number(Boolean(source.value)) +
    Number(commercial.value)
)

const LIMIT = 24

/** reset=true 时回到第 1 页并替换列表；false 时按当前页码追加 */
async function load(reset = false) {
  if (reset) {
    page.value = 1
    loading.value = true
  } else {
    loadingMore.value = true
  }
  error.value = ''
  try {
    const res = await getAssets({
      page: page.value,
      limit: LIMIT,
      q: q.value,
      kind: kind.value,
      topic: topic.value,
      ratio: ratio.value,
      license: license.value,
      source: source.value,
      sort: sort.value,
      commercial: commercial.value ? 1 : ''
    })
    if (!res || res.success === false) {
      error.value = (res && res.message) || '加载失败'
      if (reset) list.value = []
      else page.value -= 1
      return
    }
    const data = res.data || {}
    const rows: AssetRow[] = Array.isArray(data.list) ? data.list : []
    list.value = reset ? rows : list.value.concat(rows)
    total.value = data.total || 0
    totalPages.value = data.totalPages || 1
  } catch {
    error.value = '加载失败，请稍后重试'
    if (reset) list.value = []
    else page.value -= 1
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

/** 筛选项单独加载：失败时只记日志，不影响列表与搜索 */
async function loadFilters() {
  try {
    const res = await getAssetFilters()
    const data = res && res.success !== false ? res.data : null
    if (!data) return
    if (Array.isArray(data.licenses)) filters.value.licenses = data.licenses
    if (Array.isArray(data.sources)) filters.value.sources = data.sources
    if (Array.isArray(data.kinds)) filters.value.kinds = data.kinds
    if (Array.isArray(data.topics)) filters.value.topics = data.topics
  } catch (e) {
    console.error('[AssetsView] 筛选项加载失败', e)
  }
}

function search() {
  void load(true)
}

function applySearch() {
  mobileFiltersOpen.value = false
  search()
}

function selectAllQuick() {
  license.value = ''
  commercial.value = false
  applySearch()
}

function selectCommercial() {
  commercial.value = !commercial.value
  // 快捷筛选保持单选语义：可商用与具体许可 code 不叠加，避免 chips 出现两个激活态
  if (commercial.value) license.value = ''
  applySearch()
}

function selectLicense(code: string) {
  commercial.value = false
  license.value = license.value === code ? '' : code
  applySearch()
}

function selectSource(code: string) {
  source.value = source.value === code ? '' : code
  applySearch()
}

function clearFilters() {
  q.value = ''
  kind.value = ''
  topic.value = ''
  ratio.value = ''
  license.value = ''
  source.value = ''
  sort.value = 'latest'
  commercial.value = false
  mobileFiltersOpen.value = false
  // 清掉 URL 中的 q/license/commercial，避免路由 watcher 把刚清空的状态再写回
  void router.replace({ path: '/assets' }).catch(() => {})
  search()
}

function loadMore() {
  if (!hasMore.value || loading.value || loadingMore.value) return
  page.value += 1
  void load()
}

function kindLabel(k: string): string {
  return KIND_LABELS[k] || '素材'
}

/** created_at 形如「2026-07-28 12:20:45」，卡片只显示到月份 */
function formatMonth(value?: string | null): string {
  const m = /^(\d{4})-(\d{2})/.exec(String(value || ''))
  return m ? `${m[1]}.${m[2]}` : ''
}

/** 接口取不到封面时使用内联占位，避免 AssetCard 的空 src 对当前页发请求 */
const CARD_THUMB_FALLBACK =
  'data:image/svg+xml,' +
  encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" width="640" height="480" viewBox="0 0 640 480">
      <defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" stop-color="#1b1f3a"/><stop offset="1" stop-color="#0b0d1c"/>
      </linearGradient></defs>
      <rect width="640" height="480" fill="url(#g)"/>
      <text x="50%" y="50%" fill="#8b6bff" font-family="sans-serif" font-size="28"
        text-anchor="middle" dominant-baseline="middle">LUTO</text>
    </svg>`
  )

function cardThumb(item: AssetRow): string {
  return assetPreview(item) || CARD_THUMB_FALLBACK
}

/** 列表接口给 license_code / license_name 与商业/署名标记，归并到四态徽章 */
function mapLicenseTypes(item: AssetRow): LicenseType[] {
  const code = String(item.license_code || '').trim().toLowerCase()
  const name = String(item.license_name || '')
  const hay = `${code} ${name}`.toLowerCase()

  // 非商用/禁止衍生必须先于「需署名」判断：by-nc、by-nd 也带署名要求，但结论是仅个人/受限使用
  if (
    ['by-nc', 'by-nd'].includes(code) ||
    item.commercial_ok === false ||
    /非商用|仅个人|non[\s-]?commercial|personal/.test(hay)
  ) {
    return ['personal']
  }
  if (code === 'cc0' || /(^|[^a-z])cc0([^a-z]|$)/.test(hay)) return ['free']
  if (code === 'pd' || /public\s*domain|公有领域|公共领域/.test(hay)) return ['public']
  if (
    ['by', 'by-sa', 'apache-2'].includes(code) ||
    item.attribution_required === true ||
    /(^|[^a-z])by(-sa)?([^a-z]|$)|署名|attribution/.test(hay)
  ) {
    return ['attribution']
  }
  return []
}

/** 从路由读初始筛选，供首页许可胶囊与快捷搜索直接落到列表 */
function routeQueryQ(): string {
  return typeof route.query.q === 'string' ? route.query.q : ''
}

function routeQueryLicense(): string {
  return typeof route.query.license === 'string' ? route.query.license : ''
}

function routeQueryCommercial(): boolean {
  return route.query.commercial === '1' || route.query.commercial === 'true'
}

/* ---------------- 无限滚动：哨兵进入视口即追加下一页 ---------------- */
const moreRef = ref<HTMLElement | null>(null)
let moreObserver: IntersectionObserver | null = null

onMounted(() => {
  q.value = routeQueryQ()
  license.value = routeQueryLicense()
  commercial.value = routeQueryCommercial()
  void loadFilters()
  void load(true)

  if (typeof IntersectionObserver !== 'undefined') {
    moreObserver = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) loadMore()
      },
      // 提前 400px 预取，滚动到底前下一批已就位
      { rootMargin: '400px' }
    )
    // 哨兵是 v-if 渲染的，挂载/卸载都要重新绑定
    watch(
      moreRef,
      (el) => {
        if (!moreObserver) return
        moreObserver.disconnect()
        if (el) moreObserver.observe(el)
      },
      { flush: 'post' }
    )
  }
})

onBeforeUnmount(() => {
  moreObserver?.disconnect()
  moreObserver = null
})

// 首页胶囊或浏览器前进/后退带来的 query 变化；与 clearFilters 的 router.replace 通过等值判断避免重复请求
watch(
  () => [route.query.q, route.query.license, route.query.commercial],
  () => {
    const nextQ = routeQueryQ()
    const nextLicense = routeQueryLicense()
    const nextCommercial = routeQueryCommercial()
    if (nextQ === q.value && nextLicense === license.value && nextCommercial === commercial.value) return
    q.value = nextQ
    license.value = nextLicense
    commercial.value = nextCommercial
    search()
  }
)
</script>

<style scoped>
.assets {
  display: flex;
  flex-direction: column;
  gap: 18px;
  max-width: none;
  margin: 0 auto;
  padding: 8px 0 64px;
}

/* ---------------- 顶部：标题计数 + 搜索/排序/投稿 ---------------- */
.assets-toolbar {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
  flex-wrap: wrap;
}

.assets-title h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.assets-title p {
  margin: 0;
  color: var(--text-3);
  font-size: 14px;
  font-variant-numeric: tabular-nums;
}

.assets-toolbar__controls {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  flex: 1 1 420px;
  flex-wrap: wrap;
}

.assets-search {
  position: relative;
  flex: 1 1 260px;
  max-width: 430px;
}

.assets-search svg {
  position: absolute;
  top: 50%;
  left: 14px;
  color: var(--text-3);
  transform: translateY(-50%);
  pointer-events: none;
}

.assets-search input {
  width: 100%;
  height: 42px;
  padding: 0 14px 0 40px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--text);
  font-size: 14px;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
}

.assets-search input:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 62%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent);
}

.assets-sort {
  height: 42px;
  padding: 0 36px 0 14px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--text);
  font-size: 14px;
  cursor: pointer;
}

.assets-submit {
  display: inline-flex;
  align-items: center;
  height: 42px;
  padding: 0 18px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg-soft);
  color: var(--text);
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    transform var(--dur-fast) var(--ease-out);
}

.assets-submit:hover {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  transform: translateY(-1px);
}

/* ---------------- 布局：240px 侧栏 + 卡片网格 ---------------- */
.assets-layout {
  display: grid;
  grid-template-columns: 240px minmax(0, 1fr);
  align-items: start;
  gap: 24px;
}

.assets-sidebar {
  position: sticky;
  top: 84px;
  min-width: 0;
}

.assets-main {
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
  box-shadow: 0 24px 70px -46px rgba(0, 0, 0, 0.8);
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
  color: var(--accent-ink, #fff);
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
    transform var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    background-color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
}

.filter-chip:hover {
  color: var(--text);
  border-color: color-mix(in srgb, var(--accent) 46%, var(--glass-line));
  transform: translateY(-1px);
}

.filter-chip.is-active {
  color: var(--accent-ink, #fff);
  border-color: transparent;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  box-shadow: 0 12px 28px -16px color-mix(in srgb, var(--accent) 95%, transparent);
}

.filter-chip--commercial.is-active {
  background: linear-gradient(135deg, var(--lic-free) 0%, color-mix(in srgb, var(--lic-free) 58%, var(--accent2)) 130%);
}

.filter-details summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  list-style: none;
  cursor: pointer;
  font-size: 14px;
  font-weight: 800;
}

.filter-details summary::-webkit-details-marker {
  display: none;
}

.filter-details__chevron {
  color: var(--text-3);
  transition: transform var(--dur-fast) var(--ease-out);
}

.filter-details[open] .filter-details__chevron {
  transform: rotate(180deg);
}

.filter-radio-list {
  display: flex;
  flex-direction: column;
  gap: 4px;
  max-height: 244px;
  margin-top: 12px;
  overflow-y: auto;
}

.filter-radio {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  width: 100%;
  padding: 8px 10px;
  border: 0;
  border-radius: var(--radius-sm);
  background: transparent;
  color: var(--text-dim);
  font-size: 13px;
  text-align: left;
  cursor: pointer;
}

.filter-radio span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.filter-radio em {
  flex: 0 0 auto;
  color: var(--text-3);
  font-size: 12px;
  font-style: normal;
  font-variant-numeric: tabular-nums;
}

.filter-radio:hover {
  color: var(--text);
  background: var(--surface-hover);
}

.filter-radio.is-active {
  color: var(--text);
  background: var(--surface-hover);
  font-weight: 800;
}

.filter-fields {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 12px;
}

.filter-fields label,
.assets-mobile-advanced label {
  display: flex;
  flex-direction: column;
  gap: 6px;
  color: var(--text-3);
  font-size: 12px;
  font-weight: 700;
}

.filter-fields select,
.assets-mobile-advanced select {
  width: 100%;
  height: 38px;
  padding: 0 10px;
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  background: var(--surface);
  color: var(--text);
  font-size: 13px;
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
  color: var(--accent-ink, #fff);
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
  transition: transform var(--dur-fast) var(--ease-out);
}

.filter-reset:hover {
  transform: translateY(-1px);
}

/* ---------------- 移动端横向筛选 ---------------- */
.assets-mobilebar {
  display: none;
  align-items: center;
  gap: 10px;
}

.assets-chiprow {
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

.assets-chiprow::-webkit-scrollbar {
  display: none;
}

.assets-chiprow .filter-chip {
  scroll-snap-align: start;
}

.assets-mobilefilter-toggle {
  flex: 0 0 auto;
  min-height: 36px;
  padding: 0 15px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--text);
  font-size: 13px;
  font-weight: 800;
  cursor: pointer;
}

.assets-mobile-advanced {
  display: none;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  padding: 14px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
}

.assets-mobileclear {
  grid-column: 1 / -1;
  min-height: 38px;
  border: 1px solid color-mix(in srgb, var(--accent) 45%, var(--glass-line));
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--text);
  font-weight: 800;
  cursor: pointer;
}

/* ---------------- 素材网格 ---------------- */
.assets-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 18px;
}

.assets-grid :deep(.asset-card) {
  height: 100%;
}

.assets-skeleton-card {
  overflow: hidden;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
}

.assets-skeleton-card__media {
  aspect-ratio: 4 / 3;
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: assetsShimmer 1.4s linear infinite;
}

.assets-skeleton-card__body {
  display: flex;
  flex-direction: column;
  gap: 9px;
  padding: 16px;
}

.assets-skeleton-line {
  display: block;
  height: 12px;
  border-radius: var(--radius-pill);
  background: var(--surface-hover);
}

.assets-skeleton-line--title {
  width: 86%;
  height: 16px;
}

.assets-skeleton-line--short {
  width: 58%;
}

@keyframes assetsShimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---------------- 空/错状态与加载更多 ---------------- */
.assets-empty {
  margin: 8px 0 24px;
  padding: clamp(38px, 6vw, 72px) 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  text-align: center;
}

.assets-empty__icon {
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

.assets-empty h2 {
  margin: 0 0 8px;
  font-size: 22px;
}

.assets-empty p {
  max-width: 420px;
  margin: 0 auto 20px;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.7;
}

.assets-empty__clear {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 42px;
  padding: 0 24px;
  border: 0;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink, #fff);
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.assets__more {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  margin-top: 28px;
}

.assets__more-error {
  margin: 0;
  color: var(--text-dim);
  font-size: 13px;
}

.assets__loadmore {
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

.assets__loadmore:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.assets__end {
  padding-top: 24px;
  margin: 0;
  color: var(--text-3);
  font-size: 13px;
  text-align: center;
}

/* ---------------- 响应式 ---------------- */
@media (max-width: 1280px) {
  .assets-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 1024px) {
  .assets-layout {
    grid-template-columns: minmax(0, 1fr);
  }

  .assets-sidebar {
    display: none;
  }

  .assets-mobilebar {
    display: flex;
  }

  .assets-mobile-advanced {
    display: grid;
  }

  .assets-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 768px) {
  .assets {
    gap: 14px;
    padding-top: 4px;
  }

  .assets-toolbar {
    align-items: stretch;
  }

  .assets-toolbar__controls {
    flex-basis: 100%;
    justify-content: stretch;
  }

  .assets-search {
    max-width: none;
  }

  .assets-sort {
    flex: 1 1 180px;
  }

  .assets-submit {
    flex: 0 0 auto;
  }

  .assets-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
  }
}

@media (max-width: 480px) {
  .assets-title h1 {
    font-size: 27px;
  }

  .assets-submit {
    display: none;
  }

  .assets-mobile-advanced {
    grid-template-columns: 1fr;
  }

  .assets-grid {
    gap: 10px;
  }

  .assets-grid :deep(.asset-card__body) {
    gap: 6px;
    padding: 12px;
  }

  .assets-grid :deep(.asset-card__title) {
    font-size: 14px;
  }

  .assets-grid :deep(.asset-card__licenses) {
    gap: 6px;
  }

  .assets-grid :deep(.lic-badge) {
    height: 18px;
    padding: 0 6px;
    font-size: 11px;
  }

  .assets-skeleton-card__body {
    padding: 12px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .assets-skeleton-card__media {
    animation: none;
  }

  .filter-chip,
  .assets-submit,
  .filter-reset {
    transition: none;
  }
}
</style>
