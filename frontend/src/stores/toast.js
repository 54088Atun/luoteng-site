import { ref } from 'vue'
import { defineStore } from 'pinia'

/**
 * 全局 Toast 状态（P0-28 交互统一）
 *
 * 统一前台操作反馈：替代分散的原生 alert()，提供一致的、可堆叠的轻提示。
 * 宿主组件 ToastHost 消费此 store 渲染；业务侧通过 useToast() 推入消息。
 * 无外部依赖，不引入运行时。
 */
export const useToastStore = defineStore('toast', () => {
  const items = ref([])
  let seq = 0

  function push(message, type = 'info', duration = 2600) {
    const id = ++seq
    const item = { id, message: String(message ?? ''), type, duration }
    items.value.push(item)
    if (duration > 0) {
      setTimeout(() => dismiss(id), duration)
    }
    return id
  }

  function dismiss(id) {
    const i = items.value.findIndex((t) => t.id === id)
    if (i !== -1) items.value.splice(i, 1)
  }

  return {
    items,
    push,
    dismiss,
    info: (m, d) => push(m, 'info', d),
    success: (m, d) => push(m, 'success', d),
    warning: (m, d) => push(m, 'warning', d),
    error: (m, d) => push(m, 'error', d)
  }
})
