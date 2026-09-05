<template>
  <div v-loading="loading">
    <div class="page-title-row">
      <div class="page-title-with-badge">
        <h1 class="page-title">反馈管理</h1>
        <el-badge v-if="unreadCount > 0" :value="`${unreadCount} 条未读`" type="warning" />
      </div>
      <el-button type="primary" :icon="Refresh" :loading="loading" @click="load">刷新</el-button>
    </div>

    <el-empty v-if="!list.length" description="暂无反馈" />

    <el-table
      v-else
      :data="list"
      stripe
      style="width: 100%"
      :header-cell-style="{ background: 'var(--surface)', color: 'var(--text)' }"
      :cell-style="{ background: 'var(--bg)', color: 'var(--text)' }"
    >
      <el-table-column type="index" label="序号" width="70" align="center" />
      <el-table-column label="用户" width="120">
        <template #default="{ row }">
          <el-tag v-if="row.user_id" size="small" type="info">ID:{{ row.user_id }}</el-tag>
          <el-tag v-else size="small" type="info" effect="plain">游客</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="反馈内容" min-width="280">
        <template #default="{ row }">
          <div class="content-cell">
            <span class="feedback-content" :class="{ expanded: row._expanded }">
              {{ row._expanded ? row.content : preview(row.content) }}
            </span>
            <el-button
              v-if="row.content && row.content.length > 60"
              link
              type="primary"
              size="small"
              class="toggle-btn"
              @click="toggleExpand(row)"
            >
              {{ row._expanded ? '收起' : '展开' }}
            </el-button>
          </div>
        </template>
      </el-table-column>
      <el-table-column v-if="!auth.isObserver" prop="contact" label="联系方式" min-width="150">
        <template #default="{ row }">
          <span class="secondary-text">{{ row.contact || '-' }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="created_at" label="提交时间" width="160" />
      <el-table-column label="状态" width="90">
        <template #default="{ row }">
          <el-tag :type="row.is_read == 1 ? 'info' : 'danger'" size="small">
            {{ row.is_read == 1 ? '已读' : '未读' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="140">
        <template #default="{ row }">
          <span v-if="auth.isObserver" class="text-gray-400 text-xs">仅查看</span>
          <template v-else>
            <el-button
              v-if="row.is_read != 1"
              size="small"
              type="primary"
              @click="markRead(row)"
            >
              标为已读
            </el-button>
            <span v-else class="text-gray-400 text-xs">已处理</span>
          </template>
        </template>
      </el-table-column>
    </el-table>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Refresh } from '@element-plus/icons-vue'
import { useAuthStore } from '@/stores/auth.js'
import { useAdminApi } from '@/api/admin.js'

const auth = useAuthStore()
const { getFeedbacks, markFeedbackRead, getUnreadFeedbackCount } = useAdminApi()

const loading = ref(false)
const list = ref([])
const unreadCount = ref(0)

function preview(content) {
  if (!content) return ''
  return content.length > 60 ? content.substring(0, 60) + '...' : content
}

function toggleExpand(row) {
  row._expanded = !row._expanded
}

async function loadUnreadCount() {
  const res = await getUnreadFeedbackCount()
  if (res.success) {
    unreadCount.value = res.count || 0
  }
}

async function load() {
  loading.value = true
  try {
    const [res] = await Promise.all([getFeedbacks(), loadUnreadCount()])
    if (res.success) {
      list.value = (res.data || []).map(item => ({ ...item, _expanded: false }))
    } else {
      ElMessage.error(res.message || '加载反馈失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '加载反馈失败')
  } finally {
    loading.value = false
  }
}

async function markRead(row) {
  if (auth.isObserver) return
  const res = await markFeedbackRead(row.id)
  if (res.success) {
    ElMessage.success('已标记为已读')
    await load()
  } else {
    ElMessage.error(res.message || '操作失败')
  }
}

onMounted(load)
</script>

<style scoped>
.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}

.page-title-with-badge {
  display: flex;
  align-items: center;
  gap: 12px;
}

.page-title {
  font-size: 1.5rem;
  font-weight: 600;
  color: var(--text);
  margin: 0;
}

.content-cell {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.feedback-content {
  color: var(--text-dim);
  line-height: 1.6;
  word-break: break-all;
}

.toggle-btn {
  align-self: flex-start;
  color: var(--accent);
}

.secondary-text {
  color: var(--text-dim);
}

.text-gray-400 {
  color: var(--text-dim);
}

.text-xs {
  font-size: 0.75rem;
}
</style>