<template>
  <section class="assets">
    <header class="assets__head">
      <div>
        <h1>素材库</h1>
        <p class="assets__sub">开放许可的图片、图标与纹理，许可与来源都写在明处。</p>
      </div>
      <router-link class="assets__submit" to="/assets/submit">投稿素材 →</router-link>
    </header>

    <div class="assets__filters">
      <input
        v-model.trim="q"
        class="assets__input"
        type="search"
        placeholder="搜索标题…"
        @keyup.enter="search"
      />
      <select v-model="kind" class="assets__select" aria-label="素材类型" @change="search">
        <option value="">全部类型</option>
        <option v-for="k in kindOptions" :key="k.code" :value="k.code">
          {{ kindLabel(k.code) }}<template v-if="k.count">（{{ k.count }}）</template>
        </option>
      </select>
      <select v-model="topic" class="assets__select" aria-label="题材" @change="search">
        <option value="">全部题材</option>
        <option v-for="t in topicOptions" :key="t.code" :value="t.code">
          {{ t.name || t.code }}<template v-if="t.count">（{{ t.count }}）</template>
        </option>
      </select>
      <select v-model="ratio" class="assets__select" aria-label="画面比例" @change="search">
        <option value="">全部比例</option>
        <option value="landscape">横图</option>
        <option value="portrait">竖图</option>
        <option value="square">方图</option>
        <option value="wide">超宽（≥2:1）</option>
      </select>
      <select v-model="license" class="assets__select" aria-label="许可" @change="search">
        <option value="">全部许可</option>
        <option v-for="l in filters.licenses" :key="l.code" :value="l.code">
          {{ l.name || l.code }}（{{ l.count }}）
        </option>
      </select>
      <select v-model="source" class="assets__select" aria-label="来源" @change="search">
        <option value="">全部来源</option>
        <option v-for="s in filters.sources" :key="s.code" :value="s.code">
          {{ s.name || s.code }}（{{ s.count }}）
        </option>
      </select>
      <select v-model="sort" class="assets__select" aria-label="排序方式" @change="search">
        <option value="latest">最新入库</option>
        <option value="quality">质量优先</option>
        <option value="relevance" title="需关键词至少 2 个字，否则按质量优先">相关度优先</option>
      </select>
      <label class="assets__check">
        <input v-model="commercial" type="checkbox" @change="search" />
        仅看可商用
      </label>
      <button class="assets__btn" @click="search">搜索</button>
    </div>

    <div v-if="loading" class="assets__grid" aria-busy="true" aria-label="素材加载中">
      <div v-for="n in 12" :key="n" class="card card--skeleton">
        <div class="card__media"></div>
        <div class="card__body">
          <span class="sk-line sk-line--title"></span>
          <span class="sk-line"></span>
        </div>
      </div>
    </div>
    <div v-else-if="error" class="assets__state">{{ error }}</div>
    <div v-else-if="!list.length" class="assets__state">还没有匹配的素材</div>

    <div v-else class="assets__grid">
      <router-link v-for="item in list" :key="item.id" :to="`/assets/${item.id}`" class="card fx-card">
        <div class="card__media">
          <img v-if="assetPreview(item)" :src="assetPreview(item)" :alt="item.title" loading="lazy" />
          <span v-else class="card__ph">{{ kindLabel(item.kind) }}</span>
        </div>
        <div class="card__body">
          <h2 class="card__title">{{ item.title }}</h2>
          <p class="card__meta">{{ item.author || '未知作者' }} · {{ item.source_name }}</p>
          <div class="card__tags">
            <span class="badge badge--topic">{{ kindLabel(item.kind) }}</span>
            <span v-if="item.topic_name" class="badge badge--topic">{{ item.topic_name }}</span>
            <span class="badge" :class="item.commercial_ok ? 'badge--ok' : 'badge--no'">
              {{ item.commercial_ok ? '可商用' : '非商用' }}
            </span>
            <span v-if="item.attribution_required" class="badge">需署名</span>
          </div>
        </div>
      </router-link>
    </div>

    <!-- 无限滚动：滚到底自动追加；按钮兜底，观察器不可用时仍能继续加载 -->
    <div v-if="hasMore" ref="moreRef" class="assets__more">
      <p v-if="error && list.length" class="assets__more-error">{{ error }}</p>
      <button class="assets__btn" :disabled="loadingMore" @click="loadMore">
        {{ loadingMore ? '正在加载…' : '加载更多' }}
      </button>
    </div>
    <p v-else-if="list.length" class="assets__state assets__state--end">已加载全部 {{ total }} 件</p>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAssetApi, assetPreview } from '@/api/assets'
import { useSeo } from '@/composables/useSeo'
import type { AssetLike, AssetFilterOption, AssetFilterSets } from '@/api/assets'

/** 列表卡片用到的素材字段 */
interface AssetRow extends AssetLike {
  id: number
  title: string
  kind: string
  author?: string | null
  source_name?: string | null
  commercial_ok?: boolean
  attribution_required?: boolean
}

const { getAssets, getAssetFilters } = useAssetApi()
const route = useRoute()

useSeo(() => ({
  description: '开放许可的图片、图标与纹理素材库：可按类型、许可、来源筛选，许可与署名写在明处，CC0/公有领域可直接打包导出。',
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

/** 类型下拉以接口计数为准；接口未返回时按八种形式补齐，保证首屏可用 */
const kindOptions = computed<AssetFilterOption[]>(() => {
  if (filters.value.kinds.length) return filters.value.kinds
  return Object.keys(KIND_LABELS).map((code) => ({ code, count: 0 }))
})

/** 题材下拉固定展示接口返回的受控题材；未加载时为空 */
const topicOptions = computed<AssetFilterOption[]>(() => filters.value.topics)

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

function loadMore() {
  if (!hasMore.value || loading.value || loadingMore.value) return
  page.value += 1
  void load()
}

function kindLabel(k: string): string {
  return KIND_LABELS[k] || '素材'
}

/** 从路由读关键词，供首页/快捷搜索「查看全部」直接落到列表 */
function routeQueryQ(): string {
  return typeof route.query.q === 'string' ? route.query.q : ''
}

/* ---------------- 无限滚动：哨兵进入视口即追加下一页 ---------------- */
const moreRef = ref<HTMLElement | null>(null)
let moreObserver: IntersectionObserver | null = null

onMounted(() => {
  q.value = routeQueryQ()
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

watch(
  () => route.query.q,
  () => {
    const next = routeQueryQ()
    if (next === q.value) return
    q.value = next
    search()
  }
)
</script>

<style scoped>
.assets {
  max-width: 1100px;
  margin: 0 auto;
  padding: 32px 20px 64px;
}
.assets__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}
.assets__head h1 {
  margin: 0 0 6px;
  font-size: 2rem;
  letter-spacing: 0.02em;
}
.assets__submit {
  height: 38px;
  display: inline-flex;
  align-items: center;
  padding: 0 16px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.9rem;
  text-decoration: none;
}
.assets__submit:hover {
  border-color: var(--accent);
  color: var(--accent);
}
.assets__sub {
  margin: 0 0 24px;
  color: var(--text-dim);
  font-size: 0.95rem;
}
.assets__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
  margin-bottom: 24px;
}
.assets__input,
.assets__select {
  height: 38px;
  padding: 0 12px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
  font-size: 0.9rem;
}
.assets__input {
  flex: 1 1 240px;
  min-width: 180px;
}
.assets__check {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.9rem;
  color: var(--text);
  cursor: pointer;
}
.assets__btn {
  height: 38px;
  padding: 0 18px;
  border: none;
  border-radius: 8px;
  background: var(--text);
  color: var(--bg);
  font-size: 0.9rem;
  cursor: pointer;
}
.assets__btn:hover {
  opacity: 0.86;
}
.assets__btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.assets__state {
  padding: 48px 0;
  text-align: center;
  color: var(--text-dim);
}
.assets__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 16px;
}
.card {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--surface);
  text-decoration: none;
  color: inherit;
  transition: transform 0.18s ease, box-shadow 0.18s ease;
}
.card:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 24px rgba(17, 24, 39, 0.08);
}
.card__media {
  position: relative;
  aspect-ratio: 4 / 3;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--surface-hover);
  overflow: hidden;
}
.card__media img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.card__ph {
  color: var(--text-3);
  font-size: 0.85rem;
}
.card__body {
  padding: 10px 12px 12px;
  /* 固定最小高度：标题 1–2 行、作者缺省与否都不会改变卡片高度，避免首屏 CLS */
  min-height: 92px;
}
.card--skeleton {
  pointer-events: none;
}
.sk-line {
  display: block;
  width: 70%;
  height: 12px;
  margin-bottom: 8px;
  border-radius: 4px;
  background: var(--surface-hover);
}
.sk-line--title {
  width: 85%;
  height: 16px;
}
.card__title {
  margin: 0 0 4px;
  color: var(--text);
  font-size: 0.95rem;
  line-height: 1.35;
  overflow: hidden;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}
.card__meta {
  margin: 0 0 8px;
  font-size: 0.78rem;
  color: var(--text-dim);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.card__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.badge {
  padding: 2px 7px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.72rem;
}
.badge--ok {
  background: #ecfdf5;
  color: #047857;
}
.badge--topic {
  background: var(--surface);
  border: 1px solid var(--line);
  color: var(--text);
}
.badge--no {
  background: #fef2f2;
  color: #b91c1c;
}
.assets__more {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  margin-top: 32px;
}
.assets__more-error {
  margin: 0;
  font-size: 0.86rem;
  color: var(--text-dim);
}
.assets__state--end {
  padding-top: 32px;
  font-size: 0.88rem;
}
@media (max-width: 640px) {
  .assets {
    padding: 20px 14px 48px;
  }
  .assets__grid {
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 12px;
  }
}
</style>
