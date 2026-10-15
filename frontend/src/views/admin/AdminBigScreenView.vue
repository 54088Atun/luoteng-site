<template>
  <div class="bigscreen">
    <div class="bs-head">
      <h1 class="page-title">数据大屏</h1>
      <div class="bs-head-right">
        <span class="bs-updated">更新于 {{ updatedAt || '—' }} · 60s 自动刷新</span>
        <el-button size="small" :loading="loading" @click="refresh">立即刷新</el-button>
      </div>
    </div>

    <el-alert
      v-if="loadError"
      :title="loadError"
      type="error"
      show-icon
      :closable="false"
      class="bs-alert"
    />

    <!-- ================= KPI ================= -->
    <div v-loading="loading" class="kpi-grid">
      <div v-for="item in kpiList" :key="item.key" class="kpi-card">
        <div class="kpi-num">{{ item.value }}</div>
        <div class="kpi-label">{{ item.label }}</div>
      </div>
    </div>

    <!-- ================= 访问区块 ================= -->
    <template v-if="data.visits_ready">
      <h2 class="section-title">访问流量
        <span class="section-note">口径：全站浏览流（visit_logs，含匿名访客）</span>
      </h2>

      <div class="chart-grid">
        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">近 30 日 PV / UV</span></template>
          <v-chart class="chart-box" :option="dailyOption" autoresize />
        </el-card>

        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">来源分布（近 30 日）</span></template>
          <v-chart class="chart-box" :option="sourcesOption" autoresize />
        </el-card>

        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">24 小时访问分布（近 30 日）</span></template>
          <v-chart class="chart-box" :option="hourlyOption" autoresize />
        </el-card>

        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">热门页面 TOP10（近 30 日）</span></template>
          <v-chart class="chart-box" :option="topPagesOption" autoresize />
        </el-card>
      </div>

      <!-- 访客轨迹 -->
      <el-card class="panel-card" shadow="never">
        <template #header>
          <span>最近访客轨迹</span>
          <span class="section-note">不含 IP / UA，匿名访客不展示身份信息</span>
        </template>
        <el-table v-if="tracks.length" :data="tracks" size="small" stripe class="desk-table">
          <el-table-column label="时间" width="160">
            <template #default="{ row }">{{ fmtTime(row.visited_at) }}</template>
          </el-table-column>
          <el-table-column label="访客" width="160">
            <template #default="{ row }">
              <span v-if="Number(row.is_login) === 1" class="track-login">{{ row.nickname || '登录用户' }}</span>
              <span v-else class="track-anon">匿名访客</span>
            </template>
          </el-table-column>
          <el-table-column prop="page_name" label="页面" width="140" />
          <el-table-column prop="page_url" label="路径" show-overflow-tooltip />
        </el-table>
        <el-empty v-else description="暂无访问记录" />

        <!-- 窄屏：卡片列表替代表格 -->
        <div v-if="tracks.length" class="track-cards">
          <div v-for="(row, i) in tracks" :key="i" class="track-card">
            <div class="track-top">
              <span :class="Number(row.is_login) === 1 ? 'track-login' : 'track-anon'">
                {{ Number(row.is_login) === 1 ? (row.nickname || '登录用户') : '匿名访客' }}
              </span>
              <span class="track-time">{{ fmtTime(row.visited_at) }}</span>
            </div>
            <div class="track-page">{{ row.page_name }} · {{ row.page_url }}</div>
          </div>
        </div>
      </el-card>
    </template>
    <el-alert
      v-else
      title="访问日志表（visit_logs）尚未就绪，访问区块暂不可用"
      type="info"
      show-icon
      :closable="false"
      class="bs-alert"
    />

    <!-- ================= 内容趋势 ================= -->
    <h2 class="section-title">内容增长</h2>
    <div class="chart-grid chart-grid--single">
      <el-card class="chart-card" shadow="never">
        <template #header><span class="chart-title-line">近 30 日作品 / 评论每日新增</span></template>
        <v-chart class="chart-box" :option="contentOption" autoresize />
      </el-card>
    </div>

    <!-- ================= AI 区块 ================= -->
    <template v-if="data.ai_ready">
      <h2 class="section-title">AI 调用
        <span class="section-note">成功率 {{ data.ai.ok_rate }}% · 耗时口径：仅统计真实调用上游的请求（本地缓存命中已排除）</span>
      </h2>

      <div class="chart-grid">
        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">上游响应耗时分布</span></template>
          <v-chart class="chart-box" :option="latencyOption" autoresize />
        </el-card>
        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">场景调用分布</span></template>
          <v-chart class="chart-box" :option="sceneOption" autoresize />
        </el-card>
      </div>
    </template>
    <el-alert
      v-else
      title="AI 用量表（ai_usage）尚未就绪，AI 区块暂不可用"
      type="info"
      show-icon
      :closable="false"
      class="bs-alert"
    />
  </div>
</template>

<script setup>
import { reactive, ref, computed, onMounted, onUnmounted } from 'vue'
import { use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'
import { PieChart, LineChart, BarChart } from 'echarts/charts'
import {
  TooltipComponent, LegendComponent, GridComponent, TitleComponent
} from 'echarts/components'
import VChart from 'vue-echarts'
import { useAdminApi } from '@/api/admin.js'
import { aiSceneLabel } from '@/constants/aiUsage.js'

use([
  CanvasRenderer,
  PieChart,
  LineChart,
  BarChart,
  TooltipComponent,
  LegendComponent,
  GridComponent,
  TitleComponent
])

const { getBigScreen } = useAdminApi()

const REFRESH_MS = 60_000
const PALETTE = ['#3498db', '#8CB4C5', '#27ae60', '#f39c12', '#9b59b6', '#C9A96E']

const loading = ref(false)
const loadError = ref('')
const updatedAt = ref('')
let timer = null

const data = reactive({
  generated_at: '',
  visits_ready: false,
  ai_ready: false,
  kpi: {
    pv_today: 0, uv_today: 0, pv_total: 0, uv_total: 0,
    ai_today: 0, artworks_today: 0, comments_today: 0
  },
  visits: {
    daily30: [], hourly: [], top_pages: [], sources: [], tracks: []
  },
  content: { daily30: [] },
  ai: { ok_rate: 0, latency_buckets: [], scene_dist: [] }
})

async function refresh() {
  if (loading.value) return
  loading.value = true
  loadError.value = ''
  try {
    const res = await getBigScreen()
    if (res?.ok && res.data) {
      Object.assign(data, res.data)
      data.kpi = { ...data.kpi, ...(res.data.kpi || {}) }
      updatedAt.value = data.generated_at || new Date().toLocaleTimeString('zh-CN', { hour12: false })
    } else {
      loadError.value = res?.msg || '大屏数据加载失败'
    }
  } catch (e) {
    loadError.value = e?.message || '大屏数据加载失败'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  refresh()
  timer = setInterval(refresh, REFRESH_MS)
})
onUnmounted(() => {
  if (timer) clearInterval(timer)
  timer = null
})

/* ---------------- KPI 卡片 ---------------- */
const fmtNum = (n) => Number(n || 0).toLocaleString('zh-CN')

const kpiList = computed(() => [
  { key: 'pv_today', label: '今日浏览量 PV', value: fmtNum(data.kpi.pv_today) },
  { key: 'uv_today', label: '今日访客数 UV', value: fmtNum(data.kpi.uv_today) },
  { key: 'ai_today', label: '今日 AI 调用', value: fmtNum(data.kpi.ai_today) },
  { key: 'artworks_today', label: '今日新增作品', value: fmtNum(data.kpi.artworks_today) },
  { key: 'comments_today', label: '今日新增评论', value: fmtNum(data.kpi.comments_today) },
  { key: 'pv_total', label: '累计浏览量 PV', value: fmtNum(data.kpi.pv_total) }
])

/* ---------------- 图表公共 ---------------- */
const chartBase = {
  color: PALETTE,
  tooltip: { trigger: 'axis' },
  grid: { left: 8, right: 16, top: 36, bottom: 8, containLabel: true }
}

/* 近 30 日 PV/UV 双线 */
const dailyOption = computed(() => {
  const rows = data.visits.daily30 || []
  return {
    ...chartBase,
    legend: { top: 0 },
    xAxis: { type: 'category', data: rows.map((r) => String(r.date).slice(5)) },
    yAxis: { type: 'value', minInterval: 1 },
    series: [
      { name: 'PV', type: 'line', smooth: true, showSymbol: false, data: rows.map((r) => Number(r.pv)) },
      { name: 'UV', type: 'line', smooth: true, showSymbol: false, data: rows.map((r) => Number(r.uv)) }
    ]
  }
})

/* 来源分布：直接 / 站内 / 站外 */
const sourceLabel = { direct: '直接访问', internal: '站内跳转', external: '站外来源' }
const sourcesOption = computed(() => {
  const rows = (data.visits.sources || []).map((r) => ({
    name: sourceLabel[r.src] || r.src,
    value: Number(r.cnt)
  }))
  return {
    color: PALETTE,
    tooltip: { trigger: 'item', formatter: '{b}: {c} 次（{d}%）' },
    legend: { bottom: 0 },
    series: [{
      type: 'pie',
      radius: ['42%', '68%'],
      center: ['50%', '44%'],
      label: { formatter: '{b}\n{d}%' },
      data: rows
    }]
  }
})

/* 24 小时分布 */
const hourlyOption = computed(() => {
  const rows = data.visits.hourly || []
  return {
    ...chartBase,
    tooltip: { trigger: 'axis' },
    xAxis: { type: 'category', data: rows.map((r) => `${r.hour}时`) },
    yAxis: { type: 'value', minInterval: 1 },
    series: [{
      name: '浏览量',
      type: 'bar',
      barMaxWidth: 22,
      itemStyle: { color: PALETTE[0] },
      data: rows.map((r) => Number(r.cnt))
    }]
  }
})

/* 热门页面 TOP10 横向条形 */
const topPagesOption = computed(() => {
  const rows = [...(data.visits.top_pages || [])].reverse()
  return {
    ...chartBase,
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      formatter: (params) => {
        const p = params?.[0]
        if (!p) return ''
        const row = rows[p.dataIndex]
        return `${row?.page_url || ''}<br/>${p.marker}${row?.page_name || ''}：${p.value} 次`
      }
    },
    xAxis: { type: 'value', minInterval: 1 },
    yAxis: {
      type: 'category',
      data: rows.map((r) => r.page_name || r.page_url || '(未知)'),
      axisLabel: {
        width: 110,
        overflow: 'truncate'
      }
    },
    series: [{
      name: '浏览次数',
      type: 'bar',
      barMaxWidth: 18,
      itemStyle: { color: PALETTE[1] },
      data: rows.map((r) => Number(r.cnt))
    }]
  }
})

/* 内容趋势：作品柱 + 评论线 */
const contentOption = computed(() => {
  const rows = data.content.daily30 || []
  return {
    ...chartBase,
    legend: { top: 0 },
    xAxis: { type: 'category', data: rows.map((r) => String(r.date).slice(5)) },
    yAxis: { type: 'value', minInterval: 1 },
    series: [
      { name: '新增作品', type: 'bar', barMaxWidth: 14, data: rows.map((r) => Number(r.artworks)) },
      { name: '新增评论', type: 'line', smooth: true, showSymbol: false, data: rows.map((r) => Number(r.comments)) }
    ]
  }
})

/* AI 耗时分桶 */
const latencyOption = computed(() => {
  const rows = data.ai.latency_buckets || []
  return {
    ...chartBase,
    tooltip: { trigger: 'axis' },
    xAxis: { type: 'category', data: rows.map((r) => r.label) },
    yAxis: { type: 'value', minInterval: 1 },
    series: [{
      name: '调用次数',
      type: 'bar',
      barMaxWidth: 26,
      itemStyle: { color: PALETTE[3] },
      data: rows.map((r) => Number(r.cnt))
    }]
  }
})

/* AI 场景分布 */
const sceneOption = computed(() => {
  const rows = (data.ai.scene_dist || []).map((r) => ({
    name: aiSceneLabel(r.scene) || r.scene,
    value: Number(r.cnt)
  }))
  return {
    color: PALETTE,
    tooltip: { trigger: 'item', formatter: '{b}: {c} 次（{d}%）' },
    legend: { bottom: 0 },
    series: [{
      type: 'pie',
      radius: ['42%', '68%'],
      center: ['50%', '44%'],
      label: { formatter: '{b}\n{d}%' },
      data: rows
    }]
  }
})

/* ---------------- 轨迹 ---------------- */
const tracks = computed(() => data.visits.tracks || [])

function fmtTime(ts) {
  if (!ts) return '—'
  return String(ts).replace('T', ' ').slice(0, 16)
}
</script>

<style scoped>
.bigscreen {
  color: var(--text);
}

.bs-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 12px;
}

.bs-head-right {
  display: flex;
  align-items: center;
  gap: 10px;
}

.bs-updated {
  font-size: 0.82rem;
  color: var(--text-dim);
}

.bs-alert {
  margin-bottom: 12px;
}

.kpi-grid {
  display: grid;
  grid-template-columns: repeat(6, 1fr);
  gap: 12px;
  margin-bottom: 8px;
}

.kpi-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 16px 14px;
  text-align: center;
}

.kpi-num {
  font-size: 1.7rem;
  font-weight: 700;
  color: var(--accent);
  line-height: 1.2;
  font-variant-numeric: tabular-nums;
}

.kpi-label {
  margin-top: 6px;
  font-size: 0.82rem;
  color: var(--text-dim);
}

.section-title {
  margin: 20px 0 10px;
  font-size: 1.05rem;
  color: var(--text);
  display: flex;
  align-items: baseline;
  gap: 10px;
  flex-wrap: wrap;
}

.section-note {
  font-size: 0.78rem;
  font-weight: 400;
  color: var(--text-dim);
}

.chart-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 12px;
}

.chart-grid--single {
  grid-template-columns: 1fr;
}

.chart-card {
  background: var(--surface);
  border: 1px solid var(--border);
}

.chart-box {
  height: 280px;
  width: 100%;
}

.panel-card {
  margin-top: 12px;
  background: var(--surface);
  border: 1px solid var(--border);
}

.track-login {
  color: var(--accent);
}

.track-anon {
  color: var(--text-dim);
}

.track-time {
  color: var(--text-dim);
  font-size: 0.8rem;
}

.track-top {
  display: flex;
  justify-content: space-between;
  gap: 8px;
}

.track-page {
  margin-top: 4px;
  font-size: 0.85rem;
  color: var(--text);
  word-break: break-all;
}

/* 窄屏：卡片列表（与 admin-mobile 的 .mob-cards 同思路） */
.track-cards {
  display: none;
}

@media (max-width: 768px) {
  .kpi-grid {
    grid-template-columns: repeat(2, 1fr);
  }

  .kpi-num {
    font-size: 1.35rem;
  }

  .chart-grid {
    grid-template-columns: 1fr;
  }

  .desk-table {
    display: none;
  }

  .track-cards {
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  .track-card {
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 10px 12px;
  }

  .chart-box {
    height: 240px;
  }
}
</style>
