import { useToastStore } from '@/stores/toast.js'

/**
 * 全局 Toast 调用入口（P0-28 交互统一）
 *
 * 用法：
 *   const toast = useToast()
 *   toast.success('已保存')
 *   toast.error(res.msg || '操作失败')
 *   toast.info('提示', 4000)  // 自定义时长，0 = 不自动消失
 */
export function useToast() {
  const store = useToastStore()
  return {
    info: (m, d) => store.info(m, d),
    success: (m, d) => store.success(m, d),
    warning: (m, d) => store.warning(m, d),
    error: (m, d) => store.error(m, d)
  }
}
