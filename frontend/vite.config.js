import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'
import { visualizer } from 'rollup-plugin-visualizer'
import { fileURLToPath, URL } from 'node:url'

// https://vitejs.dev/config/
export default defineConfig(({ mode }) => {
  const isDev = mode === 'development'
  const env = loadEnv(mode, process.cwd(), '')
  const proxyTarget = env.VITE_API_PROXY_TARGET || 'http://127.0.0.1:8080'

  return {
    plugins: [
      vue(),
      isDev && vueDevTools(),
      // 构建分析：仅在生产构建时生成包体可视化报告（dist/stats.html），
      // 供 P0-22/P0-24 留证，不进入 dev 循环也不打入产物。
      !isDev &&
        visualizer({
          filename: 'dist/stats.html',
          title: 'luoteng-frontend 包体分析',
          template: 'treemap',
          gzipSize: true,
          brotliSize: true,
          open: false
        })
    ].filter(Boolean),
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url))
      }
    },
    server: {
      port: 5173,
      // 显式监听所有地址（IPv4 + IPv6 双栈）。
      // 默认 host 为 'localhost'，在 Windows 上 Node 会解析到 ::1 并只绑 IPv6，
      // 导致 http://127.0.0.1:5173 被拒绝（本地脚本探活、部分浏览器/工具会因此失败）。
      host: true,
      // 开发代理：所有 /api/* 请求转发到本地 PHP 后端
      // 默认假设测试环境通过 http://localhost 或本机域名访问
      proxy: {
        '/api': {
          target: proxyTarget,
          changeOrigin: true,
          secure: false,
          configure: (proxy, _options) => {
            proxy.on('error', (err, req, _res) => {
              console.error('[proxy error]', req.method, req.url, err.message)
            })
            proxy.on('proxyRes', (proxyRes, req, _res) => {
              console.log('[proxy]', req.method, req.url, '->', proxyRes.statusCode, proxyRes.statusMessage)
              // 开发环境：本地经 http://localhost 访问，浏览器会丢弃带 Secure 的 Set-Cookie
              // 移除 Secure 标志使会话 Cookie 可保存；生产走 HTTPS，不受此逻辑影响
              const cookies = proxyRes.headers['set-cookie']
              if (cookies) {
                proxyRes.headers['set-cookie'] = cookies.map((c) =>
                  c.replace(/;\s*Secure(?=\s|;|$)/i, '')
                )
              }
            })
          }
        },
        '/uploads': {
          target: proxyTarget,
          changeOrigin: true,
          secure: false
        }
        // 注意：不代理 /pages —— public/pages 下的静态页面（含小游戏与小页面）
        // 由 Vite/nginx 直接服务，与生产行为保持一致
      }
    },
    build: {
      outDir: 'dist',
      // 产物目录不能叫 assets：前台新路由 /assets（素材库）会与 dist/assets 目录
      // 同名，nginx 的 $uri/ 会先把 /assets 301 到目录，SPA 路由永远进不去。
      assetsDir: 'static',
      sourcemap: isDev,
      // 产物按路由拆块，降低首屏体积
      rollupOptions: {
        output: {
          manualChunks: {
            // 基础框架：几乎全站页面共用
            'vendor': ['vue', 'vue-router', 'pinia'],
            // 图表仅后台数据概览使用：独立成块，随该路由按需加载
            'charts': ['echarts', 'vue-echarts'],
            // 前台图标库（经 AppIcon 分发）：独立缓存
            'icons': ['lucide-vue-next']
          }
        }
      }
    }
  }
})

