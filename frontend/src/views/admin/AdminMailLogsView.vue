<template>
  <div class="admin-mail-logs">
    <h1 class="page-title">邮件去向管理</h1>

    <!-- 统计卡片行 -->
    <div class="stat-cards">
      <div v-for="item in statList" :key="item.key" class="stat-card">
        <el-icon class="stat-icon" :size="26"><component :is="item.icon" /></el-icon>
        <div class="stat-num">{{ item.value }}</div>
        <div class="stat-label">{{ item.label }}</div>
      </div>
    </div>

    <!-- 筛选工具行 -->
    <el-card class="toolbar-card" shadow="never">
      <div class="toolbar">
        <el-input
          v-model="filters.keyword"
          placeholder="搜索邮箱或邮件主题..."
          clearable
          class="kw-input"
          @keyup.enter="handleSearch"
          @clear="handleSearch"
        />
        <el-select
          v-model="filters.purpose"
          placeholder="邮件种类"
          clearable
          class="purpose-select"
          @change="handleSearch"
        >
          <el-option
            v-for="p in purposeOptions"
            :key="p.purpose"
            :label="p.label"
            :value="p.purpose"
          />
        </el-select>
        <el-select
          v-model="filters.status"
          placeholder="发送状态"
          clearable
          class="status-select"
          @change="handleSearch"
        >
          <el-option label="待发送" value="pending" />
          <el-option label="已发出" value="sent" />
          <el-option label="发送失败" value="failed" />
        </el-select>
        <el-select
          v-model="filters.clicked"
          placeholder="点击状态"
          clearable
          class="click-select"
          @change="handleSearch"
        >
          <el-option label="已点击" value="1" />
          <el-option label="未点击" value="0" />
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
    </el-card>

    <!-- 表格 + 移动端卡片 -->
    <el-card class="table-card" shadow="never">
      <div class="table-head">
        <span class="total-info">共 {{ total }} 条记录</span>
        <el-tag v-if="auth.isObserver" type="info" effect="plain" size="small">观察者仅查看，不可重发 / 导出</el-tag>
        <el-button v-else type="success" plain @click="handleExport">
          <el-icon><Download /></el-icon>
          导出 CSV
        </el-button>
      </div>

      <el-table
        v-loading="loading"
        :data="logs"
        stripe
        class="desk-table"
        style="width: 100%"
        empty-text="暂无符合条件的邮件记录"
      >
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column label="收件邮箱" min-width="200" show-overflow-tooltip>
          <template #default="{ row }">
            <span class="email-text">{{ row.email || '—' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="用户" min-width="130">
          <template #default="{ row }">
            <template v-if="row.nickname">
              <div class="user-cell">
                <span class="user-nick">{{ row.nickname }}</span>
                <span v-if="row.username" class="user-sub">@{{ row.username }}</span>
              </div>
            </template>
            <span v-else>—</span>
          </template>
        </el-table-column>
        <el-table-column label="邮件种类" width="110">
          <template #default="{ row }">
            <el-tag :type="purposeTagType(row.purpose)" size="small">
              {{ purposeLabel(row) }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="发送状态" width="110">
          <template #default="{ row }">
            <el-tooltip
              v-if="row.status === 'failed'"
              :content="failReason(row)"
              placement="top"
            >
              <el-tag type="danger" size="small">发送失败</el-tag>
            </el-tooltip>
            <el-tag v-else :type="statusTagType(row.status)" size="small">
              {{ statusLabel(row) }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="点击状态" width="130">
          <template #default="{ row }">
            <div class="click-cell">
              <el-tag v-if="row.click_count > 0" type="success" size="small">
                已点击<template v-if="row.click_count > 1"> 共 {{ row.click_count }} 次</template>
              </el-tag>
              <el-tag v-else type="info" size="small">未点击</el-tag>
              <span
                v-if="row.click_count > 0 && row.last_click_result && row.last_click_result !== 'ok'"
                class="click-result"
              >
                {{ clickResultLabel(row.last_click_result) }}
              </span>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="SMTP 应答" min-width="170" show-overflow-tooltip>
          <template #default="{ row }">
            <span class="smtp-text">{{ row.smtp_response || '—' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="发送时间" width="165">
          <template #default="{ row }">
            <span>{{ row.sent_at || '—' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="点击时间" width="165">
          <template #default="{ row }">
            <span>{{ row.clicked_at || '—' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="100">
          <template #default="{ row }">
            <el-button
              v-if="canResend(row)"
              size="small"
              :loading="resendingId === row.id"
              @click="handleResend(row)"
            >
              重发
            </el-button>
            <span v-else>—</span>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="logs.length">
          <article v-for="row in logs" :key="row.id" class="mob-card">
            <div class="mob-head">
              <div class="mob-avatar">@</div>
              <div class="mob-main">
                <p class="mob-name mob-name--single">{{ row.email || '—' }}</p>
                <p v-if="row.nickname" class="mob-sub">{{ row.nickname }}<template v-if="row.username"> @{{ row.username }}</template></p>
                <div class="mob-tags">
                  <el-tag :type="purposeTagType(row.purpose)" size="small">{{ purposeLabel(row) }}</el-tag>
                  <el-tag :type="statusTagType(row.status)" size="small">{{ statusLabel(row) }}</el-tag>
                  <el-tag v-if="row.click_count > 0" type="success" size="small">已点击<template v-if="row.click_count > 1"> 共 {{ row.click_count }} 次</template></el-tag>
                  <el-tag v-else type="info" size="small">未点击</el-tag>
                </div>
                <p
                  v-if="row.click_count > 0 && row.last_click_result && row.last_click_result !== 'ok'"
                  class="mob-click-result"
                >
                  {{ clickResultLabel(row.last_click_result) }}
                </p>
              </div>
            </div>
            <div class="mob-fields">
              <div class="mob-field"><label>发送时间</label><span>{{ row.sent_at || '—' }}</span></div>
              <div v-if="row.status === 'failed'" class="mob-field"><label>失败原因</label><span>{{ failReason(row) }}</span></div>
            </div>
            <div v-if="canResend(row)" class="mob-actions mob-actions--2">
              <button
                type="button"
                class="mob-action mob-action--primary"
                :disabled="resendingId === row.id"
                @click="handleResend(row)"
              >
                {{ resendingId === row.id ? '重发中…' : '重发' }}
              </button>
            </div>
          </article>
        </template>
        <div v-else class="mob-empty">暂无邮件记录</div>
      </div>

      <div class="pagination-row">
        <el-pagination
          background
          layout="prev, pager, next, total"
          :current-page="page"
          :page-size="perPage"
          :total="total"
          @current-change="handlePageChange"
        />
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Download, Message, Promotion, CircleClose, Pointer, TrendCharts } from '@element-plus/icons-vue'
import { useAdminApi } from '@/api/admin.js'
import { useAuthStore } from '@/stores/auth.js'

const adminApi = useAdminApi()
const auth = useAuthStore()

const logs = ref([])
const total = ref(0)
const page = ref(1)
const pages = ref(1)
const perPage = ref(30)
const loading = ref(false)
const resendingId = ref(null)

const filters = reactive({
  keyword: '',
  purpose: '',
  status: '',
  clicked: '',
  dateRange: []
})

const purposeOptions = ref([])

const summary = reactive({
  total: 0,
  sent: 0,
  failed: 0,
  pending: 0,
  clicked: 0,
  click_rate: 0
})

const statList = computed(() => [
  { key: 'total', label: '总发送', icon: Message, value: summary.total },
  { key: 'sent', label: '已发出', icon: Promotion, value: summary.sent },
  { key: 'failed', label: '发送失败', icon: CircleClose, value: summary.failed },
  { key: 'clicked', label: '已点击', icon: Pointer, value: summary.clicked },
  { key: 'click_rate', label: '点击率', icon: TrendCharts, value: `${summary.click_rate || 0}%` }
])

const PURPOSE_LABELS = {
  verify: '邮箱验证',
  reset: '重置密码',
  test: '连通性测试',
  notify: '系统通知',
  other: '其他'
}

const STATUS_LABELS = {
  pending: '待发送',
  sent: '已发出',
  failed: '发送失败'
}

const CLICK_RESULT_LABELS = {
  ok: '点击成功',
  used: '链接已使用',
  expired: '链接已过期',
  mismatch: '校验失败',
  not_found: '链接不存在'
}

function purposeLabel(row) {
  return row.purpose_label || PURPOSE_LABELS[row.purpose] || row.purpose || '其他'
}

function purposeTagType(purpose) {
  if (purpose === 'verify') return 'primary'
  if (purpose === 'reset') return 'warning'
  return 'info'
}

function statusLabel(row) {
  return row.status_label || STATUS_LABELS[row.status] || row.status
}

function statusTagType(status) {
  if (status === 'sent') return 'success'
  if (status === 'failed') return 'danger'
  return 'info'
}

function clickResultLabel(code) {
  return CLICK_RESULT_LABELS[code] || code
}

function failReason(row) {
  return row.error || row.smtp_response || '未知原因'
}

function canResend(row) {
  if (auth.isObserver) return false
  return row.purpose === 'verify' || row.purpose === 'reset'
}

function buildQuery(pageNum) {
  const q = { page: pageNum, per_page: perPage.value }
  if (filters.keyword.trim()) q.keyword = filters.keyword.trim()
  if (filters.purpose) q.purpose = filters.purpose
  if (filters.status) q.status = filters.status
  if (filters.clicked !== '' && filters.clicked !== null) q.clicked = filters.clicked
  if (filters.dateRange && filters.dateRange.length === 2) {
    q.date_from = filters.dateRange[0]
    q.date_to = filters.dateRange[1]
  }
  // 观察者不请求统计（只读且不展示操作）
  if (!auth.isObserver) q.stats = 1
  return q
}

async function fetchLogs() {
  loading.value = true
  try {
    const res = await adminApi.getMailLogs(buildQuery(page.value))
    if (res.ok) {
      logs.value = res.logs || []
      total.value = res.total || 0
      page.value = res.page || 1
      pages.value = res.pages || 1
      if (res.per_page) perPage.value = res.per_page
      if (res.summary) Object.assign(summary, res.summary)
    } else {
      ElMessage.error(res.msg || '获取邮件记录失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取邮件记录失败')
  } finally {
    loading.value = false
  }
}

async function fetchPurposes() {
  try {
    const res = await adminApi.getMailLogs({ list_purposes: 1 })
    if (res.ok && Array.isArray(res.purposes)) {
      purposeOptions.value = res.purposes
    }
  } catch {
    // 静默降级：下拉无选项不影响主列表
  }
}

function handleSearch() {
  page.value = 1
  fetchLogs()
}

function handleReset() {
  filters.keyword = ''
  filters.purpose = ''
  filters.status = ''
  filters.clicked = ''
  filters.dateRange = []
  page.value = 1
  fetchLogs()
}

function handlePageChange(p) {
  page.value = p
  fetchLogs()
}

async function handleResend(row) {
  if (!canResend(row)) return
  try {
    await ElMessageBox.confirm(
      `确定向 ${row.email || '该收件人'} 重发「${purposeLabel(row)}」邮件？`,
      '重发邮件',
      { type: 'warning', confirmButtonText: '重发', cancelButtonText: '取消' }
    )
  } catch {
    return
  }

  resendingId.value = row.id
  try {
    const res = await adminApi.resendMail(row.id)
    if (res.ok) {
      ElMessage.success(res.msg || '已重新发送')
      await fetchLogs()
    } else {
      ElMessage.error(res.msg || '重发失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '重发失败')
  } finally {
    resendingId.value = null
  }
}

function handleExport() {
  if (auth.isObserver) {
    ElMessage.warning('观察者仅可查看，不可导出')
    return
  }
  // 导出携带当前筛选条件，但排除 page/per_page
  const params = {}
  if (filters.keyword.trim()) params.keyword = filters.keyword.trim()
  if (filters.purpose) params.purpose = filters.purpose
  if (filters.status) params.status = filters.status
  if (filters.clicked !== '' && filters.clicked !== null) params.clicked = filters.clicked
  if (filters.dateRange && filters.dateRange.length === 2) {
    params.date_from = filters.dateRange[0]
    params.date_to = filters.dateRange[1]
  }

  const url = adminApi.mailLogsExportUrl(params)
  const a = document.createElement('a')
  a.href = url
  a.style.display = 'none'
  document.body.appendChild(a)
  a.click()
  a.remove()
  ElMessage.success('已开始导出 CSV')
}

onMounted(() => {
  fetchPurposes()
  fetchLogs()
})
</script>

<style scoped>
.admin-mail-logs {
  min-height: 100vh;
  padding: 24px;
  background: var(--bg);
  color: var(--text);
}

.page-title {
  margin: 0 0 20px;
  font-size: 1.5rem;
  font-weight: 600;
  color: var(--text);
}

/* ===== 统计卡片 ===== */
.stat-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 16px;
  margin-bottom: 20px;
}

.stat-card {
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
  border-radius: 10px;
  padding: 18px;
  text-align: center;
}

.stat-icon {
  color: var(--accent);
  margin-bottom: 6px;
}

.stat-num {
  font-size: 1.7rem;
  font-weight: 700;
  color: var(--text);
}

.stat-label {
  font-size: 0.85rem;
  color: var(--text-dim);
  margin-top: 4px;
}

/* ===== 卡片容器 ===== */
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

.toolbar {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.kw-input {
  width: 240px;
}

.purpose-select {
  width: 150px;
}

.status-select {
  width: 150px;
}

.click-select {
  width: 130px;
}

.date-range {
  width: 280px;
}

.table-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 12px;
}

.total-info {
  font-size: 13px;
  color: var(--text-dim);
}

/* ===== 单元格 ===== */
.email-text {
  font-size: 13px;
  color: var(--text);
}

.user-cell {
  display: flex;
  flex-direction: column;
  line-height: 1.35;
}

.user-nick {
  font-size: 13px;
  color: var(--text);
}

.user-sub {
  font-size: 12px;
  color: var(--text-dim);
}

.click-cell {
  display: flex;
  flex-direction: column;
  gap: 2px;
  line-height: 1.3;
}

.click-result {
  font-size: 11px;
  color: var(--text-dim);
}

.smtp-text {
  font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
  font-size: 12px;
  color: var(--text-dim);
}

.mob-click-result {
  margin: 4px 0 0;
  font-size: 11.5px;
  color: var(--text-dim);
}

.pagination-row {
  margin-top: 16px;
  display: flex;
  justify-content: flex-end;
}

/* ===== Element Plus 暗色适配 ===== */
:deep(.el-table) {
  background-color: transparent;
  --el-table-header-bg-color: var(--surface);
  --el-table-row-hover-bg-color: color-mix(in srgb, var(--accent) 8%, transparent);
  --el-table-border-color: color-mix(in srgb, var(--text-dim) 12%, transparent);
  --el-table-text-color: var(--text);
  --el-table-header-text-color: var(--accent);
}

:deep(.el-table th),
:deep(.el-table td),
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

/* ===== 移动端 ===== */
@media (max-width: 768px) {
  .admin-mail-logs {
    padding: 0;
  }

  .page-title {
    font-size: 1.25rem;
    margin-bottom: 14px;
  }

  .stat-cards {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    margin-bottom: 14px;
  }

  .stat-card {
    padding: 12px 4px 10px;
    border-radius: 10px;
  }

  .stat-icon {
    margin-bottom: 4px;
  }

  .stat-num {
    font-size: 1.2rem;
  }

  .stat-label {
    font-size: 0.72rem;
    margin-top: 3px;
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

  .toolbar {
    gap: 8px;
  }

  .kw-input,
  .purpose-select,
  .status-select,
  .click-select,
  .date-range {
    width: 100% !important;
  }

  .toolbar :deep(.el-button) {
    flex: 1 1 auto;
    height: 40px;
    margin-left: 0;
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

  .table-head {
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 10px;
  }

  .pagination-row {
    justify-content: center;
    margin-top: 10px;
  }
}
</style>
