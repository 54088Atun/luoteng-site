<template>
  <div v-if="loaded" class="author-view">
    <!-- 加载骨架 -->
    <div v-if="loading" class="av-loading">加载中...</div>

    <!-- 错误态 -->
    <div v-else-if="errorText" class="av-error">
      <p class="av-error-icon">🔍</p>
      <p class="av-error-text">{{ errorText }}</p>
      <router-link to="/" class="av-btn">返回首页</router-link>
    </div>

    <template v-else>
      <!-- 作者信息卡 -->
      <section class="author-card fx-card">
        <div class="author-avatar">
          <img v-if="avatarSrc" :src="avatarSrc" :alt="displayName" decoding="async" />
          <span v-else class="author-avatar-fallback">{{ initial }}</span>
        </div>
        <div class="author-meta">
          <h1 class="author-name">{{ displayName }}</h1>
          <p v-if="user.username" class="author-handle">@{{ user.username }}</p>
          <p class="author-bio">{{ user.bio || '一位正在缓慢创作的作者。' }}</p>
          <div class="author-stats">
            <span class="author-stat"><b>{{ miniCount }}</b> 个小页面</span>
            <span class="author-stat">{{ joinYear }} 加入</span>
          </div>
        </div>
      </section>

      <!-- 小页面网格 -->
      <section v-if="minis.length" class="av-section">
        <h2 class="av-heading">TA 的小页面</h2>
        <div class="av-grid av-grid--mini">
          <a
            v-for="pg in minis"
            :key="pg.key"
            :href="pg.url"
            target="_blank"
            rel="noopener noreferrer"
            class="av-mini fx-card card-hover-lift"
          >
            <template v-if="isImageIcon(pg.icon)">
              <img :src="pg.icon" :alt="pg.name" class="av-mini-icon" loading="lazy" decoding="async" />
            </template>
            <span v-else class="av-mini-icon av-mini-icon--emoji">{{ pg.icon || '🔗' }}</span>
            <h3 class="av-mini-name">{{ pg.name }}</h3>
            <p class="av-mini-desc">{{ pg.description }}</p>
          </a>
        </div>
      </section>

      <!-- 空态 -->
      <section v-if="!minis.length" class="av-empty">
        <p>TA 还没有公开发布内容</p>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useSocialApi } from '@/api/social'

interface PublicUser {
  id: number | null
  username: string | null
  nickname: string | null
  avatar: string | null
  bio: string
  created_at: string | null
}

interface PublicMini {
  key: string
  name: string
  icon: string
  description: string
  url: string
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function parsePublicUser(value: unknown): PublicUser {
  if (!isRecord(value)) {
    return { id: null, username: null, nickname: null, avatar: null, bio: '', created_at: null }
  }
  return {
    id: typeof value.id === 'number' ? value.id : null,
    username: typeof value.username === 'string' ? value.username : null,
    nickname: typeof value.nickname === 'string' ? value.nickname : null,
    avatar: typeof value.avatar === 'string' ? value.avatar : null,
    bio: typeof value.bio === 'string' ? value.bio : '',
    created_at: typeof value.created_at === 'string' ? value.created_at : null
  }
}

function parsePublicMini(value: unknown): PublicMini | null {
  if (!isRecord(value) || typeof value.key !== 'string' || typeof value.name !== 'string' || typeof value.url !== 'string') {
    return null
  }
  return {
    key: value.key,
    name: value.name,
    icon: typeof value.icon === 'string' ? value.icon : '',
    description: typeof value.description === 'string' ? value.description : '',
    url: value.url
  }
}

function responseError(response: unknown): string {
  if (isRecord(response)) {
    if (typeof response.msg === 'string' && response.msg) return response.msg
    if (typeof response.message === 'string' && response.message) return response.message
  }
  return '该作者不存在或暂无公开内容'
}

const route = useRoute()
const socialApi = useSocialApi()

const loading = ref(true)
const loaded = ref(false)
const errorText = ref('')
const user = ref<PublicUser>(parsePublicUser(null))
const minis = ref<PublicMini[]>([])

const displayName = computed<string>(() => user.value.nickname || user.value.username || '神秘作者')
const initial = computed<string>(() => (displayName.value || '?').trim().charAt(0).toUpperCase())
const miniCount = computed<number>(() => minis.value.length)
const joinYear = computed<number | ''>(() => {
  const d = user.value.created_at ? new Date(user.value.created_at) : null
  return d && !Number.isNaN(d.getTime()) ? d.getFullYear() : ''
})
const avatarSrc = computed<string>(() => {
  const av = user.value.avatar
  if (!av) return ''
  if (av.startsWith('/') || av.startsWith('http')) return av
  return av.includes('/') ? '/' + av : '/uploads/avatars/' + av
})

function isImageIcon(v: string): boolean {
  if (!v) return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

onMounted(async (): Promise<void> => {
  const id = Number.parseInt(String(route.params.id), 10)
  if (!id) {
    errorText.value = '作者不存在'
    loading.value = false
    loaded.value = true
    return
  }
  const res: unknown = await socialApi.author(id)
  loading.value = false
  loaded.value = true
  if (isRecord(res) && res.ok === true) {
    user.value = parsePublicUser(res.user)
    minis.value = Array.isArray(res.minis)
      ? res.minis.map(parsePublicMini).filter((mini): mini is PublicMini => mini !== null)
      : []
    document.title = `${displayName.value} 的主页 - 陆筒工作室`
  } else {
    errorText.value = responseError(res)
  }
})
</script>

<style scoped>
.author-view {
  max-width: 880px;
  margin: 0 auto;
  padding: 0 1rem 3rem;
}

.av-loading,
.av-error,
.av-empty {
  text-align: center;
  padding: 4rem 1rem;
  color: var(--text-dim);
}

.av-error-icon {
  font-size: 2.4rem;
  margin-bottom: 0.6rem;
}

.av-error-text {
  margin-bottom: 1.4rem;
}

.av-btn {
  display: inline-block;
  padding: 0.6rem 1.4rem;
  border-radius: 999px;
  background: var(--accent);
  color: var(--accent-ink);
  text-decoration: none;
  font-weight: 600;
}

/* 作者卡 */
.author-card {
  display: flex;
  align-items: center;
  gap: 1.6rem;
  padding: 1.8rem;
  margin: 1.5rem 0 2rem;
  background: color-mix(in srgb, var(--surface) 62%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 16%, var(--border));
  border-radius: var(--radius);
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
  flex-wrap: wrap;
}

.author-avatar {
  width: 92px;
  height: 92px;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.author-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.author-avatar-fallback {
  font-size: 2.4rem;
  font-weight: 800;
  color: var(--accent-ink);
}

.author-meta {
  flex: 1;
  min-width: 240px;
}

.author-name {
  font-size: 1.6rem;
  font-weight: 800;
  margin: 0 0 0.2rem;
  color: var(--text);
}

.author-handle {
  font-size: 0.9rem;
  color: var(--text-dim);
  margin-bottom: 0.5rem;
}

.author-bio {
  font-size: 0.95rem;
  color: var(--text);
  line-height: 1.6;
  margin-bottom: 0.8rem;
}

.author-stats {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem 1.2rem;
  font-size: 0.82rem;
  color: var(--text-dim);
}

.author-stat b {
  color: var(--accent);
}

/* 区块 */
.av-section {
  margin-bottom: 2.2rem;
}

.av-heading {
  font-size: 1.1rem;
  font-weight: 700;
  margin-bottom: 1rem;
  color: var(--text);
}

.av-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 1rem;
}

.av-card {
  display: block;
  text-decoration: none;
  color: inherit;
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, var(--border));
  border-radius: var(--radius);
  overflow: hidden;
}

.av-card-img {
  aspect-ratio: 4 / 3;
  background: var(--bg);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.av-card-img img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.av-card-icon {
  font-size: 2rem;
}

.av-card-body {
  padding: 0.9rem 1rem 1rem;
}

.av-card-tag {
  display: inline-block;
  font-size: 0.7rem;
  color: var(--accent);
  border: 1px solid var(--accent-glow);
  padding: 0.1rem 0.5rem;
  border-radius: 999px;
  margin-bottom: 0.4rem;
}

.av-card-title {
  font-size: 1rem;
  font-weight: 700;
  margin-bottom: 0.25rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.av-card-desc {
  font-size: 0.8rem;
  color: var(--text-dim);
  margin-bottom: 0.5rem;
  overflow: hidden;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

.av-card-meta {
  font-size: 0.75rem;
  color: var(--text-dim);
}

/* 小页面 */
.av-grid--mini {
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
}

.av-mini {
  text-align: center;
  padding: 1.4rem 1rem;
  text-decoration: none;
  color: inherit;
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, var(--border));
  border-radius: var(--radius);
}

.av-mini-icon {
  width: 48px;
  height: 48px;
  object-fit: cover;
  border-radius: 12px;
  margin-bottom: 0.6rem;
  display: block;
  margin-left: auto;
  margin-right: auto;
}

.av-mini-icon--emoji {
  font-size: 2rem;
  line-height: 1;
}

.av-mini-name {
  font-size: 0.95rem;
  font-weight: 700;
  margin-bottom: 0.2rem;
}

.av-mini-desc {
  font-size: 0.78rem;
  color: var(--text-dim);
  overflow: hidden;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

@media (max-width: 640px) {
  .author-view {
    padding: 0 0.75rem 2rem;
  }

  .author-card {
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 1.25rem;
    gap: 1rem;
    margin: 1rem 0 1.5rem;
  }

  .author-avatar {
    width: 72px;
    height: 72px;
  }

  .author-meta {
    min-width: auto;
  }

  .author-name {
    font-size: 1.3rem;
  }

  .author-bio {
    font-size: 0.9rem;
  }

  .author-stats {
    justify-content: center;
  }

  .av-heading {
    font-size: 1rem;
    margin-bottom: 0.85rem;
  }

  .av-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.6rem;
  }

  .av-grid--mini {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .av-card-body {
    padding: 0.75rem 0.8rem 0.9rem;
  }

  .av-card-title {
    font-size: 0.92rem;
  }

  .av-mini {
    padding: 1.1rem 0.7rem;
  }

  .av-mini-name {
    font-size: 0.85rem;
  }
}

@media (max-width: 480px) {
  .author-view {
    padding: 0 0.5rem 1.5rem;
  }

  .author-card {
    padding: 1rem;
    gap: 0.8rem;
  }

  .author-avatar {
    width: 64px;
    height: 64px;
  }

  .author-avatar-fallback {
    font-size: 1.8rem;
  }

  .author-name {
    font-size: 1.15rem;
  }

  .author-handle {
    font-size: 0.82rem;
  }

  .author-bio {
    font-size: 0.85rem;
    margin-bottom: 0.6rem;
  }

  .author-stats {
    gap: 0.3rem 0.9rem;
    font-size: 0.78rem;
  }

  .av-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
  }

  .av-grid--mini {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
  }

  .av-card-body {
    padding: 0.65rem 0.7rem 0.75rem;
  }

  .av-card-title {
    font-size: 0.85rem;
  }

  .av-card-desc {
    font-size: 0.74rem;
    -webkit-line-clamp: 2;
  }

  .av-mini {
    padding: 1rem 0.6rem;
  }

  .av-mini-icon {
    width: 40px;
    height: 40px;
  }

  .av-mini-icon--emoji {
    font-size: 1.7rem;
  }

  .av-mini-name {
    font-size: 0.82rem;
  }

  .av-mini-desc {
    font-size: 0.72rem;
  }
}
</style>
