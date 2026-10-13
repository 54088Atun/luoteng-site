import { useApi } from '@/composables/useApi.js'

/** 资料更新入参（字段均可选，后端按传入项更新） */
export interface UpdateProfileInput {
  nickname?: string
  bio?: string
  phone?: string
  email?: string
}

/** 修改密码入参 */
export interface ChangePasswordInput {
  oldPassword: string
  newPassword: string
  confirmPassword: string
}

export function useProfileApi() {
  const { get, post } = useApi()

  return {
    fetchProfile() {
      return get('/get_profile.php')
    },

    fetchHistory() {
      return get('/get_history.php')
    },

    updateProfile({ nickname, bio, phone, email }: UpdateProfileInput) {
      return post('/update_profile.php', { nickname, phone, email, bio })
    },

    changePassword({ oldPassword, newPassword, confirmPassword }: ChangePasswordInput) {
      return post('/change_password.php', {
        old_password: oldPassword,
        new_password: newPassword,
        confirm_password: confirmPassword
      })
    },

    async uploadAvatar(file: File) {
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
