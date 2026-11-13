<template>
  <div class="admin-backup">
    <h1 class="page-title">数据备份 / 导出</h1>

    <el-alert
      title="备份内容含用户密码哈希等敏感数据，请妥善保管下载文件，勿外传。"
      type="warning"
      show-icon
      :closable="false"
      style="margin-bottom: 20px"
    />

    <el-card class="admin-card" shadow="never">
      <template #header><span>选择数据表</span></template>
      <el-checkbox-group v-model="checkedTables" class="table-list">
        <el-checkbox v-for="(label, key) in TABLE_LABELS" :key="key" :value="key" :disabled="isObserver">
          {{ label }}
        </el-checkbox>
      </el-checkbox-group>
      <div class="select-all">
        <el-button size="small" text @click="checkedTables = [...Object.keys(TABLE_LABELS)]">全选</el-button>
        <el-button size="small" text @click="checkedTables = []">清空</el-button>
      </div>
    </el-card>

    <el-card class="admin-card" shadow="never">
      <template #header><span>导出</span></template>
      <p class="desc-text">未勾选时默认导出全部核心数据表。</p>
      <div class="actions">
        <el-button type="primary" :loading="downloading" :disabled="isObserver" @click="download('json')">
          下载 JSON 备份
        </el-button>
        <el-button type="success" plain :loading="downloading" :disabled="isObserver" @click="download('sql')">
          下载 SQL 备份
        </el-button>
      </div>
    </el-card>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { backupUrl } = useAdminApi()

const isObserver = computed(() => auth.user?.role === 'observer')

const TABLE_LABELS: Record<string, string> = {
  users: '用户',
  artworks: '作品',
  artwork_images: '作品图片',
  comments: '评论',
  announcements: '公告',
  confessions: '告白墙',
  moods: '心情板',
  feedback: '反馈',
  page_visits: '页面访问',
  admin_logs: '操作日志',
  changelog: '更新日志'
}

const checkedTables = ref<string[]>(Object.keys(TABLE_LABELS))
const downloading = ref(false)

async function download(type: string) {
  const tables = checkedTables.value
  if (tables.length === 0) {
    ElMessage.warning('请至少勾选一张表')
    return
  }
  downloading.value = true
  try {
    const url = backupUrl(type, tables)
    // 同源会话下载：直接导航会丢 Cookie 场景少见，这里用 fetch 拿 Blob 更稳妥
    const res = await fetch(url, { credentials: 'same-origin' })
    if (!res.ok) {
      const text = await res.text()
      ElMessage.error(text.includes('无权限') ? '无权限导出' : `导出失败 (${res.status})`)
      return
    }
    const blob = await res.blob()
    const cd = res.headers.get('Content-Disposition') || ''
    const m = /filename="?([^";]+)"?/.exec(cd)
    const filename = (m && m[1]) || `backup_${Date.now()}.${type}`

    const objectUrl = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = objectUrl
    a.download = filename
    document.body.appendChild(a)
    a.click()
    a.remove()
    URL.revokeObjectURL(objectUrl)
    ElMessage.success(`已导出 ${filename}`)
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '导出失败')
  } finally {
    downloading.value = false
  }
}
</script>

<style scoped>
.page-title {
  font-size: 1.5rem;
  font-weight: 600;
  margin-bottom: 20px;
  color: var(--text);
}

.admin-card {
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
  margin-bottom: 20px;
}

.admin-card :deep(.el-card__header) {
  color: var(--text);
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 12%, transparent);
  font-weight: 600;
}

.table-list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 8px 16px;
}

.select-all {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px dashed color-mix(in srgb, var(--accent) 18%, transparent);
}

.desc-text {
  margin: 0 0 12px;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.actions {
  display: flex;
  gap: 12px;
}

/* ===== 移动端：勾选网格收紧为 2 列，导出按钮整行等分 ===== */
@media (max-width: 768px) {
  .page-title {
    margin-bottom: 14px;
  }

  .admin-backup .el-alert {
    margin-bottom: 12px !important;
  }

  .admin-card {
    margin-bottom: 12px;
    border-radius: 12px;
  }

  .admin-card :deep(.el-card__body) {
    padding: 14px 12px;
  }

  .admin-card :deep(.el-checkbox) {
    display: flex;
    align-items: center;
    min-height: 30px;
    margin-right: 0;
  }

  .admin-card :deep(.el-checkbox__label) {
    font-size: 0.85rem;
    padding-left: 8px;
  }

  .table-list {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 2px 10px;
  }

  .select-all {
    display: flex;
    gap: 8px;
    margin-top: 8px;
    padding-top: 8px;
  }

  .desc-text {
    font-size: 0.8rem;
    margin-bottom: 10px;
  }

  .actions {
    flex-direction: column;
    gap: 10px;
  }

  .actions .el-button {
    width: 100%;
    height: 44px;
    margin-left: 0 !important;
  }
}
</style>
