<template>
  <div v-loading="loading" class="admin-comments">
    <div class="page-title-row">
      <h1 class="page-title">评论管理</h1>
    </div>

    <div class="toolbar">
      <el-input
        v-model="search"
        placeholder="搜索评论内容或用户昵称..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-select v-model="status" placeholder="状态" class="status-select" clearable @change="handleSearch">
        <el-option label="全部状态" value="" />
        <el-option label="已通过" value="approved" />
        <el-option label="待审核" value="pending" />
        <el-option label="已删除" value="deleted" />
      </el-select>
      <el-button type="primary" @click="handleSearch">搜索</el-button>
    </div>

    <div v-if="selectedIds.length" class="batch-bar">
      <span class="batch-info">已选择 {{ selectedIds.length }} 项</span>
      <el-button v-if="!auth.isObserver" type="success" size="small" @click="batchApprove">批量通过</el-button>
      <el-button v-if="!auth.isObserver" type="danger" size="small" @click="batchDelete">批量删除</el-button>
      <el-button size="small" @click="clearSelection">取消选择</el-button>
    </div>

    <el-empty v-if="!list.length" description="暂无评论" />

    <el-table
      v-else
      ref="tableRef"
      :data="list"
      stripe
      style="width: 100%"
      class="desk-table"
      @selection-change="handleSelectionChange"
    >
      <el-table-column type="selection" width="45" :selectable="() => !auth.isObserver" />
      <el-table-column label="头像" width="70">
        <template #default="{ row }">
          <el-avatar :size="36" :src="row.user_avatar">
            <el-icon><User /></el-icon>
          </el-avatar>
        </template>
      </el-table-column>
      <el-table-column prop="user_nickname" label="用户" width="140" />
      <el-table-column label="评论内容" min-width="240">
        <template #default="{ row }">
          <el-tooltip :content="row.content" placement="top" :show-after="300">
            <span class="content-ellipsis">{{ row.content }}</span>
          </el-tooltip>
        </template>
      </el-table-column>
      <el-table-column label="所属作品" min-width="160">
        <template #default="{ row }">
          <router-link v-if="row.artwork_id" :to="`/artwork/${row.artwork_id}`" class="artwork-link">
            {{ row.artwork_title || '未命名作品' }}
          </router-link>
          <span v-else class="text-muted">—</span>
        </template>
      </el-table-column>
      <el-table-column label="状态" width="110">
        <template #default="{ row }">
          <el-tag :type="statusType(row.status)" size="small">
            {{ statusLabel(row.status) }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="created_at" label="时间" width="160" />
      <el-table-column label="操作" width="220">
        <template #default="{ row }">
          <span v-if="auth.isObserver" class="text-muted text-xs">仅查看</span>
          <template v-else>
            <el-select
              v-model="row.status"
              size="small"
              class="status-change-select"
              @change="(val: string) => updateStatus(row, val)"
            >
              <el-option label="已通过" value="approved" />
              <el-option label="待审核" value="pending" />
              <el-option label="已删除" value="deleted" />
            </el-select>
            <el-button size="small" type="danger" @click="remove(row)">删除</el-button>
          </template>
        </template>
      </el-table-column>
    </el-table>

    <!-- 移动端卡片列表（窄屏替换表格，支持批量勾选） -->
    <div v-if="list.length" class="mob-cards">
      <article v-for="row in list" :key="row.id" class="mob-card">
        <div class="mob-head">
          <div v-if="!auth.isObserver" class="mob-select-row">
            <el-checkbox
              :model-value="selectedIds.includes(row.id)"
              aria-label="选择该评论"
              @change="(val: boolean) => toggleMobileSelect(row, val)"
            />
          </div>
          <el-avatar :size="40" :src="row.user_avatar">
            <el-icon><User /></el-icon>
          </el-avatar>
          <div class="mob-main">
            <p class="mob-name mob-name--single">{{ row.user_nickname || '匿名用户' }}</p>
            <p class="mob-sub">{{ row.created_at }}</p>
          </div>
        </div>

        <p class="mob-content">{{ row.content }}</p>

        <div class="mob-fields">
          <div class="mob-field">
            <label>作品</label>
            <span>
              <router-link
                v-if="row.artwork_id"
                :to="`/artwork/${row.artwork_id}`"
                class="artwork-link mob-link"
              >{{ row.artwork_title || '未命名作品' }}</router-link>
              <template v-else>—</template>
            </span>
          </div>
          <div class="mob-field">
            <label>状态</label>
            <span>
              <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
            </span>
          </div>
        </div>

        <div v-if="!auth.isObserver" class="mob-inline-status">
          <el-select
            :model-value="row.status"
            size="small"
            @change="(val: string) => updateStatus(row, val)"
          >
            <el-option label="已通过" value="approved" />
            <el-option label="待审核" value="pending" />
            <el-option label="已删除" value="deleted" />
          </el-select>
          <button type="button" class="mob-action mob-action--danger" @click="remove(row)">删除</button>
        </div>
        <p v-else class="mob-readonly">仅查看</p>
      </article>
    </div>

    <div class="pagination-row">
      <el-button :disabled="page <= 1" @click="prevPage">上一页</el-button>
      <span class="page-info">第 {{ page }} 页 / 共 {{ totalPages }} 页</span>
      <el-button :disabled="page >= totalPages" @click="nextPage">下一页</el-button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { TableInstance } from 'element-plus'
import { User } from '@element-plus/icons-vue'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'

/** 评论行 */
interface CommentRow {
  id: number
  content?: string | null
  status?: string
  user_avatar?: string | null
  user_nickname?: string | null
  artwork_id?: number | null
  artwork_title?: string | null
  created_at?: string | null
}

const auth = useAuthStore()
const { getComments, patchCommentStatus, deleteComment } = useAdminApi()

const loading = ref(false)
const list = ref<CommentRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = ref(20)
const search = ref('')
const status = ref('')
const tableRef = ref<TableInstance | null>(null)
const selectedIds = ref<number[]>([])

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))

const statusMap: Record<string, { label: string; type: string }> = {
  approved: { label: '已通过', type: 'success' },
  pending: { label: '待审核', type: 'warning' },
  deleted: { label: '已删除', type: 'info' }
}

function statusLabel(status?: string): string {
  return (status && statusMap[status]?.label) || status || ''
}

function statusType(status?: string): string {
  return (status && statusMap[status]?.type) || ''
}

async function loadList() {
  loading.value = true
  try {
    const res = await getComments({
      page: page.value,
      search: search.value,
      status: status.value
    })
    if (res.ok) {
      list.value = res.data || []
      total.value = res.total || 0
      page.value = res.page || page.value
      perPage.value = res.per_page || perPage.value
    } else {
      ElMessage.error(res.msg || '获取评论列表失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '获取评论列表失败')
  } finally {
    loading.value = false
  }
}

function handleSearch() {
  page.value = 1
  loadList()
}

function prevPage() {
  if (page.value > 1) {
    page.value--
    loadList()
  }
}

function nextPage() {
  if (page.value < totalPages.value) {
    page.value++
    loadList()
  }
}

function handleSelectionChange(selection: CommentRow[]) {
  selectedIds.value = selection.map((row) => row.id)
}

// 移动端卡片勾选：手动维护 selectedIds，并同步桌面表格选择态
function toggleMobileSelect(row: CommentRow, checked: boolean) {
  const i = selectedIds.value.indexOf(row.id)
  if (checked && i === -1) selectedIds.value.push(row.id)
  if (!checked && i > -1) selectedIds.value.splice(i, 1)
  if (tableRef.value) {
    if (checked) tableRef.value.toggleRowSelection(row, true)
    else tableRef.value.toggleRowSelection(row, false)
  }
}

function clearSelection() {
  tableRef.value?.clearSelection()
  selectedIds.value = []
}

async function updateStatus(row: CommentRow, newStatus: string) {
  if (auth.isObserver) return
  try {
    const res = await patchCommentStatus(row.id, newStatus)
    if (res.ok) {
      ElMessage.success('状态已更新')
      await loadList()
    } else {
      ElMessage.error(res.msg || '状态更新失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '状态更新失败')
  }
}

async function remove(row: CommentRow) {
  if (auth.isObserver) return
  try {
    await ElMessageBox.confirm('确定删除该评论吗？', '提示', { type: 'warning' })
    const res = await deleteComment(row.id)
    if (res.ok) {
      ElMessage.success('删除成功')
      await loadList()
    } else {
      ElMessage.error(res.msg || '删除失败')
    }
  } catch (err) {
    if (err !== 'cancel') {
      ElMessage.error((err as { message?: string } | null)?.message || '删除失败')
    }
  }
}

async function batchApprove() {
  if (auth.isObserver || !selectedIds.value.length) return
  try {
    loading.value = true
    await Promise.all(selectedIds.value.map((id) => patchCommentStatus(id, 'approved')))
    ElMessage.success('批量通过成功')
    clearSelection()
    await loadList()
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '批量通过失败')
  } finally {
    loading.value = false
  }
}

async function batchDelete() {
  if (auth.isObserver || !selectedIds.value.length) return
  try {
    await ElMessageBox.confirm(`确定删除选中的 ${selectedIds.value.length} 条评论吗？`, '提示', { type: 'warning' })
    loading.value = true
    await Promise.all(selectedIds.value.map((id) => deleteComment(id)))
    ElMessage.success('批量删除成功')
    clearSelection()
    await loadList()
  } catch (err) {
    if (err !== 'cancel') {
      ElMessage.error((err as { message?: string } | null)?.message || '批量删除失败')
    }
  } finally {
    loading.value = false
  }
}

onMounted(loadList)
</script>

<style scoped>
.admin-comments {
  background-color: var(--bg);
  min-height: 100%;
  color: var(--text);
}

.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}

.page-title {
  margin: 0;
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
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

.batch-bar {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 12px;
  padding: 10px 12px;
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 6px;
}

.batch-info {
  color: var(--text-dim);
  font-size: 14px;
}

.content-ellipsis {
  display: inline-block;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--text);
}

.artwork-link {
  color: var(--accent);
  text-decoration: none;
}

.artwork-link:hover {
  text-decoration: underline;
}

.text-muted {
  color: var(--text-dim);
}

.text-xs {
  font-size: 12px;
}

.status-change-select {
  width: 100px;
  margin-right: 8px;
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

:deep(.el-input__inner::placeholder) {
  color: var(--text-dim);
}

:deep(.el-button--primary) {
  background-color: var(--accent);
  border-color: var(--accent);
  color: var(--bg);
}

:deep(.el-button--primary:hover) {
  background-color: var(--accent2);
  border-color: var(--accent2);
}

/* ===== 移动端：搜索/批量条换行全宽 ===== */
@media (max-width: 768px) {
  .toolbar {
    gap: 8px;
    margin-bottom: 12px;
  }

  .toolbar .search-input {
    width: 100%;
    flex: 1 1 100%;
  }

  .toolbar .status-select {
    width: 0;
    flex: 1 1 auto;
  }

  .batch-bar {
    flex-wrap: wrap;
    gap: 8px;
    padding: 10px;
    border-radius: 10px;
  }

  .batch-bar .batch-info {
    width: 100%;
    font-size: 13px;
  }

  .batch-bar .el-button {
    flex: 1 1 0;
    margin-left: 0 !important;
    height: 40px;
  }

  .pagination-row {
    gap: 12px;
    margin-top: 14px;
  }

  .pagination-row .el-button {
    min-width: 96px;
    height: 40px;
  }

  .page-info {
    font-size: 13px;
  }
}
</style>


