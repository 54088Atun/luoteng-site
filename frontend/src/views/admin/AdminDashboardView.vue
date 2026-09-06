<template>
  <div>
    <h1 class="page-title">数据概览</h1>

    <el-alert
      v-if="loadError"
      :title="loadError"
      type="error"
      show-icon
      :closable="false"
      style="margin-bottom: 20px"
    />

    <el-empty v-if="!loading && !loadError && !statList.some(i => data.stats[i.key])" description="暂无数据，请确认后端 API 正常返回" />

    <div v-else class="stat-cards">
      <div v-for="item in statList" :key="item.key" class="stat-card">
        <el-icon class="stat-icon" :size="28"><component :is="item.icon" /></el-icon>
        <div class="stat-num">{{ animated[item.key] }}</div>
        <div class="stat-label">{{ item.label }}</div>
      </div>
    </div>

    <div class="charts-row">
      <el-card class="chart-card" shadow="never">
        <template #header><span>角色分布</span></template>
        <v-chart class="chart-box" :option="roleOption" autoresize />
      </el-card>
      <el-card class="chart-card" shadow="never">
        <template #header>
          <span class="chart-title-line">近 30 日访问趋势</span>
        </template>
        <v-chart class="chart-box" :option="dailyOption" autoresize />
      </el-card>
    </div>

    <div class="charts-row">
      <el-card class="chart-card" shadow="never">
        <template #header>
          <span class="chart-title-line">热门页面 TOP10（近 30 日）</span>
        </template>
        <v-chart class="chart-box" :option="topPagesOption" autoresize />
      </el-card>
      <el-card class="chart-card" shadow="never">
        <template #header>
          <span class="chart-title-line">访问时段分布（近 30 日）</span>
        </template>
        <v-chart class="chart-box" :option="hourlyOption" autoresize />
      </el-card>
    </div>
    <p class="data-tip">访问统计口径：已登录用户在站内的浏览记录（recordVisit）；未登录访客暂不计入。</p>

    <div class="panel-row">
      <el-card class="panel-card" shadow="never">
        <template #header><span>最近注册</span></template>
        <el-table :data="data.recent_users" size="small" stripe>
          <el-table-column prop="nickname" label="昵称" />
          <el-table-column prop="username" label="用户名" />
          <el-table-column label="角色">
            <template #default="{ row }">
              <el-tag size="small" :type="roleTagType(row.role)">{{ roleName(row.role) }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column prop="created_at" label="注册时间" />
        </el-table>
      </el-card>

      <el-card class="panel-card" shadow="never">
        <template #header><span>最近访问</span></template>
        <el-table :data="data.recent_visits" size="small" stripe>
          <el-table-column prop="nickname" label="用户" />
          <el-table-column prop="page_name" label="页面" />
          <el-table-column prop="visited_at" label="时间" />
        </el-table>
      </el-card>
    </div>

    <el-card class="panel-card" shadow="never" style="margin-top: 20px;">
      <template #header><span>最近操作</span></template>
      <el-table :data="data.recent_logs" size="small" stripe>
        <el-table-column prop="admin_name" label="操作人" />
        <el-table-column prop="action" label="动作" />
        <el-table-column prop="created_at" label="时间" />
      </el-table>
    </el-card>
  </div>
</template>

<script setup>
import { reactive, ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import {
  User, UserFilled, View, Timer, Picture, ChatDotRound
} from '@element-plus/icons-vue'
import { use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'
import { PieChart, LineChart, BarChart } from 'echarts/charts'
import {
  TooltipComponent, LegendComponent, GridComponent,
  TitleComponent
} from 'echarts/components'
import VChart from 'vue-echarts'
import { useAdminApi } from '@/api/admin.js'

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

const { getDashboard } = useAdminApi()
const loading = ref(false)
const loadError = ref('')

const data = reactive({
  stats: {},
  role_dist: [],
  daily_visits: [],
  daily_30: [],
  top_pages: [],
  hourly_dist: [],
  recent_users: [],
  recent_visits: [],
  recent_logs: []
})

const animated = reactive({
  total_users: 0,
  admin_count: 0,
  total_visits: 0,
  today_visits: 0,
  total_artworks: 0,
  total_comments: 0
})

const statList = [
  { key: 'total_users', label: '用户总数', icon: User },
  { key: 'admin_count', label: '管理员', icon: UserFilled },
  { key: 'total_visits', label: '总访问量', icon: View },
  { key: 'today_visits', label: '今日访问', icon: Timer },
  { key: 'total_artworks', label: '作品总数', icon: Picture },
  { key: 'total_comments', label: '评论总数', icon: ChatDotRound }
]

function roleName(role) {
  const map = {
    super_admin: '超级管理员',
    admin: '管理员',
    observer: '观察者',
    user: '普通用户'
  }
  return map[role] || role
}

function roleTagType(role) {
  if (role === 'super_admin') return 'danger'
  if (role === 'admin') return 'warning'
  if (role === 'observer') return 'info'
  return ''
}

function animateCount(key, target) {
  const step = Math.max(1, Math.floor(target / 40))
  let current = 0
  const timer = setInterval(() => {
    current += step
    if (current >= target) {
      current = target
      clearInterval(timer)
    }
    animated[key] = current
  }, 25)
}

const roleOption = computed(() => {
  const dist = data.role_dist
  return {
    tooltip: { trigger: 'item' },
    legend: { bottom: 0, textStyle: { color: '#aaa' } },
    color: ['#8CB4C5', '#3498db', '#27ae60', '#f39c12', '#9b59b6'],
    series: [{
      type: 'pie',
      radius: ['45%', '72%'],
      center: ['50%', '46%'],
      avoidLabelOverlap: false,
      itemStyle: { borderRadius: 4, borderColor: 'transparent', borderWidth: 3 },
      label: { color: '#ccc', fontSize: 13 },
      emphasis: { scaleSize: 10 },
      data: dist.map(r => ({ name: roleName(r.role), value: parseInt(r.cnt) }))
    }]
  }
})

const dailyOption = computed(() => {
  const filled = fillLastNDays(data.daily_30, 30)
  const dates = filled.map(v => v.date.substring(5))
  const values = filled.map(v => v.cnt)
  return {
    tooltip: { trigger: 'axis' },
    grid: { left: '3%', right: '4%', bottom: '10%', top: '8%', containLabel: true },
    xAxis: {
      type: 'category',
      boundaryGap: false,
      data: dates,
      axisLine: { lineStyle: { color: '#444' } },
      axisLabel: { color: '#999' }
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999' },
      splitLine: { lineStyle: { color: '#2a2a2a' } }
    },
    series: [{
      type: 'line',
      smooth: true,
      symbol: 'circle',
      symbolSize: 8,
      data: values,
      lineStyle: { width: 3, color: '#27ae60' },
      itemStyle: { color: '#3498db' },
      areaStyle: {
        color: {
          type: 'linear',
          x: 0, y: 0, x2: 0, y2: 1,
          colorStops: [
            { offset: 0, color: 'rgba(39,174,96,0.35)' },
            { offset: 1, color: 'rgba(39,174,96,0.02)' }
          ]
        }
      }
    }]
  }
})

// 热门页面 TOP10（横向条形，按访问量倒序）
const topPagesOption = computed(() => {
  const list = [...data.top_pages].reverse()
  const maxLen = 14
  return {
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
    grid: { left: '3%', right: '6%', bottom: '3%', top: '3%', containLabel: true },
    xAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999' },
      splitLine: { lineStyle: { color: '#2a2a2a' } }
    },
    yAxis: {
      type: 'category',
      data: list.map(v => trimLabel(v.page_name || v.page_url, maxLen)),
      axisLabel: { color: '#ccc', fontSize: 12 },
      axisLine: { lineStyle: { color: '#444' } }
    },
    series: [{
      type: 'bar',
      data: list.map(v => v.cnt),
      barWidth: '60%',
      itemStyle: {
        borderRadius: [0, 4, 4, 0],
        color: {
          type: 'linear', x: 0, y: 0, x2: 1, y2: 0,
          colorStops: [
            { offset: 0, color: '#3498db' },
            { offset: 1, color: '#8CB4C5' }
          ]
        }
      },
      label: { show: true, position: 'right', color: '#aaa', fontSize: 12 }
    }]
  }
})

// 访问时段分布（0-23 点）
const hourlyOption = computed(() => {
  const map = new Map(data.hourly_dist.map(v => [parseInt(v.hour), parseInt(v.cnt)]))
  const hours = Array.from({ length: 24 }, (_, i) => `${String(i).padStart(2, '0')}时`)
  const values = Array.from({ length: 24 }, (_, i) => map.get(i) || 0)
  return {
    tooltip: { trigger: 'axis' },
    grid: { left: '3%', right: '4%', bottom: '8%', top: '8%', containLabel: true },
    xAxis: {
      type: 'category',
      data: hours,
      axisLabel: { color: '#999', interval: 3 },
      axisLine: { lineStyle: { color: '#444' } }
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999' },
      splitLine: { lineStyle: { color: '#2a2a2a' } }
    },
    series: [{
      type: 'bar',
      data: values,
      barWidth: '55%',
      itemStyle: {
        borderRadius: [3, 3, 0, 0],
        color: {
          type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
          colorStops: [
            { offset: 0, color: '#C9A96E' },
            { offset: 1, color: '#8CB4C5' }
          ]
        }
      }
    }]
  }
})

function trimLabel(text, max) {
  const s = String(text || '未知页面')
  return s.length > max ? s.slice(0, max) + '…' : s
}

// 按本地时区补齐最近 N 天（避免 toISOString 的 UTC 偏差导致跨天错位）
function localDateStr(d) {
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

function fillLastNDays(list, days) {
  const result = []
  const map = new Map(list.map(v => [v.date, parseInt(v.cnt)]))
  for (let i = days - 1; i >= 0; i--) {
    const d = new Date()
    d.setDate(d.getDate() - i)
    const dateStr = localDateStr(d)
    result.push({ date: dateStr, cnt: map.get(dateStr) || 0 })
  }
  return result
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await getDashboard()
    console.log('[Dashboard] res:', res)
    if (!res.success) {
      loadError.value = res.message || `加载仪表盘失败 (HTTP ${res._status || '?'})`
      ElMessage.error(loadError.value)
      return
    }
    if (!res.data || typeof res.data !== 'object') {
      loadError.value = '后端返回数据格式异常，缺少 data 字段'
      ElMessage.error(loadError.value)
      return
    }
    Object.assign(data, res.data)
    console.log('[Dashboard] data:', data)
    statList.forEach(item => {
      animateCount(item.key, data.stats[item.key] || 0)
    })
  } catch (e) {
    console.error('[Dashboard] load error:', e)
    loadError.value = '加载仪表盘失败: ' + (e?.message || '网络异常')
    ElMessage.error(loadError.value)
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.page-title {
  font-size: 1.5rem;
  font-weight: 600;
  margin-bottom: 20px;
  color: var(--text);
}

.stat-cards {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 20px;
}

.stat-card {
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
  border-radius: 10px;
  padding: 20px;
  text-align: center;
}

.stat-icon {
  color: var(--accent);
  margin-bottom: 8px;
}

.stat-num {
  font-size: 1.8rem;
  font-weight: 700;
  color: var(--text);
}

.stat-label {
  font-size: 0.85rem;
  color: var(--text-dim);
  margin-top: 4px;
}

.charts-row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
  margin-bottom: 20px;
}

.chart-card,
.panel-card {
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
}

.chart-card :deep(.el-card__header),
.panel-card :deep(.el-card__header) {
  color: var(--text);
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
}

.chart-box {
  width: 100%;
  height: 280px;
}

.panel-row {
  display: grid;
  grid-template-columns: 1fr;
  gap: 20px;
}

.data-tip {
  margin: -8px 0 20px;
  font-size: 0.75rem;
  color: var(--text-dim);
}

.chart-title-line {
  font-size: 0.95rem;
}

@media (max-width: 768px) {
  .page-title {
    font-size: 1.2rem;
    margin-bottom: 14px;
  }

  /* KPI 与桌面同列：一排 6 个，卡片等比缩小 */
  .stat-cards {
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 6px;
    margin-bottom: 14px;
  }

  .stat-card {
    padding: 10px 2px 8px;
    border-radius: 10px;
  }

  .stat-icon {
    margin-bottom: 3px;
  }

  .stat-icon svg {
    width: 15px !important;
    height: 15px !important;
  }

  .stat-num {
    font-size: 0.95rem;
    letter-spacing: -0.02em;
  }

  .stat-label {
    font-size: 0.6rem;
    margin-top: 3px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  /* 图表与桌面同列：一排 2 个 */
  .charts-row {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
    margin-bottom: 12px;
  }

  .chart-box {
    height: 190px;
  }

  .panel-row {
    grid-template-columns: 1fr;
    gap: 12px;
  }

  .data-tip {
    margin: -2px 0 14px;
    font-size: 0.68rem;
    line-height: 1.5;
  }

  /* 移动列表表格：更小字号防止横向挤压 */
  .panel-card :deep(.el-table) {
    font-size: 0.8rem;
  }

  .panel-card :deep(.el-tag) {
    transform: scale(0.9);
    transform-origin: left center;
  }
}
</style>
