<script setup lang="ts">
/**
 * 后台「筒长」Agent 与控制台（W8）
 *
 * 左侧：与筒长对话（SSE：plan / observation / ui / delta / done）。
 * 右侧：Agent 控制台的实时指标（近 N 天成功率、平均步数、单轮成本、Top 工具、最近运行）。
 *
 * 安全边界：所有工具只读；写操作（采集 / 批量打标）不在本页提供。
 * 观察者可进入本页查看控制台，但「筒长对话」按钮会被后端 403 拒绝。
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { streamAdminAgent } from '@/composables/useAi'
import type { Cancellable, StreamResult } from '@/composables/useAi'
import AdminAgentBlocks from '@/components/admin/AdminAgentBlocks.vue'
import { ADMIN_AGENT_UI_BLOCK_TYPES } from '@/types/ai'
import type {
  AdminAgentUiBlock,
  AgentConsoleRun,
  AgentConsoleRunDetail,
  AgentConsoleSummary,
  AgentObservation,
  AgentPlanStep
} from '@/types/ai'

interface AdminMessage {
  id: number
  role: 'user' | 'assistant'
  text: string
  streaming: boolean
  stopped: boolean
  plan: AgentPlanStep[]
  observations: AgentObservation[]
  blocks: AdminAgentUiBlock[]
  error: string
  cost: number
  steps: number
}

const QUICK_ASKS = [
  '看看近 7 天素材库概况',
  '列出许可或来源缺失的素材，最多 20 条',
  '生成本周运营周报',
  '最近待复核的素材有哪些'
]

const api = useAdminApi()

const days = ref(7)
const summary = ref<AgentConsoleSummary | null>(null)
const loadingSummary = ref(false)

const detailVisible = ref(false)
const detailLoading = ref(false)
const detail = ref<AgentConsoleRunDetail | null>(null)

const messages = ref<AdminMessage[]>([])
const draft = ref('')
const busy = ref(false)
const bodyRef = ref<HTMLElement | null>(null)

let seq = 0
let cancelRun: Cancellable<StreamResult> | null = null

const kpis = computed(() => {
  const t = summary.value?.totals
  if (!t) return []
  const todayRuns = summary.value?.today?.runs ?? 0
  return [
    { label: '今日运行', value: String(todayRuns), hint: '包含前后台' },
    { label: `${days.value} 日成功率`, value: t.success_rate.toFixed(1) + '%', hint: `${t.ok} / ${t.runs} 次` },
    { label: '平均步数', value: t.avg_steps.toFixed(2), hint: '目标 ≤ 2.6' },
    { label: '平均单轮成本', value: '¥' + t.avg_cost.toFixed(4), hint: '目标 ≤ ¥0.02' },
    { label: `${days.value} 日总消耗`, value: '¥' + t.total_cost.toFixed(4), hint: `${t.tool_calls} 次工具调用` },
    { label: '规划缓存命中', value: String(t.plan_cache_hits), hint: '同一目标 30 分钟内复用' }
  ]
})

/** useApi 返回 { success, data, message } 信封；这里兼容「已解包 / 未解包」两种情况 */
function unwrapData(v: unknown): unknown {
  const r = asRecord(v)
  return r.data && typeof r.data === 'object' ? r.data : v
}

async function loadSummary(): Promise<void> {
  loadingSummary.value = true
  try {
    const res = await api.getAgentConsole({ days: days.value })
    summary.value = unwrapData(res) as AgentConsoleSummary
  } catch (e) {
    console.error('[AdminAgent] 控制台加载失败', e)
    ElMessage.error('控制台数据加载失败')
  } finally {
    loadingSummary.value = false
  }
}

async function openRun(row: AgentConsoleRun): Promise<void> {
  detailVisible.value = true
  detailLoading.value = true
  detail.value = null
  try {
    const res = await api.getAgentRun(row.id)
    detail.value = unwrapData(res) as AgentConsoleRunDetail
  } catch (e) {
    console.error('[AdminAgent] 运行回放加载失败', e)
    ElMessage.error('运行回放加载失败')
  } finally {
    detailLoading.value = false
  }
}

/* ------------------------------------------------------------------ */
/* 帧数据收窄                                                          */
/* ------------------------------------------------------------------ */

function asRecord(v: unknown): Record<string, unknown> {
  return v && typeof v === 'object' ? (v as Record<string, unknown>) : {}
}

function asPlanSteps(v: unknown): AgentPlanStep[] {
  const list = Array.isArray(v) ? v : []
  const out: AgentPlanStep[] = []
  list.forEach((raw, i) => {
    const r = asRecord(raw)
    const label = typeof r.label === 'string' ? r.label : ''
    if (!label) return
    out.push({
      id: typeof r.id === 'number' ? r.id : i + 1,
      tool: typeof r.tool === 'string' ? r.tool : '',
      label
    })
  })
  return out
}

function asObservation(v: unknown): AgentObservation | null {
  const r = asRecord(v)
  const text = typeof r.summary === 'string' ? r.summary : ''
  if (!text) return null
  return {
    step_id: typeof r.step_id === 'number' ? r.step_id : 0,
    tool: typeof r.tool === 'string' ? r.tool : '',
    ok: r.ok === true,
    summary: text
  }
}

function asBlocks(v: unknown): AdminAgentUiBlock[] {
  const r = asRecord(v)
  const list = Array.isArray(v) ? v : Array.isArray(r.blocks) ? r.blocks : []
  const known = ADMIN_AGENT_UI_BLOCK_TYPES as readonly string[]
  const out: AdminAgentUiBlock[] = []
  list.forEach((raw) => {
    const b = asRecord(raw)
    const type = typeof b.type === 'string' ? b.type : ''
    if (!known.includes(type) || !Array.isArray(b.items) || b.items.length === 0) return
    out.push(raw as AdminAgentUiBlock)
  })
  return out
}

function blockKey(b: AdminAgentUiBlock): string {
  const first = b.items[0] as unknown as Record<string, unknown>
  const id = first && (typeof first.id === 'number' || typeof first.id === 'string') ? String(first.id) : ''
  return `${b.type}|${b.title || ''}|${id}`
}

function mergeBlocks(prev: AdminAgentUiBlock[], next: AdminAgentUiBlock[]): AdminAgentUiBlock[] {
  const seen = new Set(prev.map(blockKey))
  const out = [...prev]
  next.forEach((b) => {
    const key = blockKey(b)
    if (seen.has(key)) return
    seen.add(key)
    out.push(b)
  })
  return out
}

/* ------------------------------------------------------------------ */
/* 对话                                                                */
/* ------------------------------------------------------------------ */

function newReply(): AdminMessage {
  return {
    id: ++seq,
    role: 'assistant',
    text: '',
    streaming: true,
    stopped: false,
    plan: [],
    observations: [],
    blocks: [],
    error: '',
    cost: 0,
    steps: 0
  }
}

function finalize(msg: AdminMessage, patch: Partial<AdminMessage> = {}): void {
  Object.assign(msg, patch, { streaming: false })
}

async function scrollToBottom(): Promise<void> {
  await nextTick()
  const el = bodyRef.value
  if (el) el.scrollTop = el.scrollHeight
}

async function send(goal?: string): Promise<void> {
  const text = (goal ?? draft.value).trim()
  if (!text || busy.value) return
  if (text.length > 300) {
    draft.value = text.slice(0, 300)
    return
  }
  draft.value = ''

  messages.value.push({ id: ++seq, role: 'user', text, streaming: false, stopped: false, plan: [], observations: [], blocks: [], error: '', cost: 0, steps: 0 })
  const reply = newReply()
  messages.value.push(reply)
  await runAgent(text, reply)
}

async function runAgent(goal: string, reply: AdminMessage): Promise<void> {
  busy.value = true
  await scrollToBottom()

  try {
    cancelRun = streamAdminAgent(goal, {
      onPlan: (data: unknown) => {
        reply.plan = asPlanSteps(asRecord(data).steps)
        void scrollToBottom()
      },
      onObservation: (data: unknown) => {
        const obs = asObservation(data)
        if (obs) {
          reply.observations.push(obs)
          void scrollToBottom()
        }
      },
      onUi: (data: unknown) => {
        reply.blocks = mergeBlocks(reply.blocks, asBlocks(data))
        void scrollToBottom()
      },
      onDelta: (data: unknown) => {
        const t = asRecord(data).text
        if (typeof t === 'string' && t) {
          reply.text += t
          void scrollToBottom()
        }
      },
      onError: (data: unknown) => {
        const r = asRecord(data)
        const msg = typeof r.msg === 'string' ? r.msg : ''
        reply.error = msg || '这次没有顺利跑完'
        finalize(reply)
      },
      onDone: (data: unknown) => {
        const r = asRecord(data)
        if (r.ok === true) {
          reply.cost = typeof r.cost === 'number' ? r.cost : 0
          reply.steps = typeof r.steps === 'number' ? r.steps : reply.observations.length
          reply.blocks = mergeBlocks(reply.blocks, asBlocks(r.ui))
        }
        finalize(reply)
      }
    })

    const res = await cancelRun
    if (reply.streaming) {
      finalize(reply, {
        stopped: res.cancelled === true,
        error: res.ok ? '' : res.message || '回答中断了，请再试一次'
      })
    }
  } catch {
    finalize(reply, { error: '网络异常，请稍后再试' })
  } finally {
    cancelRun = null
    busy.value = false
    await scrollToBottom()
    // 运行结束后刷新控制台指标（成功率 / 成本 / 最近运行）
    void loadSummary()
  }
}

function stop(): void {
  if (cancelRun) cancelRun.cancel()
}

function onComposerKeydown(e: KeyboardEvent): void {
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
    e.preventDefault()
    void send()
  }
}

/* ------------------------------------------------------------------ */
/* 展示格式化                                                          */
/* ------------------------------------------------------------------ */

const AGENT_LABEL: Record<string, string> = { front: '小筒', admin: '筒长' }

function agentLabel(a: string): string {
  return AGENT_LABEL[a] || a
}

function statusType(s: string): 'success' | 'warning' | 'danger' | 'info' {
  if (s === 'ok') return 'success'
  if (s === 'limited') return 'warning'
  if (s === 'error') return 'danger'
  return 'info'
}

function costText(v: number): string {
  return '¥' + Number(v || 0).toFixed(4)
}

const FALLBACK_LABEL: Record<string, string> = {
  no_keys: '未配置密钥',
  plan_parse_fail: '规划解析失败',
  timeout: '耗时到上限',
  cost_cap: '成本到上限',
  answer_fail: '回答生成失败'
}

function fallbackLabel(reason?: string): string {
  if (!reason) return '未降级'
  return FALLBACK_LABEL[reason] || reason
}

function msText(v: number): string {
  return v >= 1000 ? (v / 1000).toFixed(1) + 's' : String(v) + 'ms'
}

onMounted(() => {
  void loadSummary()
})

onBeforeUnmount(() => {
  if (cancelRun) cancelRun.cancel()
})
</script>

<template>
  <div class="admin-agent">
    <h1 class="page-title">筒长助手</h1>
    <p class="page-sub">面向运营的只读助手与运行控制台；可查询素材、许可和运营概况，工具仅做统计与初筛，不会自动改库。</p>

    <!-- KPI -->
    <div class="kpis">
      <div v-for="k in kpis" :key="k.label" class="kpi">
        <p class="kpi__label">{{ k.label }}</p>
        <p class="kpi__value">{{ k.value }}</p>
        <p v-if="k.hint" class="kpi__hint">{{ k.hint }}</p>
      </div>
      <div v-if="!kpis.length" class="kpi kpi--empty">控制台数据加载中…</div>
    </div>

    <div class="agent-layout">
      <!-- 对话 -->
      <section class="card chat">
        <header class="chat__head">
          <div>
            <b>筒长</b>
            <span class="chat__sub">运营助手 · 只读</span>
          </div>
          <el-select v-model="days" size="small" style="width: 92px" @change="loadSummary">
            <el-option :value="7" label="近 7 天" />
            <el-option :value="14" label="近 14 天" />
            <el-option :value="30" label="近 30 天" />
          </el-select>
        </header>

        <div ref="bodyRef" class="chat__body">
          <div v-if="!messages.length" class="chat__empty">
            <p class="chat__empty-title">可以让筒长做什么</p>
            <div class="chat__chips">
              <button v-for="q in QUICK_ASKS" :key="q" type="button" class="chip" @click="send(q)">{{ q }}</button>
            </div>
          </div>

          <div v-for="m in messages" :key="m.id" class="msg" :class="m.role === 'user' ? 'msg--user' : 'msg--ai'">
            <template v-if="m.role === 'user'">
              <div class="msg__user">{{ m.text }}</div>
            </template>
            <template v-else>
              <ol v-if="m.plan.length" class="plan">
                <li v-for="p in m.plan" :key="p.id" class="plan__item">
                  <span class="plan__no">{{ p.id }}</span>
                  <span>{{ p.label }}</span>
                </li>
              </ol>
              <ul v-if="m.observations.length" class="obs">
                <li v-for="(o, i) in m.observations" :key="i" class="obs__item" :class="{ 'is-fail': !o.ok }">
                  <span class="obs__dot" aria-hidden="true"></span>
                  <span>{{ o.summary }}</span>
                </li>
              </ul>
              <div class="bubble">
                <span v-if="m.streaming && !m.text" class="typing" aria-label="正在生成">
                  <span></span><span></span><span></span>
                </span>
                <p v-else-if="m.text" class="bubble__text">{{ m.text }}</p>
                <p v-if="m.stopped && !m.error" class="bubble__flag">已停止生成</p>
                <p v-if="m.error" class="bubble__error">{{ m.error }}</p>
              </div>
              <AdminAgentBlocks v-if="m.blocks.length" :blocks="m.blocks" />
              <p v-if="!m.streaming && m.steps > 0" class="msg__meta">
                执行 {{ m.steps }} 步 · 本次消耗约 {{ costText(m.cost) }}
              </p>
            </template>
          </div>
        </div>

        <form class="composer" @submit.prevent="send()">
          <el-input
            v-model="draft"
            type="textarea"
            :rows="2"
            maxlength="300"
            placeholder="问筒长：素材概况 / 许可初筛 / 运营周报…（Enter 发送，Shift+Enter 换行）"
            :disabled="busy"
            @keydown.enter.exact.prevent="onComposerKeydown"
          />
          <div class="composer__actions">
            <span class="composer__hint">只读工具 · 每日 100 次</span>
            <el-button v-if="busy" size="small" @click="stop">停止</el-button>
            <el-button v-else type="primary" size="small" :disabled="!draft.trim()" @click="send()">发送</el-button>
          </div>
        </form>
      </section>

      <!-- 控制台 -->
      <aside class="side">
        <section class="card">
          <header class="side__head">
            <b>Top 工具</b>
            <span class="side__sub">近 {{ days }} 天</span>
          </header>
          <el-table v-loading="loadingSummary" :data="summary?.top_tools || []" size="small" style="width: 100%">
            <el-table-column prop="tool" label="工具" min-width="120" show-overflow-tooltip />
            <el-table-column prop="calls" label="调用" width="62" align="right" />
            <el-table-column label="成功率" width="82" align="right">
              <template #default="{ row }">{{ row.success_rate }}%</template>
            </el-table-column>
            <el-table-column label="耗时" width="72" align="right">
              <template #default="{ row }">{{ msText(row.avg_ms) }}</template>
            </el-table-column>
          </el-table>
          <p v-if="summary && !summary.top_tools.length" class="side__empty">还没有工具调用记录</p>
        </section>

        <section class="card">
          <header class="side__head">
            <b>IP 今日用量</b>
            <span class="side__sub">前台 · 脱敏哈希</span>
          </header>
          <el-table v-loading="loadingSummary" :data="summary?.ip_daily || []" size="small" style="width: 100%">
            <el-table-column prop="ip_hash" label="IP 哈希" min-width="110" show-overflow-tooltip />
            <el-table-column label="次数" width="82" align="right">
              <template #default="{ row }">{{ row.runs }} / {{ row.run_limit }}</template>
            </el-table-column>
            <el-table-column label="成本" min-width="132" align="right">
              <template #default="{ row }">¥{{ row.cost.toFixed(4) }} / ¥{{ row.cost_limit.toFixed(2) }}</template>
            </el-table-column>
          </el-table>
          <p v-if="summary && !summary.ip_daily.length" class="side__empty">今天还没有前台运行记录</p>
        </section>

        <section class="card">
          <header class="side__head">
            <b>降级原因</b>
            <span class="side__sub">近 {{ days }} 天</span>
          </header>
          <el-table v-loading="loadingSummary" :data="summary?.fallback_reasons || []" size="small" style="width: 100%">
            <el-table-column prop="label" label="原因" min-width="120" show-overflow-tooltip />
            <el-table-column prop="runs" label="次数" width="70" align="right" />
          </el-table>
          <p v-if="summary && !summary.fallback_reasons.length" class="side__empty">没有降级记录</p>
        </section>

        <section class="card">
          <header class="side__head">
            <b>最近运行</b>
            <span class="side__sub">点击回放</span>
          </header>
          <el-table
            v-loading="loadingSummary"
            :data="summary?.recent || []"
            size="small"
            style="width: 100%"
            @row-click="openRun"
          >
            <el-table-column label="目标" min-width="150" show-overflow-tooltip>
              <template #default="{ row }">
                <span class="run-goal">{{ row.goal }}</span>
              </template>
            </el-table-column>
            <el-table-column label="端" width="56">
              <template #default="{ row }">{{ agentLabel(row.agent) }}</template>
            </el-table-column>
            <el-table-column label="状态" width="74">
              <template #default="{ row }">
                <el-tag size="small" :type="statusType(row.status)">{{ row.status_label }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="成本" width="78" align="right">
              <template #default="{ row }">{{ costText(row.cost_yuan) }}</template>
            </el-table-column>
          </el-table>
          <p v-if="summary && !summary.recent.length" class="side__empty">还没有运行记录</p>
        </section>
      </aside>
    </div>

    <!-- 回放抽屉 -->
    <el-drawer v-model="detailVisible" title="运行回放" size="520px">
      <div v-loading="detailLoading">
        <template v-if="detail">
          <el-descriptions :column="2" size="small" border>
            <el-descriptions-item label="目标" :span="2">{{ detail.run.goal }}</el-descriptions-item>
            <el-descriptions-item label="端">{{ agentLabel(detail.run.agent) }}</el-descriptions-item>
            <el-descriptions-item label="操作人">{{ detail.run.user_name || '匿名' }}</el-descriptions-item>
            <el-descriptions-item label="状态">
              <el-tag size="small" :type="statusType(detail.run.status)">{{ detail.run.status_label }}</el-tag>
            </el-descriptions-item>
            <el-descriptions-item label="步数 / 工具">{{ detail.run.step_count }} / {{ detail.run.tool_calls }}</el-descriptions-item>
            <el-descriptions-item label="降级原因">{{ fallbackLabel(detail.run.fallback_reason) }}</el-descriptions-item>
            <el-descriptions-item label="规划缓存">{{ detail.run.plan_cache_hit ? '命中' : '未命中' }}</el-descriptions-item>
            <el-descriptions-item label="成本">{{ costText(detail.run.cost_yuan) }}</el-descriptions-item>
            <el-descriptions-item label="耗时">{{ msText(detail.run.duration_ms) }}</el-descriptions-item>
            <el-descriptions-item label="时间" :span="2">{{ detail.run.created_at }}</el-descriptions-item>
          </el-descriptions>

          <p class="drawer__title">执行步骤</p>
          <el-timeline v-if="detail.steps.length">
            <el-timeline-item
              v-for="s in detail.steps"
              :key="s.step_no"
              :type="s.ok ? 'success' : 'danger'"
              :timestamp="msText(s.duration_ms)"
            >
              <b>#{{ s.step_no }} {{ s.tool }}</b>
              <p class="drawer__summary">{{ s.summary }}</p>
              <p v-if="Object.keys(s.args || {}).length" class="drawer__args">
                {{ JSON.stringify(s.args) }}
              </p>
            </el-timeline-item>
          </el-timeline>
          <p v-else class="side__empty">没有步骤记录（可能在建轨迹前就失败了）</p>
        </template>
      </div>
    </el-drawer>
  </div>
</template>

<style scoped>
.admin-agent {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 10px;
}

.kpi {
  padding: 12px 14px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface);
}

.kpi--empty {
  grid-column: 1 / -1;
  color: var(--text-dim);
  font-size: 13px;
}

.kpi__label {
  margin: 0;
  font-size: 12px;
  color: var(--text-dim);
}

.kpi__value {
  margin: 6px 0 0;
  font-size: 20px;
  font-weight: 700;
  color: var(--text);
  line-height: 1.2;
}

.kpi__hint {
  margin: 4px 0 0;
  font-size: 11px;
  color: var(--text-dim);
}

.agent-layout {
  display: grid;
  grid-template-columns: minmax(0, 1.55fr) minmax(280px, 1fr);
  gap: 12px;
  align-items: start;
}

.card {
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface);
  padding: 12px;
}

.chat {
  display: flex;
  flex-direction: column;
  min-height: 520px;
}

.chat__head,
.side__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding-bottom: 8px;
  border-bottom: 1px solid var(--border);
}

.chat__sub,
.side__sub {
  margin-left: 8px;
  font-size: 11.5px;
  color: var(--text-dim);
}

.chat__body {
  flex: 1 1 auto;
  min-height: 300px;
  max-height: 52vh;
  overflow-y: auto;
  padding: 12px 2px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.chat__empty {
  margin: auto 0;
}

.chat__empty-title {
  margin: 0 0 8px;
  font-size: 12.5px;
  color: var(--text-dim);
}

.chat__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.chip {
  padding: 6px 11px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  font-size: 12px;
  cursor: pointer;
}

.chip:hover {
  border-color: var(--accent);
}

.msg--user {
  display: flex;
  justify-content: flex-end;
}

.msg__user {
  max-width: 80%;
  padding: 8px 12px;
  border-radius: 12px 12px 4px 12px;
  background: color-mix(in srgb, var(--accent) 14%, var(--surface));
  color: var(--text);
  font-size: 13px;
  line-height: 1.6;
  white-space: pre-wrap;
  word-break: break-word;
}

.plan {
  list-style: none;
  margin: 0 0 7px;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.plan__item {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 9px 3px 3px;
  border: 1px solid var(--border);
  border-radius: 999px;
  font-size: 11.5px;
  color: var(--text);
}

.plan__no {
  width: 15px;
  height: 15px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-size: 10px;
  font-weight: 700;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
}

.obs {
  list-style: none;
  margin: 0 0 7px;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.obs__item {
  display: flex;
  gap: 6px;
  font-size: 11.5px;
  line-height: 1.55;
  color: var(--text-dim);
}

.obs__dot {
  flex: 0 0 6px;
  width: 6px;
  height: 6px;
  margin-top: 6px;
  border-radius: 50%;
  background: var(--accent);
}

.obs__item.is-fail .obs__dot {
  background: #c0392b;
}

.bubble {
  padding: 10px 13px;
  border: 1px solid var(--border);
  border-radius: 12px 12px 12px 4px;
  background: var(--surface-2, rgba(0, 0, 0, 0.02));
}

.bubble__text {
  margin: 0;
  font-size: 13px;
  line-height: 1.7;
  color: var(--text);
  white-space: pre-wrap;
  word-break: break-word;
}

.bubble__flag {
  margin: 6px 0 0;
  font-size: 11px;
  color: var(--text-dim);
}

.bubble__error {
  margin: 6px 0 0;
  font-size: 12px;
  color: #c0392b;
}

.msg__meta {
  margin: 6px 0 0;
  font-size: 11px;
  color: var(--text-dim);
}

.typing {
  display: inline-flex;
  gap: 4px;
}

.typing span {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--text-dim);
  animation: blink 1.2s infinite ease-in-out;
}

.typing span:nth-child(2) { animation-delay: 0.15s; }
.typing span:nth-child(3) { animation-delay: 0.3s; }

@keyframes blink {
  0%, 80%, 100% { opacity: 0.25; }
  40% { opacity: 1; }
}

.composer {
  padding-top: 8px;
  border-top: 1px solid var(--border);
}

.composer__actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 8px;
}

.composer__hint {
  margin-right: auto;
  font-size: 11px;
  color: var(--text-dim);
}

.side {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.side__empty {
  margin: 8px 0 0;
  font-size: 12px;
  color: var(--text-dim);
}

.run-goal {
  font-size: 12px;
  color: var(--text);
}

.drawer__title {
  margin: 18px 0 10px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
}

.drawer__summary {
  margin: 4px 0 0;
  font-size: 12px;
  line-height: 1.6;
  color: var(--text-dim);
  word-break: break-word;
}

.drawer__args {
  margin: 4px 0 0;
  padding: 6px 8px;
  border-radius: 6px;
  background: var(--surface-2, rgba(0, 0, 0, 0.03));
  font-size: 11px;
  color: var(--text-dim);
  word-break: break-all;
}

@media (max-width: 1100px) {
  .agent-layout {
    grid-template-columns: 1fr;
  }

  .chat__body {
    max-height: 46vh;
  }
}
</style>
