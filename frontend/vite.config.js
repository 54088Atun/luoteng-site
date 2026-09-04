import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'
import { fileURLToPath, URL } from 'node:url'

// https://vitejs.dev/config/
export default defineConfig(({ mode }) => {
  const isDev = mode === 'development'
  const env = loadEnv(mode, process.cwd(), '')
  const proxyTarget = env.VITE_API_PROXY_TARGET || 'http://127.0.0.1:8080'

  return {
    plugins: [vue(), isDev && vueDevTools()].filter(Boolean),
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url))
      }
    },
    server: {
      port: 5173,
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
        },
        '/pages': {
          target: proxyTarget,
          changeOrigin: true,
          secure: false
        }
      }
    },
    build: {
      outDir: 'dist',
      assetsDir: 'assets',
      sourcemap: isDev,
      // 产物按路由拆块，降低首屏体积
      rollupOptions: {
        output: {
          manualChunks: {
            'vendor': ['vue', 'vue-router', 'pinia']
          }
        }
      }
    }
  }
})

