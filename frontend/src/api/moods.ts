import { useApi } from '@/composables/useApi.js'

export function useMoodsApi() {
  const { get, post, del } = useApi()

  return {
    fetchList(offset = 0, limit = 50) {
      return get(`/get_moods.php?offset=${offset}&limit=${limit}`)
    },

    post(content: string, moodType = 'calm') {
      return post('/post_mood.php', { content, mood_type: moodType })
    },

    remove(id: string | number) {
      return del('/delete_mood.php', { body: { id } })
    }
  }
}
