import { useApi } from '@/composables/useApi.js'

export function useAdminApi() {
  const { get, post, request } = useApi()

  return {
    // 仪表盘数据
    getDashboard() {
      return get('/admin/dashboard.php')
    },

    // 维护/闭站状态
    getMaintenance() {
      return get('/admin/maintenance.php')
    },

    toggleMaintenance(target) {
      return post('/admin/maintenance.php', { action: 'toggle', target })
    },

    // 公告管理
    getAnnouncements() {
      return get('/announcement.php?action=all')
    },

    createAnnouncement(data) {
      return post('/announcement.php', data)
    },

    updateAnnouncement(data) {
      return request('/announcement.php', { method: 'PUT', body: data })
    },

    toggleAnnouncement(data) {
      return request('/announcement.php', { method: 'PUT', body: data })
    },

    deleteAnnouncement(id) {
      return request('/announcement.php', { method: 'DELETE', body: { id } })
    }
  }
}
