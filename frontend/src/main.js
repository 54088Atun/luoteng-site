import { createApp } from 'vue'
import { createPinia } from 'pinia'
import ElementPlus from 'element-plus'
import 'element-plus/dist/index.css'
import zhCn from 'element-plus/dist/locale/zh-cn.mjs'
import router from './router'
import App from './App.vue'
import './styles/main.css'
import './styles/admin-dark.css'
import './styles/admin-mobile.css'
import magnet from './directives/magnet.js'
import { initErrorMonitor } from '@/utils/errorMonitor.js'
import { useThemeStore } from '@/stores/theme.js'

const app = createApp(App)

app.use(createPinia())

// 在挂载前初始化主题，避免闪烁
const theme = useThemeStore()
theme.init()

app.use(magnet)
app.use(router)
app.use(ElementPlus, { locale: zhCn, zIndex: 3000 })

initErrorMonitor(app, {
  endpoint: import.meta.env.VITE_ERROR_LOG_ENDPOINT || '/api/log_error',
  sampleRate: 1.0,
  enableConsoleError: true
})

app.mount('#app')
