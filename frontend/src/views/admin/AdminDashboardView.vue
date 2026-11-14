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

      <div class="charts-row">
        <el-card class="chart-card" shadow="never">
          <template #header>
            <span class="chart-title-line">访客来源分布（近 30 日）</span>
          </template>
          <v-chart class="chart-box" :option="sourcesOption" autoresize />
        </el-card>
        <el-card class="chart-card" shadow="never">
          <template #header>
            <span class="chart-title-line">内容增长趋势（近 30 日）</span>
          </template>
          <v-chart class="chart-box" :option="contentTrendOption" autoresize />
        </el-card>
      </div>

      <p class="data-tip">
        访问统计口径：全站浏览流（visit_logs，含未登录访客）；PV 为页面浏览次数，UV 按访客标识去重。
        <template v-if="!data.visits_ready">（visit_logs 表尚未迁移，访问统计暂不可用）</template>
      </p>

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

      <!-- ================= AI 调用用量 =================
           依赖 ai_usage 表；未迁移时整块隐藏（ai_ready=false），不显示空壳图表。
           prompt_cached_tokens / cache_hit 两列（P2-3 / P2-4）若尚未补列，
           对应指标显示为 0 并给出说明，不影响其余指标。 -->
      <template v-if="data.ai_ready">
        <h2 class="section-title">
          AI 调用用量
          <span v-if="aiSectionNote" class="section-note">{{ aiSectionNote }}</span>
        </h2>

        <div v-loading="loading" class="stat-cards">
          <div v-for="item in aiStatList" :key="item.key" class="stat-card">
            <el-icon class="stat-icon" :size="28"><component :is="item.icon" /></el-icon>
            <div class="stat-num" :class="{ 'is-danger': item.tone === 'danger' }">{{ item.value }}</div>
            <div class="stat-label">{{ item.label }}</div>
            <div class="stat-delta">{{ item.delta }}</div>
          </div>
        </div>

        <div v-if="aiHasData" class="charts-row">
          <el-card class="chart-card" shadow="never">
            <template #header>
              <span class="chart-title-line">场景调用分布</span>
            </template>
            <v-chart class="chart-box" :option="aiSceneOption" autoresize />
          </el-card>
          <el-card class="chart-card" shadow="never">
            <template #header>
              <span class="chart-title-line">近 30 日 token 趋势</span>
            </template>
            <v-chart class="chart-box" :option="aiTrendOption" autoresize />
          </el-card>
        </div>

        <div v-if="aiHasData" class="charts-row">
          <el-card class="chart-card" shadow="never">
            <template #header>
              <span class="chart-title-line">上游响应耗时分桶</span>
              <span class="section-note">排除本地缓存命中，仅统计实际调用上游的请求</span>
            </template>
            <v-chart class="chart-box" :option="aiLatencyOption" autoresize />
          </el-card>
        </div>
        <el-empty v-else description="暂无 AI 调用记录" />

        <!-- 场景明细：饼图只能看占比，这里补上「哪个场景在花钱」的绝对量 -->
        <el-card v-if="aiHasData" class="panel-card" shadow="never">
          <template #header>
            <span>场景明细</span>
            <span class="section-note">按输入 token 倒序（即主要开销优先级）</span>
          </template>

          <el-table :data="data.ai_scene_dist" size="small" stripe class="desk-table">
            <el-table-column label="场景" width="120">
              <template #default="{ row }">
                <el-tag size="small" :type="aiSceneTagType(row.scene)">{{ aiSceneLabel(row.scene) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column prop="cnt" label="调用" width="80" />
            <el-table-column label="本地缓存命中" width="120">
              <template #default="{ row }">
                <span :class="Number(row.hits) > 0 ? 'click-yes' : 'click-no'">
                  {{ Number(row.hits) > 0 ? `${row.hits} 次` : '—' }}
                </span>
              </template>
            </el-table-column>
            <el-table-column label="输入 token" width="150">
              <template #default="{ row }">
                <span>{{ fmtTokens(realInputOf(row)) }}</span>
                <span v-if="Number(row.ctx_cached) > 0" class="mob-inline-note">
                  （含缓存 {{ fmtTokens(row.ctx_cached) }}）
                </span>
              </template>
            </el-table-column>
            <el-table-column label="输出 token" width="120">
              <template #default="{ row }">{{ fmtTokens(row.reply_tokens) }}</template>
            </el-table-column>
            <el-table-column label="失败" width="80">
              <template #default="{ row }">
                <span :class="Number(row.failed) > 0 ? 'click-no' : 'click-yes'">
                  {{ Number(row.failed) > 0 ? row.failed : '—' }}
                </span>
              </template>
            </el-table-column>
          </el-table>

          <div class="mob-cards">
            <article v-for="row in data.ai_scene_dist" :key="row.scene" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar"><el-icon><Histogram /></el-icon></div>
                <div class="mob-main">
                  <p class="mob-name mob-name--single">{{ aiSceneLabel(row.scene) }}</p>
                  <div class="mob-tags">
                    <el-tag size="small" :type="aiSceneTagType(row.scene)">{{ row.scene }}</el-tag>
                    <el-tag size="small" type="info">{{ row.cnt }} 次调用</el-tag>
                    <el-tag v-if="Number(row.hits) > 0" size="small" type="success">
                      缓存命中 {{ row.hits }} 次
                    </el-tag>
                    <el-tag v-if="Number(row.failed) > 0" size="small" type="danger">
                      失败 {{ row.failed }} 次
                    </el-tag>
                  </div>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field">
                  <label>输入 token</label>
                  <span>{{ fmtTokens(realInputOf(row)) }}</span>
                </div>
                <div class="mob-field">
                  <label>输出 token</label>
                  <span>{{ fmtTokens(row.reply_tokens) }}</span>
                </div>
              </div>
            </article>
          </div>
        </el-card>

        <p class="data-tip">
          token 口径：输入含「按全价计费」与「命中上下文缓存」两部分，后者约按 1/10 计价，
          故真实计费输入 = 输入总量 − 上下文缓存命中量。本地响应缓存命中的请求未调用上游，
          其 token 不计入，平均耗时也已排除这些请求。统计不含对话正文。
        </p>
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
            <el-table-column label="用户">
              <template #default="{ row }">
                <span v-if="row.is_login">{{ row.nickname }}</span>
                <span v-else style="color: var(--text-dim)">访客</span>
              </template>
            </el-table-column>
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
                  <p class="mob-sub">{{ row.is_login ? row.nickname : '访客' }}</p>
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

<script setup lang="ts">
import { reactive, ref, computed, onMounted, onUnmounted } from 'vue'
import type { Component } from 'vue'
import { ElMessage } from 'element-plus'
import {
  User, UserFilled, View, Timer, Picture, ChatDotRound,
  Message, Promotion, CircleClose, Pointer, TrendCharts, CircleCheck,
  DataLine, Odometer, Histogram, Lightning
} from '@element-plus/icons-vue'
import { use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'
import { PieChart, LineChart, BarChart } from 'echarts/charts'
import {
  TooltipComponent, LegendComponent, GridComponent,
  TitleComponent
} from 'echarts/components'
import VChart from 'vue-echarts'
import { useAdminApi } from '@/api/admin'
import {
  mailPurposeLabel,
  mailPurposeTagType,
  mailStatusLabel,
  mailStatusTagType,
  mailClickResultLabel
} from '@/constants/mailLogs'
import type { MailLogLabelRow } from '@/constants/mailLogs'
import { aiSceneLabel, aiSceneTagType, fmtTokens } from '@/constants/aiUsage'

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

interface StatRow {
  total_users?: number
  admin_count?: number
  total_visits?: number
  uv_total?: number
  today_visits?: number
  uv_today?: number
  total_artworks?: number
  today_artworks?: number
  total_comments?: number
  today_comments?: number
}

/** KPI 卡片可动画的字段（animated 的键集合） */
type StatKey =
  | 'total_users'
  | 'admin_count'
  | 'total_visits'
  | 'uv_total'
  | 'today_visits'
  | 'uv_today'
  | 'total_artworks'
  | 'total_comments'

interface RoleDistRow {
  role?: string
  cnt?: string | number
}

interface DailyRow {
  date?: string
  pv?: string | number
  uv?: string | number
}

interface TopPageRow {
  page_name?: string
  page_url?: string
  cnt?: string | number
}

interface HourlyRow {
  hour?: string
  cnt?: string
}

interface SourceRow {
  src?: string
  cnt?: string | number
}

interface ContentDailyRow {
  date?: string
  artworks?: string | number
  comments?: string | number
}

interface AiSceneRow {
  scene: string
  cnt?: string | number
  hits?: string | number
  ctx_cached?: string | number
  prompt_tokens?: string | number
  reply_tokens?: string | number
  failed?: string | number
}

/** 后端「近 30 日」补零后的行，键随调用方传入（calls / prompt_tokens / sent …） */
type DailyPointRow = Record<string, string | number>

interface LatencyBucketRow {
  label?: string
  cnt?: string | number
}

interface MailStats {
  total: number
  sent: number
  failed: number
  pending: number
  today: number
  clicked: number
  click_rate: number
}

interface VerifyStats {
  need: number
  verified: number
  exempt: number
  rate: number
}

interface AiStats {
  total: number
  today: number
  failed: number
  ok_rate: number
  cache_hits: number
  cache_hit_rate: number
  upstream_calls: number
  avg_upstream_ms: number
  prompt_tokens: number
  prompt_cached_tokens: number
  real_input_tokens: number
  ctx_cache_hit_rate: number
  reply_tokens: number
}

interface RecentUserRow {
  id?: number
  username?: string
  nickname?: string
  role?: string
  created_at?: string
}

interface RecentVisitRow {
  is_login?: boolean
  nickname?: string
  page_name?: string
  page_url?: string
  visited_at?: string
}

interface RecentMailRow extends MailLogLabelRow {
  id?: number
  email?: string
  click_count: number
  last_click_result?: string
  sent_at?: string
  created_at?: string
}

interface RecentLogRow {
  admin_name?: string
  action?: string
  created_at?: string
}

interface DashboardData {
  stats: StatRow
  role_dist: RoleDistRow[]
  daily_30: DailyRow[]
  top_pages: TopPageRow[]
  hourly_dist: HourlyRow[]
  recent_users: RecentUserRow[]
  recent_visits: RecentVisitRow[]
  recent_logs: RecentLogRow[]
  mail_stats: MailStats
  mail_daily_30: DailyPointRow[]
  recent_mails: RecentMailRow[]
  verify_stats: VerifyStats
  mail_ready: boolean
  email_verified_ready: boolean
  ai_stats: AiStats
  ai_scene_dist: AiSceneRow[]
  ai_daily_30: DailyPointRow[]
  ai_ready: boolean
  ai_ctx_cache_ready: boolean
  ai_cache_hit_ready: boolean
  visits_ready: boolean
  sources: SourceRow[]
  content_daily_30: ContentDailyRow[]
  ai_latency_buckets: LatencyBucketRow[]
}

const { getDashboard } = useAdminApi()
const loading = ref(false)
const loadError = ref('')

const data = reactive<DashboardData>({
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
  email_verified_ready: false,
  // AI 调用用量（P2-5，后端表/列未迁移时保持默认值，整块隐藏）
  ai_stats: {
    total: 0, today: 0, failed: 0, ok_rate: 0,
    cache_hits: 0, cache_hit_rate: 0,
    upstream_calls: 0, avg_upstream_ms: 0,
    prompt_tokens: 0, prompt_cached_tokens: 0, real_input_tokens: 0,
    ctx_cache_hit_rate: 0, reply_tokens: 0
  },
  ai_scene_dist: [],
  ai_daily_30: [],
  ai_ready: false,
  ai_ctx_cache_ready: false,
  ai_cache_hit_ready: false,
  // 全站访问统计（visit_logs 含匿名访客）
  visits_ready: false,
  sources: [],
  content_daily_30: [],
  ai_latency_buckets: []
})

const animated = reactive<Record<StatKey, number>>({
  total_users: 0,
  admin_count: 0,
  total_visits: 0,
  uv_total: 0,
  today_visits: 0,
  uv_today: 0,
  total_artworks: 0,
  total_comments: 0
})

// ---- 窄屏标记 ----
// 图表文字/标签密度需按屏宽收缩，而 echarts 的 autoresize 只重算画布尺寸、
// 不会改字号，故这里用 matchMedia 同步一个响应式标记供 option 消费。
const narrow = ref(false)
let narrowMq: MediaQueryList | null = null
function onNarrowChange(e: MediaQueryListEvent): void {
  narrow.value = e.matches
}

/** 站点 KPI 卡片 */
interface StatCardItem {
  key: StatKey
  label: string
  icon: Component
  delta: string
}

// ---- 站点 KPI（含今日增量，消费后端 today_artworks / today_comments） ----
const statList = computed<StatCardItem[]>(() => [
  { key: 'total_users', label: '用户总数', icon: User, delta: '' },
  { key: 'admin_count', label: '管理员', icon: UserFilled, delta: '' },
  { key: 'total_visits', label: '总访问量(PV)', icon: View, delta: '' },
  { key: 'uv_today', label: '今日访客(UV)', icon: Timer, delta: '' },
  {
    key: 'total_artworks',
    label: '作品总数',
    icon: Picture,
    delta: Number(data.stats.today_artworks) > 0 ? `今日 +${data.stats.today_artworks}` : ''
  },
  {
    key: 'total_comments',
    label: '评论总数',
    icon: ChatDotRound,
    delta: Number(data.stats.today_comments) > 0 ? `今日 +${data.stats.today_comments}` : ''
  }
])

// 六项基础统计全为 0 时视为后端无有效数据，展示空状态
const showEmpty = computed(
  () => !loading.value && !loadError.value && !statList.value.some((i) => data.stats[i.key])
)

// ---- 邮件与邮箱验证 KPI ----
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

// ---- AI 调用用量（P2-5） ----
const aiHasData = computed(() => Number(data.ai_stats?.total) > 0)

// 老库尚未补列时，明确告知哪些指标暂不可用，而不是让用户对着 0 猜
const aiSectionNote = computed(() => {
  const missing = []
  if (!data.ai_ctx_cache_ready) missing.push('上下文缓存命中额（prompt_cached_tokens）')
  if (!data.ai_cache_hit_ready) missing.push('本地缓存命中（cache_hit）')
  if (!missing.length) return ''
  return `${missing.join('、')} 列尚未迁移，相关指标暂显示为 0`
})

/** 单场景的「按全价计费输入」= 输入总量 − 上下文缓存命中量 */
function realInputOf(row?: AiSceneRow | null): number {
  return Math.max(0, Number(row?.prompt_tokens || 0) - Number(row?.ctx_cached || 0))
}

const aiStatList = computed(() => {
  const s = data.ai_stats || {}
  const replyTok = Number(s.reply_tokens || 0)
  const realIn = Number(s.real_input_tokens || 0)
  return [
    {
      key: 'ai_total',
      label: '累计调用',
      icon: DataLine,
      value: fmtInt(s.total),
      delta: Number(s.today) > 0 ? `今日 +${s.today}` : '',
      tone: ''
    },
    {
      key: 'ai_cache_hit_rate',
      label: '本地缓存命中率',
      icon: Odometer,
      value: fmtPct(s.cache_hit_rate),
      delta: Number(s.cache_hits) > 0 ? `${s.cache_hits}/${s.total} 次未调用上游` : '暂无命中',
      tone: ''
    },
    {
      key: 'ai_ok_rate',
      label: '调用成功率',
      icon: CircleCheck,
      value: fmtPct(s.ok_rate),
      delta: Number(s.failed) > 0 ? `${s.failed} 次失败` : '',
      // 失败率偏高需排查上游；上限 100 时无告警
      tone: Number(s.total) > 0 && Number(s.ok_rate) < 95 ? 'danger' : ''
    },
    {
      key: 'ai_latency',
      label: '平均上游耗时',
      icon: Timer,
      value: `${fmtInt(s.avg_upstream_ms)} ms`,
      delta: Number(s.cache_hits) > 0 ? `已排除 ${s.cache_hits} 次缓存命中` : '',
      tone: ''
    },
    {
      key: 'ai_real_input',
      label: '计费输入 token',
      icon: Lightning,
      value: fmtTokens(realIn),
      delta: Number(s.ctx_cache_hit_rate) > 0
        ? `上下文缓存命中 ${fmtPct(s.ctx_cache_hit_rate)}`
        : '',
      tone: ''
    },
    {
      key: 'ai_reply',
      label: '输出 token',
      icon: Histogram,
      value: fmtTokens(replyTok),
      // 输入输出比是判断成本结构的直观指标（本项目输入侧占绝对多数）
      delta: replyTok > 0 ? `输入输出比 ${Math.round(realIn / replyTok)}:1` : '',
      tone: ''
    }
  ]
})

const aiSceneOption = computed(() => {
  const list = data.ai_scene_dist || []
  return {
    tooltip: {
      trigger: 'item',
      // 饼图只看占比不够，tooltip 里补上 token 与缓存命中，便于判断开销来源
      formatter: (p: { dataIndex: number; name: string }): string => {
        const row = list[p.dataIndex] || {}
        const real = Math.max(0, Number(row.prompt_tokens || 0) - Number(row.ctx_cached || 0))
        return `${p.name}<br/>调用 ${row.cnt || 0} 次<br/>` +
          `计费输入 ${fmtTokens(real)} token<br/>` +
          `输出 ${fmtTokens(row.reply_tokens)} token`
      }
    },
    legend: { bottom: 0, textStyle: { color: '#aaa', fontSize: narrow.value ? 11 : 12 } },
    color: ['#3498db', '#8CB4C5', '#27ae60', '#f39c12', '#9b59b6', '#C9A96E'],
    series: [{
      type: 'pie',
      radius: ['45%', '72%'],
      center: ['50%', '44%'],
      avoidLabelOverlap: false,
      itemStyle: { borderRadius: 4, borderColor: 'transparent', borderWidth: 3 },
      label: { color: '#ccc', fontSize: narrow.value ? 11 : 13 },
      data: list.map(r => ({ name: aiSceneLabel(r.scene), value: Number(r.cnt) || 0 }))
    }]
  }
})

// 近 30 日 token 趋势：把「输入」拆成全价与缓存命中两段，
// 使图表本身就能体现 P2-3 的省钱效果（缓存段约按 1/10 计价）。
const aiTrendOption = computed(() => {
  const filled = fillLastNDaysMulti(data.ai_daily_30, 30,
    ['calls', 'prompt_tokens', 'ctx_cached', 'reply_tokens'])
  const dates = filled.map(v => String(v.date).substring(5))
  const fullPrice = filled.map(v => Math.max(0, Number(v.prompt_tokens) - Number(v.ctx_cached)))
  const ctxCached = filled.map(v => Number(v.ctx_cached))
  const reply = filled.map(v => Number(v.reply_tokens))
  return {
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
    legend: { top: 0, textStyle: { color: '#aaa', fontSize: narrow.value ? 10 : 12 }, itemWidth: 12, itemHeight: 8 },
    grid: { left: '3%', right: '4%', bottom: '10%', top: '18%', containLabel: true },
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
        name: '输入·全价',
        type: 'bar',
        stack: 'tok',
        barWidth: narrow.value ? '50%' : '40%',
        data: fullPrice,
        itemStyle: { color: '#3498db' }
      },
      {
        name: '输入·上下文缓存',
        type: 'bar',
        stack: 'tok',
        barWidth: narrow.value ? '50%' : '40%',
        data: ctxCached,
        itemStyle: { color: '#8CB4C5' }
      },
      {
        name: '输出',
        type: 'bar',
        stack: 'tok',
        barWidth: narrow.value ? '50%' : '40%',
        data: reply,
        itemStyle: { color: '#27ae60', borderRadius: [3, 3, 0, 0] }
      }
    ]
  }
})

function fmtInt(n: unknown): string {
  const num = Number(n)
  return Number.isFinite(num) ? String(num) : '0'
}

function fmtPct(n: unknown): string {
  const num = Number(n)
  if (!Number.isFinite(num)) return '0%'
  // 整数不带小数位，小数保留一位（后端已 round 到 1 位）
  return `${Number.isInteger(num) ? num : num.toFixed(1)}%`
}

function initial(name?: string | null): string {
  const s = String(name || '').trim()
  return s ? s.charAt(0).toUpperCase() : '·'
}

function roleName(role?: string): string {
  const map: Record<string, string> = {
    super_admin: '超级管理员',
    admin: '管理员',
    observer: '观察者',
    user: '普通用户'
  }
  return map[role || ''] || role || ''
}

function roleTagType(role?: string): string {
  if (role === 'super_admin') return 'danger'
  if (role === 'admin') return 'warning'
  if (role === 'observer') return 'info'
  return ''
}

function animateCount(key: StatKey, target: number): void {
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
      data: dist.map(r => ({ name: roleName(r.role), value: parseInt(String(r.cnt ?? ''), 10) || 0 }))
    }]
  }
})

// 近 30 日全站访问趋势：PV / UV 双序列。
// 后端已按本地日期轴补齐 30 天，前端直接消费，不再前端补零（避免 UTC 跨天偏差）。
const dailyOption = computed(() => {
  const rows = data.daily_30 || []
  const dates = rows.map(v => String(v.date || '').substring(5))
  const pv = rows.map(v => Number(v.pv) || 0)
  const uv = rows.map(v => Number(v.uv) || 0)
  return {
    tooltip: { trigger: 'axis' },
    legend: { top: 0, textStyle: { color: '#aaa', fontSize: narrow.value ? 10 : 12 }, itemWidth: 12, itemHeight: 8 },
    grid: { left: '3%', right: '4%', bottom: '10%', top: '16%', containLabel: true },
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
    series: [
      {
        name: 'PV',
        type: 'line',
        smooth: true,
        symbol: 'circle',
        symbolSize: narrow.value ? 6 : 8,
        data: pv,
        lineStyle: { width: 3, color: '#3498db' },
        itemStyle: { color: '#3498db' },
        areaStyle: {
          color: {
            type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
            colorStops: [
              { offset: 0, color: 'rgba(52,152,219,0.30)' },
              { offset: 1, color: 'rgba(52,152,219,0.02)' }
            ]
          }
        }
      },
      {
        name: 'UV',
        type: 'line',
        smooth: true,
        symbol: 'circle',
        symbolSize: narrow.value ? 6 : 8,
        data: uv,
        lineStyle: { width: 3, color: '#f39c12' },
        itemStyle: { color: '#f39c12' }
      }
    ]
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
  const map = new Map<number, number>(
    data.hourly_dist.map((v): [number, number] => [Number(v.hour), Number(v.cnt) || 0])
  )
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

// 访客来源分布（近 30 日）：直接 / 站内 / 站外
const sourcesOption = computed(() => {
  const list = data.sources || []
  const labelMap: Record<string, string> = { direct: '直接访问', internal: '站内跳转', external: '站外来源' }
  const colorMap: Record<string, string> = { direct: '#3498db', internal: '#27ae60', external: '#f39c12' }
  // 不能命名为 data：会遮蔽外层同名 reactive，前面的 data.sources 会命中 TDZ
  const pieData = list.map(r => ({
    name: labelMap[r.src || ''] || r.src,
    value: Number(r.cnt) || 0,
    itemStyle: { color: colorMap[r.src || ''] }
  }))
  return {
    tooltip: { trigger: 'item', formatter: '{b}: {c} ({d}%)' },
    legend: { bottom: 0, textStyle: { color: '#aaa', fontSize: narrow.value ? 11 : 12 } },
    series: [{
      type: 'pie',
      radius: ['45%', '72%'],
      center: ['50%', '44%'],
      avoidLabelOverlap: false,
      itemStyle: { borderRadius: 4, borderColor: 'transparent', borderWidth: 3 },
      label: { color: '#ccc', fontSize: narrow.value ? 11 : 13 },
      data: pieData
    }]
  }
})

// 内容增长趋势（近 30 日）：作品 / 评论 双折线
const contentTrendOption = computed(() => {
  const rows = data.content_daily_30 || []
  const dates = rows.map(v => String(v.date || '').substring(5))
  const artworks = rows.map(v => Number(v.artworks) || 0)
  const comments = rows.map(v => Number(v.comments) || 0)
  return {
    tooltip: { trigger: 'axis' },
    legend: { top: 0, textStyle: { color: '#aaa', fontSize: narrow.value ? 10 : 12 }, itemWidth: 12, itemHeight: 8 },
    grid: { left: '3%', right: '4%', bottom: '10%', top: '16%', containLabel: true },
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
    series: [
      {
        name: '作品',
        type: 'line',
        smooth: true,
        symbol: 'circle',
        symbolSize: narrow.value ? 6 : 8,
        data: artworks,
        lineStyle: { width: 3, color: '#3498db' },
        itemStyle: { color: '#3498db' }
      },
      {
        name: '评论',
        type: 'line',
        smooth: true,
        symbol: 'circle',
        symbolSize: narrow.value ? 6 : 8,
        data: comments,
        lineStyle: { width: 3, color: '#27ae60' },
        itemStyle: { color: '#27ae60' }
      }
    ]
  }
})

// AI 上游耗时分桶（排除本地缓存命中）
const aiLatencyOption = computed(() => {
  const list = data.ai_latency_buckets || []
  return {
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
    grid: { left: '3%', right: '8%', bottom: '8%', top: '8%', containLabel: true },
    xAxis: {
      type: 'category',
      data: list.map(v => v.label),
      axisLine: { lineStyle: { color: '#444' } },
      axisLabel: { color: '#ccc', fontSize: narrow.value ? 10 : 12 }
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: '#999', fontSize: narrow.value ? 10 : 12 },
      splitLine: { lineStyle: { color: '#2a2a2a' } }
    },
    series: [{
      type: 'bar',
      data: list.map(v => Number(v.cnt) || 0),
      barWidth: '55%',
      itemStyle: {
        borderRadius: [3, 3, 0, 0],
        color: {
          type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
          colorStops: [
            { offset: 0, color: '#9b59b6' },
            { offset: 1, color: '#8CB4C5' }
          ]
        }
      },
      label: {
        show: true,
        position: 'top',
        color: '#aaa',
        fontSize: narrow.value ? 10 : 12
      }
    }]
  }
})

// 近 30 日邮件发送趋势（已发出 / 失败 堆叠）
const mailTrendOption = computed(() => {
  const filled = fillLastNDaysMulti(data.mail_daily_30, 30, ['sent', 'failed'])
  const dates = filled.map(v => String(v.date).substring(5))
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

function trimLabel(text: string | null | undefined, max: number): string {
  const s = String(text || '未知页面')
  return s.length > max ? s.slice(0, max) + '…' : s
}

// 按本地时区补齐最近 N 天（避免 toISOString 的 UTC 偏差导致跨天错位）
function localDateStr(d: Date): string {
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

// 多序列版本：按 keys 逐列补零，供邮件发送趋势（sent/failed）使用
function fillLastNDaysMulti(list: DailyPointRow[] | undefined, days: number, keys: readonly string[]): DailyPointRow[] {
  const result: DailyPointRow[] = []
  const map = new Map<string, DailyPointRow>((list || []).map(v => [String(v.date ?? ''), v]))
  for (let i = days - 1; i >= 0; i--) {
    const d = new Date()
    d.setDate(d.getDate() - i)
    const dateStr = localDateStr(d)
    const src = map.get(dateStr) || {}
    const row: DailyPointRow = { date: dateStr }
    keys.forEach(k => { row[k] = parseInt(String(src[k] ?? '')) || 0 })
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
    const message = e instanceof Error && e.message ? e.message : '网络异常'
    loadError.value = '加载仪表盘失败: ' + message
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
