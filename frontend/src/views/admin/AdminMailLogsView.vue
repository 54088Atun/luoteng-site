<template>
  <div class="admin-mail-logs">
    <h1 class="page-title">邮件发送记录</h1>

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
        <div v-else class="table-head-actions">
          <el-button v-if="auth.isSuperAdmin" type="danger" plain @click="openPurge">
            <el-icon><Delete /></el-icon>
            清理日志
          </el-button>
          <el-button type="success" plain @click="handleExport">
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

    <!-- 清理日志（仅超管）：按天数清理 + 清空全部 -->
    <LogPurgeDialog
      v-model="purgeVisible"
      title="清理邮件记录"
      entity="邮件记录"
      :total="total"
      :busy="purging"
      :busy-all="purgingAll"
      @purge="handlePurge"
      @purge-all="handlePurgeAll"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Download, Delete, Message, Promotion, CircleClose, Pointer, TrendCharts } from '@element-plus/icons-vue'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'
import LogPurgeDialog from '@/components/admin/LogPurgeDialog.vue'
import {
  mailPurposeLabel as purposeLabel,
  mailPurposeTagType as purposeTagType,
  mailStatusLabel as statusLabel,
  mailStatusTagType as statusTagType,
  mailClickResultLabel as clickResultLabel
} from '@/constants/mailLogs'
import type { MailLogLabelRow } from '@/constants/mailLogs'

/** 单条邮件记录（后端 mail_logs 表投影） */
interface MailLogRow extends MailLogLabelRow {
  id: number
  email?: string
  nickname?: string
  username?: string
  error?: string
  smtp_response?: string
  click_count: number
  last_click_result?: string
  sent_at?: string
  clicked_at?: string
}

/** 邮件种类筛选下拉项 */
interface MailPurposeOption {
  purpose: string
  label: string
}

interface MailSummary {
  total: number
  sent: number
  failed: number
  pending: number
  clicked: number
  click_rate: number
}

interface MailFilters {
  keyword: string
  purpose: string
  status: string
  /** '' = 不限，'1' = 已点击，'0' = 未点击 */
  clicked: string
  /** 空数组或 [开始日期, 结束日期] */
  dateRange: string[]
}

const adminApi = useAdminApi()
const auth = useAuthStore()

const logs = ref<MailLogRow[]>([])
const total = ref(0)
const page = ref(1)
const pages = ref(1)
const perPage = ref(30)
const loading = ref(false)
const resendingId = ref<number | null>(null)

const filters = reactive<MailFilters>({
  keyword: '',
  purpose: '',
  status: '',
  clicked: '',
  dateRange: []
})

const purposeOptions = ref<MailPurposeOption[]>([])

const summary = reactive<MailSummary>({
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

// 邮件种类/状态/点击结果的文案与 tag 类型已抽到 @/constants/mailLogs.js，
// 与「数据概览」页共用同一份映射，避免两处各维护一套而漂移。

function failReason(row: MailLogRow): string {
  return row.error || row.smtp_response || '未知原因'
}

function canResend(row: MailLogRow): boolean {
  if (auth.isObserver) return false
  return row.purpose === 'verify' || row.purpose === 'reset'
}

function buildQuery(pageNum: number): Record<string, string | number> {
  const q: Record<string, string | number> = { page: pageNum, per_page: perPage.value }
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

async function fetchLogs(): Promise<void> {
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
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '获取邮件记录失败')
  } finally {
    loading.value = false
  }
}

async function fetchPurposes(): Promise<void> {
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

function handlePageChange(p: number): void {
  page.value = p
  fetchLogs()
}

async function handleResend(row: MailLogRow): Promise<void> {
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
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '重发失败')
  } finally {
    resendingId.value = null
  }
}

function handleExport(): void {
  if (auth.isObserver) {
    ElMessage.warning('观察者仅可查看，不可导出')
    return
  }
  // 导出携带当前筛选条件，但排除 page/per_page
  const params: Record<string, string> = {}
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

// ---- 清理日志（仅超管） ----
// 两种方式：按保留天数清理 / 清空全部（后者需输入确认词）。
// keep_days 下限为 1，故「按天数」永远删不掉当天记录，彻底清空走 purge_all。
const purgeVisible = ref(false)
const purging = ref(false)
const purgingAll = ref(false)

function openPurge(): void {
  if (!auth.isSuperAdmin) {
    ElMessage.warning('仅超级管理员可清理')
    return
  }
  purgeVisible.value = true
}

/** 清理成功后统一收尾：回到第一页并刷新列表与种类分布 */
async function afterPurge(): Promise<void> {
  purgeVisible.value = false
  page.value = 1
  await Promise.all([fetchLogs(), fetchPurposes()])
}

async function handlePurge(keepDays: number): Promise<void> {
  purging.value = true
  try {
    const res = await adminApi.purgeMailLogs(keepDays)
    if (res.ok) {
      // 仅当明确返回 deleted=0 时才提示「未删除」：默认保留 90 天，
      // 记录都在保留期内时结果恒为 0 条，用 success 会让用户误以为按钮失效
      const deleted = Number(res.deleted)
      if (Number.isFinite(deleted) && deleted === 0) {
        ElMessage.info(`没有早于 ${keepDays} 天的邮件记录，未删除任何数据`)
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

async function handlePurgeAll(): Promise<void> {
  purgingAll.value = true
  try {
    const res = await adminApi.purgeAllMailLogs()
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

  /* 修复：原实现只给按钮设了高度，输入框/下拉/日期仍是 Element 默认 32px，
     导致同一行控件高低不齐、触控区偏小；这里统一到 40px（480 档再抬到 44px） */
  .toolbar :deep(.el-input),
  .toolbar :deep(.el-select),
  .toolbar :deep(.el-date-editor) {
    --el-component-size: 40px;
    --el-input-height: 40px;
  }

  .toolbar :deep(.el-input__wrapper),
  .toolbar :deep(.el-select__wrapper) {
    min-height: 40px;
  }

  /* 修复：移动卡片操作按钮全局为 40px、480 档为 38px，均低于 44px 触控标准。
     本页「重发」是主操作，统一抬到 44px（768 档规则同样命中 ≤480，故不重复声明） */
  .mob-action {
    min-height: 44px;
  }

  /* 修复：模板用了 .mob-actions--2 网格但只渲染一个「重发」按钮，
     默认只占半宽偏左；单按钮时让其占满整行，更易点 */
  .mob-actions--2 .mob-action:only-child {
    grid-column: 1 / -1;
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

/* ===== 更窄屏精细档（≤480px，手机竖屏） =====
   全局 admin-mobile.css 已提供移动卡片骨架（.mob-card/.mob-head/.mob-avatar/
   .mob-main/.mob-name/.mob-sub/.mob-tags/.mob-fields/.mob-field/.mob-actions/
   .mob-action/.mob-empty）及其 480 档压缩，这里不重复声明，
   只补本页特有的差异：统计卡三列取舍、工具条触控高度、日期区间防溢出、
   分页居中、长邮箱与字段两列的收口。 */
@media (max-width: 480px) {
  /* ---------- 竖向节奏：再收一档 ---------- */
  .page-title {
    font-size: 1.15rem;
    margin-bottom: 12px;
  }

  /* ---------- 统计卡片 ----------
     本页共 5 张卡：保持 3 列会排成 3+2（末行两卡并排，视觉更整）；
     若改成 2 列则变成 2+2+1，第 5 张会孤悬一行，反而难看。
     故不改列数，只压缩内边距、图标与字号：320px 屏下每卡约 102px，
     仍能容纳「发送失败」这类 4 字标签，故保持 3 列是更优解。 */
  .stat-cards {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
    margin-bottom: 12px;
  }

  .stat-card {
    padding: 10px 2px 8px;
    border-radius: 8px;
  }

  .stat-icon {
    margin-bottom: 2px;
  }

  /* el-icon 的 size 走内联 font-size，直接约束 svg 尺寸来缩小图标 */
  .stat-icon :deep(svg) {
    width: 22px;
    height: 22px;
  }

  .stat-num {
    font-size: 1.05rem;
  }

  .stat-label {
    font-size: 0.68rem;
    margin-top: 2px;
  }

  /* ---------- 工具条：控件整行 + 44px 触控高度 ---------- */
  .toolbar-card {
    margin-bottom: 12px;
  }

  .toolbar-card :deep(.el-card__body) {
    padding: 10px;
    gap: 8px;
  }

  /* 关键词输入 / 下拉 / 日期区间统一到 44px 可点高度 */
  .toolbar :deep(.el-input),
  .toolbar :deep(.el-select),
  .toolbar :deep(.el-date-editor) {
    --el-component-size: 44px;
    --el-input-height: 44px;
  }

  .toolbar :deep(.el-input__wrapper),
  .toolbar :deep(.el-select__wrapper) {
    min-height: 44px;
  }

  /* 搜索 / 重置：等宽并排（覆盖全局「整行堆叠」），高度对齐触控标准 */
  .toolbar-card .toolbar :deep(.el-button) {
    flex: 1 1 0;
    width: auto;
    min-width: 0;
    min-height: 44px;
    height: 44px;
    margin-left: 0;
    font-size: 15px;
  }

  /* 日期区间在 360px 屏易横向溢出：允许内部输入收缩并压缩分隔符 */
  .date-range {
    min-width: 0;
  }

  .date-range :deep(.el-range-input) {
    min-width: 0;
    font-size: 13px;
  }

  .date-range :deep(.el-range-separator) {
    padding: 0 4px;
  }

  /* ---------- 表格头（含导出按钮）：窄屏可换行不溢出 ---------- */
  .table-head {
    gap: 8px;
    margin-bottom: 10px;
  }

  .total-info {
    font-size: 12.5px;
  }

  .table-head :deep(.el-button) {
    flex: none;
    height: 40px;
  }

  /* 「清理日志」+「导出 CSV」并排时在 320px 会溢出，
     让按钮组独占整行并各占半宽，顺带把触控目标抬够 */
  .table-head-actions {
    flex: 1 1 100%;
  }

  .table-head-actions :deep(.el-button) {
    flex: 1 1 0;
    margin-left: 0;
    min-height: 40px;
  }

  /* ---------- 分页：居中且不溢出 ---------- */
  .pagination-row {
    justify-content: center;
    margin-top: 10px;
  }

  .pagination-row :deep(.el-pagination) {
    max-width: 100%;
    flex-wrap: wrap;
    justify-content: center;
    row-gap: 6px;
    column-gap: 2px;
  }

  /* 窄屏压缩「共 N 条」文案字号，避免与页码挤在一行 */
  .pagination-row :deep(.el-pagination__total) {
    margin-right: 4px;
    font-size: 12px;
  }

  /* ---------- 移动卡片：本页差异 ---------- */
  /* 长邮箱必须不撑破卡片：显式单行 + 省略号，并加断词兜底 */
  .mob-name--single {
    display: block;
    max-width: 100%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    word-break: break-all;
    overflow-wrap: anywhere;
  }

  .mob-click-result {
    font-size: 11px;
    line-height: 1.4;
  }

  /* 字段两列：label 由全局 54px 再收到 48px，给值列（时间/失败原因）更多空间 */
  .mob-fields {
    gap: 5px;
  }

  .mob-field {
    gap: 6px;
  }

  .mob-field label {
    width: 48px;
  }

  /* 操作区：本页按钮已抬到 44px，间距再放大一点 */
  .mob-actions {
    margin-top: 8px;
    padding-top: 8px;
    gap: 8px;
  }

  .mob-action {
    font-size: 13px;
  }
}
</style>
