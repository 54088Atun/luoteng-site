<template>
  <div class="admin-complaints">
    <h1 class="page-title">投诉工单</h1>
    <p class="page-sub">
      侵权 / 隐私 / 许可投诉统一入口，承诺 48 小时内首次响应。下架会记录下架前状态，恢复时按原状态回滚；所有处置写入操作日志。
    </p>

    <div class="kpis">
      <div class="kpi"><span>待受理</span><b>{{ summary.pending }}</b><small>件</small></div>
      <div class="kpi"><span>处理中</span><b>{{ summary.processing }}</b><small>件</small></div>
      <div class="kpi kpi--danger"><span>已超时未响应</span><b>{{ summary.overdue }}</b><small>件</small></div>
      <div class="kpi"><span>近 30 天已处置</span><b>{{ summary.resolved_30d }}</b><small>件</small></div>
    </div>

    <div class="card">
      <div class="toolbar">
        <el-select v-model="filters.status" placeholder="全部状态" clearable style="width: 140px" @change="load(1)">
          <el-option label="待受理" value="pending" />
          <el-option label="处理中" value="processing" />
          <el-option label="已超时" value="overdue" />
          <el-option label="已处置" value="resolved" />
          <el-option label="已驳回" value="rejected" />
        </el-select>
        <el-select v-model="filters.type" placeholder="全部类型" clearable style="width: 150px" @change="load(1)">
          <el-option label="版权/著作权" value="copyright" />
          <el-option label="隐私/肖像" value="privacy" />
          <el-option label="许可标注有误" value="license" />
          <el-option label="其他" value="other" />
        </el-select>
        <el-input v-model="filters.q" placeholder="编号 / 联系方式 / 素材标题" clearable style="width: 240px" @keyup.enter="load(1)" />
        <el-button @click="load(1)">查询</el-button>
      </div>

      <el-table v-loading="loading" :data="rows" stripe style="width: 100%">
        <el-table-column label="编号" width="150" prop="complaint_no" />
        <el-table-column label="类型" width="110">
          <template #default="{ row }">{{ row.claim_label }}</template>
        </el-table-column>
        <el-table-column label="素材" min-width="170">
          <template #default="{ row }">
            <router-link v-if="row.asset_id" :to="`/assets/${row.asset_id}`" target="_blank">
              {{ row.asset_title || '#' + row.asset_id }}
            </router-link>
            <span v-else class="sub">未指定素材</span>
          </template>
        </el-table-column>
        <el-table-column label="联系方式" width="180" prop="contact" />
        <el-table-column label="状态" width="100">
          <template #default="{ row }">
            <el-tag size="small" :type="statusTag(row.status)">{{ row.status_label }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="SLA" width="130">
          <template #default="{ row }">
            <el-tag v-if="row.sla_overdue" size="small" type="danger">已超时</el-tag>
            <span v-else-if="row.first_response_at" class="sub">已响应</span>
            <span v-else class="sub">剩 {{ Math.max(1, Math.round(row.sla_hours_left)) }} 小时</span>
          </template>
        </el-table-column>
        <el-table-column label="提交时间" width="165" prop="created_at" />
        <el-table-column label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <el-button link type="primary" size="small" @click="openHandle(row)">处置</el-button>
          </template>
        </el-table-column>
      </el-table>
      <div class="pager">
        <el-pagination
          v-model:current-page="page"
          :page-size="20"
          :total="total"
          layout="prev, pager, next, total"
          @current-change="load"
        />
      </div>
      <p v-if="!loading && !rows.length" class="empty">还没有投诉工单</p>
    </div>

    <el-dialog v-model="dialogVisible" title="处置投诉" width="600px" :close-on-click-modal="false">
      <template v-if="current">
        <dl class="detail">
          <div><dt>编号</dt><dd>{{ current.complaint_no }}</dd></div>
          <div><dt>类型</dt><dd>{{ current.claim_label }}</dd></div>
          <div><dt>素材</dt><dd>{{ current.asset_title || (current.asset_id ? '#' + current.asset_id : '未指定') }}</dd></div>
          <div><dt>联系方式</dt><dd>{{ current.contact }}</dd></div>
          <div><dt>提交时间</dt><dd>{{ current.created_at }}</dd></div>
          <div><dt>SLA 截止</dt><dd>{{ current.sla_due_at }}</dd></div>
        </dl>
        <p class="content">{{ current.content }}</p>
        <p v-if="current.evidence_url" class="evidence">
          证据：<a :href="current.evidence_url" target="_blank" rel="noopener noreferrer">{{ current.evidence_url }}</a>
        </p>
        <p v-if="current.resolution_note" class="sub">上次处置：{{ current.resolution_note }}</p>

        <el-form label-width="90px" style="margin-top: 14px">
          <el-form-item label="处理结果">
            <el-select v-model="form.status" style="width: 100%">
              <el-option label="处理中" value="processing" />
              <el-option label="已处置" value="resolved" />
              <el-option label="驳回" value="rejected" />
            </el-select>
          </el-form-item>
          <el-form-item label="素材动作">
            <el-select v-model="form.disposition" style="width: 100%">
              <el-option label="不操作" value="none" />
              <el-option label="下架素材" value="takedown" />
              <el-option label="恢复上架" value="restored" />
            </el-select>
          </el-form-item>
          <el-form-item label="处置说明">
            <el-input
              v-model="form.note"
              type="textarea"
              :rows="3"
              maxlength="500"
              show-word-limit
              placeholder="结案必填：核实情况与处理依据"
            />
          </el-form-item>
        </el-form>
      </template>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submitHandle">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { useAdminComplaintApi } from '@/api/complaints'
import type { AdminComplaintRow, ComplaintSummary } from '@/api/complaints'

const api = useAdminComplaintApi()

const summary = reactive<ComplaintSummary>({ pending: 0, processing: 0, overdue: 0, resolved_30d: 0 })
const rows = ref<AdminComplaintRow[]>([])
const loading = ref(false)
const page = ref(1)
const total = ref(0)
const filters = reactive({ status: '', type: '', q: '' })

const dialogVisible = ref(false)
const saving = ref(false)
const current = ref<AdminComplaintRow | null>(null)
const form = reactive({
  status: 'processing' as 'processing' | 'resolved' | 'rejected',
  disposition: 'none' as 'none' | 'takedown' | 'restored',
  note: ''
})

function unwrap<T>(res: unknown): T | null {
  const rec = res as { success?: boolean; data?: Record<string, unknown> } | null
  if (!rec) return null
  if (rec.data && typeof rec.data === 'object') return rec.data as T
  return rec as T
}

function statusTag(s: string): 'warning' | 'primary' | 'success' | 'info' {
  if (s === 'pending') return 'warning'
  if (s === 'processing') return 'primary'
  if (s === 'resolved') return 'success'
  return 'info'
}

async function loadSummary(): Promise<void> {
  try {
    const res = await api.getSummary()
    const data = unwrap<{ summary: ComplaintSummary }>(res)
    if (data?.summary) Object.assign(summary, data.summary)
  } catch (e) {
    console.error('[AdminComplaints] 统计加载失败', e)
  }
}

async function load(p = 1): Promise<void> {
  loading.value = true
  page.value = p
  try {
    const res = await api.getList({
      status: filters.status,
      type: filters.type,
      q: filters.q,
      page: p
    })
    const data = unwrap<{ complaints: AdminComplaintRow[]; total: number }>(res)
    rows.value = data && Array.isArray(data.complaints) ? data.complaints : []
    total.value = data && typeof data.total === 'number' ? data.total : rows.value.length
  } catch (e) {
    console.error('[AdminComplaints] 列表加载失败', e)
    ElMessage.error('工单列表加载失败')
  } finally {
    loading.value = false
  }
}

function openHandle(row: AdminComplaintRow): void {
  current.value = row
  form.status = row.status === 'pending' ? 'processing' : (row.status as 'processing' | 'resolved' | 'rejected')
  form.disposition = 'none'
  form.note = row.resolution_note || ''
  dialogVisible.value = true
}

async function submitHandle(): Promise<void> {
  if (!current.value) return
  if (form.status !== 'processing' && form.note.trim().length < 4) {
    ElMessage.warning('结案请填写至少 4 个字的处置说明')
    return
  }

  saving.value = true
  try {
    const res = await api.handle({
      id: current.value.id,
      status: form.status,
      disposition: form.disposition,
      note: form.note.trim()
    })
    const rec = res as { success?: boolean; message?: string }
    if (rec.success) {
      ElMessage.success(rec.message || '已更新')
      dialogVisible.value = false
      await Promise.all([loadSummary(), load(page.value)])
    } else {
      ElMessage.error(rec.message || '保存失败')
    }
  } catch (e) {
    console.error('[AdminComplaints] 处置失败', e)
    ElMessage.error('保存失败')
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadSummary()
  load(1)
})
</script>

<style scoped>
.admin-complaints {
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
.kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}
.kpi {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 14px 16px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface);
}
.kpi--danger b {
  color: #d9534f;
}
.kpi span {
  color: var(--text-dim);
  font-size: 12px;
}
.kpi b {
  font-size: 22px;
}
.kpi small {
  color: var(--text-dim);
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
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}
.sub {
  display: block;
  margin-top: 2px;
  color: var(--text-dim);
  font-size: 12px;
}
.pager {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}
.empty {
  margin: 16px 0 0;
  color: var(--text-dim);
  font-size: 13px;
  text-align: center;
}
.detail {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 8px 16px;
  margin: 0 0 12px;
}
.detail div {
  display: flex;
  gap: 8px;
  font-size: 13px;
}
.detail dt {
  color: var(--text-dim);
  min-width: 64px;
}
.detail dd {
  margin: 0;
}
.content {
  margin: 0 0 10px;
  padding: 12px;
  border-radius: 8px;
  background: var(--bg);
  white-space: pre-wrap;
  font-size: 13px;
  line-height: 1.7;
}
.evidence {
  margin: 0 0 8px;
  font-size: 13px;
  word-break: break-all;
}
</style>
