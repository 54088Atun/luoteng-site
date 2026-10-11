<template>
  <div class="collections-view">
    <h1 class="section-title">我的互动</h1>
    <p class="col-sub">你赞过、收藏过的作品与评论过的内容都在这里</p>

    <div v-if="loading" class="col-loading">加载中...</div>

    <template v-else>
      <!-- 我赞过的作品 -->
      <section class="col-section">
        <h2 class="col-heading">我赞过的作品 <span class="col-count">{{ likedArtworks.length }}</span></h2>
        <div v-if="likedArtworks.length" class="col-grid">
          <router-link v-for="w in likedArtworks" :key="'l' + w.id" :to="`/artwork/${w.id}`" class="wc-card">
            <div class="wc-img">
              <img v-if="w.image_url" :src="w.image_url" :alt="w.title" loading="lazy" decoding="async" />
              <span v-else>🎨</span>
            </div>
            <div class="wc-body">
              <h3 class="wc-title">{{ w.title }}</h3>
              <p class="wc-desc">{{ w.description }}</p>
              <div class="wc-meta">
                <router-link v-if="w.author_page" :to="w.author_page" class="wc-author">@{{ w.author_name || '作者' }}</router-link>
                <span v-else class="wc-author is-official">官方作品</span>
                <span class="wc-time">赞于 {{ shortDate(w.acted_at) }}</span>
              </div>
            </div>
          </router-link>
        </div>
        <p v-else class="col-empty">还没有赞过的作品，去 <router-link to="/gallery">作品集</router-link> 逛逛吧</p>
      </section>

      <!-- 我收藏的作品 -->
      <section class="col-section">
        <h2 class="col-heading">我收藏的作品 <span class="col-count">{{ favoritedArtworks.length }}</span></h2>
        <div v-if="favoritedArtworks.length" class="col-grid">
          <router-link v-for="w in favoritedArtworks" :key="'f' + w.id" :to="`/artwork/${w.id}`" class="wc-card">
            <div class="wc-img">
              <img v-if="w.image_url" :src="w.image_url" :alt="w.title" loading="lazy" decoding="async" />
              <span v-else>🎨</span>
            </div>
            <div class="wc-body">
              <h3 class="wc-title">{{ w.title }}</h3>
              <p class="wc-desc">{{ w.description }}</p>
              <div class="wc-meta">
                <router-link v-if="w.author_page" :to="w.author_page" class="wc-author">@{{ w.author_name || '作者' }}</router-link>
                <span v-else class="wc-author is-official">官方作品</span>
                <span class="wc-time">藏于 {{ shortDate(w.acted_at) }}</span>
              </div>
            </div>
          </router-link>
        </div>
        <p v-else class="col-empty">还没有收藏的作品，看到喜欢的记得点「收藏」</p>
      </section>

      <!-- 我收藏的小页面 -->
      <section v-if="favoritedMinis.length" class="col-section">
        <h2 class="col-heading">我收藏的小页面 <span class="col-count">{{ favoritedMinis.length }}</span></h2>
        <div class="col-grid col-grid--mini">
          <a
            v-for="pg in favoritedMinis"
            :key="'m' + pg.key"
            :href="pg.url"
            target="_blank"
            rel="noopener noreferrer"
            class="mini-card fx-card card-hover-lift"
          >
            <img v-if="isImageIcon(pg.icon)" :src="pg.icon" :alt="pg.name" class="mini-icon" loading="lazy" decoding="async" />
            <span v-else class="mini-icon mini-icon--emoji">{{ pg.icon || '🔗' }}</span>
            <h3 class="mini-name">{{ pg.name }}</h3>
            <p class="mini-desc">{{ pg.description }}</p>
            <span class="mini-badge">外部 ↗</span>
          </a>
        </div>
      </section>

      <!-- 我评论过的作品 -->
      <section class="col-section">
        <h2 class="col-heading">我评论过的作品 <span class="col-count">{{ commentedArtworks.length }}</span></h2>
        <div v-if="commentedArtworks.length" class="col-grid">
          <router-link v-for="w in commentedArtworks" :key="'c' + w.id" :to="`/artwork/${w.id}`" class="wc-card">
            <div class="wc-img">
              <img v-if="w.image_url" :src="w.image_url" :alt="w.title" loading="lazy" decoding="async" />
              <span v-else>🎨</span>
            </div>
            <div class="wc-body">
              <h3 class="wc-title">{{ w.title }}</h3>
              <div class="wc-meta">
                <router-link v-if="w.author_page" :to="w.author_page" class="wc-author">@{{ w.author_name || '作者' }}</router-link>
                <span v-else class="wc-author is-official">官方作品</span>
                <span class="wc-time">评论 {{ w.my_comments }} 条 · {{ shortDate(w.acted_at) }}</span>
              </div>
            </div>
          </router-link>
        </div>
        <p v-else class="col-empty">还没有评论过的作品</p>
      </section>
    </template>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useSocialApi } from '@/api/social.js'

const socialApi = useSocialApi()

const loading = ref(true)
const likedArtworks = ref([])
const favoritedArtworks = ref([])
const favoritedMinis = ref([])
const commentedArtworks = ref([])

function isImageIcon(v) {
  if (!v || typeof v !== 'string') return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

function shortDate(v) {
  if (!v) return ''
  const d = new Date(v)
  if (Number.isNaN(d.getTime())) return v
  return d.toLocaleDateString('zh-CN')
}

onMounted(async () => {
  const res = await socialApi.myCollections()
  loading.value = false
  if (res.ok) {
    likedArtworks.value = res.liked_artworks || []
    favoritedArtworks.value = res.favorited_artworks || []
    favoritedMinis.value = res.favorited_minis || []
    commentedArtworks.value = res.commented_artworks || []
  }
})
</script>

<style scoped>
.collections-view {
  max-width: 960px;
  margin: 0 auto;
  padding: 0 1rem 3rem;
}

.section-title {
  font-size: 1.9rem;
  margin: 1.5rem 0 0.3rem;
}

.col-sub {
  color: var(--text-dim);
  font-size: 0.9rem;
  margin-bottom: 1.6rem;
}

.col-loading {
  text-align: center;
  padding: 4rem 0;
  color: var(--text-dim);
}

.col-section {
  margin-bottom: 2.2rem;
}

.col-heading {
  font-size: 1.05rem;
  font-weight: 700;
  margin-bottom: 1rem;
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.col-count {
  font-size: 0.75rem;
  color: var(--text-dim);
  background: var(--surface-hover);
  border-radius: 999px;
  padding: 0.15rem 0.6rem;
  font-weight: 600;
}

.col-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 0.9rem;
}

.col-empty {
  color: var(--text-dim);
  font-size: 0.88rem;
  background: color-mix(in srgb, var(--surface) 55%, transparent);
  border: 1px dashed var(--border);
  border-radius: 12px;
  padding: 1.4rem;
  text-align: center;
}

.col-empty a {
  color: var(--accent);
}

/* 作品小卡 */
.wc-card {
  display: flex;
  flex-direction: column;
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid var(--border);
  border-radius: 14px;
  overflow: hidden;
  text-decoration: none;
  color: inherit;
  transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}

.wc-card:hover {
  transform: translateY(-3px);
  border-color: var(--accent);
  box-shadow: 0 10px 26px -14px var(--accent-glow);
}

.wc-img {
  aspect-ratio: 16 / 10;
  background: var(--bg);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.wc-img img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.wc-img span {
  font-size: 1.8rem;
}

.wc-body {
  padding: 0.8rem 0.9rem 0.9rem;
}

.wc-title {
  font-size: 0.95rem;
  font-weight: 700;
  margin-bottom: 0.2rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.wc-desc {
  font-size: 0.78rem;
  color: var(--text-dim);
  margin-bottom: 0.5rem;
  overflow: hidden;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

.wc-meta {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.75rem;
}

.wc-author {
  color: var(--accent);
  font-weight: 600;
  text-decoration: none;
}

.wc-author.is-official {
  color: var(--text-dim);
}

.wc-time {
  color: var(--text-dim);
}

/* 小页面收藏卡 */
.col-grid--mini {
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
}

.mini-card {
  position: relative;
  text-align: center;
  padding: 1.3rem 0.8rem;
  text-decoration: none;
  color: inherit;
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid var(--border);
  border-radius: 14px;
}

.mini-icon {
  width: 44px;
  height: 44px;
  object-fit: cover;
  border-radius: 10px;
  margin: 0 auto 0.5rem;
  display: block;
}

.mini-icon--emoji {
  font-size: 1.9rem;
  line-height: 1;
  text-align: center;
}

.mini-name {
  font-size: 0.9rem;
  font-weight: 700;
  margin-bottom: 0.2rem;
}

.mini-desc {
  font-size: 0.74rem;
  color: var(--text-dim);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mini-badge {
  position: absolute;
  top: 0.45rem;
  right: 0.45rem;
  font-size: 0.58rem;
  padding: 0.2rem 0.35rem;
  border-radius: 999px;
  color: var(--accent);
  border: 1px solid var(--accent-glow);
}

@media (max-width: 768px) {
  .collections-view {
    padding: 0 0.75rem 2rem;
  }

  .section-title {
    font-size: 1.5rem;
    margin: 1rem 0 0.25rem;
  }

  .col-sub {
    font-size: 0.85rem;
    margin-bottom: 1.2rem;
  }

  .col-heading {
    font-size: 1rem;
    margin-bottom: 0.85rem;
  }

  .col-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.6rem;
  }

  .wc-body {
    padding: 0.7rem 0.8rem 0.8rem;
  }

  .wc-title {
    font-size: 0.9rem;
  }

  .wc-desc {
    font-size: 0.75rem;
    -webkit-line-clamp: 2;
  }

  .wc-meta {
    flex-direction: column;
    align-items: flex-start;
    gap: 0.2rem;
  }

  .wc-time {
    font-size: 0.72rem;
  }

  .col-grid--mini {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.6rem;
  }

  .mini-card {
    padding: 1rem 0.6rem;
  }

  .mini-icon {
    width: 40px;
    height: 40px;
  }

  .mini-icon--emoji {
    font-size: 1.7rem;
  }

  .mini-name {
    font-size: 0.85rem;
  }

  .mini-desc {
    font-size: 0.72rem;
  }
}

@media (max-width: 480px) {
  .collections-view {
    padding: 0 0.5rem 1.5rem;
  }

  .section-title {
    font-size: 1.3rem;
  }

  .col-sub {
    font-size: 0.82rem;
  }

  .col-grid {
    grid-template-columns: 1fr;
    gap: 0.6rem;
  }

  .col-grid--mini {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
  }

  .wc-body {
    padding: 0.65rem 0.75rem 0.75rem;
  }

  .wc-title {
    font-size: 0.92rem;
  }

  .wc-desc {
    font-size: 0.78rem;
  }

  .mini-card {
    padding: 0.9rem 0.5rem;
  }

  .mini-icon {
    width: 36px;
    height: 36px;
    border-radius: 8px;
  }

  .mini-icon--emoji {
    font-size: 1.5rem;
  }

  .mini-name {
    font-size: 0.82rem;
  }

  .mini-desc {
    font-size: 0.7rem;
  }

  .mini-badge {
    top: 0.35rem;
    right: 0.35rem;
    font-size: 0.55rem;
  }
}
</style>
