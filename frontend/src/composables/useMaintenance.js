// 前台维护状态统一读取（Vue 端接入后台「维护管理」开关）
// - 闭站：GET /api/site_status.php → { closed, announcement, admin_bypass }
// - 作品集 / 页面开关：GET /api/maintenance.php → { gallery, pages: { key: bool } }
// 模块级单例缓存 + 幂等刷新，避免各页面重复请求。
import { reactive } from 'vue'
import { useApi } from '@/composables/useApi.js'

const state = reactive({
  loading: false,
  ready: false,
  // 闭站
  closed: false,
  announcement: '',
  adminBypass: false,
  closedAt: null,
  resumeAt: null,
  // 维护开关
  gallery: true,
  pages: {}
})

let inflight = null

async function fetchJson(path) {
  const { get } = useApi()
  const res = await get(path)
  if (!res.success) return null
  return res.data
}

export function useMaintenance() {
  async function load(force = false) {
    if (state.loading) return inflight
    if (state.ready && !force) return Promise.resolve()
    state.loading = true
    inflight = (async () => {
      try {
        const [status, maintenance] = await Promise.all([
          fetchJson('/site_status.php'),
          fetchJson('/maintenance.php')
        ])
        if (status) {
          state.closed = !!status.closed
          state.announcement = status.announcement || ''
          state.adminBypass = !!status.admin_bypass
          state.closedAt = status.closed_at || null
          state.resumeAt = status.resume_at || null
        }
        if (maintenance) {
          state.gallery = maintenance.gallery !== false
          state.pages = maintenance.pages && typeof maintenance.pages === 'object'
            ? { ...maintenance.pages }
            : {}
        }
        state.ready = true
      } finally {
        state.loading = false
        inflight = null
      }
    })()
    return inflight
  }

  // 某个页面开关是否开启（未配置时视为开启）
  function pageOpen(key) {
    if (!state.ready) return true
    return state.pages[key] !== false
  }

  // 全站闭站且当前会话不能 bypass（游客/普通用户）
  const siteBlocked = () => state.ready && state.closed && !state.adminBypass

  return {
    state,
    load,
    pageOpen,
    siteBlocked,
    galleryOpen: () => (state.ready ? state.gallery !== false : true)
  }
}
