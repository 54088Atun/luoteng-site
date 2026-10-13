/**
 * 全局类型补充（P1-13）
 *
 * `window.CSRF_TOKEN` 由后端在页面注入（见 api/check_session.php 与 index.html），
 * 前端多处直接读它（`useApi`、`stores/auth`）。此前全仓为 .js、无类型检查故未暴露；
 * 自 `stores/auth.ts` 起 TS 化后必须显式声明，否则 `vue-tsc` 会报「Window 上不存在该属性」。
 */
export {}

declare global {
  interface Window {
    CSRF_TOKEN?: string
  }
}
