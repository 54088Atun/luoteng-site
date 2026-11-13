// F-05 磁吸按钮指令：鼠标在按钮上方时按钮跟随光标轻微位移，移出后平滑回位。
// 用法：<el v-magnet /> 或 <el v-magnet="{ max: 10 }" />（max 为最大位移 px，默认 8）
// 触屏 / prefers-reduced-motion 下自动禁用；跟随期间临时关闭 transition 保证即时，
// 移出时恢复样式表过渡以平滑归位。
import type { App, Directive } from 'vue'

interface MagnetOptions {
  max?: number
}

interface MagnetElement extends HTMLElement {
  __magnetMax?: number
  __magnetMove?: (e: MouseEvent) => void
  __magnetLeave?: () => void
}

function prefersReduced(): boolean {
  return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false
}

function hasFinePointer(): boolean {
  return window.matchMedia?.('(hover: none)').matches === false
}

function makeMoveHandler(el: MagnetElement): (e: MouseEvent) => void {
  return (e) => {
    const rect = el.getBoundingClientRect()
    if (!rect.width || !rect.height) return
    const relX = e.clientX - (rect.left + rect.width / 2)
    const relY = e.clientY - (rect.top + rect.height / 2)
    const normX = Math.max(-1, Math.min(1, relX / (rect.width / 2)))
    const normY = Math.max(-1, Math.min(1, relY / (rect.height / 2)))
    const max = el.__magnetMax ?? 8
    el.style.transition = 'none'
    el.style.transform = `translate(${(normX * max).toFixed(2)}px, ${(normY * max).toFixed(2)}px)`
  }
}

function makeLeaveHandler(el: MagnetElement): () => void {
  return () => {
    el.style.transition = ''
    el.style.transform = ''
  }
}

export const magnet: Directive<MagnetElement, MagnetOptions> = {
  mounted(el, binding) {
    if (prefersReduced() || !hasFinePointer()) return
    el.__magnetMax = typeof binding.value?.max === 'number' ? binding.value.max : 8
    el.__magnetMove = makeMoveHandler(el)
    el.__magnetLeave = makeLeaveHandler(el)
    el.addEventListener('mousemove', el.__magnetMove, { passive: true })
    el.addEventListener('mouseleave', el.__magnetLeave, { passive: true })
  },
  updated(el, binding) {
    if (typeof binding.value?.max === 'number') {
      el.__magnetMax = binding.value.max
    }
  },
  unmounted(el) {
    if (el.__magnetMove) el.removeEventListener('mousemove', el.__magnetMove)
    if (el.__magnetLeave) el.removeEventListener('mouseleave', el.__magnetLeave)
    delete el.__magnetMove
    delete el.__magnetLeave
    el.style.transition = ''
    el.style.transform = ''
  }
}

export default {
  install(app: App): void {
    app.directive('magnet', magnet)
  }
}
