import { createApp } from 'vue'
import { createPinia } from 'pinia'
import ElementPlus from 'element-plus'
import 'element-plus/dist/index.css'
import zhCn from 'element-plus/dist/locale/zh-cn.mjs'
import router from './router'
import App from './App.vue'
import './styles/main.css'
import './styles/admin-dark.css'
import { initErrorMonitor } from '@/utils/errorMonitor.js'

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(ElementPlus, { locale: zhCn, zIndex: 3000 })

initErrorMonitor(app, {
  endpoint: import.meta.env.VITE_ERROR_LOG_ENDPOINT || '/api/log_error',
  sampleRate: 1.0,
  enableConsoleError: true
})

app.mount('#app')
