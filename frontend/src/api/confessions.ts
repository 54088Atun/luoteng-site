import { useApi } from '@/composables/useApi.js'

export function useConfessionsApi() {
  const { get, post, del } = useApi()

  return {
    fetchList(offset = 0, limit = 50) {
      return get(`/get_confessions.php?offset=${offset}&limit=${limit}`)
    },

    post(content: string, nickname = '') {
      return post('/post_confession.php', { content, nickname })
    },

    remove(id: string | number) {
      return del('/delete_confession.php', { body: { id } })
    },

    toggleLike(targetId: string | number, targetType = 'confession') {
      return post('/toggle_like.php', { target_type: targetType, target_id: targetId })
    }
  }
}
