<template>
  <div class="home-page">
    <section class="hero">
    <img src="/images/logo3D.png" alt="陆筒工作室" class="hero-logo" width="120" height="120" />
    <h1 class="decode-title" aria-label="陆筒工作室">
      <span
        v-for="(ch, i) in titleChars"
        :key="i"
        class="decode-char"
        :class="{ hl: i >= TITLE_HL_FROM }"
      >{{ ch }}</span>
    </h1>
    <p class="hero-en">Luto Studio</p>
    <p class="subtitle">
      一处收纳设计、网页实验与零碎灵感的数字自留地。<br />
      接纳半成品，缓慢创作，永久在建。
    </p>
    <p class="hero-tagline">
      筒间一隅，收容所有未完成。<br />
      <span>A corner to house all the unfinished.</span>
    </p>
    <div class="hero-actions">
      <router-link to="/gallery" class="btn-primary" v-magnet="{ max: 9 }" data-mnt-key="gallery-page">浏览作品集</router-link>
      <router-link to="/extras" class="btn-secondary" v-magnet="{ max: 9 }" data-mnt-key="extras">看看小页面</router-link>
    </div>
  </section>

  <!-- 轮播 Banner（A-04）：位于作品集上方 -->
  <BannerCarousel />

  <!-- 作品集预览（入口常驻；关闭时点击弹维护提示） -->
  <section id="gallery" ref="galleryRef" class="section">
    <h2 class="section-title">作品集</h2>
    <div v-if="galleryLoading" class="section-loading">加载中...</div>
    <div v-else class="gallery-grid">
      <router-link
        v-for="(work, i) in previewArtworks"
        :key="work.id"
        :to="`/artwork/${work.id}`"
        class="gallery-card"
        data-mnt-key="artwork"
        data-reveal
      >
        <div class="card-image">
          <img v-if="firstImage(work)" :src="firstImage(work)" :alt="work.title" loading="lazy" />
          <span v-else class="card-icon">{{ icons[i % icons.length] }}</span>
        </div>
        <div class="card-body">
          <span class="card-tag">{{ work.category }}</span>
          <h3>{{ work.title }}</h3>
          <p>{{ work.description }}</p>
        </div>
      </router-link>
      <router-link to="/gallery" class="gallery-card gallery-more-card fx-card card-hover-lift" data-mnt-key="gallery-page" data-reveal>
        <div class="page-icon">📂</div>
        <h4>查看更多作品</h4>
        <p>浏览全部作品 →</p>
      </router-link>
    </div>
  </section>

  <!-- 小页面（入口常驻；关闭时点击弹维护提示） -->
  <section id="pages" ref="pagesRef" class="section">
    <h2 class="section-title">小小众小页面</h2>
    <div class="pages-grid">
      <router-link to="/extras/fortune" class="page-card fx-card card-hover-lift" data-mnt-key="fortune" data-reveal>
        <div class="page-icon">🀄</div>
        <h3>每日一筒</h3>
        <p>抽一张今日麻将签</p>
      </router-link>
      <router-link to="/extras/luck-meter" class="page-card fx-card card-hover-lift" data-mnt-key="spicy-meter" data-reveal>
        <div class="page-icon">🌶️</div>
        <h3>牌运测试</h3>
        <p>测测你的今日牌运</p>
      </router-link>
      <router-link to="/extras/confession" class="page-card fx-card card-hover-lift" data-mnt-key="confession" data-reveal>
        <div class="page-icon">💌</div>
        <h3>告白墙</h3>
        <p>匿名说点什么</p>
      </router-link>
      <router-link to="/games" class="page-card fx-card card-hover-lift" data-mnt-key="games" data-reveal>
        <div class="page-icon">🎮</div>
        <h3>小游戏合集</h3>
        <p>精选 H5 小游戏随心玩</p>
      </router-link>
      <router-link to="/contact" class="page-card fx-card card-hover-lift" data-mnt-key="contact" data-reveal>
        <div class="page-icon">📧</div>
        <h3>联系我们</h3>
        <p>有问题？发邮件吧</p>
      </router-link>
      <router-link to="/extras" class="page-card more-card fx-card card-hover-lift" data-mnt-key="extras" data-reveal>
        <div class="page-icon">🔍</div>
        <h3>查看更多小页面</h3>
        <p>发掘更多有趣工具 →</p>
      </router-link>
    </div>
  </section>
  </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useArtworkApi } from '@/api/artworks.js'
import { useScrollRevealGroup } from '@/composables/useScrollReveal.js'
import { useMaintenance } from '@/composables/useMaintenance.js'
import BannerCarousel from '@/components/BannerCarousel.vue'

const { getArtworks } = useArtworkApi()

/* ---------------- 维护管理联动（作品集 / 小页面开关） ---------------- */
const mnt = useMaintenance()
mnt.load()

/* ---------------- F-04 首页标题解码动画 ---------------- */
const TITLE_FINAL = [...'陆筒工作室']
const TITLE_HL_FROM = 2 // 「工作室」三个字用强调色
const DECODE_KEY = 'home-title-decoded' // 本次会话仅播放一次
// 乱码候选：取与「陆筒工作室」近形的部件/同部首字，观感统一不廉价
const GLITCH_POOL = ['陆', '筒', '山', '水', '月', '日', '田', '由', '甲', '口', '井', '厂', '广', '人', '入', '八', '十', '艹', '宀', '二', '三', '工', '士', '王', '〇']
const DELAY_STEP = 140   // 每字依次开始解码的间隔（ms），形成从左到右归位
const SCRAMBLE_MS = 360  // 每个字的乱码跳动时长（ms）

const titleChars = ref([...TITLE_FINAL])
let decodeRaf = 0

function randomGlitch() {
  return GLITCH_POOL[(Math.random() * GLITCH_POOL.length) | 0]
}

function playTitleDecode() {
  // 尊重系统减少动效偏好
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (reduceMotion || sessionStorage.getItem(DECODE_KEY)) return
  sessionStorage.setItem(DECODE_KEY, '1')

  // 首帧绘制前先把整行置乱，确保用户看到的第一眼就是「解码中」
  titleChars.value = titleChars.value.map(() => randomGlitch())
  const start = performance.now()

  const tick = (now) => {
    const elapsed = now - start
    let settledAll = true
    const next = [...TITLE_FINAL]
    for (let i = 0; i < TITLE_FINAL.length; i++) {
      const local = elapsed - i * DELAY_STEP
      if (local < 0) {
        next[i] = randomGlitch() // 尚未轮到：保持乱码
        settledAll = false
      } else if (local < SCRAMBLE_MS) {
        // 解码中：正确字出现的概率随时间提高
        next[i] = Math.random() < local / SCRAMBLE_MS + 0.25 ? TITLE_FINAL[i] : randomGlitch()
        settledAll = false
      }
    }
    titleChars.value = next
    if (!settledAll && decodeRaf) {
      decodeRaf = requestAnimationFrame(tick)
    } else {
      titleChars.value = [...TITLE_FINAL]
      decodeRaf = 0
    }
  }
  decodeRaf = requestAnimationFrame(tick)
}

const previewArtworks = ref([])
const galleryLoading = ref(false)
const icons = ['🎨', '📷', '✏️', '🖌️', '📐', '🖊️']

const galleryRef = ref(null)
const pagesRef = ref(null)

onMounted(() => {
  playTitleDecode()
  loadPreview()
})

onBeforeUnmount(() => {
  if (decodeRaf) cancelAnimationFrame(decodeRaf)
  decodeRaf = 0
})

async function loadPreview() {
  galleryLoading.value = true
  const res = await getArtworks()
  galleryLoading.value = false
  if (res.ok && res.artworks) {
    // 首页仅展示前 5 个，其余引导到画廊页
    previewArtworks.value = res.artworks.slice(0, 5)
  }
}

function firstImage(work) {
  if (work.images && work.images.length > 0) {
    return work.images[0].image_url
  }
  return work.image_url || ''
}

// 双向滚动显现：卡片进入视口渐入、离开视口渐出
useScrollRevealGroup(galleryRef, { selector: '.gallery-card', once: false })
useScrollRevealGroup(pagesRef, { selector: '.page-card', once: false })
</script>

<style scoped>
.hero {
  text-align: center;
  padding: 2rem 1rem 3rem;
}

.hero-logo {
  display: block;
  width: 120px;
  height: 120px;
  border-radius: 16px;
  object-fit: cover;
  margin: 0 auto 1.5rem;
  animation: hero-float 6s ease-in-out infinite;
  will-change: transform;
}

@keyframes hero-float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-8px); }
}

.hero h1 {
  font-size: 2.8rem;
  font-weight: 700;
  margin-bottom: 0.25rem;
}

.hero h1 .decode-char {
  display: inline-block;
}

.hero h1 .decode-char.hl {
  color: var(--accent);
}

.hero-en {
  font-size: 1.1rem;
  color: var(--text-dim);
  letter-spacing: 2px;
  margin-bottom: 1.25rem;
}

.subtitle {
  color: var(--text-dim);
  line-height: 1.8;
  margin-bottom: 1rem;
}

.hero-tagline {
  font-size: 1.1rem;
  margin-bottom: 2rem;
}

.hero-tagline span {
  color: var(--text-dim);
  font-size: 0.9rem;
}

.hero-actions {
  display: flex;
  gap: 1rem;
  justify-content: center;
  flex-wrap: wrap;
}

.btn-primary,
.btn-secondary {
  display: inline-block;
  padding: 0.75rem 1.75rem;
  border-radius: 8px;
  text-decoration: none;
  font-weight: 600;
  transition:
    transform var(--dur-slow) var(--ease-spring),
    box-shadow var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft),
    background-color var(--dur-base) var(--ease-soft),
    color var(--dur-base) var(--ease-soft);
  will-change: transform;
}

.btn-primary {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
}

.btn-primary:hover {
  box-shadow: 0 10px 26px -6px var(--accent-glow);
  transform: translateY(-2px);
}

.btn-primary:active {
  transform: translateY(0) scale(0.97);
}

.btn-secondary {
  border: 1px solid var(--border);
  color: var(--text);
}

.btn-secondary:hover {
  border-color: var(--accent);
  color: var(--accent);
  transform: translateY(-2px);
  box-shadow: 0 8px 22px -10px var(--accent-glow);
}

.btn-secondary:active {
  transform: translateY(0) scale(0.97);
}

.section {
  padding: 2rem 0;
  border-top: 1px solid var(--border);
}

.section-loading {
  text-align: center;
  color: var(--text-dim);
  padding: 2rem 0;
}

.gallery-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 1.5rem;
}

.gallery-card {
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: var(--radius);
  overflow: hidden;
  text-decoration: none;
  color: inherit;
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
}

.gallery-card:hover {
  box-shadow: 0 12px 34px -12px var(--accent-glow), var(--shadow);
  background: color-mix(in srgb, var(--surface) 74%, transparent);
  border-color: color-mix(in srgb, var(--accent) 32%, var(--border));
}

.gallery-more-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  border-style: dashed;
  min-height: 200px;
}

.gallery-more-card .page-icon {
  font-size: 2.5rem;
  margin-bottom: 0.5rem;
}

.gallery-more-card h4 {
  color: var(--text);
  margin-bottom: 0.25rem;
}

.gallery-more-card p {
  color: var(--text-dim);
  font-size: 0.85rem;
}

.card-image {
  aspect-ratio: 4 / 3;
  background: color-mix(in srgb, var(--bg) 55%, transparent);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.card-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform var(--dur-slow) var(--ease-soft);
}

@media (hover: hover) {
  .gallery-card:hover .card-image img {
    transform: scale(1.05);
  }
}

.card-icon {
  font-size: 3rem;
}

.card-body {
  padding: 1rem;
}

.card-tag {
  display: inline-block;
  font-size: 0.75rem;
  color: var(--accent);
  border: 1px solid var(--accent-glow);
  padding: 0.2rem 0.5rem;
  border-radius: 4px;
  margin-bottom: 0.5rem;
}

.card-body h3 {
  font-size: 1.05rem;
  margin-bottom: 0.5rem;
}

.card-body p {
  font-size: 0.85rem;
  color: var(--text-dim);
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.pages-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 1.25rem;
}

.page-card {
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: var(--radius);
  padding: 1.5rem;
  text-align: center;
  text-decoration: none;
  color: inherit;
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
}

.page-card:hover {
  box-shadow: 0 12px 34px -12px var(--accent-glow), var(--shadow);
  background: color-mix(in srgb, var(--surface) 74%, transparent);
  border-color: color-mix(in srgb, var(--accent) 32%, var(--border));
}

/* 图标悬停轻微上浮 + 放大（配合卡片回弹） */
.page-icon {
  display: inline-block;
  font-size: 2.5rem;
  margin-bottom: 0.75rem;
  transition: transform var(--dur-slow) var(--ease-spring);
}

@media (hover: hover) {
  .page-card:hover .page-icon {
    transform: translateY(-3px) scale(1.08);
  }
}

.page-card h3 {
  font-size: 1.05rem;
  margin-bottom: 0.4rem;
}

.page-card p {
  font-size: 0.85rem;
  color: var(--text-dim);
}

@media (max-width: 768px) {
  .hero {
    padding: 0.9rem 0.25rem 1.25rem;
  }

  .hero-logo {
    width: 68px;
    height: 68px;
    border-radius: 14px;
    margin-bottom: 0.85rem;
  }

  .hero h1 {
    font-size: 1.65rem;
  }

  .hero-en {
    font-size: 0.88rem;
    letter-spacing: 1px;
    margin-bottom: 0.75rem;
  }

  .subtitle {
    font-size: 0.85rem;
    line-height: 1.7;
    margin-bottom: 0.7rem;
  }

  .hero-tagline {
    font-size: 0.85rem;
    margin-bottom: 1.1rem;
  }

  .hero-actions {
    flex-direction: row;
    gap: 0.6rem;
  }

  .btn-primary,
  .btn-secondary {
    flex: 1 1 0;
    min-width: 0;
    width: auto;
    max-width: none;
    padding: 0.72rem 0.5rem;
    font-size: 0.92rem;
    border-radius: 10px;
  }

  .section {
    padding: 1.25rem 0;
  }

  /* 与桌面同列数：作品 3 列 / 小页面 3 列，卡片等比缩小为高密度小卡 */
  .gallery-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }

  .pages-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }

  .gallery-card {
    border-radius: 10px;
  }

  .card-image {
    aspect-ratio: 4 / 3;
    border-radius: 8px;
  }

  .card-icon {
    font-size: 1.8rem;
  }

  .card-body {
    padding: 0.45rem 0.35rem 0.3rem;
  }

  .card-tag {
    font-size: 0.6rem;
    padding: 0.1rem 0.35rem;
    border-radius: 3px;
    margin-bottom: 0.3rem;
    letter-spacing: 0.02em;
  }

  .card-body h3 {
    font-size: 0.72rem;
    line-height: 1.45;
    margin-bottom: 0;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 2.1em;
    word-break: break-word;
  }

  .card-body p {
    display: none;
  }

  .gallery-more-card {
    min-height: 0;
    border-radius: 10px;
  }

  .gallery-more-card .page-icon {
    font-size: 1.8rem;
    margin-bottom: 0.3rem;
  }

  .gallery-more-card h4 {
    font-size: 0.78rem;
    padding-inline: 0.2rem;
    text-align: center;
  }

  .gallery-more-card p {
    font-size: 0.68rem;
    text-align: center;
  }

  .page-card {
    padding: 0.6rem 0.3rem 0.5rem;
    border-radius: 10px;
  }

  .page-icon {
    font-size: 1.7rem;
    margin-bottom: 0.4rem;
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
    font-size: 0.62rem;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    color: var(--text-dim);
  }
}
</style>
