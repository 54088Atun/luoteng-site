import { useApi } from '@/composables/useApi.js'

// 与 useApi 相同的 API 基础路径（导出 Blob 时需拼出完整 URL）
const API_BASE = import.meta.env.VITE_API_BASE_URL || '/api'

export function useAdminApi() {
  const { get, post, request } = useApi()

  function qs(params) {
    return new URLSearchParams(params).toString()
  }

  function backupUrl(type, tables) {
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

    // 数据大屏（只读统计：visit_logs 全站浏览流 + 内容趋势 + AI 用量）
    getBigScreen() {
      return get('/admin/bigscreen.php')
    },

    // 维护/闭站状态
    getMaintenance() {
      return get('/admin/maintenance.php')
    },

    toggleMaintenance(target, extra = {}) {
      return post('/admin/maintenance.php', { action: 'toggle', target, ...extra })
    },

    // 站点全局配置（A-01）
    getSiteConfig() {
      return get('/admin/site_config.php')
    },

    updateSiteConfig(data) {
      return post('/admin/site_config.php', data)
    },

    // 公告管理
    getAnnouncements() {
      return get('/announcement.php?action=all')
    },

    createAnnouncement(data) {
      return post('/announcement.php', data)
    },

    updateAnnouncement(data) {
      return request('/announcement.php', { method: 'PUT', body: data })
    },

    toggleAnnouncement(data) {
      return request('/announcement.php', { method: 'PUT', body: data })
    },

    deleteAnnouncement(id) {
      return request('/announcement.php', { method: 'DELETE', body: { id } })
    },

    // 反馈管理
    getFeedbacks() {
      return get('/feedback.php?action=list')
    },

    getUnreadFeedbackCount() {
      return get('/feedback.php?action=unread_count')
    },

    markFeedbackRead(id) {
      return post('/feedback.php?action=read', { id })
    },

    // 用户管理
    getUsers(params = {}) {
      return get('/admin/users.php?' + qs(params))
    },

    updateUser(data) {
      return post('/admin/users.php', { action: 'update_user', ...data })
    },

    deleteUser(id) {
      return post('/admin/users.php', { action: 'delete_user', user_id: id })
    },

    // 作品管理
    getArtworks(params = {}) {
      return get('/admin/artworks.php?' + qs(params))
    },

    getArtwork(id) {
      return get('/admin/artworks.php?id=' + id)
    },

    createArtwork(data) {
      return post('/admin/artworks.php', data)
    },

    updateArtwork(data) {
      return request('/admin/artworks.php', { method: 'PUT', body: data })
    },

    patchArtworkStatus(id, status) {
      return request('/admin/artworks.php', { method: 'PATCH', body: { id, status } })
    },

    deleteArtwork(id) {
      return request('/admin/artworks.php?id=' + id, { method: 'DELETE' })
    },

    reorderArtwork(id, direction) {
      return post('/admin/artworks.php', { action: 'reorder', id, direction })
    },

    deleteArtworkImage(id) {
      return request('/admin/artwork_images.php?id=' + id, { method: 'DELETE' })
    },

    addArtworkImage(data) {
      return post('/admin/artwork_images.php', data)
    },

    // 评论管理
    getComments(params = {}) {
      return get('/admin/comments.php?' + qs(params))
    },

    patchCommentStatus(id, status) {
      return request('/admin/comments.php', { method: 'PATCH', body: { id, status } })
    },

    deleteComment(id) {
      return request('/admin/comments.php?id=' + id, { method: 'DELETE' })
    },

    // 操作日志
    getLogs(params = {}) {
      return get('/admin/logs.php?' + qs(params))
    },

    // 操作类型分布（A-05 筛选下拉）
    getLogActions() {
      return get('/admin/logs.php?list_actions=1')
    },

    // 操作日志清理（均限超级管理员，服务端二次校验）
    purgeLogs(keepDays) {
      return post('/admin/logs.php', { action: 'purge', keep_days: keepDays })
    },

    purgeAllLogs() {
      return post('/admin/logs.php', { action: 'purge_all' })
    },

    // 邮件去向管理
    getMailLogs(params = {}) {
      return get('/admin/mail_logs.php?' + qs(params))
    },

    resendMail(id) {
      return post('/admin/mail_logs.php', { action: 'resend', id })
    },

    purgeMailLogs(keepDays) {
      return post('/admin/mail_logs.php', { action: 'purge', keep_days: keepDays })
    },

    purgeAllMailLogs() {
      return post('/admin/mail_logs.php', { action: 'purge_all' })
    },

    // 邮件日志 CSV 导出（完整 URL，供下载使用）
    mailLogsExportUrl(params = {}) {
      const base = API_BASE.endsWith('/') ? API_BASE.slice(0, -1) : API_BASE
      return `${base}/admin/mail_logs.php?${qs({ export: '1', ...params })}`
    },

    // 访问日志管理
    getVisitLogs(params = {}) {
      return get('/admin/visit_logs.php?' + qs(params))
    },

    purgeVisitLogs(keepDays) {
      return post('/admin/visit_logs.php', { action: 'purge', keep_days: keepDays })
    },

    purgeAllVisitLogs() {
      return post('/admin/visit_logs.php', { action: 'purge_all' })
    },

    // 访问日志 CSV 导出（完整 URL，供下载使用）
    visitLogsExportUrl(params = {}) {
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

    addNavItem(data) {
      return post('/admin/nav_config.php', { action: 'add', ...data })
    },

    updateNavItem(data) {
      return post('/admin/nav_config.php', { action: 'update', ...data })
    },

    deleteNavItem(id) {
      return post('/admin/nav_config.php', { action: 'delete', id })
    },

    moveNavItem(id, direction) {
      return post('/admin/nav_config.php', { action: 'move', id, direction })
    },

    // 日志管理（changelog）
    getChangelogs(params = {}) {
      return get('/admin/changelog.php?' + qs(params))
    },

    getChangelog(id) {
      return get('/admin/changelog.php?id=' + id)
    },

    createChangelog(data) {
      return post('/admin/changelog.php', data)
    },

    updateChangelog(data) {
      return request('/admin/changelog.php', { method: 'PUT', body: data })
    },

    patchChangelogStatus(id, is_active) {
      return request('/admin/changelog.php', { method: 'PATCH', body: { id, is_active } })
    },

    deleteChangelog(id) {
      return request('/admin/changelog.php?id=' + id, { method: 'DELETE' })
    },

    // 麻将管理
    getMahjongOverview() {
      return get('/admin/mahjong.php?action=overview')
    },

    getMahjongRooms(params = {}) {
      return get('/admin/mahjong.php?action=rooms&' + qs(params))
    },

    getMahjongPlayers(roomId) {
      return get('/admin/mahjong.php?action=players&room_id=' + encodeURIComponent(roomId))
    },

    getMahjongGames(params = {}) {
      return get('/admin/mahjong.php?action=games&' + qs(params))
    },

    getMahjongUsers(params = {}) {
      return get('/admin/mahjong.php?action=users&' + qs(params))
    },

    closeMahjongRoom(roomId) {
      return post('/admin/mahjong.php', { action: 'close_room', room_id: roomId })
    },

    resetMahjongBeans(uid, beans) {
      return post('/admin/mahjong.php', { action: 'reset_beans', uid, beans })
    },

    // 作品分类/标签（A-03）
    getCategories() {
      return get('/admin/taxonomy.php?type=categories')
    },

    getTagCloud() {
      return get('/admin/taxonomy.php?type=tags')
    },

    addCategory(name) {
      return post('/admin/taxonomy.php', { action: 'add', name })
    },

    renameCategory(oldName, newName) {
      return post('/admin/taxonomy.php', { action: 'rename', old_name: oldName, new_name: newName })
    },

    deleteCategory(name, fallback = '其他') {
      return post('/admin/taxonomy.php', { action: 'delete', name, fallback })
    },

    // ---- 标签（规范池）：与分类同一套词表，投稿页据此提供可选项 ----
    addTag(name) {
      return post('/admin/taxonomy.php', { action: 'add_tag', name })
    },

    renameTag(oldName, newName) {
      return post('/admin/taxonomy.php', { action: 'rename_tag', old_name: oldName, new_name: newName })
    },

    /** strip=true 时同时从作品上移除该标签；默认仅移出规范池 */
    deleteTag(name, strip = false) {
      return post('/admin/taxonomy.php', { action: 'delete_tag', name, strip })
    },

    // 通用上传
    uploadFile(formData) {
      return post('/admin/upload.php', formData)
    },

    // 文件媒体库（A-07）
    getMedia(type) {
      return get(`/admin/media.php?type=${type}`)
    },

    deleteMedia(url) {
      return request(`/admin/media.php?url=${encodeURIComponent(url)}`, { method: 'DELETE' })
    },

    deleteMediaBatch(urls) {
      return request(`/admin/media.php?urls=${encodeURIComponent(urls.join('|'))}`, { method: 'DELETE' })
    },

    // 首页轮播管理（A-04）
    getBanners() {
      return get('/admin/banners.php')
    },

    addBanner(data) {
      return post('/admin/banners.php', { action: 'add', ...data })
    },

    updateBanner(data) {
      return post('/admin/banners.php', { action: 'update', ...data })
    },

    deleteBanner(id) {
      return post('/admin/banners.php', { action: 'delete', id })
    },

    toggleBanner(id) {
      return post('/admin/banners.php', { action: 'toggle', id })
    },

    moveBanner(id, direction) {
      return post('/admin/banners.php', { action: 'move', id, direction })
    },

    // 小页面卡片管理（extra_pages）
    getExtraPages(params = {}) {
      return get('/admin/extra_pages.php?' + qs(params))
    },

    getExtraPage(id) {
      return get('/admin/extra_pages.php?id=' + id)
    },

    createExtraPage(data) {
      return post('/admin/extra_pages.php', data)
    },

    updateExtraPage(data) {
      return request('/admin/extra_pages.php', { method: 'PUT', body: data })
    },

    patchExtraPageStatus(id, is_active) {
      return request('/admin/extra_pages.php', { method: 'PATCH', body: { id, is_active } })
    },

    deleteExtraPage(id) {
      return request('/admin/extra_pages.php?id=' + id, { method: 'DELETE' })
    },

    // 投稿审核（submissions：作品 + 外链小页面）
    getSubmissions(params = {}) {
      return get('/admin/submissions.php?' + qs(params))
    },

    getSubmission(id) {
      return get('/admin/submissions.php?id=' + id)
    },

    reviewSubmission(id, verdict, reason = '') {
      return request('/admin/submissions.php', { method: 'PATCH', body: { id, verdict, reason } })
    },

    rerunAiSubmission(id) {
      return post('/admin/submissions.php', { action: 're_ai', id })
    },

    // P0-8：人工采纳 AI 图片理解产出的简介/标签，写入投稿 payload（唯一写路径=人工点击）
    applySubmissionMeta(id, meta = {}) {
      return post('/admin/submissions.php', {
        action: 'apply_meta',
        id: Number(id) || 0,
        description: meta.description || '',
        tags: Array.isArray(meta.tags) ? meta.tags : []
      })
    },

    deleteSubmission(id) {
      return request('/admin/submissions.php?id=' + id, { method: 'DELETE' })
    },

    // ---- AI Agent（W5 · P0-3 投稿审核 Agent / P0-4 策展 Agent）----
    // 该端点与 ai-proxy.php / ai_writer.php 同构，是 SSE 流式端点：必须由视图层用
    // streamAiRequest(path, body, {...}) 消费。切勿用上面的 post()/request()——它们内部
    // `await res.json()` 会把整个事件流当 JSON 一次性吞掉（口径见 useAi.js 的同类注释）。
    // 故此处只导出「端点路径 + 请求体构造」，不封装成 Promise 方法。
    aiAgentPath: '/admin/ai_agent.php',

    /* 单件投稿审核：后端产出 { verdict, confidence, reasons[], notes }，仅作建议，绝不改库 */
    buildModerationBody(id) {
      return { action: 'moderation', id: Number(id) || 0 }
    },

    /* 批量策展：后端产出可一键采纳的策展方案卡片（theme/plan/notes），管理员确认后才落地 */
    buildCurationBody(ids) {
      const list = Array.isArray(ids) ? ids.map((n) => Number(n)).filter((n) => n > 0) : []
      return { action: 'curation', ids: list }
    }
  }
}
