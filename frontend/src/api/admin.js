import { useApi } from '@/composables/useApi.js'

export function useAdminApi() {
  const { get, post } = useApi()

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
    }
  }
}
