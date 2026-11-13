// Element Plus 惰性注入：前台不使用 EP，仅在首次进入 /admin 时动态加载并注册
import type { App } from 'vue'

let _app: App | null = null
let _installed = false
let _pending: Promise<void> | null = null

// main.js 创建 app 后调用，绑定实例（不触发任何 EP 加载）
export function bindElementPlusApp(app: App): void {
  _app = app
}

// 幂等：确保 EP 已注册。并发调用共享同一次安装。
export function ensureElementPlus(): Promise<void> {
  if (_installed || !_app) return Promise.resolve()
  if (_pending) return _pending
  const app = _app
  _pending = import('./ep-instance').then((mod) => {
    mod.installElementPlus(app)
    _installed = true
    _pending = null
  })
  return _pending
}
