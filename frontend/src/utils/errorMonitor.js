/**
 * 前端错误监控
 * 收集 JS 运行时错误、未处理的 Promise 异常、Vue 渲染错误，并上报到 /api/log_error
 */

// 注意：端点须带 .php 后缀（生产 Nginx 对 /api/ 无后缀 POST 返回 405）
const DEFAULT_ENDPOINT = '/api/log_error.php'
const DEFAULT_SAMPLE_RATE = 1.0
const MAX_REPORTS_PER_SESSION = 50
const DEBOUNCE_MS = 5000

let config = {
  endpoint: DEFAULT_ENDPOINT,
  sampleRate: DEFAULT_SAMPLE_RATE,
  enableConsoleError: true,
  app: null
}

let reportCount = 0
let lastReportTime = 0
let initialized = false

function shouldReport() {
  if (Math.random() > config.sampleRate) return false
  if (reportCount >= MAX_REPORTS_PER_SESSION) return false
  const now = Date.now()
  if (now - lastReportTime < DEBOUNCE_MS) return false
  return true
}

function buildPayload(type, payload) {
  return {
    type,
    message: String(payload.message || payload.reason || '').slice(0, 1000),
    source: String(payload.source || payload.filename || '').slice(0, 500),
    lineno: payload.lineno || payload.line || 0,
    colno: payload.colno || payload.col || 0,
    stack: String(payload.stack || payload.error?.stack || '').slice(0, 2000),
    url: typeof window !== 'undefined' ? window.location.href : '',
    userAgent: typeof navigator !== 'undefined' ? navigator.userAgent : '',
    time: new Date().toISOString()
  }
}

async function send(payload) {
  try {
    await fetch(config.endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    })
  } catch (e) {
    // 上报失败不阻塞业务，也不再次触发上报
  }
}

/**
 * 主动上报错误（业务代码可调用）
 */
export function reportError(type, detail) {
  if (!initialized) return
  if (!shouldReport()) return
  reportCount++
  lastReportTime = Date.now()
  send(buildPayload(type, detail))
}

function onWindowError(message, source, lineno, colno, error) {
  if (!initialized) return
  if (!shouldReport()) return
  reportCount++
  lastReportTime = Date.now()
  send(buildPayload('js', { message, source, lineno, colno, stack: error?.stack }))
}

function onUnhandledRejection(event) {
  if (!initialized) return
  if (!shouldReport()) return
  reportCount++
  lastReportTime = Date.now()
  const reason = event.reason
  const isError = reason instanceof Error
  send(buildPayload('promise', {
    message: isError ? reason.message : String(reason),
    stack: isError ? reason.stack : ''
  }))
}

function onVueError(err, instance, info) {
  // 渲染/组件错误始终在控制台可见（用 warn 避免被下方 console.error 兜底二次捕获），
  // 防止组件静默失败导致页面空白却无任何线索
  if (typeof console !== 'undefined' && console.warn) {
    console.warn('[Vue error]', err, info || '')
  }
  if (!initialized) return
  if (!shouldReport()) return
  reportCount++
  lastReportTime = Date.now()
  send(buildPayload('vue', {
    message: err?.message || String(err),
    stack: err?.stack || '',
    info: info || ''
  }))
}

/**
 * 初始化错误监控
 * @param {import('vue').App} app
 * @param {Object} options
 * @param {string} [options.endpoint='/api/log_error']
 * @param {number} [options.sampleRate=1.0]
 * @param {boolean} [options.enableConsoleError=true]
 */
export function initErrorMonitor(app, options = {}) {
  if (initialized) return
  initialized = true

  config.app = app
  config.endpoint = options.endpoint || DEFAULT_ENDPOINT
  config.sampleRate = typeof options.sampleRate === 'number' ? options.sampleRate : DEFAULT_SAMPLE_RATE
  config.enableConsoleError = options.enableConsoleError !== false

  if (typeof window !== 'undefined') {
    window.onerror = onWindowError
    window.addEventListener('unhandledrejection', onUnhandledRejection)
  }

  if (app && app.config) {
    app.config.errorHandler = onVueError
  }

  // 控制台兜底：仅当显式开启且非生产环境时保留 console.error 输出
  if (config.enableConsoleError && typeof window !== 'undefined') {
    const originalConsoleError = window.console.error
    window.console.error = function (...args) {
      originalConsoleError.apply(this, args)
      // 过滤掉网络类已知错误，避免噪声
      const first = args[0]
      if (typeof first === 'string' && /fetch|network|401|403|404|5\d\d/i.test(first)) return
      if (!shouldReport()) return
      reportCount++
      lastReportTime = Date.now()
      send(buildPayload('console', {
        message: args.map(a => (typeof a === 'object' ? JSON.stringify(a) : String(a))).join(' ').slice(0, 1000)
      }))
    }
  }
}
