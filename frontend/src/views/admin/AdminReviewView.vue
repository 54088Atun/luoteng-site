<template>
  <div class="admin-review">
    <div class="page-title-row">
      <h1 class="page-title">投稿审核</h1>
    </div>
    <p class="page-hint">AI 自动判定色情/赌博/毒品等违规内容；文本放行但带图作品会转人工复核。</p>

    <!-- 状态统计条 -->
    <div class="stat-bar card">
      <button
        v-for="card in STATUS_CARDS"
        :key="card.status"
        type="button"
        class="stat-chip"
        :class="{ active: query.status === card.status }"
        @click="setStatusFilter(card.status)"
      >
        <span class="stat-num">{{ counts[card.countKey] ?? 0 }}</span>
        <span class="stat-label">{{ card.label }}</span>
      </button>
    </div>

    <div class="toolbar card">
      <el-select v-model="query.type" placeholder="全部类型" class="type-select" clearable>
        <el-option label="全部类型" value="" />
        <el-option label="作品" value="artwork" />
        <el-option label="外链小页面" value="mini" />
      </el-select>
      <el-select v-model="query.status" placeholder="全部状态" class="status-select" clearable @change="handleSearch">
        <el-option label="全部状态" value="" />
        <el-option label="待人工" value="manual" />
        <el-option label="待处理" value="pending" />
        <el-option label="已通过" value="approved" />
        <el-option label="已驳回" value="rejected" />
        <el-option label="回收站" value="draft" />
      </el-select>
      <el-input
        v-model="query.q"
        placeholder="搜索标题/投稿人..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-button type="primary" @click="handleSearch">搜索</el-button>
      <el-button @click="handleReset">重置</el-button>
    </div>

    <div class="card">
      <el-table
        v-loading="loading"
        :data="items"
        stripe
        style="width: 100%"
        class="desk-table"
      >
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column label="类型" width="86" align="center">
          <template #default="{ row }">
            <el-tag :type="row.type === 'mini' ? 'warning' : 'primary'" effect="plain" size="small">
              {{ row.type === 'mini' ? '外链' : '作品' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="title" label="标题" min-width="160" show-overflow-tooltip />
        <el-table-column label="投稿人" min-width="140">
          <template #default="{ row }">
            <div class="cell-user">
              <span class="u-nick">{{ row.nickname || row.username || '—' }}</span>
              <span v-if="row.nickname && row.username && row.nickname !== row.username" class="u-name">
                @{{ row.username }}
              </span>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="96" align="center">
          <template #default="{ row }">
            <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="原因/备注" min-width="150">
          <template #default="{ row }">
            <el-tooltip
              :content="row.review_reason || ''"
              placement="top"
              :disabled="!row.review_reason"
            >
              <span class="content-summary">{{ row.review_reason ? summary(row.review_reason) : '—' }}</span>
            </el-tooltip>
          </template>
        </el-table-column>
        <!-- AI 图片预筛（P2-2）：仅作参考标记，不代表放行依据 -->
        <el-table-column label="图片预筛" width="112" align="center">
          <template #default="{ row }">
            <el-tooltip
              :content="itemPrescreen(row)?.summary || ''"
              placement="top"
              :disabled="!itemPrescreen(row)?.summary"
            >
              <el-tag
                v-if="itemPrescreen(row)"
                :type="prescreenType(itemPrescreen(row).verdict)"
                size="small"
                :effect="itemPrescreen(row).verdict === 'suspicious' ? 'dark' : 'light'"
              >
                {{ prescreenLabel(itemPrescreen(row).verdict) }}
              </el-tag>
              <span v-else class="cell-none">—</span>
            </el-tooltip>
          </template>
        </el-table-column>
        <el-table-column prop="created_at" label="提交时间" width="168" />
        <el-table-column label="操作" width="180" fixed="right">
          <template #default="{ row }">
            <el-button v-if="!auth.isObserver" link type="primary" size="small" @click="openReview(row)">审核</el-button>
            <el-button v-else link type="primary" size="small" @click="openReview(row)">查看</el-button>
            <el-button v-if="!auth.isObserver" link type="danger" size="small" @click="confirmDeleteRow(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="items.length">
          <article v-for="row in items" :key="row.id" class="mob-card">
            <div class="mob-head">
              <div class="mob-avatar">{{ row.type === 'mini' ? '🔗' : '🖼️' }}</div>
              <div class="mob-main">
                <p class="mob-name mob-name--single">{{ row.title }}</p>
                <div class="mob-tags">
                  <span class="mob-tag">{{ row.type === 'mini' ? '外链' : '作品' }}</span>
                  <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
                  <el-tag
                    v-if="itemPrescreen(row)"
                    :type="prescreenType(itemPrescreen(row).verdict)"
                    :effect="itemPrescreen(row).verdict === 'suspicious' ? 'dark' : 'light'"
                    size="small"
                  >
                    图筛：{{ prescreenLabel(itemPrescreen(row).verdict) }}
                  </el-tag>
                </div>
              </div>
            </div>
            <div class="mob-fields">
              <div class="mob-field">
                <label>投稿人</label>
                <span>{{ row.nickname || row.username || '—' }}</span>
              </div>
              <div class="mob-field">
                <label>提交时间</label>
                <span>{{ row.created_at }}</span>
              </div>
              <div v-if="row.review_reason" class="mob-field">
                <label>原因/备注</label>
                <span>{{ row.review_reason }}</span>
              </div>
            </div>
            <div v-if="!auth.isObserver" class="mob-actions mob-actions--2">
              <button type="button" class="mob-action mob-action--primary" @click="openReview(row)">审核</button>
              <button type="button" class="mob-action mob-action--danger" @click="confirmDeleteRow(row)">删除</button>
            </div>
            <div v-else class="mob-actions mob-actions--2">
              <button type="button" class="mob-action" @click="openReview(row)">查看</button>
            </div>
          </article>
        </template>
        <div v-else class="mob-empty">暂无投稿</div>
      </div>

      <div class="pagination-row">
        <el-pagination
          v-model:current-page="query.page"
          :page-size="perPage"
          :total="total"
          :pager-count="7"
          layout="prev, pager, next, jumper"
          background
          @current-change="loadData"
        />
        <span class="page-info">共 {{ totalPages }} 页</span>
      </div>
    </div>

    <!-- 审核详情 -->
    <el-dialog
      v-model="dialogVisible"
      title="投稿审核详情"
      width="760px"
      :close-on-click-modal="false"
      destroy-on-close
    >
      <div v-loading="detailLoading" class="detail-body">
        <template v-if="cur">
          <!-- 顶部：标题 + 状态 + 投稿人 -->
          <div class="d-head">
            <div class="d-title-row">
              <h3 class="d-title">{{ cur.title }}</h3>
              <el-tag :type="statusType(cur.status)" size="small">{{ statusLabel(cur.status) }}</el-tag>
            </div>
            <div class="d-meta">
              <el-avatar :size="28" :src="curAvatarSrc" class="d-avatar">
                {{ (cur.nickname || cur.username || '?').trim().charAt(0).toUpperCase() }}
              </el-avatar>
              <span class="d-user">{{ cur.nickname || cur.username || '未知用户' }}</span>
              <span v-if="cur.username" class="d-uname">@{{ cur.username }}</span>
              <span class="d-dot">·</span>
              <span class="d-time">提交 {{ cur.created_at || '—' }}</span>
            </div>
            <div v-if="cur.reviewed_at" class="d-meta d-meta--sub">
              <span class="d-time">处理 {{ cur.reviewed_at }}</span>
            </div>
          </div>

          <!-- 内容区（按类型渲染） -->
          <template v-if="cur.type === 'artwork'">
            <div v-if="payload.title || payload.category" class="d-row">
              <label class="d-label">标题</label>
              <div class="d-value">
                <span>{{ payload.title || '—' }}</span>
                <el-tag v-if="payload.category" effect="plain" size="small" class="d-cat">{{ payload.category }}</el-tag>
              </div>
            </div>
            <div v-if="payload.tags && payload.tags.length" class="d-row">
              <label class="d-label">标签</label>
              <div class="d-value d-tags">
                <el-tag v-for="t in payload.tags" :key="t" size="small" effect="plain" type="info">{{ t }}</el-tag>
              </div>
            </div>
            <div v-if="payload.description" class="d-row">
              <label class="d-label">简介</label>
              <div class="d-value">{{ payload.description }}</div>
            </div>
            <div v-if="payload.content" class="d-row">
              <label class="d-label">正文</label>
              <div class="d-value d-pre">{{ payload.content }}</div>
            </div>
            <div class="d-row">
              <label class="d-label">图片</label>
              <div class="d-value">
                <div v-if="payload.image_urls && payload.image_urls.length" class="img-grid">
                  <img
                    v-for="(u, i) in payload.image_urls"
                    :key="i"
                    :src="u"
                    :alt="`投稿图片 ${i + 1}`"
                    class="img-thumb"
                    loading="lazy"
                    @click="openImage(u)"
                  />
                </div>
                <p v-else class="d-empty">该投稿未附带图片</p>
              </div>
            </div>
            <div v-if="payload.file_url" class="d-row">
              <label class="d-label">附件</label>
              <div class="d-value">
                <a :href="payload.file_url" target="_blank" rel="noopener noreferrer" class="d-link">
                  📦 {{ payload.file_url.split('/').pop() }}
                </a>
                <p class="d-empty">压缩包将通过审核后随作品提供下载</p>
              </div>
            </div>
          </template>

          <template v-else-if="cur.type === 'mini'">
            <div v-if="payload.name || payload.description" class="d-row">
              <label class="d-label">名称</label>
              <div class="d-value">{{ payload.name || '—' }}</div>
            </div>
            <div v-if="payload.description" class="d-row">
              <label class="d-label">简介</label>
              <div class="d-value">{{ payload.description }}</div>
            </div>
            <div v-if="payload.url" class="d-row">
              <label class="d-label">外链</label>
              <div class="d-value">
                <a :href="payload.url" target="_blank" rel="noopener noreferrer" class="d-link">{{ payload.url }}</a>
              </div>
            </div>
            <div v-if="payload.icon" class="d-row">
              <label class="d-label">图标</label>
              <div class="d-value">
                <img v-if="isImageIcon(payload.icon)" :src="payload.icon" :alt="payload.name || '图标'" class="icon-preview-img" />
                <span v-else class="icon-preview-emoji">{{ payload.icon }}</span>
              </div>
            </div>
          </template>

          <!-- AI 图片预筛（P2-2）：与 AI 判定并列展示，仅供审核参考，不代表放行依据 -->
          <section v-if="preScreen" class="ai-panel pre-panel">
            <h4 class="ai-title">AI 图片预筛</h4>
            <div class="ai-line">
              <el-tag :type="prescreenType(preScreen.verdict)" effect="dark" size="small">
                图片预筛：{{ prescreenLabel(preScreen.verdict) }}
              </el-tag>
              <span class="ai-reason">{{ preScreen.summary }}</span>
            </div>
            <ul v-if="preScreen.hits && preScreen.hits.length" class="pre-hits">
              <li v-for="(h, i) in preScreen.hits" :key="i">{{ h.detail }}</li>
            </ul>
            <p v-if="preScreen.notes && preScreen.notes.length" class="pre-notes">{{ preScreen.notes.join('；') }}</p>
            <p v-if="preScreenOcrHint" class="pre-notes">{{ preScreenOcrHint }}</p>
            <p v-if="preScreenWarn" class="pre-notes pre-warn">{{ preScreenWarn }}</p>
          </section>

          <!-- AI 结论面板 -->
          <section class="ai-panel">
            <h4 class="ai-title">AI 判定结论</h4>
            <p v-if="!aiResult" class="ai-empty">未执行 AI</p>
            <p v-else-if="aiResult.error" class="ai-empty ai-error">AI 暂不可用</p>
            <template v-else>
              <div class="ai-line">
                <el-tag :type="aiVerdictType(aiResult.verdict)" effect="dark" size="small">
                  判定：{{ aiVerdictLabel(aiResult.verdict) }}
                </el-tag>
                <span v-if="aiResult.reason" class="ai-reason">{{ aiResult.reason }}</span>
              </div>
              <div v-if="aiResult.tags && aiResult.tags.length" class="d-tags ai-tags">
                <el-tag v-for="t in aiResult.tags" :key="t" size="small" effect="plain" type="warning">#{{ t }}</el-tag>
              </div>
            </template>
          </section>

          <!-- 底部操作区：按状态细分 -->
          <div v-if="!auth.isObserver" class="review-actions">
            <!-- 回收站草稿（作者已删/被驳回回收）：仅提供彻底删除 -->
            <div v-if="cur.status === 'draft'" class="ra-takedown-hint">
              该投稿在回收站（可能由作者删除或后台驳回产生）。作者可在个人中心恢复并重新编辑提交；管理员可将此记录彻底删除（会通知作者，删除后不可恢复）。
            </div>

            <!-- 已上架：下架回收 -->
            <div v-else-if="cur.status === 'approved'" class="ra-takedown-hint">
              该投稿已上架。如需下线请使用「下架回收」，投稿人会收到站内消息，可在个人中心草稿箱修改后重新提交。
            </div>

            <!-- 待处理/被驳回/人工：填写驳回原因 -->
            <div v-else class="ra-reject">
              <el-input
                v-model="rejectReason"
                type="textarea"
                :rows="2"
                maxlength="300"
                show-word-limit
                placeholder="填写驳回原因（将展示给投稿人）"
              />
              <el-button
                type="danger"
                :loading="acting === 'reject'"
                :disabled="acting !== '' && acting !== 'reject'"
                @click="doReject"
              >驳回</el-button>
            </div>

            <div class="ra-btns">
              <template v-if="cur.status === 'draft'">
                <el-button
                  type="danger"
                  :loading="acting === 'purge'"
                  :disabled="acting !== ''"
                  @click="confirmDeleteCur"
                >彻底删除（通知作者）</el-button>
              </template>
              <template v-else>
                <el-button
                  v-if="cur.status === 'approved'"
                  type="danger"
                  plain
                  :loading="acting === 'takedown'"
                  :disabled="acting !== '' && acting !== 'takedown'"
                  @click="doTakedown"
                >下架回收</el-button>
                <el-button
                  v-else
                  type="primary"
                  :loading="acting === 'approve'"
                  :disabled="acting !== '' && acting !== 'approve'"
                  @click="doApprove"
                >通过并上架</el-button>
                <el-button
                  v-if="cur.status !== 'approved'"
                  :loading="acting === 'manual'"
                  :disabled="acting !== '' && acting !== 'manual'"
                  @click="doManual"
                >转人工复核</el-button>
                <el-button
                  plain
                  :loading="acting === 'reai'"
                  :disabled="acting !== '' && acting !== 'reai'"
                  @click="doRerunAi"
                >重跑 AI</el-button>
              </template>
            </div>
          </div>
        </template>
      </div>
      <template #footer>
        <span class="dialog-footer">
          <el-button @click="dialogVisible = false">关闭</el-button>
        </span>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { reactive, ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin.js'
import { useAuthStore } from '@/stores/auth.js'

const adminApi = useAdminApi()
const auth = useAuthStore()

const STATUS_CARDS = [
  { status: 'manual', label: '待人工', countKey: 'manual' },
  { status: 'pending', label: '审核中', countKey: 'pending' },
  { status: 'approved', label: '已通过', countKey: 'approved' },
  { status: 'rejected', label: '已驳回', countKey: 'rejected' },
  { status: 'draft', label: '回收站', countKey: 'draft' }
]

const STATUS_META = {
  approved: { label: '已通过', type: 'success' },
  rejected: { label: '已驳回', type: 'danger' },
  manual: { label: '待人工', type: 'warning' },
  pending: { label: '待处理', type: 'info' },
  draft: { label: '回收站/已删除', type: 'info' }
}

const AI_META = {
  approve: { label: '通过', type: 'success' },
  reject: { label: '驳回', type: 'danger' },
  manual: { label: '待人工', type: 'warning' }
}

// 图片预筛（P2-2）三档：可疑 / 正常 / 未检查。
// 「未检查」必须与「正常」分开显示——把「没看过图」显示成「正常」会让审核员放松警惕。
const PRESCREEN_META = {
  suspicious: { label: '可疑', type: 'danger' },
  normal: { label: '正常', type: 'success' },
  unknown: { label: '未检查', type: 'info' }
}

const loading = ref(false)
const detailLoading = ref(false)
const acting = ref('') // 当前进行的写操作：approve/reject/manual/reai
const items = ref([])
const total = ref(0)
const perPage = ref(15)
const counts = reactive({ waiting: 0, pending: 0, manual: 0, approved: 0, rejected: 0 })

const query = reactive({
  page: 1,
  type: '',
  status: 'manual',
  q: ''
})

const dialogVisible = ref(false)
const cur = ref(null)
const curId = ref(null)
const rejectReason = ref('')

const totalPages = computed(() => Math.ceil(total.value / perPage.value))
const aiResult = computed(() => {
  const r = cur.value?.ai_result
  return r && typeof r === 'object' ? r : null
})
const payload = computed(() => {
  const p = cur.value?.payload
  return p && typeof p === 'object' ? p : {}
})

// 图片预筛（P2-2）：仅作参考标记，绝不作为放行依据
const preScreen = computed(() => normalizePrescreen(aiResult.value?.image_prescreen))
// OCR 尚未回填时的提示（web 请求内不能同步跑 OCR，由 CLI worker 异步补写）
const preScreenOcrHint = computed(() => {
  const ocr = preScreen.value?.ocr
  if (!ocr || typeof ocr !== 'object') return ''
  if (ocr.status === 'pending') return 'OCR 文字识别尚未回填，稍后可重新打开查看。'
  if (ocr.status === 'failed') return 'OCR 文字识别执行失败，请人工看图确认。'
  return ''
})
// 「未检查」和「正常」都不能让审核员放松警惕
const preScreenWarn = computed(() => {
  const v = preScreen.value?.verdict
  if (!v) return ''
  if (v === 'unknown') return 'AI 未能读到图片内容，等同于未检查，请必须人工看图。'
  if (v === 'normal') return '预筛通过不代表安全，仍需人工看图确认。'
  return ''
})

// 头像路径归一（兼容裸文件名 / uploads/avatars/... 相对路径三种存储）
const curAvatarSrc = computed(() => {
  const av = cur.value?.avatar
  if (!av) return ''
  if (av.startsWith('/') || av.startsWith('http')) return av
  return av.includes('/') ? '/' + av : '/uploads/avatars/' + av
})

function summary(s) {
  if (!s) return ''
  return s.length > 30 ? s.slice(0, 30) + '...' : s
}

function statusLabel(s) {
  return STATUS_META[s]?.label ?? s ?? '—'
}
function statusType(s) {
  return STATUS_META[s]?.type ?? 'info'
}
function aiVerdictLabel(v) {
  return AI_META[v]?.label ?? v ?? '未知'
}
function aiVerdictType(v) {
  return AI_META[v]?.type ?? 'info'
}

/* ============ 图片预筛（P2-2）辅助 ============ */
function prescreenLabel(v) {
  return PRESCREEN_META[v]?.label ?? v ?? '未知'
}
function prescreenType(v) {
  return PRESCREEN_META[v]?.type ?? 'info'
}
// 兼容 ai_result 为对象（列表已 json_decode）或字符串（兜底解析）两种形态
function normalizePrescreen(raw) {
  let r = raw
  if (typeof r === 'string') {
    try {
      r = JSON.parse(r)
    } catch (e) {
      return null
    }
  }
  return r && typeof r === 'object' ? r : null
}
// 列表 / 移动端卡片取预筛结果
function itemPrescreen(row) {
  return normalizePrescreen(row?.ai_result?.image_prescreen)
}

// 图标 / 图片是否为本地 /uploads 或 http 外链
function isImageIcon(v) {
  if (!v || typeof v !== 'string') return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

function openImage(url) {
  window.open(url, '_blank', 'noopener,noreferrer')
}

/* ============ 列表 ============ */
async function loadData() {
  loading.value = true
  try {
    const res = await adminApi.getSubmissions({
      type: query.type,
      status: query.status,
      q: query.q,
      page: query.page,
      per_page: perPage.value
    })
    if (res.ok) {
      items.value = res.items || []
      total.value = res.total || 0
      Object.assign(counts, res.counts || {})
    } else {
      ElMessage.error(res.msg || '获取投稿列表失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取投稿列表失败')
  } finally {
    loading.value = false
  }
}

function handleSearch() {
  query.page = 1
  loadData()
}

function handleReset() {
  query.q = ''
  query.type = ''
  query.status = ''
  query.page = 1
  loadData()
}

function setStatusFilter(status) {
  if (query.status === status && query.page === 1) {
    loadData()
    return
  }
  query.status = status
  query.page = 1
  loadData()
}

/* ============ 详情 ============ */
async function loadDetail(id) {
  detailLoading.value = true
  try {
    const res = await adminApi.getSubmission(id)
    if (res.ok) {
      cur.value = res.item
    } else {
      ElMessage.error(res.msg || '获取投稿详情失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取投稿详情失败')
  } finally {
    detailLoading.value = false
  }
}

function openReview(row) {
  curId.value = row.id
  cur.value = null
  rejectReason.value = ''
  dialogVisible.value = true
  loadDetail(row.id)
}

async function refreshAfterAction() {
  const tasks = [loadData()]
  if (curId.value) tasks.push(loadDetail(curId.value))
  await Promise.all(tasks)
}

/* ============ 审核操作 ============ */
async function doApprove() {
  try {
    await ElMessageBox.confirm(
      '通过后作品将出现在画廊 / 卡片出现在小小众页面，确认？',
      '通过并上架',
      { confirmButtonText: '确认上架', cancelButtonText: '再想想', type: 'warning' }
    )
  } catch {
    return
  }
  acting.value = 'approve'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'approved')
    if (res.ok) {
      ElMessage.success(res.msg || '已通过并上架')
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '操作失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '操作失败')
  } finally {
    acting.value = ''
  }
}

async function doReject() {
  const reason = rejectReason.value.trim()
  if (!reason) {
    ElMessage.warning('请填写驳回原因，将展示给投稿人')
    return
  }
  acting.value = 'reject'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'rejected', reason)
    if (res.ok) {
      ElMessage.success(res.msg || '已驳回')
      rejectReason.value = ''
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '驳回失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '驳回失败')
  } finally {
    acting.value = ''
  }
}

/* 已上架内容 → 下架并回收（投稿人可改后重投） */
async function doTakedown() {
  try {
    await ElMessageBox.confirm(
      '将下架该投稿对应的线上作品/小页面并移入回收站草稿，投稿人可修改后重新提交。确认下架？',
      '下架回收确认',
      { confirmButtonText: '确认下架', cancelButtonText: '取消', type: 'warning' }
    )
  } catch {
    return
  }
  acting.value = 'takedown'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'takedown', '')
    if (res.ok) {
      ElMessage.success(res.msg || '已下架并回收')
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '操作失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '操作失败')
  } finally {
    acting.value = ''
  }
}

async function doManual() {
  acting.value = 'manual'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'manual', '由管理员标记')
    if (res.ok) {
      ElMessage.success(res.msg || '已转人工')
      rejectReason.value = ''
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '操作失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '操作失败')
  } finally {
    acting.value = ''
  }
}

async function doRerunAi() {
  acting.value = 'reai'
  try {
    const res = await adminApi.rerunAiSubmission(curId.value)
    if (res.ok) {
      ElMessage.success(res.msg || 'AI 复核完成')
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '重跑 AI 失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '重跑 AI 失败')
  } finally {
    acting.value = ''
  }
}

/* ============ 删除 ============ */
function deleteHint(status) {
  if (status === 'approved') {
    return '该投稿已上架。删除将下架线上作品/小页面并移入回收站草稿，作者会收到站内消息。'
  }
  if (status === 'draft') {
    return '该记录位于回收站。彻底删除将清除投稿与图片/附件文件，并通知作者，操作不可恢复。'
  }
  return '删除将清理该投稿及其待审图片，并通知作者，操作不可恢复。'
}

function confirmDeleteRow(row) {
  ElMessageBox.confirm(deleteHint(row.status), '删除确认', {
    confirmButtonText: '确认删除',
    cancelButtonText: '取消',
    type: 'warning'
  })
    .then(async () => {
      const res = await adminApi.deleteSubmission(row.id)
      if (res.ok) {
        ElMessage.success(res.msg || '删除成功')
        loadData()
      } else {
        ElMessage.error(res.msg || '删除失败')
      }
    })
    .catch(() => {})
}

function confirmDeleteCur() {
  const hint =
    cur.value?.status === 'draft'
      ? '彻底删除该回收站记录？图片与附件文件将被清除，作者会收到站内消息，且不可恢复。'
      : '删除该投稿？作品将被下架回收或记录被清除，作者会收到站内消息。'
  ElMessageBox.confirm(hint, '删除确认', {
    confirmButtonText: '确认删除',
    cancelButtonText: '取消',
    type: 'warning'
  })
    .then(async () => {
      const res = await adminApi.deleteSubmission(curId.value)
      if (res.ok) {
        ElMessage.success(res.msg || '删除成功')
        dialogVisible.value = false
        cur.value = null
        loadData()
      } else {
        ElMessage.error(res.msg || '删除失败')
      }
    })
    .catch(() => {})
}

onMounted(() => {
  loadData()
})
</script>

<style scoped>
.admin-review {
  padding: 24px;
  color: var(--text);
}

.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 12px;
}

.page-title {
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
  margin: 0;
}

.page-hint {
  margin: 0 0 16px;
  font-size: 13px;
  color: var(--text-dim);
}

.card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 20px;
}

/* 状态统计条 */
.stat-bar {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
  padding: 16px 20px;
}

.stat-chip {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 12px 8px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--bg);
  color: var(--text);
  cursor: pointer;
  font-family: inherit;
  transition: border-color 0.2s, box-shadow 0.2s, background-color 0.2s;
}

.stat-chip:hover {
  border-color: var(--accent);
}

.stat-chip.active {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  box-shadow: 0 0 0 1px var(--accent) inset;
}

.stat-num {
  font-size: 24px;
  font-weight: 700;
  line-height: 1.2;
  color: var(--text);
}

.stat-chip.active .stat-num {
  color: var(--accent);
}

.stat-label {
  font-size: 12.5px;
  color: var(--text-dim);
}

/* 工具栏 */
.toolbar {
  display: flex;
  gap: 12px;
  margin-bottom: 16px;
  align-items: center;
  flex-wrap: wrap;
}

.search-input {
  width: 320px;
}

.type-select {
  width: 150px;
}

.status-select {
  width: 140px;
}

.content-summary {
  color: var(--text-dim);
  cursor: default;
}

.cell-user .u-nick {
  font-weight: 500;
}

.cell-user .u-name {
  display: block;
  font-size: 12px;
  color: var(--text-dim);
}

.pagination-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 16px;
  flex-wrap: wrap;
  gap: 12px;
}

.page-info {
  color: var(--text-dim);
  font-size: 14px;
}

/* ===== 审核详情弹窗 ===== */
.detail-body {
  min-height: 120px;
}

.d-head {
  padding-bottom: 14px;
  margin-bottom: 14px;
  border-bottom: 1px solid var(--border);
}

.d-title-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 10px;
}

.d-title {
  margin: 0;
  font-size: 18px;
  font-weight: 600;
  color: var(--text);
  word-break: break-word;
}

.d-meta {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: 13px;
  color: var(--text-dim);
}

.d-meta--sub {
  margin-top: 4px;
}

.d-avatar {
  flex: none;
  background: var(--bg);
  color: var(--accent);
  font-weight: 600;
}

.d-user {
  color: var(--text);
  font-weight: 500;
}

.d-uname {
  font-size: 12px;
}

.d-dot {
  color: var(--border);
}

.d-row {
  display: flex;
  gap: 12px;
  margin-bottom: 12px;
}

.d-label {
  flex: none;
  width: 52px;
  padding-top: 2px;
  font-size: 13px;
  color: var(--text-dim);
}

.d-value {
  flex: 1;
  min-width: 0;
  font-size: 14px;
  line-height: 1.7;
  color: var(--text);
  word-break: break-word;
}

.d-pre {
  white-space: pre-line;
  max-height: 260px;
  overflow-y: auto;
  padding: 10px 12px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 8px;
  font-size: 13.5px;
}

.d-cat {
  margin-left: 8px;
  vertical-align: middle;
}

.d-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.d-empty {
  margin: 0;
  font-size: 13px;
  color: var(--text-dim);
}

.img-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
  gap: 8px;
}

.img-thumb {
  width: 100%;
  aspect-ratio: 1 / 1;
  object-fit: cover;
  border-radius: 8px;
  border: 1px solid var(--border);
  cursor: zoom-in;
  background: var(--bg);
  transition: border-color 0.2s, box-shadow 0.2s;
}

.img-thumb:hover {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--accent) 30%, transparent);
}

.d-link {
  color: var(--accent);
  text-decoration: none;
  word-break: break-all;
}

.d-link:hover {
  text-decoration: underline;
}

.icon-preview-img {
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: 10px;
  border: 1px solid var(--border);
  background: var(--bg);
  display: block;
}

.icon-preview-emoji {
  font-size: 42px;
  line-height: 1;
}

/* AI 面板 */
.ai-panel {
  margin: 18px 0;
  padding: 12px 14px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 10px;
}

.ai-title {
  margin: 0 0 8px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-dim);
}

.ai-line {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.ai-reason {
  font-size: 13.5px;
  color: var(--text);
}

.ai-tags {
  margin-top: 8px;
}

.ai-empty {
  margin: 0;
  font-size: 13px;
  color: var(--text-dim);
}

.ai-error {
  color: var(--text-dim);
}

/* 图片预筛（P2-2）：仅作参考标记，视觉上弱于 AI 判定结论 */
.cell-none {
  color: var(--text-dim);
  font-size: 13px;
}

.pre-panel {
  border-style: dashed;
}

.pre-hits {
  margin: 8px 0 0;
  padding-left: 18px;
  font-size: 13px;
  color: var(--text);
  line-height: 1.7;
}

.pre-notes {
  margin: 8px 0 0;
  font-size: 12.5px;
  color: var(--text-dim);
  line-height: 1.7;
}

.pre-warn {
  color: var(--el-color-warning, #e6a23c);
}

/* 人工操作区 */
.review-actions {
  margin-top: 6px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
}

.ra-reject {
  display: flex;
  gap: 10px;
  align-items: flex-end;
  margin-bottom: 12px;
}

.ra-reject .el-textarea {
  flex: 1;
}

.ra-takedown-hint {
  margin-bottom: 12px;
  padding: 8px 12px;
  border-radius: 8px;
  font-size: 13px;
  line-height: 1.7;
  color: #a16207;
  background: rgba(196, 142, 48, 0.1);
  border: 1px solid rgba(196, 142, 48, 0.3);
}

.ra-btns {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}

.ra-btns .el-button + .el-button {
  margin-left: 0;
}

/* ===== 暗色主题覆盖 ===== */
:deep(.el-table) {
  background-color: transparent;
  --el-table-row-hover-bg-color: var(--surface-hover);
  --el-table-header-bg-color: var(--surface);
  --el-table-tr-bg-color: var(--surface);
  --el-table-border-color: var(--border);
  color: var(--text);
}

:deep(.el-table th.el-table__cell) {
  background-color: var(--surface);
  color: var(--text);
  font-weight: 600;
}

:deep(.el-table td.el-table__cell) {
  background-color: var(--surface);
  color: var(--text);
  border-bottom-color: var(--border);
}

:deep(.el-table--striped .el-table__body tr.el-table__row--striped td.el-table__cell) {
  background-color: var(--bg);
}

:deep(.el-pagination.is-background .btn-prev),
:deep(.el-pagination.is-background .btn-next),
:deep(.el-pagination.is-background .el-pager li) {
  background-color: var(--surface);
  color: var(--text-dim);
  border: 1px solid var(--border);
}

:deep(.el-pagination.is-background .el-pager li.is-active) {
  background-color: var(--accent);
  color: var(--bg);
  border-color: var(--accent);
}

:deep(.el-input__wrapper),
:deep(.el-textarea__inner),
:deep(.el-select .el-input__wrapper) {
  background-color: var(--bg);
  box-shadow: 0 0 0 1px var(--border) inset;
}

:deep(.el-input__inner),
:deep(.el-textarea__inner) {
  color: var(--text);
}

:deep(.el-input__inner::placeholder),
:deep(.el-textarea__inner::placeholder) {
  color: var(--text-dim);
}

:deep(.el-dialog) {
  background-color: var(--surface);
  border: 1px solid var(--border);
}

:deep(.el-dialog__title) {
  color: var(--text);
}

:deep(.el-tag--success) {
  --el-tag-bg-color: color-mix(in srgb, var(--accent) 15%, transparent);
  --el-tag-border-color: var(--accent);
  --el-tag-text-color: var(--accent);
}

:deep(.el-button--primary) {
  --el-button-bg-color: var(--accent);
  --el-button-border-color: var(--accent);
  --el-button-text-color: var(--bg);
  --el-button-hover-bg-color: var(--accent2);
  --el-button-hover-border-color: var(--accent2);
}

/* ===== 移动端：表格隐去后让卡片列表自然呈现 ===== */
@media (max-width: 768px) {
  .admin-review {
    padding: 0;
  }

  .card {
    background: transparent;
    border: none;
    padding: 0;
  }

  .toolbar {
    gap: 8px;
    margin-bottom: 12px;
  }

  .search-input {
    width: 100%;
    flex: 1 1 100%;
  }

  .type-select {
    width: 0;
    flex: 1 1 auto;
  }

  .status-select {
    width: 0;
    flex: 1 1 auto;
  }

  /* 状态统计条：两列紧凑网格 */
  .stat-bar {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
    padding: 10px 0 12px;
    background: transparent;
    border: none;
  }

  .stat-chip {
    padding: 8px 4px;
  }

  .stat-num {
    font-size: 18px;
  }

  .stat-label {
    font-size: 11.5px;
  }

  .pagination-row {
    justify-content: center;
    margin-top: 14px;
  }

  .page-info {
    font-size: 12px;
  }

  /* 卡片类型徽标 */
  .mob-avatar {
    font-size: 18px;
    border-radius: 8px;
  }

  /* 观察者：仅「查看」占满一行 */
  .mob-actions.mob-view-single {
    grid-template-columns: 1fr;
  }

  /* 详情弹窗适配 */
  .ra-reject {
    flex-direction: column;
    align-items: stretch;
  }

  .ra-btns {
    flex-direction: column;
    align-items: stretch;
  }

  .ra-btns .el-button {
    margin-left: 0 !important;
    width: 100%;
  }

  .img-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
  }
}
</style>
