<template>
  <div class="gsearch" @focusout="onFocusOut">
    <form class="gsearch__form" role="search" @submit.prevent="submit">
      <input
        v-model="query"
        class="gsearch__input"
        type="search"
        :placeholder="placeholder"
        aria-label="搜索素材与知识库"
        autocomplete="off"
        @focus="focused = true"
      />
      <button class="gsearch__btn" type="submit">搜索</button>
    </form>

    <div v-if="open" class="gsearch__panel">
      <p v-if="loading" class="gsearch__hint">正在搜索…</p>
      <template v-else>
        <section v-if="result.assets.length" class="gsearch__group">
          <h3 class="gsearch__title">素材</h3>
          <router-link
            v-for="a in result.assets"
            :key="'asset-' + a.id"
            class="gsearch__item"
            :to="`/assets/${a.id}`"
          >
            <img
              v-if="preview(a)"
              class="gsearch__thumb"
              :src="preview(a)"
              alt=""
              loading="lazy"
            />
            <span v-else class="gsearch__thumb gsearch__thumb--ph" aria-hidden="true">图</span>
            <span class="gsearch__text">
              <strong class="gsearch__name">{{ a.title }}</strong>
              <small class="gsearch__meta">{{ a.topic?.name || kindLabel(a.kind) }} · {{ a.source_name }}</small>
            </span>
          </router-link>
          <router-link class="gsearch__more" :to="{ path: '/assets', query: { q: query.trim() } }">
            查看全部素材 →
          </router-link>
        </section>

        <section v-if="result.kb.length" class="gsearch__group">
          <h3 class="gsearch__title">知识库</h3>
          <router-link
            v-for="k in result.kb"
            :key="'kb-' + k.id"
            class="gsearch__item"
            :to="`/kb/${k.id}`"
          >
            <span class="gsearch__thumb gsearch__thumb--ph" aria-hidden="true">知</span>
            <span class="gsearch__text">
              <strong class="gsearch__name">{{ k.title }}</strong>
              <small class="gsearch__meta">{{ k.summary || '知识条目' }}</small>
            </span>
          </router-link>
          <router-link class="gsearch__more" :to="{ path: '/kb', query: { q: query.trim() } }">
            查看全部知识 →
          </router-link>
        </section>

        <p v-if="!result.assets.length && !result.kb.length" class="gsearch__hint">
          没有匹配的素材或知识条目
        </p>
      </template>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useGlobalSearch } from '@/composables/useGlobalSearch'
import { assetPreview } from '@/api/assets'
import type { SearchAssetHit } from '@/api/search'

const router = useRouter()
const { query, loading, result, clear } = useGlobalSearch()
const focused = ref(false)
const narrowMedia = window.matchMedia('(max-width: 480px)')
const isNarrow = ref(narrowMedia.matches)
const placeholder = computed(() =>
  isNarrow.value ? '搜素材或知识…' : '搜索素材或知识，例如「风景」「许可」…'
)

function onNarrowChange(e: MediaQueryListEvent): void {
  isNarrow.value = e.matches
}

onMounted(() => narrowMedia.addEventListener('change', onNarrowChange))
onBeforeUnmount(() => narrowMedia.removeEventListener('change', onNarrowChange))

const open = computed(() => focused.value && query.value.trim().length > 0)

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

function kindLabel(kind: string): string {
  return KIND_LABELS[kind] || '素材'
}

/** 搜索命中只带预览所需字段，避免与列表的 AssetLike.topic 结构冲突 */
function preview(hit: SearchAssetHit): string {
  return assetPreview({ thumb_path: hit.thumb_path, original_url: hit.original_url, mime: hit.mime })
}

function onFocusOut(): void {
  // 延迟收起，让面板里的链接能先收到点击
  window.setTimeout(() => {
    focused.value = false
  }, 150)
}

function submit(): void {
  const q = query.value.trim()
  if (!q) return
  focused.value = false
  clear()
  router.push({ path: '/assets', query: { q } })
}
</script>

<style scoped>
.gsearch {
  position: relative;
  max-width: 620px;
}
.gsearch__form {
  display: flex;
  gap: 8px;
}
.gsearch__input {
  flex: 1 1 auto;
  height: 42px;
  padding: 0 14px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.95rem;
}
.gsearch__input:focus {
  outline: none;
  border-color: var(--accent);
}
.gsearch__btn {
  height: 42px;
  padding: 0 18px;
  border: none;
  border-radius: 10px;
  background: var(--accent);
  color: var(--bg);
  font-size: 0.9rem;
  cursor: pointer;
}
.gsearch__btn:hover {
  opacity: 0.88;
}
.gsearch__panel {
  position: absolute;
  top: calc(100% + 8px);
  left: 0;
  right: 0;
  z-index: 30;
  max-height: 420px;
  overflow-y: auto;
  padding: 10px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--surface);
  box-shadow: 0 18px 40px rgba(0, 0, 0, 0.18);
}
.gsearch__group + .gsearch__group {
  margin-top: 8px;
  padding-top: 8px;
  border-top: 1px solid var(--line);
}
.gsearch__title {
  margin: 2px 6px 6px;
  color: var(--text-3);
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}
.gsearch__item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 7px 6px;
  border-radius: 8px;
  color: var(--text);
  text-decoration: none;
}
.gsearch__item:hover {
  background: var(--surface-hover);
}
.gsearch__thumb {
  flex: 0 0 44px;
  width: 44px;
  height: 34px;
  object-fit: cover;
  border-radius: 6px;
  background: var(--surface-hover);
}
.gsearch__thumb--ph {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: var(--text-3);
  font-size: 0.75rem;
}
.gsearch__text {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.gsearch__name,
.gsearch__meta {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.gsearch__name {
  font-size: 0.9rem;
  font-weight: 500;
}
.gsearch__meta {
  color: var(--text-dim);
  font-size: 0.76rem;
}
.gsearch__more {
  display: inline-block;
  margin: 4px 6px 2px;
  color: var(--accent);
  font-size: 0.8rem;
  text-decoration: none;
}
.gsearch__hint {
  margin: 8px 6px;
  color: var(--text-dim);
  font-size: 0.85rem;
}
</style>
