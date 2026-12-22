<template>
  <section class="formpage">
    <header class="formpage__head">
      <h1>联系我们</h1>
      <p class="formpage__sub">有任何问题或建议，欢迎发邮件或直接填写下方的意见反馈。</p>
    </header>

    <div class="contact-card">
      <div class="contact-icon"><AppIcon name="Mail" :size="48" /></div>
      <div class="contact-body">
        <p class="contact-desc">也可以直接通过邮箱联系我们：</p>
        <a class="contact-email" href="mailto:3232762850@qq.com">3232762850@qq.com</a>
        <p class="contact-hint">点击邮箱地址可直接发送邮件</p>
      </div>
    </div>

    <section class="feedback-section">
      <div class="section-head">
        <h2>意见反馈</h2>
        <p>有任何建议或问题，欢迎告诉我们</p>
      </div>

      <form class="formcard" novalidate @submit.prevent="submitFeedback">
        <label class="f-row">
          <span class="f-label">反馈内容 <em class="f-req">*</em></span>
          <textarea
            v-model="form.content"
            class="f-input f-textarea"
            placeholder="请输入您的反馈内容..."
            rows="5"
            required
          ></textarea>
        </label>

        <label class="f-row">
          <span class="f-label">联系方式 <em class="f-req">*</em></span>
          <input
            v-model="form.contact"
            type="text"
            class="f-input"
            placeholder="邮箱地址或手机号（用于回复）"
            required
          />
        </label>

        <label class="f-row">
          <span class="f-label">验证码 <em class="f-req">*</em></span>
          <div class="captcha-row">
            <input
              v-model="form.captcha"
              type="text"
              class="f-input captcha-input"
              placeholder="验证码"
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
              <span v-else>加载中...</span>
            </div>
          </div>
          <span class="f-hint">看不清？点击验证码刷新</span>
        </label>

        <div class="f-actions">
          <button type="submit" class="f-btn f-btn--primary" :disabled="submitting">
            {{ submitting ? '发送中...' : '发送反馈' }}
          </button>
        </div>

        <p v-if="message" class="fb-msg" :class="messageType" role="status">{{ message }}</p>
      </form>
    </section>

    <section class="related-section">
      <h2 class="section-head__title">相关页面</h2>
      <router-link to="/changelog" class="related-card">
        <span class="related-icon">📋</span>
        <span>更新日志</span>
        <span class="related-arrow" aria-hidden="true">→</span>
      </router-link>
    </section>
  </section>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useApi } from '@/composables/useApi'
import AppIcon from '@/components/AppIcon.vue'

const { post } = useApi()

const form = ref({
  content: '',
  contact: '',
  captcha: ''
})

const submitting = ref(false)
const message = ref('')
const messageType = ref('')

const captchaMode = ref<'image' | 'math' | 'text'>('image')
const captchaUrl = ref('')
const captchaQuestion = ref('')

onMounted(() => {
  loadCaptcha()
})

async function loadCaptcha(): Promise<void> {
  message.value = ''
  try {
    const res = await fetch('/api/captcha.php', {
      headers: { 'X-Requested-With': 'fetch' },
      cache: 'no-store'
    })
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

  form.value.captcha = ''
}

async function submitFeedback(): Promise<void> {
  message.value = ''

  if (!form.value.content.trim() || !form.value.contact.trim()) {
    showMessage('请填写反馈内容和联系方式', 'error')
    return
  }
  if (!form.value.captcha.trim()) {
    showMessage('请输入验证码', 'error')
    return
  }

  submitting.value = true
  const res = await post('/feedback.php', {
    content: form.value.content.trim(),
    contact: form.value.contact.trim(),
    captcha: form.value.captcha.trim()
  })
  submitting.value = false

  if (res.success) {
    showMessage('反馈已发送，感谢您的建议！', 'success')
    form.value.content = ''
    form.value.contact = ''
    loadCaptcha()
  } else {
    showMessage(res.message || res.msg || '发送失败', 'error')
    if ((res.message || '').indexOf('验证码') !== -1) {
      loadCaptcha()
    }
  }
}

function showMessage(text: string, type: string): void {
  message.value = text
  messageType.value = type
}
</script>

<style scoped>
/* ---------- 表单页骨架（居中单列 + 玻璃卡，对齐投稿页结构） ---------- */
.formpage {
  display: flex;
  flex-direction: column;
  gap: 20px;
  max-width: 640px;
  margin: 0 auto;
  padding: 8px 0 64px;
  color: var(--text);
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

.section-head {
  margin-bottom: 14px;
}

.section-head h2,
.section-head__title {
  margin: 0 0 4px;
  font-size: 18px;
  font-weight: 800;
  letter-spacing: -0.01em;
  color: var(--text);
}

.section-head p {
  margin: 0;
  color: var(--text-3);
  font-size: 13px;
  line-height: 1.6;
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

/* ---------- 邮箱联系卡 ---------- */
.contact-card {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  overflow: hidden;
  padding: 24px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

.contact-card::before {
  content: '';
  position: absolute;
  top: -70%;
  left: 20%;
  width: 80%;
  height: 180%;
  pointer-events: none;
  background: radial-gradient(
    circle at 50% 34%,
    color-mix(in srgb, var(--accent) 20%, transparent),
    transparent 62%
  );
}

.contact-icon {
  position: relative;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  width: 64px;
  height: 64px;
  border: 1px solid color-mix(in srgb, var(--accent) 34%, transparent);
  border-radius: 20px;
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--accent);
}

.contact-body {
  position: relative;
  min-width: 0;
}

.contact-desc {
  margin: 0;
  color: var(--text-dim);
  font-size: 13.5px;
  line-height: 1.6;
}

.contact-email {
  display: inline-block;
  margin: 10px 0 8px;
  padding: 8px 18px;
  border: 1px solid color-mix(in srgb, var(--accent) 42%, transparent);
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  color: var(--accent);
  font-family: var(--font-mono);
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
  overflow-wrap: anywhere;
  transition:
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease),
    transform var(--dur-fast, 160ms) var(--ease-out, ease);
}

.contact-email:hover {
  transform: translateY(-1px);
  box-shadow: 0 14px 30px -20px color-mix(in srgb, var(--accent) 95%, transparent);
}

.contact-email:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.contact-hint {
  margin: 0;
  color: var(--text-3);
  font-size: 12px;
}

/* ---------- 字段 ---------- */
.f-row {
  display: grid;
  gap: 8px;
}

.f-label {
  color: var(--text-dim);
  font-size: 13px;
  font-weight: 700;
}

.f-req {
  color: var(--state-error);
  font-style: normal;
}

.f-hint {
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.5;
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

.f-textarea {
  min-height: 130px;
  padding: 12px 14px;
  line-height: 1.7;
  resize: vertical;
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
  letter-spacing: 2px;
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

.f-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.f-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  padding: 0 26px;
  border-radius: var(--radius-pill);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.f-btn--primary {
  border: 0;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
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

.fb-msg {
  margin: 0;
  font-size: 13px;
  line-height: 1.6;
}

.fb-msg.success {
  color: var(--accent);
}

.fb-msg.error {
  color: var(--state-error);
}

/* ---------- 相关页面 ---------- */
.related-section {
  display: grid;
  gap: 10px;
}

.related-card {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 52px;
  padding: 12px 18px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  color: var(--text);
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
  transition:
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.related-card:hover {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  box-shadow: 0 18px 38px -28px color-mix(in srgb, var(--accent) 80%, transparent);
}

.related-card:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.related-icon {
  font-size: 20px;
  line-height: 1;
}

.related-arrow {
  margin-left: auto;
  color: var(--accent);
}

@media (max-width: 640px) {
  .formpage {
    gap: 16px;
    padding: 4px 0 48px;
  }

  .formcard {
    gap: 16px;
    padding: 18px 16px;
  }

  .contact-card {
    gap: 14px;
    padding: 18px 16px;
  }

  .contact-icon {
    width: 52px;
    height: 52px;
    border-radius: 16px;
  }

  .f-actions {
    flex-direction: column;
    align-items: stretch;
  }

  .f-btn {
    width: 100%;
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
  .contact-email,
  .related-card,
  .captcha-box {
    transition: none;
  }

  .f-btn--primary:hover:not(:disabled),
  .contact-email:hover {
    transform: none;
  }
}
</style>
