<template>
  <div class="dashboard">
    <h1 class="page-title">数据概览</h1>

    <el-alert
      v-if="loadError"
      :title="loadError"
      type="error"
      show-icon
      :closable="false"
      class="load-error"
    />

    <el-empty v-if="showEmpty" description="暂无数据，请确认后端 API 正常返回" />

    <template v-else>
      <!-- ================= 站点数据 ================= -->
      <h2 class="section-title">站点数据</h2>

      <div v-loading="loading" class="stat-cards">
        <div v-for="item in statList" :key="item.key" class="stat-card">
          <el-icon class="stat-icon" :size="28"><component :is="item.icon" /></el-icon>
          <div class="stat-num">{{ animated[item.key] }}</div>
          <div class="stat-label">{{ item.label }}</div>
          <div class="stat-delta">{{ item.delta }}</div>
        </div>
      </div>

      <div class="charts-row">
        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">角色分布</span></template>
          <v-chart class="chart-box" :option="roleOption" autoresize />
        </el-card>
        <el-card class="chart-card" shadow="never">
          <template #header><span class="chart-title-line">近 30 日访问趋势</span></template>
          <v-chart class="chart-box" :option="dailyOption" autoresize />
        </el-card>
      </div>

      <div class="charts-row">
        <el-card class="chart-card" shadow="never">
          <template #header>
            <span class="chart-title-line">热门页面 TOP10（近 30 日）</span>
          </template>
          <v-chart class="chart-box chart-box--top" :option="topPagesOption" autoresize />
        </el-card>
        <el-card class="chart-card" shadow="never">
          <template #header>
            <span class="chart-title-line">访问时段分布（近 30 日）</span>
          </template>
          <v-chart class="chart-box" :option="hourlyOption" autoresize />
        </el-card>
      </div>

      <p class="data-tip">访问统计口径：已登录用户在站内的浏览记录（recordVisit）；未登录访客暂不计入。</p>

      <!-- ================= 邮件与邮箱验证 =================
           依赖 mail_logs 表与 users.email_verified 列，任一未迁移时
           整块隐藏或降级提示，绝不显示空壳图表。 -->
      <template v-if="mailSectionVisible">
        <h2 class="section-title">
          邮件与邮箱验证
          <span v-if="mailSectionNote" class="section-note">{{ mailSectionNote }}</span>
        </h2>

        <div v-loading="loading" class="stat-cards">
          <div v-for="item in mailStatList" :key="item.key" class="stat-card">
            <el-icon class="stat-icon" :size="28"><component :is="item.icon" /></el-icon>
            <div class="stat-num" :class="{ 'is-danger': item.tone === 'danger' }">{{ item.value }}</div>
            <div class="stat-label">{{ item.label }}</div>
            <div class="stat-delta">{{ item.delta }}</div>
          </div>
        </div>

        <div class="charts-row">
          <el-card v-if="data.mail_ready" class="chart-card" shadow="never">
            <template #header>
              <span class="chart-title-line">近 30 日邮件发送趋势</span>
            </template>
            <v-chart class="chart-box" :option="mailTrendOption" autoresize />
          </el-card>
          <el-card v-if="data.email_verified_ready" class="chart-card" shadow="never">
            <template #header>
              <span class="chart-title-line">邮箱验证状态</span>
            </template>
            <v-chart class="chart-box" :option="verifyOption" autoresize />
          </el-card>
        </div>
      </template>

      <!-- ================= 明细列表 =================
           桌面端渲染 el-table（.desk-table），≤768px 由全局
           admin-mobile.css 隐藏表格并显示 .mob-cards 卡片列表。 -->
      <div class="panel-row">
        <el-card class="panel-card" shadow="never">
          <template #header><span>最近注册</span></template>

          <el-table v-if="data.recent_users.length" :data="data.recent_users" size="small" stripe class="desk-table">
            <el-table-column prop="nickname" label="昵称" />
            <el-table-column prop="username" label="用户名" />
            <el-table-column label="角色">
              <template #default="{ row }">
                <el-tag size="small" :type="roleTagType(row.role)">{{ roleName(row.role) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column prop="created_at" label="注册时间" />
          </el-table>
          <div v-else class="desk-table mob-empty">暂无注册记录</div>

          <div class="mob-cards">
            <article v-for="row in data.recent_users" :key="row.id || row.username" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar">{{ initial(row.nickname || row.username) }}</div>
                <div class="mob-main">
                  <p class="mob-name mob-name--single">{{ row.nickname || row.username || '—' }}</p>
                  <p v-if="row.username" class="mob-sub">@{{ row.username }}</p>
                  <div class="mob-tags">
                    <el-tag size="small" :type="roleTagType(row.role)">{{ roleName(row.role) }}</el-tag>
                  </div>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field"><label>注册时间</label><span>{{ row.created_at || '—' }}</span></div>
              </div>
            </article>
            <div v-if="!data.recent_users.length" class="mob-empty">暂无注册记录</div>
          </div>
        </el-card>

        <el-card class="panel-card" shadow="never">
          <template #header><span>最近访问</span></template>

          <el-table v-if="data.recent_visits.length" :data="data.recent_visits" size="small" stripe class="desk-table">
            <el-table-column prop="nickname" label="用户" />
            <el-table-column prop="page_name" label="页面" />
            <el-table-column prop="visited_at" label="时间" />
          </el-table>
          <div v-else class="desk-table mob-empty">暂无访问记录</div>

          <div class="mob-cards">
            <article v-for="(row, i) in data.recent_visits" :key="i" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar"><el-icon><View /></el-icon></div>
                <div class="mob-main">
                  <p class="mob-name mob-name--single">{{ row.page_name || row.page_url || '—' }}</p>
                  <p v-if="row.nickname" class="mob-sub">{{ row.nickname }}</p>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field"><label>时间</label><span>{{ row.visited_at || '—' }}</span></div>
              </div>
            </article>
            <div v-if="!data.recent_visits.length" class="mob-empty">暂无访问记录</div>
          </div>
        </el-card>
      </div>

      <div class="panel-row">
        <el-card v-if="data.mail_ready" class="panel-card" shadow="never">
          <template #header><span>最近邮件</span></template>

          <el-table v-if="data.recent_mails.length" :data="data.recent_mails" size="small" stripe class="desk-table">
            <el-table-column prop="email" label="收件邮箱" show-overflow-tooltip />
            <el-table-column label="种类" width="100">
              <template #default="{ row }">
                <el-tag size="small" :type="mailPurposeTagType(row.purpose)">{{ mailPurposeLabel(row) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="状态" width="90">
              <template #default="{ row }">
                <el-tag size="small" :type="mailStatusTagType(row.status)">{{ mailStatusLabel(row) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="点击" width="80">
              <template #default="{ row }">
                <span :class="row.click_count > 0 ? 'click-yes' : 'click-no'">
                  {{ row.click_count > 0 ? `${row.click_count} 次` : '未点击' }}
                </span>
              </template>
            </el-table-column>
            <el-table-column prop="sent_at" label="发送时间" width="160" />
          </el-table>
          <div v-else class="desk-table mob-empty">暂无邮件记录</div>

          <div class="mob-cards">
            <article v-for="row in data.recent_mails" :key="row.id" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar">@</div>
                <div class="mob-main">
                  <p class="mob-name mob-name--single">{{ row.email || '—' }}</p>
                  <div class="mob-tags">
                    <el-tag size="small" :type="mailPurposeTagType(row.purpose)">{{ mailPurposeLabel(row) }}</el-tag>
                    <el-tag size="small" :type="mailStatusTagType(row.status)">{{ mailStatusLabel(row) }}</el-tag>
                    <el-tag v-if="row.click_count > 0" type="success" size="small">已点击 {{ row.click_count }} 次</el-tag>
                    <el-tag v-else type="info" size="small">未点击</el-tag>
                  </div>
                  <p
                    v-if="row.click_count > 0 && row.last_click_result && row.last_click_result !== 'ok'"
                    class="mob-inline-note"
                  >
                    {{ mailClickResultLabel(row.last_click_result) }}
                  </p>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field">
                  <label>发送时间</label>
                  <span>{{ row.sent_at || row.created_at || '—' }}</span>
                </div>
              </div>
            </article>
            <div v-if="!data.recent_mails.length" class="mob-empty">暂无邮件记录</div>
          </div>
        </el-card>

        <el-card class="panel-card" shadow="never">
          <template #header><span>最近操作</span></template>

          <el-table v-if="data.recent_logs.length" :data="data.recent_logs" size="small" stripe class="desk-table">
            <el-table-column prop="admin_name" label="操作人" width="120" />
            <el-table-column prop="action" label="动作" show-overflow-tooltip />
            <el-table-column prop="created_at" label="时间" width="170" />
          </el-table>
          <div v-else class="desk-table mob-empty">暂无操作记录</div>

          <div class="mob-cards">
            <article v-for="(row, i) in data.recent_logs" :key="i" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar">{{ initial(row.admin_name) }}</div>
                <div class="mob-main">
                  <p class="mob-name">{{ row.action || '—' }}</p>
                  <p v-if="row.admin_name" class="mob-sub">{{ row.admin_name }}</p>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field"><label>时间</label><span>{{ row.created_at || '—' }}</span></div>
              </div>
            </article>
            <div v-if="!data.recent_logs.length" class="mob-empty">暂无操作记录</div>
          </div>
        </el-card>
      </div>
    </template>
  </div>
</template>

<script setup>
import { reactive, ref, computed, onMounted, onUnmounted } from 'vue'
import { ElMessage } from 'element-plus'
import {
  User, UserFilled, View, Timer, Picture, ChatDotRound,
  Message, Promotion, CircleClose, Pointer, TrendCharts, CircleCheck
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
import {
  mailPurposeLabel,
  mailPurposeTagType,
  mailStatusLabel,
  mailStatusTagType,
  mailClickResultLabel
} from '@/constants/mailLogs.js'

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
  daily_30: [],
  top_pages: [],
  hourly_dist: [],
  recent_users: [],
  recent_visits: [],
  recent_logs: [],
  // 邮件与邮箱验证（后端未迁移时保持默认值，整块隐藏）
  mail_stats: {
    total: 0, sent: 0, failed: 0, pending: 0,
    today: 0, clicked: 0, click_rate: 0
  },
  mail_daily_30: [],
  recent_mails: [],
  verify_stats: { need: 0, verified: 0, exempt: 0, rate: 0 },
  mail_ready: false,
  email_verified_ready: false
})

const animated = reactive({
  total_users: 0,
  admin_count: 0,
  total_visits: 0,
  today_visits: 0,
  total_artworks: 0,
  total_comments: 0
})

// ===== 窄屏标记 =====
// 图表文字/标签密度需按屏宽收缩，而 echarts 的 autoresize 只重算画布尺寸、
// 不会改字号，故这里用 matchMedia 同步一个响应式标记供 option 消费。
const narrow = ref(false)
let narrowMq = null
function onNarrowChange(e) {
  narrow.value = e.matches
}

// ===== 站点 KPI（含今日增量，消费后端 today_artworks / today_comments）=====
const statList = computed(() => [
  { key: 'total_users', label: '用户总数', icon: User, delta: '' },
  { key: 'admin_count', label: '管理员', icon: UserFilled, delta: '' },
  { key: 'total_visits', label: '总访问量', icon: View, delta: '' },
  { key: 'today_visits', label: '今日访问', icon: Timer, delta: '' },
  {
    key: 'total_artworks',
    label: '作品总数',
    icon: Picture,
    delta: data.stats.today_artworks > 0 ? `今日 +${data.stats.today_artworks}` : ''
  },
  {
    key: 'total_comments',
    label: '评论总数',
    icon: ChatDotRound,
    delta: data.stats.today_comments > 0 ? `今日 +${data.stats.today_comments}` : ''
  }
])

// 六项基础统计全为 0 时视为后端无有效数据，展示空状态
const showEmpty = computed(
  () => !loading.value && !loadError.value && !statList.value.some((i) => data.stats[i.key])
)

// ===== 邮件与邮箱验证 KPI =====
// 任一侧就绪即展示该区块；未迁移的一侧对应卡片显示 0/—，并给出降级说明。
const mailSectionVisible = computed(
  () => !!(data.mail_ready || data.email_verified_ready)
)

const mailSectionNote = computed(() => {
  if (data.mail_ready && data.email_verified_ready) return ''
  if (!data.mail_ready) return '邮件追踪表（mail_logs）尚未迁移，邮件数据暂不可用'
  return '邮箱验证字段尚未迁移，验证数据暂不可用'
})

const mailStatList = computed(() => {
  const m = data.mail_stats || {}
  const v = data.verify_stats || {}
  return [
    {
      key: 'mail_total',
      label: '邮件发送总量',
      icon: Message,
      value: fmtInt(m.total),
      delta: m.today > 0 ? `今日 +${m.today}` : '',
      tone: ''
    },
    {
      key: 'mail_sent',
      label: '发送成功',
      icon: Promotion,
      value: fmtInt(m.sent),
      delta: '',
      tone: ''
    },
    {
      key: 'mail_failed',
      label: '发送失败',
      icon: CircleClose,
      value: fmtInt(m.failed),
      // 失败数非 0 是需要立刻处理的信号，用告警色顶到眼前
      delta: m.failed > 0 ? '需排查' : '',
      tone: m.failed > 0 ? 'danger' : ''
    },
    {
      key: 'mail_click_rate',
      label: '邮件点击率',
      icon: Pointer,
      value: fmtPct(m.click_rate),
      delta: m.total > 0 ? `${m.clicked}/${m.total} 已点击` : '',
      tone: ''
    },
    {
      key: 'verify_done',
      label: '已验证邮箱',
      icon: CircleCheck,
      value: fmtInt(v.verified),
      delta: v.need > 0 ? `共 ${v.need} 待验证` : '',
      tone: ''
    },
    {
      key: 'verify_rate',
      label: '邮箱验证率',
      icon: TrendCharts,
      value: fmtPct(v.rate),
      delta: v.exempt > 0 ? `管理员 ${v.exempt} 已豁免` : '',
      // 验证率偏低时提醒：影响找回密码等邮件链路可达性
      tone: v.need > 0 && v.rate < 50 ? 'danger' : ''
    }
  ]
})

function fmtInt(n) {
  const num = Number(n)
  return Number.isFinite(num) ? String(num) : '0'
}

function fmtPct(n) {
  const num = Number(n)
  if (!Number.isFinite(num)) return '0%'
  // 整数不带小数位，小数保留一位（后端已 round 到 1 位）
  return `${Number.isInteger(num) ? num : num.toFixed(1)}%`
}

function initial(name) {
  const s = String(name || '').trim()
  return s ? s.charAt(0).toUpperCase() : '·'
}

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
      label: { color: '#ccc', fontSize: narrow.value ? 11 : 13 },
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
      axisLabel: { color: '#999', fontSize: narrow.value ? 10 : 12, interval: narrow.value ? 6 : 'auto' }
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999', fontSize: narrow.value ? 10 : 12 },
      splitLine: { lineStyle: { color: '#2a2a2a' } }
    },
    series: [{
      type: 'line',
      smooth: true,
      symbol: 'circle',
      symbolSize: narrow.value ? 6 : 8,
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
// 窄屏下左侧类目标签更易吃掉横向空间，故缩短截断长度并缩小字号，
// 否则 375px 屏上标签会把条形挤到几乎不可见。
const topPagesOption = computed(() => {
  const list = [...data.top_pages].reverse()
  const isNarrow = narrow.value
  const maxLen = isNarrow ? 8 : 14
  return {
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
    grid: { left: '3%', right: '8%', bottom: '3%', top: '3%', containLabel: true },
    xAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999', fontSize: isNarrow ? 10 : 12 },
      splitLine: { lineStyle: { color: '#2a2a2a' } }
    },
    yAxis: {
      type: 'category',
      data: list.map(v => trimLabel(v.page_name || v.page_url, maxLen)),
      axisLabel: { color: '#ccc', fontSize: isNarrow ? 10 : 12 },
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
      label: {
        show: true,
        position: 'right',
        color: '#aaa',
        fontSize: isNarrow ? 10 : 12
      }
    }]
  }
})

// 访问时段分布（0-23 点）
// 24 个类目在窄屏必须抽稀，否则横轴文字会连成一片。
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
      axisLabel: {
        color: '#999',
        fontSize: narrow.value ? 10 : 12,
        interval: narrow.value ? 5 : 3
      },
      axisLine: { lineStyle: { color: '#444' } }
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999', fontSize: narrow.value ? 10 : 12 },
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

// 近 30 日邮件发送趋势（已发出 / 失败 堆叠）
const mailTrendOption = computed(() => {
  const filled = fillLastNDaysMulti(data.mail_daily_30, 30, ['sent', 'failed'])
  const dates = filled.map(v => v.date.substring(5))
  return {
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
    legend: { top: 0, textStyle: { color: '#aaa' }, itemWidth: 12, itemHeight: 8 },
    grid: { left: '3%', right: '4%', bottom: '10%', top: '16%', containLabel: true },
    xAxis: {
      type: 'category',
      data: dates,
      axisLine: { lineStyle: { color: '#444' } },
      axisLabel: { color: '#999', fontSize: narrow.value ? 10 : 12, interval: narrow.value ? 6 : 'auto' }
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999', fontSize: narrow.value ? 10 : 12 },
      splitLine: { lineStyle: { color: '#2a2a2a' } }
    },
    series: [
      {
        name: '已发出',
        type: 'bar',
        stack: 'mail',
        barWidth: narrow.value ? '50%' : '40%',
        data: filled.map(v => v.sent),
        itemStyle: { color: '#27ae60' }
      },
      {
        name: '失败',
        type: 'bar',
        stack: 'mail',
        barWidth: narrow.value ? '50%' : '40%',
        data: filled.map(v => v.failed),
        itemStyle: { color: '#c0392b', borderRadius: [3, 3, 0, 0] }
      }
    ]
  }
})

// 邮箱验证状态（已验证 / 未验证 / 管理员豁免）
// 豁免角色不要求验证，单列一片以免混进「未验证」造成误判。
const verifyOption = computed(() => {
  const v = data.verify_stats || {}
  const unverified = Math.max(0, (v.need || 0) - (v.verified || 0))
  const items = [
    { name: '已验证', value: v.verified || 0 },
    { name: '未验证', value: unverified },
    { name: '管理员（豁免）', value: v.exempt || 0 }
  ].filter(d => d.value > 0)

  return {
    tooltip: { trigger: 'item' },
    legend: { bottom: 0, textStyle: { color: '#aaa', fontSize: narrow.value ? 11 : 12 } },
    color: ['#27ae60', '#C9A96E', '#8CB4C5'],
    series: [{
      type: 'pie',
      radius: ['45%', '72%'],
      center: ['50%', '44%'],
      avoidLabelOverlap: false,
      itemStyle: { borderRadius: 4, borderColor: 'transparent', borderWidth: 3 },
      label: { color: '#ccc', fontSize: narrow.value ? 11 : 13 },
      data: items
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

// 多序列版本：按 keys 逐列补零，供邮件发送趋势（sent/failed）使用
function fillLastNDaysMulti(list, days, keys) {
  const result = []
  const map = new Map((list || []).map(v => [v.date, v]))
  for (let i = days - 1; i >= 0; i--) {
    const d = new Date()
    d.setDate(d.getDate() - i)
    const dateStr = localDateStr(d)
    const src = map.get(dateStr) || {}
    const row = { date: dateStr }
    keys.forEach(k => { row[k] = parseInt(src[k]) || 0 })
    result.push(row)
  }
  return result
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await getDashboard()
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
    statList.value.forEach(item => {
      animateCount(item.key, data.stats[item.key] || 0)
    })
  } catch (e) {
    loadError.value = '加载仪表盘失败: ' + (e?.message || '网络异常')
    ElMessage.error(loadError.value)
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  narrowMq = window.matchMedia('(max-width: 768px)')
  narrow.value = narrowMq.matches
  narrowMq.addEventListener('change', onNarrowChange)
  load()
})

onUnmounted(() => {
  narrowMq?.removeEventListener('change', onNarrowChange)
})
</script>

<style scoped>
.page-title {
  font-size: 1.5rem;
  font-weight: 600;
  margin-bottom: 20px;
  color: var(--text);
}

.load-error {
  margin-bottom: 20px;
}

/* 分组小标题：把两段 KPI 分区，避免 12 张卡连成一片无从归因 */
.section-title {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0 0 12px;
  font-size: 0.95rem;
  font-weight: 600;
  color: var(--text);
}

.section-note {
  font-size: 0.72rem;
  font-weight: 400;
  color: var(--text-dim);
}

.stat-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 16px;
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

.stat-num.is-danger {
  color: #e07a5f;
}

.stat-label {
  font-size: 0.85rem;
  color: var(--text-dim);
  margin-top: 4px;
}

/* 今日增量/副说明。始终占位（含空值时），保证同一行卡片高度对齐 */
.stat-delta {
  min-height: 1.1em;
  margin-top: 3px;
  font-size: 0.68rem;
  line-height: 1.1;
  color: var(--text-dim);
}

.charts-row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
  gap: 20px;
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
  grid-template-columns: repeat(auto-fit, minmax(420px, 1fr));
  gap: 20px;
  margin-bottom: 20px;
}

.data-tip {
  margin: -8px 0 20px;
  font-size: 0.75rem;
  color: var(--text-dim);
}

.chart-title-line {
  font-size: 0.95rem;
}

.click-yes {
  color: #27ae60;
}

.click-no {
  color: var(--text-dim);
}

.mob-inline-note {
  margin: 6px 0 0;
  font-size: 11.5px;
  color: #e0a458;
}

/* ================= 窄屏（手机） ================= */
@media (max-width: 768px) {
  .page-title {
    font-size: 1.2rem;
    margin-bottom: 14px;
  }

  .section-title {
    font-size: 0.88rem;
    margin-bottom: 10px;
  }

  /* KPI 高密度 3 列小卡（窄屏宽裕可读） */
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
    letter-spacing: -0.01em;
  }

  .stat-label {
    font-size: 0.72rem;
    margin-top: 3px;
  }

  /* 0.62rem 实测约 9.9px，作为 KPI 副标已偏小，抬到 0.64rem */
  .stat-delta {
    font-size: 0.64rem;
  }

  .charts-row {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    margin-bottom: 12px;
  }

  .chart-box {
    height: 230px;
  }

  /* 热门页面 TOP10 是横向条形、共 10 行；沿用 230px 时每行不足 20px，
     类目标签与数值会互相压叠，故单独给足高度保证可读 */
  .chart-box--top {
    height: 320px;
  }

  .panel-row {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    margin-bottom: 12px;
  }

  .data-tip {
    margin: -2px 0 14px;
    font-size: 0.68rem;
    line-height: 1.5;
  }

  .section-note {
    font-size: 0.66rem;
  }
}

/* ===== 更窄屏精细档（≤480px，主流手机竖屏） =====
   只再压内边距与图表高度；字号沿用 768 档 —— 实测再降一档后
   KPI 标签仅约 10px、副标约 8.7px，已低于可读下限，得不偿失。 */
@media (max-width: 480px) {
  .stat-card {
    padding: 10px 3px 9px;
  }

  .stat-icon {
    /* el-icon 的 :size 会写成内联 font-size，普通规则覆盖不掉，只能提权 */
    font-size: 22px !important;
    margin-bottom: 4px;
  }

  .chart-box {
    height: 210px;
  }

  .chart-box--top {
    height: 340px;
  }

  .chart-title-line {
    font-size: 0.88rem;
  }
}

/* ===== 极窄屏（≤360px，老机型/小屏） ===== */
@media (max-width: 360px) {
  .stat-cards {
    /* 3 列时每卡不足 100px，长标签（如「邮件发送总量」）会被压到换行，
       改为 2 列换取可读性 */
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .stat-num {
    font-size: 1.05rem;
  }

  .chart-box {
    height: 190px;
  }

  .chart-box--top {
    height: 360px;
  }
}
</style>
