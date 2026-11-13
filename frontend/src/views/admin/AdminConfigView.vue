<template>
  <div v-loading="loading">
    <h1 class="page-title">站点全局配置</h1>

    <el-form
      ref="formRef"
      :model="form"
      :rules="rules"
      label-position="top"
      class="config-form"
      @submit.prevent="save"
    >
      <el-card class="admin-card" shadow="never">
        <template #header>
          <span>站点信息</span>
        </template>
        <el-row :gutter="20">
          <el-col :span="12" :xs="24">
            <el-form-item label="工作室名称（前台展示）" prop="sub_title">
              <el-input v-model="form.sub_title" placeholder="陆筒工作室" :disabled="isObserver" />
            </el-form-item>
          </el-col>
          <el-col :span="12" :xs="24">
            <el-form-item label="站点署名（备案/版权）" prop="site_name">
              <el-input v-model="form.site_name" placeholder="落滕" :disabled="isObserver" />
            </el-form-item>
          </el-col>
        </el-row>
        <el-row :gutter="20">
          <el-col :span="12" :xs="24">
            <el-form-item label="主域名" prop="domain">
              <el-input v-model="form.domain" placeholder="luoteng.top" :disabled="isObserver" />
            </el-form-item>
          </el-col>
          <el-col :span="12" :xs="24">
            <el-form-item label="测试域名" prop="test_domain">
              <el-input v-model="form.test_domain" placeholder="test.luoteng.top" :disabled="isObserver" />
            </el-form-item>
          </el-col>
        </el-row>
        <el-form-item label="页脚标语" prop="footer_tagline">
          <el-input
            v-model="form.footer_tagline"
            placeholder="六圆点构筑的私人创作隔间"
            :disabled="isObserver"
          />
        </el-form-item>
      </el-card>

      <el-card class="admin-card" shadow="never">
        <template #header>
          <span>Logo / Favicon</span>
        </template>
        <el-row :gutter="20">
          <el-col :span="8" :xs="24">
            <el-form-item label="Favicon" prop="favicon">
              <image-input v-model="form.favicon" :disabled="isObserver" />
            </el-form-item>
          </el-col>
          <el-col :span="8" :xs="24">
            <el-form-item label="2D Logo" prop="logo_2d">
              <image-input v-model="form.logo_2d" :disabled="isObserver" />
            </el-form-item>
          </el-col>
          <el-col :span="8" :xs="24">
            <el-form-item label="3D Logo" prop="logo_3d">
              <image-input v-model="form.logo_3d" :disabled="isObserver" />
            </el-form-item>
          </el-col>
        </el-row>
      </el-card>

      <el-card class="admin-card" shadow="never">
        <template #header>
          <span>联系与备案</span>
        </template>
        <el-row :gutter="20">
          <el-col :span="12" :xs="24">
            <el-form-item label="站长 / 所有者" prop="owner">
              <el-input v-model="form.owner" placeholder="落滕" :disabled="isObserver" />
            </el-form-item>
          </el-col>
          <el-col :span="12" :xs="24">
            <el-form-item label="联系邮箱" prop="contact_email">
              <el-input v-model="form.contact_email" placeholder="hello@luoteng.top" :disabled="isObserver" />
            </el-form-item>
          </el-col>
        </el-row>
        <el-row :gutter="20">
          <el-col :span="12" :xs="24">
            <el-form-item label="QQ 群" prop="contact_qq_group">
              <el-input v-model="form.contact_qq_group" placeholder="3232762850" :disabled="isObserver" />
            </el-form-item>
          </el-col>
        </el-row>
        <el-row :gutter="20">
          <el-col :span="12" :xs="24">
            <el-form-item label="ICP 备案号" prop="icp">
              <el-input v-model="form.icp" placeholder="黔ICP备2025046386号-2" :disabled="isObserver" />
            </el-form-item>
          </el-col>
          <el-col :span="12" :xs="24">
            <el-form-item label="公安备案号" prop="beian_text">
              <el-input v-model="form.beian_text" placeholder="贵公网安备52012102005239号" :disabled="isObserver" />
            </el-form-item>
          </el-col>
        </el-row>
        <el-form-item label="公安备案图标" prop="beian_icon">
          <image-input v-model="form.beian_icon" :disabled="isObserver" />
        </el-form-item>
      </el-card>

      <el-card class="admin-card" shadow="never">
        <template #header>
          <span>SEO</span>
        </template>
        <el-form-item label="SEO 关键词" prop="seo_keywords">
          <el-input
            v-model="form.seo_keywords"
            type="textarea"
            :rows="2"
            placeholder="用英文逗号分隔，如：陆筒工作室, Luto Studio, 作品集"
            :disabled="isObserver"
          />
        </el-form-item>
        <el-form-item label="SEO 描述" prop="seo_description">
          <el-input
            v-model="form.seo_description"
            type="textarea"
            :rows="3"
            placeholder="站点描述，建议 80-160 字"
            :disabled="isObserver"
          />
        </el-form-item>
      </el-card>

      <div class="form-actions">
        <el-button type="primary" :loading="saving" :disabled="isObserver" @click="save">
          保存配置
        </el-button>
        <el-button :disabled="isObserver" @click="reset">重置</el-button>
      </div>
    </el-form>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import type { FormInstance, FormRules } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'
import ImageInput from './components/ImageInput.vue'

const auth = useAuthStore()
const { getSiteConfig, updateSiteConfig } = useAdminApi()

const formRef = ref<FormInstance | null>(null)
const loading = ref(false)
const saving = ref(false)
const original = ref<Record<string, unknown>>({})

const isObserver = computed(() => auth.user?.role === 'observer')

const form = reactive({
  site_name: '',
  sub_title: '',
  domain: '',
  test_domain: '',
  favicon: '',
  logo_2d: '',
  logo_3d: '',
  owner: '',
  contact_email: '',
  contact_qq_group: '',
  icp: '',
  beian_text: '',
  beian_icon: '',
  seo_keywords: '',
  seo_description: '',
  footer_tagline: ''
})

const rules: FormRules = {
  sub_title: [{ required: true, message: '请输入工作室名称', trigger: 'blur' }],
  contact_email: [
    {
      validator: (_rule, value, callback) => {
        if (!value || /^\S+@\S+\.\S+$/.test(value)) {
          callback()
        } else {
          callback(new Error('邮箱格式不正确'))
        }
      },
      trigger: 'blur'
    }
  ],
  favicon: [{ validator: pathValidator, trigger: 'blur' }],
  logo_2d: [{ validator: pathValidator, trigger: 'blur' }],
  logo_3d: [{ validator: pathValidator, trigger: 'blur' }],
  beian_icon: [{ validator: pathValidator, trigger: 'blur' }]
}

function pathValidator(_rule: unknown, value: string, callback: (_error?: Error) => void) {
  if (!value || /^\//.test(value) || /^https?:\/\//.test(value)) {
    callback()
  } else {
    callback(new Error('图片路径须以 / 或 http(s):// 开头'))
  }
}

async function load() {
  loading.value = true
  try {
    const res = await getSiteConfig()
    if (res.success && res.data?.config) {
      const cfg = res.data.config
      Object.assign(form, {
        site_name: cfg.site_name ?? '',
        sub_title: cfg.sub_title ?? '',
        domain: cfg.domain ?? '',
        test_domain: cfg.test_domain ?? '',
        favicon: cfg.favicon ?? '',
        logo_2d: cfg.logo_2d ?? '',
        logo_3d: cfg.logo_3d ?? '',
        owner: cfg.owner ?? '',
        contact_email: cfg.contact_email ?? '',
        contact_qq_group: cfg.contact_qq_group ?? '',
        icp: cfg.icp ?? '',
        beian_text: cfg.beian_text ?? '',
        beian_icon: cfg.beian_icon ?? '',
        seo_keywords: cfg.seo_keywords ?? '',
        seo_description: cfg.seo_description ?? '',
        footer_tagline: cfg.footer_tagline ?? ''
      })
      original.value = { ...form }
    } else {
      ElMessage.error(res.message || '加载配置失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '加载配置失败')
  } finally {
    loading.value = false
  }
}

async function save() {
  if (isObserver.value) {
    ElMessage.warning('观察者仅可查看')
    return
  }
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) return

  saving.value = true
  try {
    const res = await updateSiteConfig({ ...form })
    if (res.success) {
      ElMessage.success(res.message || '配置已保存')
      original.value = { ...form }
    } else {
      const backendErrors = res.data?.errors
      if (backendErrors && typeof backendErrors === 'object') {
        Object.keys(backendErrors).forEach((field) => {
          formRef.value?.validateField(field).catch(() => {})
        })
      }
      ElMessage.error(res.message || '保存失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

function reset() {
  Object.assign(form, original.value)
}

onMounted(load)
</script>

<style scoped>
.page-title {
  font-size: 1.5rem;
  font-weight: 600;
  margin-bottom: 20px;
  color: var(--text);
}

.admin-card {
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
  margin-bottom: 20px;
}

.admin-card :deep(.el-card__header) {
  color: var(--text);
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
  font-weight: 600;
}

.config-form :deep(.el-form-item__label) {
  color: var(--text);
}

.config-form :deep(.el-input__wrapper),
.config-form :deep(.el-textarea__inner) {
  background: var(--bg);
  box-shadow: 0 0 0 1px var(--border) inset;
  color: var(--text);
}

.config-form :deep(.el-input__wrapper.is-focus),
.config-form :deep(.el-textarea__inner:focus) {
  box-shadow: 0 0 0 1px var(--accent) inset;
}

.form-actions {
  display: flex;
  gap: 12px;
  margin-top: 8px;
}

/* ===== 移动端：卡片与按钮整体收窄 ===== */
@media (max-width: 768px) {
  .page-title {
    margin-bottom: 14px;
  }

  .admin-card {
    margin-bottom: 12px;
    border-radius: 12px;
  }

  .admin-card :deep(.el-card__body) {
    padding: 14px 12px;
  }

  .config-form :deep(.el-form-item) {
    margin-bottom: 14px;
  }

  /* 保存 / 重置：整行等分大触控 */
  .form-actions {
    gap: 10px;
    margin-top: 4px;
  }

  .form-actions .el-button {
    flex: 1 1 0;
    height: 44px;
    margin-left: 0 !important;
  }
}
</style>
