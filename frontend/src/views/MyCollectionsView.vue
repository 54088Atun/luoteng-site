<template>
  <section class="collections">
    <header class="collections__head">
      <p class="collections__kicker">数字自留地 · 我的素材</p>
      <div class="collections__title-row">
        <h1 class="collections__title aurora-text">我的收藏</h1>
        <span class="collections__count">{{ list.length }} 件</span>
      </div>
      <p class="collections__sub">收藏与点赞过的素材都在这里，许可与来源一并保留。</p>
    </header>
    <hr class="aurora-hairline collections__rule" />

    <div class="tabs" role="tablist">
      <button
        v-for="t in tabs"
        :key="t.key"
        type="button"
        role="tab"
        class="tabs__btn"
        :class="{ 'is-active': tab === t.key }"
        :aria-selected="tab === t.key"
        @click="switchTab(t.key)"
      >{{ t.label }}</button>
    </div>

    <p v-if="loading" class="collections__state">加载中…</p>
    <p v-else-if="error" class="collections__state">{{ error }}</p>
    <p v-else-if="!list.length" class="collections__state">
      还没有{{ tab === 'favorites' ? '收藏' : '点赞' }}的素材，去
      <router-link to="/assets">素材库</router-link> 逛逛吧
    </p>

    <ul v-else class="grid">
      <li v-for="item in list" :key="item.id">
        <router-link class="card" :to="'/assets/' + item.id">
          <span class="card__thumb">
            <img
              v-if="assetPreview(item)"
              :src="assetPreview(item)"
              :alt="item.title"
              loading="lazy"
              decoding="async"
            />
          </span>
          <span class="card__body">
            <span class="card__title">{{ item.title }}</span>
            <span class="card__meta">
              {{ item.source_name || '—' }}
              <template v-if="licenseBadge(item)"> · {{ licenseBadge(item) }}</template>
            </span>
          </span>
          <span class="card__arrow" aria-hidden="true">→</span>
        </router-link>
      </li>
    </ul>
  </section>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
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
  load()
}

onMounted(load)
</script>

<style scoped>
.collections {
  max-width: 1100px;
  margin: 0 auto;
  padding: 40px 20px 96px;
  color: var(--text);
}
.collections__head {
  margin-bottom: 4px;
}
.collections__kicker {
  margin: 0 0 10px;
  font-size: 0.72rem;
  letter-spacing: 0.18em;
  text-transform: uppercase;
  color: var(--text-3);
}
.collections__title-row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 16px;
}
.collections__title {
  margin: 0;
  font-size: 2rem;
  letter-spacing: -0.01em;
}
.collections__count {
  font-size: 0.82rem;
  color: var(--text-dim);
  font-variant-numeric: tabular-nums;
}
.collections__sub {
  margin: 8px 0 0;
  color: var(--text-3);
  font-size: 0.86rem;
}
.collections__rule {
  margin: 22px 0 0;
}
.tabs {
  display: flex;
  gap: 8px;
  margin: 20px 0 22px;
}
.tabs__btn {
  padding: 7px 16px;
  border-radius: 999px;
  border: 1px solid var(--line);
  background: transparent;
  color: var(--text-dim);
  font-size: 0.86rem;
  cursor: pointer;
  transition:
    color 0.2s var(--ease-soft),
    border-color 0.2s var(--ease-soft),
    background-color 0.2s var(--ease-soft);
}
.tabs__btn:hover {
  color: var(--text);
  border-color: color-mix(in srgb, var(--accent) 45%, var(--line));
}
.tabs__btn.is-active {
  border-color: color-mix(in srgb, var(--accent) 70%, transparent);
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  color: var(--text);
}
.collections__state {
  color: var(--text-3);
  font-size: 0.9rem;
}
.collections__state a {
  color: var(--accent);
}
.grid {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 18px;
}
.card {
  position: relative;
  display: flex;
  flex-direction: column;
  border-radius: 14px;
  overflow: hidden;
  border: 1px solid var(--line);
  background: var(--surface);
  color: inherit;
  text-decoration: none;
  transition:
    transform 0.28s var(--ease-soft),
    border-color 0.28s var(--ease-soft),
    box-shadow 0.28s var(--ease-soft);
}
.card:hover {
  transform: translateY(-3px);
  border-color: color-mix(in srgb, var(--accent) 45%, var(--line));
  box-shadow: 0 22px 44px -30px color-mix(in srgb, var(--accent) 60%, transparent);
}
.card__thumb {
  display: block;
  aspect-ratio: 4 / 3;
  overflow: hidden;
  background: color-mix(in srgb, var(--text-dim) 10%, transparent);
}
.card__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  transition: transform 0.4s var(--ease-soft);
}
.card:hover .card__thumb img {
  transform: scale(1.04);
}
.card__body {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 12px 34px 16px 14px;
}
.card__title {
  font-size: 0.92rem;
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.card__meta {
  font-size: 0.76rem;
  color: var(--text-3);
}
.card__arrow {
  position: absolute;
  right: 13px;
  bottom: 15px;
  font-size: 0.9rem;
  color: var(--accent);
  opacity: 0;
  transform: translateX(-4px);
  transition:
    opacity 0.24s var(--ease-soft),
    transform 0.24s var(--ease-soft);
}
.card:hover .card__arrow {
  opacity: 1;
  transform: translateX(0);
}
@media (prefers-reduced-motion: reduce) {
  .card,
  .card__thumb img,
  .card__arrow,
  .tabs__btn {
    transition: none;
  }
  .card:hover {
    transform: none;
  }
  .card:hover .card__thumb img {
    transform: none;
  }
}
@media (max-width: 640px) {
  .collections {
    padding: 24px 14px 64px;
  }
  .collections__title {
    font-size: 1.6rem;
  }
  .grid {
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 12px;
  }
}
</style>
