<template>
  <nav class="navbar" :class="{ 'navbar--wide': isWideLayout, 'navbar--scrolled': scrolled }">
    <!-- 胶囊底部的极光描边：滚动后淡入，提示"已离开首屏" -->
    <span class="nav-edge" aria-hidden="true"></span>
    <div v-if="menuOpen" class="nav-backdrop" @click="closeMenu"></div>

    <router-link to="/" class="nav-logo">
      <img :src="logoSrc" :alt="siteName" width="28" height="28" decoding="async" />
      <span class="nav-logo__meta">
        <span class="nav-logo__name">{{ siteName }}</span>
        <small>LUTO SHARE</small>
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
              <router-link v-if="auth.canAccessAdmin" to="/admin" class="btn" @click="closeMenu">运营后台</router-link>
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
        </template>
        <router-link
          to="/pricing"
          active-class="active"
          class="nav-fixed-link"
          @click="closeMenu"
        >会员<i>Pricing</i></router-link>
        <router-link
          v-if="auth.isLoggedIn"
          to="/profile"
          active-class="active"
          class="nav-fixed-link"
          @click="closeMenu"
        >个人中心<i>Me</i></router-link>
      </div>

      <!-- 移动端汉堡菜单保留次级入口；主导航四格已下沉为 MobileTabBar。
           「联系我们」已在动态主导航中时不重复渲染，主导航被后台精简时由此兜底。 -->
      <div class="nav-secondary-mobile" aria-label="次级导航">
        <router-link v-if="!hasPrimaryContact" to="/contact" @click="closeMenu">联系我们</router-link>
        <router-link to="/privacy" @click="closeMenu">隐私说明</router-link>
        <router-link to="/changelog" @click="closeMenu">更新日志</router-link>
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
// 滚动后胶囊收紧：首屏留出呼吸感，离开首屏后给内容让位
const scrolled = ref(false)
let scrollHandler: () => void = () => {}
// A-02：导航项来自后台配置（api/nav.php）；加载失败时使用本地默认四项
const navItems = ref<NavItem[]>([
  { id: 'home', label: '首页', type: 'internal', path: '/', match: 'exact' },
  { id: 'assets', label: '素材库', type: 'internal', path: '/assets', match: 'prefix' },
  { id: 'assistant', label: '小筒助手', type: 'internal', path: '/assistant', match: 'prefix' },
  { id: 'kb', label: '知识库', type: 'internal', path: '/kb', match: 'prefix' },
  { id: 'contact', label: '联系我们', type: 'internal', path: '/contact', match: 'prefix' }
])

// 默认菜单的英文小字提示；后台自定义菜单无对应翻译时留空
const EN_HINTS: Record<string, string> = {
  首页: 'Home', 素材库: 'Assets', 小筒助手: 'Assistant', 知识库: 'KB', 联系我们: 'Contact'
}
const enHint = (nav: NavItem): string => EN_HINTS[nav.label] || ''

// 动态主导航是否已承载 /contact，避免汉堡抽屉里出现两个「联系我们」
const hasPrimaryContact = computed(() =>
  navItems.value.some((nav) => nav.type !== 'external' && nav.path === '/contact')
)

async function loadNav(): Promise<void> {
  try {
    const res = await getNav()
    const list = res.success ? (res.data?.frontend || []) : []
    if (Array.isArray(list) && list.length) navItems.value = list
  } catch {
    // 加载失败保留默认导航
  }
}

const siteName = computed(() => config.value?.sub_title || '陆筒分享')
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

  // 滚动状态：只在阈值附近切换一次，避免每帧写 class
  scrollHandler = () => {
    const next = window.scrollY > 28
    if (next !== scrolled.value) scrolled.value = next
  }
  scrollHandler()
  window.addEventListener('scroll', scrollHandler, { passive: true })
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onMenuKeydown)
  window.removeEventListener('scroll', scrollHandler)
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
  gap: 1rem;
  flex-wrap: nowrap;

  /* 悬浮玻璃胶囊：吸顶，左右留边，圆角与内阴影一起把顶栏从页面里"拎"出来 */
  position: sticky;
  top: 14px;
  z-index: 100;
  width: calc(100% - clamp(20px, 4vw, 48px));
  max-width: 1440px;
  margin: 14px auto 0;
  padding: 9px 10px 9px 18px;

  border: 1px solid var(--glass-line);
  border-radius: 18px;
  background:
    linear-gradient(
      180deg,
      color-mix(in srgb, var(--surface) 82%, transparent) 0%,
      color-mix(in srgb, var(--surface) 58%, transparent) 100%
    );
  -webkit-backdrop-filter: blur(24px) saturate(170%);
  backdrop-filter: blur(24px) saturate(170%);
  box-shadow:
    0 14px 44px -26px rgba(0, 0, 0, 0.85),
    inset 0 1px 0 var(--glass-highlight);
  transition:
    padding var(--dur-base) var(--ease-soft),
    background var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft),
    box-shadow var(--dur-base) var(--ease-soft);
}

[data-theme='light'] .navbar {
  box-shadow:
    0 14px 36px -26px rgba(18, 24, 60, 0.32),
    inset 0 1px 0 var(--glass-highlight);
}

/* 滚动后：胶囊收紧、底色加深，视觉重心从"首屏一部分"变成"浮在内容上的工具条" */
.navbar--scrolled {
  top: 10px;
  padding-block: 6px;
  border-color: color-mix(in srgb, var(--accent) 26%, var(--glass-line));
  background:
    linear-gradient(
      180deg,
      color-mix(in srgb, var(--surface) 92%, transparent) 0%,
      color-mix(in srgb, var(--surface) 76%, transparent) 100%
    );
}

/* 底部极光描边：只在滚动后出现 */
.nav-edge {
  position: absolute;
  left: 8%;
  right: 8%;
  bottom: -1px;
  height: 1px;
  border-radius: 1px;
  background: linear-gradient(
    90deg,
    transparent,
    color-mix(in srgb, var(--accent) 70%, transparent),
    color-mix(in srgb, var(--accent2) 60%, transparent),
    transparent
  );
  opacity: 0;
  transition: opacity var(--dur-base) var(--ease-out);
  pointer-events: none;
}

.navbar--scrolled .nav-edge {
  opacity: 1;
}

/* 全宽版式：胶囊本身已是 1440 版心，这里不再追加左右留白 */
.navbar--wide {
  padding-inline: 18px;
}

.nav-logo {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  color: inherit;
  text-decoration: none;
  flex: none;
  padding-right: 4px;
}

/* logo 镶一圈极光边，避免小图标在深底上糊成一团方块 */
.nav-logo img {
  width: 30px;
  height: 30px;
  border-radius: 9px;
  object-fit: cover;
  box-shadow:
    0 0 0 1px color-mix(in srgb, var(--accent) 40%, transparent),
    0 6px 18px -8px color-mix(in srgb, var(--accent) 70%, transparent);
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
  letter-spacing: 0.01em;
}

.nav-logo small {
  font-family: var(--font-mono);
  font-size: 0.62rem;
  letter-spacing: 0.16em;
  color: color-mix(in srgb, var(--accent) 72%, var(--text-3));
  font-weight: 500;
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
  gap: 0.25rem;
  align-items: center;
  justify-content: center;
  flex-wrap: nowrap;
  pointer-events: auto;
}

.nav-links a {
  pointer-events: auto;
  color: var(--text-3);
  text-decoration: none;
  font-size: 0.85rem;
  position: relative;
  padding: 0.3rem 0.7rem;
  border-radius: 999px;
  transition:
    color var(--dur-fast) var(--ease-out),
    background-color var(--dur-fast) var(--ease-out);
}

/* 英文小字：等宽 + 松字距，承担技术注释感 */
.nav-links a i {
  display: block;
  font-family: var(--font-mono);
  font-size: 0.6rem;
  font-style: normal;
  letter-spacing: 0.1em;
  opacity: 0.6;
  text-align: center;
  line-height: 1;
  margin-top: 3px;
}

/* 激活态：胶囊底色 + 字色，再用一条极光短线做重音 */
.nav-links a::after {
  content: '';
  position: absolute;
  left: 50%;
  bottom: 1px;
  width: 18px;
  height: 2px;
  border-radius: 2px;
  background: linear-gradient(90deg, var(--accent), var(--accent2));
  transform: translateX(-50%) scaleX(0);
  transform-origin: 50% 50%;
  transition: transform var(--dur-base) var(--ease-spring);
  opacity: 0.95;
}

.nav-links a:hover,
.nav-links a.active {
  color: var(--text);
}

.nav-links a:hover {
  background: color-mix(in srgb, var(--accent) 10%, transparent);
}

.nav-links a.active {
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  color: var(--text);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--accent) 24%, transparent);
}

.nav-links a:hover::after,
.nav-links a.active::after {
  transform: translateX(-50%) scaleX(1);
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
  border-left: 1px solid color-mix(in srgb, var(--accent) 22%, var(--line));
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
  padding: 0.42rem 1rem;
  border-radius: 999px;
  border: 1px solid var(--glass-line);
  background: color-mix(in srgb, var(--surface) 46%, transparent);
  color: var(--text);
  cursor: pointer;
  font-size: 0.85rem;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    background-color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
  font-family: inherit;
}

.btn:hover {
  border-color: color-mix(in srgb, var(--accent) 58%, transparent);
  color: var(--accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 12%, transparent);
}

/* 主操作：极光双色渐变 + 自身发光，是胶囊里唯一的实色块 */
.btn-register {
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  border-color: transparent;
  color: var(--accent-ink);
  font-weight: 600;
  box-shadow: 0 10px 26px -14px color-mix(in srgb, var(--accent) 85%, transparent);
}

.btn-register:hover {
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  filter: brightness(1.08);
  color: var(--accent-ink);
  box-shadow: 0 12px 30px -12px color-mix(in srgb, var(--accent) 90%, transparent);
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
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: var(--surface);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  flex: none;
  box-shadow: 0 0 0 1px color-mix(in srgb, var(--accent) 45%, transparent);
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
    gap: 0;
  }

  .nav-links a {
    padding: 0.32rem 0.5rem;
    font-size: 0.8rem;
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
    /* backdrop-filter 会让 position: fixed 的抽屉以胶囊为包含块，必须在这里关掉；
       改用高不透明度的底色，视觉上仍是同一块玻璃 */
    -webkit-backdrop-filter: none;
    backdrop-filter: none;
    background: color-mix(in srgb, var(--surface) 96%, transparent);
    padding: 7px 8px 7px 14px;
    border-radius: 16px;
    top: 10px;
    margin-top: 10px;
    flex-wrap: nowrap;
  }

  .navbar--scrolled {
    padding-block: 6px;
  }

  /* 主页顶栏与首屏栅格保持同一左右留白 */
  .navbar--wide {
    padding-inline: 14px;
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
    background:
      radial-gradient(120% 60% at 10% 0%, color-mix(in srgb, var(--accent) 16%, transparent), transparent 62%),
      color-mix(in srgb, var(--bg) 96%, transparent);
    border-bottom: 1px solid var(--glass-line);
    box-shadow: 0 18px 50px rgba(0, 0, 0, 0.35);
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
    background: var(--glass-bg);
    border: 1px solid var(--glass-line);
    border-radius: 16px;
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
    padding: 0.8rem 0.9rem;
    border-bottom: 1px solid var(--line);
    border-radius: 0;
    font-size: 1rem;
    display: flex;
    align-items: baseline;
    justify-content: space-between;
  }

  .nav-links a:hover {
    background: color-mix(in srgb, var(--accent) 8%, transparent);
    border-radius: 12px;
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

/* 次级入口组：桌面端完全隐藏；<=900px 汉堡抽屉内以分组列表呈现 */
.nav-secondary-mobile {
  display: none;
}

@media (max-width: 900px) {
  .nav-secondary-mobile {
    display: grid;
    gap: 2px;
    margin-top: 0.7rem;
    padding: 0.55rem 0 0.25rem;
    border-top: 1px solid var(--border);
  }

  .nav-secondary-mobile a {
    display: flex;
    align-items: center;
    min-height: 44px;
    padding: 0.55rem 0.9rem;
    border-radius: 12px;
    color: var(--text-dim);
    font-size: 0.92rem;
    font-weight: 600;
    text-decoration: none;
    transition:
      color var(--dur-fast, 160ms) var(--ease-out, ease),
      background var(--dur-fast, 160ms) var(--ease-out, ease);
  }

  .nav-secondary-mobile a:active {
    background: color-mix(in srgb, var(--accent) 10%, transparent);
  }

  .nav-secondary-mobile a:hover,
  .nav-secondary-mobile a:focus-visible {
    color: var(--accent);
    background: color-mix(in srgb, var(--accent) 8%, transparent);
  }

  .nav-secondary-mobile a:focus-visible {
    outline: 2px solid var(--accent);
    outline-offset: 1px;
  }
}
</style>
