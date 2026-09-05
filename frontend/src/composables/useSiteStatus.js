import { ref, onMounted } from 'vue'
import { useSiteApi } from '@/api/site.js'

/**
 * 站点状态管理（阶段 B）
 * 闭站检测、公告、站点配置统一入口。
 */
export function useSiteStatus() {
  const { getConfig, getStatus } = useSiteApi()

  const config = ref(null)
  const status = ref({ closed: false, announcement: '', admin_bypass: false })
  const loading = ref(false)
  const error = ref(null)

  async function loadConfig() {
    loading.value = true
    error.value = null
    try {
      const res = await getConfig()
      if (res.success) {
        config.value = res.data?.config || null
        status.value = res.data?.status || status.value
      } else {
        error.value = res.message || '加载站点配置失败'
      }
    } catch (e) {
      error.value = e.message || '网络异常'
    } finally {
      loading.value = false
    }
  }

  async function loadStatus() {
    try {
      const res = await getStatus()
      if (res.success) {
        status.value = res.data
      }
    } catch (e) {
      console.error('[useSiteStatus] 加载状态失败', e)
    }
  }

  onMounted(() => {
    loadConfig()
    loadStatus()
  })

  return {
    config,
    status,
    loading,
    error,
    loadConfig,
    loadStatus
  }
}