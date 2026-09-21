import { ref } from 'vue'
import { reportError } from '@/utils/errorMonitor.js'

// 从环境变量读取 API 基础路径，开发环境通过 Vite 代理转发
const API_BASE = import.meta.env.VITE_API_BASE_URL || '/api'

/**
 * ===== CSRF 令牌自愈 =====
 *
 * 会话会在多条路径上被清空（退出登录、登录后空闲超 30 分钟、user_id 失效），
 * 客户端缓存的 window.CSRF_TOKEN 随之作废。后端此时返回 403 + code=csrf。
 *
 * 这里负责重新取回令牌，并让调用方重试一次。没有这层自愈，用户会遇到
 * 「怎么点都失败」——而且失败提示与验证码错误混在一起，现象容易被误读成
 * 「验证码坏了」。
 */
let csrfRefreshPromise = null

/**
 * 重取 CSRF 令牌。
 *
 * 导出给流式消费方（useAi.streamAiRequest）：流式走原生 fetch，不经过 request()，
 * 拿不到这里的自愈逻辑。若各流式调用点各写一份，就会出现「普通接口能自愈、
 * 流式接口一直失败」这种只在会话空闲 30 分钟后才复现的分裂。
 */
export function refreshCsrfToken() {
  // 并发去重：多个请求同时撞上令牌失效时只发一次
  if (csrfRefreshPromise) return csrfRefreshPromise

  csrfRefreshPromise = (async () => {
    try {
      const res = await fetch(API_BASE + '/check_session.php', {
        credentials: 'same-origin',
        cache: 'no-store'
      })
      const data = await res.json()
      const token = data && data.csrf_token ? data.csrf_token : ''
      if (token && typeof window !== 'undefined') {
        window.CSRF_TOKEN = token
      }
      return token
    } catch (e) {
      return ''
    } finally {
      csrfRefreshPromise = null
    }
  })()

  return csrfRefreshPromise
}

/**
 * 拼接 API 绝对路径。
 *
 * 单独导出：SSE 端点（useAi.streamChat）必须用 fetch + ReadableStream 自行读流，
 * 不能走 request()（它 await res.json()，会把流一次性吞掉）。但「基础路径」和
 * 「鉴权头」的口径必须与本文件完全一致，否则会出现「普通接口能登录态、流式接口 401」
 * 这类难查的分裂，因此抽成模块级函数共用，而不是各写一份。
 */
export function buildApiUrl(path) {
  if (path.startsWith('http')) return path
  const base = API_BASE.endsWith('/') ? API_BASE.slice(0, -1) : API_BASE
  const p = path.startsWith('/') ? path : '/' + path
  return base + p
}

/** 鉴权头（CSRF + JWT），与 request() 同源，供流式请求复用 */
export function buildApiHeaders() {
  const headers = {}

  // CSRF Token（兼容旧模板注入）
  if (typeof window !== 'undefined' && window.CSRF_TOKEN) {
    headers['X-CSRF-Token'] = window.CSRF_TOKEN
  }

  // JWT Token（麻将子系统复用）
  if (typeof window !== 'undefined') {
    try {
      const jwt = localStorage.getItem('mj_jwt')
      if (jwt) headers['Authorization'] = 'Bearer ' + jwt
    } catch (e) {
      // ignore
    }
  }

  return headers
}

/**
 * 统一 API 请求封装
 * 继承原 api-utils.js 的容错逻辑：
 *  - 自动注入 CSRF Token（若页面存在 window.CSRF_TOKEN）
 *  - 自动注入 JWT（localStorage mj_jwt）
 *  - 网络错误兜底返回统一结构
 */
export function useApi() {
  const loading = ref(false)
  const error = ref(null)

  const buildUrl = buildApiUrl
  const getHeaders = buildApiHeaders

  async function safeJson(res) {
    const text = await res.text()
    try {
      return JSON.parse(text)
    } catch (e) {
      return {
        success: false,
        ok: false,
        logged_in: false,
        message: '服务器响应异常（非 JSON）',
        _raw: text.substring(0, 200),
        _status: res.status
      }
    }
  }

  /**
   * 统一响应格式归一化（阶段 B）
   * 后端逐步迁移到 { success, data, message }，旧接口仍返回 { ok, msg }
   * 保留旧字段以确保现有代码不中断。
   */
  function normalizeResponse(data) {
    if (typeof data !== 'object' || data === null) {
      return { success: true, ok: true, data, message: '', msg: '' }
    }
    // 已经是新格式
    if (Object.prototype.hasOwnProperty.call(data, 'success')) {
      if (!Object.prototype.hasOwnProperty.call(data, 'data')) data.data = null
      if (!Object.prototype.hasOwnProperty.call(data, 'message')) data.message = data.msg || ''
      data.ok = data.success
      data.msg = data.message
      return data
    }
    // 旧格式 ok/msg
    if (Object.prototype.hasOwnProperty.call(data, 'ok')) {
      data.success = !!data.ok
      data.message = data.msg || data.message || ''
      data.msg = data.message
      if (!Object.prototype.hasOwnProperty.call(data, 'data')) data.data = data
      return data
    }
    // 裸数组/对象（如 maintenance.php）
    return { success: true, ok: true, data, message: '', msg: '' }
  }

  async function request(path, options = {}, retried = false) {
    loading.value = true
    error.value = null

    const url = buildUrl(path)
    const isFormData = options.body instanceof FormData

    const fetchOptions = {
      method: options.method || 'GET',
      credentials: 'same-origin',
      headers: {
        ...getHeaders(),
        ...(options.headers || {})
      }
    }

    if (!isFormData) {
      fetchOptions.headers['Content-Type'] = 'application/json'
    }

    if (options.body) {
      fetchOptions.body = isFormData ? options.body : JSON.stringify(options.body)
    }

    try {
      const res = await fetch(url, fetchOptions)
      const raw = await safeJson(res)
      const data = normalizeResponse(raw)
      data._status = res.status

      // 令牌失效（会话被清空）：自动重取令牌并重试一次，避免用户陷入
      // 「怎么点都失败」的死局。只重试一次，防止在异常情况下反复请求。
      if (res.status === 403 && raw && raw.code === 'csrf' && !retried) {
        const fresh = await refreshCsrfToken()
        if (fresh) {
          return request(path, options, true)
        }
      }

      if (res.status >= 500) {
        console.error('[useApi] 服务器错误', path, res.status)
        reportError('api', { message: `服务器错误 ${res.status}`, source: path })
      }

      if (!data.success && res.status >= 400) {
        error.value = data.message || '请求失败'
      }

      return data
    } catch (err) {
      console.error('[useApi] 请求失败:', path, err)
      reportError('api', { message: err?.message || '网络异常', source: path, stack: err?.stack })
      const fallback = {
        success: false,
        data: null,
        message: '网络异常，请稍后重试',
        _status: 0
      }
      error.value = fallback.message
      return fallback
    } finally {
      loading.value = false
    }
  }

  function get(path, options = {}) {
    return request(path, { ...options, method: 'GET' })
  }

  function post(path, body, options = {}) {
    return request(path, { ...options, method: 'POST', body })
  }

  function del(path, options = {}) {
    return request(path, { ...options, method: 'DELETE' })
  }

  return {
    loading,
    error,
    request,
    get,
    post,
    del
  }
}
