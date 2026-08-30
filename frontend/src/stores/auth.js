import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import { useAuthApi } from '@/api/auth.js'

// 用户状态管理
export const useAuthStore = defineStore('auth', () => {
  const { checkSession: apiCheckSession, logout: apiLogout } = useAuthApi()

  const user = ref(null)
  const loading = ref(false)
  const csrfToken = ref(typeof window !== 'undefined' && window.CSRF_TOKEN ? window.CSRF_TOKEN : '')

  const isLoggedIn = computed(() => !!user.value)
  const isAdmin = computed(() => {
    const role = user.value?.role
    return role === 'admin' || role === 'backend' || role === 'super_admin'
  })
  // 可进入后台页面的角色（含观察者）
  const canAccessAdmin = computed(() => {
    const role = user.value?.role
    return role === 'admin' || role === 'backend' || role === 'super_admin' || role === 'observer'
  })
  const isObserver = computed(() => user.value?.role === 'observer')

  // 检查当前会话
  async function checkSession() {
    loading.value = true
    const res = await apiCheckSession()
    loading.value = false
    if (res.ok && res.logged_in) {
      user.value = res.user
    } else {
      user.value = null
    }
    if (res.ok && res.csrf_token) {
      csrfToken.value = res.csrf_token
      if (typeof window !== 'undefined') {
        window.CSRF_TOKEN = res.csrf_token
      }
    }
    return res
  }

  // 设置当前用户（登录/注册后调用）
  function setUser(u) {
    user.value = u
  }

  // 退出登录
  async function logout() {
    await apiLogout()
    user.value = null
  }

  return {
    user,
    loading,
    csrfToken,
    isLoggedIn,
    isAdmin,
    canAccessAdmin,
    isObserver,
    checkSession,
    setUser,
    logout
  }
})
