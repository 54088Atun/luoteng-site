import { ref } from 'vue'
import { defineStore } from 'pinia'

/**
 * 全局 Toast 状态（P0-28 交互统一）
 *
 * 统一前台操作反馈：替代分散的原生 alert()，提供一致的、可堆叠的轻提示。
 * 宿主组件 ToastHost 消费此 store 渲染；业务侧通过 useToast() 推入消息。
 * 无外部依赖，不引入运行时。
 *
 * P1-13：本 store 已 TS 化 —— 对外暴露 `ToastItem` / `ToastType`，调用方（含 useToast）
 * 可直接复用，避免各处各自写一份形状。
 */
export type ToastType = 'info' | 'success' | 'warning' | 'error'

export interface ToastItem {
  id: number
  message: string
  type: ToastType
  /** 自动消失毫秒数；<=0 表示不自动消失 */
  duration: number
}

export const useToastStore = defineStore('toast', () => {
  const items = ref<ToastItem[]>([])
  let seq = 0

  function push(message: unknown, type: ToastType = 'info', duration = 2600): number {
    const id = ++seq
    const item: ToastItem = { id, message: String(message ?? ''), type, duration }
    items.value.push(item)
    if (duration > 0) {
      setTimeout(() => dismiss(id), duration)
    }
    return id
  }

  function dismiss(id: number): void {
    const i = items.value.findIndex((t) => t.id === id)
    if (i !== -1) items.value.splice(i, 1)
  }

  const info = (m: unknown, d?: number) => push(m, 'info', d)
  const success = (m: unknown, d?: number) => push(m, 'success', d)
  const warning = (m: unknown, d?: number) => push(m, 'warning', d)
  const error = (m: unknown, d?: number) => push(m, 'error', d)

  return {
    items,
    push,
    dismiss,
    info,
    success,
    warning,
    error
  }
})
