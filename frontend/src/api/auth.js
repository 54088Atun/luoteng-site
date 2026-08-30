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
    }
  }
}
