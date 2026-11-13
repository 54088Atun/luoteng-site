<template>
  <div class="admin-logs-page">
    <h1 class="page-title">操作日志</h1>

    <div class="toolbar card">
      <el-input
        v-model="filters.keyword"
        placeholder="关键词（详情/动作）..."
        clearable
        class="kw-input"
        @keyup.enter="handleSearch"
        @clear="handleSearch"
      />
      <el-input
        v-model="filters.adminName"
        placeholder="操作人"
        clearable
        class="name-input"
        @keyup.enter="handleSearch"
        @clear="handleSearch"
      />
      <el-select
        v-model="filters.action"
        placeholder="操作类型"
        clearable
        filterable
        class="action-select"
        @change="handleSearch"
      >
        <el-option
          v-for="a in actionOptions"
          :key="a.action"
          :label="actionLabel(a.action)"
          :value="a.action"
        />
      </el-select>
      <el-date-picker
        v-model="filters.dateRange"
        type="daterange"
        range-separator="至"
        start-placeholder="开始日期"
        end-placeholder="结束日期"
        value-format="YYYY-MM-DD"
        class="date-range"
        @change="handleSearch"
      />
      <el-button type="primary" @click="handleSearch">搜索</el-button>
      <el-button @click="handleReset">重置</el-button>
    </div>

    <div class="table-card card">
      <div class="table-head">
        <span class="total-info">共 {{ total }} 条记录</span>
        <el-tag v-if="auth.isObserver" type="info" effect="plain" size="small">观察者仅查看，不可导出</el-tag>
        <div v-else class="table-head-actions">
          <el-button v-if="auth.isSuperAdmin" type="danger" plain @click="openPurge">
            <el-icon><Delete /></el-icon>
            清理日志
          </el-button>
          <el-button type="success" plain :loading="exporting" @click="handleExport">
            <el-icon><Download /></el-icon>
            导出 CSV
          </el-button>
        </div>
      </div>

      <el-table
        v-loading="loading"
        :data="logs"
        stripe
        class="desk-table"
        style="width: 100%"
        empty-text="暂无符合条件的日志"
      >
        <el-table-column prop="id" label="ID" width="80" />
        <el-table-column label="管理员" width="140">
          <template #default="{ row }">
            <el-tag type="info" effect="plain" size="small">
              {{ row.admin_name || row.admin_id }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="动作" width="150">
          <template #default="{ row }">
            <el-tooltip :content="row.action" placement="top">
              <span class="action-text">{{ actionLabel(row.action) }}</span>
            </el-tooltip>
          </template>
        </el-table-column>
        <el-table-column label="详情" min-width="240" show-overflow-tooltip>
          <template #default="{ row }">
            <span class="detail-text">{{ row.detail }}</span>
          </template>
        </el-table-column>
        <el-table-column label="IP" width="140">
          <template #default="{ row }">
            <span class="ip-text">{{ auth.isObserver ? '****' : (row.ip || '') }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="created_at" label="时间" width="180" />
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="logs.length">
        <article v-for="row in logs" :key="row.id" class="mob-card">
          <div class="mob-head">
            <div class="mob-avatar">{{ String(row.admin_name || row.admin_id || '?').charAt(0).toUpperCase() }}</div>
            <div class="mob-main">
              <p class="mob-name mob-name--single">{{ row.admin_name || row.admin_id }}</p>
              <div class="mob-tags">
                <span class="mob-tag" :title="row.action">{{ actionLabel(row.action) }}</span>
              </div>
            </div>
          </div>
          <p v-if="row.detail" class="mob-content">{{ row.detail }}</p>
          <div class="mob-fields">
            <div class="mob-field"><label>ID</label><span>{{ row.id }}</span></div>
            <div class="mob-field"><label>时间</label><span>{{ row.created_at }}</span></div>
            <div class="mob-field"><label>IP</label><span>{{ auth.isObserver ? '****' : (row.ip || '—') }}</span></div>
          </div>
        </article>
        </template>
        <div v-else class="mob-empty">暂无日志</div>
      </div>

      <div class="pagination-bar">
        <el-button :disabled="page <= 1" @click="handlePrev">上一页</el-button>
        <span class="page-info">第 {{ page }} / {{ pages }} 页</span>
        <el-button :disabled="page >= pages" @click="handleNext">下一页</el-button>
      </div>
    </div>

    <!-- 清理日志（仅超管）：按天数清理 + 清空全部 -->
    <LogPurgeDialog
      v-model="purgeVisible"
      title="清理操作日志"
      entity="操作日志"
      :total="total"
      :busy="purging"
      :busy-all="purgingAll"
      @purge="handlePurge"
      @purge-all="handlePurgeAll"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, Delete } from '@element-plus/icons-vue'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'
import LogPurgeDialog from '@/components/admin/LogPurgeDialog.vue'

/** 单条操作日志（后端 admin_logs 表投影） */
interface LogRow {
  id: number
  admin_id: number | string
  admin_name?: string
  action: string
  detail?: string
  ip?: string
  created_at: string
}

/** 操作类型分布项（筛选下拉） */
interface LogActionOption {
  action: string
  count?: number
}

interface LogFilters {
  keyword: string
  adminName: string
  action: string
  /** 空数组或 [开始日期, 结束日期] */
  dateRange: string[]
}

const adminApi = useAdminApi()
const auth = useAuthStore()

const logs = ref<LogRow[]>([])
const total = ref(0)
const page = ref(1)
const pages = ref(1)
const loading = ref(false)
const exporting = ref(false)

const filters = reactive<LogFilters>({
  keyword: '',
  adminName: '',
  action: '',
  dateRange: []
})

const actionOptions = ref<LogActionOption[]>([])

// 操作类型 → 中文可读名（未知动作回退原名）
const ACTION_LABELS: Record<string, string> = {
  login: '登录',
  save_artwork: '新增作品',
  update_artwork: '编辑作品',
  delete_artwork: '删除作品',
  save_changelog: '新增日志',
  update_changelog: '编辑日志',
  toggle_changelog: '启停日志',
  delete_changelog: '删除日志',
  update_comment: '评论审核',
  delete_comment: '删除评论',
  mj_close_room: '关闭麻将房',
  mj_reset_beans: '重置麻将豆',
  site_config_update: '更新站点配置',
  site_open: '开放站点',
  site_close: '关闭站点',
  toggle_gallery: '切换作品集',
  toggle_page: '页面开关',
  taxonomy_add_category: '新增分类',
  taxonomy_rename_category: '重命名分类',
  taxonomy_delete_category: '删除分类',
  update_user: '编辑用户',
  update_role: '修改角色',
  delete_user: '删除用户',
  ai_writer: 'AI 文案'
}

function actionLabel(action: string): string {
  return ACTION_LABELS[action] || action
}

function buildQuery(): Record<string, string | number> {
  const q: Record<string, string | number> = { page: page.value }
  if (filters.keyword.trim()) q.keyword = filters.keyword.trim()
  if (filters.adminName.trim()) q.admin_name = filters.adminName.trim()
  if (filters.action) q.action = filters.action
  if (filters.dateRange && filters.dateRange.length === 2) {
    q.date_from = filters.dateRange[0]
    q.date_to = filters.dateRange[1]
  }
  return q
}

const fetchLogs = async (): Promise<void> => {
  loading.value = true
  try {
    const res = await adminApi.getLogs(buildQuery())
    if (res.ok) {
      logs.value = res.logs || []
      total.value = res.total || 0
      page.value = res.page || 1
      pages.value = res.pages || 1
    } else {
      ElMessage.error('获取日志失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '获取日志失败')
  } finally {
    loading.value = false
  }
}

const fetchActions = async (): Promise<void> => {
  const res = await adminApi.getLogActions()
  if (res.ok && Array.isArray(res.actions)) {
    actionOptions.value = res.actions
  }
}

const handleSearch = () => {
  page.value = 1
  fetchLogs()
}

const handleReset = () => {
  filters.keyword = ''
  filters.adminName = ''
  filters.action = ''
  filters.dateRange = []
  page.value = 1
  fetchLogs()
}

const handlePrev = () => {
  if (page.value > 1) {
    page.value--
    fetchLogs()
  }
}

const handleNext = () => {
  if (page.value < pages.value) {
    page.value++
    fetchLogs()
  }
}

// CSV 导出：原生 fetch 拿 Blob（与 useApi 的 JSON 解析分离），携带同源会话
const handleExport = async (): Promise<void> => {
  if (auth.isObserver) {
    ElMessage.warning('观察者仅可查看，不可导出')
    return
  }
  exporting.value = true
  try {
    const params = new URLSearchParams({ export: '1' })
    if (filters.keyword.trim()) params.set('keyword', filters.keyword.trim())
    if (filters.adminName.trim()) params.set('admin_name', filters.adminName.trim())
    if (filters.action) params.set('action', filters.action)
    if (filters.dateRange && filters.dateRange.length === 2) {
      params.set('date_from', filters.dateRange[0])
      params.set('date_to', filters.dateRange[1])
    }

    const base = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/$/, '')
    const res = await fetch(`${base}/admin/logs.php?${params.toString()}`, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })

    if (!res.ok) {
      const text = await res.text()
      ElMessage.error(text.includes('无权限') ? '无权限导出' : '导出失败，请检查筛选条件')
      return
    }

    const blob = await res.blob()
    const cd = res.headers.get('Content-Disposition') || ''
    const m = /filename="?([^";]+)"?/.exec(cd)
    const filename = m ? m[1] : `admin_logs_${Date.now()}.csv`

    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = filename
    document.body.appendChild(a)
    a.click()
    a.remove()
    URL.revokeObjectURL(url)
    ElMessage.success('已导出 CSV（最多 5 万条，如需更多请缩小筛选范围）')
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '导出失败')
  } finally {
    exporting.value = false
  }
}

// ---- 清理日志（仅超管） ----
// 两种方式：按保留天数清理 / 清空全部（后者需输入确认词）。
// keep_days 下限为 1，故「按天数」永远删不掉当天记录，彻底清空走 purge_all。
const purgeVisible = ref(false)
const purging = ref(false)
const purgingAll = ref(false)

const openPurge = () => {
  if (!auth.isSuperAdmin) {
    ElMessage.warning('仅超级管理员可清理')
    return
  }
  purgeVisible.value = true
}

/** 清理成功后统一收尾：回到第一页并刷新列表与动作分布 */
const afterPurge = async (): Promise<void> => {
  purgeVisible.value = false
  page.value = 1
  await Promise.all([fetchLogs(), fetchActions()])
}

const handlePurge = async (keepDays: number): Promise<void> => {
  purging.value = true
  try {
    const res = await adminApi.purgeLogs(keepDays)
    if (res.ok) {
      // 仅当明确返回 deleted=0 时才提示「未删除」：默认保留 90 天，
      // 记录都在保留期内时结果恒为 0 条，用 success 会让用户误以为按钮失效
      const deleted = Number(res.deleted)
      if (Number.isFinite(deleted) && deleted === 0) {
        ElMessage.info(`没有早于 ${keepDays} 天的操作日志，未删除任何数据`)
      } else {
        ElMessage.success(res.msg || '已清理')
      }
      await afterPurge()
    } else {
      ElMessage.error(res.msg || '清理失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '清理失败')
  } finally {
    purging.value = false
  }
}

const handlePurgeAll = async (): Promise<void> => {
  purgingAll.value = true
  try {
    const res = await adminApi.purgeAllLogs()
    if (res.ok) {
      ElMessage.success(res.msg || '已清空')
      await afterPurge()
    } else {
      ElMessage.error(res.msg || '清空失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '清空失败')
  } finally {
    purgingAll.value = false
  }
}

onMounted(() => {
  fetchActions()
  fetchLogs()
})
</script>

<style scoped>
.admin-logs-page {
  min-height: 100vh;
  padding: 24px;
  background-color: var(--bg);
  color: var(--text);
}

.page-title {
  margin: 0 0 24px;
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
}

.card {
  background-color: var(--surface);
  border: 1px solid color-mix(in srgb, var(--text-dim) 15%, transparent);
  border-radius: 8px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
}

.toolbar {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 16px;
  margin-bottom: 16px;
  flex-wrap: wrap;
}

.kw-input {
  width: 220px;
}

.name-input {
  width: 140px;
}

.action-select {
  width: 180px;
}

.date-range {
  width: 280px;
}

.table-card {
  padding: 16px;
}

.table-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 12px;
}

.table-head-actions {
  display: flex;
  gap: 8px;
}

.total-info {
  font-size: 13px;
  color: var(--text-dim);
}

.action-text {
  font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
  font-size: 12px;
}

.detail-text {
  display: inline-block;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ip-text {
  font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
  font-size: 12px;
  color: var(--text-dim);
}

.pagination-bar {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
  margin-top: 16px;
}

.page-info {
  font-size: 14px;
  color: var(--text-dim);
}

:deep(.el-table) {
  background-color: transparent;
  --el-table-header-bg-color: var(--surface);
  --el-table-row-hover-bg-color: color-mix(in srgb, var(--accent) 8%, transparent);
  --el-table-border-color: color-mix(in srgb, var(--text-dim) 12%, transparent);
  --el-table-text-color: var(--text);
  --el-table-header-text-color: var(--accent);
}

:deep(.el-table th),
:deep(.el-table td) {
  background-color: transparent;
}

:deep(.el-table tr) {
  background-color: transparent;
}

:deep(.el-button--primary) {
  background-color: var(--accent);
  border-color: var(--accent);
  color: var(--bg);
}

:deep(.el-button--primary:hover) {
  background-color: var(--accent2);
  border-color: var(--accent2);
}

:deep(.el-input__wrapper),
:deep(.el-select .el-input__wrapper),
:deep(.el-date-editor .el-input__wrapper) {
  background-color: var(--bg);
  box-shadow: 0 0 0 1px color-mix(in srgb, var(--text-dim) 25%, transparent) inset;
}

:deep(.el-input__inner),
:deep(.el-textarea__inner) {
  color: var(--text);
}

:deep(.el-input__inner::placeholder) {
  color: var(--text-dim);
}

:deep(.el-tag--info) {
  background-color: color-mix(in srgb, var(--accent) 12%, transparent);
  border-color: color-mix(in srgb, var(--accent) 25%, transparent);
  color: var(--accent);
}

:deep(.el-date-editor .el-range-input),
:deep(.el-date-editor .el-range-separator) {
  color: var(--text);
}

/* ===== 移动端：表格隐去由卡片列表呈现，卡片容器透明化、搜索/筛选整行 ===== */
@media (max-width: 768px) {
  .admin-logs-page {
    padding: 0;
  }

  .card {
    background: transparent;
    border: none;
    box-shadow: none;
  }

  .toolbar {
    gap: 8px;
    margin-bottom: 12px;
    padding: 12px 0 0;
  }

  .toolbar :deep(.el-button) {
    flex: 1 1 auto;
    height: 40px;
    margin-left: 0;
  }

  .kw-input,
  .name-input,
  .action-select,
  .date-range {
    width: 100%;
  }

  .table-card {
    padding: 0;
  }

  .table-head {
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 10px;
  }

  .pagination-bar {
    justify-content: center;
    gap: 12px;
    margin-top: 14px;
  }
}
</style>
