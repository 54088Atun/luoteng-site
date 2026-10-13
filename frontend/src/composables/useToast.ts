import { useToastStore } from '@/stores/toast'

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
    info: (m: unknown, d?: number) => store.info(m, d),
    success: (m: unknown, d?: number) => store.success(m, d),
    warning: (m: unknown, d?: number) => store.warning(m, d),
    error: (m: unknown, d?: number) => store.error(m, d)
  }
}
