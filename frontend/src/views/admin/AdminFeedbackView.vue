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
      class="desk-table"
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

    <!-- 移动端卡片列表（窄屏替换表格） -->
    <div v-if="list.length" class="mob-cards">
      <article v-for="row in list" :key="row.id" class="mob-card">
        <div class="mob-head">
          <div class="mob-avatar">{{ row.is_read == 1 ? '📮' : '✉️' }}</div>
          <div class="mob-main">
            <p class="mob-name mob-name--single">
              <el-tag v-if="row.user_id" size="small" type="info">ID:{{ row.user_id }}</el-tag>
              <el-tag v-else size="small" type="info" effect="plain">游客</el-tag>
            </p>
            <div class="mob-tags">
              <el-tag :type="row.is_read == 1 ? 'info' : 'danger'" size="small">
                {{ row.is_read == 1 ? '已读' : '未读' }}
              </el-tag>
            </div>
          </div>
        </div>

        <p class="mob-content" :class="{ 'mob-content--expanded': row._expanded }">
          {{ row._expanded ? row.content : preview(row.content) }}
        </p>
        <button
          v-if="row.content && row.content.length > 60"
          type="button"
          class="mob-link"
          @click="toggleExpand(row)"
        >
          {{ row._expanded ? '收起' : '展开' }}
        </button>

        <div class="mob-fields">
          <div v-if="!auth.isObserver" class="mob-field">
            <label>联系方式</label>
            <span>{{ row.contact || '-' }}</span>
          </div>
          <div class="mob-field">
            <label>提交时间</label>
            <span>{{ row.created_at }}</span>
          </div>
        </div>

        <div v-if="!auth.isObserver && row.is_read != 1" class="mob-actions mob-actions--1">
          <button type="button" class="mob-action mob-action--primary" @click="markRead(row)">
            标为已读
          </button>
        </div>
        <div v-else class="mob-status">
          <span v-if="auth.isObserver">仅查看</span>
          <span v-else>已处理</span>
        </div>
      </article>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Refresh } from '@element-plus/icons-vue'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'

/** 反馈行（含前端展开态） */
interface FeedbackRow {
  id: number
  content?: string | null
  contact?: string | null
  created_at?: string | null
  is_read?: number
  user_id?: number | null
  _expanded?: boolean
}

const auth = useAuthStore()
const { getFeedbacks, markFeedbackRead, getUnreadFeedbackCount } = useAdminApi()

const loading = ref(false)
const list = ref<FeedbackRow[]>([])
const unreadCount = ref(0)

function preview(content?: string | null): string {
  if (!content) return ''
  return content.length > 60 ? content.substring(0, 60) + '...' : content
}

function toggleExpand(row: FeedbackRow) {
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
      list.value = (res.data || []).map((item: FeedbackRow) => ({ ...item, _expanded: false }))
    } else {
      ElMessage.error(res.message || '加载反馈失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '加载反馈失败')
  } finally {
    loading.value = false
  }
}

async function markRead(row: FeedbackRow) {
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

/* ===== 移动端：卡片内反馈内容的补充样式 ===== */
@media (max-width: 768px) {
  /* 展开/收起做成文字链接样式 */
  .mob-link {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    margin-top: 6px;
    padding: 2px 0;
    border: none;
    background: none;
    font-family: inherit;
    color: var(--accent);
    cursor: pointer;
  }

  /* 展开后显示全文（解除两行截断） */
  .mob-content.mob-content--expanded {
    display: block;
    -webkit-line-clamp: unset;
    overflow: visible;
  }

  /* 头部 emoji 略放大、单列操作按钮整行宽 */
  .mob-avatar {
    font-size: 20px;
  }

  .mob-actions.mob-actions--1 {
    grid-template-columns: minmax(0, 1fr);
  }

  /* 已处理/仅查看 状态条（与操作按钮区同构） */
  .mob-status {
    display: flex;
    align-items: center;
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px solid var(--border);
    font-size: 12px;
    color: var(--text-dim);
  }
}
</style>