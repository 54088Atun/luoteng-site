import { useApi } from '@/composables/useApi.js'

/** 素材库公开接口（api/assets.php） */
export function useAssetApi() {
  const { get } = useApi()

  return {
    // params: page / limit / q / kind / license / source / commercial
    getAssets(params = {}) {
      const qs = new URLSearchParams()
      Object.entries(params).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined) qs.set(k, v)
      })
      return get(`/assets.php?${qs.toString()}`)
    },

    getAsset(id) {
      return get(`/assets.php?id=${id}`)
    }
  }
}

/** 卡片/详情用的预览地址：本地文件优先，其次可直显的图片 URL */
export function assetPreview(item) {
  if (!item) return ''
  if (item.thumb_path) return item.thumb_path
  const mime = String(item.mime || '')
  if (mime.startsWith('image/') && !mime.includes('radiance')) return item.original_url || ''
  return ''
}

/** 人类可读的文件大小 */
export function formatBytes(n) {
  if (!n || n <= 0) return ''
  const units = ['B', 'KB', 'MB', 'GB']
  let v = n
  let i = 0
  while (v >= 1024 && i < units.length - 1) {
    v /= 1024
    i++
  }
  return `${v >= 10 || i === 0 ? Math.round(v) : v.toFixed(1)} ${units[i]}`
}

/** 许可徽标文案 */
export function licenseBadge(item) {
  if (!item) return ''
  return item.license_name || item.license_code || ''
}
