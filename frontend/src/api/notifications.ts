import { useApi } from '@/composables/useApi.js'

/** 消息列表查询参数 */
export interface NotificationsListParams {
  page?: number
  per_page?: number
  kind?: 'announcement' | 'submission' | ''
}

// 站内消息（公告 / 投稿审核通知）API
export function useNotificationsApi() {
  const { get, post } = useApi()

  /**
   * 消息分页列表
   */
  function list(params: NotificationsListParams = {}) {
    const { page = 1, per_page = 15, kind = '' } = params
    const qs = new URLSearchParams({ action: 'list', page: String(page), per_page: String(per_page) })
    if (kind) qs.set('kind', kind)
    return get('/notifications.php?' + qs.toString())
  }

  /** 未读消息数量 → {count} */
  function unreadCount() {
    return get('/notifications.php?action=unread')
  }

  /** 单条标记已读 */
  function markRead(id: string | number) {
    return post('/notifications.php', { action: 'read', id })
  }

  /** 全部标记已读 */
  function markAllRead() {
    return post('/notifications.php', { action: 'read_all' })
  }

  return { list, unreadCount, markRead, markAllRead }
}
