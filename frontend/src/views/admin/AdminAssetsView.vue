<template>
  <div v-loading="loading" class="admin-assets">
    <div class="page-title-row">
      <h1 class="page-title">素材管理</h1>
      <span class="page-sub">共 {{ counts.total }} 件 · 已发布 {{ counts.published }} · 已下架 {{ counts.taken_down }}</span>
    </div>

    <div class="toolbar">
      <el-input
        v-model="search"
        placeholder="搜索标题或作者..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-select v-model="kind" placeholder="类型" class="filter-select" clearable @change="handleSearch">
        <el-option label="全部类型" value="" />
        <el-option label="图片" value="photo" />
        <el-option label="插画" value="illustration" />
        <el-option label="图标" value="icon" />
        <el-option label="纹理" value="texture" />
        <el-option label="其他" value="other" />
      </el-select>
      <el-select v-model="status" placeholder="状态" class="filter-select" clearable @change="handleSearch">
        <el-option label="全部状态" value="" />
        <el-option label="已发布" value="published" />
        <el-option label="已核可" value="license_checked" />
        <el-option label="已下架" value="taken_down" />
      </el-select>
      <el-button type="primary" @click="handleSearch">搜索</el-button>
    </div>

    <el-empty v-if="!list.length" description="暂无素材" />

    <el-table v-else :data="list" stripe style="width: 100%" class="desk-table">
      <el-table-column label="预览" width="90">
        <template #default="{ row }">
          <a class="thumb" :href="`/assets/${row.id}`" target="_blank" rel="noopener noreferrer">
            <img v-if="preview(row)" :src="preview(row)" :alt="row.title" loading="lazy" />
            <span v-else class="thumb__ph">{{ kindLabel(row.kind) }}</span>
          </a>
        </template>
      </el-table-column>
      <el-table-column label="标题 / 作者" min-width="220">
        <template #default="{ row }">
          <p class="cell-title">{{ row.title }}</p>
          <p class="cell-sub">{{ row.author || '未知作者' }}</p>
        </template>
      </el-table-column>
      <el-table-column label="类型" width="90">
        <template #default="{ row }">{{ kindLabel(row.kind) }}</template>
      </el-table-column>
      <el-table-column label="许可" min-width="140">
        <template #default="{ row }">{{ row.license_name || row.license_code }}</template>
      </el-table-column>
      <el-table-column label="来源" width="140">
        <template #default="{ row }">{{ row.source_name }}</template>
      </el-table-column>
      <el-table-column label="状态" width="100">
        <template #default="{ row }">
          <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="created_at" label="入库时间" width="160" />
      <el-table-column label="操作" width="150">
        <template #default="{ row }">
          <span v-if="auth.isObserver" class="text-muted text-xs">仅查看</span>
          <template v-else>
            <el-button
              v-if="row.status === 'taken_down'"
              type="success"
              size="small"
              @click="changeStatus(row, 'published')"
            >上架</el-button>
            <el-button
              v-else
              type="warning"
              size="small"
              @click="changeStatus(row, 'taken_down')"
            >下架</el-button>
          </template>
        </template>
      </el-table-column>
    </el-table>

    <!-- 移动端卡片 -->
    <div v-if="list.length" class="mob-cards">
      <article v-for="row in list" :key="row.id" class="mob-card">
        <div class="mob-head">
          <a class="thumb mob-thumb" :href="`/assets/${row.id}`" target="_blank" rel="noopener noreferrer">
            <img v-if="preview(row)" :src="preview(row)" :alt="row.title" loading="lazy" />
            <span v-else class="thumb__ph">{{ kindLabel(row.kind) }}</span>
          </a>
          <div class="mob-main">
            <p class="mob-name">{{ row.title }}</p>
            <p class="mob-sub">{{ row.author || '未知作者' }} · {{ kindLabel(row.kind) }}</p>
          </div>
          <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
        </div>

        <div class="mob-fields">
          <div class="mob-field"><label>许可</label><span>{{ row.license_name || row.license_code }}</span></div>
          <div class="mob-field"><label>来源</label><span>{{ row.source_name }}</span></div>
          <div class="mob-field"><label>入库</label><span>{{ row.created_at }}</span></div>
        </div>

        <div v-if="!auth.isObserver" class="mob-actions">
          <button
            v-if="row.status === 'taken_down'"
            type="button"
            class="mob-action"
            @click="changeStatus(row, 'published')"
          >上架</button>
          <button v-else type="button" class="mob-action" @click="changeStatus(row, 'taken_down')">下架</button>
          <a class="mob-action mob-action--link" :href="`/assets/${row.id}`" target="_blank" rel="noopener noreferrer">
            查看
          </a>
        </div>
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
import { computed, onMounted, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

interface AssetRow {
  id: number
  title: string
  author?: string | null
  kind: string
  license_code: string
  license_name?: string | null
  source_code: string
  source_name: string
  thumb_path?: string | null
  original_url?: string | null
  mime?: string | null
  status: string
  created_at?: string | null
}

interface AssetCounts {
  total: number
  published: number
  license_checked: number
  taken_down: number
}

const auth = useAuthStore()
const { getAssets, patchAssetStatus } = useAdminApi()

const loading = ref(false)
const list = ref<AssetRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = ref(20)
const search = ref('')
const kind = ref('')
const status = ref('')
const counts = ref<AssetCounts>({ total: 0, published: 0, license_checked: 0, taken_down: 0 })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))

function kindLabel(k: string): string {
  const map: Record<string, string> = {
    photo: '图片',
    illustration: '插画',
    icon: '图标',
    texture: '纹理',
    model: '模型',
    audio: '音频',
    video: '视频',
    other: '其他'
  }
  return map[k] || '素材'
}

function statusLabel(s: string): string {
  if (s === 'published') return '已发布'
  if (s === 'taken_down') return '已下架'
  if (s === 'license_checked') return '已核可'
  return s || '未知'
}

function statusType(s: string): 'success' | 'danger' | 'warning' | 'info' {
  if (s === 'published') return 'success'
  if (s === 'taken_down') return 'danger'
  if (s === 'license_checked') return 'warning'
  return 'info'
}

function preview(row: AssetRow): string {
  if (row.thumb_path) return row.thumb_path
  if (String(row.mime || '').startsWith('image/')) return row.original_url || ''
  return ''
}

async function loadList(): Promise<void> {
  loading.value = true
  try {
    const res = await getAssets({
      page: page.value,
      q: search.value,
      kind: kind.value,
      status: status.value
    })
    if (res?.ok) {
      list.value = (res.items || []) as AssetRow[]
      total.value = Number(res.total) || 0
      page.value = Number(res.page) || page.value
      perPage.value = Number(res.per_page) || perPage.value
      if (res.counts) counts.value = res.counts as AssetCounts
    } else {
      ElMessage.error(res?.msg || '获取素材列表失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '获取素材列表失败')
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

async function changeStatus(row: AssetRow, next: 'published' | 'taken_down'): Promise<void> {
  if (auth.isObserver) return
  try {
    await ElMessageBox.confirm(
      next === 'published'
        ? `确定重新上架「${row.title}」？将立即在素材库展示。`
        : `确定下架「${row.title}」？下架后前台不可见，可随时重新上架。`,
      next === 'published' ? '上架素材' : '下架素材',
      { type: 'warning' }
    )
    loading.value = true
    const res = await patchAssetStatus(row.id, next)
    if (res?.ok) {
      ElMessage.success(res.msg || '状态已更新')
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

onMounted(loadList)
</script>

<style scoped>
.admin-assets {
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
  width: 260px;
}

.filter-select {
  width: 140px;
}

.thumb {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 56px;
  height: 42px;
  border: 1px solid var(--border);
  border-radius: 6px;
  overflow: hidden;
  background: var(--surface-hover);
  text-decoration: none;
  line-height: 0;
}

.thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.thumb__ph {
  font-size: 11px;
  color: var(--text-dim);
  line-height: 1.2;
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

  .mob-thumb {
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
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .mob-actions {
    display: flex;
    gap: 8px;
    margin-top: 10px;
  }

  .mob-action {
    flex: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 38px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
    text-decoration: none;
    cursor: pointer;
  }

  .mob-action--link {
    color: var(--accent);
  }

  .toolbar .search-input {
    width: 100%;
  }

  .toolbar .filter-select {
    flex: 1 1 auto;
    width: auto;
  }
}
</style>
