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
          v-if="shouldLoad(i)"
          :src="b.image"
          :srcset="thumbSrcset(b.image) || undefined"
          sizes="100vw"
          :alt="b.title || '轮播图'"
          :loading="i === 0 ? 'eager' : 'lazy'"
          :fetchpriority="i === 0 ? 'high' : 'auto'"
          decoding="async"
          :style="imageStyle(b)"
        />
        <div v-else class="banner-ph" aria-hidden="true"></div>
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
    <button
      v-if="banners.length > 1"
      class="banner-arrow prev"
      type="button"
      aria-label="上一张"
      @click="goStep(-1)"
    >
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6" /></svg>
    </button>
    <button
      v-if="banners.length > 1"
      class="banner-arrow next"
      type="button"
      aria-label="下一张"
      @click="goStep(1)"
    >
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6" /></svg>
    </button>
  </div>
</template>

<script setup lang="ts">
import { ref, watch, onMounted, onUnmounted } from 'vue'
import type { CSSProperties } from 'vue'
import { useSiteApi } from '@/api/site'
import { thumbSrcset } from '@/utils/imageUrl'

/** 后台轮播项（api/nav 配置） */
interface Banner {
  id: number | string
  image: string
  title?: string
  subtitle?: string
  /** 'external' 走新窗口，其余按站内路由 */
  type?: string
  path?: string
  url?: string
  fit?: string
  position?: string
  ratio?: string
}

const { getBanners } = useSiteApi()
const banners = ref<Banner[]>([])
const idx = ref(0)
let timer: ReturnType<typeof setInterval> | null = null

// 向父组件通报当前激活的轮播项：主页右侧「详细简介」需跟随图片切换
const emit = defineEmits<{
  change: [payload: { index: number; total: number; banner: Banner | null }]
}>()

watch(
  [idx, banners],
  () => {
    emit('change', {
      index: idx.value,
      total: banners.value.length,
      banner: banners.value[idx.value] || null
    })
  },
  { immediate: true }
)

// 轮播图按需加载：仅加载当前帧、下一帧与首帧（首帧常为 LCP），
// 避免 visibility:hidden 堆叠的隐藏帧被全部下载（实测 4 张全下 ≈400KB）。
// 已加载的索引累加保留，防止切换时旧帧丢图造成闪烁。
const loadedIdx = ref(new Set<number>([0]))
function shouldLoad(i: number): boolean { return loadedIdx.value.has(i) }
watch(
  [idx, banners],
  () => {
    const n = banners.value.length
    if (!n) return
    const s = new Set(loadedIdx.value)
    s.add(idx.value)
    s.add((idx.value + 1) % n)
    loadedIdx.value = s
  },
  { immediate: true }
)

const FIT_MAP: Record<string, CSSProperties['objectFit']> = {
  cover: 'cover',
  contain: 'contain',
  fill: 'fill',
  none: 'none',
  'scale-down': 'scale-down'
}
const POS_MAP: Record<string, CSSProperties['objectPosition']> = {
  center: 'center',
  top: 'top',
  bottom: 'bottom'
}

// 比例字符串（16/9 / 1/1）→ CSS aspect-ratio；空或 auto 返回空（按原图比例）
function ratioValue(ratio?: string): string {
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
function slideStyle(b: Banner): CSSProperties {
  const rv = ratioValue(b.ratio)
  return rv ? { aspectRatio: rv } : {}
}

// 图片填充方式与对齐
function imageStyle(b: Banner): CSSProperties {
  const fit = FIT_MAP[b.fit || ''] || 'cover'
  const pos = POS_MAP[b.position || ''] || 'center'
  return { objectFit: fit, objectPosition: pos }
}

function linkOf(b: Banner): string | undefined {
  if (!b.path && !b.url) return undefined
  return b.type === 'external' ? b.url : b.path
}

function goTo(i: number): void {
  idx.value = i
}

// 左右翻页：步进并重置自动轮播计时，避免翻页后立即被定时器覆盖
function goStep(dir: number): void {
  const n = banners.value.length
  if (n <= 1) return
  idx.value = (idx.value + dir + n) % n
  play()
}

function pause(): void {
  if (timer) clearInterval(timer)
  timer = null
}

function play(): void {
  pause()
  if (banners.value.length <= 1) return
  timer = setInterval(() => {
    idx.value = (idx.value + 1) % banners.value.length
  }, 4500)
}

async function load(): Promise<void> {
  try {
    const res = await getBanners()
    if (res.success && Array.isArray(res.data?.banners)) {
      banners.value = res.data.banners
      if (banners.value.length > 1) play()
    }
  } catch {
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
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--glass-bg-soft);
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

/* 未加载帧的占位：保持块级宽度，高度由当前帧（grid 同格）决定，不产生布局位移 */
.banner-ph {
  display: block;
  width: 100%;
}

/* 有固定比例帧：图片绝对定位并保持原图比例，两侧留白由柔和背景承接 */
.banner-slide.fixed img {
  position: absolute;
  inset: 0;
  width: auto;
  max-width: 100%;
  height: 100%;
  max-height: 72vh;
  margin: auto;
  display: block;
}

/* auto（原图比例）：图片自然撑开帧高，超宽或超高时按容器限制缩放 */
.banner-slide:not(.fixed) img {
  display: block;
  width: auto;
  max-width: 100%;
  height: auto;
  max-height: 72vh;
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
  bottom: 4px;
  left: 0;
  right: 0;
  display: flex;
  justify-content: center;
  /* 命中区自带内边距，故不再额外设 gap，避免圆点视觉间距被撑开 */
  gap: 0;
  z-index: 2;
}

/* 圆点本体只有 8px，手指几乎点不中（远低于 44px 触控标准）。
   改为 40×40 的透明按钮承载命中区，圆点用 ::before 绘制，
   视觉尺寸与位置保持不变。 */
.banner-dots button {
  width: 40px;
  height: 40px;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 0;
  border: none;
  background: transparent;
  cursor: pointer;
}

.banner-dots button::before {
  content: '';
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.5);
  transition:
    width 0.25s,
    border-radius 0.25s,
    background-color 0.25s;
}

.banner-dots button.active::before {
  background: #fff;
  width: 18px;
  border-radius: 4px;
}

/* 左右翻页按钮：半透明毛玻璃，常驻显示，悬停加强 */
.banner-arrow {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  padding: 0;
  border: 1px solid rgba(255, 255, 255, 0.45);
  border-radius: 50%;
  color: #fff;
  cursor: pointer;
  background: rgba(255, 255, 255, 0.18);
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.18);
  transition: background 0.25s, box-shadow 0.25s, transform 0.25s;
}

.banner-arrow.prev {
  left: 14px;
}

.banner-arrow.next {
  right: 14px;
}

.banner-arrow:hover {
  background: rgba(255, 255, 255, 0.34);
  box-shadow: 0 4px 16px rgba(0, 0, 0, 0.28);
  transform: translateY(-50%) scale(1.08);
}

.banner-arrow:active {
  transform: translateY(-50%) scale(0.96);
}

.banner-arrow:focus-visible {
  outline: 2px solid rgba(255, 255, 255, 0.9);
  outline-offset: 2px;
}

@media (max-width: 768px) {
  /* 触控设备上翻页按钮放大到 44px 命中区 */
  .banner-arrow {
    width: 44px;
    height: 44px;
  }
  .banner-arrow.prev {
    left: 8px;
  }
  .banner-arrow.next {
    right: 8px;
  }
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
