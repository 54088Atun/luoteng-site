<template>
  <canvas v-show="running" ref="cvRef" class="fx-fireworks" aria-hidden="true"></canvas>
</template>

<script setup lang="ts">
// 背景烟花特效（轻量 Canvas 自研）
// 设计：克制低频自动绽放 → 稀疏、低透明度、lighter 叠加，不喧宾夺主；
//       颜色取自主题强调色（随青瓷/暖金/雾粉与明暗主题变色）；
//       尊重 prefers-reduced-motion；窄屏自动减粒降频。
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'

/** 单个焰火粒子 */
interface Particle {
  x: number
  y: number
  px: number
  py: number
  vx: number
  vy: number
  life: number
  maxLife: number
  color: string
  size: number
}

/** 主题强调色缓存 */
interface ColorCache {
  accent: string
  accent2: string
  at: number
}

const props = defineProps<{ active?: boolean }>()

const cvRef = ref<HTMLCanvasElement | null>(null)
const running = ref(false)

let ctx: CanvasRenderingContext2D | null = null
let raf = 0
let particles: Particle[] = []
let nextLaunchAt = 0
let colorCache: ColorCache = { accent: '#8cb4c5', accent2: '#c9a96e', at: 0 }
const MAX_PARTICLES = 520
const isNarrow = () => window.innerWidth < 640

function themeColors(force = false): ColorCache {
  const now = Date.now()
  if (!force && now - colorCache.at < 4000) return colorCache
  const cs = getComputedStyle(document.documentElement)
  const parse = (v: string) => (v || '').trim().startsWith('#') ? v.trim() : '#8cb4c5'
  colorCache = {
    accent: parse(cs.getPropertyValue('--accent')),
    accent2: parse(cs.getPropertyValue('--accent2')),
    at: now
  }
  return colorCache
}

function burst(x: number, y: number) {
  const c = themeColors()
  const narrow = isNarrow()
  const count = narrow ? 16 + ((Math.random() * 10) | 0) : 26 + ((Math.random() * 16) | 0)
  const main = Math.random() < 0.62 ? c.accent : c.accent2
  const radius = narrow ? 60 + Math.random() * 60 : 90 + Math.random() * 70

  for (let i = 0; i < count; i++) {
    if (particles.length >= MAX_PARTICLES) break
    const angle = Math.random() * Math.PI * 2
    const speed = (0.55 + Math.random() * 0.75) * (radius / 26)
    particles.push({
      x,
      y,
      px: x,
      py: y,
      vx: Math.cos(angle) * speed,
      vy: Math.sin(angle) * speed,
      life: 0,
      maxLife: 46 + Math.random() * 52,
      color: Math.random() < 0.16 ? '#ffffff' : main,
      size: 1 + Math.random() * 1.8
    })
  }
}

function scheduleNext() {
  const narrow = isNarrow()
  // 稀疏自动绽放：3~7 秒一发（窄屏拉长），避免打扰浏览
  const gap = (3000 + Math.random() * 4000) * (narrow ? 1.6 : 1)
  nextLaunchAt = performance.now() + gap
}

function tick(now: number) {
  if (!running.value) return
  if (now >= nextLaunchAt) {
    // 中心偏上、水平中部的随机位置，避开页面文字密集的下方
    const w = cvRef.value ? cvRef.value.width / (window.devicePixelRatio || 1) : window.innerWidth
    const h = cvRef.value ? cvRef.value.height / (window.devicePixelRatio || 1) : window.innerHeight
    burst(w * (0.2 + Math.random() * 0.6), h * (0.12 + Math.random() * 0.3))
    scheduleNext()
  }

  const c = ctx
  if (c) {
    c.clearRect(0, 0, c.canvas.width, c.canvas.height)
    c.globalCompositeOperation = 'lighter'
    for (let i = particles.length - 1; i >= 0; i--) {
      const p = particles[i]
      p.life++
      if (p.life > p.maxLife) {
        particles.splice(i, 1)
        continue
      }
      const k = 1 - p.life / p.maxLife // 1 → 0
      p.px = p.x
      p.py = p.y
      p.vx *= 0.985
      p.vy = p.vy * 0.985 + 0.028 // 轻重力下落
      p.x += p.vx
      p.y += p.vy

      c.globalAlpha = Math.min(0.9, k * 1.2)
      c.strokeStyle = p.color
      c.lineWidth = p.size
      c.lineCap = 'round'
      c.beginPath()
      c.moveTo(p.px, p.py)
      c.lineTo(p.x, p.y)
      c.stroke()

      // 尾段加一点辉光点
      if (k < 0.35) {
        c.globalAlpha = k * 0.7
        c.beginPath()
        c.arc(p.x, p.y, p.size * 1.4, 0, Math.PI * 2)
        c.fillStyle = p.color
        c.fill()
      }
    }
    c.globalAlpha = 1
    c.globalCompositeOperation = 'source-over'
  }
  raf = requestAnimationFrame(tick)
}

function resizeCanvas() {
  const cv = cvRef.value
  if (!cv || !ctx) return
  const dpr = Math.min(window.devicePixelRatio || 1, 2)
  cv.width = Math.floor(window.innerWidth * dpr)
  cv.height = Math.floor(window.innerHeight * dpr)
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
}

function start() {
  if (running.value) return
  // 尊重系统减少动效偏好
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (reduceMotion) return
  const cv = cvRef.value
  if (!cv) return
  ctx = cv.getContext('2d')
  resizeCanvas()
  particles = []
  running.value = true
  scheduleNext()
  raf = requestAnimationFrame(tick)
}

function stop() {
  running.value = false
  if (raf) cancelAnimationFrame(raf)
  raf = 0
  particles = []
  if (ctx) ctx.clearRect(0, 0, ctx.canvas.width, ctx.canvas.height)
}

watch(() => props.active, (v) => {
  if (v) start()
  else stop()
})

let resizeHandler: (() => void) | null = null

onMounted(() => {
  resizeHandler = () => { if (running.value) resizeCanvas() }
  window.addEventListener('resize', resizeHandler)
  if (props.active) start()
})

onBeforeUnmount(() => {
  stop()
  if (resizeHandler) window.removeEventListener('resize', resizeHandler)
})
</script>

<style scoped>
.fx-fireworks {
  position: fixed;
  inset: 0;
  width: 100%;
  height: 100%;
  z-index: 8;          /* 高于背景光斑、低于导航(99)与各类浮层(900+) */
  pointer-events: none;
}
</style>
