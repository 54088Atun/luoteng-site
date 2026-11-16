<template>
  <div v-loading="loading" class="admin-ingest">
    <div class="page-title-row">
      <h1 class="page-title">采集任务</h1>
      <span class="page-sub">
        排队 {{ counts.queued }} · 运行中 {{ counts.running }} · 完成 {{ counts.done }} · 失败 {{ counts.failed }} · 已停止 {{ counts.stopped }}
      </span>
    </div>

    <div class="toolbar">
      <el-select v-model="status" placeholder="状态" class="filter-select" clearable @change="reload">
        <el-option label="全部状态" value="" />
        <el-option label="排队中" value="queued" />
        <el-option label="运行中" value="running" />
        <el-option label="完成" value="done" />
        <el-option label="失败" value="failed" />
        <el-option label="已停止" value="stopped" />
      </el-select>
      <el-select v-model="sourceId" placeholder="采集源" class="filter-select-wide" clearable @change="reload">
        <el-option label="全部来源" :value="0" />
        <el-option v-for="s in sources" :key="s.id" :label="s.name" :value="s.id" />
      </el-select>
      <el-button @click="reload">刷新</el-button>
      <el-button v-if="!auth.isObserver" type="primary" @click="openEnqueue">新建任务</el-button>
    </div>

    <el-empty v-if="!list.length" description="暂无采集任务" />

    <template v-else>
      <el-table :data="list" stripe style="width: 100%" class="desk-table">
        <el-table-column prop="id" label="ID" width="80" />
        <el-table-column label="采集源" min-width="150">
          <template #default="{ row }">{{ row.source_name || row.source_code || '—' }}</template>
        </el-table-column>
        <el-table-column label="模式" width="100">
          <template #default="{ row }">{{ modeLabel(row.mode) }}</template>
        </el-table-column>
        <el-table-column label="进度（目标 / 抓取 / 接收 / 拦截 / 失败）" min-width="230">
          <template #default="{ row }">
            {{ row.target_limit }} / {{ row.fetched }} / {{ row.accepted }} / {{ row.blocked }} / {{ row.failed }}
          </template>
        </el-table-column>
        <el-table-column label="状态" width="100">
          <template #default="{ row }">
            <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="时间" width="190">
          <template #default="{ row }">
            <p class="cell-sub">开始 {{ row.started_at || '—' }}</p>
            <p class="cell-sub">结束 {{ row.ended_at || '—' }}</p>
          </template>
        </el-table-column>
        <el-table-column label="备注" min-width="130">
          <template #default="{ row }">
            <span v-if="row.note" class="cell-sub">{{ row.note }}</span>
            <span v-else class="text-muted text-xs">—</span>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="150">
          <template #default="{ row }">
            <el-button size="small" @click="openLogs(row)">日志</el-button>
            <el-button
              v-if="!auth.isObserver && row.status === 'queued'"
              type="danger"
              size="small"
              :loading="busyId === row.id"
              @click="cancel(row)"
            >取消</el-button>
          </template>
        </el-table-column>
      </el-table>

      <div class="pager">
        <el-button :disabled="page <= 1" @click="go(page - 1)">上一页</el-button>
        <span class="cell-sub">{{ page }} / {{ totalPages }}</span>
        <el-button :disabled="page >= totalPages" @click="go(page + 1)">下一页</el-button>
      </div>
    </template>

    <!-- 新建任务 -->
    <el-dialog v-model="enqueueOpen" title="新建采集任务" width="420px">
      <el-form label-width="88px">
        <el-form-item label="采集源">
          <el-select v-model="form.source_id" placeholder="选择已启用的源" style="width: 100%">
            <el-option
              v-for="s in enabledSources"
              :key="s.id"
              :label="`${s.name}（${s.code}）`"
              :value="s.id"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="任务模式">
          <el-select v-model="form.mode" style="width: 100%">
            <el-option label="种子（seed）" value="seed" />
            <el-option label="增量（incremental）" value="incremental" />
            <el-option label="详情（detail）" value="detail" />
            <el-option label="全量（full）" value="full" />
          </el-select>
        </el-form-item>
        <el-form-item label="目标条数">
          <el-input-number v-model="form.target_limit" :min="1" :max="500" />
        </el-form-item>
      </el-form>
      <p class="cell-sub">任务只写入队列，需由服务器执行 crawler/run.php --queued 消费。</p>
      <template #footer>
        <el-button @click="enqueueOpen = false">取消</el-button>
        <el-button type="primary" :loading="submitting" @click="submitEnqueue">入队</el-button>
      </template>
    </el-dialog>

    <!-- 日志抽屉 -->
    <el-drawer v-model="logsOpen" :title="`任务 #${logsJobId} 日志`" size="520px">
      <el-empty v-if="!logs.length" description="该任务暂无日志" />
      <div v-else class="log-list">
        <div v-for="log in logs" :key="log.id" class="log-row">
          <span class="log-time">{{ log.created_at }}</span>
          <el-tag :type="log.level === 'error' ? 'danger' : log.level === 'warn' ? 'warning' : 'info'" size="small">
            {{ log.level }}
          </el-tag>
          <span class="log-code">{{ log.code || '-' }}</span>
          <span class="log-msg">{{ log.message }}</span>
        </div>
      </div>
    </el-drawer>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

interface SourceOption {
  id: number
  code: string
  name: string
  enabled: boolean
}

interface JobRow {
  id: number
  source_id: number
  source_code?: string | null
  source_name?: string | null
  mode: string
  target_limit: number
  fetched: number
  accepted: number
  blocked: number
  failed: number
  status: string
  started_at?: string | null
  ended_at?: string | null
  note?: string | null
  created_at: string
}

interface IngestLog {
  id: number
  level: string
  code?: string | null
  message: string
  created_at: string
}

interface Counts {
  queued: number
  running: number
  done: number
  failed: number
  stopped: number
}

const MODE_LABELS: Record<string, string> = {
  seed: '种子',
  detail: '详情',
  incremental: '增量',
  full: '全量'
}
const STATUS_LABELS: Record<string, string> = {
  queued: '排队中',
  running: '运行中',
  done: '完成',
  failed: '失败',
  stopped: '已停止'
}

const auth = useAuthStore()
const { getIngestJobs, getIngestLogs, getSources, enqueueIngest, cancelIngestJob } = useAdminApi()

const loading = ref(false)
const list = ref<JobRow[]>([])
const sources = ref<SourceOption[]>([])
const counts = ref<Counts>({ queued: 0, running: 0, done: 0, failed: 0, stopped: 0 })
const status = ref('')
const sourceId = ref(0)
const page = ref(1)
const totalPages = ref(1)
const busyId = ref(0)

const enqueueOpen = ref(false)
const submitting = ref(false)
const form = ref({ source_id: 0, mode: 'seed', target_limit: 50 })

const logsOpen = ref(false)
const logsJobId = ref(0)
const logs = ref<IngestLog[]>([])

const enabledSources = computed<SourceOption[]>(() => sources.value.filter((s) => s.enabled))

function modeLabel(mode: string): string {
  return MODE_LABELS[mode] || mode
}
function statusLabel(s: string): string {
  return STATUS_LABELS[s] || s
}
function statusType(s: string): 'success' | 'warning' | 'danger' | 'info' {
  if (s === 'done') return 'success'
  if (s === 'running' || s === 'queued') return 'warning'
  if (s === 'failed') return 'danger'
  return 'info'
}

async function loadSources(): Promise<void> {
  try {
    const res = await getSources()
    if (res?.ok) sources.value = (res.items || []) as SourceOption[]
  } catch {
    // 源列表失败不影响任务列表，仅下拉为空
  }
}

async function loadList(): Promise<void> {
  loading.value = true
  try {
    const res = await getIngestJobs({
      status: status.value,
      source_id: sourceId.value || '',
      page: page.value
    })
    if (res?.ok) {
      list.value = (res.items || []) as JobRow[]
      counts.value = (res.counts || counts.value) as Counts
      totalPages.value = Number(res.totalPages) || 1
    } else {
      ElMessage.error(res?.msg || '获取采集任务失败')
    }
  } catch {
    ElMessage.error('获取采集任务失败，请稍后重试')
  } finally {
    loading.value = false
  }
}

function reload(): void {
  page.value = 1
  void loadList()
}

function go(p: number): void {
  if (p < 1 || p > totalPages.value) return
  page.value = p
  void loadList()
}

function openEnqueue(): void {
  form.value = { source_id: 0, mode: 'seed', target_limit: 50 }
  enqueueOpen.value = true
}

async function submitEnqueue(): Promise<void> {
  if (!form.value.source_id) {
    ElMessage.warning('请选择采集源')
    return
  }
  submitting.value = true
  try {
    const res = await enqueueIngest(form.value)
    if (res?.ok) {
      ElMessage.success(res.msg || '任务已入队')
      enqueueOpen.value = false
      reload()
    } else {
      ElMessage.error(res?.msg || '入队失败')
    }
  } catch {
    ElMessage.error('入队失败，请稍后重试')
  } finally {
    submitting.value = false
  }
}

async function cancel(row: JobRow): Promise<void> {
  try {
    await ElMessageBox.confirm(`确认取消任务 #${row.id}？`, '取消排队任务', { type: 'warning' })
  } catch {
    return
  }
  busyId.value = row.id
  try {
    const res = await cancelIngestJob(row.id)
    if (res?.ok) {
      ElMessage.success(res.msg || '已取消')
      void loadList()
    } else {
      ElMessage.error(res?.msg || '取消失败')
    }
  } catch {
    ElMessage.error('取消失败，请稍后重试')
  } finally {
    busyId.value = 0
  }
}

async function openLogs(row: JobRow): Promise<void> {
  logsJobId.value = row.id
  logs.value = []
  logsOpen.value = true
  try {
    const res = await getIngestLogs(row.id)
    if (res?.ok) logs.value = (res.items || []) as IngestLog[]
  } catch {
    ElMessage.error('获取日志失败')
  }
}

onMounted(() => {
  void loadSources()
  void loadList()
})
</script>

<style scoped>
.admin-ingest {
  padding-bottom: 24px;
}
.toolbar {
  display: flex;
  gap: 12px;
  margin: 16px 0;
  flex-wrap: wrap;
}
.filter-select {
  width: 150px;
}
.filter-select-wide {
  width: 200px;
}
.cell-sub {
  margin: 0;
  font-size: 0.78rem;
  color: var(--text-dim);
}
.pager {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
  margin-top: 20px;
}
.log-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.log-row {
  display: grid;
  grid-template-columns: 150px 60px 110px 1fr;
  gap: 8px;
  align-items: start;
  font-size: 0.82rem;
}
.log-time {
  color: var(--text-dim);
}
.log-code {
  color: var(--text-dim);
  word-break: break-all;
}
.log-msg {
  word-break: break-word;
}
</style>
