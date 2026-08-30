import { useApi } from '@/composables/useApi.js'

export function useArtworkApi() {
  const { get, post, del } = useApi()

  return {
    // 获取作品列表（支持搜索）
    getArtworks(search = '') {
      const qs = search ? `?search=${encodeURIComponent(search)}` : ''
      return get(`/get_artworks.php${qs}`)
    },

    // 获取作品详情
    getArtwork(id) {
      return get(`/get_artwork.php?id=${id}`)
    },

    // 获取作品评论
    getComments(artworkId) {
      return get(`/comments.php?artwork_id=${artworkId}`)
    },

    // 发表评论
    postComment(artworkId, content, parentId = null) {
      const body = { artwork_id: artworkId, content }
      if (parentId) body.parent_id = parentId
      return post('/comments.php', body)
    },

    // 删除评论
    deleteComment(commentId) {
      return del(`/comments.php?id=${commentId}`)
    }
  }
}
