<template>
  <div>
    <h1 class="section-title">个人中心</h1>

    <div class="profile-container">
      <div v-if="!auth.isLoggedIn" class="profile-card login-hint">
        <p>请先登录后查看个人中心</p>
        <button class="btn-primary" @click="openLogin">去登录</button>
      </div>

      <div v-else-if="loading" class="profile-loading">
        加载中...
      </div>

      <template v-else>
        <div class="profile-card">
          <div class="profile-avatar" title="点击更换头像" @click="selectAvatar">
            <img v-if="avatarSrc" :src="avatarSrc" alt="头像" />
            <span v-else class="avatar-initial">{{ initial }}</span>
            <div class="avatar-overlay">更换头像</div>
          </div>
          <input
            ref="avatarInput"
            type="file"
            accept="image/jpeg,image/png,image/gif,image/webp"
            style="display: none"
            @change="uploadAvatar"
          />

          <div class="profile-info">
            <div class="profile-row">
              <span class="profile-label">用户名</span>
              <span class="profile-value readonly">{{ profile.username }}</span>
            </div>
            <div class="profile-row">
              <span class="profile-label">邮箱</span>
              <span class="profile-value">
                <input v-model="form.email" type="email" maxlength="50" placeholder="设置邮箱" />
              </span>
            </div>
            <div class="profile-row">
              <span class="profile-label">昵称</span>
              <span class="profile-value">
                <input v-model="form.nickname" type="text" maxlength="30" placeholder="设置昵称" />
              </span>
            </div>
            <div class="profile-row">
              <span class="profile-label">手机号</span>
              <span class="profile-value">
                <input v-model="form.phone" type="tel" maxlength="11" placeholder="设置手机号" />
              </span>
            </div>
          </div>

          <div class="profile-actions">
            <button class="btn-save" :disabled="saving" @click="saveProfile">
              {{ saving ? '保存中...' : '保存修改' }}
            </button>
          </div>
          <p v-if="profileMsg" class="profile-msg" :class="profileMsgType">{{ profileMsg }}</p>
        </div>

        <div class="profile-card password-card">
          <h2>修改密码</h2>
          <div class="password-row">
            <span class="password-label">原密码</span>
            <span class="password-value">
              <input v-model="pwd.old" type="password" autocomplete="current-password" maxlength="20" placeholder="请输入原密码" />
            </span>
          </div>
          <div class="password-row">
            <span class="password-label">新密码</span>
            <span class="password-value">
              <input v-model="pwd.new" type="password" autocomplete="new-password" maxlength="20" placeholder="8-20 位，数字/字母/字符" />
            </span>
          </div>
          <div class="password-row">
            <span class="password-label">确认新密码</span>
            <span class="password-value">
              <input v-model="pwd.confirm" type="password" autocomplete="new-password" maxlength="20" placeholder="再次输入新密码" />
            </span>
          </div>
          <p class="password-hint">新密码需为 8-20 位，可使用数字、字母和特殊字符</p>
          <div class="password-actions">
            <button class="btn-save" :disabled="changingPwd" @click="changePassword">
              {{ changingPwd ? '修改中...' : '修改密码' }}
            </button>
          </div>
          <p v-if="pwdMsg" class="password-msg" :class="pwdMsgType">{{ pwdMsg }}</p>
        </div>

        <div class="history-section">
          <div class="history-title-row">
            <h2>浏览记录</h2>
            <span class="history-count">共 {{ history.length }} 条</span>
          </div>
          <div class="history-list">
            <div v-if="history.length === 0" class="history-empty">
              还没有浏览记录，去逛逛吧~
            </div>
            <div v-for="(h, i) in history" :key="i" class="history-item">
              <router-link v-if="historyLink(h.page_url)" :to="historyLink(h.page_url)">
                {{ h.page_name }}
              </router-link>
              <span v-else>{{ h.page_name }}</span>
              <span class="time">{{ formatTime(h.visited_at) }}</span>
            </div>
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth.js'
import { useProfileApi } from '@/api/profile.js'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { fetchProfile, fetchHistory, updateProfile, changePassword: apiChangePassword, uploadAvatar: apiUploadAvatar } = useProfileApi()

const profile = ref({})
const form = ref({ nickname: '', phone: '', email: '' })
const history = ref([])
const loading = ref(false)
const saving = ref(false)
const changingPwd = ref(false)
const avatarInput = ref(null)

const profileMsg = ref('')
const profileMsgType = ref('')
const pwdMsg = ref('')
const pwdMsgType = ref('')

const pwd = ref({ old: '', new: '', confirm: '' })

const initial = computed(() => {
  const name = profile.value.nickname || profile.value.username || ''
  return name.charAt(0).toUpperCase()
})

const avatarSrc = computed(() => {
  const avatar = profile.value.avatar
  if (!avatar) return ''
  if (avatar.startsWith('/') || avatar.startsWith('http')) return avatar
  if (avatar.includes('/')) return '/' + avatar
  return '/uploads/avatars/' + avatar
})

function openLogin() {
  router.push({ query: { ...route.query, action: 'login' } })
}

function setProfileMsg(text, type) {
  profileMsg.value = text
  profileMsgType.value = type
}

function setPwdMsg(text, type) {
  pwdMsg.value = text
  pwdMsgType.value = type
}

async function loadProfile() {
  if (!auth.isLoggedIn) return
  loading.value = true
  const [pr, hr] = await Promise.all([fetchProfile(), fetchHistory()])
  loading.value = false

  if (pr.ok) {
    profile.value = pr.user || {}
    form.value = {
      nickname: profile.value.nickname || '',
      phone: profile.value.phone || '',
      email: profile.value.email || ''
    }
    // 同步更新全局用户状态
    auth.setUser({ ...auth.user, ...profile.value })
  } else {
    setProfileMsg(pr.message || '加载失败', 'err')
  }

  if (hr.ok) {
    history.value = hr.history || []
  }
}

async function saveProfile() {
  setProfileMsg('保存中...', '')
  saving.value = true
  const res = await updateProfile({
    nickname: form.value.nickname.trim(),
    phone: form.value.phone.trim(),
    email: form.value.email.trim()
  })
  saving.value = false

  if (res.ok) {
    setProfileMsg(res.message || '资料更新成功', 'ok')
    profile.value.nickname = form.value.nickname.trim() || profile.value.nickname
    profile.value.phone = form.value.phone.trim() || profile.value.phone
    profile.value.email = form.value.email.trim() || profile.value.email
    auth.setUser({ ...auth.user, ...profile.value })
  } else {
    setProfileMsg(res.message || '保存失败', 'err')
  }
}

async function changePassword() {
  setPwdMsg('', '')

  if (!pwd.value.old) {
    setPwdMsg('请输入原密码', 'err')
    return
  }
  if (!/^\S{8,20}$/.test(pwd.value.new)) {
    setPwdMsg('新密码需为 8-20 位，可使用数字、字母和特殊字符', 'err')
    return
  }
  if (pwd.value.new !== pwd.value.confirm) {
    setPwdMsg('两次输入的新密码不一致', 'err')
    return
  }

  changingPwd.value = true
  const res = await apiChangePassword({
    oldPassword: pwd.value.old,
    newPassword: pwd.value.new,
    confirmPassword: pwd.value.confirm
  })
  changingPwd.value = false

  if (res.ok) {
    setPwdMsg(res.message || '密码修改成功', 'ok')
    pwd.value = { old: '', new: '', confirm: '' }
  } else {
    setPwdMsg(res.message || '修改失败', 'err')
  }
}

function selectAvatar() {
  avatarInput.value?.click()
}

async function uploadAvatar() {
  const file = avatarInput.value.files[0]
  if (!file) return

  if (file.size > 2 * 1024 * 1024) {
    setProfileMsg('文件不能超过 2MB', 'err')
    avatarInput.value.value = ''
    return
  }

  const res = await apiUploadAvatar(file)
  avatarInput.value.value = ''

  if (res.ok) {
    profile.value.avatar = res.avatar
    auth.setUser({ ...auth.user, avatar: res.avatar })
    setProfileMsg('头像上传成功', 'ok')
  } else {
    setProfileMsg(res.message || '上传失败', 'err')
  }
}

function formatTime(value) {
  if (!value) return ''
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  const diff = Date.now() - d.getTime()
  if (diff < 60000) return '刚刚'
  if (diff < 3600000) return Math.floor(diff / 60000) + '分钟前'
  if (diff < 86400000) return Math.floor(diff / 3600000) + '小时前'
  return d.toLocaleDateString('zh-CN') + ' ' + d.toLocaleTimeString('zh-CN', { hour: '2-digit', minute: '2-digit' })
}

const pageUrlMap = {
  'index.html': '/',
  'pages/profile.html': '/profile',
  'pages/gallery.html': '/gallery',
  'pages/contact.html': '/contact',
  'pages/changelog.html': '/changelog',
  'pages/games.html': '/games',
  'pages/confession.html': '/extras/confession',
  'pages/moodboard.html': '/extras/moodboard',
  'pages/fortune.html': '/extras/fortune',
  'pages/spicy-meter.html': '/extras/spicy-meter'
}

function historyLink(url) {
  return pageUrlMap[url] || null
}

onMounted(loadProfile)
watch(() => auth.isLoggedIn, (loggedIn) => {
  if (loggedIn) loadProfile()
})
</script>

<style scoped>
.profile-container {
  max-width: 600px;
  margin: 0 auto;
}

.profile-loading {
  text-align: center;
  color: var(--text-dim);
  padding: 2rem;
}

.profile-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 2rem;
  margin-bottom: 2rem;
}

.login-hint {
  text-align: center;
}

.login-hint p {
  color: var(--text-dim);
  margin-bottom: 1rem;
}

.profile-avatar {
  width: 80px;
  height: 80px;
  border-radius: 50%;
  background: var(--accent);
  color: var(--accent-ink);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2rem;
  font-weight: 900;
  margin: 0 auto 1.5rem;
  position: relative;
  cursor: pointer;
  overflow: hidden;
  transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.profile-avatar:hover {
  transform: scale(1.05);
  box-shadow: 0 8px 20px rgba(74, 69, 64, 0.18);
}

.profile-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 50%;
}

.avatar-overlay {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  background: rgba(0, 0, 0, 0.45);
  color: var(--bg);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.75rem;
  font-weight: 600;
  opacity: 0;
  transition: opacity 0.3s ease;
}

.profile-avatar:hover .avatar-overlay {
  opacity: 1;
}

.avatar-initial {
  font-size: 2rem;
  font-weight: 900;
}

.profile-info {
  margin-bottom: 1.5rem;
}

.profile-row {
  display: flex;
  align-items: center;
  padding: 0.8rem 0;
  border-bottom: 1px solid var(--border);
}

.profile-row:last-child {
  border-bottom: none;
}

.profile-label {
  width: 80px;
  flex-shrink: 0;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.profile-value {
  flex: 1;
  font-size: 0.95rem;
  color: var(--text);
}

.profile-value input {
  width: 100%;
  padding: 0.5rem 0.7rem;
  border-radius: 6px;
  background: var(--bg);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.profile-value input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.profile-value.readonly {
  color: var(--text-dim);
}

.profile-actions,
.password-actions {
  text-align: center;
  margin-top: 1.5rem;
}

.btn-save {
  padding: 0.7rem 2rem;
  border-radius: 8px;
  background: var(--accent);
  color: var(--accent-ink);
  border: none;
  font-weight: 700;
  cursor: pointer;
  font-size: 0.95rem;
  transition: transform 0.2s, box-shadow 0.2s, background-color 0.2s;
}

.btn-save:hover:not(:disabled) {
  filter: brightness(1.05);
  transform: translateY(-1px);
  box-shadow: 0 6px 16px rgba(74, 69, 64, 0.15);
}

.btn-save:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.profile-msg,
.password-msg {
  text-align: center;
  margin-top: 0.75rem;
  font-size: 0.85rem;
  min-height: 20px;
}

.profile-msg.ok,
.password-msg.ok {
  color: #4caf50;
}

.profile-msg.err,
.password-msg.err {
  color: #ff6b6b;
}

.password-card h2 {
  font-size: 1rem;
  font-weight: 700;
  margin: 0 0 1rem;
  color: var(--text);
}

.password-row {
  display: flex;
  align-items: center;
  padding: 0.7rem 0;
  border-bottom: 1px solid var(--border);
}

.password-row:last-of-type {
  border-bottom: none;
}

.password-label {
  width: 80px;
  flex-shrink: 0;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.password-value {
  flex: 1;
}

.password-value input {
  width: 100%;
  padding: 0.5rem 0.7rem;
  border-radius: 6px;
  background: var(--bg);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.password-value input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.password-hint {
  font-size: 0.78rem;
  color: var(--text-dim);
  margin-top: 0.5rem;
}

.history-section {
  margin-bottom: 2rem;
}

.history-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 1rem;
}

.history-title-row h2 {
  font-size: 1.1rem;
  font-weight: 700;
}

.history-count {
  font-size: 0.8rem;
  color: var(--text-dim);
}

.history-list {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.25rem;
}

.history-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0.6rem 0;
  border-bottom: 1px solid var(--border);
  font-size: 0.9rem;
}

.history-item:last-child {
  border-bottom: none;
}

.history-item a {
  color: var(--text);
  text-decoration: none;
}

.history-item a:hover {
  color: var(--accent);
}

.history-item .time {
  color: var(--text-dim);
  font-size: 0.8rem;
}

.history-empty {
  text-align: center;
  color: var(--text-dim);
  padding: 1.5rem;
}

.btn-primary {
  padding: 0.6rem 1.25rem;
  border-radius: 8px;
  background: var(--accent);
  color: var(--accent-ink);
  border: none;
  font-weight: 600;
  cursor: pointer;
}
</style>
