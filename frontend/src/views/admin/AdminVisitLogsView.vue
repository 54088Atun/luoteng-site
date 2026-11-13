<template>
  <div class="admin-visit-logs">
    <h1 class="page-title">访问日志管理</h1>

    <!-- 表未迁移提示：功能依赖 visit_logs 表，未迁移时给出可执行的下一步 -->
    <el-alert
      v-if="migrated === false"
      type="warning"
      show-icon
      :closable="false"
      class="migrate-alert"
      title="访问日志表尚未迁移，当前无数据"
    >
      <template #default>
        请在站点根目录执行 <code>php scripts/visit_logs_migrate.php --yes</code> 完成建表，
        之后前台的访问（含未登录陌生人）会自动记录到此处。
      </template>
    </el-alert>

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
          placeholder="搜索页面名称、路径或 IP..."
          clearable
          class="kw-input"
          @keyup.enter="handleSearch"
          @clear="handleSearch"
        />
        <el-select
          v-model="filters.visitorType"
          placeholder="访客类型"
          clearable
          class="type-select"
          @change="handleSearch"
        >
          <el-option label="登录用户" value="user" />
          <el-option label="陌生人" value="guest" />
        </el-select>
        <el-select
          v-model="filters.pageUrl"
          placeholder="访问页面"
          clearable
          filterable
          class="page-select"
          @change="handleSearch"
        >
          <el-option
            v-for="p in pageOptions"
            :key="p.page_url"
            :label="`${p.page_name}（${p.cnt}）`"
            :value="p.page_url"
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
    </el-card>

    <!-- 表格 + 移动端卡片 -->
    <el-card class="table-card" shadow="never">
      <div class="table-head">
        <span class="total-info">共 {{ total }} 条记录</span>
        <el-tag v-if="auth.isObserver" type="info" effect="plain" size="small">观察者仅查看，IP 已脱敏且不可导出</el-tag>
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
        empty-text="暂无符合条件的访问记录"
      >
        <el-table-column prop="id" label="ID" width="80" />
        <el-table-column label="访客" min-width="160">
          <template #default="{ row }">
            <div class="who">
              <template v-if="row.is_guest">
                <el-tag size="small" type="info">陌生人</el-tag>
                <span v-if="row.visitor_key" class="who-key" :title="row.visitor_key">
                  标识 {{ shortKey(row.visitor_key) }}
                </span>
              </template>
              <template v-else>
                <el-tag size="small" type="success">登录用户</el-tag>
                <span class="who-name">
                  {{ row.nickname || '—' }}
                  <template v-if="row.username">@{{ row.username }}</template>
                </span>
              </template>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="ip" label="IP" width="140" />
        <el-table-column prop="device" label="设备" width="150" />
        <el-table-column label="页面" min-width="180">
          <template #default="{ row }">
            <div class="page-cell">
              <span class="page-name">{{ row.page_name || '—' }}</span>
              <span class="page-url">{{ row.page_url }}</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="referer_label" label="来源" min-width="150" show-overflow-tooltip />
        <el-table-column prop="visited_at" label="访问时间" width="170" />
      </el-table>

      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="logs.length">
          <article v-for="row in logs" :key="row.id" class="mob-card">
            <div class="mob-head">
              <div class="mob-avatar"><el-icon><View /></el-icon></div>
              <div class="mob-main">
                <p class="mob-name mob-name--single">{{ row.page_name || row.page_url || '—' }}</p>
                <p class="mob-sub">{{ row.page_url }}</p>
                <div class="mob-tags">
                  <el-tag size="small" :type="row.is_guest ? 'info' : 'success'">
                    {{ row.visitor_label }}
                  </el-tag>
                  <el-tag v-if="row.nickname || row.username" size="small" type="success">
                    {{ row.nickname || row.username }}
                  </el-tag>
                  <span class="mob-tag">{{ row.device }}</span>
                </div>
              </div>
            </div>
            <div class="mob-fields">
              <div class="mob-field"><label>IP</label><span>{{ row.ip || '—' }}</span></div>
              <div class="mob-field">
                <label>匿名标识</label>
                <span>{{ row.is_guest && row.visitor_key ? shortKey(row.visitor_key) : '—' }}</span>
              </div>
              <div class="mob-field"><label>来源</label><span>{{ row.referer_label }}</span></div>
              <div class="mob-field"><label>时间</label><span>{{ row.visited_at }}</span></div>
            </div>
          </article>
        </template>
        <div v-else class="mob-empty">暂无符合条件的访问记录</div>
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
      title="清理访问日志"
      entity="访问记录"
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
import { ElMessage } from 'element-plus'
import {
  View, Timer, User, UserFilled, Location, Monitor, Delete, Download
} from '@element-plus/icons-vue'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'
import LogPurgeDialog from '@/components/admin/LogPurgeDialog.vue'

/** 单条访问记录（后端 visit_logs 表投影） */
interface VisitLogRow {
  id: number
  is_guest: boolean | number
  visitor_key?: string
  nickname?: string
  username?: string
  visitor_label?: string
  ip?: string
  device?: string
  page_name?: string
  page_url?: string
  referer_label?: string
  visited_at?: string
}

/** 页面分布筛选下拉项 */
interface VisitPageOption {
  page_url: string
  page_name: string
  cnt: number
}

interface VisitFilters {
  keyword: string
  visitorType: string
  pageUrl: string
  /** 空数组或 [开始日期, 结束日期] */
  dateRange: string[]
}

interface VisitSummary {
  total: number
  user_visits: number
  guest_visits: number
  unique_ip: number
  unique_visitor: number
  today: number
}

const adminApi = useAdminApi()
const auth = useAuthStore()

const logs = ref<VisitLogRow[]>([])
const total = ref(0)
const page = ref(1)
const pages = ref(1)
const perPage = ref(30)
const loading = ref(false)
const migrated = ref<boolean | null>(null) // null=未知 true=已迁移 false=未迁移

const filters = reactive<VisitFilters>({
  keyword: '',
  visitorType: '',
  pageUrl: '',
  dateRange: []
})

const pageOptions = ref<VisitPageOption[]>([])

const summary = reactive<VisitSummary>({
  total: 0,
  user_visits: 0,
  guest_visits: 0,
  unique_ip: 0,
  unique_visitor: 0,
  today: 0
})

const statList = computed(() => [
  { key: 'total', label: '总访问量', icon: View, value: summary.total },
  { key: 'today', label: '今日访问', icon: Timer, value: summary.today },
  { key: 'user', label: '登录用户访问', icon: UserFilled, value: summary.user_visits },
  { key: 'guest', label: '陌生人访问', icon: User, value: summary.guest_visits },
  { key: 'ip', label: '独立 IP', icon: Location, value: summary.unique_ip },
  { key: 'visitor', label: '独立访客', icon: Monitor, value: summary.unique_visitor }
])

/** 匿名标识过长会撑破列表行宽，列表只显示前 8 位，完整值放 title / 导出中保留 */
function shortKey(key?: string): string {
  const s = String(key || '')
  return s.length > 8 ? s.slice(0, 8) + '…' : s
}

function buildQuery(p: number = 1): Record<string, string | number> {
  const params: Record<string, string | number> = { page: p, per_page: perPage.value, stats: 1 }
  if (filters.keyword.trim()) params.keyword = filters.keyword.trim()
  if (filters.visitorType) params.visitor_type = filters.visitorType
  if (filters.pageUrl) params.page_url = filters.pageUrl
  if (filters.dateRange && filters.dateRange.length === 2) {
    params.date_from = filters.dateRange[0]
    params.date_to = filters.dateRange[1]
  }
  return params
}

async function fetchLogs(): Promise<void> {
  loading.value = true
  try {
    const res = await adminApi.getVisitLogs(buildQuery(page.value))
    if (res.ok) {
      logs.value = res.logs || []
      total.value = res.total || 0
      page.value = res.page || 1
      pages.value = res.pages || 1
      if (res.per_page) perPage.value = res.per_page
      if (res.summary) Object.assign(summary, res.summary)
      if (res.migrated === false) migrated.value = false
      else migrated.value = true
    } else {
      ElMessage.error(res.msg || '获取访问日志失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '获取访问日志失败')
  } finally {
    loading.value = false
  }
}

/** 页面分布供筛选下拉；失败静默 —— 下拉无选项不影响主列表 */
async function fetchPages(): Promise<void> {
  try {
    const res = await adminApi.getVisitLogs({ list_pages: 1 })
    if (res.ok && Array.isArray(res.pages_dist)) {
      pageOptions.value = res.pages_dist
    }
  } catch {
    // ignore
  }
}

function handleSearch() {
  page.value = 1
  fetchLogs()
}

function handleReset() {
  filters.keyword = ''
  filters.visitorType = ''
  filters.pageUrl = ''
  filters.dateRange = []
  page.value = 1
  fetchLogs()
}

function handlePageChange(p: number): void {
  page.value = p
  fetchLogs()
}

function handleExport(): void {
  if (auth.isObserver) {
    ElMessage.warning('观察者仅可查看，不可导出')
    return
  }
  // 导出携带当前筛选条件，但排除 page/per_page
  const params: Record<string, string> = {}
  if (filters.keyword.trim()) params.keyword = filters.keyword.trim()
  if (filters.visitorType) params.visitor_type = filters.visitorType
  if (filters.pageUrl) params.page_url = filters.pageUrl
  if (filters.dateRange && filters.dateRange.length === 2) {
    params.date_from = filters.dateRange[0]
    params.date_to = filters.dateRange[1]
  }
  window.open(adminApi.visitLogsExportUrl(params), '_blank')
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

/** 清理成功后统一收尾：回到第一页并刷新列表与页面分布 */
async function afterPurge(): Promise<void> {
  purgeVisible.value = false
  page.value = 1
  await Promise.all([fetchLogs(), fetchPages()])
}

async function handlePurge(keepDays: number): Promise<void> {
  purging.value = true
  try {
    const res = await adminApi.purgeVisitLogs(keepDays)
    if (res.ok) {
      // 仅当明确返回 deleted=0 时才提示「未删除」：默认保留 90 天，
      // 记录都在保留期内时结果恒为 0 条，用 success 会让用户误以为按钮失效
      const deleted = Number(res.deleted)
      if (Number.isFinite(deleted) && deleted === 0) {
        ElMessage.info(`没有早于 ${keepDays} 天的访问记录，未删除任何数据`)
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
    const res = await adminApi.purgeAllVisitLogs()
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
  fetchLogs()
  fetchPages()
})
</script>

<style scoped>
.admin-visit-logs {
  padding: 0;
}

.migrate-alert {
  margin-bottom: 16px;
}

.migrate-alert code {
  padding: 1px 6px;
  border-radius: 4px;
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  font-size: 0.85em;
}

/* ---------- 统计卡片 ---------- */
.stat-cards {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}

.stat-card {
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
  border-radius: 10px;
  padding: 16px 8px;
  text-align: center;
}

.stat-icon {
  color: var(--accent);
  margin-bottom: 6px;
}

.stat-num {
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--text);
}

.stat-label {
  font-size: 0.78rem;
  color: var(--text-dim);
  margin-top: 4px;
}

/* ---------- 工具条 ---------- */
.toolbar-card {
  margin-bottom: 16px;
}

.toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.kw-input {
  width: 260px;
}

.type-select,
.page-select {
  width: 160px;
}

.date-range {
  width: 260px;
}

/* ---------- 表格 ---------- */
.table-card {
  margin-bottom: 16px;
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
  font-size: 0.85rem;
  color: var(--text-dim);
}

.who {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.who-key {
  font-size: 0.75rem;
  color: var(--text-dim);
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}

.who-name {
  font-size: 0.85rem;
  color: var(--text);
}

.page-cell {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.page-name {
  color: var(--text);
  font-size: 0.85rem;
}

.page-url {
  color: var(--text-dim);
  font-size: 0.72rem;
  word-break: break-all;
}

.pagination-row {
  display: flex;
  justify-content: flex-end;
  margin-top: 14px;
}

/* ===== 移动端（≤768px）=====
   表格由全局 admin-mobile.css 的 .desk-table 隐藏，改由 .mob-cards 呈现。 */
@media (max-width: 768px) {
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

  .kw-input,
  .type-select,
  .page-select,
  .date-range {
    width: 100% !important;
  }

  .toolbar :deep(.el-button) {
    flex: 1 1 auto;
    height: 40px;
    margin-left: 0;
  }

  /* 修复：输入/下拉/日期默认 32px，与 40px 的按钮同排会高低不齐、触控区偏小 */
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

/* ===== 更窄屏精细档（≤480px，主流手机竖屏） ===== */
@media (max-width: 480px) {
  .stat-cards {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
  }

  .stat-num {
    font-size: 1.1rem;
  }

  .stat-label {
    font-size: 0.66rem;
  }

  /* 导出/清理并排时各占半宽，触控目标更稳 */
  .table-head-actions {
    flex: 1 1 100%;
  }

  .table-head-actions :deep(.el-button) {
    flex: 1 1 0;
    margin-left: 0;
    min-height: 40px;
  }
}

/* ===== 极窄屏（≤360px）=====
   3 列时「陌生人访问」等 5 字标签会被压到折行，改 2 列换取可读性 */
@media (max-width: 360px) {
  .stat-cards {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
