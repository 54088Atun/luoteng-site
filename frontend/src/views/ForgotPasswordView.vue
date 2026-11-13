<template>
  <div class="authpage">
    <section class="authpage-card">
      <h1 class="authpage-title">忘记密码</h1>
      <p class="authpage-sub">输入注册时使用的邮箱，我们会发送一封重置密码邮件</p>

      <!-- 提交成功：统一文案（不暴露邮箱是否注册） -->
      <div v-if="sent" class="authpage-done">
        <div class="authpage-done-icon">✓</div>
        <p class="authpage-done-title">邮件已发送</p>
        <p class="authpage-done-text">{{ sentMsg }}</p>
        <ul class="authpage-tips">
          <li>邮件可能在垃圾箱，请一并查看</li>
          <li>链接 1 小时内有效，且只能使用一次</li>
        </ul>
        <div class="authpage-actions">
          <button type="button" class="authpage-btn ghost" @click="goLogin">返回登录</button>
          <button type="button" class="authpage-btn" @click="resetAll">再试一次</button>
        </div>
      </div>

      <!-- 表单 -->
      <form v-else class="authpage-form" @submit.prevent="submit">
        <label class="authpage-field">
          <span class="authpage-label">邮箱</span>
          <input
            v-model="email"
            type="email"
            autocomplete="email"
            placeholder="请输入注册邮箱"
            required
          />
        </label>

        <label class="authpage-field">
          <span class="authpage-label">验证码</span>
          <div class="authpage-captcha-row">
            <input
              v-model="captcha"
              type="text"
              class="authpage-captcha-input"
              placeholder="请输入验证码"
              maxlength="6"
              autocomplete="off"
              required
            />
            <div class="authpage-captcha-box" title="点击刷新" @click="loadCaptcha">
              <img
                v-if="captchaMode === 'image' && captchaUrl"
                :src="captchaUrl"
                alt="验证码"
                decoding="async"
                @click.stop="loadCaptcha"
              />
              <span v-else-if="captchaMode === 'math' && captchaQuestion">{{ captchaQuestion }}</span>
              <span v-else class="authpage-captcha-loading">加载中</span>
            </div>
          </div>
          <span class="authpage-hint">看不清？点击验证码可刷新</span>
        </label>

        <button type="submit" class="authpage-btn" :disabled="submitting || waitSeconds > 0">
          {{ submitText }}
        </button>

        <p class="authpage-link-row">
          <router-link to="/" @click="goLogin">想起密码了？返回登录</router-link>
        </p>
      </form>

      <p v-if="errMsg" class="authpage-msg err">{{ errMsg }}</p>
    </section>
  </div>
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

.authpage-captcha-row {
  display: flex;
  align-items: center;
  gap: 10px;
}

.authpage-captcha-input {
  flex: 1;
  min-width: 0;
}

.authpage-captcha-box {
  width: 124px;
  height: 44px;
  flex-shrink: 0;
  border: 1px solid var(--border);
  border-radius: 8px;
  overflow: hidden;
  background: var(--bg);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--text-dim);
  letter-spacing: 1px;
  user-select: none;
  transition: border-color 0.25s;
}

.authpage-captcha-box:hover {
  border-color: var(--accent);
}

.authpage-captcha-box img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.authpage-captcha-loading {
  font-size: 0.78rem;
  font-weight: 400;
}

.authpage-hint {
  font-size: 0.75rem;
  color: var(--text-dim);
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

.authpage-link-row {
  text-align: center;
  font-size: 0.85rem;
  margin-top: 0.25rem;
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
}

.authpage-tips {
  list-style: none;
  margin: 1rem 0 1.25rem;
  text-align: left;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 0.85rem 1rem;
  color: var(--text-dim);
  font-size: 0.82rem;
  line-height: 1.8;
}

.authpage-tips li::before {
  content: '·';
  margin-right: 0.4rem;
  color: var(--accent);
  font-weight: 700;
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

  /* 副标题：收紧行高与下间距，长文案安全换行 */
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

  /* 验证码行允许换行，避免输入框被固定宽度的图片挤压 */
  .authpage-captcha-row {
    flex-wrap: wrap;
    gap: 8px;
  }

  .authpage-hint {
    font-size: 0.74rem;
    line-height: 1.5;
  }

  .authpage-link-row {
    font-size: 0.84rem;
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

  .authpage-tips {
    font-size: 0.8rem;
    line-height: 1.75;
    padding: 0.8rem 0.9rem;
  }

  .authpage-msg {
    font-size: 0.84rem;
    line-height: 1.6;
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

  /* 验证码：输入框按比例收缩，图片收窄但不降高度 */
  .authpage-captcha-row {
    flex-wrap: wrap;
    gap: 8px;
  }

  .authpage-captcha-input {
    flex: 1 1 130px;
    min-width: 0;
  }

  .authpage-captcha-box {
    flex: 0 0 auto;
    width: 100px;
    height: 46px;
  }

  .authpage-captcha-loading {
    font-size: 0.74rem;
  }

  .authpage-hint {
    font-size: 0.72rem;
  }

  .authpage-link-row {
    margin-top: 0.35rem;
    font-size: 0.82rem;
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

  .authpage-tips {
    margin-top: 0.95rem;
    margin-bottom: 1rem;
    padding: 0.75rem 0.85rem;
    font-size: 0.78rem;
    line-height: 1.7;
  }

  .authpage-msg {
    margin-top: 0.9rem;
    font-size: 0.82rem;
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

  /* 验码输入与图片改为上下堆叠，彻底避免互相挤压 */
  .authpage-captcha-row {
    flex-direction: column;
    align-items: stretch;
  }

  .authpage-captcha-box {
    width: 100%;
    height: 44px;
  }

  .authpage-captcha-box img {
    object-fit: contain;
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

  .authpage-tips {
    font-size: 0.76rem;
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

  /* 矮屏下验证码行允许换行，不额外抢占垂直空间 */
  .authpage-captcha-row {
    flex-wrap: wrap;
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
