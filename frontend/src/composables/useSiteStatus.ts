import { ref, onMounted } from 'vue'
import { useSiteApi } from '@/api/site.js'

/**
 * 站点配置（后台可配）。
 * 说明：前端只声明实际消费的字段，其余以索引签名放行——避免后台新增配置项就要改类型。
 */
export interface SiteConfig {
  sub_title?: string
  footer_tagline?: string
  icp?: string
  beian_text?: string
  beian_icon?: string
  favicon?: string
  logo_2d?: string
  seo_description?: string
  seo_keywords?: string
  [k: string]: unknown
}

/** 站点运行状态（闭站 / 公告） */
export interface SiteStatus {
  closed: boolean
  announcement: string
  admin_bypass: boolean
  [k: string]: unknown
}

/**
 * 站点状态管理（阶段 B）
 * 闭站检测、公告、站点配置统一入口。
 */
export function useSiteStatus() {
  const { getConfig, getStatus } = useSiteApi()

  const config = ref<SiteConfig | null>(null)
  const status = ref<SiteStatus>({ closed: false, announcement: '', admin_bypass: false })
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function loadConfig(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      const res = await getConfig()
      if (res.success) {
        config.value = (res.data?.config as SiteConfig) || null
        status.value = (res.data?.status as SiteStatus) || status.value
      } else {
        error.value = res.message || '加载站点配置失败'
      }
    } catch (e) {
      error.value = (e as Error).message || '网络异常'
    } finally {
      loading.value = false
    }
  }

  async function loadStatus(): Promise<void> {
    try {
      const res = await getStatus()
      if (res.success) {
        status.value = (res.data as SiteStatus) ?? status.value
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
