import { useApi } from '@/composables/useApi.js'

export function useProfileApi() {
  const { get, post } = useApi()

  return {
    fetchProfile() {
      return get('/get_profile.php')
    },

    fetchHistory() {
      return get('/get_history.php')
    },

    updateProfile({ nickname, bio, phone, email }) {
      return post('/update_profile.php', { nickname, phone, email, bio })
    },

    changePassword({ oldPassword, newPassword, confirmPassword }) {
      return post('/change_password.php', {
        old_password: oldPassword,
        new_password: newPassword,
        confirm_password: confirmPassword
      })
    },

    async uploadAvatar(file) {
      const formData = new FormData()
      formData.append('avatar', file)

      const res = await fetch('/api/upload_avatar.php', {
        method: 'POST',
        body: formData,
        credentials: 'include'
      })

      return res.json()
    }
  }
}
