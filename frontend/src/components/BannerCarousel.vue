<template>
  <div
    v-if="banners.length"
    class="banner-carousel"
    @mouseenter="pause"
    @mouseleave="play"
  >
    <div class="carousel-stack">
      <a
        v-for="(b, i) in banners"
        :key="b.id"
        class="banner-slide"
        :class="{ active: i === idx, fixed: !!ratioValue(b.ratio) }"
        :style="slideStyle(b)"
        :href="linkOf(b)"
        :target="b.type === 'external' ? '_blank' : undefined"
        :rel="b.type === 'external' ? 'noopener' : undefined"
        :aria-hidden="i !== idx"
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
    <div v-if="banners.length > 1" class="banner-dots">
      <button
        v-for="(b, i) in banners"
        :key="'d' + b.id"
        :class="{ active: i === idx }"
        :aria-label="`第 ${i + 1} 张`"
        @click="goTo(i)"
      ></button>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useSiteApi } from '@/api/site.js'

const { getBanners } = useSiteApi()
const banners = ref([])
const idx = ref(0)
let timer = null

const FIT_MAP = {
  cover: 'cover',
  contain: 'contain',
  fill: 'fill',
  none: 'none',
  'scale-down': 'scale-down'
}
const POS_MAP = { center: 'center', top: 'top', bottom: 'bottom' }

// 比例字符串（16/9 / 1/1）→ CSS aspect-ratio；空或 auto 返回空（按原图比例）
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

// 固定比例帧：仅给 <a> 自身 aspect-ratio（class=fixed 时图片 absolute 填充）
function slideStyle(b) {
  const rv = ratioValue(b.ratio)
  return rv ? { aspectRatio: rv } : {}
}

// 图片填充方式与对齐
function imageStyle(b) {
  const fit = FIT_MAP[b.fit] || 'cover'
  const pos = POS_MAP[b.position] || 'center'
  return { objectFit: fit, objectPosition: pos }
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

/* grid 堆叠：容器高度由当前可见(active)那张决定，实现逐张不同比例 */
.carousel-stack {
  display: grid;
}

.banner-slide {
  grid-area: 1 / 1;
  position: relative;
  display: block;
  text-decoration: none;
  opacity: 0;
  visibility: hidden;
  pointer-events: none;
  transition: opacity 0.6s ease;
}

.banner-slide.active {
  opacity: 1;
  visibility: visible;
  pointer-events: auto;
  z-index: 1;
}

/* 有固定比例帧：图片绝对填充，按 object-fit/position 展示 */
.banner-slide.fixed img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  display: block;
}

/* auto（原图比例）：无帧，图片自然撑开容器宽度 */
.banner-slide:not(.fixed) img {
  display: block;
  width: 100%;
  height: auto;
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
  pointer-events: none;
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
