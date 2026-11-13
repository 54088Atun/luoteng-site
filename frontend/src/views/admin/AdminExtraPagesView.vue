<template>
  <div class="admin-extra-pages">
    <div class="page-title-row">
      <h1 class="page-title">小页面管理</h1>
      <el-button v-if="!auth.isObserver" type="primary" @click="openAdd">新增小页面</el-button>
    </div>

    <p class="page-hint">管理「小小众小页面」展示卡片：图标、名称、简介、跳转地址均可编辑；隐藏或删除后前台卡片即时消失。</p>

    <div class="toolbar card">
      <el-input
        v-model="query.q"
        placeholder="搜索名称/标识/简介/地址..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-select v-model="query.status" placeholder="全部状态" class="status-select" clearable>
        <el-option label="全部状态" value="" />
        <el-option label="展示中" value="active" />
        <el-option label="已隐藏" value="inactive" />
      </el-select>
      <el-button type="primary" @click="handleSearch">搜索</el-button>
    </div>

    <div class="card">
      <el-table
        v-loading="loading"
        :data="items"
        stripe
        style="width: 100%"
        class="desk-table"
      >
        <el-table-column prop="id" label="ID" width="64" />
        <el-table-column label="图标" width="76" align="center">
          <template #default="{ row }">
            <span class="cell-icon">
              <img v-if="isImageIcon(row.icon)" :src="row.icon" :alt="row.name" loading="lazy" decoding="async" />
              <template v-else>{{ row.icon || '🔗' }}</template>
            </span>
          </template>
        </el-table-column>
        <el-table-column label="名称" min-width="170">
          <template #default="{ row }">
            <span class="cell-name">{{ row.name }}</span>
            <span class="cell-key">key: {{ row.key }}</span>
          </template>
        </el-table-column>
        <el-table-column label="简介" min-width="200" show-overflow-tooltip>
          <template #default="{ row }">
            <span class="content-summary">{{ row.description || '—' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="类型" width="86" align="center">
          <template #default="{ row }">
            <el-tag :type="row.link_type === 'external' ? 'warning' : 'primary'" effect="plain" size="small">
              {{ row.link_type === 'external' ? '外部' : '站内' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="跳转地址" min-width="200" show-overflow-tooltip>
          <template #default="{ row }">
            <a
              v-if="row.link_type === 'external'"
              :href="row.url"
              target="_blank"
              rel="noopener noreferrer"
              class="cell-link"
            >{{ row.url }}</a>
            <router-link v-else :to="row.url" class="cell-link">{{ row.url }}</router-link>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="88" align="center">
          <template #default="{ row }">
            <el-tag v-if="row.is_active" type="success" size="small">展示中</el-tag>
            <el-tag v-else type="info" size="small">已隐藏</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="sort_order" label="排序" width="70" align="center" />
        <el-table-column label="操作" width="170" fixed="right">
          <template #default="{ row }">
            <el-button v-if="!auth.isObserver" link type="primary" size="small" @click="openEdit(row)">编辑</el-button>
            <el-button
              v-if="!auth.isObserver"
              link
              :type="row.is_active ? 'warning' : 'success'"
              size="small"
              @click="toggleStatus(row)"
            >{{ row.is_active ? '隐藏' : '展示' }}</el-button>
            <el-button v-if="!auth.isObserver" link type="danger" size="small" @click="confirmDelete(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表 -->
      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="items.length">
          <article v-for="row in items" :key="row.id" class="mob-card">
            <div class="mob-head">
              <div class="mob-avatar ep-avatar">
                <img v-if="isImageIcon(row.icon)" :src="row.icon" :alt="row.name" loading="lazy" decoding="async" />
                <span v-else>{{ row.icon || '🔗' }}</span>
              </div>
              <div class="mob-main">
                <p class="mob-name">{{ row.name }}</p>
                <div class="mob-tags">
                  <span class="mob-tag">{{ row.key }}</span>
                  <span v-if="row.link_type === 'external'" class="mob-tag">外部链接</span>
                  <el-tag v-if="row.is_active" type="success" size="small">展示中</el-tag>
                  <el-tag v-else type="info" size="small">已隐藏</el-tag>
                </div>
              </div>
            </div>
            <p class="mob-content">{{ row.description || '暂无简介' }}</p>
            <div class="mob-fields">
              <div class="mob-field"><label>跳转</label><span class="mob-url">{{ row.url }}</span></div>
              <div class="mob-field"><label>排序</label><span>{{ row.sort_order }}</span></div>
            </div>
            <div v-if="!auth.isObserver" class="mob-actions mob-actions--3">
              <button type="button" class="mob-action mob-action--primary" @click="openEdit(row)">编辑</button>
              <button
                type="button"
                class="mob-action"
                :class="row.is_active ? 'mob-action--warn' : ''"
                @click="toggleStatus(row)"
              >{{ row.is_active ? '隐藏' : '展示' }}</button>
              <button type="button" class="mob-action mob-action--danger" @click="confirmDelete(row)">删除</button>
            </div>
            <p v-else class="mob-readonly">仅查看</p>
          </article>
        </template>
        <div v-else class="mob-empty">暂无小页面，点击右上角「新增小页面」添加</div>
      </div>

      <div class="pagination-row">
        <el-pagination
          v-model:current-page="query.page"
          :page-size="perPage"
          :total="total"
          :pager-count="7"
          layout="prev, pager, next, jumper"
          background
          @current-change="loadData"
        />
        <span class="page-info">共 {{ totalPages }} 页</span>
      </div>
    </div>

    <el-dialog
      v-model="dialogVisible"
      :title="dialogTitle"
      width="640px"
      :close-on-click-modal="false"
      destroy-on-close
    >
      <el-form ref="formRef" :model="form" :rules="rules" label-width="92px">
        <el-form-item label="唯一标识" prop="key">
          <el-input v-model="form.key" placeholder="小写字母/数字/-/_，如 shuntou" :disabled="isEdit" />
        </el-form-item>
        <el-form-item label="图标" prop="icon">
          <div class="icon-edit">
            <div class="icon-preview" :class="{ 'is-img': isImageIcon(form.icon) }">
              <img v-if="isImageIcon(form.icon)" :src="form.icon" alt="图标预览" decoding="async" />
              <span v-else>{{ form.icon || '🔗' }}</span>
            </div>
            <div class="icon-edit-main">
              <div class="icon-edit-row">
                <el-input v-model="form.icon" placeholder="输入 emoji / 字符 / 图片 URL" maxlength="200" clearable class="icon-input" />
                <el-upload
                  class="icon-upload"
                  action="#"
                  :http-request="uploadIcon"
                  :show-file-list="false"
                  accept="image/png,image/jpeg,image/gif,image/webp"
                  :before-upload="beforeIconUpload"
                >
                  <el-button type="primary" plain size="small" :loading="uploading">上传图片</el-button>
                </el-upload>
              </div>
              <div class="icon-edit-tip">支持 emoji / 文字，或上传图片（png/jpg/webp，建议 ≤1MB 方形图）</div>
            </div>
          </div>
          <div class="icon-picks">
            <button
              v-for="ic in PRESET_ICONS"
              :key="ic"
              type="button"
              class="icon-pick"
              :class="{ active: form.icon === ic }"
              @click="form.icon = ic"
            >{{ ic }}</button>
          </div>
        </el-form-item>
        <el-form-item label="名称" prop="name">
          <el-input v-model="form.name" placeholder="前台卡片展示名称" maxlength="50" show-word-limit />
        </el-form-item>
        <el-form-item label="简介" prop="description">
          <el-input
            v-model="form.description"
            type="textarea"
            :rows="2"
            placeholder="一句话简介（选填，最长120字）"
            maxlength="120"
            show-word-limit
          />
        </el-form-item>
        <el-form-item label="跳转类型" prop="link_type">
          <el-radio-group v-model="form.link_type" @change="onTypeChange">
            <el-radio-button value="internal">站内页面</el-radio-button>
            <el-radio-button value="external">外部链接</el-radio-button>
          </el-radio-group>
          <div class="type-hint">
            {{ form.link_type === 'external'
              ? '跳转到其他网站，如 https://shuntou.top/'
              : '跳转到本站页面，如 /extras/fortune 或 /games' }}
          </div>
        </el-form-item>
        <el-form-item label="跳转地址" prop="url">
          <el-input
            v-model="form.url"
            :placeholder="form.link_type === 'external' ? 'https://example.com/' : '/extras/xxx 或 /games'"
          />
        </el-form-item>
        <el-form-item label="排序值" prop="sort_order">
          <el-input-number v-model="form.sort_order" :min="-9999" :max="9999" controls-position="right" />
          <span class="type-hint">数值越大越靠前（默认 0）</span>
        </el-form-item>
        <el-form-item label="状态" prop="is_active">
          <el-switch
            v-model="form.is_active"
            :active-value="1"
            :inactive-value="0"
            active-text="前台展示"
            inactive-text="隐藏"
          />
        </el-form-item>
      </el-form>
      <template #footer>
        <span class="dialog-footer">
          <el-button @click="dialogVisible = false">取消</el-button>
          <el-button type="primary" :loading="saving" @click="handleSave">保存</el-button>
        </span>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { FormInstance, FormRules, UploadRequestOptions } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

/** 小页面列表行 */
interface ExtraPageRow {
  id: number
  key: string
  name: string
  icon?: string
  description?: string
  url: string
  link_type: string
  is_active: number | boolean
  sort_order: number
}

/** 新增/编辑表单 */
interface ExtraPageForm {
  id: number | null
  key: string
  name: string
  icon: string
  description: string
  url: string
  link_type: 'external' | 'internal'
  is_active: number
  sort_order: number
}

const adminApi = useAdminApi()
const auth = useAuthStore()

const PRESET_ICONS = ['🀄', '⏰', '📌', '🌶️', '💌', '🌧️', '🎯', '🎮', '🎨', '🍀', '✨', '🌙', '📷', '🔗']

const loading = ref(false)
const saving = ref(false)
const uploading = ref(false)
const items = ref<ExtraPageRow[]>([])
const total = ref(0)
const perPage = ref(15)
const totalPages = ref(0)

const query = reactive({ page: 1, q: '', status: '' })

const dialogVisible = ref(false)
const isEdit = ref(false)
const dialogTitle = computed(() => (isEdit.value ? '编辑小页面' : '新增小页面'))
const formRef = ref<FormInstance | null>(null)

// 图标是否为图片 URL（本站 /uploads 或 http(s) 外链）
function isImageIcon(v?: string | null): boolean {
  if (!v || typeof v !== 'string') return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

// 图标上传前校验
function beforeIconUpload(file: File): boolean {
  const okType = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'].includes(file.type)
  if (!okType) {
    ElMessage.error('仅支持 png/jpg/gif/webp 图片')
    return false
  }
  if (file.size > 1024 * 1024) {
    ElMessage.error('图标图片请控制在 1MB 以内')
    return false
  }
  return true
}

// 图标上传（复用 admin/upload.php，写入 /uploads/images/）
async function uploadIcon(options: UploadRequestOptions): Promise<void> {
  uploading.value = true
  try {
    const formData = new FormData()
    formData.append('file', options.file)
    const res = await adminApi.uploadFile(formData)
    if (res.ok && res.url) {
      form.icon = res.url
      ElMessage.success('图标上传成功')
    } else {
      ElMessage.error(res.msg || '上传失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '上传失败')
  } finally {
    uploading.value = false
  }
}

const form = reactive<ExtraPageForm>({
  id: null,
  key: '',
  name: '',
  icon: '🔗',
  description: '',
  url: '',
  link_type: 'external',
  is_active: 1,
  sort_order: 0
})

const rules: FormRules = {
  key: [
    { required: true, message: '请输入唯一标识', trigger: 'blur' },
    { pattern: /^[a-z0-9_-]+$/, message: '仅支持小写字母、数字、_ 和 -', trigger: 'blur' }
  ],
  name: [{ required: true, message: '请输入名称', trigger: 'blur' }],
  url: [
    { required: true, message: '请输入跳转地址', trigger: 'blur' },
    {
      validator: (_rule, value, cb) => {
        if (!value) return cb()
        if (form.link_type === 'external' && !/^https?:\/\//i.test(value)) {
          cb(new Error('外部链接请以 http:// 或 https:// 开头'))
        } else if (form.link_type === 'internal' && !value.startsWith('/')) {
          cb(new Error('站内页面请以 / 开头'))
        } else {
          cb()
        }
      },
      trigger: 'blur'
    }
  ]
}

async function loadData(): Promise<void> {
  loading.value = true
  try {
    const res = await adminApi.getExtraPages({
      page: query.page,
      q: query.q,
      status: query.status
    })
    if (res.ok) {
      items.value = res.items || []
      total.value = res.total || 0
      perPage.value = res.per_page || 15
      totalPages.value = res.total_pages || 0
    } else {
      ElMessage.error('获取小页面列表失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '获取小页面列表失败')
  } finally {
    loading.value = false
  }
}

function handleSearch(): void {
  query.page = 1
  loadData()
}

function onTypeChange(): void {
  // 切换类型后清空 url 缓存校验（placeholder 联动提示）
  if (formRef.value) {
    formRef.value.clearValidate('url')
  }
}

function resetForm(): void {
  Object.assign(form, {
    id: null,
    key: '',
    name: '',
    icon: '🔗',
    description: '',
    url: '',
    link_type: 'external',
    is_active: 1,
    sort_order: 0
  })
  if (formRef.value) formRef.value.resetFields()
}

function openAdd(): void {
  isEdit.value = false
  resetForm()
  dialogVisible.value = true
}

function openEdit(row: ExtraPageRow): void {
  isEdit.value = true
  resetForm()
  Object.assign(form, {
    id: row.id,
    key: row.key || '',
    name: row.name || '',
    icon: row.icon || '🔗',
    description: row.description || '',
    url: row.url || '',
    link_type: row.link_type === 'external' ? 'external' : 'internal',
    is_active: row.is_active ? 1 : 0,
    sort_order: row.sort_order ?? 0
  })
  dialogVisible.value = true
}

async function handleSave(): Promise<void> {
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) return

  saving.value = true
  try {
    const payload: Record<string, unknown> = {
      key: form.key.trim(),
      name: form.name.trim(),
      icon: form.icon.trim() || '🔗',
      description: form.description.trim(),
      url: form.url.trim(),
      link_type: form.link_type,
      is_active: form.is_active,
      sort_order: form.sort_order
    }
    let res
    if (isEdit.value) {
      payload.id = form.id
      res = await adminApi.updateExtraPage(payload)
    } else {
      res = await adminApi.createExtraPage(payload)
    }
    if (res.ok) {
      ElMessage.success(isEdit.value ? '更新成功' : '创建成功')
      dialogVisible.value = false
      loadData()
    } else {
      ElMessage.error(res.msg || '保存失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function toggleStatus(row: ExtraPageRow): Promise<void> {
  const next = row.is_active ? 0 : 1
  const label = row.is_active ? '隐藏' : '展示'
  try {
    const res = await adminApi.patchExtraPageStatus(row.id, next)
    if (res.ok) {
      ElMessage.success(`${label}成功`)
      loadData()
    } else {
      ElMessage.error(res.msg || `${label}失败`)
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || `${label}失败`)
  }
}

function confirmDelete(row: ExtraPageRow): void {
  ElMessageBox.confirm(
    `确定删除小页面「${row.name}」吗？删除后前台卡片将不再显示。`,
    '删除确认',
    { confirmButtonText: '删除', cancelButtonText: '取消', type: 'warning' }
  )
    .then(async () => {
      const res = await adminApi.deleteExtraPage(row.id)
      if (res.ok) {
        ElMessage.success('删除成功')
        loadData()
      } else {
        ElMessage.error(res.msg || '删除失败')
      }
    })
    .catch(() => {})
}

onMounted(() => {
  loadData()
})
</script>

<style scoped>
.admin-extra-pages {
  padding: 24px;
  color: var(--text);
}

.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 12px;
}

.page-title {
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
  margin: 0;
}

.page-hint {
  margin: 0 0 16px;
  font-size: 13px;
  color: var(--text-dim);
}

.toolbar {
  display: flex;
  gap: 12px;
  margin-bottom: 20px;
  align-items: center;
  flex-wrap: wrap;
}

.search-input {
  width: 320px;
}

.status-select {
  width: 140px;
}

.card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 20px;
}

.content-summary {
  color: var(--text-dim);
  cursor: default;
}

.cell-icon {
  font-size: 20px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.cell-icon img {
  width: 26px;
  height: 26px;
  object-fit: cover;
  border-radius: 6px;
  display: block;
}

.cell-name {
  display: block;
  font-weight: 500;
}

.cell-key {
  display: block;
  font-size: 12px;
  color: var(--text-dim);
}

.cell-link {
  color: var(--accent);
  text-decoration: none;
  word-break: break-all;
}

.cell-link:hover {
  text-decoration: underline;
}

.icon-input {
  width: 220px;
}

.icon-picks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 8px;
}

.icon-pick {
  width: 36px;
  height: 36px;
  border: 1px solid var(--border);
  background: var(--bg);
  border-radius: 8px;
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
  padding: 0;
  transition: all 0.15s ease;
}

.icon-pick:hover {
  border-color: var(--accent);
}

.icon-pick.active {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--accent) 25%, transparent);
}

.type-hint {
  width: 100%;
  font-size: 12px;
  color: var(--text-dim);
  line-height: 1.5;
}

.pagination-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 16px;
  flex-wrap: wrap;
  gap: 12px;
}

.page-info {
  color: var(--text-dim);
  font-size: 14px;
}

.mob-url {
  word-break: break-all;
}

:deep(.mob-avatar img) {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: inherit;
}

:deep(.el-table) {
  background-color: transparent;
  --el-table-row-hover-bg-color: var(--surface-hover);
  --el-table-header-bg-color: var(--surface);
  --el-table-tr-bg-color: var(--surface);
  --el-table-border-color: var(--border);
  color: var(--text);
}

:deep(.el-table th.el-table__cell) {
  background-color: var(--surface);
  color: var(--text);
  font-weight: 600;
}

:deep(.el-table td.el-table__cell) {
  background-color: var(--surface);
  color: var(--text);
  border-bottom-color: var(--border);
}

:deep(.el-table--striped .el-table__body tr.el-table__row--striped td.el-table__cell) {
  background-color: var(--bg);
}

:deep(.el-pagination.is-background .btn-prev),
:deep(.el-pagination.is-background .btn-next),
:deep(.el-pagination.is-background .el-pager li) {
  background-color: var(--surface);
  color: var(--text-dim);
  border: 1px solid var(--border);
}

:deep(.el-pagination.is-background .el-pager li.is-active) {
  background-color: var(--accent);
  color: var(--bg);
  border-color: var(--accent);
}

:deep(.el-input__wrapper),
:deep(.el-textarea__inner),
:deep(.el-select .el-input__wrapper),
:deep(.el-input-number) {
  background-color: var(--bg);
  box-shadow: 0 0 0 1px var(--border) inset;
}

:deep(.el-input__inner),
:deep(.el-textarea__inner) {
  color: var(--text);
}

:deep(.el-input__inner::placeholder),
:deep(.el-textarea__inner::placeholder) {
  color: var(--text-dim);
}

:deep(.el-dialog) {
  background-color: var(--surface);
  border: 1px solid var(--border);
}

:deep(.el-dialog__title) {
  color: var(--text);
}

:deep(.el-form-item__label) {
  color: var(--text);
}

:deep(.el-tag--success) {
  --el-tag-bg-color: color-mix(in srgb, var(--accent) 15%, transparent);
  --el-tag-border-color: var(--accent);
  --el-tag-text-color: var(--accent);
}

:deep(.el-button--primary) {
  --el-button-bg-color: var(--accent);
  --el-button-border-color: var(--accent);
  --el-button-text-color: var(--bg);
  --el-button-hover-bg-color: var(--accent2);
  --el-button-hover-border-color: var(--accent2);
}

/* ===== 移动端 ===== */
@media (max-width: 768px) {
  .admin-extra-pages {
    padding: 0;
  }

  .card {
    background: transparent;
    border: none;
    padding: 0;
  }

  .toolbar {
    gap: 8px;
    margin-bottom: 12px;
  }

  .search-input {
    width: 100%;
    flex: 1 1 100%;
  }

  .status-select {
    width: 0;
    flex: 1 1 auto;
  }

  :deep(.mob-avatar) {
    font-size: 20px;
  }

  .pagination-row {
    justify-content: center;
    margin-top: 14px;
  }

  .page-info {
    font-size: 12px;
  }
}
</style>
