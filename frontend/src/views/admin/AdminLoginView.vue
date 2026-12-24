<template>
  <div class="admin-login-page">
    <div class="login-box">
      <h2>运营后台登录</h2>
      <el-form ref="formRef" :model="form" :rules="rules" @submit.prevent="submit">
        <el-form-item prop="account">
          <el-input v-model="form.account" placeholder="用户名 / 邮箱 / 手机" size="large" />
        </el-form-item>
        <el-form-item prop="password">
          <el-input v-model="form.password" type="password" placeholder="密码" size="large" show-password />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" size="large" :loading="loading" class="w-full" @click="submit">
            登录
          </el-button>
        </el-form-item>
      </el-form>
      <p v-if="error" class="error-msg">{{ error }}</p>
    </div>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { FormInstance, FormRules } from 'element-plus'
import { useAuthApi } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { login: apiLogin } = useAuthApi()

const form = reactive({ account: '', password: '' })
const loading = ref(false)
const error = ref('')
const formRef = ref<FormInstance | null>(null)

const rules: FormRules = {
  account: [{ required: true, message: '请输入账号', trigger: 'blur' }],
  password: [{ required: true, message: '请输入密码', trigger: 'blur' }]
}

async function submit() {
  error.value = ''
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) return

  loading.value = true
  const res = await apiLogin(form.account, form.password)
  loading.value = false

  if (!res.success) {
    error.value = res.message || '登录失败'
    return
  }

  auth.setUser(res.user)

  // 仅允许管理员/观察者进入后台
  if (!auth.canAccessAdmin) {
    error.value = '该账号没有后台管理权限'
    await auth.logout()
    return
  }

  const rawRedirect = route.query.redirect
  const redirect = typeof rawRedirect === 'string' && rawRedirect ? rawRedirect : '/admin/dashboard'

  // 观察者等非豁免角色未完成邮箱验证 → 引导到绑定/验证页（D2：不做 403，验证后回跳后台）
  await auth.checkSession()
  if (auth.isLoggedIn && auth.needsEmailVerify) {
    router.push({ path: '/bind-email', query: { redirect } })
    return
  }

  router.push(redirect)
}
</script>

<style scoped>
.admin-login-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--bg);
}

.login-box {
  width: 360px;
  padding: 32px;
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 15%, transparent);
  border-radius: 12px;
}

.login-box h2 {
  color: var(--text);
  text-align: center;
  margin-bottom: 24px;
}

.error-msg {
  color: #e74c3c;
  text-align: center;
  font-size: 0.85rem;
  margin-top: 8px;
}

.w-full {
  width: 100%;
}

@media (max-width: 768px) {
  .admin-login-page {
    padding: 1rem;
  }

  .login-box {
    width: 100%;
    max-width: 360px;
    padding: 1.75rem 1.25rem;
    border-radius: 14px;
  }

  .login-box h2 {
    margin-bottom: 1.25rem;
    font-size: 1.25rem;
  }
}
</style>
