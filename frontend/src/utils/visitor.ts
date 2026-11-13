/**
 * 访问日志埋点（前台，覆盖登录用户与未登录陌生人）
 *
 * 背景：原有 api/save_history.php 仅记录已登录用户，且前端已无调用方，
 * 导致「访问统计」数据源长期断供。此模块统一接管页面浏览埋点：
 *   - 身份由后端 session 判定，前端不传 user_id，避免伪造他人轨迹
 *   - 陌生人用本地持久化的 visitor_key 标识，使同一访客可串成一条轨迹
 *   - 后台（/admin）不计入：管理员高频跳转会把访客数据冲淡
 *
 * 约束：埋点属于旁路能力，任何异常都必须被吞掉，绝不影响页面导航。
 */
import type { Router, RouteLocationNormalized } from 'vue-router'

const KEY_STORAGE = 'lt_visitor_key'
const SITE_SUFFIX = ' - 陆筒工作室'
const SITE_TITLE = '陆筒工作室 | Luto Studio'

/** 同一页面在该间隔内重复进入只上报一次（与服务端 30s 去重形成双保险） */
const CLIENT_THROTTLE_MS = 10000

export interface VisitTrackingOptions {
  endpoint?: string
  throttleMs?: number
}

interface VisitPayload {
  page_url: string
  page_name: string
  referer: string
  visitor_key: string | null
}

/** 生成 32 位十六进制随机串（优先 CSPRNG；不可用时回退 Math.random） */
function randomHex32(): string {
  const bytes = new Uint8Array(16)
  const c = typeof window !== 'undefined' ? window.crypto : undefined
  if (c && typeof c.getRandomValues === 'function') {
    c.getRandomValues(bytes)
  } else {
    for (let i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256)
  }
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}

/**
 * 取匿名访客标识（localStorage 持久化）。
 * 隐私模式 / 禁用存储时返回 null，后端会退化为仅按 IP 识别。
 */
function getVisitorKey(): string | null {
  try {
    const saved = localStorage.getItem(KEY_STORAGE)
    if (saved && /^[0-9a-f]{32}$/i.test(saved)) return saved.toLowerCase()
    const key = randomHex32()
    localStorage.setItem(KEY_STORAGE, key)
    return key
  } catch {
    return null
  }
}

/**
 * 由路由推导可读页面名，供后台列表与统计使用。
 * 优先取 meta.title 并剥离站点后缀；首页与无标题路由单独兜底。
 */
export function resolvePageName(route?: Pick<RouteLocationNormalized, 'path' | 'name' | 'meta'> | null): string {
  const path = route?.path || '/'
  if (path === '/') return '首页'

  const raw = String(route?.meta?.title || '')
  const stripped = raw.endsWith(SITE_SUFFIX) ? raw.slice(0, -SITE_SUFFIX.length) : raw
  if (stripped && stripped !== SITE_TITLE) return stripped

  return String(route?.name || path)
}

/** 上报一次访问；sendBeacon 优先（页面卸载时也能发出），失败回退 fetch keepalive */
function send(endpoint: string, payload: VisitPayload): void {
  let body: string
  try {
    body = JSON.stringify(payload)
  } catch {
    return
  }

  try {
    if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
      const blob = new Blob([body], { type: 'application/json' })
      if (navigator.sendBeacon(endpoint, blob)) return
    }
  } catch {
    // 落到 fetch 兜底
  }

  try {
    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body,
      credentials: 'same-origin',
      keepalive: true
    }).catch(() => {})
  } catch {
    // 埋点失败无需打扰用户
  }
}

/**
 * 挂载路由埋点。
 */
export function initVisitTracking(router: Router, options: VisitTrackingOptions = {}): void {
  if (typeof window === 'undefined' || !router || typeof router.afterEach !== 'function') return

  // 注意：必须带 .php 后缀，生产 Nginx 对 /api/ 无后缀 POST 返回 405
  const endpoint = options.endpoint || '/api/visit_log.php'
  const throttleMs = typeof options.throttleMs === 'number' && Number.isFinite(options.throttleMs)
    ? options.throttleMs
    : CLIENT_THROTTLE_MS

  let prevPath = ''
  let lastReportedPath = ''
  let lastReportedAt = 0

  // 陌生访客标识在首次埋点前就位，避免首屏记录缺失 visitor_key
  getVisitorKey()

  router.afterEach((to) => {
    try {
      // 后台页面不属访客分析范围
      if (to.path.startsWith('/admin')) return

      const now = Date.now()
      if (to.path === lastReportedPath && now - lastReportedAt < throttleMs) return

      /*
       * 来源判定：SPA 内跳转不会更新 document.referrer（它恒为「进入本站前的那一页」），
       * 若一律取 document.referrer，站内第 2 页之后的来源会全部错标成外部入口。
       * 因此：有上一页时用上一页路径，仅首个页面取 document.referrer 作为站外来源。
       */
      const referer = prevPath
        ? window.location.origin + prevPath
        : (typeof document !== 'undefined' ? document.referrer || '' : '')

      send(endpoint, {
        page_url: to.path,
        page_name: resolvePageName(to),
        referer,
        visitor_key: getVisitorKey()
      })

      prevPath = to.path
      lastReportedPath = to.path
      lastReportedAt = now
    } catch {
      // 埋点异常绝不影响导航
    }
  })
}
