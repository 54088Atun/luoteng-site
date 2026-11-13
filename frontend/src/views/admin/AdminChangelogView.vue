<template>
  <div class="admin-changelog">
    <div class="page-title-row">
      <h1 class="page-title">日志管理</h1>
      <el-button
        v-if="!auth.isObserver"
        type="primary"
        @click="openAdd"
      >
        新增日志
      </el-button>
    </div>

    <div class="toolbar card">
      <el-input
        v-model="query.q"
        placeholder="搜索版本号/标题/内容..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-select
        v-model="query.status"
        placeholder="全部状态"
        class="status-select"
        clearable
      >
        <el-option label="全部状态" value="" />
        <el-option label="激活" value="1" />
        <el-option label="关闭" value="0" />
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
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column prop="version" label="版本号" width="140" />
        <el-table-column prop="title" label="标题" min-width="180" show-overflow-tooltip />
        <el-table-column label="内容摘要" min-width="220">
          <template #default="{ row }">
            <el-tooltip :content="row.content" placement="top" :disabled="!row.content">
              <span class="content-summary">{{ summary(row.content) }}</span>
            </el-tooltip>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="100">
          <template #default="{ row }">
            <el-tag v-if="row.is_active" type="success">激活</el-tag>
            <el-tag v-else type="info">关闭</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="created_at" label="时间" width="170" />
        <el-table-column label="操作" width="180" fixed="right">
          <template #default="{ row }">
            <el-button
              v-if="!auth.isObserver"
              link
              type="primary"
              size="small"
              @click="openEdit(row)"
            >
              编辑
            </el-button>
            <el-button
              v-if="!auth.isObserver"
              link
              :type="row.is_active ? 'warning' : 'success'"
              size="small"
              @click="toggleStatus(row)"
            >
              {{ row.is_active ? '关闭' : '激活' }}
            </el-button>
            <el-button
              v-if="!auth.isObserver"
              link
              type="danger"
              size="small"
              @click="confirmDelete(row)"
            >
              删除
            </el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="items.length">
        <article v-for="row in items" :key="row.id" class="mob-card">
          <div class="mob-head">
            <div class="mob-avatar">{{ row.version ? String(row.version).trim().charAt(0).toUpperCase() : '📜' }}</div>
            <div class="mob-main">
              <p class="mob-name mob-name--single">{{ row.title }}</p>
              <div class="mob-tags">
                <span class="mob-tag">{{ row.version }}</span>
                <el-tag v-if="row.is_active" type="success">激活</el-tag>
                <el-tag v-else type="info">关闭</el-tag>
              </div>
            </div>
          </div>
          <p v-if="row.content" class="mob-content">{{ summary(row.content) }}</p>
          <div class="mob-fields">
            <div class="mob-field"><label>ID</label><span>{{ row.id }}</span></div>
            <div class="mob-field"><label>创建时间</label><span>{{ row.created_at }}</span></div>
          </div>
          <div v-if="!auth.isObserver" class="mob-actions mob-actions--3">
            <button type="button" class="mob-action mob-action--primary" @click="openEdit(row)">编辑</button>
            <button
              type="button"
              class="mob-action"
              :class="row.is_active ? 'mob-action--warn' : ''"
              @click="toggleStatus(row)"
            >{{ row.is_active ? '关闭' : '激活' }}</button>
            <button type="button" class="mob-action mob-action--danger" @click="confirmDelete(row)">删除</button>
          </div>
          <p v-else class="mob-readonly">仅查看</p>
        </article>
        </template>
        <div v-else class="mob-empty">暂无更新</div>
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
      width="600px"
      :close-on-click-modal="false"
      destroy-on-close
    >
      <el-form
        ref="formRef"
        :model="form"
        :rules="rules"
        label-width="80px"
      >
        <el-form-item label="版本号" prop="version">
          <el-input v-model="form.version" placeholder="请输入版本号" />
        </el-form-item>
        <el-form-item label="标题" prop="title">
          <el-input v-model="form.title" placeholder="请输入标题" />
        </el-form-item>
        <el-form-item label="内容" prop="content">
          <el-input
            v-model="form.content"
            type="textarea"
            :rows="6"
            placeholder="请输入更新日志内容"
          />
        </el-form-item>
        <el-form-item label="状态" prop="is_active">
          <el-select v-model="form.is_active" placeholder="请选择状态">
            <el-option label="激活" :value="1" />
            <el-option label="关闭" :value="0" />
          </el-select>
        </el-form-item>
        <el-form-item label="时间" prop="created_at">
          <el-input
            v-model="form.created_at"
            type="datetime-local"
            placeholder="可选，留空使用当前时间"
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
import type { FormInstance, FormRules } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

/** 更新日志行 */
interface ChangelogRow {
  id: number
  version?: string | null
  title?: string | null
  content?: string | null
  is_active?: number | boolean | null
  created_at?: string | null
}

const adminApi = useAdminApi()
const auth = useAuthStore()

const loading = ref(false)
const saving = ref(false)
const items = ref<ChangelogRow[]>([])
const total = ref(0)
const perPage = ref(15)
const totalPages = ref(0)

const query = reactive({
  page: 1,
  q: '',
  status: ''
})

const dialogVisible = ref(false)
const isEdit = ref(false)
const dialogTitle = computed(() => (isEdit.value ? '编辑日志' : '新增日志'))
const formRef = ref<FormInstance | null>(null)

const form = reactive<{
  id: number | null
  version: string
  title: string
  content: string
  is_active: number
  created_at: string
}>({
  id: null,
  version: '',
  title: '',
  content: '',
  is_active: 1,
  created_at: ''
})

const rules: FormRules = {
  version: [{ required: true, message: '请输入版本号', trigger: 'blur' }],
  title: [{ required: true, message: '请输入标题', trigger: 'blur' }],
  content: [{ required: true, message: '请输入内容', trigger: 'blur' }],
  is_active: [{ required: true, message: '请选择状态', trigger: 'change' }]
}

function summary(content?: string | null): string {
  if (!content) return ''
  return content.length > 50 ? content.slice(0, 50) + '...' : content
}

async function loadData() {
  loading.value = true
  try {
    const params = {
      page: query.page,
      q: query.q,
      status: query.status
    }
    const res = await adminApi.getChangelogs(params)
    if (res.ok) {
      items.value = res.items || []
      total.value = res.total || 0
      perPage.value = res.per_page || 15
      totalPages.value = res.total_pages || 0
    } else {
      ElMessage.error('获取日志列表失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '获取日志列表失败')
  } finally {
    loading.value = false
  }
}

function handleSearch() {
  query.page = 1
  loadData()
}

function resetForm() {
  form.id = null
  form.version = ''
  form.title = ''
  form.content = ''
  form.is_active = 1
  form.created_at = ''
  if (formRef.value) {
    formRef.value.resetFields()
  }
}

function openAdd() {
  isEdit.value = false
  resetForm()
  dialogVisible.value = true
}

function openEdit(row: ChangelogRow) {
  isEdit.value = true
  resetForm()
  Object.assign(form, {
    id: row.id,
    version: row.version || '',
    title: row.title || '',
    content: row.content || '',
    is_active: row.is_active ? 1 : 0,
    created_at: row.created_at ? formatDatetimeLocal(row.created_at) : ''
  })
  dialogVisible.value = true
}

function formatDatetimeLocal(value: string): string {
  const d = new Date(value)
  if (isNaN(d.getTime())) return ''
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

async function handleSave() {
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) return

  saving.value = true
  try {
    const payload: Record<string, unknown> = {
      version: form.version,
      title: form.title,
      content: form.content,
      is_active: form.is_active,
      created_at: form.created_at || undefined
    }
    let res
    if (isEdit.value) {
      payload.id = form.id
      res = await adminApi.updateChangelog(payload)
    } else {
      res = await adminApi.createChangelog(payload)
    }
    if (res.ok) {
      ElMessage.success(isEdit.value ? '更新成功' : '创建成功')
      dialogVisible.value = false
      loadData()
    } else {
      ElMessage.error(res.msg || '保存失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function toggleStatus(row: ChangelogRow) {
  const next = row.is_active ? 0 : 1
  const label = row.is_active ? '关闭' : '激活'
  try {
    const res = await adminApi.patchChangelogStatus(row.id, next)
    if (res.ok) {
      ElMessage.success(`${label}成功`)
      loadData()
    } else {
      ElMessage.error(res.msg || `${label}失败`)
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || `${label}失败`)
  }
}

function confirmDelete(row: ChangelogRow) {
  ElMessageBox.confirm(
    `确定删除版本号为 "${row.version}" 的日志吗？`,
    '删除确认',
    { confirmButtonText: '删除', cancelButtonText: '取消', type: 'warning' }
  )
    .then(async () => {
      const res = await adminApi.deleteChangelog(row.id)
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
.admin-changelog {
  padding: 24px;
  color: var(--text);
}

.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}

.page-title {
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
  margin: 0;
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
:deep(.el-select .el-input__wrapper) {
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

/* ===== 移动端：表格隐去后让卡片列表自然呈现 ===== */
@media (max-width: 768px) {
  .admin-changelog {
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

  /* 版本首字母/emoji 头像：方形圆角（覆盖全局圆形头像样式） */
  .mob-avatar {
    border-radius: 8px;
    font-size: 17px;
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
