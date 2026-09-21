<template>
  <div class="admin-artworks">
    <div class="page-title-row">
      <h1 class="page-title">作品管理</h1>
      <el-button v-if="!auth.isObserver" type="primary" @click="openAdd">新增作品</el-button>
    </div>

    <div class="toolbar card">
      <el-input
        v-model="query.search"
        placeholder="搜索标题/描述..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-select v-model="query.status" placeholder="全部状态" class="status-select" clearable>
        <el-option label="全部状态" value="" />
        <el-option label="已发布" value="published" />
        <el-option label="草稿" value="draft" />
        <el-option label="隐藏" value="hidden" />
      </el-select>
      <el-button type="primary" @click="handleSearch">搜索</el-button>
    </div>

    <div class="card">
      <el-table v-loading="loading" :data="items" stripe style="width: 100%" class="desk-table">
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column label="封面" width="100">
          <template #default="{ row }">
            <el-image
              v-if="row.image_url"
              :src="row.image_url"
              fit="cover"
              class="thumb"
              :preview-src-list="[row.image_url]"
            />
            <span v-else class="text-gray-500">无</span>
          </template>
        </el-table-column>
        <el-table-column prop="title" label="标题" min-width="160" show-overflow-tooltip />
        <!-- 归属列：用户投稿必须能一眼看出属于谁，后台编辑不改变归属 -->
        <el-table-column label="作者" width="150">
          <template #default="{ row }">
            <span v-if="row.author_id" class="author-cell">
              <el-tag type="success" size="small" effect="plain">用户投稿</el-tag>
              <span class="author-name">{{ row.author_name || row.author_username || ('用户 ' + row.author_id) }}</span>
            </span>
            <span v-else class="text-gray-500">官方作品</span>
          </template>
        </el-table-column>
        <el-table-column prop="category" label="分类" width="100" />
        <el-table-column label="状态" width="100">
          <template #default="{ row }">
            <el-tag :type="statusTagType(row.status)" size="small">{{ statusName(row.status) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="sort_order" label="排序" width="80" />
        <el-table-column prop="created_at" label="创建时间" width="170" />
        <el-table-column label="操作" width="240" fixed="right">
          <template #default="{ row }">
            <el-button v-if="!auth.isObserver" link type="primary" size="small" @click="move(row, 'up')">上移</el-button>
            <el-button v-if="!auth.isObserver" link type="primary" size="small" @click="move(row, 'down')">下移</el-button>
            <el-button v-if="!auth.isObserver" link type="primary" size="small" @click="openEdit(row)">编辑</el-button>
            <el-button
              v-if="!auth.isObserver"
              link
              :type="row.status === 'published' ? 'warning' : 'success'"
              size="small"
              @click="toggleStatus(row)"
            >
              {{ row.status === 'published' ? '下架' : '发布' }}
            </el-button>
            <el-button v-if="!auth.isObserver" link type="danger" size="small" @click="confirmDelete(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="items.length">
        <article v-for="row in items" :key="row.id" class="mob-card">
          <div class="mob-head">
            <div class="mob-cover">
              <el-image
                v-if="row.image_url"
                :src="row.image_url"
                fit="cover"
                :preview-src-list="[row.image_url]"
              />
              <span v-else class="mob-cover-fb">🎨</span>
            </div>
            <div class="mob-main">
              <p class="mob-name">{{ row.title }}</p>
              <div class="mob-tags">
                <span class="mob-tag">{{ row.category || '未分类' }}</span>
                <el-tag :type="statusTagType(row.status)" size="small">{{ statusName(row.status) }}</el-tag>
                <el-tag v-if="row.author_id" type="success" size="small" effect="plain">用户投稿</el-tag>
              </div>
            </div>
          </div>
          <div class="mob-fields">
            <div class="mob-field"><label>ID</label><span>{{ row.id }}</span></div>
            <div class="mob-field"><label>作者</label><span>{{ row.author_id ? (row.author_name || row.author_username || ('用户 ' + row.author_id)) : '官方作品' }}</span></div>
            <div class="mob-field"><label>排序</label><span>{{ row.sort_order }}</span></div>
            <div class="mob-field"><label>创建时间</label><span>{{ row.created_at }}</span></div>
          </div>
          <div v-if="!auth.isObserver" class="mob-actions">
            <button type="button" class="mob-action" @click="move(row, 'up')">↑ 上移</button>
            <button type="button" class="mob-action" @click="move(row, 'down')">↓ 下移</button>
            <button type="button" class="mob-action mob-action--primary" @click="openEdit(row)">编辑</button>
            <button
              type="button"
              class="mob-action"
              :class="row.status === 'published' ? 'mob-action--warn' : ''"
              @click="toggleStatus(row)"
            >{{ row.status === 'published' ? '下架' : '发布' }}</button>
            <button type="button" class="mob-action mob-action--danger" @click="confirmDelete(row)">删除</button>
          </div>
          <p v-else class="mob-readonly">仅查看</p>
        </article>
        </template>
        <div v-else class="mob-empty">暂无作品</div>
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

    <el-dialog
      v-model="dialogVisible"
      :title="dialogTitle"
      width="700px"
      :close-on-click-modal="false"
      destroy-on-close
    >
      <el-form ref="formRef" :model="form" :rules="rules" label-width="80px">
        <!-- 归属只读：管理员编辑内容不会改变作品归属，这里明确告知，避免误以为可改 -->
        <el-form-item v-if="isEdit" label="归属">
          <div class="owner-row">
            <template v-if="form.author_id">
              <el-tag type="success" size="small" effect="plain">用户投稿</el-tag>
              <span class="owner-name">{{ form.author_name || form.author_username || ('用户 ' + form.author_id) }}</span>
              <span class="owner-tip">归属固定为该作者，保存编辑不会改变归属；改动会通知作者。</span>
            </template>
            <template v-else>
              <span class="owner-name">官方作品</span>
              <span class="owner-tip">无作者归属（管理员创建）。</span>
            </template>
          </div>
        </el-form-item>
        <el-form-item label="标题" prop="title">
          <el-input v-model="form.title" placeholder="请输入作品标题" />
        </el-form-item>
        <el-form-item label="描述" prop="description">
          <el-input v-model="form.description" type="textarea" :rows="3" placeholder="请输入作品描述" />
          <ai-writer-bar
            v-model="form.description"
            v-model:ai-assisted="form.ai_assisted"
            context="作品集卡片展示的一句话描述"
            perm="artworks"
          />
        </el-form-item>
        <el-form-item label="内容" prop="content">
          <el-input v-model="form.content" type="textarea" :rows="4" placeholder="请输入作品内容" />
          <ai-writer-bar
            v-model="form.content"
            v-model:ai-assisted="form.ai_assisted"
            context="作品详情页的详细介绍"
            perm="artworks"
          />
        </el-form-item>
        <el-form-item label="分类" prop="category">
          <el-select v-model="form.category" placeholder="请选择分类" allow-create filterable>
            <el-option
              v-for="c in categoryOptions"
              :key="c.name"
              :label="c.name"
              :value="c.name"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="标签" prop="tags">
          <el-select
            v-model="form.tags"
            multiple
            filterable
            allow-create
            default-first-option
            placeholder="输入标签后回车，最多 20 个"
            style="width: 100%"
          >
            <el-option
              v-for="t in tagSuggestions"
              :key="t.name"
              :label="t.name"
              :value="t.name"
            />
          </el-select>
          <div v-if="!auth.isObserver && auth.canManageModule('artworks')" class="ai-tag-row">
            <el-button
              size="small"
              type="primary"
              plain
              :loading="aiExtracting"
              @click="aiExtractTagsSummary"
            >AI 提取标签与摘要</el-button>
            <span v-if="aiExtractTip" class="ai-tag-tip">{{ aiExtractTip }}</span>
          </div>
        </el-form-item>
        <el-form-item label="状态" prop="status">
          <el-select v-model="form.status" placeholder="请选择状态">
            <el-option label="已发布" value="published" />
            <el-option label="草稿" value="draft" />
            <el-option label="隐藏" value="hidden" />
          </el-select>
        </el-form-item>
        <el-form-item label="封面图" prop="image_url">
          <el-input v-model="form.image_url" placeholder="图片 URL 或上传后自动填充" />
          <el-upload
            class="upload-inline"
            action="#"
            :http-request="uploadImage"
            :show-file-list="false"
            accept="image/*"
          >
            <el-button size="small" type="primary" :loading="uploading">上传封面</el-button>
          </el-upload>
        </el-form-item>
        <el-form-item label="附件" prop="file_url">
          <el-input v-model="form.file_url" placeholder="文件 URL 或上传后自动填充" />
          <el-upload
            class="upload-inline"
            action="#"
            :http-request="uploadFile"
            :show-file-list="false"
          >
            <el-button size="small" type="primary" :loading="uploading">上传附件</el-button>
          </el-upload>
        </el-form-item>
        <el-form-item label="排序" prop="sort_order">
          <el-input-number v-model="form.sort_order" :min="0" />
        </el-form-item>
      </el-form>
      <template #footer>
        <span class="dialog-footer">
          <el-button @click="dialogVisible = false">取消</el-button>
          <el-button type="primary" :loading="saving" @click="handleSave">保存</el-button>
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
// P0-17：/admin/ai_writer.php 已改为 SSE 流式端点，useApi().post() 会把整条流当
// JSON 解析而失败，故改用通用流式客户端。
import { streamAiRequest } from '@/composables/useAi.js'
import AiWriterBar from '@/components/admin/AiWriterBar.vue'

const adminApi = useAdminApi()
const auth = useAuthStore()

const aiExtracting = ref(false)
const aiExtractTip = ref('')

const loading = ref(false)
const saving = ref(false)
const uploading = ref(false)
const items = ref([])
const total = ref(0)
const perPage = ref(12)
const totalPages = ref(0)

const query = reactive({
  page: 1,
  search: '',
  status: ''
})

const dialogVisible = ref(false)
const isEdit = ref(false)
const dialogTitle = computed(() => (isEdit.value ? '编辑作品' : '新增作品'))
const formRef = ref(null)

const form = reactive({
  id: null,
  title: '',
  description: '',
  content: '',
  image_url: '',
  file_url: '',
  category: '插画',
  tags: [],
  status: 'draft',
  sort_order: 0,
  // P0-5：文本是否曾采纳 AI 文案（仅内部追溯，不参与前台展示）
  ai_assisted: false,
  // 归属信息只读展示用，绝不参与提交（后端也不接受修改）
  author_id: null,
  author_name: '',
  author_username: ''
})

const categoryOptions = ref([])
const tagSuggestions = ref([])

async function loadTaxonomy() {
  try {
    const [catRes, tagRes] = await Promise.all([
      adminApi.getCategories(),
      adminApi.getTagCloud()
    ])
    if (catRes.success) categoryOptions.value = catRes.data?.categories || []
    if (tagRes.success) tagSuggestions.value = tagRes.data?.tags || []
  } catch (e) {
    // 静默失败，不阻断作品管理
  }
}

const rules = {
  title: [{ required: true, message: '请输入标题', trigger: 'blur' }],
  status: [{ required: true, message: '请选择状态', trigger: 'change' }]
}

/* AI-04：AI 提取作品标签与一句话摘要（纯文本，无需图片能力） */
async function aiExtractTagsSummary() {
  if (aiExtracting.value) return
  const source = [form.title, form.description, form.content]
    .map((s) => (s || '').trim())
    .filter(Boolean)
    .join('\n')
  if (!source) {
    ElMessage.warning('请先填写标题、描述或内容，再让 AI 提取标签与摘要')
    return
  }
  aiExtracting.value = true
  aiExtractTip.value = ''
  try {
    // P0-17：端点已流式化，正文以 done 帧的 text 为准；若端点未带则退回累积的 delta。
    // 仍保持「标签：/摘要：」的文本解析口径不变，避免改动下游合并逻辑。
    const res = await streamAiRequest('/admin/ai_writer.php', {
      action: 'extract_tags',
      text: source.slice(0, 2000),
      context: '陆筒工作室作品集：为作品卡片提取展示标签与一句话摘要'
    })
    if (res.cancelled) return
    if (res.needLogin) {
      ElMessage.error('登录状态已失效，请重新登录后再用 AI 提取')
      return
    }
    const doneText = res.done && typeof res.done.text === 'string' ? res.done.text : ''
    const out = String(doneText || res.text || '').trim()
    if (!res.ok || !out) {
      ElMessage.error(res.message || 'AI 提取失败')
      return
    }
    const tagMatch = out.match(/标签[:：]\s*([^\n]+)/)
    const sumMatch = out.match(/摘要[:：]\s*([^\n]+)/)
    if (!tagMatch && !sumMatch) {
      ElMessageBox.alert(out.slice(0, 800), 'AI 返回内容（请手动整理）', { type: 'info' })
      return
    }
    const gotTags = []
    if (tagMatch) {
      const had = new Set(form.tags)
      const parsed = String(tagMatch[1])
        .split(/[、,，;；|]/u)
        .map((t) => t.trim())
        .filter((t) => t && t.length <= 20)
      const added = parsed.filter((t) => !had.has(t))
      const merged = [...form.tags, ...added].slice(0, 20)
      if (merged.length > form.tags.length) {
        form.tags = merged
        gotTags.push(...added)
      }
    }
    let summaryUsed = false
    if (sumMatch && String(sumMatch[1]).trim()) {
      const summary = String(sumMatch[1]).trim()
      if (!form.description.trim()) {
        form.description = summary
        summaryUsed = true
      } else {
        aiExtractTip.value = `摘要建议：${summary}（未覆盖现有描述）`
      }
    }
    const tagCount = gotTags.length || form.tags.length
    ElMessage.success(
      summaryUsed
        ? `已生成 ${tagCount} 个标签并填入摘要`
        : `已生成 ${tagCount} 个标签`
    )
  } catch (e) {
    ElMessage.error(e?.message || 'AI 服务异常，请稍后再试')
  } finally {
    aiExtracting.value = false
  }
}

const statusMap = {
  published: '已发布',
  draft: '草稿',
  hidden: '隐藏'
}

function statusName(status) {
  return statusMap[status] || status
}

function statusTagType(status) {
  if (status === 'published') return 'success'
  if (status === 'draft') return 'info'
  if (status === 'hidden') return 'warning'
  return ''
}

async function loadData() {
  loading.value = true
  try {
    const res = await adminApi.getArtworks({
      page: query.page,
      search: query.search,
      status: query.status
    })
    if (res.ok) {
      items.value = res.artworks || []
      total.value = res.total || 0
      perPage.value = res.per_page || 12
      totalPages.value = Math.ceil(total.value / perPage.value)
    } else {
      ElMessage.error(res.msg || '获取作品列表失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取作品列表失败')
  } finally {
    loading.value = false
  }
}

function handleSearch() {
  query.page = 1
  loadData()
}

function resetForm() {
  form.id = null
  form.title = ''
  form.description = ''
  form.content = ''
  form.image_url = ''
  form.file_url = ''
  form.category = categoryOptions.value[0]?.name || '插画'
  form.tags = []
  form.status = 'draft'
  form.sort_order = 0
  form.ai_assisted = false
  form.author_id = null
  form.author_name = ''
  form.author_username = ''
  if (formRef.value) {
    formRef.value.resetFields()
  }
}

function openAdd() {
  isEdit.value = false
  resetForm()
  dialogVisible.value = true
}

async function openEdit(row) {
  isEdit.value = true
  resetForm()
  try {
    const res = await adminApi.getArtwork(row.id)
    if (res.ok) {
      Object.assign(form, {
        id: res.artwork.id,
        title: res.artwork.title || '',
        description: res.artwork.description || '',
        content: res.artwork.content || '',
        image_url: res.artwork.image_url || '',
        file_url: res.artwork.file_url || '',
        category: res.artwork.category || '插画',
        tags: Array.isArray(res.artwork.tags) ? res.artwork.tags : [],
        status: res.artwork.status || 'draft',
        sort_order: res.artwork.sort_order || 0,
        ai_assisted: !!res.artwork.ai_assisted,
        author_id: res.artwork.author_id || null,
        author_name: res.artwork.author_name || '',
        author_username: res.artwork.author_username || ''
      })
      dialogVisible.value = true
    } else {
      ElMessage.error(res.msg || '获取作品失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取作品失败')
  }
}

async function handleSave() {
  const valid = await formRef.value.validate().catch(() => false)
  if (!valid) return

  saving.value = true
  try {
    const payload = {
      title: form.title,
      description: form.description,
      content: form.content,
      image_url: form.image_url,
      file_url: form.file_url,
      category: form.category,
      tags: form.tags,
      status: form.status,
      sort_order: form.sort_order,
      // P0-5：随记录提交 AI 参与痕迹；后端按「粘性」处理，只置 1 不清零
      ai_assisted: form.ai_assisted
    }
    let res
    if (isEdit.value) {
      payload.id = form.id
      res = await adminApi.updateArtwork(payload)
    } else {
      res = await adminApi.createArtwork(payload)
    }
    if (res.ok) {
      ElMessage.success(isEdit.value ? '更新成功' : '创建成功')
      dialogVisible.value = false
      loadData()
    } else {
      ElMessage.error(res.msg || '保存失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function toggleStatus(row) {
  const next = row.status === 'published' ? 'hidden' : 'published'
  const label = row.status === 'published' ? '下架' : '发布'
  try {
    const res = await adminApi.patchArtworkStatus(row.id, next)
    if (res.ok) {
      ElMessage.success(`${label}成功`)
      loadData()
    } else {
      ElMessage.error(res.msg || `${label}失败`)
    }
  } catch (err) {
    ElMessage.error(err?.message || `${label}失败`)
  }
}

async function move(row, direction) {
  try {
    const res = await adminApi.reorderArtwork(row.id, direction)
    if (res.ok) {
      ElMessage.success('排序已更新')
      loadData()
    } else {
      ElMessage.error(res.msg || '排序失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '排序失败')
  }
}

function confirmDelete(row) {
  ElMessageBox.confirm(
    `确定删除作品 "${row.title}" 吗？`,
    '删除确认',
    { confirmButtonText: '删除', cancelButtonText: '取消', type: 'warning' }
  )
    .then(async () => {
      const res = await adminApi.deleteArtwork(row.id)
      if (res.ok) {
        ElMessage.success('删除成功')
        loadData()
      } else {
        ElMessage.error(res.msg || '删除失败')
      }
    })
    .catch(() => {})
}

async function uploadImage(options) {
  uploading.value = true
  try {
    const formData = new FormData()
    formData.append('file', options.file)
    const res = await adminApi.uploadFile(formData)
    if (res.ok && res.url) {
      form.image_url = res.url
      ElMessage.success('封面上传成功')
    } else {
      ElMessage.error(res.msg || '上传失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '上传失败')
  } finally {
    uploading.value = false
  }
}

async function uploadFile(options) {
  uploading.value = true
  try {
    const formData = new FormData()
    formData.append('file', options.file)
    const res = await adminApi.uploadFile(formData)
    if (res.ok && res.url) {
      form.file_url = res.url
      ElMessage.success('附件上传成功')
    } else {
      ElMessage.error(res.msg || '上传失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '上传失败')
  } finally {
    uploading.value = false
  }
}

onMounted(() => {
  loadTaxonomy()
  loadData()
})
</script>

<style scoped>
.admin-artworks {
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

.toolbar {
  display: flex;
  gap: 12px;
  margin-bottom: 20px;
  align-items: center;
  flex-wrap: wrap;
}

.search-input {
  width: 320px;
}

.status-select {
  width: 140px;
}

.card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 20px;
}

.thumb {
  width: 60px;
  height: 60px;
  border-radius: 4px;
  overflow: hidden;
  background-color: var(--bg);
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

.upload-inline {
  display: inline-block;
  margin-top: 8px;
}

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
:deep(.el-select .el-input__wrapper),
:deep(.el-input-number__decrease),
:deep(.el-input-number__increase) {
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

:deep(.el-form-item__label) {
  color: var(--text);
}

:deep(.el-button--primary) {
  --el-button-bg-color: var(--accent);
  --el-button-border-color: var(--accent);
  --el-button-text-color: var(--bg);
  --el-button-hover-bg-color: var(--accent2);
  --el-button-hover-border-color: var(--accent2);
}

.ai-tag-row {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: 8px;
  flex-wrap: wrap;
}

.ai-tag-tip {
  font-size: 0.78rem;
  color: var(--text-dim);
  line-height: 1.5;
}

/* ===== 移动端：表格隐去后让卡片列表自然呈现 ===== */
@media (max-width: 768px) {
  .admin-artworks {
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

  .status-select {
    width: 0;
    flex: 1 1 auto;
  }

  .pagination-row {
    justify-content: center;
    margin-top: 14px;
  }

  .page-info {
    font-size: 12px;
  }
}

/* 作者归属：列表里用「标签 + 名称」两段式，避免长昵称挤掉标题 */
.author-cell {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.author-cell .author-name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* 编辑弹窗内的只读归属提示 */
.owner-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  line-height: 1.6;
}

.owner-row .owner-name {
  color: var(--text);
  font-weight: 600;
}

.owner-row .owner-tip {
  color: var(--text-dim);
  font-size: 12px;
}
</style>
