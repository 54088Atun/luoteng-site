<template>
  <div class="admin-media">
    <div class="page-title-row">
      <h1 class="page-title">文件 / 媒体库</h1>
      <div class="header-actions">
        <el-upload
          v-if="!auth.isObserver"
          action="#"
          :http-request="uploadMedia"
          :show-file-list="false"
          :multiple="false"
          accept=".jpg,.jpeg,.png,.gif,.webp,.zip"
          :disabled="uploading"
        >
          <el-button type="primary" :loading="uploading">上传到当前分类</el-button>
        </el-upload>
      </div>
    </div>

    <div class="toolbar card">
      <el-radio-group v-model="activeType" @change="load">
        <el-radio-button value="images">图片（jpg/png/gif/webp）</el-radio-button>
        <el-radio-button value="files">文件（zip）</el-radio-button>
      </el-radio-group>
      <el-input
        v-model="search"
        placeholder="按文件名筛选..."
        clearable
        class="search-input"
      />
      <div v-if="!auth.isObserver" class="toolbar-actions">
        <template v-if="selected.size">
          <el-button size="small" @click="clearSelection">取消选择 ({{ selected.size }})</el-button>
          <el-button size="small" @click="selectAllVisible">全选当前 {{ filteredFiles.length }} 项</el-button>
          <el-button size="small" type="danger" :loading="deletingBatch" @click="confirmBatchDelete">
            批量删除
          </el-button>
        </template>
      </div>
    </div>

    <div v-loading="loading" class="media-grid-wrap card">
      <div v-if="filteredFiles.length === 0" class="empty-hint">
        {{ auth.isObserver ? `暂无${activeType === 'images' ? '图片' : '文件'}` : `暂无${activeType === 'images' ? '图片' : '文件'}，点右上角上传。` }}
      </div>
      <div v-else class="media-grid">
        <div
          v-for="f in filteredFiles"
          :key="f.url"
          class="media-item"
          :class="{ 'is-selected': selected.has(f.url) }"
          @click="toggleSelect(f)"
        >
          <span v-if="!auth.isObserver" class="media-check" :class="{ on: selected.has(f.url) }">
            {{ selected.has(f.url) ? '✓' : '' }}
          </span>
          <div class="media-thumb" @click.stop>
            <el-image
              v-if="f.url.toLowerCase().match(/\.(jpg|jpeg|png|gif|webp)$/i)"
              :src="f.url"
              fit="cover"
              :preview-src-list="[f.url]"
              lazy
            />
            <span v-else class="file-icon">📦</span>
          </div>
          <div class="media-meta">
            <div class="media-name" :title="f.name">{{ f.name }}</div>
            <div class="media-sub">{{ formatSize(f.size) }} · {{ f.mtime }}</div>
            <div class="media-copy">
              <span
                class="ref-badge"
                :class="f.referenced ? 'is-ref' : ''"
                :title="f.referenced ? `已引用 ${f.refs} 处` : '未被任何作品引用'"
              >{{ f.referenced ? `已引用 ${f.refs}` : '未引用' }}</span>
              <button
                v-if="!auth.isObserver"
                class="copy-btn"
                type="button"
                title="复制图片地址"
                @click.stop="copyUrl(f.url)"
              >
                📋
              </button>
            </div>
          </div>
          <el-button
            v-if="!auth.isObserver"
            class="media-delete"
            type="danger"
            size="small"
            circle
            title="删除"
            @click.stop="confirmDelete(f)"
          >×</el-button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { UploadRequestOptions } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'

/** 媒体库中的一个文件 */
interface MediaFile {
  name: string
  url: string
  size: number
  mtime: string
  /** 是否被作品引用（引用中的文件禁止删除） */
  referenced: boolean
  refs: number
}

const auth = useAuthStore()
const adminApi = useAdminApi()

const activeType = ref('images')
const files = ref<MediaFile[]>([])
const search = ref('')
const loading = ref(false)
const uploading = ref(false)
const deletingBatch = ref(false)
const selected = ref<Set<string>>(new Set())

const filteredFiles = computed(() => {
  const kw = search.value.trim().toLowerCase()
  if (!kw) return files.value
  return files.value.filter(f => f.name.toLowerCase().includes(kw))
})

/* ===== 多选 ===== */
function toggleSelect(f: MediaFile): void {
  const s = new Set(selected.value)
  if (s.has(f.url)) s.delete(f.url)
  else s.add(f.url)
  selected.value = s
}

function clearSelection(): void {
  selected.value = new Set()
}

function selectAllVisible(): void {
  const s = new Set(selected.value)
  filteredFiles.value.forEach((f) => s.add(f.url))
  selected.value = s
}

async function confirmBatchDelete(): Promise<void> {
  const urls = [...selected.value]
  if (!urls.length) return
  const names = urls.map((u) => u.split('/').pop()).join('、')
  try {
    await ElMessageBox.confirm(`确定批量删除选中的 ${urls.length} 个文件吗？\n${names}\n被内容引用的文件会自动跳过。此操作不可恢复。`, '批量删除确认', {
      confirmButtonText: '删除',
      cancelButtonText: '取消',
      type: 'warning'
    })
  } catch {
    return
  }
  deletingBatch.value = true
  try {
    const res = await adminApi.deleteMediaBatch(urls)
    if (res.success) {
      ElMessage.success(res.message || '批量删除完成')
    } else {
      ElMessage.error(res.message || '批量删除失败')
    }
    selected.value = new Set()
    load()
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '批量删除失败')
  } finally {
    deletingBatch.value = false
  }
}

function formatSize(bytes: number): string {
  if (bytes < 1024) return bytes + ' B'
  if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB'
  return (bytes / 1024 / 1024).toFixed(2) + ' MB'
}

async function load(): Promise<void> {
  loading.value = true
  try {
    const res = await adminApi.getMedia(activeType.value)
    if (res.success) {
      files.value = res.data?.files || []
    } else {
      ElMessage.error(res.message || '加载媒体库失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '加载媒体库失败')
  } finally {
    loading.value = false
  }
}

async function uploadMedia(options: UploadRequestOptions): Promise<void> {
  uploading.value = true
  try {
    const formData = new FormData()
    formData.append('file', options.file)
    const res = await adminApi.uploadFile(formData)
    // 同 ImageInput：upload.php 的 url 在顶层，data 层被归一化为 null
    if (res.ok && res.url) {
      ElMessage.success('上传成功')
      load()
    } else {
      ElMessage.error(res.message || '上传失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '上传失败')
  } finally {
    uploading.value = false
  }
}

async function confirmDelete(f: MediaFile): Promise<void> {
  if (f.referenced) {
    ElMessage.warning(`文件正被 ${f.refs} 处引用，不能删除`)
    return
  }
  try {
    await ElMessageBox.confirm(`确定删除文件「${f.name}」吗？此操作不可恢复。`, '删除确认', {
      confirmButtonText: '删除',
      cancelButtonText: '取消',
      type: 'warning'
    })
  } catch {
    return
  }
  const res = await adminApi.deleteMedia(f.url)
  if (res.success) {
    const s = new Set(selected.value)
    s.delete(f.url)
    selected.value = s
    ElMessage.success(res.message || '已删除')
    load()
  } else {
    ElMessage.error(res.message || '删除失败')
  }
}

function copyUrl(url: string): void {
  navigator.clipboard?.writeText(url).then(
    () => ElMessage.success('地址已复制'),
    () => ElMessage.warning('复制失败，请手动复制：' + url)
  )
}

onMounted(load)
</script>

<style scoped>
.admin-media {
  padding: 24px;
  color: var(--text);
}

.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}

.page-title {
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
  margin: 0;
}

.header-actions {
  display: flex;
  gap: 10px;
}

.toolbar {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 16px;
  flex-wrap: wrap;
}

.search-input {
  width: 240px;
}

.card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
}

.media-grid-wrap {
  padding: 16px;
}

.empty-hint {
  text-align: center;
  padding: 60px 0;
  color: var(--text-dim);
  font-size: 0.95rem;
}

.media-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 14px;
}

.media-item {
  position: relative;
  border: 1px solid var(--border);
  border-radius: 8px;
  overflow: hidden;
  background: var(--bg);
  transition: border-color 0.2s;
  cursor: default;
}

.media-item:hover {
  border-color: var(--accent);
}

.media-item.is-selected {
  border-color: var(--accent);
  box-shadow: 0 0 0 1px var(--accent) inset;
}

.media-check {
  position: absolute;
  top: 6px;
  left: 6px;
  z-index: 3;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: 1.5px solid rgba(255, 255, 255, 0.85);
  background: rgba(15, 18, 24, 0.45);
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  line-height: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background 0.2s, transform 0.15s;
}

.media-item:hover .media-check {
  transform: scale(1.08);
}

.media-check.on {
  background: var(--accent);
  border-color: var(--accent);
}

.toolbar-actions {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.media-thumb {
  height: 130px;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  background: var(--bg);
}

.media-thumb :deep(.el-image) {
  width: 100%;
  height: 100%;
}

.file-icon {
  font-size: 2.5rem;
}

.media-meta {
  padding: 8px 10px;
}

.media-name {
  font-size: 0.8rem;
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.media-sub {
  font-size: 0.72rem;
  color: var(--text-dim);
  margin: 3px 0 6px;
}

.media-copy {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  margin: 6px -4px -6px;
  padding: 6px 8px;
  background: color-mix(in srgb, var(--text-dim) 8%, transparent);
  border-radius: 6px;
  position: relative;
  z-index: 1;
}

.ref-badge {
  flex: 1;
  min-width: 0;
  font-size: 11px;
  line-height: 1.4;
  color: var(--text-dim);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ref-badge.is-ref {
  color: var(--accent);
  font-weight: 600;
}

.copy-btn {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 26px;
  height: 26px;
  padding: 0 6px;
  border: 1px solid color-mix(in srgb, var(--accent) 45%, transparent);
  background: color-mix(in srgb, var(--accent) 12%, var(--surface));
  color: var(--accent);
  font-size: 13px;
  font-weight: 600;
  line-height: 1;
  border-radius: 6px;
  cursor: pointer;
  transition: all 0.2s;
}

.copy-btn:hover {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
}

.media-delete {
  position: absolute;
  top: 6px;
  right: 6px;
  width: 26px;
  height: 26px;
}

@media (hover: hover) {
  .media-item:hover .media-delete {
    opacity: 1;
  }
}

/* ===== 移动端：图片流变 3 列缩略图网格 + 工具行整行 ===== */
@media (max-width: 768px) {
  .admin-media {
    padding: 0;
  }

  .toolbar {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
    margin-bottom: 12px;
    padding: 12px;
  }

  .toolbar .el-radio-group {
    display: flex;
    width: 100%;
  }

  .toolbar :deep(.el-radio-button) {
    flex: 1 1 0;
  }

  .toolbar :deep(.el-radio-button__inner) {
    width: 100%;
    padding: 10px 4px;
    border-radius: 0 !important;
    white-space: nowrap;
  }

  .search-input {
    width: 100%;
  }

  .media-grid-wrap {
    background: transparent;
    border: none;
    padding: 0;
  }

  .empty-hint {
    padding: 40px 0;
    font-size: 0.85rem;
  }

  .media-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }

  .media-item {
    border-radius: 10px;
  }

  .media-thumb {
    height: 74px;
  }

  .file-icon {
    font-size: 1.6rem;
  }

  .media-meta {
    padding: 6px 7px;
  }

  .media-name {
    font-size: 0.68rem;
    line-height: 1.35;
  }

  .media-sub {
    font-size: 0.58rem;
    margin: 2px 0 5px;
  }

  .media-copy {
    margin: 4px -3px -5px;
    padding: 4px 6px;
    gap: 4px;
  }

  .ref-badge {
    font-size: 0.58rem;
  }

  .copy-btn {
    min-width: 24px;
    height: 24px;
    font-size: 12px;
    border-radius: 6px;
  }

  .media-delete {
    top: 4px;
    right: 4px;
    width: 26px;
    height: 26px;
  }
}

:deep(.el-table) {
  background: transparent;
}

:deep(.el-button--primary) {
  background-color: var(--accent);
  border-color: var(--accent);
  color: var(--bg);
}
</style>
