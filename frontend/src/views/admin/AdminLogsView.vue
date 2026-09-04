<template>
  <div class="admin-logs-page">
    <h1 class="page-title">操作日志</h1>

    <div class="toolbar card">
      <el-input
        v-model="actionQuery"
        placeholder="搜索操作类型（如 delete_artwork、update_role）..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-button type="primary" @click="handleSearch">搜索</el-button>
    </div>

    <div class="table-card card">
      <el-table
        v-loading="loading"
        :data="logs"
        stripe
        style="width: 100%"
        empty-text="暂无日志"
      >
        <el-table-column prop="id" label="ID" width="80" />
        <el-table-column label="管理员" width="140">
          <template #default="{ row }">
            <el-tag type="info" effect="plain" size="small">
              {{ row.admin_name || row.admin_id }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="action" label="动作" width="180" />
        <el-table-column label="详情" min-width="240" show-overflow-tooltip>
          <template #default="{ row }">
            <span class="detail-text">{{ row.detail }}</span>
          </template>
        </el-table-column>
        <el-table-column label="IP" width="140">
          <template #default="{ row }">
            <span class="ip-text">{{ row.ip }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="created_at" label="时间" width="180" />
      </el-table>

      <div class="pagination-bar">
        <el-button
          :disabled="page <= 1"
          @click="handlePrev"
        >
          上一页
        </el-button>
        <span class="page-info">第 {{ page }} / {{ pages }} 页</span>
        <el-button
          :disabled="page >= pages"
          @click="handleNext"
        >
          下一页
        </el-button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { useAdminApi } from '@/api/admin'

const adminApi = useAdminApi()

const logs = ref([])
const total = ref(0)
const page = ref(1)
const pages = ref(1)
const perPage = ref(20)
const actionQuery = ref('')
const loading = ref(false)

const fetchLogs = async () => {
  loading.value = true
  try {
    const res = await adminApi.getLogs({
      page: page.value,
      action: actionQuery.value.trim()
    })
    if (res.ok) {
      logs.value = res.logs || []
      total.value = res.total || 0
      page.value = res.page || 1
      pages.value = res.pages || 1
      perPage.value = res.per_page || 20
    } else {
      ElMessage.error('获取日志失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取日志失败')
  } finally {
    loading.value = false
  }
}

const handleSearch = () => {
  page.value = 1
  fetchLogs()
}

const handlePrev = () => {
  if (page.value > 1) {
    page.value--
    fetchLogs()
  }
}

const handleNext = () => {
  if (page.value < pages.value) {
    page.value++
    fetchLogs()
  }
}

onMounted(() => {
  fetchLogs()
})
</script>

<style scoped>
.admin-logs-page {
  min-height: 100vh;
  padding: 24px;
  background-color: var(--bg);
  color: var(--text);
}

.page-title {
  margin: 0 0 24px;
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
}

.card {
  background-color: var(--surface);
  border: 1px solid color-mix(in srgb, var(--text-dim) 15%, transparent);
  border-radius: 8px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
}

.toolbar {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 16px;
  margin-bottom: 16px;
}

.search-input {
  width: 360px;
}

.table-card {
  padding: 16px;
}

.detail-text {
  display: inline-block;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ip-text {
  font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
  font-size: 12px;
  color: var(--text-dim);
}

.pagination-bar {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
  margin-top: 16px;
}

.page-info {
  font-size: 14px;
  color: var(--text-dim);
}

:deep(.el-table) {
  background-color: transparent;
  --el-table-header-bg-color: var(--surface);
  --el-table-row-hover-bg-color: color-mix(in srgb, var(--accent) 8%, transparent);
  --el-table-border-color: color-mix(in srgb, var(--text-dim) 12%, transparent);
  --el-table-text-color: var(--text);
  --el-table-header-text-color: var(--accent);
}

:deep(.el-table th),
:deep(.el-table td) {
  background-color: transparent;
}

:deep(.el-table tr) {
  background-color: transparent;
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

:deep(.el-input__wrapper) {
  background-color: var(--bg);
  box-shadow: 0 0 0 1px color-mix(in srgb, var(--text-dim) 25%, transparent) inset;
}

:deep(.el-input__inner) {
  color: var(--text);
}

:deep(.el-input__inner::placeholder) {
  color: var(--text-dim);
}

:deep(.el-tag--info) {
  background-color: color-mix(in srgb, var(--accent) 12%, transparent);
  border-color: color-mix(in srgb, var(--accent) 25%, transparent);
  color: var(--accent);
}
</style>