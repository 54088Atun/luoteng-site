import { useApi } from '@/composables/useApi.js'

/** 注册表单字段（字段以后端 register.php 校验为准） */
export interface RegisterPayload {
  [key: string]: unknown
}

/** 重置密码入参：来自邮件链接的 selector + token */
export interface ResetPasswordPayload {
  selector: string
  token: string
  new_password: string
  confirm_password: string
}

export function useAuthApi() {
  const { get, post } = useApi()

  return {
    checkSession() {
      return get('/check_session.php')
    },

    login(account: string, password: string) {
      return post('/login.php', { account, password })
    },

    register(data: RegisterPayload) {
      return post('/register.php', data)
    },

    logout() {
      return get('/logout.php')
    },

    /** 忘记密码：发送重置邮件（需图形验证码） */
    forgotPassword(email: string, captcha: string) {
      return post('/forgot_password.php', { email, captcha })
    },

    /** 重置密码：通过邮件链接中的 selector + token 设置新密码 */
    resetPassword({ selector, token, new_password, confirm_password }: ResetPasswordPayload) {
      return post('/reset_password.php', { selector, token, new_password, confirm_password })
    },

    /** 验证邮箱：消费邮件链接中的 selector + token */
    verifyEmail(selector: string, token: string) {
      return post('/verify_email.php', { selector, token })
    },

    /** 重发验证邮件：向当前登录用户已绑定的邮箱发送 */
    sendVerifyEmail() {
      return post('/send_verify_email.php', {})
    },

    /** 绑定邮箱（存量无邮箱用户）：仅提交 email，复用资料更新接口的校验与重发逻辑 */
    bindEmail(email: string) {
      return post('/update_profile.php', { email })
    }
  }
}
