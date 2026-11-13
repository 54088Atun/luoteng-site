<template>
  <div v-loading="loading" class="admin-subs">
    <div class="page-title-row">
      <h1 class="page-title">素材投稿</h1>
      <span class="page-sub">待审核 {{ counts.pending }} · 已通过 {{ counts.approved }} · 未通过 {{ counts.rejected }}</span>
    </div>

    <div class="toolbar">
      <el-input
        v-model="search"
        placeholder="搜索标题 / 作者 / 投稿人..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-select v-model="status" placeholder="状态" class="status-select" clearable @change="handleSearch">
        <el-option label="全部状态" value="" />
        <el-option label="待审核" value="pending" />
        <el-option label="已通过" value="approved" />
        <el-option label="未通过" value="rejected" />
      </el-select>
      <el-button type="primary" @click="handleSearch">搜索</el-button>
    </div>

    <el-empty v-if="!list.length" description="暂无投稿" />

    <el-table v-else :data="list" stripe style="width: 100%" class="desk-table">
      <el-table-column label="预览" width="96">
        <template #default="{ row }">
          <button type="button" class="thumb-btn" @click="openPreview(row)">
            <img :src="row.file_path" :alt="row.title" loading="lazy" />
          </button>
        </template>
      </el-table-column>
      <el-table-column label="标题 / 作者" min-width="200">
        <template #default="{ row }">
          <p class="cell-title">{{ row.title }}</p>
          <p class="cell-sub">{{ row.author }}</p>
        </template>
      </el-table-column>
      <el-table-column label="类型" width="90">
        <template #default="{ row }">{{ kindLabel(row.kind) }}</template>
      </el-table-column>
      <el-table-column label="许可" min-width="150">
        <template #default="{ row }">{{ row.license_name || row.license_code }}</template>
      </el-table-column>
      <el-table-column label="投稿人" width="130">
        <template #default="{ row }">{{ row.nickname || row.username || '—' }}</template>
      </el-table-column>
      <el-table-column label="状态" width="100">
        <template #default="{ row }">
          <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="created_at" label="提交时间" width="160" />
      <el-table-column label="操作" width="240">
        <template #default="{ row }">
          <span v-if="auth.isObserver" class="text-muted text-xs">仅查看</span>
          <template v-else>
            <el-button v-if="row.status !== 'approved'" type="success" size="small" @click="approve(row)">
              通过
            </el-button>
            <el-button v-if="row.status !== 'rejected'" type="warning" size="small" @click="reject(row)">
              驳回
            </el-button>
            <el-button type="danger" size="small" @click="remove(row)">删除</el-button>
          </template>
        </template>
      </el-table-column>
    </el-table>

    <!-- 移动端卡片 -->
    <div v-if="list.length" class="mob-cards">
      <article v-for="row in list" :key="row.id" class="mob-card">
        <div class="mob-head">
          <button type="button" class="thumb-btn mob-thumb" @click="openPreview(row)">
            <img :src="row.file_path" :alt="row.title" loading="lazy" />
          </button>
          <div class="mob-main">
            <p class="mob-name">{{ row.title }}</p>
            <p class="mob-sub">{{ row.author }} · {{ kindLabel(row.kind) }}</p>
          </div>
          <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
        </div>

        <div class="mob-fields">
          <div class="mob-field">
            <label>许可</label>
            <span>{{ row.license_name || row.license_code }}</span>
          </div>
          <div class="mob-field">
            <label>投稿人</label>
            <span>{{ row.nickname || row.username || '—' }}</span>
          </div>
          <div class="mob-field">
            <label>提交</label>
            <span>{{ row.created_at }}</span>
          </div>
        </div>

        <p v-if="row.status === 'rejected' && row.review_note" class="mob-note">驳回原因：{{ row.review_note }}</p>

        <div v-if="!auth.isObserver" class="mob-actions">
          <button v-if="row.status !== 'approved'" type="button" class="mob-action" @click="approve(row)">通过</button>
          <button v-if="row.status !== 'rejected'" type="button" class="mob-action" @click="reject(row)">驳回</button>
          <button type="button" class="mob-action mob-action--danger" @click="remove(row)">删除</button>
        </div>
      </article>
    </div>

    <div class="pagination-row">
      <el-button :disabled="page <= 1" @click="prevPage">上一页</el-button>
      <span class="page-info">第 {{ page }} 页 / 共 {{ totalPages }} 页</span>
      <el-button :disabled="page >= totalPages" @click="nextPage">下一页</el-button>
    </div>

    <!-- 预览详情 -->
    <el-dialog v-model="previewVisible" title="投稿详情" width="min(720px, 92vw)">
      <div v-if="current" class="preview">
        <img class="preview__img" :src="current.file_path" :alt="current.title" />
        <dl class="preview__specs">
          <div><dt>标题</dt><dd>{{ current.title }}</dd></div>
          <div><dt>作者</dt><dd>{{ current.author }}</dd></div>
          <div><dt>类型</dt><dd>{{ kindLabel(current.kind) }}</dd></div>
          <div><dt>许可</dt><dd>{{ current.license_name || current.license_code }}</dd></div>
          <div v-if="current.width && current.height"><dt>尺寸</dt><dd>{{ current.width }} × {{ current.height }}</dd></div>
          <div v-if="current.source_url"><dt>来源</dt><dd class="preview__url">{{ current.source_url }}</dd></div>
          <div><dt>投稿人</dt><dd>{{ current.nickname || current.username || '—' }}</dd></div>
          <div><dt>状态</dt><dd>{{ statusLabel(current.status) }}</dd></div>
          <div v-if="current.review_note"><dt>审核意见</dt><dd>{{ current.review_note }}</dd></div>
        </dl>
        <p v-if="current.description" class="preview__desc">{{ current.description }}</p>
        <router-link
          v-if="current.status === 'approved' && current.asset_id"
          class="preview__link"
          :to="`/assets/${current.asset_id}`"
          target="_blank"
        >查看素材页 →</router-link>
      </div>
      <template #footer>
        <el-button @click="previewVisible = false">关闭</el-button>
        <template v-if="current && !auth.isObserver">
          <el-button v-if="current.status !== 'approved'" type="success" @click="approve(current)">通过</el-button>
          <el-button v-if="current.status !== 'rejected'" type="warning" @click="reject(current)">驳回</el-button>
        </template>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

/** 投稿行 */
interface SubmissionRow {
  id: number
  user_id: number
  title: string
  description?: string | null
  kind: string
  license_code: string
  license_name?: string | null
  author: string
  source_url?: string | null
  file_path: string
  width?: number | null
  height?: number | null
  bytes?: number | null
  status: 'pending' | 'approved' | 'rejected'
  review_note?: string | null
  asset_id?: number | null
  created_at?: string | null
  reviewed_at?: string | null
  nickname?: string | null
  username?: string | null
}

interface SubmissionCounts {
  pending: number
  approved: number
  rejected: number
}

const auth = useAuthStore()
const { getAssetSubmissions, patchAssetSubmissionVerdict, deleteAssetSubmission } = useAdminApi()

const loading = ref(false)
const list = ref<SubmissionRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = ref(20)
const search = ref('')
const status = ref('')
const counts = ref<SubmissionCounts>({ pending: 0, approved: 0, rejected: 0 })

const previewVisible = ref(false)
const current = ref<SubmissionRow | null>(null)

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))

function kindLabel(k: string): string {
  const map: Record<string, string> = {
    photo: '图片',
    illustration: '插画',
    icon: '图标',
    texture: '纹理',
    other: '其他'
  }
  return map[k] || '素材'
}

function statusLabel(s?: string): string {
  if (s === 'approved') return '已通过'
  if (s === 'rejected') return '未通过'
  return '待审核'
}

function statusType(s?: string): 'success' | 'danger' | 'warning' {
  if (s === 'approved') return 'success'
  if (s === 'rejected') return 'danger'
  return 'warning'
}

async function loadList(): Promise<void> {
  loading.value = true
  try {
    const res = await getAssetSubmissions({ page: page.value, search: search.value, status: status.value })
    if (res?.ok) {
      list.value = (res.items || []) as SubmissionRow[]
      total.value = Number(res.total) || 0
      page.value = Number(res.page) || page.value
      perPage.value = Number(res.per_page) || perPage.value
      if (res.counts) counts.value = res.counts as SubmissionCounts
    } else {
      ElMessage.error(res?.msg || '获取投稿列表失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '获取投稿列表失败')
  } finally {
    loading.value = false
  }
}

function handleSearch(): void {
  page.value = 1
  loadList()
}

function prevPage(): void {
  if (page.value > 1) {
    page.value--
    loadList()
  }
}

function nextPage(): void {
  if (page.value < totalPages.value) {
    page.value++
    loadList()
  }
}

function openPreview(row: SubmissionRow): void {
  current.value = row
  previewVisible.value = true
}

async function approve(row: SubmissionRow): Promise<void> {
  if (auth.isObserver) return
  try {
    await ElMessageBox.confirm(
      `通过后将立即在素材库展示「${row.title}」，确定吗？`,
      '通过投稿',
      { type: 'success' }
    )
    loading.value = true
    const res = await patchAssetSubmissionVerdict(row.id, 'approved')
    if (res?.ok) {
      ElMessage.success(res.msg || '已通过')
      previewVisible.value = false
      await loadList()
    } else {
      ElMessage.error(res?.msg || '操作失败')
    }
  } catch (err) {
    if (err !== 'cancel') {
      ElMessage.error((err as { message?: string } | null)?.message || '操作失败')
    }
  } finally {
    loading.value = false
  }
}

async function reject(row: SubmissionRow): Promise<void> {
  if (auth.isObserver) return
  try {
    const { value } = await ElMessageBox.prompt('请填写驳回原因（会展示给投稿人）', '驳回投稿', {
      inputPlaceholder: '如：图片中含水印 / 版权不明',
      inputValidator: (v: string) => (v && v.trim() ? true : '驳回原因不能为空'),
      type: 'warning'
    })
    loading.value = true
    const res = await patchAssetSubmissionVerdict(row.id, 'rejected', value.trim())
    if (res?.ok) {
      ElMessage.success('已驳回')
      previewVisible.value = false
      await loadList()
    } else {
      ElMessage.error(res?.msg || '操作失败')
    }
  } catch (err) {
    if (err !== 'cancel') {
      ElMessage.error((err as { message?: string } | null)?.message || '操作失败')
    }
  } finally {
    loading.value = false
  }
}

async function remove(row: SubmissionRow): Promise<void> {
  if (auth.isObserver) return
  try {
    await ElMessageBox.confirm(
      row.asset_id ? '删除投稿的同时会下架已入库的素材，确定删除吗？' : '确定删除该投稿吗？',
      '删除投稿',
      { type: 'warning' }
    )
    loading.value = true
    const res = await deleteAssetSubmission(row.id)
    if (res?.ok) {
      ElMessage.success(res.msg || '已删除')
      previewVisible.value = false
      await loadList()
    } else {
      ElMessage.error(res?.msg || '删除失败')
    }
  } catch (err) {
    if (err !== 'cancel') {
      ElMessage.error((err as { message?: string } | null)?.message || '删除失败')
    }
  } finally {
    loading.value = false
  }
}

onMounted(loadList)
</script>

<style scoped>
.admin-subs {
  background-color: var(--bg);
  min-height: 100%;
  color: var(--text);
}

.page-title-row {
  display: flex;
  align-items: baseline;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 20px;
}

.page-title {
  margin: 0;
  font-size: 24px;
  font-weight: 600;
}

.page-sub {
  color: var(--text-dim);
  font-size: 13px;
}

.toolbar {
  display: flex;
  gap: 12px;
  margin-bottom: 16px;
  flex-wrap: wrap;
}

.search-input {
  width: 280px;
}

.status-select {
  width: 140px;
}

.thumb-btn {
  padding: 0;
  border: 1px solid var(--border);
  border-radius: 6px;
  overflow: hidden;
  background: var(--surface-hover);
  cursor: zoom-in;
  line-height: 0;
}

.thumb-btn img {
  width: 56px;
  height: 42px;
  object-fit: cover;
}

.cell-title {
  margin: 0;
  font-weight: 600;
  color: var(--text);
}

.cell-sub {
  margin: 2px 0 0;
  font-size: 12px;
  color: var(--text-dim);
}

.text-muted {
  color: var(--text-dim);
}

.text-xs {
  font-size: 12px;
}

.pagination-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
  margin-top: 20px;
}

.page-info {
  color: var(--text-dim);
  font-size: 14px;
}

/* ===== 预览弹窗 ===== */
.preview {
  display: grid;
  gap: 14px;
}

.preview__img {
  width: 100%;
  max-height: 46vh;
  object-fit: contain;
  border-radius: 8px;
  background: var(--surface-hover);
}

.preview__specs {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 10px 18px;
  margin: 0;
}

.preview__specs div {
  display: flex;
  gap: 8px;
  font-size: 13px;
}

.preview__specs dt {
  flex: none;
  color: var(--text-dim);
}

.preview__specs dd {
  margin: 0;
  color: var(--text);
  word-break: break-all;
}

.preview__url {
  word-break: break-all;
}

.preview__desc {
  margin: 0;
  font-size: 13px;
  line-height: 1.7;
  color: var(--text);
}

.preview__link {
  font-size: 13px;
  color: var(--accent);
}

:deep(.el-table) {
  background-color: var(--surface);
  --el-table-header-bg-color: var(--surface);
  --el-table-row-hover-bg-color: var(--surface-hover);
  --el-table-border-color: var(--border);
  --el-table-tr-bg-color: var(--surface);
  color: var(--text);
}

:deep(.el-table th) {
  color: var(--text-dim);
  font-weight: 600;
}

:deep(.el-table--striped .el-table__body tr.el-table__row--striped td) {
  background-color: var(--surface-hover);
}

:deep(.el-empty__description) {
  color: var(--text-dim);
}

:deep(.el-input__wrapper),
:deep(.el-select .el-input__wrapper) {
  background-color: var(--surface);
  box-shadow: 0 0 0 1px var(--border) inset;
}

:deep(.el-input__inner) {
  color: var(--text);
}

:deep(.el-button--primary) {
  background-color: var(--accent);
  border-color: var(--accent);
  color: var(--bg);
}

/* ===== 移动端卡片 ===== */
.mob-cards {
  display: none;
}

@media (max-width: 768px) {
  .desk-table {
    display: none;
  }

  .mob-cards {
    display: grid;
    gap: 10px;
  }

  .mob-card {
    padding: 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
  }

  .mob-head {
    display: flex;
    align-items: center;
    gap: 10px;
  }

  .mob-thumb img {
    width: 64px;
    height: 48px;
  }

  .mob-main {
    flex: 1;
    min-width: 0;
  }

  .mob-name {
    margin: 0;
    font-weight: 600;
    color: var(--text);
  }

  .mob-sub {
    margin: 2px 0 0;
    font-size: 12px;
    color: var(--text-dim);
  }

  .mob-fields {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px 12px;
    margin-top: 10px;
  }

  .mob-field {
    display: flex;
    gap: 6px;
    font-size: 12px;
    color: var(--text-dim);
  }

  .mob-field span {
    color: var(--text);
  }

  .mob-note {
    margin: 8px 0 0;
    font-size: 12px;
    color: #d9534f;
  }

  .mob-actions {
    display: flex;
    gap: 8px;
    margin-top: 10px;
  }

  .mob-action {
    flex: 1;
    height: 38px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
    cursor: pointer;
  }

  .mob-action--danger {
    color: #d9534f;
    border-color: #d9534f;
  }

  .toolbar .search-input {
    width: 100%;
  }

  .toolbar .status-select {
    flex: 1 1 auto;
    width: auto;
  }
}
</style>
