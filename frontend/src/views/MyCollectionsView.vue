<template>
  <section class="mc-page">
    <header class="mc-toolbar">
      <div class="mc-title">
        <h1>我的收藏</h1>
        <p>{{ subtitle }}</p>
      </div>
      <span v-if="!loading && !error" class="mc-count" aria-live="polite">{{ list.length }} 件</span>
    </header>

    <div class="mc-tabs" role="tablist" aria-label="互动类型">
      <button
        v-for="t in tabs"
        :key="t.key"
        type="button"
        role="tab"
        class="mc-tab"
        :class="{ 'is-active': tab === t.key }"
        :aria-selected="tab === t.key"
        @click="switchTab(t.key)"
      >{{ t.label }}</button>
    </div>

    <!-- 加载骨架：与横卡同构 -->
    <div v-if="loading" class="mc-grid" aria-busy="true" aria-label="加载中">
      <div v-for="i in 6" :key="i" class="mc-card mc-card--skeleton">
        <span class="mc-card__thumb sk-thumb"></span>
        <span class="mc-card__body">
          <span class="sk-line sk-line--title"></span>
          <span class="sk-line"></span>
          <span class="sk-line sk-line--short"></span>
        </span>
      </div>
    </div>

    <div v-else-if="error" class="mc-empty" role="alert">
      <div class="mc-empty__icon" aria-hidden="true">!</div>
      <h2>加载失败</h2>
      <p>{{ error }}</p>
      <button type="button" class="mc-empty__primary" @click="load">重新加载</button>
    </div>

    <div v-else-if="!list.length" class="mc-empty">
      <div class="mc-empty__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
          <path d="M12 20s-7-4.3-7-9.2A3.8 3.8 0 0 1 12 8a3.8 3.8 0 0 1 7 2.8C19 15.7 12 20 12 20Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
        </svg>
      </div>
      <h2>还没有{{ tab === 'favorites' ? '收藏' : '点赞' }}的素材</h2>
      <p>去素材库看看，许可与来源都标注在卡片上。</p>
      <router-link to="/assets" class="mc-empty__primary">逛逛素材库</router-link>
    </div>

    <div v-else class="mc-grid">
      <router-link v-for="item in list" :key="item.id" class="mc-card" :to="'/assets/' + item.id">
        <span class="mc-card__thumb">
          <img
            v-if="assetPreview(item)"
            :src="assetPreview(item)"
            :alt="item.title"
            loading="lazy"
            decoding="async"
          />
          <span v-else class="mc-card__thumb-fallback" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="26" height="26" fill="none">
              <rect x="3.5" y="4.5" width="17" height="15" rx="3" stroke="currentColor" stroke-width="1.8" />
              <circle cx="8.6" cy="9.4" r="1.5" fill="currentColor" />
              <path d="m4.5 17 4.4-4.2 3.3 3.1 2.7-2.4 4.6 4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </span>
        </span>
        <span class="mc-card__body">
          <span class="mc-card__title">{{ item.title }}</span>
          <span class="mc-card__meta">
            {{ item.source_name || '未知来源' }}
            <template v-if="licenseBadge(item)"> · {{ licenseBadge(item) }}</template>
          </span>
        </span>
        <span class="mc-card__arrow" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none">
            <path d="m9 5 7 7-7 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </span>
      </router-link>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useAssetApi, assetPreview, licenseBadge } from '@/api/assets'
import type { AssetLike } from '@/api/assets'

type Tab = 'favorites' | 'likes'

/** 收藏/点赞列表行（api/asset_interactions.php?action=my） */
interface AssetRow extends AssetLike {
  id: number
  title: string
  source_name?: string | null
}

const tabs: Array<{ key: Tab; label: string }> = [
  { key: 'favorites', label: '收藏' },
  { key: 'likes', label: '点赞' }
]

const { getMyAssets } = useAssetApi()

const tab = ref<Tab>('favorites')
const list = ref<AssetRow[]>([])
const loading = ref(true)
const error = ref('')

const subtitle = computed<string>(() =>
  tab.value === 'favorites'
    ? '收藏过的素材都在这里，许可与来源一并保留。'
    : '点过赞的素材集中在这里，方便随时回看。'
)

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    const res = await getMyAssets(tab.value)
    if (res?.ok) {
      list.value = Array.isArray(res.list) ? res.list : []
    } else {
      error.value = res?.msg || res?.message || '加载失败，请稍后重试'
    }
  } catch {
    error.value = '加载失败，请稍后重试'
  } finally {
    loading.value = false
  }
}

function switchTab(next: Tab): void {
  if (next === tab.value) return
  tab.value = next
  void load()
}

onMounted(load)
</script>

<style scoped>
.mc-page {
  display: flex;
  flex-direction: column;
  gap: 18px;
  max-width: none;
  margin: 0 auto;
  padding: 8px 0 64px;
}

/* ---------------- 顶部 ---------------- */
.mc-toolbar {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
  flex-wrap: wrap;
}

.mc-title h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.mc-title p {
  margin: 0;
  color: var(--text-3);
  font-size: 14px;
}

.mc-count {
  flex: 0 0 auto;
  padding: 6px 14px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--text-dim);
  font-size: 13px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

/* ---------------- 收藏/点赞切换 chips ---------------- */
.mc-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.mc-tab {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 38px;
  padding: 8px 20px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text-dim);
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    color var(--dur-fast, 160ms) var(--ease-out, ease),
    background-color var(--dur-fast, 160ms) var(--ease-out, ease);
}

.mc-tab:hover {
  color: var(--text);
  border-color: color-mix(in srgb, var(--accent) 46%, var(--glass-line));
  transform: translateY(-1px);
}

.mc-tab.is-active {
  color: var(--accent-ink);
  border-color: transparent;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  box-shadow: 0 12px 28px -16px color-mix(in srgb, var(--accent) 95%, transparent);
}

.mc-tab:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------------- 3:2 横卡网格 ---------------- */
.mc-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px;
}

.mc-card {
  position: relative;
  display: flex;
  align-items: stretch;
  gap: 15px;
  min-width: 0;
  min-height: 118px;
  padding: 13px 40px 13px 13px;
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

.mc-card:hover {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  box-shadow: 0 22px 48px -28px color-mix(in srgb, var(--accent) 70%, transparent);
  transform: translateY(-2px);
}

.mc-card:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* 左侧 3:2 缩略图 */
.mc-card__thumb {
  position: relative;
  flex: 0 0 126px;
  align-self: center;
  width: 126px;
  aspect-ratio: 3 / 2;
  overflow: hidden;
  border-radius: var(--radius-md, 14px);
  border: 1px solid var(--glass-line);
  background: color-mix(in srgb, var(--text-dim) 10%, transparent);
}

.mc-card__thumb img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform var(--dur-base, 240ms) var(--ease-out, ease);
}

.mc-card:hover .mc-card__thumb img {
  transform: scale(1.05);
}

.mc-card__thumb-fallback {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  color: var(--text-3);
  background:
    radial-gradient(120% 90% at 20% 0%, color-mix(in srgb, var(--accent) 14%, transparent), transparent 62%),
    color-mix(in srgb, var(--surface) 70%, transparent);
}

.mc-card__body {
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 7px;
  min-width: 0;
}

.mc-card__title {
  color: var(--text);
  font-size: 15.5px;
  font-weight: 800;
  line-height: 1.45;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.mc-card__meta {
  color: var(--text-3);
  font-size: 12.5px;
  line-height: 1.5;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mc-card__arrow {
  position: absolute;
  top: 50%;
  right: 14px;
  display: grid;
  place-items: center;
  color: var(--accent);
  opacity: 0;
  transform: translate(-4px, -50%);
  transition:
    opacity var(--dur-fast, 160ms) var(--ease-out, ease),
    transform var(--dur-fast, 160ms) var(--ease-out, ease);
}

.mc-card:hover .mc-card__arrow,
.mc-card:focus-visible .mc-card__arrow {
  opacity: 1;
  transform: translate(0, -50%);
}

/* ---------------- 骨架 ---------------- */
.mc-card--skeleton {
  pointer-events: none;
}

.mc-card--skeleton:hover {
  transform: none;
  box-shadow: var(--shadow);
  border-color: var(--glass-line);
}

.sk-thumb {
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: mcShimmer 1.4s linear infinite;
}

.sk-line {
  display: block;
  height: 12px;
  border-radius: var(--radius-pill);
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: mcShimmer 1.4s linear infinite;
}

.sk-line--title {
  width: 82%;
  height: 16px;
}

.sk-line--short {
  width: 46%;
}

@keyframes mcShimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---------------- 空/错状态 ---------------- */
.mc-empty {
  margin: 8px 0 24px;
  padding: clamp(38px, 6vw, 72px) 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  text-align: center;
}

.mc-empty__icon {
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

.mc-empty h2 {
  margin: 0 0 8px;
  font-size: 22px;
}

.mc-empty p {
  max-width: 420px;
  margin: 0 auto 20px;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.7;
}

.mc-empty__primary {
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
  text-decoration: none;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.mc-empty__primary:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------------- 响应式 ---------------- */
@media (max-width: 768px) {
  .mc-page {
    gap: 14px;
    padding-top: 4px;
  }

  .mc-grid {
    gap: 12px;
  }

  .mc-card {
    min-height: 104px;
    gap: 13px;
    padding: 12px 38px 12px 12px;
  }

  .mc-card__thumb {
    flex-basis: 112px;
    width: 112px;
  }
}

@media (max-width: 480px) {
  .mc-title h1 {
    font-size: 27px;
  }

  .mc-grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .mc-card__thumb {
    flex-basis: 104px;
    width: 104px;
  }

  .mc-card__title {
    font-size: 15px;
  }

  .mc-card__meta {
    font-size: 12px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sk-thumb,
  .sk-line {
    animation: none;
  }

  .mc-tab,
  .mc-card,
  .mc-card__thumb img,
  .mc-card__arrow {
    transition: none;
  }

  .mc-card:hover {
    transform: none;
  }

  .mc-card:hover .mc-card__thumb img {
    transform: none;
  }

  .mc-card:hover .mc-card__arrow {
    transform: translate(-4px, -50%);
    opacity: 0;
  }
}
</style>
