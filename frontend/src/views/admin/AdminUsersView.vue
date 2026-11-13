<template>
  <div v-loading="loading" class="admin-users">
    <div class="page-title-row">
      <h1 class="page-title">用户管理</h1>
    </div>

    <el-card class="toolbar-card" shadow="never">
      <el-input
        v-model="query.search"
        placeholder="搜索用户名/昵称/手机/邮箱..."
        clearable
        style="width: 260px"
        @keyup.enter="handleSearch"
      />
      <el-select
        v-model="query.role"
        placeholder="全部角色"
        clearable
        style="width: 140px; margin-left: 12px"
      >
        <el-option label="全部角色" value="" />
        <el-option label="超级管理员" value="super_admin" />
        <el-option label="管理员" value="admin" />
        <el-option label="普通用户" value="user" />
        <el-option label="观察员" value="observer" />
      </el-select>
      <el-select
        v-model="query.emailStatus"
        placeholder="邮箱验证"
        clearable
        style="width: 150px; margin-left: 12px"
      >
        <el-option label="全部邮箱状态" value="" />
        <el-option label="已验证" value="verified" />
        <el-option label="未验证" value="unverified" />
        <el-option label="未绑定" value="none" />
      </el-select>
      <el-button type="primary" style="margin-left: 12px" @click="handleSearch">
        搜索
      </el-button>
    </el-card>

    <el-card class="table-card" shadow="never">
      <el-table :data="users" stripe style="width: 100%" class="desk-table">
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column prop="username" label="用户名" min-width="120" />
        <el-table-column prop="nickname" label="昵称" min-width="120" />
        <el-table-column prop="phone" label="手机" min-width="130" />
        <el-table-column prop="email" label="邮箱" min-width="180" />
        <el-table-column label="邮箱验证" width="120">
          <template #default="{ row }">
            <el-tooltip
              v-if="row.email_verified_at"
              :content="`验证时间：${row.email_verified_at}`"
              placement="top"
            >
              <el-tag :type="emailVerifyType(row)" size="small">{{ emailVerifyLabel(row) }}</el-tag>
            </el-tooltip>
            <el-tag v-else :type="emailVerifyType(row)" size="small">{{ emailVerifyLabel(row) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="角色" width="120">
          <template #default="{ row }">
            <el-tag :type="roleTagType(row.role)" size="small">
              {{ roleName(row.role) }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="注册时间" width="170">
          <template #default="{ row }">
            {{ formatDate(row.created_at) }}
          </template>
        </el-table-column>
        <el-table-column label="操作" width="160">
          <template #default="{ row }">
            <template v-if="isSuperAdmin">
              <el-button size="small" @click="openEdit(row)">编辑</el-button>
              <el-button
                size="small"
                type="danger"
                :disabled="row.id === auth.user?.id || row.role === 'super_admin'"
                @click="remove(row)"
              >
                删除
              </el-button>
            </template>
            <span v-else class="readonly-hint">仅查看</span>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-if="users.length" class="mob-cards">
        <article v-for="u in users" :key="u.id" class="mob-card">
          <div class="mob-head">
            <div class="mob-avatar">{{ (u.nickname || u.username || '?').charAt(0).toUpperCase() }}</div>
            <div class="mob-main">
              <p class="mob-name mob-name--single">{{ u.nickname || '未设置昵称' }}</p>
              <p v-if="u.username && u.username !== u.nickname" class="mob-sub">@{{ u.username }}</p>
              <div class="mob-tags">
                <el-tag :type="roleTagType(u.role)" size="small">{{ roleName(u.role) }}</el-tag>
              </div>
            </div>
          </div>
          <div class="mob-fields">
            <div class="mob-field"><label>手机</label><span>{{ u.phone || '—' }}</span></div>
            <div class="mob-field"><label>邮箱</label><span>{{ u.email || '—' }}</span></div>
            <div class="mob-field">
              <label>邮箱验证</label>
              <span><el-tag :type="emailVerifyType(u)" size="small">{{ emailVerifyLabel(u) }}</el-tag></span>
            </div>
            <div class="mob-field"><label>注册时间</label><span>{{ formatDate(u.created_at) }}</span></div>
          </div>
          <div v-if="isSuperAdmin" class="mob-actions mob-actions--2">
            <button type="button" class="mob-action mob-action--primary" @click="openEdit(u)">编辑</button>
            <button
              type="button"
              class="mob-action mob-action--danger"
              :disabled="u.id === auth.user?.id || u.role === 'super_admin'"
              @click="remove(u)"
            >删除</button>
          </div>
          <p v-else class="mob-readonly">仅查看</p>
        </article>
      </div>

      <div class="pagination-row">
        <el-pagination
          background
          layout="prev, pager, next, total"
          :current-page="query.page"
          :page-size="perPage"
          :total="total"
          @current-change="handlePageChange"
        />
      </div>
    </el-card>

    <el-dialog v-model="dialogVisible" title="编辑用户" width="520px">
      <el-form ref="formRef" :model="form" :rules="rules" label-width="80px">
        <el-form-item label="用户名" prop="username">
          <el-input
            v-model="form.username"
            maxlength="32"
            placeholder="请输入用户名，不可包含中文"
          />
        </el-form-item>
        <el-form-item label="昵称" prop="nickname">
          <el-input v-model="form.nickname" maxlength="32" placeholder="请输入昵称" />
        </el-form-item>
        <el-form-item label="手机" prop="phone">
          <el-input v-model="form.phone" maxlength="20" placeholder="请输入手机号" />
        </el-form-item>
        <el-form-item label="邮箱" prop="email">
          <el-input v-model="form.email" maxlength="100" placeholder="请输入邮箱" />
        </el-form-item>
        <el-form-item label="角色" prop="role">
          <el-select v-model="form.role" placeholder="请选择角色" style="width: 100%">
            <el-option label="普通用户" value="user" />
            <el-option label="观察员" value="observer" />
            <el-option label="管理员" value="admin" />
            <el-option label="超级管理员" value="super_admin" />
          </el-select>
        </el-form-item>
        <el-form-item v-if="form.role === 'admin'" label="模块权限">
          <div class="perm-block">
            <el-checkbox v-model="permsRestricted" @change="onPermsRestrictChange">
              仅开放部分模块（不勾选 = 全部模块可管理）
            </el-checkbox>
            <template v-if="permsRestricted">
              <div class="perm-grid">
                <el-checkbox
                  v-for="(label, key) in ADMIN_MODULES"
                  :key="key"
                  v-model="form.perms[key]"
                >{{ label }}</el-checkbox>
              </div>
            </template>
          </div>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="submitting" @click="submit">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, computed, onMounted, nextTick, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { FormInstance, FormRules } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'
import { ADMIN_MODULES } from '@/constants/adminPerms'

/** 用户行 */
interface AdminUserRow {
  id: number
  username?: string | null
  nickname?: string | null
  phone?: string | null
  email?: string | null
  role?: string
  email_verified?: number | string
  email_verified_at?: string | null
  created_at?: string | null
  perms?: Record<string, boolean> | null
}

const auth = useAuthStore()
const { getUsers, updateUser, deleteUser } = useAdminApi()

const loading = ref(false)
const users = ref<AdminUserRow[]>([])
const total = ref(0)
const perPage = ref(10)

const query = reactive({
  page: 1,
  search: '',
  role: '',
  emailStatus: ''
})

const isSuperAdmin = computed(() => auth.user?.role === 'super_admin')

const dialogVisible = ref(false)
const submitting = ref(false)
const formRef = ref<FormInstance | null>(null)

const form = reactive<{
  user_id: number | null
  username: string
  nickname: string
  phone: string
  email: string
  role: string
  perms: Record<string, boolean>
}>({
  user_id: null,
  username: '',
  nickname: '',
  phone: '',
  email: '',
  role: 'user',
  perms: {}
})

const permsRestricted = ref(false)

function freshPerms(all = true): Record<string, boolean> {
  const p: Record<string, boolean> = {}
  Object.keys(ADMIN_MODULES).forEach((k) => {
    p[k] = all
  })
  return p
}

// 角色切换为 admin 时初始化权限
watch(
  () => form.role,
  (role, old) => {
    if (role === 'admin' && old !== 'admin' && Object.keys(form.perms).length === 0) {
      form.perms = freshPerms(true)
      permsRestricted.value = false
    }
  }
)

function onPermsRestrictChange() {
  if (permsRestricted.value && Object.keys(form.perms).length === 0) {
    form.perms = freshPerms(true)
  }
}

const rules: FormRules = {
  username: [
    { required: true, message: '请输入用户名', trigger: 'blur' },
    { pattern: /^[^\u4e00-\u9fa5]+$/, message: '用户名不能包含中文', trigger: 'blur' }
  ],
  nickname: [{ required: true, message: '请输入昵称', trigger: 'blur' }],
  phone: [{ required: true, message: '请输入手机号', trigger: 'blur' }],
  email: [
    { required: true, message: '请输入邮箱', trigger: 'blur' },
    { type: 'email', message: '请输入正确的邮箱地址', trigger: 'blur' }
  ],
  role: [{ required: true, message: '请选择角色', trigger: 'change' }]
}

function roleName(role?: string): string {
  const map: Record<string, string> = {
    super_admin: '超级管理员',
    admin: '管理员',
    observer: '观察员',
    user: '普通用户'
  }
  return (role && map[role]) || role || ''
}

function roleTagType(role?: string): string {
  switch (role) {
    case 'super_admin':
      return 'danger'
    case 'admin':
      return 'warning'
    case 'observer':
      return 'info'
    default:
      return ''
  }
}

function formatDate(date?: string | null): string {
  if (!date) return '-'
  const d = new Date(date)
  if (isNaN(d.getTime())) return date
  return d.toLocaleString('zh-CN', { hour12: false }).replace(/\//g, '-')
}

// 邮箱验证状态。
// 注意：super_admin / admin 属验证豁免角色（后端 EMAIL_VERIFY_EXEMPT_ROLES），
// 库中 email_verified 恒为 0，直接显示「未验证」会造成误导，故单列「已豁免」。
function emailVerifyExempt(row: AdminUserRow) {
  return row.role === 'super_admin' || row.role === 'admin'
}

function emailVerifyLabel(row: AdminUserRow) {
  if (emailVerifyExempt(row)) return '已豁免'
  if (!row.email) return '未绑定'
  return Number(row.email_verified) === 1 ? '已验证' : '未验证'
}

function emailVerifyType(row: AdminUserRow) {
  if (emailVerifyExempt(row)) return 'info'
  if (!row.email) return 'info'
  return Number(row.email_verified) === 1 ? 'success' : 'warning'
}

async function load() {
  loading.value = true
  try {
    const params: { page: number; search?: string; role?: string; email_status?: string } = { page: query.page }
    if (query.search) params.search = query.search
    if (query.role) params.role = query.role
    if (query.emailStatus) params.email_status = query.emailStatus
    const res = await getUsers(params)
    if (res.ok) {
      users.value = res.users || []
      total.value = res.total || 0
      perPage.value = res.per_page || 10
      query.page = res.page || query.page
    } else {
      ElMessage.error(res.msg || '加载用户失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '加载用户失败')
  } finally {
    loading.value = false
  }
}

function handleSearch() {
  query.page = 1
  load()
}

function handlePageChange(page: number) {
  query.page = page
  load()
}

function openEdit(row: AdminUserRow) {
  if (!isSuperAdmin.value) return
  form.user_id = row.id
  form.username = row.username || ''
  form.nickname = row.nickname || ''
  form.phone = row.phone || ''
  form.email = row.email || ''
  form.role = row.role || 'user'

  // A-09：管理员权限回显
  const perm = row.role === 'admin' ? row.perms : null
  const restricted = !!(perm && typeof perm === 'object' && Object.keys(perm).length > 0)
  form.perms = restricted ? { ...perm } : freshPerms(true)
  permsRestricted.value = restricted

  dialogVisible.value = true
  nextTick(() => formRef.value?.clearValidate())
}

async function submit() {
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) return

  submitting.value = true
  const payload: Record<string, unknown> = {
    user_id: form.user_id,
    username: form.username,
    nickname: form.nickname,
    phone: form.phone,
    email: form.email,
    role: form.role
  }
  // A-09：仅管理员保存模块权限；不限制时传 null（全模块）
  payload.perms = form.role === 'admin' && permsRestricted.value ? { ...form.perms } : null

  const res = await updateUser(payload)
  submitting.value = false

  if (res.ok) {
    ElMessage.success('用户已更新')
    dialogVisible.value = false
    await load()
  } else {
    ElMessage.error(res.msg || '保存失败')
  }
}

async function remove(row: AdminUserRow) {
  if (!isSuperAdmin.value) return
  if (row.id === auth.user?.id) {
    ElMessage.warning('不能删除自己')
    return
  }
  if (row.role === 'super_admin') {
    ElMessage.warning('不能删除超级管理员')
    return
  }

  try {
    await ElMessageBox.confirm('确定删除该用户？此操作不可撤销。', '警告', {
      type: 'error',
      confirmButtonText: '删除',
      cancelButtonText: '取消'
    })
  } catch {
    return
  }

  const res = await deleteUser(row.id)
  if (res.ok) {
    ElMessage.success('用户已删除')
    await load()
  } else {
    ElMessage.error(res.msg || '删除失败')
  }
}

onMounted(load)
</script>

<style scoped>
.admin-users {
  min-height: 100vh;
  background: var(--bg);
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
  font-size: 1.5rem;
  font-weight: 600;
  color: var(--text);
  margin: 0;
}

.toolbar-card,
.table-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  margin-bottom: 20px;
  color: var(--text);
}

.toolbar-card :deep(.el-card__body),
.table-card :deep(.el-card__body) {
  background: var(--surface);
}

.pagination-row {
  margin-top: 16px;
  display: flex;
  justify-content: flex-end;
}

.readonly-hint {
  color: var(--text-dim);
  font-size: 0.75rem;
}

.perm-block {
  width: 100%;
}

.perm-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px 12px;
  margin-top: 10px;
  padding: 10px;
  border: 1px dashed var(--border);
  border-radius: 8px;
}

/* ===== 移动端：搜索工具行整行排布，表格卡片透明以呈现卡片列表 ===== */
@media (max-width: 768px) {
  .admin-users {
    padding: 0;
  }

  .toolbar-card {
    border-radius: 12px;
  }

  .toolbar-card :deep(.el-card__body) {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 12px;
  }

  .toolbar-card :deep(.el-input),
  .toolbar-card :deep(.el-select) {
    width: 100% !important;
    margin-left: 0 !important;
  }

  .toolbar-card :deep(.el-button) {
    width: 100%;
    margin-left: 0 !important;
    height: 40px;
  }

  .table-card {
    background: transparent;
    border: none;
    margin-bottom: 12px;
  }

  .table-card :deep(.el-card__body) {
    background: transparent;
    padding: 0;
  }

  .pagination-row {
    justify-content: center;
    margin-top: 6px;
  }

  .perm-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}
</style>
