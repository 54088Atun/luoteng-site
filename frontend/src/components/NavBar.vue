<template>
  <nav class="navbar">
    <router-link to="/" class="nav-logo">
      <img :src="logoSrc" :alt="siteName" width="32" height="32" />
      <span>{{ siteName }}</span>
      <small>{{ subTitle }}</small>
    </router-link>

    <button
      class="nav-menu-toggle"
      aria-label="切换导航菜单"
      aria-expanded="menuOpen"
      @click="toggleMenu"
    >
      <span :class="{ open: menuOpen }"></span>
      <span :class="{ open: menuOpen }"></span>
      <span :class="{ open: menuOpen }"></span>
    </button>

    <div class="nav-links" :class="{ open: menuOpen }">
      <template v-for="nav in navItems" :key="nav.id">
        <router-link
          v-if="nav.type !== 'external'"
          :to="nav.path"
          :exact-active-class="nav.match === 'exact' ? 'active' : ''"
          :active-class="nav.match === 'prefix' ? 'active' : ''"
          @click="closeMenu"
        >{{ nav.label }}<i>{{ enHint(nav) }}</i></router-link>
        <a v-else :href="nav.url" target="_blank" rel="noopener" @click="closeMenu">
          {{ nav.label }}<i>{{ enHint(nav) }}</i>
        </a>
      </template>
      <router-link v-if="auth.canAccessAdmin" to="/admin" active-class="active" @click="closeMenu">管理后台</router-link>
    </div>

    <div class="nav-user" :class="{ open: menuOpen }">
      <QuickNavModal />
      <AccentToggle />
      <ThemeToggle />
      <template v-if="auth.isLoggedIn">
        <router-link to="/profile" class="user-greeting" @click="closeMenu">
          <span class="nav-avatar-wrap">
            <img v-if="avatarSrc" class="nav-avatar" :src="avatarSrc" alt="" @error="onAvatarError" />
            <span class="nav-avatar-fallback">{{ displayName.charAt(0).toUpperCase() }}</span>
          </span>
          {{ displayName }}
        </router-link>
        <button class="btn btn-logout" @click="logoutAndClose">退出</button>
      </template>
      <template v-else>
        <button class="btn btn-login" @click="openLogin">登录</button>
        <button class="btn btn-register" @click="openRegister">注册</button>
      </template>
    </div>
  </nav>
</template>

<script setup>
import { computed, ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth.js'
import { useSiteStatus } from '@/composables/useSiteStatus.js'
import { useSiteApi } from '@/api/site.js'
import ThemeToggle from './ThemeToggle.vue'
import AccentToggle from './AccentToggle.vue'
import QuickNavModal from './QuickNavModal.vue'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { config } = useSiteStatus()
const { getNav } = useSiteApi()

const menuOpen = ref(false)
// A-02：导航项来自后台配置（api/nav.php）；加载失败时使用本地默认四项
const navItems = ref([
  { id: 'home', label: '首页', type: 'internal', path: '/', match: 'exact' },
  { id: 'gallery', label: '作品集', type: 'internal', path: '/gallery', match: 'prefix' },
  { id: 'extras', label: '小小众页面', type: 'internal', path: '/extras', match: 'prefix' },
  { id: 'contact', label: '联系我们', type: 'internal', path: '/contact', match: 'prefix' }
])

// 默认菜单的英文小字提示；后台自定义菜单无对应翻译时留空
const EN_HINTS = { 首页: 'Home', 作品集: 'Works', '小小众页面': 'Extras', 联系我们: 'Contact' }
const enHint = (nav) => EN_HINTS[nav.label] || ''

async function loadNav() {
  try {
    const res = await getNav()
    const list = res.success ? (res.data?.frontend || []) : []
    if (Array.isArray(list) && list.length) navItems.value = list
  } catch (e) {
    // 加载失败保留默认导航
  }
}

const siteName = computed(() => config.value?.sub_title || '陆筒工作室')
const logoSrc = computed(() => config.value?.logo_2d || '/images/logo2D.png')

const displayName = computed(() => auth.user?.nickname || auth.user?.username || '用户')

const avatarSrc = computed(() => {
  const avatar = auth.user?.avatar
  if (!avatar) return ''
  if (avatar.startsWith('/') || avatar.startsWith('http')) return avatar
  if (avatar.includes('/')) return '/' + avatar
  return '/uploads/avatars/' + avatar
})

onMounted(loadNav)

function toggleMenu() {
  menuOpen.value = !menuOpen.value
}

function closeMenu() {
  menuOpen.value = false
}

function onAvatarError(e) {
  e.target.style.display = 'none'
}

function openLogin() {
  closeMenu()
  router.push({ query: { ...route.query, action: 'login' } })
}

function openRegister() {
  closeMenu()
  router.push({ query: { ...route.query, action: 'register' } })
}

async function logoutAndClose() {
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
  padding: 1rem 2rem;
  gap: 1rem;
  position: relative;
  z-index: 100;
  flex-wrap: wrap;
}

.nav-logo {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  color: inherit;
  text-decoration: none;
  font-weight: 700;
  font-size: 1.2rem;
}

.nav-logo img {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  object-fit: cover;
}

.nav-logo small {
  font-size: 0.75rem;
  opacity: 0.7;
  font-weight: 400;
  margin-left: 0.25rem;
}

.nav-links {
  display: flex;
  gap: 1.5rem;
  align-items: center;
}

.nav-links a {
  color: var(--text);
  text-decoration: none;
  font-size: 0.95rem;
  position: relative;
  padding: 0.25rem 0;
  transition: color 0.3s;
}

.nav-links a i {
  display: block;
  font-size: 0.7rem;
  font-style: normal;
  opacity: 0.5;
  text-align: center;
  line-height: 1;
  margin-top: 2px;
}

.nav-links a:hover,
.nav-links a.active {
  color: var(--accent);
}

.nav-links a::after {
  content: '';
  position: absolute;
  left: 0;
  bottom: -2px;
  width: 0;
  height: 2px;
  background: var(--accent);
  transition: width 0.3s;
}

.nav-links a:hover::after,
.nav-links a.active::after {
  width: 100%;
}

.nav-user {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.btn {
  padding: 0.45rem 1rem;
  border-radius: 6px;
  border: 1px solid var(--border);
  background: transparent;
  color: var(--text);
  cursor: pointer;
  font-size: 0.85rem;
  transition: all 0.3s;
}

.btn:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.admin-link {
  font-size: 0.85rem;
  color: var(--accent);
  margin-right: 0.25rem;
}

.user-greeting {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.85rem;
  color: var(--text);
}

.nav-avatar-wrap {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--surface);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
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

@media (max-width: 768px) {
  .navbar {
    padding: 1rem;
    flex-wrap: nowrap;
  }

  .nav-logo small {
    display: none;
  }

  .nav-menu-toggle {
    display: flex;
  }

  .nav-links {
    position: fixed;
    top: 64px;
    left: 0;
    right: 0;
    flex-direction: column;
    align-items: flex-start;
    gap: 0;
    padding: 0.75rem 1rem 1rem;
    background: var(--bg);
    border-bottom: 1px solid var(--border);
    box-shadow: var(--shadow);
    transform: translateY(-120%);
    opacity: 0;
    pointer-events: none;
    transition: transform 0.3s ease, opacity 0.3s ease;
    z-index: 99;
  }

  .nav-links.open {
    transform: translateY(0);
    opacity: 1;
    pointer-events: auto;
  }

  .nav-links a {
    width: 100%;
    padding: 0.75rem 0;
    border-bottom: 1px solid var(--border);
    font-size: 1rem;
  }

  .nav-links a:last-child {
    border-bottom: none;
  }

  .nav-links a::after {
    display: none;
  }

  .nav-user {
    position: fixed;
    top: auto;
    left: 0;
    right: 0;
    bottom: 0;
    flex-direction: column;
    align-items: stretch;
    gap: 0.75rem;
    padding: 1rem;
    background: var(--bg);
    border-top: 1px solid var(--border);
    box-shadow: 0 -4px 24px rgba(74, 69, 64, 0.1);
    transform: translateY(120%);
    opacity: 0;
    pointer-events: none;
    transition: transform 0.3s ease, opacity 0.3s ease;
    z-index: 99;
  }

  .nav-user.open {
    transform: translateY(0);
    opacity: 1;
    pointer-events: auto;
  }

  .nav-user .btn {
    width: 100%;
    justify-content: center;
  }

  .nav-user :deep(.quick-trigger) {
    width: 100%;
    justify-content: center;
    padding: 0.65rem 1rem;
    height: auto;
  }

  .nav-user :deep(.theme-toggle),
  .nav-user :deep(.accent-toggle) {
    width: 100%;
    justify-content: center;
    padding: 0.55rem 1rem;
  }

  .user-greeting {
    justify-content: center;
    padding: 0.5rem 0;
  }
}
</style>
