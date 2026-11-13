<template>
  <div class="authpage">
    <section class="authpage-card">
      <h1 class="authpage-title">邮箱验证</h1>

      <!-- 未登录 -->
      <template v-if="phase === 'login'">
        <p class="authpage-sub">请先登录后再进行邮箱验证。</p>
        <div class="authpage-actions">
          <button type="button" class="authpage-btn" @click="goLogin">去登录</button>
        </div>
      </template>

      <!-- 已完成验证（含豁免角色） -->
      <template v-else-if="phase === 'ok'">
        <div class="authpage-done">
          <div class="authpage-done-icon">✓</div>
          <p class="authpage-done-title">邮箱已完成验证</p>
          <p class="authpage-done-text">
            <template v-if="auth.user?.email">当前邮箱：{{ auth.user.email }}</template>
            <template v-else>该账号无需邮箱验证。</template>
          </p>
          <div class="authpage-actions">
            <button type="button" class="authpage-btn" @click="goAfter">{{ afterText }}</button>
          </div>
        </div>
      </template>

      <!-- 已绑邮箱但未验证：重发 -->
      <template v-else-if="phase === 'resend'">
        <p class="authpage-sub">
          你的邮箱 <strong>{{ auth.user?.email }}</strong> 尚未完成验证。<br />
          完成验证后即可投稿、评论与互动。
        </p>
        <div class="authpage-actions col">
          <button type="button" class="authpage-btn" :disabled="busy" @click="resend">
            {{ busy ? '发送中…' : '重新发送验证邮件' }}
          </button>
          <button type="button" class="authpage-btn ghost" @click="goChangeEmail">更换邮箱</button>
        </div>
        <ul class="authpage-tips">
          <li>邮件可能在垃圾箱，请一并查看</li>
          <li>链接 1 小时内有效</li>
          <li>若已多次发送，请以最新一封邮件为准</li>
        </ul>
      </template>

      <!-- 未绑邮箱：绑定 -->
      <template v-else>
        <p class="authpage-sub">
          你的账号还没有绑定邮箱。<br />
          绑定后我们会发送一封验证邮件，验证通过即可解锁全部功能。
        </p>
        <form class="authpage-form" @submit.prevent="bind">
          <label class="authpage-field">
            <span class="authpage-label">邮箱</span>
            <input v-model="email" type="email" autocomplete="email" placeholder="请输入常用邮箱" required />
          </label>
          <button type="submit" class="authpage-btn" :disabled="busy">
            {{ busy ? '发送中…' : '绑定并发送验证邮件' }}
          </button>
        </form>
        <button type="button" class="authpage-skip" @click="goAfter">稍后再说</button>
      </template>

      <p v-if="msg" class="authpage-msg" :class="msgType">{{ msg }}</p>
    </section>
  </div>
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
.authpage {
  max-width: 460px;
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
  margin-bottom: 0.5rem;
}

.authpage-sub {
  color: var(--text-dim);
  font-size: 0.88rem;
  margin-bottom: 1.35rem;
  line-height: 1.75;
}

.authpage-sub strong {
  color: var(--text);
  word-break: break-all;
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

.authpage-skip {
  display: block;
  width: 100%;
  margin-top: 0.9rem;
  padding: 0.5rem;
  border: none;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.84rem;
  cursor: pointer;
  text-decoration: underline;
}

.authpage-skip:hover {
  color: var(--accent);
}

.authpage-actions {
  display: flex;
  gap: 0.75rem;
}

.authpage-actions.col {
  flex-direction: column;
}

.authpage-actions .authpage-btn {
  flex: 1;
}

.authpage-msg {
  margin-top: 1.1rem;
  font-size: 0.85rem;
  text-align: center;
  line-height: 1.6;
}

.authpage-msg.ok {
  color: var(--accent);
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
  word-break: break-all;
}

.authpage-done .authpage-actions {
  margin-top: 1.3rem;
}

.authpage-tips {
  list-style: none;
  margin: 1.1rem 0 0;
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

  /* 副标题：收紧行高与下间距，长邮箱/长用户名安全换行 */
  .authpage-sub {
    font-size: 0.86rem;
    line-height: 1.7;
    margin-bottom: 1.15rem;
    overflow-wrap: anywhere;
  }

  .authpage-sub strong {
    overflow-wrap: anywhere;
  }

  .authpage-form {
    gap: 0.9rem;
  }

  /* 触屏可用性底线：输入框高度不低于 44px */
  .authpage-form input {
    min-height: 44px;
  }

  /* 按钮统一为居中容器，保证最小点按高度 */
  .authpage-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 44px;
  }

  /* 「稍后再说」同样按可点区域处理，抬高到 44px */
  .authpage-skip {
    min-height: 44px;
    padding: 0.7rem 0.5rem;
    font-size: 0.86rem;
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

  .authpage-skip {
    margin-top: 0.75rem;
    font-size: 0.84rem;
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

  .authpage-skip {
    margin-top: 0.6rem;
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
