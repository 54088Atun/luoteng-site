<template>
  <section class="extras-page">
    <header class="extras-toolbar">
      <div class="extras-title">
        <h1>小玩意</h1>
        <p aria-live="polite">{{ summary }}</p>
      </div>
    </header>

    <!-- 加载骨架：与横卡同构（3:2 媒体区 + 文案行） -->
    <div v-if="!loaded" class="extras-grid" aria-busy="true" aria-label="小页面加载中">
      <div v-for="i in 6" :key="i" class="extra-card extra-card--skeleton">
        <span class="extra-card__media">
          <span class="sk-media"></span>
        </span>
        <span class="extra-card__body">
          <span class="sk-line sk-line--name"></span>
          <span class="sk-line"></span>
          <span class="sk-line sk-line--short"></span>
        </span>
      </div>
    </div>

    <!-- 内容网格（动态来自后台「小页面管理」）：3:2 横卡 + 大图标 -->
    <div v-else-if="pages.length" class="extras-grid">
      <template v-for="pg in pages" :key="pg.key">
        <a
          v-if="pg.link_type === 'external'"
          :href="pg.url"
          target="_blank"
          rel="noopener noreferrer"
          class="extra-card fx-card"
        >
          <span class="extra-card__media">
            <img
              v-if="isImageIcon(pg.icon)"
              :src="pg.icon || ''"
              :alt="pg.name"
              class="extra-card__icon-img"
              loading="lazy"
              decoding="async"
            />
            <span v-else class="extra-card__icon" aria-hidden="true">{{ pg.icon || '🔗' }}</span>
            <span class="extra-card__ext" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="12" height="12" fill="none">
                <path d="M14 5h5v5M19 5l-9 9" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M18 14v4a1.5 1.5 0 0 1-1.5 1.5H6A1.5 1.5 0 0 1 4.5 18V7.5A1.5 1.5 0 0 1 6 6h4" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" />
              </svg>
              外部
            </span>
          </span>
          <span class="extra-card__body">
            <h3 class="extra-card__name">{{ pg.name }}</h3>
            <p v-if="pg.description" class="extra-card__desc">{{ pg.description }}</p>
            <span v-if="pg.author_id" class="extra-card__author">
              <svg viewBox="0 0 24 24" width="12" height="12" fill="none" aria-hidden="true">
                <circle cx="12" cy="8" r="3.4" stroke="currentColor" stroke-width="1.9" />
                <path d="M5.5 19a6.5 6.5 0 0 1 13 0" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
              </svg>
              @{{ pg.author_name || pg.author_username || '作者' }} 投稿
            </span>
          </span>
        </a>

        <router-link v-else :to="pg.url" class="extra-card fx-card">
          <span class="extra-card__media">
            <img
              v-if="isImageIcon(pg.icon)"
              :src="pg.icon || ''"
              :alt="pg.name"
              class="extra-card__icon-img"
              loading="lazy"
              decoding="async"
            />
            <span v-else class="extra-card__icon" aria-hidden="true">{{ pg.icon || '🔗' }}</span>
          </span>
          <span class="extra-card__body">
            <h3 class="extra-card__name">{{ pg.name }}</h3>
            <p v-if="pg.description" class="extra-card__desc">{{ pg.description }}</p>
            <span v-if="pg.author_id" class="extra-card__author">
              <svg viewBox="0 0 24 24" width="12" height="12" fill="none" aria-hidden="true">
                <circle cx="12" cy="8" r="3.4" stroke="currentColor" stroke-width="1.9" />
                <path d="M5.5 19a6.5 6.5 0 0 1 13 0" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
              </svg>
              @{{ pg.author_name || pg.author_username || '作者' }} 投稿
            </span>
          </span>
        </router-link>
      </template>
    </div>

    <!-- 空态 / 加载失败 -->
    <div v-else class="extras-empty">
      <div class="extras-empty__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
          <path d="M10.5 4.6 12 8.4l3.8 1.5-3.8 1.5-1.5 3.8-1.5-3.8L5.2 9.9l3.8-1.5 1.5-3.8Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
          <path d="M18 14.5 18.7 16.6 20.8 17.3 18.7 18 18 20.1 17.3 18 15.2 17.3 17.3 16.6 18 14.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
        </svg>
      </div>
      <h2>{{ loadError ? '小页面加载失败' : '暂时没有小玩意' }}</h2>
      <p>{{ loadError ? '网络或服务暂时不可用，可以重试，或先回首页逛逛。' : '更多有趣的小页面正在加入中，敬请期待。' }}</p>
      <div class="extras-empty__actions">
        <button v-if="loadError" type="button" class="extras-empty__primary" @click="load">重新加载</button>
        <router-link to="/" class="extras-empty__ghost">返回首页</router-link>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useSiteApi } from '@/api/site'

/** 小页面卡片（api/extra_pages.php 返回的子集） */
interface ExtraPage {
  key: string
  name: string
  url: string
  description?: string | null
  icon?: string | null
  link_type?: string
  author_id?: number | null
  author_name?: string | null
  author_username?: string | null
}

const pages = ref<ExtraPage[]>([])
const loaded = ref(false)
const loadError = ref(false)

// 游戏与麻将入口已下架，页面路由仍在；后台数据未清理前，这里先按 key 过滤掉
const HIDDEN_KEYS = ['fortune', 'luck-meter', 'games', 'mahjong']

const summary = computed<string>(() => {
  if (!loaded.value) return '正在加载小页面…'
  if (loadError.value) return '小页面暂时不可用'
  return `${pages.value.length} 个小页面 · 更多持续加入`
})

// 图标是否为图片 URL（本站 /uploads 或 http(s) 外链）
function isImageIcon(v?: string | null): boolean {
  if (!v || typeof v !== 'string') return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

async function load(): Promise<void> {
  loaded.value = false
  loadError.value = false
  try {
    const res = await useSiteApi().getExtraPages()
    if (res.ok) {
      pages.value = (res.items || []).filter((item: ExtraPage) => !HIDDEN_KEYS.includes(item.key))
    } else {
      loadError.value = true
    }
  } catch {
    loadError.value = true
  } finally {
    loaded.value = true
  }
}

onMounted(load)
</script>

<style scoped>
.extras-page {
  display: flex;
  flex-direction: column;
  gap: 18px;
  max-width: none;
  margin: 0 auto;
  padding: 8px 0 64px;
}

/* ---------------- 顶部 ---------------- */
.extras-toolbar {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
  flex-wrap: wrap;
}

.extras-title h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.extras-title p {
  margin: 0;
  color: var(--text-3);
  font-size: 14px;
  font-variant-numeric: tabular-nums;
}

/* ---------------- 3:2 横卡网格 ---------------- */
.extras-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px;
}

.extra-card {
  display: flex;
  align-items: stretch;
  gap: 16px;
  min-width: 0;
  min-height: 132px;
  padding: 14px;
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

.extra-card:hover {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  box-shadow: 0 22px 48px -28px color-mix(in srgb, var(--accent) 70%, transparent);
  transform: translateY(-2px);
}

.extra-card:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* 左侧 3:2 媒体区，大图标居中 */
.extra-card__media {
  position: relative;
  display: grid;
  place-items: center;
  flex: 0 0 132px;
  align-self: center;
  width: 132px;
  aspect-ratio: 3 / 2;
  overflow: hidden;
  border-radius: var(--radius-md, 14px);
  border: 1px solid var(--glass-line);
  background:
    radial-gradient(120% 90% at 20% 0%, color-mix(in srgb, var(--accent) 18%, transparent), transparent 62%),
    color-mix(in srgb, var(--surface) 70%, transparent);
}

.extra-card__icon {
  font-size: 42px;
  line-height: 1;
  filter: drop-shadow(0 8px 16px color-mix(in srgb, var(--accent) 34%, transparent));
  transition: transform var(--dur-base, 240ms) var(--ease-spring, cubic-bezier(0.34, 1.56, 0.64, 1));
}

.extra-card__icon-img {
  width: 60px;
  height: 60px;
  object-fit: cover;
  border-radius: 14px;
  transition: transform var(--dur-base, 240ms) var(--ease-spring, cubic-bezier(0.34, 1.56, 0.64, 1));
}

@media (hover: hover) {
  .extra-card:hover .extra-card__icon,
  .extra-card:hover .extra-card__icon-img {
    transform: scale(1.08) translateY(-2px);
  }
}

.extra-card__ext {
  position: absolute;
  top: 6px;
  right: 6px;
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 3px 7px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--accent);
  font-size: 10px;
  font-weight: 800;
  line-height: 1;
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
}

.extra-card__body {
  display: flex;
  flex-direction: column;
  gap: 7px;
  min-width: 0;
  padding: 2px 4px 2px 0;
}

.extra-card__name {
  margin: 0;
  color: var(--text);
  font-size: 16px;
  font-weight: 800;
  line-height: 1.4;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.extra-card__desc {
  margin: 0;
  color: var(--text-dim);
  font-size: 13.5px;
  line-height: 1.6;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.extra-card__author {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-top: auto;
  padding-top: 2px;
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.4;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* ---------------- 骨架（与横卡同构） ---------------- */
.extra-card--skeleton {
  pointer-events: none;
}

.extra-card--skeleton:hover {
  transform: none;
  box-shadow: var(--shadow);
  border-color: var(--glass-line);
}

.sk-media {
  width: 100%;
  height: 100%;
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: extrasShimmer 1.4s linear infinite;
}

.sk-line {
  display: block;
  height: 12px;
  border-radius: var(--radius-pill);
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: extrasShimmer 1.4s linear infinite;
}

.sk-line--name {
  width: 56%;
  height: 16px;
}

.sk-line--short {
  width: 40%;
}

@keyframes extrasShimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---------------- 空/错状态 ---------------- */
.extras-empty {
  margin: 8px 0 24px;
  padding: clamp(38px, 6vw, 72px) 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  text-align: center;
}

.extras-empty__icon {
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  margin: 0 auto 16px;
  border: 1px solid color-mix(in srgb, var(--accent) 34%, transparent);
  border-radius: 20px;
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--accent);
}

.extras-empty h2 {
  margin: 0 0 8px;
  font-size: 22px;
}

.extras-empty p {
  max-width: 420px;
  margin: 0 auto 20px;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.7;
}

.extras-empty__actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  flex-wrap: wrap;
}

.extras-empty__primary,
.extras-empty__ghost {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 42px;
  padding: 0 24px;
  border-radius: var(--radius-pill);
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  text-decoration: none;
}

.extras-empty__primary {
  border: 0;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.extras-empty__ghost {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg);
  color: var(--text);
}

.extras-empty__primary:focus-visible,
.extras-empty__ghost:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------------- 响应式 ---------------- */
@media (max-width: 768px) {
  .extras-page {
    gap: 14px;
    padding-top: 4px;
  }

  .extras-grid {
    gap: 12px;
  }

  .extra-card {
    min-height: 112px;
    gap: 13px;
    padding: 12px;
  }

  .extra-card__media {
    flex-basis: 112px;
    width: 112px;
    border-radius: 12px;
  }

  .extra-card__icon {
    font-size: 36px;
  }

  .extra-card__icon-img {
    width: 52px;
    height: 52px;
  }
}

@media (max-width: 480px) {
  .extras-title h1 {
    font-size: 27px;
  }

  .extras-grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .extra-card__media {
    flex-basis: 100px;
    width: 100px;
  }

  .extra-card__name {
    font-size: 15px;
  }

  .extra-card__desc {
    font-size: 13px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sk-media,
  .sk-line {
    animation: none;
  }

  .extra-card,
  .extra-card__icon,
  .extra-card__icon-img {
    transition: none;
  }

  .extra-card:hover .extra-card__icon,
  .extra-card:hover .extra-card__icon-img {
    transform: none;
  }
}
</style>
