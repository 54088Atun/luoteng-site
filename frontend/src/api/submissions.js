import { useApi } from '@/composables/useApi.js'

// 用户投稿（作品 / 外链小页面）API
export function useSubmissionsApi() {
  const { get, post, del } = useApi()

  /**
   * 提交投稿 → 后端即时执行敏感词 + AI 审核
   * @param {'artwork'|'mini'} type
   * @param {object} data artwork:{title,description,content,category,tags[],image_urls[]}
   *                       mini:  {name,description,url,icon}
   * @returns {Promise<{ok,status:'approved'|'rejected'|'manual'|string,reason,msg,id}>}
   */
  function submit(type, data) {
    return post('/submissions.php', { type, ...data })
  }

  /**
   * 我的投稿列表
   * @param {{type?:string,status?:string,page?:number,per_page?:number}} [params]
   * @returns items: [{id,type,title,status,review_reason,created_at,cover}]
   */
  function myList(params = {}) {
    const qs = new URLSearchParams(params).toString()
    return get('/submissions.php?' + qs)
  }

  /** 单条详情（含完整 payload 与落库结果 result_id） */
  function detail(id) {
    return get('/submissions.php?id=' + id)
  }

  /** 删除未上架投稿（后端为软删 → 回收站草稿） */
  function remove(id) {
    return del('/submissions.php?id=' + id)
  }

  /** 回收站恢复（重新进入待审核） */
  function restore(id) {
    return post('/submissions.php?id=' + id, { action: 'restore' })
  }

  /** 彻底删除（立即清除文件与记录） */
  function purge(id) {
    return post('/submissions.php?id=' + id, { action: 'purge' })
  }

  /**
   * 投稿图片 / 图标 / 附件上传（自动进入待审目录）
   * @param {File} file
   * @param {'image'|'zip'} [kind]
   * @returns {Promise<{ok,url?}>}
   */
  function uploadImage(file, kind = 'image') {
    const formData = new FormData()
    formData.append('file', file)
    formData.append('kind', kind)
    return post('/submission_upload.php', formData)
  }

  return { submit, myList, detail, remove, restore, purge, uploadImage }
}
