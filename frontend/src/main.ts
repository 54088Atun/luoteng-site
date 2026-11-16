import { createApp } from 'vue'
import { createPinia } from 'pinia'
import router from './router'
import App from './App.vue'
import './styles/main.css'
import './styles/aurora.css'
import './styles/admin-dark.css'
import './styles/admin-mobile.css'
import magnet from './directives/magnet'
import { bindElementPlusApp } from './plugins/elementPlus'
import { initErrorMonitor } from '@/utils/errorMonitor'
import { initVisitTracking } from '@/utils/visitor'
import { useThemeStore } from '@/stores/theme'

const app = createApp(App)

app.use(createPinia())

// 在挂载前初始化主题，避免闪烁
const theme = useThemeStore()
theme.init()

app.use(magnet)
app.use(router)

// Element Plus 不在此注册：前台页面不使用 EP，
// 首次进入后台时由路由守卫动态加载（见 plugins/elementPlus.js）
bindElementPlusApp(app)

initErrorMonitor(app, {
  // 注意：必须带 .php 后缀，生产 Nginx 对 /api/ 无后缀 POST 返回 405
  endpoint: import.meta.env.VITE_ERROR_LOG_ENDPOINT || '/api/log_error.php',
  sampleRate: 1.0,
  enableConsoleError: true
})

// 访问日志埋点（前台，含未登录陌生人）；后台路由自动跳过，详见 utils/visitor.js
initVisitTracking(router, {
  endpoint: import.meta.env.VITE_VISIT_LOG_ENDPOINT || '/api/visit_log.php'
})

app.mount('#app')
