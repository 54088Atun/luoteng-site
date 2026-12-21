<template>
  <div class="extras-view">
    <section class="hero">
      <h1>小小众小页面</h1>
      <p>更多有趣小页面正在加入中，敬请期待</p>
      <router-link to="/" class="btn-home">返回首页</router-link>
    </section>

    <!-- 加载骨架 -->
    <section v-if="!loaded" class="pages-grid" aria-label="加载中">
      <div v-for="i in 6" :key="i" class="page-card page-card--skeleton">
        <div class="sk-icon"></div>
        <div class="sk-line sk-line--name"></div>
        <div class="sk-line"></div>
      </div>
    </section>

    <!-- 内容网格（动态来自后台「小页面管理」） -->
    <section v-else-if="pages.length" ref="gridRef" class="pages-grid">
      <template v-for="pg in pages" :key="pg.key">
        <a
          v-if="pg.link_type === 'external'"
          :href="pg.url"
          target="_blank"
          rel="noopener noreferrer"
          class="page-card fx-card card-hover-lift"
          data-reveal
        >
          <template v-if="isImageIcon(pg.icon)">
            <img :src="pg.icon || ''" :alt="pg.name" class="page-icon-img" loading="lazy" decoding="async" />
          </template>
          <div v-else class="page-icon">{{ pg.icon || '🔗' }}</div>
          <h3>{{ pg.name }}</h3>
          <p>{{ pg.description }}</p>
          <span v-if="pg.author_id" class="mini-author-chip">
            <span class="mini-author-dot">👤</span>@{{ pg.author_name || pg.author_username || '作者' }} 投稿
          </span>
          <span class="ext-badge" aria-hidden="true">外部 ↗</span>
        </a>
        <router-link
          v-else
          :to="pg.url"
          class="page-card fx-card card-hover-lift"
          data-reveal
        >
          <template v-if="isImageIcon(pg.icon)">
            <img :src="pg.icon || ''" :alt="pg.name" class="page-icon-img" loading="lazy" decoding="async" />
          </template>
          <div v-else class="page-icon">{{ pg.icon || '🔗' }}</div>
          <h3>{{ pg.name }}</h3>
          <p>{{ pg.description }}</p>
          <span v-if="pg.author_id" class="mini-author-chip">
            <span class="mini-author-dot">👤</span>@{{ pg.author_name || pg.author_username || '作者' }} 投稿
          </span>
        </router-link>
      </template>
    </section>

    <!-- 空态 / 加载失败 -->
    <section v-else class="pages-empty">
      <p class="empty-icon">🧩</p>
      <p class="empty-text">{{ loadError ? '小页面加载失败，请稍后重试' : '暂时没有小页面，敬请期待' }}</p>
      <router-link to="/" class="btn-home">返回首页</router-link>
    </section>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useSiteApi } from '@/api/site'
import { useScrollRevealGroup } from '@/composables/useScrollReveal'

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

const gridRef = ref<HTMLElement | null>(null)
const pages = ref<ExtraPage[]>([])
const loaded = ref(false)
const loadError = ref(false)

// 游戏与麻将入口已下架，页面路由仍在；后台数据未清理前，这里先按 key 过滤掉
const HIDDEN_KEYS = ['fortune', 'luck-meter', 'games', 'mahjong']

// 图标是否为图片 URL（本站 /uploads 或 http(s) 外链）
function isImageIcon(v?: string | null): boolean {
  if (!v || typeof v !== 'string') return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

onMounted(async () => {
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
})

// 双向滚动显现：卡片进视口渐入、出视口渐出（动态子元素由内部 MutationObserver 接管）
useScrollRevealGroup(gridRef, { selector: '.page-card', once: false })
</script>

<style scoped>
.extras-view {
  max-width: 800px;
  margin: 0 auto;
}

.hero {
  text-align: center;
  padding: 4rem 1rem 2rem;
}

.hero h1 {
  font-size: 2.5rem;
  margin-bottom: 1rem;
}

.hero p {
  font-size: 1.1rem;
  color: var(--text-dim);
  margin-bottom: 2rem;
}

.btn-home {
  display: inline-block;
  padding: 0.75rem 1.5rem;
  background: var(--accent);
  color: var(--accent-ink);
  text-decoration: none;
  border-radius: var(--radius);
  font-weight: 600;
}

.btn-home:hover {
  filter: brightness(1.1);
}

.pages-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 1rem;
  padding: 0 1rem 4rem;
}

.page-card {
  position: relative;
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: var(--radius);
  padding: 1.5rem;
  text-align: center;
  color: var(--text);
  text-decoration: none;
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
}

.page-card:hover {
  border-color: color-mix(in srgb, var(--accent) 45%, var(--border));
  box-shadow: 0 12px 30px -12px var(--accent-glow), var(--shadow);
  background: color-mix(in srgb, var(--surface) 74%, transparent);
}

/* 图标随卡片悬停轻微上浮 */
.page-icon {
  display: inline-block;
  font-size: 2rem;
  margin-bottom: 0.75rem;
  transition: transform var(--dur-slow) var(--ease-spring);
}

/* 图片型图标（自定义上传） */
.page-icon-img {
  display: block;
  width: 2.4rem;
  height: 2.4rem;
  margin: 0 auto 0.6rem;
  object-fit: cover;
  border-radius: 10px;
  transition: transform var(--dur-slow) var(--ease-spring);
}

@media (hover: hover) {
  .page-card:hover .page-icon,
  .page-card:hover .page-icon-img {
    transform: translateY(-3px) scale(1.08);
  }
}

.page-card h3 {
  font-size: 1.1rem;
  margin-bottom: 0.35rem;
}

.page-card p {
  font-size: 0.85rem;
  color: var(--text-dim);
}

/* 外链角标 */
.ext-badge {
  position: absolute;
  top: 0.6rem;
  right: 0.6rem;
  font-size: 0.62rem;
  line-height: 1;
  padding: 0.28rem 0.42rem;
  border-radius: 999px;
  color: var(--accent);
  border: 1px solid color-mix(in srgb, var(--accent) 35%, var(--border));
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  opacity: 0.85;
}

/* 用户投稿作者标识 */
.mini-author-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.2rem;
  margin-top: 0.55rem;
  font-size: 0.68rem;
  color: var(--text-dim);
  background: color-mix(in srgb, var(--accent) 8%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 20%, var(--border));
  padding: 0.15rem 0.55rem;
  border-radius: 999px;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mini-author-dot {
  font-size: 0.7rem;
}

/* 骨架屏 */
.page-card--skeleton {
  pointer-events: none;
}

.sk-icon,
.sk-line {
  background: linear-gradient(
    100deg,
    color-mix(in srgb, var(--surface) 50%, transparent) 30%,
    color-mix(in srgb, var(--surface-hover) 55%, transparent) 50%,
    color-mix(in srgb, var(--surface) 50%, transparent) 70%
  );
  background-size: 200% 100%;
  animation: sk-shimmer 1.4s infinite;
  border-radius: 8px;
}

.sk-icon {
  width: 34px;
  height: 34px;
  margin: 0 auto 0.85rem;
}

.sk-line {
  height: 12px;
  margin: 0 auto;
}

.sk-line--name {
  width: 56%;
  margin-bottom: 0.5rem;
  height: 14px;
}

.sk-line + .sk-line {
  width: 82%;
}

@keyframes sk-shimmer {
  from { background-position: 200% 0; }
  to { background-position: -200% 0; }
}

.pages-empty {
  text-align: center;
  padding: 3rem 1rem 5rem;
  color: var(--text-dim);
}

.empty-icon {
  font-size: 2.6rem;
  margin: 0 0 0.75rem;
}

.empty-text {
  font-size: 1rem;
  margin-bottom: 1.6rem;
}

@media (max-width: 768px) {
  .hero {
    padding-top: 1.5rem;
    padding-bottom: 1rem;
  }

  .hero h1 {
    font-size: 1.6rem;
    margin-bottom: 0.5rem;
  }

  .hero p {
    font-size: 0.85rem;
    margin-bottom: 1.2rem;
  }

  .btn-home {
    padding: 0.6rem 1.25rem;
    font-size: 0.9rem;
  }

  /* 与桌面同列数：3 列高密度小卡 */
  .pages-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    padding: 0 0.5rem 3rem;
  }

  .page-card {
    padding: 0.7rem 0.25rem 0.6rem;
    border-radius: 10px;
  }

  .page-icon {
    font-size: 1.7rem;
    margin-bottom: 0.45rem;
  }

  .page-icon-img {
    width: 1.9rem;
    height: 1.9rem;
    margin-bottom: 0.35rem;
    border-radius: 7px;
  }

  .page-card h3 {
    font-size: 0.7rem;
    line-height: 1.35;
    margin-bottom: 0.2rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .page-card p {
    font-size: 0.58rem;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .ext-badge {
    top: 0.35rem;
    right: 0.35rem;
    font-size: 0.5rem;
    padding: 0.2rem 0.3rem;
  }

  .sk-icon {
    width: 26px;
    height: 26px;
  }
}

/* ---------- 极光玻璃皮肤 ---------- */
.hero h1 {
  font-size: clamp(2rem, 3.4vw, 2.7rem);
  font-weight: 800;
  letter-spacing: -0.025em;
  background: linear-gradient(100deg, var(--text) 8%, var(--accent) 58%, var(--accent2));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.hero p {
  color: var(--text-dim);
}

.btn-home {
  border-radius: 999px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 16px 34px -20px color-mix(in srgb, var(--accent) 95%, transparent);
  transition: transform var(--dur-base) var(--ease-spring), filter var(--dur-base) var(--ease-out);
}

.btn-home:hover {
  transform: translateY(-2px);
  filter: brightness(1.08);
}

/* 入口砖：玻璃 + 顶部极光 + 悬停发光 */
.page-card {
  border: 1px solid var(--glass-line);
  border-radius: 16px;
  background: var(--glass-bg-soft);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 18px 40px -32px rgba(0, 0, 0, 0.85);
  transition:
    border-color var(--dur-base) var(--ease-out),
    background-color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out),
    transform var(--dur-base) var(--ease-spring);
}

.page-card::before {
  content: '';
  position: absolute;
  top: -1px;
  left: 16px;
  right: 16px;
  height: 1px;
  pointer-events: none;
  background: linear-gradient(
    90deg,
    transparent,
    color-mix(in srgb, var(--accent) 45%, transparent) 45%,
    color-mix(in srgb, var(--accent2) 30%, transparent) 70%,
    transparent
  );
}

.page-card:hover {
  transform: translateY(-5px);
  border-color: color-mix(in srgb, var(--accent) 42%, transparent);
  background: color-mix(in srgb, var(--surface) 52%, transparent);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 26px 54px -34px rgba(0, 0, 0, 0.85),
    0 0 38px -16px color-mix(in srgb, var(--accent) 60%, transparent);
}

.page-card h3 {
  font-weight: 700;
  letter-spacing: -0.01em;
}

.page-card p {
  color: var(--text-3);
  line-height: 1.6;
}

.page-icon {
  filter: drop-shadow(0 6px 14px color-mix(in srgb, var(--accent) 32%, transparent));
}

.ext-badge,
.mini-author-chip {
  border-color: var(--glass-line);
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
}

@media (max-width: 768px) {
  .page-card {
    border-radius: 12px;
  }
}
</style>
