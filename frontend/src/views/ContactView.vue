<template>
  <div>
    <h1 class="section-title">联系我们</h1>

    <div class="contact-container">
      <div class="contact-box">
        <div class="contact-icon"><AppIcon name="Mail" :size="48" /></div>
        <p class="contact-desc">有任何问题或建议，欢迎通过以下邮箱联系：</p>
        <a class="contact-email" href="mailto:3232762850@qq.com">3232762850@qq.com</a>
        <p class="contact-hint">点击邮箱地址可直接发送邮件</p>
      </div>
    </div>

    <div class="feedback-section">
      <h2>意见反馈</h2>
      <p>有任何建议或问题，欢迎告诉我们</p>
      <div class="feedback-form">
        <textarea
          v-model="form.content"
          placeholder="请输入您的反馈内容..."
          rows="5"
          required
        ></textarea>
        <input
          v-model="form.contact"
          type="text"
          placeholder="邮箱地址或手机号（用于回复）"
          required
        />
        <div class="captcha-row">
          <input
            v-model="form.captcha"
            type="text"
            class="captcha-input"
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
        <p class="captcha-tip">看不清？点击验证码刷新</p>
        <button class="fb-submit" :disabled="submitting" @click="submitFeedback">
          {{ submitting ? '发送中...' : '发送反馈' }}
        </button>
        <p v-if="message" class="fb-msg" :class="messageType">{{ message }}</p>
      </div>
    </div>

    <div class="related-section">
      <h2>相关页面</h2>
      <router-link to="/changelog" class="related-card">
        <span class="related-icon">📋</span>
        <span>更新日志</span>
      </router-link>
    </div>
  </div>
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
.contact-container {
  max-width: 500px;
  margin: 0 auto;
  text-align: center;
}

.contact-box {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 3rem 2rem;
}

.contact-icon {
  font-size: 4rem;
  margin-bottom: 1rem;
  color: var(--accent);
  display: flex;
  justify-content: center;
}

.contact-desc {
  color: var(--text-dim);
}

.contact-email {
  display: inline-block;
  font-size: 1.3rem;
  font-weight: 700;
  color: var(--accent);
  padding: 0.75rem 1.5rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  margin: 1.5rem 0;
  text-decoration: none;
  transition: all 0.3s;
}

.contact-email:hover {
  border-color: var(--accent);
  color: var(--accent2);
  box-shadow: 0 0 24px var(--accent-glow);
}

.contact-hint {
  color: var(--text-dim);
  font-size: 0.85rem;
  margin-top: 1rem;
}

.feedback-section {
  max-width: 500px;
  margin: 2.5rem auto 0;
}

.feedback-section h2 {
  font-size: 1.3rem;
  font-weight: 700;
  margin-bottom: 0.5rem;
}

.feedback-section > p {
  color: var(--text-dim);
  font-size: 0.9rem;
  margin-bottom: 1.25rem;
}

.feedback-form {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.5rem;
}

.feedback-form textarea,
.feedback-form input[type='text'] {
  width: 100%;
  padding: 0.75rem;
  border-radius: 8px;
  background: var(--bg);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.92rem;
  outline: none;
  font-family: inherit;
  resize: vertical;
  transition: border-color 0.3s;
  margin-bottom: 0.75rem;
}

.feedback-form input[type='text'] {
  margin-bottom: 1rem;
}

.feedback-form textarea:focus,
.feedback-form input[type='text']:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.captcha-row {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 1rem;
}

.captcha-input {
  flex: 1;
  min-width: 0;
  padding: 0.7rem 0.75rem;
  border-radius: 8px;
  background: var(--bg);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.92rem;
  outline: none;
  font-family: inherit;
  transition: border-color 0.3s;
}

.captcha-input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.captcha-box {
  width: 130px;
  height: 42px;
  flex-shrink: 0;
  border-radius: 8px;
  border: 1px solid var(--border);
  overflow: hidden;
  background: var(--surface);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1rem;
  font-weight: 700;
  color: var(--text-dim);
  letter-spacing: 2px;
  user-select: none;
  transition: border-color 0.3s;
}

.captcha-box:hover {
  border-color: var(--accent);
}

.captcha-box img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.captcha-tip {
  font-size: 0.75rem;
  color: var(--text-dim);
  margin-bottom: 1rem;
}

.fb-submit {
  width: 100%;
  padding: 0.7rem;
  border-radius: 8px;
  border: none;
  cursor: pointer;
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--bg);
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  transition: all 0.3s;
}

.fb-submit:hover:not(:disabled) {
  box-shadow: 0 0 24px var(--accent-glow);
  transform: translateY(-1px);
}

.fb-submit:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.fb-msg {
  text-align: center;
  margin-top: 0.75rem;
  font-size: 0.85rem;
}

.fb-msg.success {
  color: #0f6;
}

.fb-msg.error {
  color: #f66;
}

.related-section {
  max-width: 500px;
  margin: 2.5rem auto 0;
}

.related-section h2 {
  font-size: 1.3rem;
  font-weight: 700;
  margin-bottom: 0.75rem;
}

.related-card {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1rem 1.25rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  color: var(--text);
  text-decoration: none;
  transition: all 0.3s;
}

.related-card:hover {
  border-color: var(--accent);
  box-shadow: 0 0 24px var(--accent-glow);
  color: var(--accent);
}

.related-icon {
  font-size: 1.4rem;
}

@media (max-width: 768px) {
  .feedback-section {
    margin-top: 2rem;
    padding: 0 0.5rem;
  }

  .feedback-form {
    padding: 1.25rem;
  }
}
</style>

