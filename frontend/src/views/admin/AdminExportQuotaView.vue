<template>
  <div class="admin-export">
    <h1 class="page-title">导出额度授权</h1>
    <p class="page-sub">
      管理员（含超管）永久不受导出额度限制；这里给指定用户开限时豁免，有效期内按订阅档 20 包/日，到期自动恢复免费额度。
    </p>

    <div class="card">
      <div class="toolbar">
        <el-radio-group v-model="statusFilter" @change="load">
          <el-radio-button value="">全部</el-radio-button>
          <el-radio-button value="active">生效中</el-radio-button>
          <el-radio-button value="upcoming">未开始</el-radio-button>
          <el-radio-button value="expired">已过期</el-radio-button>
        </el-radio-group>
        <span class="spacer"></span>
        <el-button type="primary" @click="openGrant">新增额度授权</el-button>
      </div>

      <el-table v-loading="loading" :data="grants" stripe style="width: 100%">
        <el-table-column label="用户" min-width="180">
          <template #default="{ row }">
            <b>{{ row.nickname || row.username }}</b>
            <span class="sub">@{{ row.username }} · UID {{ row.user_id }}</span>
          </template>
        </el-table-column>
        <el-table-column label="生效时间" width="170" prop="starts_at" />
        <el-table-column label="结束时间" width="170" prop="expires_at" />
        <el-table-column label="状态" width="100">
          <template #default="{ row }">
            <el-tag size="small" :type="statusTag(row.status)">{{ statusText(row.status) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="备注" min-width="140">
          <template #default="{ row }">{{ row.note || '—' }}</template>
        </el-table-column>
        <el-table-column label="操作人" width="120" prop="granted_by_name" />
        <el-table-column label="操作" width="100" fixed="right">
          <template #default="{ row }">
            <el-button link type="danger" size="small" @click="revoke(row)">撤销</el-button>
          </template>
        </el-table-column>
      </el-table>
      <p v-if="!loading && !grants.length" class="empty">还没有额度授权记录</p>
    </div>

    <el-dialog v-model="dialogVisible" title="新增导出额度授权" width="520px" :close-on-click-modal="false">
      <el-form label-width="90px">
        <el-form-item label="用户" required>
          <el-select
            v-model="form.userId"
            filterable
            remote
            reserve-keyword
            :remote-method="searchUsers"
            :loading="userLoading"
            placeholder="输入用户名或昵称搜索"
            style="width: 100%"
          >
            <el-option
              v-for="u in userOptions"
              :key="u.id"
              :label="`${u.nickname || u.username}（@${u.username} / UID ${u.id}）`"
              :value="u.id"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="生效时间" required>
          <el-date-picker
            v-model="form.startsAt"
            type="datetime"
            value-format="YYYY-MM-DD HH:mm:ss"
            style="width: 100%"
          />
        </el-form-item>
        <el-form-item label="结束时间" required>
          <el-date-picker
            v-model="form.expiresAt"
            type="datetime"
            value-format="YYYY-MM-DD HH:mm:ss"
            style="width: 100%"
          />
        </el-form-item>
        <el-form-item label="备注">
          <el-input v-model="form.note" maxlength="100" show-word-limit placeholder="例如：合作方试用 / 活动补偿" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submitGrant">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin'

type GrantStatus = 'active' | 'upcoming' | 'expired'

interface GrantRow {
  id: number
  user_id: number
  username: string
  nickname: string
  starts_at: string
  expires_at: string
  note: string
  granted_by_name: string
  status: GrantStatus
}

interface UserOption {
  id: number
  username: string
  nickname?: string | null
  role?: string
}

const api = useAdminApi()

const loading = ref(false)
const grants = ref<GrantRow[]>([])
const statusFilter = ref('')

const dialogVisible = ref(false)
const saving = ref(false)
const userLoading = ref(false)
const userOptions = ref<UserOption[]>([])
const form = reactive({ userId: 0, startsAt: '', expiresAt: '', note: '' })

function pad(n: number): string {
  return String(n).padStart(2, '0')
}

function formatDateTime(d: Date): string {
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:00`
}

function statusText(status: GrantStatus): string {
  if (status === 'active') return '生效中'
  if (status === 'upcoming') return '未开始'
  return '已过期'
}

function statusTag(status: GrantStatus): 'success' | 'info' | 'warning' {
  if (status === 'active') return 'success'
  if (status === 'upcoming') return 'warning'
  return 'info'
}

async function load(): Promise<void> {
  loading.value = true
  try {
    const res = await api.getExportGrants({ status: statusFilter.value })
    if (res && Array.isArray(res.grants)) {
      grants.value = res.grants
    } else {
      grants.value = []
    }
  } catch (e) {
    console.error('[AdminExportQuota] 列表加载失败', e)
    ElMessage.error('额度授权列表加载失败')
  } finally {
    loading.value = false
  }
}

async function searchUsers(keyword: string): Promise<void> {
  const kw = keyword.trim()
  if (!kw) {
    userOptions.value = []
    return
  }
  userLoading.value = true
  try {
    const res = await api.getUsers({ search: kw, page: 1 })
    const list = res && Array.isArray(res.users) ? res.users : []
    userOptions.value = list.filter((u: UserOption) => u.role !== 'admin' && u.role !== 'super_admin')
  } catch (e) {
    console.error('[AdminExportQuota] 用户搜索失败', e)
  } finally {
    userLoading.value = false
  }
}

function openGrant(): void {
  const now = new Date()
  const weekLater = new Date(now.getTime() + 7 * 24 * 3600 * 1000)
  form.userId = 0
  form.startsAt = formatDateTime(now)
  form.expiresAt = formatDateTime(weekLater)
  form.note = ''
  userOptions.value = []
  dialogVisible.value = true
}

async function submitGrant(): Promise<void> {
  if (!form.userId) {
    ElMessage.warning('请选择用户')
    return
  }
  if (!form.startsAt || !form.expiresAt) {
    ElMessage.warning('请选择起止时间')
    return
  }
  if (form.expiresAt <= form.startsAt) {
    ElMessage.warning('结束时间必须晚于开始时间')
    return
  }
  saving.value = true
  try {
    const res = await api.saveExportGrant({
      user_id: form.userId,
      starts_at: form.startsAt,
      expires_at: form.expiresAt,
      note: form.note
    })
    if (res && res.ok) {
      ElMessage.success('已保存')
      dialogVisible.value = false
      load()
    } else {
      ElMessage.error((res && res.msg) || '保存失败')
    }
  } catch (e) {
    console.error('[AdminExportQuota] 保存失败', e)
    ElMessage.error('保存失败')
  } finally {
    saving.value = false
  }
}

async function revoke(row: GrantRow): Promise<void> {
  try {
    await ElMessageBox.confirm(
      `确定撤销 ${row.nickname || row.username} 的额度授权吗？撤销后立即恢复免费额度。`,
      '撤销授权',
      { confirmButtonText: '撤销', cancelButtonText: '取消', type: 'warning' }
    )
  } catch {
    return
  }
  const res = await api.revokeExportGrant(row.id)
  if (res && res.ok) {
    ElMessage.success('已撤销')
    load()
  } else {
    ElMessage.error((res && res.msg) || '撤销失败')
  }
}

onMounted(load)
</script>

<style scoped>
.admin-export {
  padding: 24px;
  color: var(--text);
}
.page-title {
  margin: 0 0 6px;
  font-size: 24px;
  font-weight: 600;
}
.page-sub {
  margin: 0 0 20px;
  color: var(--text-dim);
  font-size: 13px;
}
.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 18px;
}
.toolbar {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}
.spacer {
  flex: 1;
}
.sub {
  display: block;
  margin-top: 2px;
  color: var(--text-dim);
  font-size: 12px;
}
.empty {
  margin: 16px 0 0;
  color: var(--text-dim);
  font-size: 13px;
  text-align: center;
}
</style>
