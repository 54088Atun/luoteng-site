import { useApi } from '@/composables/useApi'

// 与 useApi 相同的 API 基础路径（导出 Blob 时需拼出完整 URL）
const API_BASE = import.meta.env.VITE_API_BASE_URL || '/api'

/** 后台接口的查询参数：保留空字符串（部分筛选依赖 key 存在） */
type QueryParams = Record<string, string | number | boolean | null | undefined>

/** 写接口请求体 */
type Body = Record<string, unknown>

export function useAdminApi() {
  const { get, post, request } = useApi()

  function qs(params: QueryParams = {}): string {
    const sp = new URLSearchParams()
    Object.entries(params).forEach(([k, v]) => {
      if (v !== undefined && v !== null) sp.set(k, String(v))
    })
    return sp.toString()
  }

  function backupUrl(type: string, tables?: string[]): string {
    const params = new URLSearchParams({ type })
    if (tables && tables.length) params.set('tables', tables.join(','))
    const base = API_BASE.endsWith('/') ? API_BASE.slice(0, -1) : API_BASE
    return `${base}/admin/backup.php?${params.toString()}`
  }

  return {
    // 仪表盘数据
    getDashboard() {
      return get('/admin/dashboard.php')
    },

    // 维护/闭站状态
    getMaintenance() {
      return get('/admin/maintenance.php')
    },

    toggleMaintenance(target: string, extra: Body = {}) {
      return post('/admin/maintenance.php', { action: 'toggle', target, ...extra })
    },

    // 站点全局配置（A-01）
    getSiteConfig() {
      return get('/admin/site_config.php')
    },

    updateSiteConfig(data: Body) {
      return post('/admin/site_config.php', data)
    },

    // 公告管理
    getAnnouncements() {
      return get('/announcement.php?action=all')
    },

    createAnnouncement(data: Body) {
      return post('/announcement.php', data)
    },

    updateAnnouncement(data: Body) {
      return request('/announcement.php', { method: 'PUT', body: data })
    },

    toggleAnnouncement(data: Body) {
      return request('/announcement.php', { method: 'PUT', body: data })
    },

    deleteAnnouncement(id: number | string) {
      return request('/announcement.php', { method: 'DELETE', body: { id } })
    },

    // 反馈管理
    getFeedbacks() {
      return get('/feedback.php?action=list')
    },

    getUnreadFeedbackCount() {
      return get('/feedback.php?action=unread_count')
    },

    markFeedbackRead(id: number | string) {
      return post('/feedback.php?action=read', { id })
    },

    // 用户管理
    getUsers(params: QueryParams = {}) {
      return get('/admin/users.php?' + qs(params))
    },

    updateUser(data: Body) {
      return post('/admin/users.php', { action: 'update_user', ...data })
    },

    deleteUser(id: number | string) {
      return post('/admin/users.php', { action: 'delete_user', user_id: id })
    },

    // 素材导出限免（管理员永久豁免，这里只管限时授权）
    getExportGrants(params: QueryParams = {}) {
      return get('/admin/export_grants.php?' + qs(params))
    },

    saveExportGrant(data: Body) {
      return post('/admin/export_grants.php', { action: 'grant', ...data })
    },

    revokeExportGrant(id: number | string) {
      return post('/admin/export_grants.php', { action: 'revoke', id })
    },

    // 知识库管理（含草稿）
    getKbEntries(params: QueryParams = {}) {
      return get('/admin/kb.php?' + qs(params))
    },

    getKbEntry(id: number | string) {
      return get('/admin/kb.php?id=' + id)
    },

    getKbMeta() {
      return get('/admin/kb.php?action=meta')
    },

    saveKbEntry(data: Body) {
      return post('/admin/kb.php', { action: 'save', ...data })
    },

    setKbStatus(id: number | string, status: 'draft' | 'published') {
      return post('/admin/kb.php', { action: 'status', id, status })
    },

    deleteKbEntry(id: number | string) {
      return post('/admin/kb.php', { action: 'delete', id })
    },

    // W8 Agent 控制台（读接口，观察者可看）
    getAgentConsole(params: QueryParams = {}) {
      return get('/admin/agent_console.php?' + qs(params))
    },
    getAgentRun(id: number | string) {
      return get('/admin/agent_console.php?action=run&id=' + id)
    },

    // 作品管理
    getArtworks(params: QueryParams = {}) {
      return get('/admin/artworks.php?' + qs(params))
    },

    getArtwork(id: number | string) {
      return get('/admin/artworks.php?id=' + id)
    },

    createArtwork(data: Body) {
      return post('/admin/artworks.php', data)
    },

    updateArtwork(data: Body) {
      return request('/admin/artworks.php', { method: 'PUT', body: data })
    },

    patchArtworkStatus(id: number | string, status: string) {
      return request('/admin/artworks.php', { method: 'PATCH', body: { id, status } })
    },

    deleteArtwork(id: number | string) {
      return request('/admin/artworks.php?id=' + id, { method: 'DELETE' })
    },

    reorderArtwork(id: number | string, direction: string) {
      return post('/admin/artworks.php', { action: 'reorder', id, direction })
    },

    deleteArtworkImage(id: number | string) {
      return request('/admin/artwork_images.php?id=' + id, { method: 'DELETE' })
    },

    addArtworkImage(data: Body) {
      return post('/admin/artwork_images.php', data)
    },

    // 素材评论管理
    getAssetComments(params: QueryParams = {}) {
      return get('/admin/asset_comments.php?' + qs(params))
    },

    patchAssetCommentStatus(id: number | string, status: string) {
      return request('/admin/asset_comments.php', { method: 'PATCH', body: { id, status } })
    },

    deleteAssetComment(id: number | string) {
      return request('/admin/asset_comments.php?id=' + id, { method: 'DELETE' })
    },

    // 素材投稿审核
    getAssetSubmissions(params: QueryParams = {}) {
      return get('/admin/asset_submissions.php?' + qs(params))
    },

    patchAssetSubmissionVerdict(id: number | string, verdict: 'approved' | 'rejected', reason = '') {
      return request('/admin/asset_submissions.php', {
        method: 'PATCH',
        body: { id, verdict, reason }
      })
    },

    deleteAssetSubmission(id: number | string) {
      return request('/admin/asset_submissions.php?id=' + id, { method: 'DELETE' })
    },

    // 素材管理（列表 / 上架 / 下架）
    getAssets(params: QueryParams = {}) {
      return get('/admin/assets.php?' + qs(params))
    },

    patchAssetStatus(id: number | string, status: 'published' | 'taken_down') {
      return request('/admin/assets.php', { method: 'PATCH', body: { id, status } })
    },

    // 采集源管理（列表 / 启停）
    getSources(params: QueryParams = {}) {
      return get('/admin/sources.php?' + qs(params))
    },

    patchSourceEnabled(id: number | string, enabled: 0 | 1) {
      return request('/admin/sources.php', { method: 'PATCH', body: { id, enabled } })
    },

    // 采集任务（列表 / 日志 / 入队 / 取消排队）
    getIngestJobs(params: QueryParams = {}) {
      return get('/admin/ingest.php?' + qs(params))
    },

    getIngestLogs(jobId: number | string) {
      return get('/admin/ingest.php?action=logs&job_id=' + jobId)
    },

    enqueueIngest(payload: { source_id: number | string; mode: string; target_limit: number }) {
      return post('/admin/ingest.php', { action: 'enqueue', ...payload })
    },

    cancelIngestJob(id: number | string) {
      return post('/admin/ingest.php', { action: 'cancel', id })
    },

    // 许可字典（列表 / 超管保存）
    getLicenses() {
      return get('/admin/licenses.php')
    },

    updateLicense(payload: {
      code: string
      name: string
      commercial_ok: boolean
      attribution_required: boolean
      share_alike: boolean
      redistribute_ok: boolean
      tier: number
      template: string
      sort_order: number
    }) {
      return post('/admin/licenses.php', { action: 'update', ...payload })
    },

    // 操作日志
    getLogs(params: QueryParams = {}) {
      return get('/admin/logs.php?' + qs(params))
    },

    // 操作类型分布（A-05 筛选下拉）
    getLogActions() {
      return get('/admin/logs.php?list_actions=1')
    },

    // 操作日志清理（均限超级管理员，服务端二次校验）
    purgeLogs(keepDays: number) {
      return post('/admin/logs.php', { action: 'purge', keep_days: keepDays })
    },

    purgeAllLogs() {
      return post('/admin/logs.php', { action: 'purge_all' })
    },

    // 邮件去向管理
    getMailLogs(params: QueryParams = {}) {
      return get('/admin/mail_logs.php?' + qs(params))
    },

    resendMail(id: number | string) {
      return post('/admin/mail_logs.php', { action: 'resend', id })
    },

    purgeMailLogs(keepDays: number) {
      return post('/admin/mail_logs.php', { action: 'purge', keep_days: keepDays })
    },

    purgeAllMailLogs() {
      return post('/admin/mail_logs.php', { action: 'purge_all' })
    },

    // 邮件日志 CSV 导出（完整 URL，供下载使用）
    mailLogsExportUrl(params: QueryParams = {}): string {
      const base = API_BASE.endsWith('/') ? API_BASE.slice(0, -1) : API_BASE
      return `${base}/admin/mail_logs.php?${qs({ export: '1', ...params })}`
    },

    // 访问日志管理
    getVisitLogs(params: QueryParams = {}) {
      return get('/admin/visit_logs.php?' + qs(params))
    },

    purgeVisitLogs(keepDays: number) {
      return post('/admin/visit_logs.php', { action: 'purge', keep_days: keepDays })
    },

    purgeAllVisitLogs() {
      return post('/admin/visit_logs.php', { action: 'purge_all' })
    },

    // 访问日志 CSV 导出（完整 URL，供下载使用）
    visitLogsExportUrl(params: QueryParams = {}): string {
      const base = API_BASE.endsWith('/') ? API_BASE.slice(0, -1) : API_BASE
      return `${base}/admin/visit_logs.php?${qs({ export: '1', ...params })}`
    },

    // 数据备份导出（A-08）
    backupUrl,
    backupTables: ['users', 'artworks', 'artwork_images', 'comments', 'announcements', 'confessions', 'moods', 'feedback', 'page_visits', 'admin_logs', 'changelog'],

    // 前台导航管理（A-02）
    getNavConfig() {
      return get('/admin/nav_config.php')
    },

    addNavItem(data: Body) {
      return post('/admin/nav_config.php', { action: 'add', ...data })
    },

    updateNavItem(data: Body) {
      return post('/admin/nav_config.php', { action: 'update', ...data })
    },

    deleteNavItem(id: number | string) {
      return post('/admin/nav_config.php', { action: 'delete', id })
    },

    moveNavItem(id: number | string, direction: string) {
      return post('/admin/nav_config.php', { action: 'move', id, direction })
    },

    // 日志管理（changelog）
    getChangelogs(params: QueryParams = {}) {
      return get('/admin/changelog.php?' + qs(params))
    },

    getChangelog(id: number | string) {
      return get('/admin/changelog.php?id=' + id)
    },

    createChangelog(data: Body) {
      return post('/admin/changelog.php', data)
    },

    updateChangelog(data: Body) {
      return request('/admin/changelog.php', { method: 'PUT', body: data })
    },

    patchChangelogStatus(id: number | string, isActive: number | boolean) {
      return request('/admin/changelog.php', { method: 'PATCH', body: { id, is_active: isActive } })
    },

    deleteChangelog(id: number | string) {
      return request('/admin/changelog.php?id=' + id, { method: 'DELETE' })
    },

    // 麻将管理
    getMahjongOverview() {
      return get('/admin/mahjong.php?action=overview')
    },

    getMahjongRooms(params: QueryParams = {}) {
      return get('/admin/mahjong.php?action=rooms&' + qs(params))
    },

    getMahjongPlayers(roomId: number | string) {
      return get('/admin/mahjong.php?action=players&room_id=' + encodeURIComponent(String(roomId)))
    },

    getMahjongGames(params: QueryParams = {}) {
      return get('/admin/mahjong.php?action=games&' + qs(params))
    },

    getMahjongUsers(params: QueryParams = {}) {
      return get('/admin/mahjong.php?action=users&' + qs(params))
    },

    closeMahjongRoom(roomId: number | string) {
      return post('/admin/mahjong.php', { action: 'close_room', room_id: roomId })
    },

    resetMahjongBeans(uid: number | string, beans: number) {
      return post('/admin/mahjong.php', { action: 'reset_beans', uid, beans })
    },

    // 作品分类/标签（A-03）
    getCategories() {
      return get('/admin/taxonomy.php?type=categories')
    },

    getTagCloud() {
      return get('/admin/taxonomy.php?type=tags')
    },

    addCategory(name: string) {
      return post('/admin/taxonomy.php', { action: 'add', name })
    },

    renameCategory(oldName: string, newName: string) {
      return post('/admin/taxonomy.php', { action: 'rename', old_name: oldName, new_name: newName })
    },

    deleteCategory(name: string, fallback = '其他') {
      return post('/admin/taxonomy.php', { action: 'delete', name, fallback })
    },

    // ---- 标签（规范池）：与分类同一套词表，投稿页据此提供可选项 ----
    addTag(name: string) {
      return post('/admin/taxonomy.php', { action: 'add_tag', name })
    },

    renameTag(oldName: string, newName: string) {
      return post('/admin/taxonomy.php', { action: 'rename_tag', old_name: oldName, new_name: newName })
    },

    /** strip=true 时同时从作品上移除该标签；默认仅移出规范池 */
    deleteTag(name: string, strip = false) {
      return post('/admin/taxonomy.php', { action: 'delete_tag', name, strip })
    },

    // 通用上传
    uploadFile(formData: FormData) {
      return post('/admin/upload.php', formData)
    },

    // 文件媒体库（A-07）
    getMedia(type: string) {
      return get(`/admin/media.php?type=${type}`)
    },

    deleteMedia(url: string) {
      return request(`/admin/media.php?url=${encodeURIComponent(url)}`, { method: 'DELETE' })
    },

    deleteMediaBatch(urls: string[]) {
      return request(`/admin/media.php?urls=${encodeURIComponent(urls.join('|'))}`, { method: 'DELETE' })
    },

    // 首页轮播管理（A-04）
    getBanners() {
      return get('/admin/banners.php')
    },

    addBanner(data: Body) {
      return post('/admin/banners.php', { action: 'add', ...data })
    },

    updateBanner(data: Body) {
      return post('/admin/banners.php', { action: 'update', ...data })
    },

    deleteBanner(id: number | string) {
      return post('/admin/banners.php', { action: 'delete', id })
    },

    toggleBanner(id: number | string) {
      return post('/admin/banners.php', { action: 'toggle', id })
    },

    moveBanner(id: number | string, direction: string) {
      return post('/admin/banners.php', { action: 'move', id, direction })
    },

    // 小页面卡片管理（extra_pages）
    getExtraPages(params: QueryParams = {}) {
      return get('/admin/extra_pages.php?' + qs(params))
    },

    getExtraPage(id: number | string) {
      return get('/admin/extra_pages.php?id=' + id)
    },

    createExtraPage(data: Body) {
      return post('/admin/extra_pages.php', data)
    },

    updateExtraPage(data: Body) {
      return request('/admin/extra_pages.php', { method: 'PUT', body: data })
    },

    patchExtraPageStatus(id: number | string, isActive: number | boolean) {
      return request('/admin/extra_pages.php', { method: 'PATCH', body: { id, is_active: isActive } })
    },

    deleteExtraPage(id: number | string) {
      return request('/admin/extra_pages.php?id=' + id, { method: 'DELETE' })
    },

    // 投稿审核（submissions：作品 + 外链小页面）
    getSubmissions(params: QueryParams = {}) {
      return get('/admin/submissions.php?' + qs(params))
    },

    getSubmission(id: number | string) {
      return get('/admin/submissions.php?id=' + id)
    },

    reviewSubmission(id: number | string, verdict: string, reason = '') {
      return request('/admin/submissions.php', { method: 'PATCH', body: { id, verdict, reason } })
    },

    rerunAiSubmission(id: number | string) {
      return post('/admin/submissions.php', { action: 're_ai', id })
    },

    // P0-8：人工采纳 AI 图片理解产出的简介/标签，写入投稿 payload（唯一写路径=人工点击）
    applySubmissionMeta(id: number | string, meta: { description?: string; tags?: string[] } = {}) {
      return post('/admin/submissions.php', {
        action: 'apply_meta',
        id: Number(id) || 0,
        description: meta.description || '',
        tags: Array.isArray(meta.tags) ? meta.tags : []
      })
    },

    deleteSubmission(id: number | string) {
      return request('/admin/submissions.php?id=' + id, { method: 'DELETE' })
    },

    // ---- AI Agent（W5 · P0-3 投稿审核 Agent / P0-4 策展 Agent）----
    // 该端点与 ai-proxy.php / ai_writer.php 同构，是 SSE 流式端点：必须由视图层用
    // streamAiRequest(path, body, {...}) 消费。切勿用上面的 post()/request()：它们内部
    // `await res.json()` 会把整个事件流当 JSON 一次性吞掉（口径见 useAi.js 的同类注释）。
    // 故此处只导出「端点路径 + 请求体构造」，不封装成 Promise 方法。
    aiAgentPath: '/admin/ai_agent.php',

    /* 单件投稿审核：后端产出 { verdict, confidence, reasons[], notes }，仅作建议，绝不改库 */
    buildModerationBody(id: number | string) {
      return { action: 'moderation', id: Number(id) || 0 }
    },

    /* 批量策展：后端产出可一键采纳的策展方案卡片（theme/plan/notes），管理员确认后才落地 */
    buildCurationBody(ids: Array<number | string>) {
      const list = Array.isArray(ids) ? ids.map((n) => Number(n)).filter((n) => n > 0) : []
      return { action: 'curation', ids: list }
    }
  }
}
