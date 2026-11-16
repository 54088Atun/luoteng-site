import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useMaintenance } from '@/composables/useMaintenance'
import HomeView from '@/views/HomeView.vue'

// 前台页面统一懒加载：首屏只留首页与全局壳（NavBar / 布局 / 弹窗），
// 其余路由各自成块。KbDetailView 依赖 marked + DOMPurify，静态导入会把
// 它们塞进首屏 chunk（实测首屏 JS gzip ≈ 200KB，目标 ≤180KB）。
const AssetsView = () => import('@/views/AssetsView.vue')
const AssetDetailView = () => import('@/views/AssetDetailView.vue')
const AssetSubmitView = () => import('@/views/AssetSubmitView.vue')
const KbListView = () => import('@/views/KbListView.vue')
const KbDetailView = () => import('@/views/KbDetailView.vue')
const AssistantView = () => import('@/views/AssistantView.vue')
const ContactView = () => import('@/views/ContactView.vue')
const ExtrasView = () => import('@/views/ExtrasView.vue')
const ConfessionView = () => import('@/views/ConfessionView.vue')
const MoodboardView = () => import('@/views/MoodboardView.vue')
const FortuneView = () => import('@/views/FortuneView.vue')
const LuckMeterView = () => import('@/views/LuckMeterView.vue')
const MahjongCountdownView = () => import('@/views/MahjongCountdownView.vue')
const RainView = () => import('@/views/RainView.vue')
const SecretView = () => import('@/views/SecretView.vue')
const MessagesView = () => import('@/views/MessagesView.vue')
const ProfileView = () => import('@/views/ProfileView.vue')
const UserPublicView = () => import('@/views/UserPublicView.vue')
const MyCollectionsView = () => import('@/views/MyCollectionsView.vue')
const GameCenterView = () => import('@/views/GameCenterView.vue')
const GamePlayerView = () => import('@/views/GamePlayerView.vue')
const ChangelogView = () => import('@/views/ChangelogView.vue')
const MahjongLobbyView = () => import('@/views/mahjong/MahjongLobbyView.vue')
const MahjongRoomView = () => import('@/views/mahjong/MahjongRoomView.vue')
const MahjongGameView = () => import('@/views/mahjong/MahjongGameView.vue')
const NotFoundView = () => import('@/views/NotFoundView.vue')
const MaintenanceView = () => import('@/views/MaintenanceView.vue')
const ForgotPasswordView = () => import('@/views/ForgotPasswordView.vue')
const ResetPasswordView = () => import('@/views/ResetPasswordView.vue')
const VerifyEmailView = () => import('@/views/VerifyEmailView.vue')
const BindEmailView = () => import('@/views/BindEmailView.vue')

// 后台（含 AdminLayout 壳）全部懒加载：ECharts、Element Plus 管理视图代码移出首屏 chunk
const AdminLayout = () => import('@/layouts/AdminLayout.vue')
const AdminLoginView = () => import('@/views/admin/AdminLoginView.vue')
const AdminDashboardView = () => import('@/views/admin/AdminDashboardView.vue')
const AdminMaintenanceView = () => import('@/views/admin/AdminMaintenanceView.vue')
const AdminAnnouncementView = () => import('@/views/admin/AdminAnnouncementView.vue')
const AdminUsersView = () => import('@/views/admin/AdminUsersView.vue')
const AdminMailLogsView = () => import('@/views/admin/AdminMailLogsView.vue')
const AdminVisitLogsView = () => import('@/views/admin/AdminVisitLogsView.vue')
const AdminCommentsView = () => import('@/views/admin/AdminCommentsView.vue')
const AdminLogsView = () => import('@/views/admin/AdminLogsView.vue')
const AdminFeedbackView = () => import('@/views/admin/AdminFeedbackView.vue')
const AdminChangelogView = () => import('@/views/admin/AdminChangelogView.vue')
const AdminMahjongView = () => import('@/views/admin/AdminMahjongView.vue')
const AdminConfigView = () => import('@/views/admin/AdminConfigView.vue')
const AdminCategoriesView = () => import('@/views/admin/AdminCategoriesView.vue')
const AdminBackupView = () => import('@/views/admin/AdminBackupView.vue')
const AdminNavView = () => import('@/views/admin/AdminNavView.vue')
const AdminMediaView = () => import('@/views/admin/AdminMediaView.vue')
const AdminBannersView = () => import('@/views/admin/AdminBannersView.vue')
const AdminExtraPagesView = () => import('@/views/admin/AdminExtraPagesView.vue')
const AdminAssetSubmissionsView = () => import('@/views/admin/AdminAssetSubmissionsView.vue')
const AdminAgentView = () => import('@/views/admin/AdminAgentView.vue')

// 自定义路由元信息（meta）字段：统一声明，避免各页面各自 as any
declare module 'vue-router' {
  interface RouteMeta {
    title?: string
    maintenanceKey?: string
    requiresAuth?: boolean
    requiresVerifiedEmail?: boolean
    requiresAdmin?: boolean
    layout?: string | null
  }
}

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'Home',
    component: HomeView,
    meta: { title: '陆筒分享 · 开放许可的素材与知识库' }
  },
  {
    path: '/assets',
    name: 'Assets',
    component: AssetsView,
    meta: { title: '素材库 - 陆筒分享' }
  },
  // 旧路径兼容（改版方案 §2.3）：画廊 / 作品详情 / 投稿已并入素材库与投稿页
  { path: '/index.html', redirect: '/' },
  { path: '/gallery', redirect: '/assets' },
  { path: '/upload', redirect: '/assets/submit' },
  { path: '/artwork/:id', redirect: (to) => `/assets/${String(to.params.id)}` },
  {
    path: '/assets/submit',
    name: 'AssetSubmit',
    component: AssetSubmitView,
    meta: {
      title: '投稿素材 - 陆筒分享',
      requiresAuth: true,
      requiresVerifiedEmail: true
    }
  },
  {
    path: '/assets/:id',
    name: 'AssetDetail',
    component: AssetDetailView,
    meta: { title: '素材详情 - 陆筒分享' }
  },
  {
    path: '/kb',
    name: 'KbList',
    component: KbListView,
    meta: { title: '知识库 - 陆筒分享' }
  },
  {
    path: '/kb/:id',
    name: 'KbDetail',
    component: KbDetailView,
    meta: { title: '知识条目 - 陆筒分享' }
  },
  {
    path: '/assistant',
    name: 'Assistant',
    component: AssistantView,
    meta: { title: '小筒助手 - 陆筒分享' }
  },
  {
    path: '/pricing',
    name: 'Pricing',
    component: () => import('@/views/PricingView.vue'),
    meta: { title: '会员与额度 - 陆筒分享' }
  },
  {
    path: '/complaint',
    name: 'Complaint',
    component: () => import('@/views/ComplaintView.vue'),
    meta: { title: '版权与内容投诉 - 陆筒分享' }
  },
  {
    path: '/contact',
    name: 'Contact',
    component: ContactView,
    meta: { title: '联系我们 - 陆筒分享', maintenanceKey: 'contact' }
  },
  {
    path: '/extras',
    name: 'Extras',
    component: ExtrasView,
    meta: { title: '小玩意 - 陆筒分享', maintenanceKey: 'extras' }
  },
  {
    path: '/messages',
    name: 'Messages',
    component: MessagesView,
    meta: { title: '我的消息 - 陆筒分享', requiresAuth: true }
  },
  {
    path: '/extras/confession',
    name: 'Confession',
    component: ConfessionView,
    meta: { title: '告白墙 - 陆筒分享', maintenanceKey: 'confession' }
  },
  {
    path: '/extras/moodboard',
    name: 'Moodboard',
    component: MoodboardView,
    meta: { title: '心情板 - 陆筒分享', maintenanceKey: 'moodboard' }
  },
  {
    path: '/extras/fortune',
    name: 'Fortune',
    component: FortuneView,
    meta: { title: '每日一筒 - 陆筒分享', maintenanceKey: 'fortune', requiresAuth: true }
  },
  {
    path: '/extras/luck-meter',
    name: 'LuckMeter',
    component: LuckMeterView,
    meta: { title: '牌运测试 - 陆筒分享', maintenanceKey: 'spicy-meter', requiresAuth: true }
  },
  {
    path: '/extras/countdown',
    name: 'MahjongCountdown',
    component: MahjongCountdownView,
    meta: { title: '摸牌倒计时 - 陆筒分享', maintenanceKey: 'clock', requiresAuth: true }
  },
  {
    path: '/extras/rain',
    name: 'Rain',
    component: RainView,
    meta: { title: '听雨 - 陆筒分享', maintenanceKey: 'rain', requiresAuth: true }
  },
  {
    path: '/extras/secret',
    name: 'Secret',
    component: SecretView,
    meta: { title: '你发现了秘密 - 陆筒分享', maintenanceKey: 'secret', requiresAuth: true }
  },
  {
    path: '/profile',
    name: 'Profile',
    component: ProfileView,
    meta: { title: '个人中心 - 陆筒分享', maintenanceKey: 'profile' }
  },
  {
    path: '/profile/collections',
    name: 'MyCollections',
    component: MyCollectionsView,
    meta: { title: '我的互动 - 陆筒分享', maintenanceKey: 'profile', requiresAuth: true }
  },
  {
    path: '/user/:id',
    name: 'UserPublic',
    component: UserPublicView,
    meta: { title: '作者主页 - 陆筒分享' }
  },
  {
    path: '/games',
    name: 'Games',
    component: GameCenterView,
    meta: { title: '小游戏合集 - 陆筒分享', maintenanceKey: 'games' }
  },
  {
    path: '/games/:id',
    name: 'GamePlayer',
    component: GamePlayerView,
    meta: { title: '游戏中 - 陆筒分享', maintenanceKey: 'games' }
  },
  {
    path: '/games/mahjong',
    name: 'MahjongLobby',
    component: MahjongLobbyView,
    meta: { title: '麻将大厅 - 陆筒分享', requiresAuth: true, maintenanceKey: 'mahjong' }
  },
  {
    path: '/games/mahjong/room/:roomId',
    name: 'MahjongRoom',
    component: MahjongRoomView,
    meta: { title: '麻将房间 - 陆筒分享', requiresAuth: true, maintenanceKey: 'mahjong' }
  },
  {
    path: '/games/mahjong/game/:roomId',
    name: 'MahjongGame',
    component: MahjongGameView,
    meta: { title: '麻将对局 - 陆筒分享', requiresAuth: true, maintenanceKey: 'mahjong' }
  },
  {
    path: '/changelog',
    name: 'Changelog',
    component: ChangelogView,
    meta: { title: '更新日志 - 陆筒分享', maintenanceKey: 'changelog' }
  },
  // 内容与隐私说明（静态政策页）：懒加载，不进首屏包；不受维护开关拦截，必须始终可达
  {
    path: '/privacy',
    name: 'Privacy',
    component: () => import('@/views/PrivacyView.vue'),
    meta: { title: '内容与隐私说明 - 陆筒分享' }
  },
  {
    path: '/maintenance',
    name: 'Maintenance',
    component: MaintenanceView,
    meta: { title: '网站维护中 - 陆筒分享', layout: null }
  },
  // ---- 邮箱验证 / 找回密码（公开或半公开页面） ----
  {
    path: '/forgot-password',
    name: 'ForgotPassword',
    component: ForgotPasswordView,
    meta: { title: '忘记密码 - 陆筒分享' }
  },
  {
    path: '/reset-password',
    name: 'ResetPassword',
    component: ResetPasswordView,
    meta: { title: '重置密码 - 陆筒分享' }
  },
  {
    path: '/verify-email',
    name: 'VerifyEmail',
    component: VerifyEmailView,
    meta: { title: '邮箱验证 - 陆筒分享' }
  },
  {
    path: '/bind-email',
    name: 'BindEmail',
    component: BindEmailView,
    meta: { title: '绑定邮箱 - 陆筒分享', requiresAuth: true }
  },
  {
    path: '/admin/login',
    name: 'AdminLogin',
    component: AdminLoginView,
    meta: { title: '管理后台登录 - 陆筒分享', layout: null }
  },
  {
    path: '/admin',
    component: AdminLayout,
    meta: { requiresAdmin: true, layout: null, title: '管理后台 - 陆筒分享' },
    children: [
      {
        path: '',
        redirect: '/admin/dashboard'
      },
      {
        path: 'dashboard',
        name: 'AdminDashboard',
        component: AdminDashboardView,
        meta: { title: '数据概览 - 管理后台' }
      },
      {
        path: 'maintenance',
        name: 'AdminMaintenance',
        component: AdminMaintenanceView,
        meta: { title: '维护管理 - 管理后台' }
      },
      {
        path: 'announcement',
        name: 'AdminAnnouncement',
        component: AdminAnnouncementView,
        meta: { title: '公告管理 - 管理后台' }
      },
      {
        path: 'users',
        name: 'AdminUsers',
        component: AdminUsersView,
        meta: { title: '用户管理 - 管理后台' }
      },
      {
        path: 'mail-logs',
        name: 'AdminMailLogs',
        component: AdminMailLogsView,
        meta: { title: '邮件去向管理 - 管理后台' }
      },
      {
        path: 'visit-logs',
        name: 'AdminVisitLogs',
        component: AdminVisitLogsView,
        meta: { title: '访问日志管理 - 管理后台' }
      },
      {
        path: 'artworks',
        name: 'AdminArtworks',
        component: () => import('@/views/admin/AdminAssetsView.vue'),
        meta: { title: '素材管理 - 管理后台' }
      },
      {
        path: 'sources',
        name: 'AdminSources',
        component: () => import('@/views/admin/AdminSourcesView.vue'),
        meta: { title: '采集源管理 - 管理后台' }
      },
      {
        path: 'ingest',
        name: 'AdminIngest',
        component: () => import('@/views/admin/AdminIngestView.vue'),
        meta: { title: '采集任务 - 管理后台' }
      },
      {
        path: 'licenses',
        name: 'AdminLicenses',
        component: () => import('@/views/admin/AdminLicensesView.vue'),
        meta: { title: '许可字典 - 管理后台' }
      },
      {
        path: 'categories',
        name: 'AdminCategories',
        component: AdminCategoriesView,
        meta: { title: '分类标签 - 管理后台' }
      },
      {
        path: 'comments',
        name: 'AdminComments',
        component: AdminCommentsView,
        meta: { title: '评论管理 - 管理后台' }
      },
      {
        path: 'logs',
        name: 'AdminLogs',
        component: AdminLogsView,
        meta: { title: '操作日志 - 管理后台' }
      },
      {
        path: 'feedback',
        name: 'AdminFeedback',
        component: AdminFeedbackView,
        meta: { title: '反馈管理 - 管理后台' }
      },
      {
        path: 'changelog',
        name: 'AdminChangelog',
        component: AdminChangelogView,
        meta: { title: '日志管理 - 管理后台' }
      },
      {
        path: 'mahjong',
        name: 'AdminMahjong',
        component: AdminMahjongView,
        meta: { title: '麻将管理 - 管理后台' }
      },
      {
        path: 'export-quota',
        name: 'AdminExportQuota',
        component: () => import('@/views/admin/AdminExportQuotaView.vue'),
        meta: { title: '导出限免 - 管理后台' }
      },
      {
        path: 'kb',
        name: 'AdminKb',
        component: () => import('@/views/admin/AdminKbView.vue'),
        meta: { title: '知识库管理 - 管理后台' }
      },
      {
        path: 'agent',
        name: 'AdminAgent',
        component: AdminAgentView,
        meta: { title: '筒长 Agent - 管理后台' }
      },
      {
        path: 'billing',
        name: 'AdminBilling',
        component: () => import('@/views/admin/AdminBillingView.vue'),
        meta: { title: '会员与订单 - 管理后台' }
      },
      {
        path: 'complaints',
        name: 'AdminComplaints',
        component: () => import('@/views/admin/AdminComplaintsView.vue'),
        meta: { title: '投诉工单 - 管理后台' }
      },
      {
        path: 'config',
        name: 'AdminConfig',
        component: AdminConfigView,
        meta: { title: '站点配置 - 管理后台' }
      },
      {
        path: 'nav',
        name: 'AdminNav',
        component: AdminNavView,
        meta: { title: '导航管理 - 管理后台' }
      },
      {
        path: 'backup',
        name: 'AdminBackup',
        component: AdminBackupView,
        meta: { title: '数据备份 - 管理后台' }
      },
      {
        path: 'media',
        name: 'AdminMedia',
        component: AdminMediaView,
        meta: { title: '媒体库 - 管理后台' }
      },
      {
        path: 'banners',
        name: 'AdminBanners',
        component: AdminBannersView,
        meta: { title: '轮播管理 - 管理后台' }
      },
      {
        path: 'extra-pages',
        name: 'AdminExtraPages',
        component: AdminExtraPagesView,
        meta: { title: '小页面管理 - 管理后台' }
      },
      {
        path: 'review',
        name: 'AdminReview',
        component: AdminAssetSubmissionsView,
        meta: { title: '素材投稿 - 管理后台' }
      }
    ]
  },
  // 设计系统 token 页（P0-27）：懒加载，不进首屏包
  {
    path: '/design',
    name: 'DesignSystem',
    component: () => import('@/views/DesignSystemView.vue'),
    meta: { title: '设计系统 - 陆筒分享' }
  },
  // 兜底：未匹配路由 → 趣味 404 页（F-10）
  {
    path: '/:pathMatch(.*)*',
    name: 'NotFound',
    component: NotFoundView,
    meta: { title: '404 页面不存在 - 陆筒分享' }
  }
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  scrollBehavior() {
    return { top: 0 }
  }
})

// 后台维护管理联动（前台）：页面级开关关闭时提示维护并回首页，首页/后台不受此拦截
const { load: loadMaintenance, pageOpen, openPageNotice } = useMaintenance()

// 邮箱验证引导的放行路径（这些页面本身就是「验证 / 绑定 / 重置」流程，必须可达）
const EMAIL_VERIFY_OPEN_PATHS = [
  '/forgot-password',
  '/reset-password',
  '/verify-email',
  '/bind-email',
  '/admin/login',
  '/maintenance'
]

// 根据路由元信息动态设置页面标题
router.beforeEach(async (to) => {
  document.title = to.meta.title || '陆筒分享 | 可商用的素材与知识库'

  // 后台专属依赖（Element Plus）在首次进入 /admin 时动态注入，
  // 前台首屏不加载 UI 库；@/layouts/AdminLayout 及各后台页均为懒加载，时序安全
  if (to.path.startsWith('/admin')) {
    const { ensureElementPlus } = await import('@/plugins/elementPlus')
    await ensureElementPlus()
  }

  const auth = useAuthStore()

  // 页面维护开关：目标页面对应的 key 被后台关闭 → 弹维护提示并回首页
  // 管理员/超管放行（可预览被维护页面）；会话未加载时先确认身份再判定
  const maintenanceKey = to.meta.maintenanceKey
  if (maintenanceKey) {
    if (!auth.user) await auth.checkSession()
    const role = auth.user?.role
    if (role !== 'super_admin' && role !== 'admin') {
      await loadMaintenance()
      if (!pageOpen(maintenanceKey)) {
        openPageNotice(maintenanceKey)
        return { path: '/' }
      }
    }
  }

  // 后台路由需要管理员/观察者权限
  if (to.meta.requiresAdmin) {
    await auth.checkSession()
    if (!auth.canAccessAdmin) {
      return { path: '/admin/login', query: { redirect: to.fullPath } }
    }
    // A-09：模块级写权限，观察者仅查看；用户管理/数据备份为纯管理模块，
    // 观察者一律不开放（含直连 URL）；admin/backend 按模块权限过滤（perms 为空=全模块）
    const perm = adminPathPerm(to.path)
    const role = auth.user?.role
    if (perm && role === 'observer' && ['users', 'backup'].includes(perm)) {
      return { path: '/admin/dashboard' }
    }
    if (perm && (role === 'admin' || role === 'backend') && !auth.canManageModule(perm)) {
      return { path: '/admin/dashboard' }
    }
  }

  // 邮箱验证引导（D2/D3）：
  //  - 仅拦截「写操作路由」与后台（观察者必须验证），普通浏览不被阻断，避免锁死
  //  - 已绑定但在页面内验证的路径（verify/bind/reset/forgot 等）必须放行，否则死循环
  if (!EMAIL_VERIFY_OPEN_PATHS.includes(to.path)) {
    if (to.meta.requiresVerifiedEmail || to.meta.requiresAdmin) {
      if (!auth.user) await auth.checkSession()
      if (auth.isLoggedIn && auth.needsEmailVerify) {
        return { path: '/bind-email', query: { redirect: to.fullPath } }
      }
    }
  }

  // 需要登录的路由
  if (to.meta.requiresAuth) {
    await auth.checkSession()
    if (!auth.isLoggedIn) {
      // redirect 供登录成功后跳回原页面
      return { path: '/', query: { action: 'login', redirect: to.fullPath } }
    }
  }
})

// 后台路径 → 模块（A-09，与后端 current_admin_module 语义一致）
function adminPathPerm(path: string): string | null {
  const map: Array<[string, string]> = [
    ['/admin/users', 'users'],
    ['/admin/mail-logs', 'mail'],
    ['/admin/visit-logs', 'visits'],
    ['/admin/artworks', 'artworks'],
    ['/admin/sources', 'sources'],
    ['/admin/ingest', 'ingest'],
    ['/admin/licenses', 'licenses'],
    ['/admin/categories', 'categories'],
    ['/admin/comments', 'comments'],
    ['/admin/feedback', 'feedback'],
    ['/admin/announcement', 'announcements'],
    ['/admin/changelog', 'changelog'],
    ['/admin/mahjong', 'mahjong'],
    ['/admin/maintenance', 'maintenance'],
    ['/admin/config', 'config'],
    ['/admin/nav', 'nav'],
    ['/admin/backup', 'backup'],
    ['/admin/media', 'media'],
    ['/admin/banners', 'banners'],
    ['/admin/extra-pages', 'extras'],
    ['/admin/review', 'review'],
    ['/admin/export-quota', 'export'],
    ['/admin/kb', 'kb'],
    ['/admin/agent', 'agent'],
    ['/admin/billing', 'billing'],
    ['/admin/complaints', 'complaints']
  ]
  const hit = map.find(([p]) => path.startsWith(p))
  return hit ? hit[1] : null
}

export default router
