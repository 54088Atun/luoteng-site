<template>
  <section class="collections">
    <header class="collections__head">
      <h1 class="collections__title">我的收藏</h1>
      <p class="collections__sub">收藏与点赞过的素材都在这里</p>
    </header>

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
  max-width: 1080px;
  margin: 0 auto;
  padding: 32px 20px 80px;
  color: var(--text);
}
.collections__head {
  margin-bottom: 18px;
}
.collections__title {
  margin: 0;
  font-size: 1.5rem;
}
.collections__sub {
  margin: 6px 0 0;
  color: var(--text-3);
  font-size: 0.86rem;
}
.tabs {
  display: flex;
  gap: 8px;
  margin-bottom: 18px;
}
.tabs__btn {
  padding: 7px 16px;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--text-dim) 22%, transparent);
  background: transparent;
  color: var(--text);
  font-size: 0.86rem;
  cursor: pointer;
}
.tabs__btn.is-active {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--accent);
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
  gap: 16px;
}
.card {
  display: flex;
  flex-direction: column;
  border-radius: 14px;
  overflow: hidden;
  border: 1px solid color-mix(in srgb, var(--text-dim) 14%, transparent);
  background: var(--surface);
  color: inherit;
  text-decoration: none;
}
.card__thumb {
  display: block;
  aspect-ratio: 4 / 3;
  background: color-mix(in srgb, var(--text-dim) 10%, transparent);
}
.card__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.card__body {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 12px 14px 14px;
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
</style>
