<template>
  <div v-if="banners.length > 1" class="banner-carousel">
    <div
      class="carousel-viewport"
      :style="viewportStyle(banners[Math.max(idx, 0)])"
    >
      <a
        v-for="(b, i) in banners"
        :key="b.id"
        class="banner-slide"
        :class="{ active: i === idx }"
        :href="linkOf(b)"
        :target="b.type === 'external' ? '_blank' : undefined"
        :rel="b.type === 'external' ? 'noopener' : undefined"
        @mouseenter="pause"
        @mouseleave="play"
      >
        <img
          :src="b.image"
          :alt="b.title || '轮播图'"
          loading="lazy"
          :style="imageStyle(b)"
        />
        <div v-if="b.title || b.subtitle" class="banner-caption">
          <div v-if="b.title" class="banner-title">{{ b.title }}</div>
          <div v-if="b.subtitle" class="banner-subtitle">{{ b.subtitle }}</div>
        </div>
      </a>
    </div>
    <div class="banner-dots">
      <button
        v-for="(b, i) in banners"
        :key="'d' + b.id"
        :class="{ active: i === idx }"
        :aria-label="`第 ${i + 1} 张`"
        @click="goTo(i)"
      ></button>
    </div>
  </div>
  <div v-else-if="banners.length === 1" class="banner-carousel">
    <a
      class="banner-slide single"
      :style="viewportStyle(banners[0])"
      :href="linkOf(banners[0])"
      :target="banners[0].type === 'external' ? '_blank' : undefined"
      :rel="banners[0].type === 'external' ? 'noopener' : undefined"
    >
      <img
        :src="banners[0].image"
        :alt="banners[0].title || '轮播图'"
        loading="lazy"
        :style="imageStyle(banners[0])"
      />
      <div v-if="banners[0].title || banners[0].subtitle" class="banner-caption">
        <div v-if="banners[0].title" class="banner-title">{{ banners[0].title }}</div>
        <div v-if="banners[0].subtitle" class="banner-subtitle">{{ banners[0].subtitle }}</div>
      </div>
    </a>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useSiteApi } from '@/api/site.js'

const { getBanners } = useSiteApi()
const banners = ref([])
const idx = ref(0)
let timer = null

// 比例字符串（16/9）→ aspect-ratio 值；auto 则不给固定比例（高度随图）
const DEFAULT_RATIO = '16/9'

function ratioValue(ratio) {
  const r = ratio || ''
  if (!r || r === 'auto') return ''
  const m = /^\s*([\d.]+)\s*\/\s*([\d.]+)\s*$/.exec(r)
  if (!m) return ''
  const a = parseFloat(m[1])
  const b = parseFloat(m[2])
  if (!a || !b) return ''
  return `${a} / ${b}`
}

function viewportStyle(b) {
  if (!b) return {}
  const rv = ratioValue(b.ratio || DEFAULT_RATIO)
  return rv ? { aspectRatio: rv } : {}
}

function imageStyle(b) {
  // 展示方式映射到 object-fit；auto 比例时图片高度自适应，cover 兜底
  const fitMap = { cover: 'cover', contain: 'contain', fill: 'fill' }
  return { objectFit: fitMap[b.fit] || 'cover' }
}

function linkOf(b) {
  if (!b.path && !b.url) return undefined
  return b.type === 'external' ? b.url : b.path
}

function goTo(i) {
  idx.value = i
}

function pause() {
  if (timer) clearInterval(timer)
  timer = null
}

function play() {
  pause()
  if (banners.value.length <= 1) return
  timer = setInterval(() => {
    idx.value = (idx.value + 1) % banners.value.length
  }, 4500)
}

async function load() {
  try {
    const res = await getBanners()
    if (res.success && Array.isArray(res.data?.banners)) {
      banners.value = res.data.banners
      if (banners.value.length > 1) play()
    }
  } catch (e) {
    // 加载失败不展示轮播
  }
}

onMounted(load)
onUnmounted(pause)
</script>

<style scoped>
.banner-carousel {
  position: relative;
  margin: 0.5rem auto 2rem;
  max-width: 960px;
  border-radius: var(--radius, 16px);
  overflow: hidden;
  box-shadow: var(--shadow);
  background: var(--surface);
}

.carousel-viewport {
  position: relative;
  /* 默认比例（无配置/旧数据时）；有 style 内联覆盖时以行内为准 */
  aspect-ratio: 16 / 9;
}

.banner-slide {
  position: absolute;
  inset: 0;
  opacity: 0;
  transition: opacity 0.6s ease;
  display: block;
  text-decoration: none;
}

.banner-slide.active {
  opacity: 1;
  z-index: 1;
}

.banner-slide.single {
  position: relative;
  opacity: 1;
  /* 同样可被行内 aspect-ratio 覆盖 */
}

.banner-slide img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.banner-caption {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  padding: 2.5rem 1.5rem 1.25rem;
  background: linear-gradient(transparent, rgba(0, 0, 0, 0.55));
  color: #fff;
  text-align: center;
}

.banner-title {
  font-size: 1.4rem;
  font-weight: 700;
  text-shadow: 0 1px 8px rgba(0, 0, 0, 0.4);
}

.banner-subtitle {
  font-size: 0.9rem;
  margin-top: 4px;
  opacity: 0.92;
  text-shadow: 0 1px 6px rgba(0, 0, 0, 0.35);
}

.banner-dots {
  position: absolute;
  bottom: 10px;
  left: 0;
  right: 0;
  display: flex;
  justify-content: center;
  gap: 8px;
  z-index: 2;
}

.banner-dots button {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  border: none;
  background: rgba(255, 255, 255, 0.5);
  cursor: pointer;
  padding: 0;
  transition: all 0.25s;
}

.banner-dots button.active {
  background: #fff;
  width: 18px;
  border-radius: 4px;
}

@media (max-width: 768px) {
  .carousel-viewport,
  .banner-slide.single {
    aspect-ratio: 16 / 9;
  }
  .banner-title {
    font-size: 1.1rem;
  }
  .banner-caption {
    padding: 1.5rem 1rem 1.5rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .banner-slide {
    transition: none;
  }
}
</style>
