<template>
  <nav class="navbar" :class="{ 'navbar--wide': isWideLayout }">
    <div v-if="menuOpen" class="nav-backdrop" @click="closeMenu"></div>

    <router-link to="/" class="nav-logo">
      <img :src="logoSrc" :alt="siteName" width="28" height="28" decoding="async" />
      <span class="nav-logo__meta">
        <span class="nav-logo__name">{{ siteName }}</span>
        <small>LUTO STUDIO</small>
      </span>
    </router-link>

    <div class="nav-right">
      <!-- 消息铃铛（移动端顶栏，登录可见） -->
      <MessageBell v-if="auth.isLoggedIn" class="m-bell" />
      <!-- 已登录：顶栏常驻头像入口（手机优先看到登录态） -->
      <router-link
        v-if="auth.isLoggedIn"
        to="/profile"
        class="m-user-badge"
        aria-label="个人中心"
        @click="closeMenu"
      >
        <img v-if="avatarSrc" class="m-avatar" :src="avatarSrc" alt="" decoding="async" @error="onAvatarError" />
        <span v-else class="m-avatar-fallback">{{ displayName.charAt(0).toUpperCase() }}</span>
      </router-link>

      <button
        class="nav-menu-toggle"
        aria-label="切换导航菜单"
        :aria-expanded="menuOpen"
        @click="toggleMenu"
      >
        <span :class="{ open: menuOpen }"></span>
        <span :class="{ open: menuOpen }"></span>
        <span :class="{ open: menuOpen }"></span>
      </button>
    </div>

    <div class="nav-panel" :class="{ open: menuOpen }">
      <div class="user-cluster">
        <!-- 消息铃铛（桌面，登录可见） -->
        <MessageBell v-if="auth.isLoggedIn" class="d-bell" />
        <!-- 工具条：搜索 / 主题 / 强调色 -->
        <div class="panel-tools">
          <QuickNavModal />
          <AccentToggle />
          <ThemeToggle />
        </div>

        <!-- 账号区：登录状态一目了然 -->
        <div class="panel-account">
          <template v-if="auth.isLoggedIn">
            <router-link to="/profile" class="pa-user" @click="closeMenu">
              <span class="nav-avatar-wrap">
                <img v-if="avatarSrc" class="nav-avatar" :src="avatarSrc" alt="" decoding="async" @error="onAvatarError" />
                <span class="nav-avatar-fallback">{{ displayName.charAt(0).toUpperCase() }}</span>
              </span>
              <span class="pa-meta">
                <strong>{{ displayName }}</strong>
                <small>{{ roleText }}</small>
              </span>
            </router-link>
            <div class="pa-actions">
              <router-link v-if="auth.canAccessAdmin" to="/admin" class="btn" @click="closeMenu">管理后台</router-link>
              <button class="btn btn-logout" @click="logoutAndClose">退出</button>
            </div>
          </template>
          <template v-else>
            <p class="pa-hint">登录后解锁评论、收藏与更多小页面</p>
            <div class="pa-actions">
              <button class="btn btn-login" @click="openLogin">登录</button>
              <button class="btn btn-register" @click="openRegister">注册</button>
            </div>
          </template>
        </div>
      </div>

      <div class="nav-links" :class="{ open: menuOpen }">
        <template v-for="nav in navItems" :key="nav.id">
          <router-link
            v-if="nav.type !== 'external'"
            :to="nav.path || '/'"
            :exact-active-class="nav.match === 'exact' ? 'active' : ''"
            :active-class="nav.match === 'prefix' ? 'active' : ''"
            @click="closeMenu"
          >{{ nav.label }}<i>{{ enHint(nav) }}</i></router-link>
          <a v-else :href="nav.url" target="_blank" rel="noopener" @click="closeMenu">
            {{ nav.label }}<i>{{ enHint(nav) }}</i>
          </a>
          <!-- 固定入口：投稿（紧随「小小众页面」之后） -->
          <router-link
            v-if="isExtrasItem(nav)"
            to="/upload"
            :exact-active-class="'active'"
            class="nav-fixed-link"
            @click="closeMenu"
          >投稿<i>Submit</i></router-link>
        </template>
        <router-link
          v-if="auth.isLoggedIn"
          to="/profile"
          active-class="active"
          class="nav-fixed-link"
          @click="closeMenu"
        >个人中心<i>Me</i></router-link>
      </div>
    </div>
  </nav>
</template>

<script setup lang="ts">
import { computed, ref, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useSiteStatus } from '@/composables/useSiteStatus'
import { useSiteApi } from '@/api/site'
import ThemeToggle from './ThemeToggle.vue'
import AccentToggle from './AccentToggle.vue'
import QuickNavModal from './QuickNavModal.vue'
import MessageBell from './MessageBell.vue'

/** 导航项（后台「导航管理」写入的 nav_items.json） */
interface NavItem {
  id: string
  label: string
  type: string
  path?: string
  url?: string
  match?: string
}

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { config } = useSiteStatus()
const { getNav } = useSiteApi()

const menuOpen = ref(false)
// A-02：导航项来自后台配置（api/nav.php）；加载失败时使用本地默认四项
const navItems = ref<NavItem[]>([
  { id: 'home', label: '首页', type: 'internal', path: '/', match: 'exact' },
  { id: 'assets', label: '素材库', type: 'internal', path: '/assets', match: 'prefix' },
  { id: 'kb', label: '知识库', type: 'internal', path: '/kb', match: 'prefix' },
  { id: 'extras', label: '小小众页面', type: 'internal', path: '/extras', match: 'prefix' },
  { id: 'contact', label: '联系我们', type: 'internal', path: '/contact', match: 'prefix' }
])

// 默认菜单的英文小字提示；后台自定义菜单无对应翻译时留空
const EN_HINTS: Record<string, string> = {
  首页: 'Home', 素材库: 'Assets', 知识库: 'KB', 作品集: 'Works', '小小众页面': 'Extras', 联系我们: 'Contact'
}
const enHint = (nav: NavItem): string => EN_HINTS[nav.label] || ''

// 固定「投稿」入口紧随「小小众页面」之后（后台若改导航名，按路径 /extras 兜底识别）
function isExtrasItem(nav: NavItem): boolean {
  return nav.id === 'extras' || nav.path === '/extras'
}

async function loadNav(): Promise<void> {
  try {
    const res = await getNav()
    const list = res.success ? (res.data?.frontend || []) : []
    if (Array.isArray(list) && list.length) navItems.value = list
  } catch {
    // 加载失败保留默认导航
  }
}

const siteName = computed(() => config.value?.sub_title || '陆筒工作室')
const logoSrc = computed(() => config.value?.logo_2d || '/images/logo2D.png')

// 主页为编辑式全宽版式（1440 版心 + 大留白），顶栏需与之对齐；
// 其余页面沿用原有宽度，避免影响站内其他页面。
const isWideLayout = computed(() => route.path === '/')

const displayName = computed(() => auth.user?.nickname || auth.user?.username || '用户')

// 账号角色中文文案（用于菜单账号区副标题）
const roleText = computed(() => {
  const map: Record<string, string> = {
    super_admin: '超级管理员',
    admin: '管理员',
    backend: '管理员',
    observer: '观察者',
    user: '普通用户'
  }
  return map[auth.user?.role || ''] || ''
})

const avatarSrc = computed(() => {
  const avatar = auth.user?.avatar
  if (!avatar) return ''
  if (avatar.startsWith('/') || avatar.startsWith('http')) return avatar
  if (avatar.includes('/')) return '/' + avatar
  return '/uploads/avatars/' + avatar
})

onMounted(() => {
  loadNav()
  // 打开菜单时同步一次服务端会话，避免登录/登出后菜单状态滞后
  window.addEventListener('keydown', onMenuKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onMenuKeydown)
})

function onMenuKeydown(e: KeyboardEvent): void {
  if (e.key === 'Escape' && menuOpen.value) {
    menuOpen.value = false
  }
}

async function toggleMenu(): Promise<void> {
  const next = !menuOpen.value
  menuOpen.value = next
  // 每次展开菜单都校准一次登录态，保证头像/昵称与最新会话一致
  if (next) {
    auth.checkSession()
  }
}

function closeMenu(): void {
  menuOpen.value = false
}

function onAvatarError(e: Event): void {
  const img = e.target as HTMLImageElement
  img.style.display = 'none'
}

function openLogin(): void {
  closeMenu()
  router.push({ query: { ...route.query, action: 'login' } })
}

function openRegister(): void {
  closeMenu()
  router.push({ query: { ...route.query, action: 'register' } })
}

async function logoutAndClose(): Promise<void> {
  closeMenu()
  await auth.logout()
  router.push('/')
}
</script>

<style scoped>
.navbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0.9rem 2rem;
  gap: 1rem;
  position: relative;
  z-index: 100;
  flex-wrap: wrap;
  border-bottom: 1px solid var(--line);
}

/* 主页：顶栏对齐编辑式 1440 版心，与首屏栅格同一条左右基线。
   width: 100% 不可省略：顶栏是纵向 flex 容器的子项，只写 max-width + margin:auto
   会因 auto 外边距吸收剩余空间而收缩到内容宽度，导致内部导航与工具簇重叠。 */
.navbar--wide {
  width: 100%;
  max-width: 1440px;
  margin-inline: auto;
  padding-inline: clamp(20px, 5vw, 84px);
}

.nav-logo {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  color: inherit;
  text-decoration: none;
  flex: none;
}

.nav-logo img {
  width: 28px;
  height: 28px;
  border-radius: 4px;
  object-fit: cover;
}

/* 两行品牌字标：站名 + 等宽英文小字 */
.nav-logo__meta {
  display: grid;
  gap: 2px;
  line-height: 1.15;
}

.nav-logo__name {
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--text);
  white-space: nowrap;
}

.nav-logo small {
  font-family: var(--font-mono);
  font-size: 0.62rem;
  letter-spacing: 0.14em;
  color: var(--text-3);
  font-weight: 400;
  white-space: nowrap;
}

/* 桌面：面板作为导航区（链接区绝对居中 + 工具/账号靠右） */
.nav-panel {
  display: flex;
  flex: 1;
  align-items: center;
  min-width: 0;
  justify-content: flex-end;
}

/* 链接组：在字标与右侧工具/账号簇之间占据剩余空间并居中。
   不使用绝对定位居中的原因：绝对定位脱离文档流，不参与宽度分配，
   在较窄视口或右侧工具簇较宽时会与工具/账号直接重叠。 */
.nav-links {
  flex: 1 1 auto;
  min-width: 0;
  display: flex;
  gap: 0.5rem 1.5rem;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  pointer-events: auto;
}

.nav-links a {
  pointer-events: auto;
  color: var(--text-3);
  text-decoration: none;
  font-size: 0.85rem;
  position: relative;
  padding: 0.25rem 0;
  transition: color var(--dur-fast) var(--ease-out);
}

/* 英文小字：等宽 + 松字距，承担技术注释感 */
.nav-links a i {
  display: block;
  font-family: var(--font-mono);
  font-size: 0.6rem;
  font-style: normal;
  letter-spacing: 0.08em;
  opacity: 0.65;
  text-align: center;
  line-height: 1;
  margin-top: 3px;
}

/* 激活态只用字色一种强调方式，不叠加下划线或加粗 */
.nav-links a:hover,
.nav-links a.active {
  color: var(--text);
}

/* 工具 + 账号组合簇（桌面靠右，移动端回归文档流） */
.user-cluster {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  flex: none;
  order: 2;
  margin-left: 0.75rem;
}

/* 消息铃铛：桌面实例（d-bell）在账号簇内，移动实例（m-bell）在顶栏 */
.d-bell {
  display: flex;
  align-items: center;
}

.m-bell {
  display: none;
}

.panel-tools {
  display: flex;
  align-items: center;
  gap: 0.4rem;
}

.panel-account {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding-left: 0.75rem;
  border-left: 1px solid var(--border);
}

.pa-user {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  color: var(--text);
  text-decoration: none;
  font-size: 0.85rem;
}

.pa-meta {
  display: flex;
  flex-direction: column;
  line-height: 1.25;
}

.pa-meta strong {
  font-size: 0.85rem;
  font-weight: 600;
  color: var(--text);
  max-width: 120px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pa-meta small {
  font-size: 0.68rem;
  color: var(--text-dim);
}

.pa-hint {
  display: none;
  font-size: 0.75rem;
  color: var(--text-dim);
}

.pa-actions {
  display: flex;
  align-items: center;
  gap: 0.4rem;
}

.btn {
  padding: 0.45rem 1rem;
  border-radius: 4px;
  border: 1px solid var(--line);
  background: transparent;
  color: var(--text);
  cursor: pointer;
  font-size: 0.85rem;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    background-color var(--dur-fast) var(--ease-out);
  font-family: inherit;
}

.btn:hover {
  border-color: var(--accent);
  color: var(--accent);
}

/* 主操作改用实色强调，不再使用双色渐变 */
.btn-register {
  background: var(--accent);
  border-color: var(--accent);
  color: var(--accent-ink);
  font-weight: 600;
}

.btn-register:hover {
  background: var(--accent2);
  border-color: var(--accent2);
  color: var(--accent-ink);
}

.btn-logout:hover {
  border-color: var(--state-error);
  color: var(--state-error);
}

.admin-link {
  font-size: 0.85rem;
  color: var(--accent);
  margin-right: 0.25rem;
}

.nav-avatar-wrap {
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background: var(--surface);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  flex: none;
}

.nav-avatar {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 50%;
}

.nav-avatar-fallback {
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--accent);
}

.nav-right {
  display: none;
}

.nav-backdrop {
  display: none;
}

/* 汉堡按钮（仅移动端显示） */
.nav-menu-toggle {
  display: none;
  flex-direction: column;
  justify-content: center;
  gap: 5px;
  width: 36px;
  height: 36px;
  padding: 0;
  border: none;
  background: transparent;
  cursor: pointer;
  margin-left: auto;
}

.nav-menu-toggle span {
  display: block;
  width: 22px;
  height: 2px;
  background: var(--text);
  border-radius: 2px;
  transition: transform 0.3s, opacity 0.3s;
}

.nav-menu-toggle span.open:nth-child(1) {
  transform: translateY(7px) rotate(45deg);
}

.nav-menu-toggle span.open:nth-child(2) {
  opacity: 0;
}

.nav-menu-toggle span.open:nth-child(3) {
  transform: translateY(-7px) rotate(-45deg);
}

/* 中窄屏紧凑化：导航收窄字距并隐藏英文小字，避免与右侧工具簇挤压换行 */
@media (max-width: 1100px) and (min-width: 901px) {
  .nav-links {
    gap: 0.5rem 1rem;
  }

  .nav-links a i {
    display: none;
  }
}

/* ---------- ≤900px：切换为汉堡抽屉导航 ----------
   断点取 900 而非 768：769–900（平板竖屏 / 窄窗口）若沿用桌面横排，
   导航链接与右侧工具簇会因空间不足相互挤压换行。 */
@media (max-width: 900px) {
  .navbar {
    padding: 0.7rem 1rem;
    flex-wrap: nowrap;
  }

  /* 主页顶栏与首屏栅格保持同一左右留白 */
  .navbar--wide {
    padding-inline: clamp(20px, 5vw, 84px);
  }

  .nav-logo__name {
    font-size: 0.95rem;
  }

  .nav-logo img {
    width: 26px;
    height: 26px;
  }

  .nav-logo small {
    display: none;
  }

  .nav-right {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-left: auto;
    flex: none;
  }

  .m-bell {
    display: flex;
  }

  .d-bell {
    display: none;
  }

  .nav-menu-toggle {
    display: flex;
    margin-left: 0;
    /* 触控设备上抬到 44px 命中区（原 36px 低于最小触控标准） */
    width: 44px;
    height: 44px;
  }

  /* 顶栏常驻头像（登录态始终可见） */
  .m-user-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    overflow: hidden;
    border: 1px solid color-mix(in srgb, var(--accent) 45%, transparent);
  }

  .m-user-badge .m-avatar {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .m-user-badge .m-avatar-fallback {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--accent-ink);
    background: linear-gradient(135deg, var(--accent), var(--accent2));
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  /* 遮罩 */
  .nav-backdrop {
    display: block;
    position: fixed;
    inset: 0;
    z-index: 98;
    background: rgba(10, 12, 16, 0.4);
    backdrop-filter: blur(2px);
    -webkit-backdrop-filter: blur(2px);
    animation: navMaskIn 0.2s ease-out;
  }

  @keyframes navMaskIn {
    from { opacity: 0; }
    to { opacity: 1; }
  }

  /* 单一抽屉面板：顶部下拉，账号区置顶 */
  .nav-panel {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 99;
    flex-direction: column;
    align-items: stretch;
    gap: 0;
    max-height: 100%;
    padding: 72px 1rem calc(0.75rem + env(safe-area-inset-bottom, 0px));
    background: var(--bg);
    border-bottom: 1px solid var(--border);
    box-shadow: 0 18px 50px rgba(0, 0, 0, 0.18);
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    transform: translateY(-110%);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.25s ease, visibility 0.25s;
  }

  .nav-panel.open {
    transform: translateY(0);
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
  }

  .user-cluster {
    flex-direction: column;
    align-items: stretch;
    gap: 0.9rem;
    padding-bottom: 0.9rem;
    border-bottom: 1px solid var(--border);
    order: -1;
    margin-left: 0;
  }

  /* 账号区置顶展示登录态 */
  .panel-account {
    border-left: none;
    padding-left: 0;
    order: -1;
    flex-wrap: wrap;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 0.8rem;
    gap: 0.6rem;
  }

  .pa-user {
    flex: 1 1 auto;
    min-width: 0;
  }

  .nav-avatar-wrap {
    width: 40px;
    height: 40px;
  }

  .pa-meta strong {
    font-size: 0.95rem;
    max-width: 170px;
  }

  .pa-meta small {
    font-size: 0.72rem;
  }

  .pa-actions {
    width: 100%;
  }

  .pa-actions .btn {
    flex: 1 1 0;
    text-align: center;
    justify-content: center;
    padding: 0.5rem 0.5rem;
  }

  .pa-hint {
    width: 100%;
    display: block;
    font-size: 0.72rem;
  }

  .panel-tools {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }

  .panel-tools :deep(.quick-trigger),
  .panel-tools :deep(.theme-toggle),
  .panel-tools :deep(.accent-toggle) {
    width: 100%;
    justify-content: center;
    padding: 0.55rem 0.25rem;
    height: auto;
    border-radius: 10px;
  }

  .panel-tools :deep(.quick-trigger-kbd) {
    display: none;
  }

  .nav-links {
    margin: 0;
    flex: none;
    flex-direction: column;
    align-items: stretch;
    justify-content: flex-start;
    gap: 0;
    padding-top: 0.25rem;
    /* 移动端为抽屉内的纵向列表，不参与横向空间分配 */
    min-width: 0;
    pointer-events: auto;
  }

  .nav-links a {
    width: 100%;
    padding: 0.8rem 0.4rem;
    border-bottom: 1px solid var(--border);
    font-size: 1rem;
    display: flex;
    align-items: baseline;
    justify-content: space-between;
  }

  .nav-links a i {
    display: block;
    font-size: 0.68rem;
    opacity: 0.5;
  }

  .nav-links a:last-child {
    border-bottom: none;
  }

  .nav-links a::after {
    display: none;
  }

  .nav-links a.active {
    color: var(--accent);
  }
}
</style>
