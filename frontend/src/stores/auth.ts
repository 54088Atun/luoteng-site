import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import { useAuthApi } from '@/api/auth.js'

/**
 * 登录用户（后端 checkSession / login 返回的 user 子集）。
 * 已知角色：user / admin / backend / super_admin / observer —— 后端可能扩展，故不收紧为联合类型。
 * 其余字段（昵称、头像等）暂以索引签名放行，接入处按需补强。
 */
export interface AuthUser {
  id?: number
  username?: string
  nickname?: string
  email?: string
  avatar?: string
  role?: string
  /** 后端返回 0/1（或 "0"/"1"），故用宽松类型 */
  email_verified?: number | string
  email_verify_exempt?: boolean
  /** A-09 后台模块写权限；null/空对象 = 全模块 */
  perms?: Record<string, boolean> | null
  [k: string]: unknown
}

// 用户状态管理（P1-13 已 TS 化）
export const useAuthStore = defineStore('auth', () => {
  const { checkSession: apiCheckSession, logout: apiLogout } = useAuthApi()

  const user = ref<AuthUser | null>(null)
  const loading = ref(false)
  const csrfToken = ref<string>(typeof window !== 'undefined' && window.CSRF_TOKEN ? window.CSRF_TOKEN : '')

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

  // ---- 邮箱验证状态（D1/D2：仅 super_admin / admin 豁免） ----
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
  function canManageModule(module: string): boolean {
    const role = user.value?.role
    if (role === 'super_admin') return true
    if (role !== 'admin' && role !== 'backend') return false
    const perms = user.value?.perms
    if (!perms || typeof perms !== 'object' || Object.keys(perms).length === 0) return true
    return !!perms[module]
  }

  // 同步 CSRF 令牌到 store 与 window（useApi 从 window.CSRF_TOKEN 取用）
  function syncCsrfToken(token?: string): void {
    if (!token) return
    csrfToken.value = token
    if (typeof window !== 'undefined') {
      window.CSRF_TOKEN = token
    }
  }

  // 检查当前会话
  async function checkSession() {
    loading.value = true
    const res = await apiCheckSession()
    loading.value = false
    if (res.ok && res.logged_in) {
      user.value = res.user as AuthUser
    } else {
      user.value = null
    }
    syncCsrfToken(res.csrf_token)
    return res
  }

  // 设置当前用户（登录/注册后调用）
  function setUser(u: AuthUser | null): void {
    user.value = u
  }

  // 退出登录
  async function logout(): Promise<void> {
    const res = await apiLogout()
    user.value = null
    // 后端退出时已更换会话并下发新令牌，这里必须同步：
    // 否则客户端仍持有已作废的旧令牌，退出后立刻做「忘记密码」等写操作
    // 会一路 403（用户会误以为是验证码坏了）。
    if (res && res.csrf_token) {
      syncCsrfToken(res.csrf_token)
    } else {
      // 兜底：老版本接口未返回令牌时，主动重取一次
      await checkSession()
    }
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
