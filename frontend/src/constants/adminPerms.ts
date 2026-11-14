// A-09：后台可写模块常量（与后端 api/config.php ADMIN_MODULES 保持一致）
export const ADMIN_MODULES: Record<string, string> = {
  users: '用户管理',
  mail: '邮件管理',
  visits: '访问日志',
  artworks: '素材管理',
  categories: '素材分类',
  comments: '素材评论',
  feedback: '反馈管理',
  announcements: '公告管理',
  changelog: '日志管理',
  mahjong: '麻将管理',
  maintenance: '维护管理',
  config: '站点配置',
  nav: '导航管理',
  backup: '数据备份',
  media: '媒体库',
  banners: '轮播管理',
  ai: 'AI 文案助手',
  extras: '小玩意管理',
  review: '素材投稿',
  export: '导出限免',
  kb: '知识库'
}
