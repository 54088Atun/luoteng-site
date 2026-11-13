<template>
  <div>
    <div class="gallery-hero">
      <h1>作品集</h1>
      <p>浏览全部作品</p>
    </div>

    <div class="gallery-toolbar">
      <select v-model="perPage" @change="onPerPageChange">
        <option :value="9">每页 9 个</option>
        <option :value="18">每页 18 个</option>
        <option :value="27">每页 27 个</option>
      </select>
    </div>

    <div class="gallery-container">
      <div class="gallery-search">
        <input
          v-model="search"
          type="text"
          placeholder="搜索作品..."
          @input="onSearchInput"
        />
      </div>

      <div v-if="categories.length" class="filter-bar">
        <button
          class="filter-chip"
          :class="{ active: !activeCategory }"
          @click="selectCategory('')"
        >全部</button>
        <button
          v-for="cat in categories"
          :key="cat"
          class="filter-chip"
          :class="{ active: activeCategory === cat }"
          @click="selectCategory(cat)"
        >{{ cat }}</button>
      </div>

      <div v-if="tags.length" class="tag-block">
        <div class="tag-bar" :class="{ collapsed: tagCollapsed }">
          <span
            v-for="t in visibleTags"
            :key="t.name"
            class="tag-chip"
            :class="{ active: activeTag === t.name }"
            @click="selectTag(t.name)"
          >#{{ t.name }}</span>
        </div>
        <button
          v-if="tags.length > TAG_COLLAPSE_AFTER"
          type="button"
          class="tag-toggle"
          @click="tagCollapsed = !tagCollapsed"
        >
          {{ tagCollapsed ? `展开全部标签 (${tags.length})` : '收起标签' }}
          <i :class="['tag-chevron', { up: !tagCollapsed }]" aria-hidden="true">⌄</i>
        </button>
      </div>

      <GallerySkeleton v-if="loading" :count="perPage" />
      <div v-else-if="artworks.length === 0" class="gallery-empty">
        {{ search ? '未找到匹配作品' : '暂无作品' }}
      </div>
      <div v-else class="gallery-grid">
        <router-link
          v-for="(work, i) in paginatedArtworks"
          :key="work.id"
          :to="`/artwork/${work.id}`"
          class="gallery-card fx-card card-hover-lift"
          data-reveal
        >
          <div class="card-image">
            <SmartImage
              v-if="firstImage(work)"
              :src="firstImage(work)"
              :alt="work.title"
              sizes="(max-width: 640px) 90vw, (max-width: 1024px) 45vw, 320px"
              style="height: 100%"
            />
            <span v-else class="card-icon">{{ icons[i % icons.length] }}</span>
          </div>
          <div class="card-body">
            <span class="card-tag">{{ work.category }}</span>
            <h3>{{ work.title }}</h3>
            <p>{{ work.description }}</p>
            <div v-if="work.tags && work.tags.length" class="card-tags">
              <span v-for="t in work.tags.slice(0, 4)" :key="t" class="mini-tag">#{{ t }}</span>
            </div>
          </div>
        </router-link>
      </div>

      <div v-if="totalPages > 1" class="gallery-pagination">
        <button :disabled="currentPage === 1" @click="goPage('first')">最前页</button>
        <button :disabled="currentPage === 1" @click="goPage('prev')">上一页</button>
        <span class="page-info">第 {{ currentPage }}/{{ totalPages }} 页</span>
        <button :disabled="currentPage === totalPages" @click="goPage('next')">下一页</button>
        <button :disabled="currentPage === totalPages" @click="goPage('last')">最后页</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useArtworkApi } from '@/api/artworks'
import { useScrollRevealGroup } from '@/composables/useScrollReveal'
import SmartImage from '@/components/SmartImage.vue'
import GallerySkeleton from '@/components/GallerySkeleton.vue'

/** 作品卡片（列表接口投影，字段按模板实际使用声明） */
interface ArtworkItem {
  id: number
  title?: string
  category?: string
  description?: string
  tags?: string[]
  images?: Array<{ image_url: string }>
  image_url?: string
}

/** 标签筛选项 */
interface TaxonomyTag {
  name: string
  count?: number
}

const { getArtworks, getTaxonomy } = useArtworkApi()

const artworks = ref<ArtworkItem[]>([])
const loading = ref(false)
const search = ref('')
const currentPage = ref(1)
const perPage = ref(9)
const icons = ['🎨', '📷', '✏️', '🖌️', '📐', '🖊️']

const categories = ref<string[]>([])
const tags = ref<TaxonomyTag[]>([])
const activeCategory = ref('')
const activeTag = ref('')

// 标签折叠：默认只露出前若干项，超出时提供展开/收起
const TAG_COLLAPSE_AFTER = 8
const tagCollapsed = ref(true)
const visibleTags = computed(() =>
  tagCollapsed.value ? tags.value.slice(0, TAG_COLLAPSE_AFTER) : tags.value
)

const totalPages = computed(() => Math.ceil(artworks.value.length / perPage.value) || 1)

const gridRef = ref<HTMLElement | null>(null)

// 双向滚动显现：卡片进视口渐入、出视口渐出；列表为异步加载，容器用 ref 让 mutation 自动接管
useScrollRevealGroup(gridRef, { selector: '.gallery-card', once: false })

const paginatedArtworks = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return artworks.value.slice(start, start + perPage.value)
})

onMounted(() => {
  loadTaxonomy()
  loadArtworks()
})

async function loadTaxonomy(): Promise<void> {
  const res = await getTaxonomy()
  if (res.success && res.data) {
    categories.value = res.data.categories || []
    tags.value = res.data.tags || []
  }
}

let searchTimer: ReturnType<typeof setTimeout> | null = null
function onSearchInput(): void {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    currentPage.value = 1
    loadArtworks()
  }, 300)
}

function onPerPageChange(): void {
  currentPage.value = 1
}

function selectCategory(cat: string): void {
  activeCategory.value = cat
  currentPage.value = 1
  loadArtworks()
}

function selectTag(tag: string): void {
  activeTag.value = activeTag.value === tag ? '' : tag
  currentPage.value = 1
  loadArtworks()
}

async function loadArtworks(): Promise<void> {
  loading.value = true
  const res = await getArtworks(search.value.trim(), {
    category: activeCategory.value,
    tag: activeTag.value
  })
  loading.value = false
  if (res.ok && res.artworks) {
    artworks.value = res.artworks
  } else {
    artworks.value = []
  }
}

function firstImage(work: ArtworkItem): string {
  if (work.images && work.images.length > 0) {
    return work.images[0].image_url
  }
  return work.image_url || ''
}

function goPage(action: 'first' | 'prev' | 'next' | 'last'): void {
  switch (action) {
    case 'first':
      currentPage.value = 1
      break
    case 'prev':
      if (currentPage.value > 1) currentPage.value--
      break
    case 'next':
      if (currentPage.value < totalPages.value) currentPage.value++
      break
    case 'last':
      currentPage.value = totalPages.value
      break
  }
  window.scrollTo({ top: 0, behavior: 'smooth' })
}
</script>

<style scoped>
.gallery-hero {
  text-align: center;
  padding: 2rem 0 1rem;
}

.gallery-hero h1 {
  font-size: 2rem;
}

.gallery-hero p {
  color: var(--text-dim);
  margin-top: 0.5rem;
}

.gallery-toolbar {
  display: flex;
  justify-content: flex-end;
  max-width: 1100px;
  margin: 0 auto 1rem;
  padding: 0 1.5rem;
}

.gallery-toolbar select {
  padding: 6px 12px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.85rem;
  cursor: pointer;
}

.gallery-container {
  max-width: 1100px;
  margin: 0 auto;
  padding: 0 1.5rem 3rem;
}

.gallery-search {
  margin-bottom: 1.5rem;
}

.gallery-search input {
  width: 100%;
  max-width: 400px;
  padding: 0.75rem 1rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.3s;
}

.gallery-search input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.filter-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 0.75rem;
}

.filter-chip {
  padding: 6px 16px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text-dim);
  font-size: 0.85rem;
  cursor: pointer;
  transition: color var(--dur-base) var(--ease-soft), border-color var(--dur-base) var(--ease-soft), background-color var(--dur-base) var(--ease-soft);
}

.filter-chip:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.filter-chip.active {
  background: var(--accent);
  border-color: var(--accent);
  color: var(--bg);
}

.tag-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 1rem;
  align-items: center;
}

.tag-toggle {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  border: none;
  background: transparent;
  color: var(--accent);
  font-size: 0.78rem;
  font-family: inherit;
  cursor: pointer;
  padding: 2px 8px;
  border-radius: 4px;
  transition: color var(--dur-base) var(--ease-soft), background-color var(--dur-base) var(--ease-soft);
}

.tag-toggle:hover {
  background: var(--accent-glow);
}

.tag-toggle .tag-chevron {
  font-style: normal;
  font-size: 0.9rem;
  line-height: 1;
  transition: transform 0.25s var(--ease-soft);
}

.tag-toggle .tag-chevron.up {
  transform: rotate(180deg);
}

.tag-chip {
  font-size: 0.8rem;
  color: var(--text-dim);
  cursor: pointer;
  padding: 2px 8px;
  border-radius: 4px;
  transition: color var(--dur-base) var(--ease-soft), background-color var(--dur-base) var(--ease-soft);
}

.tag-chip:hover {
  color: var(--accent);
}

.tag-chip.active {
  color: var(--accent);
  background: var(--accent-glow);
}

.card-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 0.5rem;
}

.mini-tag {
  font-size: 0.72rem;
  color: var(--text-dim);
}

.gallery-loading,
.gallery-empty {
  text-align: center;
  color: var(--text-dim);
  padding: 3rem 0;
}

.gallery-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 1.5rem;
}

.gallery-card {
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: var(--radius);
  overflow: hidden;
  text-decoration: none;
  color: inherit;
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
  transition: transform 0.3s, box-shadow 0.3s, background 0.3s, border-color 0.3s;
}

.gallery-card:hover {
  transform: translateY(-4px);
  box-shadow: var(--shadow);
  background: color-mix(in srgb, var(--surface) 74%, transparent);
  border-color: color-mix(in srgb, var(--accent) 30%, var(--border));
}

.card-image {
  aspect-ratio: 4 / 3;
  background: color-mix(in srgb, var(--bg) 55%, transparent);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  position: relative;
}

/* 用户投稿角标 */
.user-badge {
  position: absolute;
  top: 8px;
  left: 8px;
  z-index: 2;
  padding: 3px 8px;
  border-radius: 999px;
  font-size: 0.68rem;
  line-height: 1.4;
  color: var(--accent-ink, #fff);
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.18);
  pointer-events: none;
}

.card-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform var(--dur-slow) var(--ease-soft);
}

@media (hover: hover) {
  .gallery-card:hover .card-image img {
    transform: scale(1.05);
  }
}

.card-icon {
  font-size: 3rem;
}

.card-body {
  padding: 1rem;
}

.card-tag {
  display: inline-block;
  font-size: 0.75rem;
  color: var(--accent);
  border: 1px solid var(--accent-glow);
  padding: 0.2rem 0.5rem;
  border-radius: 4px;
  margin-bottom: 0.5rem;
}

.card-body h3 {
  font-size: 1.1rem;
  margin-bottom: 0.5rem;
}

.card-body p {
  font-size: 0.85rem;
  color: var(--text-dim);
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.gallery-pagination {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 0.5rem;
  padding: 2rem 0 1rem;
  flex-wrap: wrap;
}

.gallery-pagination button {
  padding: 6px 14px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--surface);
  color: var(--text);
  cursor: pointer;
  font-size: 0.85rem;
  transition: color var(--dur-base) var(--ease-soft), border-color var(--dur-base) var(--ease-soft), background-color var(--dur-base) var(--ease-soft);
}

.gallery-pagination button:hover:not(:disabled) {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
}

.gallery-pagination button:disabled {
  opacity: 0.4;
  cursor: default;
}

.page-info {
  color: var(--text-dim);
  font-size: 0.85rem;
  padding: 0 0.5rem;
}

@media (max-width: 768px) {
  .gallery-hero {
    padding: 1.5rem 0 0.75rem;
  }

  .gallery-hero h1 {
    font-size: 1.7rem;
  }

  .gallery-toolbar {
    padding: 0 0.5rem;
    margin-bottom: 0.75rem;
  }

  .gallery-toolbar select {
    font-size: 0.85rem;
  }

  .gallery-container {
    padding: 0 0.5rem 2rem;
  }

  .gallery-search input {
    max-width: 100%;
    padding: 0.65rem 0.9rem;
  }

  .gallery-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }

  .gallery-card {
    border-radius: 10px;
  }

  .card-image {
    aspect-ratio: 4 / 3;
    border-radius: 8px;
  }

  .card-icon {
    font-size: 1.8rem;
  }

  .card-body {
    padding: 0.45rem 0.35rem 0.3rem;
  }

  .card-tag {
    font-size: 0.6rem;
    padding: 0.1rem 0.35rem;
    border-radius: 3px;
    margin-bottom: 0.3rem;
    letter-spacing: 0.02em;
  }

  .card-body h3 {
    font-size: 0.72rem;
    line-height: 1.45;
    margin-bottom: 0.25rem;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 2.1em;
    word-break: break-word;
  }

  .card-body > p {
    display: none;
  }

  .card-tags {
    gap: 4px;
    margin-top: 0.2rem;
    white-space: nowrap;
    overflow: hidden;
  }

  .mini-tag {
    font-size: 0.58rem;
  }

  .gallery-pagination {
    gap: 0.3rem;
    padding: 1.25rem 0 0.5rem;
  }

  .gallery-pagination button {
    padding: 6px 9px;
    font-size: 0.75rem;
  }

  .page-info {
    font-size: 0.78rem;
  }
}
</style>
