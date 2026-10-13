import { useApi } from '@/composables/useApi.js'

export function useChangelogApi() {
  const { get, post, del } = useApi()

  function fetchList() {
    return get('/changelog.php')
  }

  function create(payload: Record<string, unknown>) {
    return post('/changelog.php', payload)
  }

  function remove(id: string | number) {
    return del(`/changelog.php?id=${id}`)
  }

  return { fetchList, create, remove }
}
