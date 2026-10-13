<template>
  <div class="smart-img" :class="{ 'is-loaded': loaded }" :style="wrapperStyle">
    <picture>
      <source v-if="webpUrl" :srcset="webpSrcset" :sizes="sizes || undefined" type="image/webp" />
      <img
        :src="src"
        :srcset="jpgSrcset || undefined"
        :sizes="jpgSrcset && sizes ? sizes : undefined"
        :alt="alt || ''"
        :loading="loading"
        :decoding="decoding"
        :fetchpriority="eager ? 'high' : 'auto'"
        @load="onLoad"
        @error="onError"
      />
    </picture>
    <div v-if="!loaded && showSkeleton" class="smart-img__shimmer" aria-hidden="true" />
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { thumbUrl, thumbSrcset, THUMB_WIDTHS } from '@/utils/imageUrl.js'

const props = withDefaults(
  defineProps<{
    src: string
    alt?: string
    /** 'lazy' | 'eager' */
    loading?: 'lazy' | 'eager'
    decoding?: 'async' | 'auto' | 'sync'
    /** 首屏 LCP 候选置 true：eager 加载 + high 优先级 */
    eager?: boolean
    /** 宽高比，避免布局偏移（CLS），如 '4/3'、'1/1'；留空则不约束 */
    ratio?: string
    /** 是否显示 shimmer 骨架 */
    showSkeleton?: boolean
    /** 缩略图宽度（与后端 image_generate_thumb 一致，供调用方语义标注） */
    width?: number
    /** HTML sizes 属性：告知浏览器当前卡片实际显示宽度，决定选取哪一档 */
    sizes?: string
  }>(),
  {
    alt: '',
    loading: 'lazy',
    decoding: 'async',
    eager: false,
    ratio: '',
    showSkeleton: true,
    width: 640,
    sizes: ''
  }
)

const loaded = ref(false)

// 仅对站内本地上传图派生 webp（约定：原图 URL + '.webp'）；外链/绝对地址不派生
const webpUrl = computed(() => {
  const s = props.src || ''
  if (s.startsWith('/uploads/') || s.startsWith('/images/')) return s + '.webp'
  return ''
})

// WebP 优先源：缩略图各档 webp + 原图 webp
const webpSrcset = computed(() => {
  const s = props.src || ''
  if (!s.startsWith('/uploads/') && !s.startsWith('/images/')) return ''
  const parts: string[] = []
  for (const w of THUMB_WIDTHS) {
    const t = thumbUrl(s, w)
    if (t !== s) parts.push(`${t}.webp ${w}w`)
  }
  return parts.length ? `${parts.join(', ')}, ${s}.webp 1600w` : `${s}.webp`
})

// <img> 兜底 srcset（jpeg/原格式），经 nginx 内容协商同样会被升级为 webp
const jpgSrcset = computed(() => thumbSrcset(props.src))

const wrapperStyle = computed(() =>
  props.ratio ? { aspectRatio: props.ratio } : {}
)

function onLoad() { loaded.value = true }
function onError() { loaded.value = true /* 出错也收起骨架，避免一直闪烁 */ }
</script>

<style scoped>
.smart-img {
  position: relative;
  overflow: hidden;
  width: 100%;
  background: var(--surface, #f4f4f5);
}
.smart-img picture,
.smart-img img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.smart-img img {
  opacity: 0;
  transition: opacity 0.4s var(--ease-out, ease);
}
.smart-img.is-loaded img { opacity: 1; }

.smart-img__shimmer {
  position: absolute;
  inset: 0;
  background: linear-gradient(
    90deg,
    var(--surface, #eee) 25%,
    var(--line, #e4e4e7) 37%,
    var(--surface, #eee) 63%
  );
  background-size: 400% 100%;
  animation: smart-img-shimmer 1.4s ease infinite;
}
@keyframes smart-img-shimmer {
  0% { background-position: 100% 50%; }
  100% { background-position: 0 50%; }
}
@media (prefers-reduced-motion: reduce) {
  .smart-img__shimmer { animation: none; }
  .smart-img img { transition: none; }
}
</style>
