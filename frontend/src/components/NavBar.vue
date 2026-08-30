<template>
  <nav class="navbar">
    <router-link to="/" class="nav-logo">
      <img src="/images/logo2D.png" alt="陆筒工作室" />
      <span>陆筒工作室</span>
      <small>Luto Studio</small>
    </router-link>

    <div class="nav-links">
      <router-link to="/" exact-active-class="active">首页 <i>Home</i></router-link>
      <router-link to="/gallery" active-class="active">作品集 <i>Works</i></router-link>
      <router-link to="/extras" active-class="active">小小众页面 <i>Extras</i></router-link>
      <router-link to="/changelog" active-class="active">更新日志 <i>Changelog</i></router-link>
      <router-link to="/contact" active-class="active">联系我们 <i>Contact</i></router-link>
    </div>

    <div class="nav-user">
      <template v-if="auth.isLoggedIn">
        <router-link v-if="auth.isAdmin" to="/admin" class="admin-link">管理</router-link>
        <router-link to="/profile" class="user-greeting">
          <span class="nav-avatar-wrap">
            <img v-if="avatarSrc" class="nav-avatar" :src="avatarSrc" alt="" @error="onAvatarError" />
            <span class="nav-avatar-fallback">{{ displayName.charAt(0).toUpperCase() }}</span>
          </span>
          {{ displayName }}
        </router-link>
        <button class="btn btn-logout" @click="logout">退出</button>
      </template>
      <template v-else>
        <button class="btn btn-login" @click="openLogin">登录</button>
        <button class="btn btn-register" @click="openRegister">注册</button>
      </template>
    </div>
  </nav>
</template>

<script setup>
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth.js'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const displayName = computed(() => auth.user?.nickname || auth.user?.username || '用户')

const avatarSrc = computed(() => {
  const avatar = auth.user?.avatar
  if (!avatar) return ''
  if (avatar.startsWith('/') || avatar.startsWith('http')) return avatar
  if (avatar.includes('/')) return '/' + avatar
  return '/uploads/avatars/' + avatar
})

function onAvatarError(e) {
  e.target.style.display = 'none'
}

function openLogin() {
  router.push({ query: { ...route.query, action: 'login' } })
}

function openRegister() {
  router.push({ query: { ...route.query, action: 'register' } })
}

async function logout() {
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

@media (max-width: 768px) {
  .navbar {
    padding: 1rem;
  }

  .nav-links {
    order: 3;
    width: 100%;
    justify-content: center;
    gap: 1rem;
    margin-top: 0.5rem;
  }

  .nav-links a {
    font-size: 0.85rem;
  }
}
</style>
