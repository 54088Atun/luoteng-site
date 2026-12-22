<template>
  <section class="formpage formpage--auth">
    <header class="formpage__head">
      <h1>忘记密码</h1>
      <p class="formpage__sub">输入注册时使用的邮箱，我们会发送一封重置密码邮件</p>
    </header>

    <div class="formcard">
      <!-- 提交成功：统一文案（不暴露邮箱是否注册） -->
      <div v-if="sent" class="done">
        <div class="done__icon" aria-hidden="true">✓</div>
        <p class="done__title">邮件已发送</p>
        <p class="done__text">{{ sentMsg }}</p>
        <ul class="f-tips">
          <li>邮件可能在垃圾箱，请一并查看</li>
          <li>链接 1 小时内有效，且只能使用一次</li>
        </ul>
        <div class="f-actions f-actions--split">
          <button type="button" class="f-btn f-btn--ghost" @click="goLogin">返回登录</button>
          <button type="button" class="f-btn f-btn--primary" @click="resetAll">再试一次</button>
        </div>
      </div>

      <!-- 表单 -->
      <form v-else class="f-form" @submit.prevent="submit">
        <label class="f-row">
          <span class="f-label">邮箱</span>
          <input
            v-model="email"
            class="f-input"
            type="email"
            autocomplete="email"
            placeholder="请输入注册邮箱"
            required
          />
        </label>

        <label class="f-row">
          <span class="f-label">验证码</span>
          <div class="captcha-row">
            <input
              v-model="captcha"
              type="text"
              class="f-input captcha-input"
              placeholder="请输入验证码"
              maxlength="6"
              autocomplete="off"
              required
            />
            <div class="captcha-box" title="点击刷新" @click="loadCaptcha">
              <img
                v-if="captchaMode === 'image' && captchaUrl"
                :src="captchaUrl"
                alt="验证码"
                decoding="async"
                @click.stop="loadCaptcha"
              />
              <span v-else-if="captchaMode === 'math' && captchaQuestion">{{ captchaQuestion }}</span>
              <span v-else class="captcha-loading">加载中</span>
            </div>
          </div>
          <span class="f-hint">看不清？点击验证码可刷新</span>
        </label>

        <button type="submit" class="f-btn f-btn--primary f-btn--block" :disabled="submitting || waitSeconds > 0">
          {{ submitText }}
        </button>

        <p class="f-link-row">
          <router-link to="/" @click="goLogin">想起密码了？返回登录</router-link>
        </p>
      </form>

      <p v-if="errMsg" class="f-error" role="alert">{{ errMsg }}</p>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthApi } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { forgotPassword } = useAuthApi()

const email = ref('')
const captcha = ref('')
const submitting = ref(false)
const errMsg = ref('')
const sent = ref(false)
const sentMsg = ref('')

const captchaMode = ref<'image' | 'math' | 'text'>('image')
const captchaUrl = ref('')
const captchaQuestion = ref('')

// ---- 限流倒计时 ----
// 后端超限时返回 code='rate_limited' 与 retry_after（剩余秒数）。
// 这里展示倒计时并禁用提交，避免用户反复点击却始终失败。
const waitSeconds = ref(0)
let waitTimer: ReturnType<typeof setInterval> | null = null

const submitText = computed(() => {
  if (submitting.value) return '发送中…'
  if (waitSeconds.value > 0) return `${formatWait(waitSeconds.value)}后可重试`
  return '发送重置邮件'
})

function formatWait(s: number): string {
  if (s >= 120) return '约 ' + Math.ceil(s / 60) + ' 分钟'
  if (s >= 60) return '约 1 分钟'
  return Math.max(1, s) + ' 秒'
}

function startWait(seconds: number): void {
  stopWait()
  waitSeconds.value = Math.max(0, Math.floor(Number(seconds) || 0))
  if (waitSeconds.value <= 0) return
  waitTimer = setInterval(() => {
    waitSeconds.value -= 1
    if (waitSeconds.value <= 0) stopWait()
  }, 1000)
}

function stopWait(): void {
  if (waitTimer) {
    clearInterval(waitTimer)
    waitTimer = null
  }
  waitSeconds.value = 0
}

onMounted(() => {
  loadCaptcha()
})

onUnmounted(stopWait)

async function loadCaptcha(): Promise<void> {
  errMsg.value = ''
  try {
    const res = await fetch('/api/captcha.php', { cache: 'no-store' })
    const contentType = res.headers.get('Content-Type') || ''
    if (contentType.indexOf('image/png') !== -1) {
      captchaMode.value = 'image'
      captchaUrl.value = '/api/captcha.php?t=' + Date.now()
      captchaQuestion.value = ''
    } else {
      const data = await res.json()
      if (data.type === 'math') {
        captchaMode.value = 'math'
        captchaQuestion.value = data.question
        captchaUrl.value = ''
      }
    }
  } catch {
    captchaMode.value = 'text'
    captchaQuestion.value = '加载失败，点击重试'
    captchaUrl.value = ''
  }
  captcha.value = ''
}

async function submit(): Promise<void> {
  errMsg.value = ''
  if (!email.value.trim()) {
    errMsg.value = '请输入邮箱'
    return
  }
  if (!captcha.value.trim()) {
    errMsg.value = '请输入验证码'
    return
  }

  submitting.value = true
  // 深链直达本页时 App 的 checkSession 可能尚未回来，先确保 CSRF token 就绪
  if (!auth.csrfToken) await auth.checkSession()
  const res = await forgotPassword(email.value.trim(), captcha.value.trim())
  submitting.value = false

  if (res.success) {
    sentMsg.value = res.message || res.msg || '如果该邮箱已注册，我们已发送重置邮件'
    sent.value = true
  } else {
    const code = res.code || ''
    errMsg.value = res.message || res.msg || '发送失败，请稍后重试'

    if (code === 'rate_limited') {
      // 限流：与验证码无关。
      // 关键：这里不能刷新验证码，旧实现对所有失败都调 loadCaptcha()，
      // 于是限流的 429 也会让验证码闪一下，用户看到的现象就是「验证码一直在变、
      // 怎么点都没反应」，从而误判成验证码故障。
      startWait(res.retry_after)
    } else {
      // 验证码错误 / 过期：换一张，并清空已填内容
      stopWait()
      loadCaptcha()
    }
  }
}

function resetAll(): void {
  sent.value = false
  sentMsg.value = ''
  errMsg.value = ''
  captcha.value = ''
  loadCaptcha()
}

function goLogin(): void {
  const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : ''
  router.push({ path: '/', query: redirect ? { action: 'login', redirect } : { action: 'login' } })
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

.captcha-row {
  display: flex;
  align-items: center;
  gap: 10px;
}

.captcha-input {
  flex: 1;
  min-width: 0;
}

.captcha-box {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: 0 0 auto;
  width: 130px;
  height: 44px;
  overflow: hidden;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-md);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text-dim);
  font-size: 15px;
  font-weight: 700;
  letter-spacing: 1px;
  cursor: pointer;
  user-select: none;
  transition: border-color var(--dur-fast, 160ms) var(--ease-out, ease);
}

.captcha-box:hover {
  border-color: color-mix(in srgb, var(--accent) 55%, var(--glass-line));
}

.captcha-box img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.captcha-loading {
  font-size: 12px;
  font-weight: 500;
}

.f-hint {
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

.f-link-row {
  margin: 0;
  text-align: center;
  font-size: 13px;
}

.f-link-row a {
  color: var(--text-dim);
  text-decoration: none;
}

.f-link-row a:hover {
  color: var(--accent);
}

.f-link-row a:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
  border-radius: var(--radius-sm);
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
  margin: 0;
  color: var(--text-dim);
  font-size: 13.5px;
  line-height: 1.7;
  overflow-wrap: anywhere;
}

.f-tips {
  width: 100%;
  margin: 4px 0 6px;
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
  .f-actions {
    flex-direction: column;
  }
}

@media (max-width: 360px) {
  .captcha-row {
    flex-direction: column;
    align-items: stretch;
  }

  .captcha-box {
    width: 100%;
  }

  .captcha-box img {
    object-fit: contain;
  }
}

@media (prefers-reduced-motion: reduce) {
  .f-input,
  .f-btn,
  .captcha-box {
    transition: none;
  }

  .f-btn--primary:hover:not(:disabled) {
    transform: none;
  }
}
</style>
