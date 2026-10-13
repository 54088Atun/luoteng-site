import { useApi } from '@/composables/useApi.js'

/** 投稿类型 */
export type SubmissionType = 'artwork' | 'mini'

/** 我的投稿列表查询参数 */
export interface SubmissionListParams {
  type?: string
  status?: string
  page?: number
  per_page?: number
}

// 用户投稿（作品 / 外链小页面）API
export function useSubmissionsApi() {
  const { get, post, del } = useApi()

  /**
   * 提交投稿 → 后端即时执行敏感词 + AI 审核
   * @param type 'artwork' | 'mini'
   * @param data artwork:{title,description,content,category,tags[],image_urls[]}
   *             mini:  {name,description,url,icon}
   * @returns {ok,status:'approved'|'rejected'|'manual'|string,reason,msg,id}
   */
  function submit(type: SubmissionType, data: Record<string, unknown>) {
    return post('/submissions.php', { type, ...data })
  }

  /**
   * 我的投稿列表
   * @returns items: [{id,type,title,status,review_reason,created_at,cover}]
   */
  function myList(params: SubmissionListParams = {}) {
    const qs = new URLSearchParams()
    Object.entries(params).forEach(([k, v]) => {
      if (v !== undefined && v !== null && v !== '') qs.set(k, String(v))
    })
    return get('/submissions.php?' + qs.toString())
  }

  /** 单条详情（含完整 payload 与落库结果 result_id） */
  function detail(id: string | number) {
    return get('/submissions.php?id=' + id)
  }

  /** 删除投稿 → 回收站草稿（默认软删，15 天内可恢复） */
  function remove(id: string | number) {
    return del('/submissions.php?id=' + id)
  }

  /** 回收站恢复（重新进入待审核） */
  function restore(id: string | number) {
    return post('/submissions.php?id=' + id, { action: 'restore' })
  }

  /** 彻底删除（立即清除文件与记录） */
  function purge(id: string | number) {
    return post('/submissions.php?id=' + id, { action: 'purge' })
  }

  /** 下架已上架投稿（作品隐藏，可免审重新上架 / 编辑后重审） */
  function takedown(id: string | number) {
    return post('/submissions.php?id=' + id, { action: 'takedown' })
  }

  /** 已下架投稿免审重新上架 */
  function republish(id: string | number) {
    return post('/submissions.php?id=' + id, { action: 'republish' })
  }

  /**
   * 编辑重投：复用原投稿记录更新内容并重新进入审核
   * 审核通过后将 UPDATE 原作品，不会产生第二个投稿/作品。
   */
  function resubmit(id: string | number, type: SubmissionType, data: Record<string, unknown>) {
    return post('/submissions.php?id=' + id, { action: 'resubmit', type, ...data })
  }

  /**
   * 投稿图片 / 图标 / 附件上传（自动进入待审目录）
   * @param kind 'image' | 'zip'
   * @returns {ok,url?}
   */
  function uploadImage(file: File, kind = 'image') {
    const formData = new FormData()
    formData.append('file', file)
    formData.append('kind', kind)
    return post('/submission_upload.php', formData)
  }

  return { submit, myList, detail, remove, restore, purge, takedown, republish, resubmit, uploadImage }
}
