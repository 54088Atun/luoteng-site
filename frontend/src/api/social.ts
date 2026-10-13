import { useApi } from '@/composables/useApi.js'

// 点赞/收藏/作者公开页/我的互动 聚合 API
export function useSocialApi() {
  const { get, post } = useApi()

  /** 切换点赞/收藏 @returns {ok, liked|favorited, like_count|favorite_count} */
  function toggle(action: string, targetType: string, targetId: string | number) {
    return post('/user_interactions.php', { action, target_type: targetType, target_id: String(targetId) })
  }

  /** 批量查询我的状态 @returns {states: {[id]: {liked, favorited}}} */
  function states(targetType: string, ids: string | number | Array<string | number>) {
    const list = (Array.isArray(ids) ? ids : [ids]).map(String)
    if (!list.length) return Promise.resolve({ ok: true, states: {} })
    const qs = new URLSearchParams()
    qs.set('target_type', targetType)
    list.forEach((id) => qs.append('target_id', id))
    return get('/user_interactions.php?' + qs.toString())
  }

  /** 作者公开页 @returns {user, artworks[], minis[]} */
  function author(userId: string | number) {
    return get('/user_public.php?id=' + Number(userId))
  }

  /** 我的互动聚合 @returns {liked_artworks[], favorited_artworks[], favorited_minis[], commented_artworks[]} */
  function myCollections() {
    return get('/my_collections.php')
  }

  return { toggle, states, author, myCollections }
}
