<template>
  <section class="author-page">
    <h1 class="section-title">作者主页</h1>

    <div class="author-container">
      <!-- 加载骨架：与个人中心头卡同构 -->
      <div v-if="loading" class="author-card author-card--skeleton" aria-busy="true" aria-label="作者主页加载中">
        <div class="head-wrap">
          <div class="head-identity">
            <span class="sk-avatar"></span>
            <span class="sk-meta">
              <span class="sk-line sk-line--name"></span>
              <span class="sk-line sk-line--handle"></span>
              <span class="sk-line sk-line--bio"></span>
            </span>
          </div>
          <div class="stat-grid">
            <span v-for="n in 2" :key="n" class="stat-card">
              <span class="sk-line sk-line--num"></span>
              <span class="sk-line sk-line--label"></span>
            </span>
          </div>
        </div>
      </div>

      <!-- 错误态：参数无效 / 作者不存在 / 暂无公开作品 / 请求失败 -->
      <div v-else-if="errorText" class="author-empty" role="alert">
        <div class="author-empty__icon" aria-hidden="true">!</div>
        <h2>{{ errorTitle }}</h2>
        <p>{{ errorText }}</p>
        <router-link to="/" class="author-empty__primary">返回首页</router-link>
      </div>

      <template v-else>
        <!-- 作者信息卡：套用个人中心头卡（头像 + 昵称/账号/简介 + 数据格），主操作位由「编辑」换成「关注」 -->
        <section class="author-card">
          <div class="head-wrap">
            <div class="head-identity">
              <div class="author-avatar">
                <img v-if="avatarSrc" :src="avatarSrc" :alt="displayName" decoding="async" />
                <span v-else class="author-avatar-fallback">{{ initial }}</span>
              </div>
              <div class="head-meta">
                <div class="head-name-row">
                  <h2 class="head-name">{{ displayName }}</h2>
                  <span v-if="miniCount" class="role-tag">小页面作者</span>
                </div>
                <p v-if="user.username" class="head-handle">@{{ user.username }}</p>
                <p class="head-bio">{{ user.bio || '一位正在缓慢创作的作者。' }}</p>
              </div>
            </div>

            <div class="stat-grid" aria-label="作者公开数据">
              <div class="stat-card">
                <span class="stat-num">{{ miniCount }}</span>
                <span class="stat-label">小页面</span>
              </div>
              <div class="stat-card">
                <span class="stat-num">{{ joinYear || '—' }}</span>
                <span class="stat-label">加入年份</span>
              </div>
            </div>
          </div>

          <div class="head-actions">
            <button type="button" class="follow-btn" @click="onFollow">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true">
                <circle cx="10" cy="8" r="3.4" stroke="currentColor" stroke-width="2" />
                <path d="M3.8 19a6.2 6.2 0 0 1 12.4 0" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                <path d="M19 8v6M16 11h6" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
              </svg>
              关注
            </button>
            <span class="follow-note">关注后可在新作品发布时收到提醒（即将上线）</span>
          </div>
        </section>

        <!-- 宫格：TA 的小页面 -->
        <section v-if="minis.length" class="author-section">
          <h3 class="section-heading">TA 的小页面</h3>
          <div class="mini-grid">
            <a
              v-for="pg in minis"
              :key="pg.key"
              :href="pg.url"
              target="_blank"
              rel="noopener noreferrer"
              class="mini-card"
            >
              <span class="mini-icon-wrap">
                <img
                  v-if="isImageIcon(pg.icon)"
                  :src="pg.icon"
                  :alt="pg.name"
                  class="mini-icon-img"
                  loading="lazy"
                  decoding="async"
                />
                <span v-else class="mini-icon-emoji" aria-hidden="true">{{ pg.icon || '🔗' }}</span>
              </span>
              <h4 class="mini-name">{{ pg.name }}</h4>
              <p v-if="pg.description" class="mini-desc">{{ pg.description }}</p>
            </a>
          </div>
        </section>

        <!-- 空态 -->
        <div v-else class="author-empty">
          <div class="author-empty__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="none">
              <path d="M10.5 4.6 12 8.4l3.8 1.5-3.8 1.5-1.5 3.8-1.5-3.8L5.2 9.9l3.8-1.5 1.5-3.8Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
              <path d="M18 14.5 18.7 16.6 20.8 17.3 18.7 18 18 20.1 17.3 18 15.2 17.3 17.3 16.6 18 14.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
            </svg>
          </div>
          <h2>TA 还没有公开发布内容</h2>
          <p>这位作者暂时没有公开的小页面，先去素材库看看其他开放许可素材吧。</p>
          <router-link to="/assets" class="author-empty__ghost">逛逛素材库</router-link>
        </div>
      </template>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useSocialApi } from '@/api/social'
import { useToast } from '@/composables/useToast'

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
const toast = useToast()

const loading = ref(true)
const errorText = ref('')
const user = ref<PublicUser>(parsePublicUser(null))
const minis = ref<PublicMini[]>([])

const displayName = computed<string>(() => user.value.nickname || user.value.username || '神秘作者')
const errorTitle = computed<string>(() => {
  if (errorText.value.includes('加载失败')) return '作者信息加载失败'
  if (errorText.value.includes('暂无公开')) return '这位作者还没有公开内容'
  return '找不到这位作者'
})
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

/**
 * 关注目前没有后端表与接口（用户关系仅 likes / favorites 两类目标），
 * 这里只做诚实的占位反馈，不发送任何伪造的关注请求；后端补齐后在此接线。
 */
function onFollow(): void {
  toast.info('关注功能即将上线，敬请期待')
}

onMounted(async (): Promise<void> => {
  const id = Number.parseInt(String(route.params.id), 10)
  if (!id) {
    errorText.value = '作者不存在'
    loading.value = false
    return
  }
  try {
    const res: unknown = await socialApi.author(id)
    if (isRecord(res) && res.ok === true) {
      user.value = parsePublicUser(res.user)
      minis.value = Array.isArray(res.minis)
        ? res.minis.map(parsePublicMini).filter((mini): mini is PublicMini => mini !== null)
        : []
      document.title = `${displayName.value} 的主页 - 陆筒分享`
    } else {
      errorText.value = responseError(res)
    }
  } catch {
    errorText.value = '作者信息加载失败，请稍后重试'
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.author-page {
  max-width: 880px;
  margin: 0 auto;
  padding-bottom: 3rem;
}

.author-container {
  min-width: 0;
}

/* ---------------- 作者头卡：对齐个人中心玻璃头卡 ---------------- */
.author-card {
  margin-bottom: 1.5rem;
  padding: 1.75rem;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 26px 60px -50px color-mix(in srgb, var(--text) 60%, transparent);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

.head-wrap {
  display: flex;
  align-items: center;
  gap: 1.75rem;
  flex-wrap: wrap;
}

.head-identity {
  display: flex;
  align-items: center;
  gap: 1.25rem;
  flex: 1 1 300px;
  min-width: 0;
}

.author-avatar {
  display: grid;
  place-items: center;
  flex: 0 0 84px;
  width: 84px;
  height: 84px;
  overflow: hidden;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  box-shadow:
    0 0 0 1px color-mix(in srgb, var(--accent) 45%, transparent),
    0 18px 40px -22px color-mix(in srgb, var(--accent) 85%, transparent);
}

.author-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 50%;
}

.author-avatar-fallback {
  font-size: 2rem;
  font-weight: 900;
  line-height: 1;
}

.head-meta {
  min-width: 0;
}

.head-name-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-bottom: 0.2rem;
}

.head-name {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 800;
  line-height: 1.3;
  color: var(--text);
  overflow-wrap: anywhere;
}

.role-tag {
  padding: 0.14rem 0.65rem;
  border-radius: var(--radius-pill);
  background: var(--accent);
  color: var(--accent-ink);
  font-size: 0.72rem;
  font-weight: 700;
  white-space: nowrap;
}

.head-handle {
  margin: 0;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.head-bio {
  margin: 0.5rem 0 0;
  font-size: 0.92rem;
  line-height: 1.65;
  color: var(--text-dim);
  overflow-wrap: anywhere;
}

/* 数据格：与小玻璃块同款 */
.stat-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(96px, 1fr));
  gap: 0.65rem;
  flex: 1 1 260px;
  min-width: 0;
}

.stat-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.15rem;
  padding: 0.8rem 0.4rem;
  border: 1px solid var(--glass-line);
  border-radius: 14px;
  background: var(--glass-bg-soft);
}

.stat-num {
  font-size: 1.45rem;
  font-weight: 800;
  line-height: 1.2;
  letter-spacing: -0.02em;
  background: linear-gradient(120deg, var(--accent), var(--accent2));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.stat-label {
  font-size: 0.72rem;
  color: var(--text-3);
  white-space: nowrap;
}

/* 主操作位：「编辑」换「关注」 */
.head-actions {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  flex-wrap: wrap;
  margin-top: 1.25rem;
  padding-top: 1.15rem;
  border-top: 1px solid var(--line);
}

.follow-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 42px;
  padding: 0 26px;
  border: 0;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
  transition: transform var(--dur-fast, 160ms) var(--ease-out, ease);
}

.follow-btn:hover {
  transform: translateY(-1px);
}

.follow-btn:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.follow-note {
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.5;
}

/* ---------------- 宫格：TA 的小页面 ---------------- */
.author-section {
  margin-bottom: 1.5rem;
}

.section-heading {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 1rem;
  font-size: 1.05rem;
  font-weight: 800;
  color: var(--text);
}

.section-heading::before {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--accent);
  box-shadow: 0 0 10px color-mix(in srgb, var(--accent) 80%, transparent);
  content: '';
}

.mini-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 1rem;
}

.mini-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  min-width: 0;
  padding: 1.25rem 1.1rem;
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

.mini-card:hover {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  box-shadow: 0 22px 48px -28px color-mix(in srgb, var(--accent) 70%, transparent);
}

.mini-card:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.mini-icon-wrap {
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  overflow: hidden;
  border: 1px solid var(--glass-line);
  border-radius: 16px;
  background:
    radial-gradient(120% 90% at 20% 0%, color-mix(in srgb, var(--accent) 18%, transparent), transparent 62%),
    color-mix(in srgb, var(--surface) 70%, transparent);
}

.mini-icon-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: inherit;
}

.mini-icon-emoji {
  font-size: 28px;
  line-height: 1;
  filter: drop-shadow(0 6px 12px color-mix(in srgb, var(--accent) 30%, transparent));
}

.mini-name {
  margin: 4px 0 0;
  max-width: 100%;
  overflow: hidden;
  color: var(--text);
  font-size: 15px;
  font-weight: 800;
  line-height: 1.4;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mini-desc {
  margin: 0;
  color: var(--text-dim);
  font-size: 13px;
  line-height: 1.6;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

/* ---------------- 骨架 ---------------- */
.author-card--skeleton {
  pointer-events: none;
}

.sk-avatar {
  flex: 0 0 84px;
  width: 84px;
  height: 84px;
  border-radius: 50%;
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: authorShimmer 1.4s linear infinite;
}

.sk-meta {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}

.sk-line {
  display: block;
  height: 12px;
  border-radius: var(--radius-pill);
  background: linear-gradient(100deg, var(--surface-hover) 30%, color-mix(in srgb, var(--surface-hover) 55%, var(--glass-bg)) 50%, var(--surface-hover) 70%);
  background-size: 200% 100%;
  animation: authorShimmer 1.4s linear infinite;
}

.sk-line--name {
  width: 46%;
  height: 18px;
}

.sk-line--handle {
  width: 28%;
}

.sk-line--bio {
  width: 72%;
}

.sk-line--num {
  width: 42%;
  height: 18px;
}

.sk-line--label {
  width: 52%;
  height: 11px;
}

@keyframes authorShimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---------------- 空/错状态 ---------------- */
.author-empty {
  margin: 8px 0 24px;
  padding: clamp(38px, 6vw, 72px) 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  text-align: center;
}

.author-empty__icon {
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

.author-empty h2 {
  margin: 0 0 8px;
  font-size: 22px;
}

.author-empty p {
  max-width: 420px;
  margin: 0 auto 20px;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.7;
}

.author-empty__primary,
.author-empty__ghost {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 42px;
  padding: 0 24px;
  border-radius: var(--radius-pill);
  font-size: 14px;
  font-weight: 800;
  text-decoration: none;
  cursor: pointer;
}

.author-empty__primary {
  border: 0;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.author-empty__ghost {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg);
  color: var(--text);
}

.author-empty__primary:focus-visible,
.author-empty__ghost:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------------- 响应式 ---------------- */
@media (max-width: 768px) {
  .author-card {
    padding: 1.35rem 1.15rem;
  }

  .head-wrap {
    gap: 1.25rem;
  }

  .head-identity {
    flex-basis: 100%;
  }

  .stat-grid {
    flex-basis: 100%;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .mini-grid {
    gap: 0.75rem;
  }
}

@media (max-width: 640px) {
  .author-page {
    padding-bottom: 2.5rem;
  }

  .author-card {
    padding: 1.2rem 1rem;
  }

  .head-identity {
    flex-direction: column;
    align-items: center;
    text-align: center;
  }

  .author-avatar {
    flex-basis: 72px;
    width: 72px;
    height: 72px;
  }

  .author-avatar-fallback {
    font-size: 1.7rem;
  }

  .head-name-row {
    justify-content: center;
  }

  .head-name {
    font-size: 1.25rem;
  }

  .head-actions {
    justify-content: center;
  }

  .follow-note {
    text-align: center;
  }

  .mini-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.6rem;
  }

  .mini-card {
    padding: 1rem 0.85rem;
  }

  .mini-icon-wrap {
    width: 48px;
    height: 48px;
    border-radius: 14px;
  }

  .mini-icon-emoji {
    font-size: 24px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sk-avatar,
  .sk-line {
    animation: none;
  }

  .follow-btn,
  .mini-card {
    transition: none;
  }

  .follow-btn:hover,
  .mini-card:hover {
    transform: none;
  }
}
</style>
