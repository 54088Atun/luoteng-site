<template>
  <div v-if="loading" class="detail-skeleton" aria-hidden="true">
    <div class="sk-shimmer sk-hero" />
    <div class="sk-shimmer sk-tag" />
    <div class="sk-shimmer sk-h1" />
    <div class="sk-shimmer sk-line" />
    <div class="sk-shimmer sk-line short" />
  </div>
  <div v-else-if="!artwork" class="error-state">
    <p>作品不存在或已下架</p>
    <router-link to="/gallery" class="back-link">返回作品集</router-link>
  </div>
  <div v-else class="artwork-detail">
    <nav class="artwork-nav">
      <router-link to="/">首页</router-link>
      <span>/</span>
      <router-link to="/gallery">作品集</router-link>
      <span>/</span>
      <span>{{ artwork.title }}</span>
    </nav>

    <div v-if="images.length > 0" class="carousel" @mouseenter="pauseCarousel" @mouseleave="resumeCarousel">
      <img
        v-for="(img, i) in images"
        :key="i"
        :src="img.image_url"
        :class="{ active: i === currentIndex }"
        :alt="artwork.title"
        :loading="i === 0 ? 'eager' : 'lazy'"
        decoding="async"
        role="button"
        tabindex="0"
        :aria-label="`放大查看第 ${i + 1} 张图片`"
        @click="openLightbox(i)"
        @keydown.enter.prevent="openLightbox(i)"
        @keydown.space.prevent="openLightbox(i)"
      />
      <!-- 放大提示：明确「图片可点」，避免用户不知道能放大 -->
      <button type="button" class="carousel-zoom" @click="openLightbox(currentIndex)">
        <span aria-hidden="true">⤢</span> 点击放大
      </button>
      <template v-if="images.length > 1">
        <button class="carousel-btn prev" @click="prevSlide">&#10094;</button>
        <button class="carousel-btn next" @click="nextSlide">&#10095;</button>
        <div class="carousel-dots">
          <button
            v-for="(_, i) in images"
            :key="i"
            :class="{ active: i === currentIndex }"
            @click="goTo(i)"
          ></button>
        </div>
      </template>
    </div>

    <!-- 图片放大查看：整屏遮罩 + 原图等比展示，支持左右切换 / Esc 关闭 -->
    <Teleport to="body">
      <Transition name="lightbox">
        <div
          v-if="lightboxOpen"
          class="lightbox"
          role="dialog"
          aria-modal="true"
          aria-label="图片放大查看"
          @click.self="closeLightbox"
        >
          <img
            class="lightbox__img"
            :src="images[lightboxIndex]?.image_url"
            :alt="artwork?.title || '作品图片'"
            decoding="async"
          />

          <button ref="lightboxCloseRef" type="button" class="lightbox__close" aria-label="关闭（Esc）" @click="closeLightbox">✕</button>

          <template v-if="images.length > 1">
            <button type="button" class="lightbox__nav lightbox__nav--prev" aria-label="上一张（←）" @click.stop="lightboxPrev">&#10094;</button>
            <button type="button" class="lightbox__nav lightbox__nav--next" aria-label="下一张（→）" @click.stop="lightboxNext">&#10095;</button>
            <div class="lightbox__count">{{ lightboxIndex + 1 }} / {{ images.length }}</div>
            <div class="lightbox__thumbs">
              <button
                v-for="(img, i) in images"
                :key="i"
                type="button"
                class="lightbox__thumb"
                :class="{ active: i === lightboxIndex }"
                :aria-label="`查看第 ${i + 1} 张`"
                @click.stop="lightboxIndex = i"
              >
                <img :src="img.image_url" :alt="`第 ${i + 1} 张缩略图`" loading="lazy" decoding="async" />
              </button>
            </div>
          </template>
        </div>
      </Transition>
    </Teleport>

    <div class="artwork-info">
      <span class="tag">{{ artwork.category }}</span>
      <h1>{{ artwork.title }}</h1>
      <!-- 作者信息：用户投稿可点击进入作者主页 -->
      <router-link
        v-if="artwork.author_id"
        :to="`/user/${artwork.author_id}`"
        class="author-chip"
      >
        <span class="author-avatar">
          <img v-if="authorAvatarSrc" :src="authorAvatarSrc" :alt="artwork.author_name" decoding="async" />
          <span v-else>{{ authorInitial }}</span>
        </span>
        <span class="author-name">{{ artwork.author_name || '作者' }}</span>
        <span v-if="artwork.author_username" class="author-username">@{{ artwork.author_username }}</span>
        <span class="author-arrow">›</span>
      </router-link>
      <p v-if="artwork.description" class="desc">{{ artwork.description }}</p>
      <div v-if="artwork.tags && artwork.tags.length" class="detail-tags">
        <span v-for="t in artwork.tags" :key="t" class="detail-tag">#{{ t }}</span>
      </div>
      <!-- eslint-disable-next-line vue/no-v-html --><!-- 内容已在前端通过 escapeHtml 转义，仅保留换行格式 -->
      <div v-if="isLoggedIn && artwork.content" class="content" v-html="escapedContent"></div>
      <div class="artwork-actions">
        <!-- 点赞 -->
        <button
          type="button"
          class="act-btn"
          :class="{ active: artwork.liked }"
          :disabled="interacting"
          @click="toggleLike"
        >
          <span class="act-icon" aria-hidden="true">{{ artwork.liked ? '❤' : '🤍' }}</span>
          <span class="act-text">点赞 {{ artwork.like_count || 0 }}</span>
        </button>
        <!-- 收藏 -->
        <button
          type="button"
          class="act-btn act-btn--fav"
          :class="{ active: artwork.favorited }"
          :disabled="interacting"
          @click="toggleFavorite"
        >
          <span class="act-icon" aria-hidden="true">{{ artwork.favorited ? '⭐' : '☆' }}</span>
          <span class="act-text">收藏 {{ artwork.favorite_count || 0 }}</span>
        </button>
        <!-- 分享：本地 Canvas 生成分享卡片（含二维码），纯前端零外发 -->
        <button
          type="button"
          class="act-btn"
          @click="shareOpen = true"
        >
          <span class="act-icon" aria-hidden="true">↗</span>
          <span class="act-text">分享</span>
        </button>
        <a v-if="isLoggedIn && artwork.file_url" :href="artwork.file_url" class="btn-download" download>
          下载文件
        </a>
      </div>
    </div>

    <div v-if="!isLoggedIn" class="login-gate">
      <p>登录后查看详情与下载文件</p>
      <button class="btn-login-gate" @click="openLogin">登录</button>
    </div>

    <!-- 评论区 -->
    <div class="comments-section">
      <template v-if="isLoggedIn">
        <h2>评论</h2>
        <div class="comment-form">
          <textarea v-model="commentContent" placeholder="写下你的评论..."></textarea>
          <div class="comment-actions">
            <button class="btn-submit" :disabled="postingComment" @click="submitComment()">
              {{ postingComment ? '发表中...' : '发表评论' }}
            </button>
          </div>
        </div>

        <div v-if="commentsLoading" class="comments-loading">加载评论中...</div>
        <div v-else-if="comments.length === 0" class="no-comments">暂无评论，来说两句吧</div>
        <div v-else class="comments-list">
          <CommentItem
            v-for="comment in topLevelComments"
            :key="comment.id"
            :comment="comment"
            :replies="replies[comment.id] || []"
            :current-user="currentUser"
            @reply="submitComment"
            @delete="deleteComment"
          />
        </div>
      </template>
      <div v-else class="login-gate">
          <p>登录后查看评论</p>
          <button class="btn-login-gate" @click="openLogin">登录</button>
        </div>
      </div>

      <!-- 悬浮投稿入口：右下角 + 一键投稿作品 -->
      <router-link
        :to="{ path: '/upload', query: { type: 'artwork' } }"
        class="fab-upload"
        :aria-label="isLoggedIn ? '上传我的作品' : '登录后上传作品'"
      >
        <span class="fab-plus">+</span>
        <span class="fab-label">投稿</span>
      </router-link>

      <!-- 作品分享卡片：Canvas 本地生成 -->
      <ShareCardModal
        v-if="shareOpen"
        :artwork-id="artwork.id"
        :title="artwork.title"
        :author="artwork.author_name || '作者'"
        :avatar="authorAvatarSrc"
        :cover="images[0]?.image_url || ''"
        @close="shareOpen = false"
      />
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useArtworkApi } from '@/api/artworks.js'
import { useSocialApi } from '@/api/social'
import { escapeHtml } from '@/utils/html.js'
import { useToast } from '@/composables/useToast'
import CommentItem from '@/components/CommentItem.vue'
import ShareCardModal from '@/components/ShareCardModal.vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { getArtwork, getComments, postComment, deleteComment: apiDeleteComment } = useArtworkApi()
const socialApi = useSocialApi()
const toast = useToast()

const artwork = ref(null)
const loading = ref(false)
const images = ref([])
const currentIndex = ref(0)
const interacting = ref(false)
const shareOpen = ref(false)
let carouselTimer = null

/* ---------------- 图片放大查看 ---------------- */
const lightboxOpen = ref(false)
const lightboxIndex = ref(0)
const lightboxCloseRef = ref(null)
// 打开前的焦点位置，关闭后归还，避免键盘用户丢失上下文
let lastFocused = null

const comments = ref([])
const commentsLoading = ref(false)
const commentContent = ref('')
const postingComment = ref(false)

const currentUser = computed(() => auth.user)
const isLoggedIn = computed(() => auth.isLoggedIn)

const authorAvatarSrc = computed(() => {
  const av = artwork.value?.author_avatar
  if (!av) return ''
  if (av.startsWith('/') || av.startsWith('http')) return av
  return av.includes('/') ? '/' + av : '/uploads/avatars/' + av
})
const authorInitial = computed(() => {
  const n = artwork.value?.author_name || '作者'
  return String(n).trim().charAt(0).toUpperCase()
})

const escapedContent = computed(() => {
  return artwork.value?.content ? escapeHtml(artwork.value.content).replace(/\n/g, '<br>') : ''
})

const topLevelComments = computed(() => comments.value.filter((c) => !c.parent_id))
const replies = computed(() => {
  const map = {}
  comments.value.forEach((c) => {
    if (c.parent_id) {
      if (!map[c.parent_id]) map[c.parent_id] = []
      map[c.parent_id].push(c)
    }
  })
  return map
})

onMounted(() => {
  loadArtwork()
  window.addEventListener('keydown', onGlobalKeydown)
})

onUnmounted(() => {
  stopCarousel()
  window.removeEventListener('keydown', onGlobalKeydown)
  unlockBodyScroll()
})

async function loadArtwork() {
  const id = parseInt(route.params.id)
  if (!id) return

  loading.value = true
  const res = await getArtwork(id)
  loading.value = false

  if (res.ok && res.artwork) {
    artwork.value = res.artwork
    images.value = res.artwork.images || []
    document.title = `${res.artwork.title} - 陆筒工作室`
    if (isLoggedIn.value) {
      loadComments()
    }
    startCarousel()
  } else {
    artwork.value = null
  }
}

async function loadComments() {
  if (!artwork.value) return
  commentsLoading.value = true
  const res = await getComments(artwork.value.id)
  commentsLoading.value = false
  if (res.ok && res.comments) {
    comments.value = res.comments
  } else {
    comments.value = []
  }
}

function startCarousel() {
  stopCarousel()
  if (images.value.length > 1) {
    carouselTimer = setInterval(nextSlide, 5000)
  }
}

function stopCarousel() {
  if (carouselTimer) {
    clearInterval(carouselTimer)
    carouselTimer = null
  }
}

function pauseCarousel() {
  stopCarousel()
}

function resumeCarousel() {
  if (images.value.length > 1) {
    carouselTimer = setInterval(nextSlide, 5000)
  }
}

function goTo(i) {
  currentIndex.value = i
}

/* ---------------- 图片放大查看 ---------------- */

function openLightbox(i) {
  if (!images.value.length) return
  lightboxIndex.value = Math.min(Math.max(0, i), images.value.length - 1)
  lightboxOpen.value = true
  lastFocused = document.activeElement
  // 放大查看期间停掉自动轮播，避免图片在查看时被切走
  stopCarousel()
  lockBodyScroll()
  // 焦点移到关闭按钮：键盘与读屏用户能立刻操作
  nextTick(() => lightboxCloseRef.value?.focus())
}

function closeLightbox() {
  lightboxOpen.value = false
  // 关闭后轮播停留在最后查看的那张，浏览位置不丢
  currentIndex.value = lightboxIndex.value
  unlockBodyScroll()
  if (lastFocused && typeof lastFocused.focus === 'function') {
    lastFocused.focus()
  }
  lastFocused = null
}

function lightboxPrev() {
  if (images.value.length < 2) return
  lightboxIndex.value = (lightboxIndex.value - 1 + images.value.length) % images.value.length
}

function lightboxNext() {
  if (images.value.length < 2) return
  lightboxIndex.value = (lightboxIndex.value + 1) % images.value.length
}

function onGlobalKeydown(e) {
  if (!lightboxOpen.value) return
  if (e.key === 'Escape') {
    e.preventDefault()
    closeLightbox()
  } else if (e.key === 'ArrowLeft') {
    e.preventDefault()
    lightboxPrev()
  } else if (e.key === 'ArrowRight') {
    e.preventDefault()
    lightboxNext()
  }
}

// 遮罩打开时锁住页面滚动，关闭后恢复（记录原值，避免覆盖其他地方的设置）
let savedOverflow = ''
function lockBodyScroll() {
  savedOverflow = document.body.style.overflow
  document.body.style.overflow = 'hidden'
}

function unlockBodyScroll() {
  document.body.style.overflow = savedOverflow || ''
}

function prevSlide() {
  currentIndex.value = (currentIndex.value - 1 + images.value.length) % images.value.length
}

function nextSlide() {
  currentIndex.value = (currentIndex.value + 1) % images.value.length
}

function openLogin() {
  // 第一阶段占位：跳转首页并提示登录
  router.push('/?action=login')
}

async function submitComment(parentId = null, content = null) {
  const text = content || commentContent.value
  if (!text.trim()) return

  postingComment.value = true
  const res = await postComment(artwork.value.id, text.trim(), parentId)
  postingComment.value = false

  if (res.ok) {
    if (!parentId) commentContent.value = ''
    await loadComments()
  } else {
    toast.error(res.msg || '评论失败')
  }
}

async function deleteComment(commentId) {
  if (!confirm('确定要删除这条评论吗？')) return
  const res = await apiDeleteComment(commentId)
  if (res.ok) {
    await loadComments()
  } else {
    toast.error(res.msg || '删除失败')
  }
}

/* ===== 点赞 / 收藏 ===== */
async function toggleLike() {
  if (!isLoggedIn.value) {
    openLogin()
    return
  }
  interacting.value = true
  try {
    const action = artwork.value.liked ? 'unlike' : 'like'
    const res = await socialApi.toggle(action, 'artwork', artwork.value.id)
    if (res.ok) {
      artwork.value.liked = !!res.liked
      artwork.value.like_count = res.like_count ?? artwork.value.like_count
    } else {
      toast.error(res.msg || res.message || '操作失败')
    }
  } finally {
    interacting.value = false
  }
}

async function toggleFavorite() {
  if (!isLoggedIn.value) {
    openLogin()
    return
  }
  interacting.value = true
  try {
    const action = artwork.value.favorited ? 'unfavorite' : 'favorite'
    const res = await socialApi.toggle(action, 'artwork', artwork.value.id)
    if (res.ok) {
      artwork.value.favorited = !!res.favorited
      artwork.value.favorite_count = res.favorite_count ?? artwork.value.favorite_count
    } else {
      toast.error(res.msg || res.message || '操作失败')
    }
  } finally {
    interacting.value = false
  }
}
</script>

<style scoped>
.detail-skeleton { max-width: 900px; margin: 0 auto; padding: 1rem; }
.sk-shimmer {
  border-radius: var(--radius, 8px);
  background: linear-gradient(90deg, var(--surface,#eee) 25%, var(--line,#e4e4e7) 37%, var(--surface,#eee) 63%);
  background-size: 400% 100%;
  animation: detail-sk 1.4s ease infinite;
}
.sk-hero { aspect-ratio: 16/9; width: 100%; margin-bottom: 1rem; }
.sk-tag { width: 22%; height: 0.8rem; margin-bottom: 0.75rem; }
.sk-h1 { width: 70%; height: 1.6rem; margin-bottom: 0.75rem; }
.sk-line { width: 100%; height: 0.8rem; margin-bottom: 0.5rem; }
.sk-line.short { width: 50%; }
@keyframes detail-sk { 0%{background-position:100% 50%;} 100%{background-position:0 50%;} }
@media (prefers-reduced-motion: reduce) { .sk-shimmer { animation: none; } }

.loading-state,
.error-state {
  text-align: center;
  padding: 4rem 1rem;
  color: var(--text-dim);
}

.back-link {
  display: inline-block;
  margin-top: 1rem;
  padding: 0.5rem 1.25rem;
  border: 1px solid var(--accent);
  border-radius: 6px;
  color: var(--accent);
}

.artwork-nav {
  font-size: 0.85rem;
  color: var(--text-dim);
  margin-bottom: 1.5rem;
}

.artwork-nav a {
  color: var(--accent);
}

.artwork-nav span {
  margin: 0 0.4rem;
}

.carousel {
  position: relative;
  border-radius: var(--radius);
  overflow: hidden;
  background: var(--surface);
  aspect-ratio: 16 / 9;
  margin-bottom: 1.5rem;
}

.carousel img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  opacity: 0;
  transition: opacity 0.5s;
  /* 可点击放大：给出明确的指针语义 */
  cursor: zoom-in;
}

.carousel img.active {
  opacity: 1;
  /* 只有可见的那张参与交互，避免叠在下面的图抢走点击 */
  pointer-events: auto;
}

.carousel img:not(.active) {
  pointer-events: none;
}

.carousel img:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: -4px;
}

/* 放大提示：默认轻描淡写，悬停时才实心，不打扰看图 */
.carousel-zoom {
  position: absolute;
  top: 0.75rem;
  right: 0.75rem;
  z-index: 3;
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.3rem 0.65rem;
  border: 1px solid rgba(255, 255, 255, 0.28);
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.45);
  color: #fff;
  font-size: 0.78rem;
  font-family: inherit;
  line-height: 1.5;
  cursor: pointer;
  backdrop-filter: blur(4px);
  transition:
    background-color var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft);
}

@media (hover: hover) {
  .carousel-zoom:hover {
    background: rgba(0, 0, 0, 0.7);
    border-color: rgba(255, 255, 255, 0.5);
  }
}

/* ---------- 放大查看遮罩 ---------- */
.lightbox {
  position: fixed;
  inset: 0;
  z-index: 2000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 4vh 4vw 11vh;
  background: rgba(0, 0, 0, 0.9);
  cursor: zoom-out;
}

.lightbox__img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
  border-radius: 4px;
  /* 遮罩本身可点关闭，图片自身不拦截 */
  cursor: default;
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
}

.lightbox__close {
  position: fixed;
  top: 1.5rem;
  right: 1.5rem;
  width: 40px;
  height: 40px;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 1px solid rgba(255, 255, 255, 0.25);
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.08);
  color: #fff;
  font-size: 1rem;
  line-height: 1;
  cursor: pointer;
  transition:
    background-color var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft);
}

.lightbox__nav {
  position: fixed;
  top: 50%;
  transform: translateY(-50%);
  width: 48px;
  height: 48px;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 1px solid rgba(255, 255, 255, 0.25);
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.08);
  color: #fff;
  font-size: 1.1rem;
  cursor: pointer;
  transition:
    background-color var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft);
}

.lightbox__nav--prev { left: 1.5rem; }
.lightbox__nav--next { right: 1.5rem; }

@media (hover: hover) {
  .lightbox__close:hover,
  .lightbox__nav:hover {
    background-color: rgba(255, 255, 255, 0.2);
    border-color: rgba(255, 255, 255, 0.55);
  }
}

.lightbox__count {
  position: fixed;
  top: 1.75rem;
  left: 50%;
  transform: translateX(-50%);
  color: rgba(255, 255, 255, 0.85);
  font-size: 0.85rem;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.04em;
}

/* 底部缩略图条：多图时快速跳转 */
.lightbox__thumbs {
  position: fixed;
  left: 50%;
  bottom: 1.25rem;
  transform: translateX(-50%);
  display: flex;
  gap: 0.5rem;
  max-width: 92vw;
  padding: 0.4rem;
  overflow-x: auto;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.06);
}

.lightbox__thumb {
  flex: 0 0 auto;
  width: 64px;
  height: 44px;
  padding: 0;
  border: 1px solid transparent;
  border-radius: 6px;
  overflow: hidden;
  background: none;
  cursor: pointer;
  opacity: 0.55;
  transition:
    opacity var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft);
}

.lightbox__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.lightbox__thumb.active {
  opacity: 1;
  border-color: var(--accent);
}

@media (hover: hover) {
  .lightbox__thumb:hover { opacity: 1; }
}

/* 进出场：轻微缩放 + 淡入，和站内其他浮层一致 */
.lightbox-enter-active,
.lightbox-leave-active {
  transition: opacity var(--dur-base) var(--ease-soft);
}

.lightbox-enter-from,
.lightbox-leave-to {
  opacity: 0;
}

.lightbox-enter-active .lightbox__img {
  transition: transform var(--dur-base) var(--ease-soft);
}

.lightbox-enter-from .lightbox__img {
  transform: scale(0.97);
}

/* 窄屏：把导航按钮收进两侧，缩略图条缩小 */
@media (max-width: 720px) {
  .lightbox {
    padding: 3vh 2vw 13vh;
  }

  .lightbox__nav {
    width: 40px;
    height: 40px;
  }

  .lightbox__nav--prev { left: 0.5rem; }
  .lightbox__nav--next { right: 0.5rem; }

  .lightbox__close {
    top: 0.75rem;
    right: 0.75rem;
    width: 36px;
    height: 36px;
  }

  .lightbox__thumb {
    width: 52px;
    height: 36px;
  }
}

/* 尊重系统「减少动态效果」偏好 */
@media (prefers-reduced-motion: reduce) {
  .lightbox-enter-active,
  .lightbox-leave-active,
  .lightbox-enter-active .lightbox__img {
    transition: none;
  }
}

.carousel-btn {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  background: rgba(0, 0, 0, 0.4);
  color: #fff;
  border: none;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  cursor: pointer;
  font-size: 1.2rem;
  display: flex;
  align-items: center;
  justify-content: center;
}

.carousel-btn.prev {
  left: 1rem;
}

.carousel-btn.next {
  right: 1rem;
}

.carousel-dots {
  position: absolute;
  bottom: 1rem;
  left: 50%;
  transform: translateX(-50%);
  display: flex;
  gap: 0.5rem;
}

.carousel-dots button {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  border: none;
  background: rgba(255, 255, 255, 0.5);
  cursor: pointer;
}

.carousel-dots button.active {
  background: var(--bg);
}

.artwork-info {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.5rem;
  margin-bottom: 1.5rem;
}

.tag {
  display: inline-block;
  font-size: 0.75rem;
  color: var(--accent);
  border: 1px solid var(--accent-glow);
  padding: 0.2rem 0.5rem;
  border-radius: 4px;
  margin-bottom: 0.75rem;
}

.artwork-info h1 {
  font-size: 1.8rem;
  margin-bottom: 0.75rem;
}

.desc {
  color: var(--text-dim);
  margin-bottom: 1rem;
}

.detail-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 1rem;
}

/* 作者入口 */
.author-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.4rem 0.9rem 0.4rem 0.45rem;
  margin-bottom: 0.9rem;
  border-radius: 999px;
  background: var(--bg);
  border: 1px solid color-mix(in srgb, var(--accent) 28%, var(--border));
  color: var(--text);
  text-decoration: none;
  transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
  max-width: 100%;
}

.author-chip:hover {
  border-color: var(--accent);
  box-shadow: 0 4px 14px -6px var(--accent-glow);
}

.author-avatar {
  width: 26px;
  height: 26px;
  border-radius: 50%;
  overflow: hidden;
  flex-shrink: 0;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.78rem;
  font-weight: 800;
}

.author-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.author-name {
  font-size: 0.88rem;
  font-weight: 700;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.author-username {
  font-size: 0.75rem;
  color: var(--text-dim);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.author-arrow {
  color: var(--text-dim);
  font-size: 1rem;
  line-height: 1;
}

/* 点赞/收藏/下载操作区 */
.artwork-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.6rem;
  align-items: center;
}

.act-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.5rem 1rem;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--bg);
  color: var(--text);
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.2s, background-color 0.2s, color 0.2s, transform 0.15s;
  font-family: inherit;
}

.act-btn:hover:not(:disabled) {
  border-color: var(--accent);
  transform: translateY(-1px);
}

.act-btn.active {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  color: var(--accent);
}

.act-btn:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.act-icon {
  font-size: 1rem;
  line-height: 1;
}

.detail-tag {
  font-size: 0.8rem;
  color: var(--accent);
  background: var(--accent-glow);
  padding: 2px 10px;
  border-radius: 999px;
}

.content {
  line-height: 1.8;
  margin-bottom: 1rem;
}

.btn-download {
  display: inline-block;
  padding: 0.6rem 1.25rem;
  border-radius: 6px;
  background: var(--accent);
  color: var(--accent-ink);
  text-decoration: none;
}

.login-gate {
  background: var(--surface);
  border: 1px dashed var(--border);
  border-radius: var(--radius);
  padding: 2rem;
  text-align: center;
  color: var(--text-dim);
  margin-bottom: 1.5rem;
}

.btn-login-gate {
  margin-top: 1rem;
  padding: 0.5rem 1.5rem;
  border: none;
  border-radius: 6px;
  background: var(--accent);
  color: var(--accent-ink);
  cursor: pointer;
}

.comments-section {
  margin-top: 2rem;
}

.comments-section h2 {
  font-size: 1.3rem;
  margin-bottom: 1rem;
}

.comment-form textarea {
  width: 100%;
  padding: 0.75rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--bg);
  color: var(--text);
  font-family: inherit;
  resize: vertical;
  min-height: 80px;
  margin-bottom: 0.5rem;
}

.comment-actions {
  display: flex;
  justify-content: flex-end;
}

.btn-submit {
  padding: 0.5rem 1.25rem;
  border: none;
  border-radius: 6px;
  background: var(--accent);
  color: var(--accent-ink);
  cursor: pointer;
}

.btn-submit:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.comments-loading,
.no-comments {
  text-align: center;
  color: var(--text-dim);
  padding: 2rem 0;
}

@media (max-width: 768px) {
  .artwork-nav {
    font-size: 0.78rem;
    margin-bottom: 1rem;
  }

  .carousel {
    aspect-ratio: 4 / 3;
    border-radius: 10px;
    margin-bottom: 1rem;
  }

  .carousel-btn {
    width: 34px;
    height: 34px;
    font-size: 1rem;
  }

  .carousel-btn.prev {
    left: 0.5rem;
  }

  .carousel-btn.next {
    right: 0.5rem;
  }

  .carousel-dots {
    bottom: 0.6rem;
    gap: 0.35rem;
  }

  .carousel-dots button {
    width: 8px;
    height: 8px;
  }

  .artwork-info {
    padding: 1rem;
    border-radius: 10px;
    margin-bottom: 1rem;
  }

  .artwork-info h1 {
    font-size: 1.35rem;
    margin-bottom: 0.5rem;
  }

  .tag {
    font-size: 0.7rem;
    padding: 0.15rem 0.45rem;
    margin-bottom: 0.5rem;
  }

  .author-chip {
    padding: 0.35rem 0.7rem 0.35rem 0.35rem;
    margin-bottom: 0.7rem;
    gap: 0.4rem;
  }

  .author-avatar {
    width: 24px;
    height: 24px;
    font-size: 0.72rem;
  }

  .author-name {
    font-size: 0.82rem;
  }

  .author-username {
    font-size: 0.7rem;
  }

  .desc {
    font-size: 0.88rem;
    margin-bottom: 0.75rem;
  }

  .content {
    font-size: 0.88rem;
    line-height: 1.7;
  }

  .detail-tags {
    gap: 6px;
    margin-bottom: 0.75rem;
  }

  .detail-tag {
    font-size: 0.75rem;
    padding: 2px 8px;
  }

  .artwork-actions {
    gap: 0.5rem;
  }

  .act-btn {
    flex: 1 1 auto;
    justify-content: center;
    padding: 0.5rem 0.8rem;
    font-size: 0.85rem;
  }

  .btn-download {
    flex: 1 1 100%;
    text-align: center;
    padding: 0.55rem 1rem;
    font-size: 0.85rem;
  }

  .login-gate {
    padding: 1.5rem 1rem;
    margin-bottom: 1rem;
  }

  .comments-section {
    margin-top: 1.5rem;
  }

  .comments-section h2 {
    font-size: 1.1rem;
    margin-bottom: 0.75rem;
  }

  .comment-form textarea {
    padding: 0.6rem;
    min-height: 72px;
  }

  .btn-submit {
    width: 100%;
    padding: 0.6rem 1rem;
  }
}

@media (max-width: 480px) {
  .artwork-nav {
    font-size: 0.72rem;
    flex-wrap: wrap;
    row-gap: 0.15rem;
    line-height: 1.5;
  }

  .artwork-nav > span:last-child {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .artwork-info {
    padding: 0.85rem;
  }

  .artwork-info h1 {
    font-size: 1.2rem;
  }

  .author-name,
  .author-username {
    max-width: 120px;
  }

  .desc {
    font-size: 0.84rem;
  }

  .content {
    font-size: 0.84rem;
  }

  .artwork-actions {
    gap: 0.4rem;
  }

  .act-btn {
    font-size: 0.8rem;
    padding: 0.45rem 0.6rem;
  }

  .btn-download {
    padding: 0.5rem 0.8rem;
    font-size: 0.82rem;
  }

  .comments-section h2 {
    font-size: 1rem;
  }

  .fab-upload {
    left: 10px;
    bottom: 16px;
  }

  .fab-plus {
    width: 48px;
    height: 48px;
    font-size: 1.7rem;
  }

  .fab-label {
    font-size: 0.64rem;
  }
}

/* 悬浮投稿入口（左侧，避免与 AI 助手右下悬浮重叠） */
.fab-upload {
  position: fixed;
  left: 22px;
  bottom: 22px;
  z-index: 60;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3px;
  text-decoration: none;
  color: var(--accent-ink, #fff);
  opacity: 0;
  transform: translateY(8px);
  animation: fabIn 0.5s var(--ease-soft, ease-out) 0.25s forwards;
}

.fab-plus {
  width: 54px;
  height: 54px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2rem;
  line-height: 1;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 10px 24px -8px var(--accent-glow, rgba(0, 0, 0, 0.35));
  transition: transform var(--dur-slow, 0.3s) var(--ease-spring, ease);
}

.fab-label {
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--text-dim);
  text-shadow: 0 0 6px var(--bg, #fff);
}

@media (hover: hover) {
  .fab-upload:hover .fab-plus {
    transform: scale(1.08) rotate(90deg);
  }
}

@keyframes fabIn {
  to { opacity: 1; transform: translateY(0); }
}

@media (max-width: 768px) {
  .fab-upload {
    left: 14px;
    bottom: 14px;
  }

  .fab-plus {
    width: 48px;
    height: 48px;
    font-size: 1.7rem;
  }
}
</style>
