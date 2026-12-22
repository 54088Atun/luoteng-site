<template>
  <section class="formpage formpage--auth">
    <header class="formpage__head">
      <h1>邮箱验证</h1>
      <p class="formpage__sub">完成邮箱验证后即可投稿、评论与互动。</p>
    </header>

    <div class="formcard">
      <!-- 未登录 -->
      <template v-if="phase === 'login'">
        <p class="f-sub">请先登录后再进行邮箱验证。</p>
        <div class="f-actions f-actions--split">
          <button type="button" class="f-btn f-btn--primary" @click="goLogin">去登录</button>
        </div>
      </template>

      <!-- 已完成验证（含豁免角色） -->
      <template v-else-if="phase === 'ok'">
        <div class="done">
          <div class="done__icon" aria-hidden="true">✓</div>
          <p class="done__title">邮箱已完成验证</p>
          <p class="done__text">
            <template v-if="auth.user?.email">当前邮箱：{{ auth.user.email }}</template>
            <template v-else>该账号无需邮箱验证。</template>
          </p>
          <div class="f-actions f-actions--split">
            <button type="button" class="f-btn f-btn--primary" @click="goAfter">{{ afterText }}</button>
          </div>
        </div>
      </template>

      <!-- 已绑邮箱但未验证：重发 -->
      <template v-else-if="phase === 'resend'">
        <p class="f-sub">
          你的邮箱 <strong>{{ auth.user?.email }}</strong> 尚未完成验证。<br />
          完成验证后即可投稿、评论与互动。
        </p>
        <div class="f-actions f-actions--col">
          <button type="button" class="f-btn f-btn--primary" :disabled="busy" @click="resend">
            {{ busy ? '发送中…' : '重新发送验证邮件' }}
          </button>
          <button type="button" class="f-btn f-btn--ghost" @click="goChangeEmail">更换邮箱</button>
        </div>
        <ul class="f-tips">
          <li>邮件可能在垃圾箱，请一并查看</li>
          <li>链接 1 小时内有效</li>
          <li>若已多次发送，请以最新一封邮件为准</li>
        </ul>
      </template>

      <!-- 未绑邮箱：绑定 -->
      <template v-else>
        <p class="f-sub">
          你的账号还没有绑定邮箱。<br />
          绑定后我们会发送一封验证邮件，验证通过即可解锁全部功能。
        </p>
        <form class="f-form" @submit.prevent="bind">
          <label class="f-row">
            <span class="f-label">邮箱</span>
            <input
              v-model="email"
              class="f-input"
              type="email"
              autocomplete="email"
              placeholder="请输入常用邮箱"
              required
            />
          </label>
          <button type="submit" class="f-btn f-btn--primary f-btn--block" :disabled="busy">
            {{ busy ? '发送中…' : '绑定并发送验证邮件' }}
          </button>
        </form>
        <button type="button" class="f-skip" @click="goAfter">稍后再说</button>
      </template>

      <p v-if="msg" class="f-msg" :class="msgType" role="status">{{ msg }}</p>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthApi } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { bindEmail, sendVerifyEmail } = useAuthApi()

const email = ref('')
const busy = ref(false)
const msg = ref('')
const msgType = ref('')

const redirect = computed(() => {
  const r = route.query.redirect
  return typeof r === 'string' && r.startsWith('/') ? r : ''
})

const afterText = computed(() => (redirect.value ? '继续之前的操作' : '进入个人中心'))

// 页面形态：未登录 / 已验证 / 待重发 / 待绑定
const phase = computed<'login' | 'ok' | 'resend' | 'bind'>(() => {
  if (!auth.isLoggedIn) return 'login'
  if (auth.emailVerified) return 'ok'
  if (auth.hasEmail) return 'resend'
  return 'bind'
})

onMounted(async () => {
  // 深链进入时确保会话已加载（守卫可能未取到用户信息）
  if (!auth.user) await auth.checkSession()
  if (auth.user?.email) email.value = ''
})

function setMsg(text: string, type: string): void {
  msg.value = text
  msgType.value = type
}

async function bind(): Promise<void> {
  setMsg('', '')
  const value = email.value.trim()
  if (!value) {
    setMsg('请输入邮箱', 'err')
    return
  }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
    setMsg('邮箱格式不正确', 'err')
    return
  }

  busy.value = true
  if (!auth.csrfToken) await auth.checkSession()
  const res = await bindEmail(value)
  busy.value = false

  if (res.success) {
    await auth.checkSession()
    setMsg(res.message || res.msg || '验证邮件已发送，请查收（含垃圾箱）', 'ok')
  } else {
    setMsg(res.message || res.msg || '绑定失败，请稍后重试', 'err')
  }
}

async function resend(): Promise<void> {
  setMsg('', '')
  busy.value = true
  if (!auth.csrfToken) await auth.checkSession()
  const res = await sendVerifyEmail()
  busy.value = false

  if (res.success) {
    setMsg(res.message || res.msg || '验证邮件已发送，请查收（含垃圾箱）', 'ok')
  } else if (res.need_email_bind) {
    await auth.checkSession()
    setMsg(res.message || res.msg || '请先绑定邮箱', 'err')
  } else {
    setMsg(res.message || res.msg || '发送失败，请稍后重试', 'err')
  }
}

function goChangeEmail(): void {
  // 换邮箱走个人中心（邮箱变更会强制重置验证状态并重发验证邮件）
  router.push('/profile')
}

function goLogin(): void {
  router.push({ path: '/', query: { action: 'login', redirect: route.fullPath } })
}

function goAfter(): void {
  if (redirect.value) {
    router.push(redirect.value)
    return
  }
  if (auth.isLoggedIn) {
    router.push('/profile')
    return
  }
  router.push('/')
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

.f-sub {
  margin: 0;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.75;
  overflow-wrap: anywhere;
}

.f-sub strong {
  color: var(--text);
  font-weight: 800;
  word-break: break-all;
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

.f-msg {
  margin: 0;
  font-size: 13px;
  line-height: 1.6;
  text-align: center;
}

.f-msg.ok {
  color: var(--accent);
}

.f-msg.err {
  color: var(--state-error);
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

.f-actions--col {
  flex-direction: column;
}

.f-skip {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  min-height: 44px;
  padding: 0 12px;
  border: 0;
  border-radius: var(--radius-pill);
  background: transparent;
  color: var(--text-dim);
  font-family: inherit;
  font-size: 13px;
  text-decoration: underline;
  cursor: pointer;
  transition: color var(--dur-fast, 160ms) var(--ease-out, ease);
}

.f-skip:hover {
  color: var(--accent);
}

.f-skip:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------- 成功态 ---------- */
.done {
  display: grid;
  justify-items: center;
  gap: 8px;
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
  margin: 0 0 4px;
  color: var(--text-dim);
  font-size: 13.5px;
  line-height: 1.7;
  overflow-wrap: anywhere;
}

.f-tips {
  width: 100%;
  margin: 0;
  padding: 12px 16px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-md);
  background: var(--glass-bg-soft);
  color: var(--text-dim);
  font-size: 12.5px;
  line-height: 1.8;
  text-align: left;
  list-style: none;
}

.f-tips li::before {
  content: '·';
  margin-right: 6px;
  color: var(--accent);
  font-weight: 800;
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
  .f-actions--split {
    flex-direction: column;
  }
}

@media (prefers-reduced-motion: reduce) {
  .f-input,
  .f-btn,
  .f-skip {
    transition: none;
  }

  .f-btn--primary:hover:not(:disabled) {
    transform: none;
  }
}
</style>
