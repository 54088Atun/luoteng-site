<template>
  <teleport to="body">
    <div v-if="visible" class="auth-modal-overlay" @click.self="close">
      <div class="auth-modal" role="dialog" aria-modal="true" aria-label="登录或注册">
        <button class="auth-modal-close" aria-label="关闭" @click="close">×</button>

        <div class="auth-tabs">
          <button
            :class="['auth-tab', { active: mode === 'login' }]"
            :aria-pressed="mode === 'login'"
            @click="setMode('login')"
          >登录</button>
          <button
            :class="['auth-tab', { active: mode === 'register' }]"
            :aria-pressed="mode === 'register'"
            @click="setMode('register')"
          >注册</button>
        </div>

        <!-- 登录 -->
        <form v-if="mode === 'login'" class="auth-form" @submit.prevent="handleLogin">
          <label>
            账号
            <input v-model="loginForm.account" type="text" autocomplete="username" placeholder="用户名 / 手机号 / 邮箱" required />
          </label>
          <label>
            密码
            <input v-model="loginForm.password" type="password" autocomplete="current-password" placeholder="请输入密码" required />
          </label>
          <button type="button" class="auth-forgot" @click="goForgot">忘记密码？</button>
          <button type="submit" class="auth-submit" :disabled="submitting">
            {{ submitting ? '登录中...' : '登录' }}
          </button>
        </form>

        <!-- 注册 -->
        <form v-else class="auth-form" @submit.prevent="handleRegister">
          <label>
            用户名
            <input v-model="registerForm.username" type="text" autocomplete="username" placeholder="留空将自动生成" />
          </label>
          <label>
            邮箱
            <input v-model="registerForm.email" type="email" autocomplete="email" placeholder="用于接收验证邮件（必填）" required />
          </label>
          <label>
            手机号（选填）
            <input v-model="registerForm.phone" type="tel" autocomplete="tel" placeholder="选填，可用于登录" />
          </label>
          <label>
            密码
            <input v-model="registerForm.password" type="password" autocomplete="new-password" placeholder="8-20 位，不含空格" required />
          </label>
          <label>
            确认密码
            <input v-model="registerForm.confirm_password" type="password" autocomplete="new-password" placeholder="再次输入密码" required />
          </label>
          <p class="auth-hint">昵称将由系统自动生成，注册后可在个人中心修改</p>
          <button type="submit" class="auth-submit" :disabled="submitting">
            {{ submitting ? '注册中...' : '注册' }}
          </button>
        </form>

        <p v-if="message" class="auth-message" :class="messageType">{{ message }}</p>
      </div>
    </div>
  </teleport>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthApi } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { login, register } = useAuthApi()

/** query.action 可能是数组，统一收窄成字符串再判断 */
const actionQuery = computed(() => (typeof route.query.action === 'string' ? route.query.action : ''))

const visible = computed(() => ['login', 'register'].includes(actionQuery.value))
const mode = computed(() => actionQuery.value || 'login')

const submitting = ref(false)
const message = ref('')
const messageType = ref('')

const loginForm = ref({ account: '', password: '' })
const registerForm = ref({
  username: '',
  phone: '',
  email: '',
  password: '',
  confirm_password: ''
})

function setMode(m: 'login' | 'register'): void {
  message.value = ''
  router.replace({ query: { ...route.query, action: m } })
}

// 忘记密码：关闭弹层并跳转独立页面（含图形验证码，弹层空间不足）
function goForgot(): void {
  const q = { ...route.query }
  delete q.action
  const redirect = q.redirect
  delete q.redirect
  message.value = ''
  router.replace({ path: '/forgot-password', query: redirect ? { redirect } : {} })
}

function close(): void {
  const q = { ...route.query }
  delete q.action
  const redirect = q.redirect
  delete q.redirect
  message.value = ''
  // 登录前被守卫/麻将踢到登录页时，成功后返回原页面
  if (typeof redirect === 'string' && redirect.startsWith('/')) {
    router.replace(redirect)
    return
  }
  router.replace({ query: q })
}

// 登录成功后补签麻将 WS 凭证（mj_jwt），避免进房间被 401 误判未登录
async function refreshMjJwt(): Promise<void> {
  try {
    const r = await fetch('/api/mj/auth_jwt.php', { credentials: 'same-origin' })
    const d = await r.json()
    if (d.ok && d.token) {
      try { localStorage.setItem('mj_jwt', d.token) } catch { /* ignore */ }
    }
  } catch {
    // 麻将凭证为非关键路径，失败不影响主站登录
  }
}

watch(visible, (isVisible) => {
  if (!isVisible) message.value = ''
})

function showMessage(text: string, type: string): void {
  message.value = text
  messageType.value = type
}

async function handleLogin(): Promise<void> {
  message.value = ''
  if (!loginForm.value.account.trim() || !loginForm.value.password) {
    showMessage('请填写账号和密码', 'error')
    return
  }
  submitting.value = true
  const res = await login(loginForm.value.account.trim(), loginForm.value.password)
  submitting.value = false

  if (res.success) {
    auth.setUser(res.user)
    await auth.checkSession()
    await refreshMjJwt()
    // 已登录但邮箱未验证 → 引导到绑定 / 验证页（D2/D4 懒验证引导，不拦截登录本身）
    if (auth.needsEmailVerify) {
      const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : ''
      message.value = ''
      router.replace({ path: '/bind-email', query: redirect ? { redirect } : {} })
      return
    }
    showMessage(res.message || '登录成功', 'success')
    setTimeout(close, 600)
  } else {
    showMessage(res.message || res.msg || '登录失败', 'error')
  }
}

async function handleRegister(): Promise<void> {
  message.value = ''
  if (!registerForm.value.email.trim()) {
    showMessage('请填写邮箱', 'error')
    return
  }
  if (!registerForm.value.password || registerForm.value.password !== registerForm.value.confirm_password) {
    showMessage('两次输入的密码不一致', 'error')
    return
  }

  submitting.value = true
  const payload = {
    username: registerForm.value.username.trim(),
    phone: registerForm.value.phone.trim(),
    email: registerForm.value.email.trim(),
    password: registerForm.value.password,
    confirm_password: registerForm.value.confirm_password
  }
  const res = await register(payload)
  submitting.value = false

  if (res.success) {
    auth.setUser(res.user)
    await auth.checkSession()
    await refreshMjJwt()
    // 注册后邮箱必填但未验证：直接引导去验证页（验证邮件已随注册自动发出）
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : ''
    message.value = ''
    router.replace({ path: '/bind-email', query: redirect ? { redirect } : {} })
  } else {
    showMessage(res.message || res.msg || '注册失败', 'error')
  }
}
</script>

<style scoped>
.auth-modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  padding: 1rem;
  animation: fadeIn 0.2s ease;
}

.auth-modal {
  position: relative;
  width: 100%;
  max-width: 420px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 1.5rem;
  animation: slideUp 0.25s ease;
}

@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes slideUp {
  from { opacity: 0; transform: translateY(16px); }
  to { opacity: 1; transform: translateY(0); }
}

.auth-modal-close {
  position: absolute;
  top: 0.75rem;
  right: 0.75rem;
  width: 32px;
  height: 32px;
  border: none;
  background: transparent;
  color: var(--text-dim);
  font-size: 1.4rem;
  line-height: 1;
  cursor: pointer;
  border-radius: 50%;
  transition: background 0.2s, color 0.2s;
}

.auth-modal-close:hover {
  background: var(--surface-hover);
  color: var(--text);
}

.auth-tabs {
  display: flex;
  gap: 0.5rem;
  margin-bottom: 1.25rem;
  border-bottom: 1px solid var(--border);
}

.auth-tab {
  flex: 1;
  padding: 0.6rem;
  border: none;
  background: transparent;
  color: var(--text-dim);
  font-size: 1rem;
  cursor: pointer;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  transition: color 0.2s, border-color 0.2s;
}

.auth-tab.active {
  color: var(--accent);
  border-bottom-color: var(--accent);
}

.auth-form {
  display: flex;
  flex-direction: column;
  gap: 0.9rem;
}

.auth-form label {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  font-size: 0.85rem;
  color: var(--text);
}

.auth-form input {
  padding: 0.65rem 0.75rem;
  border-radius: 8px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.auth-form input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.auth-hint {
  font-size: 0.75rem;
  color: var(--text-dim);
  line-height: 1.6;
  margin-top: -0.2rem;
}

.auth-forgot {
  align-self: flex-end;
  margin-top: -0.3rem;
  padding: 0;
  border: none;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.8rem;
  cursor: pointer;
  transition: color 0.2s;
}

.auth-forgot:hover {
  color: var(--accent);
}

.auth-submit {
  margin-top: 0.5rem;
  padding: 0.7rem;
  border: none;
  border-radius: 8px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.95rem;
  font-weight: 700;
  cursor: pointer;
  transition: opacity 0.2s, transform 0.2s;
}

.auth-submit:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.auth-submit:hover:not(:disabled) {
  transform: translateY(-1px);
  opacity: 0.95;
}

.auth-message {
  margin-top: 1rem;
  text-align: center;
  font-size: 0.85rem;
}

.auth-message.success {
  color: #0f6;
}

.auth-message.error {
  color: #f66;
}

/* ---------- 极光玻璃皮肤 ---------- */
.auth-modal-overlay {
  background: rgba(3, 5, 16, 0.72);
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
}

.auth-modal {
  max-width: 440px;
  padding: 1.75rem;
  border: 1px solid var(--glass-line);
  border-radius: 22px;
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(26px) saturate(160%);
  backdrop-filter: blur(26px) saturate(160%);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 60px 100px -60px rgba(0, 0, 0, 0.95),
    0 0 70px -36px color-mix(in srgb, var(--accent) 60%, transparent);
  overflow: hidden;
}

.auth-modal::before {
  content: '';
  position: absolute;
  top: 0;
  left: 22px;
  right: 22px;
  height: 1px;
  background: linear-gradient(
    90deg,
    transparent,
    color-mix(in srgb, var(--accent) 65%, transparent) 35%,
    color-mix(in srgb, var(--accent2) 45%, transparent) 65%,
    transparent
  );
}

.auth-tabs {
  border-bottom: 1px solid var(--line);
}

.auth-tab.active {
  font-weight: 700;
}

.auth-form input {
  border: 1px solid var(--glass-line);
  border-radius: 12px;
  background: color-mix(in srgb, var(--surface) 62%, transparent);
  transition: border-color var(--dur-base) var(--ease-out), box-shadow var(--dur-base) var(--ease-out);
}

.auth-form input:focus {
  border-color: color-mix(in srgb, var(--accent) 62%, transparent);
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--accent) 12%, transparent);
}

.auth-submit {
  border-radius: 999px;
  padding: 0.78rem;
  box-shadow: 0 16px 32px -20px color-mix(in srgb, var(--accent) 95%, transparent);
}

.auth-modal-close:hover {
  background: color-mix(in srgb, var(--accent) 16%, transparent);
}
</style>