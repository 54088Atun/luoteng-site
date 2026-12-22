<template>
  <transition name="btt-fade">
    <button
      v-if="visible"
      class="back-to-top"
      type="button"
      aria-label="回到顶部"
      :title="`回到顶部 ${Math.round(progress * 100)}%`"
      @click="scrollTop"
    >
      <svg class="btt-ring" viewBox="0 0 36 36" aria-hidden="true">
        <circle class="btt-track" cx="18" cy="18" r="16" />
        <circle
          class="btt-bar"
          cx="18"
          cy="18"
          r="16"
          :style="{ strokeDashoffset: ringOffset }"
        />
      </svg>
      <svg class="btt-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="12 19 12 5" />
        <polyline points="5 12 12 5 19 12" />
      </svg>
    </button>
  </transition>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'

const THRESHOLD = 300
const visible = ref(false)
const progress = ref(0)
const RING_C = 2 * Math.PI * 16 // 约 100.53，r=16

const ringOffset = computed(() => RING_C * (1 - progress.value))

function onScroll() {
  const y = window.scrollY || document.documentElement.scrollTop || 0
  visible.value = y > THRESHOLD
  const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight)
  progress.value = Math.min(1, Math.max(0, y / max))
}

function scrollTop() {
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

onMounted(() => {
  onScroll()
  window.addEventListener('scroll', onScroll, { passive: true })
  window.addEventListener('resize', onScroll, { passive: true })
})

onUnmounted(() => {
  window.removeEventListener('scroll', onScroll)
  window.removeEventListener('resize', onScroll)
})
</script>

<style scoped>
.back-to-top {
  position: fixed;
  right: 20px;
  bottom: 78px; /* 位于右下角客服按钮上方，互不遮挡 */
  z-index: 900;
  width: 46px;
  height: 46px;
  padding: 0;
  border-radius: 50%;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: var(--shadow);
  transition: color 0.25s, border-color 0.25s, background 0.25s, transform 0.25s;
}

.back-to-top:hover {
  color: var(--accent);
  border-color: var(--accent);
  transform: translateY(-3px);
}

.back-to-top:active {
  transform: translateY(-1px) scale(0.96);
}

.back-to-top:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.btt-ring {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  transform: rotate(-90deg);
}

.btt-track {
  fill: none;
  stroke: var(--border);
  stroke-width: 2.5;
}

.btt-bar {
  fill: none;
  stroke: var(--accent);
  stroke-width: 2.5;
  stroke-linecap: round;
  transition: stroke-dashoffset 0.15s linear;
}

.btt-arrow {
  width: 18px;
  height: 18px;
}

.btt-fade-enter-active,
.btt-fade-leave-active {
  transition: opacity 0.25s ease, transform 0.25s ease;
}

.btt-fade-enter-from,
.btt-fade-leave-to {
  opacity: 0;
  transform: translateY(8px);
}

@media (max-width: 768px) {
  .back-to-top {
    right: 14px;
    bottom: 74px;
    width: 40px;
    height: 40px;
  }
}

/* 批次 8：避开底部四格 tab（64 + 安全区），并居于上抬后的聊天浮球上方 */
@media (max-width: 639px) {
  .back-to-top {
    bottom: calc(var(--mobile-tabbar-height, 64px) + env(safe-area-inset-bottom) + 78px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .back-to-top {
    transition: none;
  }
}
</style>
