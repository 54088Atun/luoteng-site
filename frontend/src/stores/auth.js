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
  const isSuperAdmin = computed(() => user.value?.role === 'super_admin')

  // ==== 邮箱验证状态（D1/D2：仅 super_admin / admin 豁免）====
  // 是否已绑定邮箱
  const hasEmail = computed(() => !!user.value?.email)
  // 是否已完成验证（豁免角色视为已通过）
  const emailVerified = computed(() => {
    const u = user.value
    if (!u) return false
    if (u.email_verify_exempt) return true
    return Number(u.email_verified) === 1
  })
  // 是否需要引导（已登录 且 未豁免 且 未验证）
  const needsEmailVerify = computed(() => {
    const u = user.value
    if (!u) return false
    if (u.email_verify_exempt) return false
    return Number(u.email_verified) !== 1
  })

  // A-09：管理员模块写权限。perms 为空(null) = 全模块；仅对 admin/backend 生效。
  function canManageModule(module) {
    const role = user.value?.role
    if (role === 'super_admin') return true
    if (role !== 'admin' && role !== 'backend') return false
    const perms = user.value?.perms
    if (!perms || typeof perms !== 'object' || Object.keys(perms).length === 0) return true
    return !!perms[module]
  }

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
    isSuperAdmin,
    hasEmail,
    emailVerified,
    needsEmailVerify,
    canManageModule,
    checkSession,
    setUser,
    logout
  }
})
