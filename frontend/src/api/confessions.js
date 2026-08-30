import { useApi } from '@/composables/useApi.js'

export function useConfessionsApi() {
  const { get, post, del } = useApi()

  return {
    fetchList(offset = 0, limit = 50) {
      return get(`/get_confessions.php?offset=${offset}&limit=${limit}`)
    },

    post(content, nickname = '') {
      return post('/post_confession.php', { content, nickname })
    },

    remove(id) {
      return del('/delete_confession.php', { body: { id } })
    },

    toggleLike(targetId, targetType = 'confession') {
      return post('/toggle_like.php', { target_type: targetType, target_id: targetId })
    }
  }
}
