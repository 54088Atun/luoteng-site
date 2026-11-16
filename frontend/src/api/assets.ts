import { useApi, buildApiUrl, buildApiHeaders } from '@/composables/useApi'

/** 素材列表查询参数（与 api/assets.php 的 GET 参数一致） */
export interface AssetListParams {
  page?: number | string
  limit?: number | string
  q?: string
  kind?: string
  /** 受控题材 code（landscape / people / ... / other） */
  topic?: string
  /** 画面比例：landscape（横）/ portrait（竖）/ square（方）/ wide（超宽 ≥2:1） */
  ratio?: string
  license?: string
  source?: string
  commercial?: number | string
  /** latest（默认）/ quality / relevance；relevance 需 q 至少 2 字 */
  sort?: string
}

/** 筛选项（许可 / 来源 / 类型 / 题材）及按公开状态统计的计数 */
export interface AssetFilterOption {
  code: string
  name?: string
  tier?: number
  commercial_ok?: boolean
  count: number
}

export interface AssetFilterSets {
  licenses: AssetFilterOption[]
  sources: AssetFilterOption[]
  kinds: AssetFilterOption[]
  topics: AssetFilterOption[]
}

/** 卡片/详情渲染所需的素材字段（接口返回的子集） */
export interface AssetLike {
  thumb_path?: string | null
  original_url?: string | null
  mime?: string | null
  license_name?: string | null
  license_code?: string | null
  /** 受控题材 code 与展示名 */
  topic?: string | null
  topic_name?: string | null
}

/** 素材互动状态（点赞/收藏/评论计数 + 当前用户状态） */
export interface AssetInteractionState {
  like_count: number
  favorite_count: number
  comment_count: number
  liked: boolean
  favorited: boolean
}

/** 素材评论（已审核） */
export interface AssetComment {
  id: number
  content: string
  created_at: string
  nickname: string
  avatar: string
}

/** 我的素材投稿（api/asset_submissions.php） */
export interface AssetSubmission {
  id: number
  title: string
  description?: string | null
  kind: string
  license_code: string
  license_name?: string | null
  author: string
  source_url?: string | null
  file_path: string
  width?: number | null
  height?: number | null
  bytes?: number | null
  mime?: string | null
  status: 'pending' | 'approved' | 'rejected'
  review_note?: string | null
  asset_id?: number | null
  created_at: string
  reviewed_at?: string | null
}

/** 素材库公开接口（api/assets.php） */
export function useAssetApi() {
  const { get, post } = useApi()

  return {
    // params: page / limit / q / kind / topic / license / source / commercial
    getAssets(params: AssetListParams = {}) {
      return get(`/assets.php?${qs(params)}`)
    },

    getAsset(id: number | string) {
      return get(`/assets.php?id=${id}`)
    },

    /** 筛选项：许可 / 来源 / 类型及各自的可公开条数 */
    getAssetFilters() {
      return get('/assets.php?action=filters')
    },

    /** 互动状态（未登录时 liked/favorited 恒为 false） */
    getAssetState(id: number | string) {
      return get(`/asset_interactions.php?action=state&asset_id=${id}`)
    },

    /** 已审核评论 */
    getAssetComments(id: number | string) {
      return get(`/asset_interactions.php?action=comments&asset_id=${id}`)
    },

    /** 点赞 / 收藏（toggle） */
    toggleAssetLike(id: number | string) {
      return post('/asset_interactions.php', { action: 'like', asset_id: id })
    },

    toggleAssetFavorite(id: number | string) {
      return post('/asset_interactions.php', { action: 'favorite', asset_id: id })
    },

    /** 发表评论（先审后显） */
    postAssetComment(id: number | string, content: string) {
      return post('/asset_interactions.php', { action: 'comment', asset_id: id, content })
    },

    /** 我的收藏 / 我的点赞素材 */
    getMyAssets(type: 'favorites' | 'likes') {
      return get(`/asset_interactions.php?action=my&type=${type}`)
    },

    /** 我的素材投稿 */
    getMyAssetSubmissions(page = 1) {
      return get(`/asset_submissions.php?action=list&page=${page}`)
    },

    /** 提交素材投稿（FormData：file + 表单字段） */
    submitAsset(form: FormData) {
      return post('/asset_submissions.php', form)
    }
  }
}

/** 简单查询串（素材列表/互动接口共用） */
function qs(params: AssetListParams): string {
  const sp = new URLSearchParams()
  Object.entries(params).forEach(([k, v]) => {
    if (v !== '' && v !== null && v !== undefined) sp.set(k, String(v))
  })
  return sp.toString()
}

/** 卡片/详情用的预览地址：本地文件优先，其次可直显的图片 URL */
export function assetPreview(item?: AssetLike | null): string {
  if (!item) return ''
  if (item.thumb_path) return item.thumb_path
  const mime = String(item.mime || '')
  if (mime.startsWith('image/') && !mime.includes('radiance')) return item.original_url || ''
  return ''
}

/** 人类可读的文件大小 */
export function formatBytes(n?: number | null): string {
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
export function licenseBadge(item?: AssetLike | null): string {
  if (!item) return ''
  return item.license_name || item.license_code || ''
}

/** 打包导出失败：带上后端 code 与 retry_after，便于 UI 精确提示 */
export class ExportPackError extends Error {
  code: string
  retryAfter?: number

  constructor(message: string, code = '', retryAfter?: number) {
    super(message)
    this.name = 'ExportPackError'
    this.code = code
    this.retryAfter = retryAfter
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

/**
 * 打包导出（ZIP + 授权清单）。
 * 响应是二进制，不能走 useApi 的 request()，此处与流式请求同样复用 buildApi* 口径。
 */
export async function exportAssetPack(assetIds: number[]): Promise<{ blob: Blob; filename: string }> {
  const res = await fetch(buildApiUrl('/export_pack.php'), {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...buildApiHeaders() },
    body: JSON.stringify({ asset_ids: assetIds })
  })

  const contentType = res.headers.get('Content-Type') || ''
  if (!res.ok || !contentType.includes('zip')) {
    let payload: unknown = null
    try {
      payload = await res.json()
    } catch {
      payload = null
    }
    const rec = isRecord(payload) ? payload : {}
    throw new ExportPackError(
      typeof rec.msg === 'string' ? rec.msg : '导出失败，请稍后重试',
      typeof rec.code === 'string' ? rec.code : '',
      typeof rec.retry_after === 'number' ? rec.retry_after : undefined
    )
  }

  const disposition = res.headers.get('Content-Disposition') || ''
  const matched = /filename="([^"]+)"/.exec(disposition)
  return { blob: await res.blob(), filename: matched ? matched[1] : 'luto-assets.zip' }
}
