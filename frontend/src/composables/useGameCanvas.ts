import { ref, onMounted, onBeforeUnmount, type Ref } from 'vue'

/**
 * useGameCanvas：Canvas 小游戏统一渲染封装（G-03）
 *
 * 能力：
 *  - 高分屏（HiDPI/devicePixelRatio）适配，画布像素 = CSS 尺寸 × dpr
 *  - 跟随容器尺寸自适应（ResizeObserver + window resize）
 *  - requestAnimationFrame 游戏循环（start / stop / onFrame），自动清理
 *  - 逻辑坐标全部使用 CSS 像素，绘制时已由 transform 缩放，业务无需关心 dpr
 */

export interface GameCanvasOptions {
  /** devicePixelRatio 上限，默认 2 */
  dprCap?: number
}

export type FrameHandler = (timestamp: number, deltaMs: number) => void

export function useGameCanvas(canvasRef: Ref<HTMLCanvasElement | null>, options: GameCanvasOptions = {}) {
  const { dprCap = 2 } = options
  const ctx = ref<CanvasRenderingContext2D | null>(null)
  const cssW = ref(0)
  const cssH = ref(0)
  const dpr = ref(1)

  let rafId = 0
  let running = false
  let lastTs = 0
  let resizeObserver: ResizeObserver | null = null
  const frameHandlers: FrameHandler[] = []

  /** 读取画布当前 CSS 尺寸并同步物理像素 */
  function resize(): void {
    const canvas = canvasRef.value
    if (!canvas) return
    const rect = canvas.getBoundingClientRect()
    if (!rect.width || !rect.height) return

    dpr.value = Math.min(window.devicePixelRatio || 1, dprCap)
    const w = Math.round(rect.width)
    const h = Math.round(rect.height)
    cssW.value = w
    cssH.value = h

    const pxW = Math.round(rect.width * dpr.value)
    const pxH = Math.round(rect.height * dpr.value)
    if (canvas.width !== pxW || canvas.height !== pxH) {
      canvas.width = pxW
      canvas.height = pxH
    }
    if (!ctx.value) {
      ctx.value = canvas.getContext('2d')
    }
  }

  /** 每帧绘制前调用：重置 transform 到 CSS 像素坐标系 */
  function beginFrame(): void {
    const c = ctx.value
    if (!c) return
    c.setTransform(dpr.value, 0, 0, dpr.value, 0, 0)
  }

  function frame(ts: number): void {
    if (!running) return
    rafId = requestAnimationFrame(frame)
    const delta = lastTs ? ts - lastTs : 0
    lastTs = ts
    frameHandlers.forEach((handler) => {
      try {
        handler(ts, delta)
      } catch (err) {
        console.error('[useGameCanvas] frame handler error', err)
      }
    })
  }

  /** 注册每帧回调：handler(timestamp, deltaMs) */
  function onFrame(handler: FrameHandler): () => void {
    frameHandlers.push(handler)
    return () => {
      const idx = frameHandlers.indexOf(handler)
      if (idx >= 0) frameHandlers.splice(idx, 1)
    }
  }

  /** 启动游戏循环（幂等） */
  function start(): void {
    if (running) return
    running = true
    lastTs = 0
    rafId = requestAnimationFrame(frame)
  }

  /** 停止游戏循环（幂等） */
  function stop(): void {
    running = false
    if (rafId) cancelAnimationFrame(rafId)
    rafId = 0
  }

  onMounted(() => {
    resize()
    if (typeof ResizeObserver !== 'undefined') {
      const canvas = canvasRef.value
      if (canvas) {
        resizeObserver = new ResizeObserver(() => resize())
        resizeObserver.observe(canvas)
      }
    } else {
      window.addEventListener('resize', resize)
    }
  })

  onBeforeUnmount(() => {
    stop()
    if (resizeObserver) {
      resizeObserver.disconnect()
      resizeObserver = null
    } else {
      window.removeEventListener('resize', resize)
    }
    frameHandlers.length = 0
  })

  return {
    ctx,
    cssW,
    cssH,
    dpr,
    resize,
    beginFrame,
    onFrame,
    start,
    stop
  }
}
