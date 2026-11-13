<template>
  <div class="authpage">
    <section class="authpage-card">
      <h1 class="authpage-title">重置密码</h1>

      <!-- 链接参数缺失 -->
      <template v-if="!selector || !token">
        <p class="authpage-sub">链接不完整，无法重置密码。</p>
        <div class="authpage-actions">
          <button type="button" class="authpage-btn" @click="goForgot">重新获取重置邮件</button>
        </div>
      </template>

      <!-- 链接预校验中 -->
      <template v-else-if="peekState === 'checking'">
        <div class="authpage-done">
          <div class="authpage-spinner"></div>
          <p class="authpage-done-text">正在校验重置链接，请稍候…</p>
        </div>
      </template>

      <!-- 已成功 -->
      <template v-else-if="done">
        <div class="authpage-done">
          <div class="authpage-done-icon">✓</div>
          <p class="authpage-done-title">密码重置成功</p>
          <p class="authpage-done-text">{{ doneMsg }}</p>
          <div class="authpage-actions">
            <button type="button" class="authpage-btn" @click="goAfter">进入个人中心</button>
          </div>
        </div>
      </template>

      <!-- 链接无效 / 已过期 / 已使用 -->
      <template v-else-if="fatal">
        <p class="authpage-sub">{{ fatal }}</p>
        <div class="authpage-actions">
          <button type="button" class="authpage-btn ghost" @click="goLogin">返回登录</button>
          <button type="button" class="authpage-btn" @click="goForgot">重新获取重置邮件</button>
        </div>
      </template>

      <!-- 表单 -->
      <template v-else>
        <p class="authpage-sub">请设置新的登录密码，重置后原密码立即失效</p>
        <form class="authpage-form" @submit.prevent="submit">
          <label class="authpage-field">
            <span class="authpage-label">新密码</span>
            <input
              v-model="newPassword"
              :type="showPwd ? 'text' : 'password'"
              autocomplete="new-password"
              maxlength="20"
              placeholder="8-20 位，不含空格"
              required
            />
          </label>
          <label class="authpage-field">
            <span class="authpage-label">确认新密码</span>
            <input
              v-model="confirmPassword"
              :type="showPwd ? 'text' : 'password'"
              autocomplete="new-password"
              maxlength="20"
              placeholder="再次输入新密码"
              required
            />
          </label>

          <label class="authpage-check">
            <input v-model="showPwd" type="checkbox" />
            <span>显示密码</span>
          </label>

          <p class="authpage-hint">密码需为 8-20 位，可使用数字、字母和特殊字符</p>

          <button type="submit" class="authpage-btn" :disabled="submitting">
            {{ submitting ? '提交中…' : '确认重置' }}
          </button>
        </form>
      </template>

      <p v-if="errMsg" class="authpage-msg err">{{ errMsg }}</p>
    </section>
  </div>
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
.authpage {
  max-width: 440px;
  margin: 0 auto;
  padding: 0.5rem 0 2rem;
}

.authpage-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 1.75rem 1.5rem;
}

.authpage-title {
  font-size: 1.35rem;
  font-weight: 700;
  margin-bottom: 0.4rem;
}

.authpage-sub {
  color: var(--text-dim);
  font-size: 0.88rem;
  margin-bottom: 1.4rem;
  line-height: 1.6;
}

.authpage-form {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.authpage-field {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.authpage-label {
  font-size: 0.85rem;
  color: var(--text);
}

.authpage-form input {
  width: 100%;
  padding: 0.7rem 0.75rem;
  border-radius: 8px;
  border: 1px solid var(--border);
  background: var(--bg);
  color: var(--text);
  font-size: 0.95rem;
  font-family: inherit;
  outline: none;
  transition: border-color 0.25s, box-shadow 0.25s;
}

.authpage-form input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.authpage-check {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.82rem;
  color: var(--text-dim);
  cursor: pointer;
}

.authpage-check input {
  width: 15px;
  height: 15px;
  accent-color: var(--accent);
}

.authpage-hint {
  font-size: 0.75rem;
  color: var(--text-dim);
  margin-top: -0.4rem;
}

.authpage-btn {
  padding: 0.72rem;
  border: none;
  border-radius: 8px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.95rem;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.2s, box-shadow 0.2s, opacity 0.2s;
}

.authpage-btn:hover:not(:disabled) {
  transform: translateY(-1px);
  box-shadow: 0 0 22px var(--accent-glow);
}

.authpage-btn:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.authpage-btn.ghost {
  background: transparent;
  border: 1px solid var(--border);
  color: var(--text);
}

.authpage-btn.ghost:hover:not(:disabled) {
  border-color: var(--accent);
  box-shadow: none;
}

.authpage-msg {
  margin-top: 1rem;
  font-size: 0.85rem;
  text-align: center;
}

.authpage-msg.err {
  color: #e05252;
}

.authpage-done {
  text-align: center;
}

.authpage-spinner {
  width: 40px;
  height: 40px;
  margin: 0.5rem auto 1rem;
  border-radius: 50%;
  border: 3px solid var(--border);
  border-top-color: var(--accent);
  animation: authpage-spin 0.9s linear infinite;
}

@keyframes authpage-spin {
  to { transform: rotate(360deg); }
}

.authpage-done-icon {
  width: 48px;
  height: 48px;
  margin: 0.25rem auto 0.75rem;
  border-radius: 50%;
  background: var(--accent);
  color: var(--accent-ink);
  font-size: 1.5rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
}

.authpage-done-title {
  font-size: 1.05rem;
  font-weight: 700;
  margin-bottom: 0.4rem;
}

.authpage-done-text {
  color: var(--text-dim);
  font-size: 0.88rem;
  line-height: 1.6;
  margin-bottom: 1.25rem;
}

.authpage-actions {
  display: flex;
  gap: 0.75rem;
}

.authpage-actions .authpage-btn {
  flex: 1;
}

/* ===== 移动端（≤768px）：平板 / 大屏手机 ===== */
@media (max-width: 768px) {
  .authpage {
    padding: 0 0.25rem 1.5rem;
  }

  .authpage-card {
    padding: 1.4rem 1.1rem;
  }

  .authpage-title {
    font-size: 1.2rem;
  }

  /* 副标题：收紧行高与下间距 */
  .authpage-sub {
    font-size: 0.86rem;
    line-height: 1.7;
    margin-bottom: 1.15rem;
    overflow-wrap: anywhere;
  }

  .authpage-form {
    gap: 0.9rem;
  }

  /* 触屏可用性底线：输入框高度不低于 44px */
  .authpage-form input {
    min-height: 44px;
  }

  /* 「显示密码」勾选行整行可点，抬高到 44px */
  .authpage-check {
    min-height: 44px;
    gap: 0.5rem;
    font-size: 0.84rem;
  }

  .authpage-check input {
    width: 18px;
    height: 18px;
  }

  .authpage-hint {
    font-size: 0.74rem;
    line-height: 1.5;
  }

  /* 按钮统一为居中容器，保证最小点按高度 */
  .authpage-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 44px;
  }

  .authpage-done .authpage-actions {
    margin-top: 1.15rem;
  }

  .authpage-done-icon {
    width: 46px;
    height: 46px;
    font-size: 1.4rem;
  }

  .authpage-done-title {
    font-size: 1.05rem;
  }

  .authpage-done-text {
    font-size: 0.86rem;
    overflow-wrap: anywhere;
  }

  .authpage-msg {
    font-size: 0.84rem;
    line-height: 1.6;
  }

  /* 链接预校验中的 loading 圆环 */
  .authpage-spinner {
    width: 36px;
    height: 36px;
  }
}

/* ===== 移动端（≤480px）：主流手机（重点） ===== */
@media (max-width: 480px) {
  .authpage {
    padding: 0 0.15rem 1.25rem;
  }

  .authpage-card {
    padding: 1.2rem 0.95rem;
    border-radius: 10px;
  }

  .authpage-title {
    font-size: 1.18rem;
    margin-bottom: 0.45rem;
  }

  .authpage-sub {
    font-size: 0.84rem;
    line-height: 1.65;
    margin-bottom: 1rem;
  }

  .authpage-label {
    font-size: 0.82rem;
  }

  .authpage-form {
    gap: 0.8rem;
  }

  .authpage-form input {
    padding: 0.7rem;
    font-size: 0.92rem;
    min-height: 46px;
  }

  /* 触屏下 focus 环略加粗，边缘更清晰 */
  .authpage-form input:focus {
    box-shadow: 0 0 0 3px var(--accent-glow);
  }

  .authpage-check {
    font-size: 0.82rem;
  }

  .authpage-hint {
    margin-top: -0.2rem;
    font-size: 0.72rem;
  }

  /* 主按钮占满整行，双按钮交给 .authpage-actions 纵向堆叠 */
  .authpage-btn {
    width: 100%;
    padding: 0.75rem;
    min-height: 46px;
    font-size: 0.93rem;
  }

  .authpage-actions {
    flex-direction: column;
    gap: 0.6rem;
  }

  .authpage-done .authpage-actions {
    margin-top: 1.05rem;
  }

  .authpage-done-icon {
    width: 44px;
    height: 44px;
    font-size: 1.3rem;
    margin-bottom: 0.7rem;
  }

  .authpage-done-title {
    font-size: 1rem;
  }

  .authpage-done-text {
    font-size: 0.84rem;
    line-height: 1.6;
  }

  .authpage-msg {
    margin-top: 0.9rem;
    font-size: 0.82rem;
  }

  .authpage-spinner {
    width: 34px;
    height: 34px;
    margin: 0.4rem auto 0.9rem;
  }
}

/* ===== 小屏安卓（≤360px）：字号与内边距再降一档 ===== */
@media (max-width: 360px) {
  .authpage-card {
    padding: 1.1rem 0.8rem;
  }

  .authpage-title {
    font-size: 1.08rem;
  }

  .authpage-sub {
    font-size: 0.82rem;
  }

  .authpage-form input {
    padding: 0.65rem;
    font-size: 0.88rem;
  }

  .authpage-btn {
    padding: 0.7rem;
    font-size: 0.9rem;
  }

  .authpage-done-title {
    font-size: 0.96rem;
  }

  .authpage-done-text {
    font-size: 0.82rem;
  }
}

/* ===== 横屏 / 矮屏：竖向空间紧张，整体压缩节奏 ===== */
@media (max-width: 768px) and (orientation: landscape),
       (max-height: 480px) {
  .authpage {
    padding-top: 0.25rem;
    padding-bottom: 1rem;
  }

  .authpage-card {
    padding: 1rem 1rem;
  }

  .authpage-title {
    font-size: 1.1rem;
    margin-bottom: 0.35rem;
  }

  .authpage-sub {
    margin-bottom: 0.85rem;
  }

  .authpage-done .authpage-actions {
    margin-top: 0.85rem;
  }

  .authpage-done-icon {
    width: 40px;
    height: 40px;
    font-size: 1.2rem;
    margin-bottom: 0.6rem;
  }

  .authpage-done-title {
    font-size: 0.98rem;
  }
}
</style>
