// 前台维护状态统一读取（Vue 端接入后台「维护管理」开关）
// - 闭站：GET /api/site_status.php → { closed, announcement, admin_bypass }
// - 作品集 / 页面开关：GET /api/maintenance.php → { gallery, pages: { key: bool } }
// 模块级单例缓存 + 幂等刷新，避免各页面重复请求。
import { reactive } from 'vue'
import { useApi } from '@/composables/useApi.js'

interface MaintenanceState {
  loading: boolean
  ready: boolean
  // 闭站
  closed: boolean
  announcement: string
  adminBypass: boolean
  closedAt: string | null
  resumeAt: string | null
  // 维护开关
  gallery: boolean
  pages: Record<string, boolean>
}

interface SiteStatusData {
  closed?: boolean
  announcement?: string
  admin_bypass?: boolean
  closed_at?: string | null
  resume_at?: string | null
}

interface MaintenanceFlagsData {
  gallery?: boolean
  pages?: Record<string, boolean>
}

const state = reactive<MaintenanceState>({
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

// 页面 key → 展示名（与后台维护管理分组一致）
const PAGE_NAMES: Record<string, string> = {
  gallery: '作品集',
  'gallery-page': '作品集页',
  artwork: '作品详情',
  changelog: '更新日志',
  extras: '小页面总览',
  fortune: '每日一筒',
  clock: '摸牌倒计时',
  moodboard: '心情板',
  'spicy-meter': '牌运测试',
  confession: '告白墙',
  rain: '听雨',
  secret: '悄悄话',
  games: '游戏中心',
  mahjong: '一键麻将',
  contact: '联系我们',
  profile: '个人中心'
}

function pageName(key: string): string {
  return PAGE_NAMES[key] || '该页面'
}

// 维护提示弹窗（点击被关闭页面时弹出，前台入口不再隐藏）
const notice = reactive({
  visible: false,
  key: '',
  name: ''
})

// 旧静态页面文件 → 维护 key（check_closed.js 页面级遮罩与 SPA 点击拦截共用同一套键）
const PAGE_FILE_KEYS: Record<string, string> = {
  'gallery.html': 'gallery-page',
  'artwork.html': 'artwork',
  'changelog.html': 'changelog',
  'contact.html': 'contact',
  'profile.html': 'profile',
  'extras.html': 'extras',
  'fortune.html': 'fortune',
  'clock.html': 'clock',
  'moodboard.html': 'moodboard',
  'spicy-meter.html': 'spicy-meter',
  'confession.html': 'confession',
  'rain.html': 'rain',
  'secret.html': 'secret'
}

// 前台路由路径 → 维护 key（Vue 路由 / 后台导航动态项）
const HREF_KEYS: Array<[string, string]> = [
  ['/gallery', 'gallery-page'],
  ['/artwork/', 'artwork'],
  ['/extras/confession', 'confession'],
  ['/extras/moodboard', 'moodboard'],
  ['/extras/fortune', 'fortune'],
  ['/extras/luck-meter', 'spicy-meter'],
  ['/extras/countdown', 'clock'],
  ['/extras/rain', 'rain'],
  ['/extras/secret', 'secret'],
  ['/extras', 'extras'],
  ['/changelog', 'changelog'],
  ['/games/mahjong', 'mahjong'],
  ['/games', 'games'],
  ['/contact', 'contact'],
  ['/profile', 'profile']
]

function keyForHref(href?: string | null): string | null {
  if (!href) return null
  const path = String(href).split('#')[0].split('?')[0]
  // 1) 旧静态页：按文件名精确匹配（兼容 /pages/xxx.html、../pages/xxx.html 等）
  const m = /\/([^/]+\.html)$/.exec(path)
  if (m && PAGE_FILE_KEYS[m[1]]) return PAGE_FILE_KEYS[m[1]]
  // 2) Vue 路由前缀
  for (const [prefix, key] of HREF_KEYS) {
    if (path.startsWith(prefix)) return key
  }
  return null
}

// 当前页面路径 → 维护 key（check_closed.js 静态页自检使用；Vue 路由由守卫处理）
// 注：页面级维护不拦截已登录的 管理员/超管（与全站闭站的 admin_bypass 一致）

function openPageNotice(key: string): void {
  notice.key = key
  notice.name = pageName(key)
  notice.visible = true
}

function closePageNotice(): void {
  notice.visible = false
}

let inflight: Promise<void> | null = null

async function fetchJson<T>(path: string): Promise<T | null> {
  const { get } = useApi()
  const res = await get(path)
  if (!res.success) return null
  return res.data as T
}

export function useMaintenance() {
  async function load(force = false): Promise<void> {
    if (state.loading) return inflight ?? Promise.resolve()
    if (state.ready && !force) return Promise.resolve()
    state.loading = true
    inflight = (async () => {
      try {
        const [status, maintenance] = await Promise.all([
          fetchJson<SiteStatusData>('/site_status.php'),
          fetchJson<MaintenanceFlagsData>('/maintenance.php')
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
  function pageOpen(key: string): boolean {
    if (!state.ready) return true
    return state.pages[key] !== false
  }

  // 全站闭站且当前会话不能 bypass（游客/普通用户）
  const siteBlocked = (): boolean => state.ready && state.closed && !state.adminBypass

  return {
    state,
    load,
    pageOpen,
    siteBlocked,
    galleryOpen: (): boolean => (state.ready ? state.gallery !== false : true),
    notice,
    openPageNotice,
    closePageNotice,
    pageName,
    keyForHref
  }
}
