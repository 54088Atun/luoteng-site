import { useApi } from '@/composables/useApi.js'

export function useAuthApi() {
  const { get, post } = useApi()

  return {
    checkSession() {
      return get('/check_session.php')
    },

    login(account, password) {
      return post('/login.php', { account, password })
    },

    register(data) {
      return post('/register.php', data)
    },

    logout() {
      return get('/logout.php')
    },

    /** 忘记密码：发送重置邮件（需图形验证码） */
    forgotPassword(email, captcha) {
      return post('/forgot_password.php', { email, captcha })
    },

    /** 重置密码：通过邮件链接中的 selector + token 设置新密码 */
    resetPassword({ selector, token, new_password, confirm_password }) {
      return post('/reset_password.php', { selector, token, new_password, confirm_password })
    },

    /** 验证邮箱：消费邮件链接中的 selector + token */
    verifyEmail(selector, token) {
      return post('/verify_email.php', { selector, token })
    },

    /** 重发验证邮件：向当前登录用户已绑定的邮箱发送 */
    sendVerifyEmail() {
      return post('/send_verify_email.php', {})
    },

    /** 绑定邮箱（存量无邮箱用户）：仅提交 email，复用资料更新接口的校验与重发逻辑 */
    bindEmail(email) {
      return post('/update_profile.php', { email })
    }
  }
}
