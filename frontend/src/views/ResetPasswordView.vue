<template>
  <section class="formpage formpage--auth">
    <header class="formpage__head">
      <h1>重置密码</h1>
      <p v-if="!selector || !token" class="formpage__sub">链接不完整，无法重置密码。</p>
      <p v-else-if="peekState === 'checking'" class="formpage__sub">正在校验重置链接，请稍候…</p>
      <p v-else-if="done" class="formpage__sub">密码已更新，原密码已失效。</p>
      <p v-else-if="fatal" class="formpage__sub">{{ fatal }}</p>
      <p v-else class="formpage__sub">请设置新的登录密码，重置后原密码立即失效</p>
    </header>

    <div class="formcard">
      <!-- 链接参数缺失 -->
      <template v-if="!selector || !token">
        <div class="f-actions f-actions--split">
          <button type="button" class="f-btn f-btn--primary" @click="goForgot">重新获取重置邮件</button>
        </div>
      </template>

      <!-- 链接预校验中 -->
      <template v-else-if="peekState === 'checking'">
        <div class="done">
          <div class="spinner" role="status" aria-label="正在校验重置链接"></div>
          <p class="done__text">正在校验重置链接，请稍候…</p>
        </div>
      </template>

      <!-- 已成功 -->
      <template v-else-if="done">
        <div class="done">
          <div class="done__icon" aria-hidden="true">✓</div>
          <p class="done__title">密码重置成功</p>
          <p class="done__text">{{ doneMsg }}</p>
          <div class="f-actions f-actions--split">
            <button type="button" class="f-btn f-btn--primary" @click="goAfter">进入个人中心</button>
          </div>
        </div>
      </template>

      <!-- 链接无效 / 已过期 / 已使用 -->
      <template v-else-if="fatal">
        <div class="f-actions f-actions--split">
          <button type="button" class="f-btn f-btn--ghost" @click="goLogin">返回登录</button>
          <button type="button" class="f-btn f-btn--primary" @click="goForgot">重新获取重置邮件</button>
        </div>
      </template>

      <!-- 表单 -->
      <template v-else>
        <form class="f-form" @submit.prevent="submit">
          <label class="f-row">
            <span class="f-label">新密码</span>
            <input
              v-model="newPassword"
              class="f-input"
              :type="showPwd ? 'text' : 'password'"
              autocomplete="new-password"
              maxlength="20"
              placeholder="8-20 位，不含空格"
              required
            />
          </label>
          <label class="f-row">
            <span class="f-label">确认新密码</span>
            <input
              v-model="confirmPassword"
              class="f-input"
              :type="showPwd ? 'text' : 'password'"
              autocomplete="new-password"
              maxlength="20"
              placeholder="再次输入新密码"
              required
            />
          </label>

          <label class="f-check">
            <input v-model="showPwd" type="checkbox" />
            <span>显示密码</span>
          </label>

          <p class="f-hint">密码需为 8-20 位，可使用数字、字母和特殊字符</p>

          <button type="submit" class="f-btn f-btn--primary f-btn--block" :disabled="submitting">
            {{ submitting ? '提交中…' : '确认重置' }}
          </button>
        </form>
      </template>

      <p v-if="errMsg" class="f-error" role="alert">{{ errMsg }}</p>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthApi } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'

// 与 useApi 一致的基础路径（公开的链接预校验接口直接用原生 fetch）
const API_BASE = import.meta.env.VITE_API_BASE_URL || '/api'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { resetPassword } = useAuthApi()

const selector = computed(() => (typeof route.query.selector === 'string' ? route.query.selector : ''))
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))

const newPassword = ref('')
const confirmPassword = ref('')
const showPwd = ref(false)
const submitting = ref(false)
const errMsg = ref('')
const fatal = ref('')
const done = ref(false)
const doneMsg = ref('密码重置成功，已自动登录')
// 链接预校验：'checking' | 'ok' | 'invalid'
const peekState = ref<'checking' | 'ok' | 'invalid'>('checking')

const redirect = computed(() => {
  const r = route.query.redirect
  return typeof r === 'string' && r.startsWith('/') ? r : ''
})

// 前置校验重置链接：无效/已用/过期/不匹配时提前给出提示，避免用户白填一遍密码。
// 请求失败一律静默降级为可填表单，保持原有行为，不阻塞页面。
async function peekLink(): Promise<void> {
  if (!selector.value || !token.value) return
  peekState.value = 'checking'
  try {
    const params = new URLSearchParams({
      selector: selector.value,
      token: token.value,
      purpose: 'reset'
    })
    const base = API_BASE.endsWith('/') ? API_BASE.slice(0, -1) : API_BASE
    const res = await fetch(`${base}/email_token_peek.php?${params.toString()}`, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    const data = await res.json()
    if (data && data.ok && data.valid === false) {
      fatal.value = data.msg || '链接无效或已失效，请重新获取'
      peekState.value = 'invalid'
    } else {
      peekState.value = 'ok'
    }
  } catch {
    // 静默降级：接口不可用时不影响用户正常提交
    peekState.value = 'ok'
  }
}

onMounted(peekLink)

async function submit(): Promise<void> {
  errMsg.value = ''
  if (!/^\S{8,20}$/.test(newPassword.value)) {
    errMsg.value = '密码需为 8-20 位，可使用数字、字母和特殊字符'
    return
  }
  if (newPassword.value !== confirmPassword.value) {
    errMsg.value = '两次输入的密码不一致'
    return
  }

  submitting.value = true
  const res = await resetPassword({
    selector: selector.value,
    token: token.value,
    new_password: newPassword.value,
    confirm_password: confirmPassword.value
  })
  submitting.value = false

  if (res.success) {
    doneMsg.value = res.message || res.msg || '密码重置成功，已自动登录'
    done.value = true
    // 重置接口已自动登录，刷新本地会话（含新 CSRF 与验证状态）
    await auth.checkSession()
  } else {
    const code = res.code || ''
    if (['not_found', 'used', 'expired', 'mismatch'].includes(code)) {
      fatal.value = res.message || res.msg || '链接无效或已失效，请重新获取'
    } else {
      errMsg.value = res.message || res.msg || '重置失败，请稍后重试'
    }
  }
}

function goForgot(): void {
  router.push('/forgot-password')
}

function goLogin(): void {
  router.push({ path: '/', query: { action: 'login' } })
}

async function goAfter(): Promise<void> {
  if (redirect.value) {
    router.push(redirect.value)
    return
  }
  router.push('/profile')
}
</script>

<style scoped>
/* ---------- 表单页骨架（居中单列 + 玻璃卡，对齐投稿页结构） ---------- */
.formpage {
  display: flex;
  flex-direction: column;
  gap: 18px;
  max-width: 640px;
  margin: 0 auto;
  padding: 8px 0 64px;
  color: var(--text);
}

.formpage--auth {
  max-width: 480px;
}

.formpage__head h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.formpage__sub {
  margin: 0;
  color: var(--text-3);
  font-size: 14px;
  line-height: 1.75;
  overflow-wrap: anywhere;
}

.formcard {
  display: grid;
  gap: 18px;
  padding: 24px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

.f-form {
  display: grid;
  gap: 16px;
}

.f-row {
  display: grid;
  gap: 8px;
}

.f-label {
  color: var(--text-dim);
  font-size: 13px;
  font-weight: 700;
}

.f-input {
  width: 100%;
  min-height: 44px;
  padding: 0 14px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-md);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text);
  font-family: inherit;
  font-size: 14px;
  transition:
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.f-input:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 62%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent);
}

.f-check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 44px;
  color: var(--text-dim);
  font-size: 13px;
  cursor: pointer;
}

.f-check input {
  width: 17px;
  height: 17px;
  accent-color: var(--accent);
}

.f-hint {
  margin: 0;
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.5;
}

.f-error {
  margin: 0;
  color: var(--state-error);
  font-size: 13px;
  line-height: 1.6;
  text-align: center;
}

.f-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 46px;
  padding: 0 26px;
  border-radius: var(--radius-pill);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease);
}

.f-btn--primary {
  border: 0;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.f-btn--ghost {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg-soft);
  color: var(--text);
}

.f-btn--ghost:hover:not(:disabled) {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  color: var(--accent);
}

.f-btn--primary:hover:not(:disabled) {
  transform: translateY(-1px);
}

.f-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.f-btn:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.f-btn--block {
  width: 100%;
}

.f-actions {
  display: flex;
  gap: 10px;
}

.f-actions--split > .f-btn {
  flex: 1 1 0;
}

/* ---------- 成功 / 校验中 ---------- */
.done {
  display: grid;
  justify-items: center;
  gap: 10px;
  text-align: center;
}

.done__icon {
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 22px;
  font-weight: 800;
  box-shadow: 0 16px 34px -20px color-mix(in srgb, var(--accent) 95%, transparent);
}

.done__title {
  margin: 0;
  font-size: 19px;
  font-weight: 800;
}

.done__text {
  margin: 0;
  color: var(--text-dim);
  font-size: 13.5px;
  line-height: 1.7;
  overflow-wrap: anywhere;
}

.spinner {
  width: 38px;
  height: 38px;
  border: 3px solid var(--glass-line);
  border-top-color: var(--accent);
  border-radius: 50%;
  animation: reset-spin 0.9s linear infinite;
}

@keyframes reset-spin {
  to {
    transform: rotate(360deg);
  }
}

@media (max-width: 640px) {
  .formpage {
    gap: 14px;
    padding: 4px 0 48px;
  }

  .formcard {
    gap: 16px;
    padding: 18px 16px;
  }
}

@media (max-width: 480px) {
  .f-actions {
    flex-direction: column;
  }
}

@media (prefers-reduced-motion: reduce) {
  .f-input,
  .f-btn {
    transition: none;
  }

  .f-btn--primary:hover:not(:disabled) {
    transform: none;
  }

  .spinner {
    animation: none;
    border-top-color: var(--accent);
  }
}
</style>
