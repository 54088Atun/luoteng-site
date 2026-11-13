<template>
  <div class="authpage">
    <section class="authpage-card">
      <!-- 校验中 -->
      <template v-if="status === 'pending'">
        <div class="authpage-done">
          <div class="authpage-spinner"></div>
          <p class="authpage-done-title">正在验证邮箱…</p>
          <p class="authpage-done-text">请稍候，不要关闭本页面</p>
        </div>
      </template>

      <!-- 成功 -->
      <template v-else-if="status === 'ok'">
        <div class="authpage-done">
          <div class="authpage-done-icon">✓</div>
          <p class="authpage-done-title">{{ already ? '该邮箱已通过验证' : '邮箱验证成功' }}</p>
          <p class="authpage-done-text">
            <template v-if="email">当前账号邮箱：{{ email }}</template>
            <template v-else>你的邮箱已完成验证。</template>
          </p>
          <p class="authpage-done-text">现在可以正常投稿、评论与互动了。</p>
          <div class="authpage-actions">
            <button type="button" class="authpage-btn" @click="goAfter">{{ afterText }}</button>
          </div>
        </div>
      </template>

      <!-- 失败 -->
      <template v-else>
        <div class="authpage-done">
          <div class="authpage-done-icon fail">!</div>
          <p class="authpage-done-title">验证未通过</p>
          <p class="authpage-done-text">{{ failMsg }}</p>
          <div class="authpage-actions">
            <button type="button" class="authpage-btn ghost" @click="goHome">返回首页</button>
            <button type="button" class="authpage-btn" @click="goBind">{{ bindText }}</button>
          </div>
        </div>
      </template>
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
const { verifyEmail } = useAuthApi()

const selector = computed(() => (typeof route.query.selector === 'string' ? route.query.selector : ''))
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))

const status = ref('pending')
const already = ref(false)
const email = ref('')
const failMsg = ref('')

const redirect = computed(() => {
  const r = route.query.redirect
  return typeof r === 'string' && r.startsWith('/') ? r : ''
})

const afterText = computed(() => (redirect.value ? '继续之前的操作' : '进入个人中心'))
const bindText = computed(() => (auth.isLoggedIn ? '去重新发送验证邮件' : '去登录'))

onMounted(async () => {
  if (!selector.value || !token.value) {
    status.value = 'fail'
    failMsg.value = '链接不完整或已被截断，请从邮件中重新点击验证按钮。'
    return
  }

  const res = await verifyEmail(selector.value, token.value)
  if (res.success) {
    status.value = 'ok'
    already.value = !!res.already
    email.value = res.email || ''
    // 刷新本地会话：email_verified 置 1，路由守卫随即放行
    await auth.checkSession()
  } else {
    status.value = 'fail'
    failMsg.value = res.message || res.msg || '链接无效或已失效，请重新发送验证邮件。'
  }
})

function goAfter() {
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

function goBind() {
  if (auth.isLoggedIn) {
    router.push({ path: '/bind-email', query: redirect.value ? { redirect: redirect.value } : {} })
  } else {
    router.push({ path: '/', query: { action: 'login' } })
  }
}

function goHome() {
  router.push('/')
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
  padding: 2rem 1.5rem;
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

.authpage-done-icon.fail {
  background: #e05252;
  color: #fff;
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

.authpage-done-title {
  font-size: 1.1rem;
  font-weight: 700;
  margin-bottom: 0.5rem;
}

.authpage-done-text {
  color: var(--text-dim);
  font-size: 0.88rem;
  line-height: 1.7;
}

.authpage-actions {
  display: flex;
  gap: 0.75rem;
  margin-top: 1.4rem;
}

.authpage-btn {
  flex: 1;
  padding: 0.72rem;
  border: none;
  border-radius: 8px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.95rem;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.2s, box-shadow 0.2s;
}

.authpage-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 0 22px var(--accent-glow);
}

.authpage-btn.ghost {
  background: transparent;
  border: 1px solid var(--border);
  color: var(--text);
}

.authpage-btn.ghost:hover {
  border-color: var(--accent);
  box-shadow: none;
}

/* ===== 移动端（≤768px）：平板 / 大屏手机 ===== */
@media (max-width: 768px) {
  .authpage {
    padding: 0 0.25rem 1.5rem;
  }

  .authpage-card {
    padding: 1.4rem 1.1rem;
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

  /* 多段说明文字之间留出呼吸感，避免连成一片 */
  .authpage-done-text + .authpage-done-text {
    margin-top: 0.35rem;
  }

  /* 校验中的 loading 圆环 */
  .authpage-spinner {
    width: 36px;
    height: 36px;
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

  .authpage-done-text + .authpage-done-text {
    margin-top: 0.4rem;
  }

  .authpage-spinner {
    width: 34px;
    height: 34px;
    margin: 0.4rem auto 0.9rem;
  }

  /* 成功/失败均为双按钮：窄屏纵向堆叠并占满整行 */
  .authpage-actions {
    flex-direction: column;
    gap: 0.6rem;
  }

  .authpage-done .authpage-actions {
    margin-top: 1.05rem;
  }

  .authpage-btn {
    width: 100%;
    padding: 0.75rem;
    min-height: 46px;
    font-size: 0.93rem;
  }
}

/* ===== 小屏安卓（≤360px）：字号与内边距再降一档 ===== */
@media (max-width: 360px) {
  .authpage-card {
    padding: 1.1rem 0.8rem;
  }

  .authpage-done-icon {
    width: 40px;
    height: 40px;
    font-size: 1.2rem;
  }

  .authpage-done-title {
    font-size: 0.96rem;
  }

  .authpage-done-text {
    font-size: 0.82rem;
  }

  .authpage-btn {
    padding: 0.7rem;
    font-size: 0.9rem;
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
