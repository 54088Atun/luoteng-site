import { useApi } from '@/composables/useApi.js'

export function useArtworkApi() {
  const { get, post, del } = useApi()

  return {
    // 获取作品列表（支持搜索 / 分类 / 标签筛选）
    getArtworks(search = '', filters = {}) {
      const params = new URLSearchParams()
      if (search) params.set('search', search)
      if (filters.category) params.set('category', filters.category)
      if (filters.tag) params.set('tag', filters.tag)
      const qs = params.toString() ? `?${params.toString()}` : ''
      return get(`/get_artworks.php${qs}`)
    },

    // 获取分类与标签云（A-03）
    getTaxonomy() {
      return get('/artwork_taxonomy.php')
    },

    // 点击热度排行榜（主页作品集首端）
    // 口径：浏览×1 + 点赞×3 + 收藏×4 + 评论×2，全站累计
    getHotArtworks(limit = 3) {
      return get(`/artwork_hot.php?limit=${limit}`)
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
