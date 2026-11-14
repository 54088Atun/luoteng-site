<template>
  <div class="admin-kb">
    <h1 class="page-title">知识库管理</h1>
    <p class="page-sub">条目正文为 Markdown；只有「已发布」会在前台 /kb 展示。</p>

    <div class="card">
      <div class="toolbar">
        <el-select v-model="filters.status" placeholder="全部状态" clearable style="width: 130px" @change="search">
          <el-option label="全部状态" value="" />
          <el-option label="草稿" value="draft" />
          <el-option label="已发布" value="published" />
        </el-select>
        <el-select v-model="filters.type" placeholder="全部类型" clearable style="width: 130px" @change="search">
          <el-option label="全部类型" value="" />
          <el-option v-for="t in typeOptions" :key="t.value" :label="t.label" :value="t.value" />
        </el-select>
        <el-input v-model="filters.q" placeholder="搜索标题 / 摘要" clearable style="width: 220px" @keyup.enter="search" />
        <el-button @click="search">搜索</el-button>
        <span class="spacer"></span>
        <el-button type="primary" @click="openCreate">新建条目</el-button>
      </div>

      <el-table v-loading="loading" :data="list" stripe style="width: 100%">
        <el-table-column label="标题" min-width="260">
          <template #default="{ row }">
            <b>{{ row.title }}</b>
            <span class="sub">{{ row.summary || '—' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="类型" width="100">
          <template #default="{ row }">{{ typeLabel(row.type) }}</template>
        </el-table-column>
        <el-table-column label="状态" width="100">
          <template #default="{ row }">
            <el-tag size="small" :type="row.status === 'published' ? 'success' : 'info'">
              {{ row.status === 'published' ? '已发布' : '草稿' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="发布时间" width="170">
          <template #default="{ row }">{{ row.published_at || '—' }}</template>
        </el-table-column>
        <el-table-column label="更新时间" width="170" prop="updated_at" />
        <el-table-column label="操作" width="210" fixed="right">
          <template #default="{ row }">
            <el-button link type="primary" size="small" @click="openEdit(row)">编辑</el-button>
            <el-button
              v-if="row.status === 'draft'"
              link
              type="success"
              size="small"
              @click="changeStatus(row, 'published')"
            >发布</el-button>
            <el-button v-else link type="warning" size="small" @click="changeStatus(row, 'draft')">下架</el-button>
            <el-button
              v-if="row.status === 'draft'"
              link
              type="danger"
              size="small"
              @click="remove(row)"
            >删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <div class="pager">
        <el-pagination
          v-model:current-page="page"
          :page-size="LIMIT"
          :total="total"
          :pager-count="7"
          layout="prev, pager, next, jumper"
          background
          @current-change="load"
        />
        <span class="page-info">共 {{ total }} 条</span>
      </div>
    </div>

    <el-dialog v-model="dialogVisible" :title="form.id ? '编辑条目' : '新建条目'" width="760px" :close-on-click-modal="false">
      <el-form label-width="80px">
        <el-form-item label="类型">
          <el-select v-model="form.type" style="width: 180px">
            <el-option v-for="t in typeOptions" :key="t.value" :label="t.label" :value="t.value" />
          </el-select>
        </el-form-item>
        <el-form-item label="标题" required>
          <el-input v-model="form.title" maxlength="200" show-word-limit />
        </el-form-item>
        <el-form-item label="摘要">
          <el-input v-model="form.summary" type="textarea" :rows="2" maxlength="500" show-word-limit placeholder="列表页用，一句话说清这条讲什么" />
        </el-form-item>
        <el-form-item label="正文">
          <el-input
            v-model="form.content"
            type="textarea"
            :rows="14"
            resize="vertical"
            class="kb-content"
            placeholder="Markdown：支持标题、列表、表格、代码块与链接"
          />
        </el-form-item>
        <el-form-item label="作者">
          <el-input v-model="form.author" placeholder="留空则显示「陆筒」" style="width: 220px" />
        </el-form-item>
        <el-form-item label="许可">
          <el-select v-model="form.licenseCode" filterable style="width: 280px">
            <el-option
              v-for="l in licenses"
              :key="l.code"
              :label="`${l.name}（tier ${l.tier}）`"
              :value="l.code"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="标签">
          <el-input v-model="form.tags" placeholder="逗号分隔，如：许可, 素材" />
        </el-form-item>
        <el-form-item label="关联素材">
          <el-input v-model="form.assetIds" placeholder="素材 ID，逗号分隔，如：3250, 3385" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button :loading="saving" @click="save('draft')">存为草稿</el-button>
        <el-button type="primary" :loading="saving" @click="save('published')">保存并发布</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin'

interface KbRow {
  id: number
  type: string
  title: string
  summary: string
  status: 'draft' | 'published'
  published_at?: string | null
  updated_at: string
}

interface LicenseOption {
  code: string
  name: string
  tier: number
}

const TYPE_OPTIONS = [
  { value: 'knowledge', label: '知识点' },
  { value: 'tutorial', label: '教程' },
  { value: 'case', label: '案例' },
  { value: 'faq', label: '问答' }
]

const api = useAdminApi()
const LIMIT = 20

const loading = ref(false)
const list = ref<KbRow[]>([])
const total = ref(0)
const page = ref(1)
const filters = reactive({ status: '', type: '', q: '' })

const typeOptions = TYPE_OPTIONS
const licenses = ref<LicenseOption[]>([])

const dialogVisible = ref(false)
const saving = ref(false)
const form = reactive({
  id: 0,
  type: 'knowledge',
  title: '',
  summary: '',
  content: '',
  author: '',
  licenseCode: 'by',
  tags: '',
  assetIds: ''
})

function typeLabel(t: string): string {
  return TYPE_OPTIONS.find((o) => o.value === t)?.label || t
}

async function load(): Promise<void> {
  loading.value = true
  try {
    const res = await api.getKbEntries({
      page: page.value,
      limit: LIMIT,
      status: filters.status,
      type: filters.type,
      q: filters.q
    })
    if (res && Array.isArray(res.list)) {
      list.value = res.list
      total.value = res.total || 0
    } else {
      list.value = []
      total.value = 0
    }
  } catch (e) {
    console.error('[AdminKb] 列表加载失败', e)
    ElMessage.error('列表加载失败')
  } finally {
    loading.value = false
  }
}

function search(): void {
  page.value = 1
  load()
}

async function loadMeta(): Promise<void> {
  try {
    const res = await api.getKbMeta()
    if (res && Array.isArray(res.licenses)) licenses.value = res.licenses
  } catch (e) {
    console.error('[AdminKb] 许可字典加载失败', e)
  }
}

function resetForm(): void {
  form.id = 0
  form.type = 'knowledge'
  form.title = ''
  form.summary = ''
  form.content = ''
  form.author = ''
  form.licenseCode = 'by'
  form.tags = ''
  form.assetIds = ''
}

function openCreate(): void {
  resetForm()
  dialogVisible.value = true
}

async function openEdit(row: KbRow): Promise<void> {
  try {
    const res = await api.getKbEntry(row.id)
    const e = res && res.entry
    if (!e) {
      ElMessage.error('条目读取失败')
      return
    }
    form.id = e.id
    form.type = e.type
    form.title = e.title
    form.summary = e.summary || ''
    form.content = e.content || ''
    form.author = e.author || ''
    form.licenseCode = e.license_code || 'by'
    form.tags = Array.isArray(e.tags) ? e.tags.join(', ') : ''
    form.assetIds = Array.isArray(e.asset_ids) ? e.asset_ids.join(', ') : ''
    dialogVisible.value = true
  } catch (err) {
    console.error('[AdminKb] 条目读取失败', err)
    ElMessage.error('条目读取失败')
  }
}

function splitList(raw: string): string[] {
  return raw.split(/[,，]/).map((s) => s.trim()).filter((s) => s !== '')
}

async function save(status: 'draft' | 'published'): Promise<void> {
  if (!form.title.trim()) {
    ElMessage.warning('标题不能为空')
    return
  }
  if (status === 'published' && !form.content.trim()) {
    ElMessage.warning('发布前需要填写正文')
    return
  }
  saving.value = true
  try {
    const res = await api.saveKbEntry({
      id: form.id || undefined,
      type: form.type,
      title: form.title,
      summary: form.summary,
      content: form.content,
      author: form.author,
      license_code: form.licenseCode,
      tags: splitList(form.tags),
      asset_ids: splitList(form.assetIds).map((x) => Number(x)).filter((n) => Number.isInteger(n) && n > 0),
      status
    })
    if (res && res.ok) {
      ElMessage.success(status === 'published' ? '已发布' : '已存草稿')
      dialogVisible.value = false
      load()
    } else {
      ElMessage.error((res && res.msg) || '保存失败')
    }
  } catch (e) {
    console.error('[AdminKb] 保存失败', e)
    ElMessage.error('保存失败')
  } finally {
    saving.value = false
  }
}

async function changeStatus(row: KbRow, status: 'draft' | 'published'): Promise<void> {
  const res = await api.setKbStatus(row.id, status)
  if (res && res.ok) {
    ElMessage.success(status === 'published' ? '已发布' : '已下架')
    load()
  } else {
    ElMessage.error((res && res.msg) || '操作失败')
  }
}

async function remove(row: KbRow): Promise<void> {
  try {
    await ElMessageBox.confirm(`删除草稿「${row.title}」？此操作不可恢复。`, '删除条目', {
      confirmButtonText: '删除',
      cancelButtonText: '取消',
      type: 'warning'
    })
  } catch {
    return
  }
  const res = await api.deleteKbEntry(row.id)
  if (res && res.ok) {
    ElMessage.success('已删除')
    load()
  } else {
    ElMessage.error((res && res.msg) || '删除失败')
  }
}

onMounted(() => {
  loadMeta()
  load()
})
</script>

<style scoped>
.admin-kb {
  padding: 24px;
  color: var(--text);
}
.page-title {
  margin: 0 0 6px;
  font-size: 24px;
  font-weight: 600;
}
.page-sub {
  margin: 0 0 20px;
  color: var(--text-dim);
  font-size: 13px;
}
.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 18px;
}
.toolbar {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}
.spacer {
  flex: 1;
}
.sub {
  display: block;
  margin-top: 2px;
  color: var(--text-dim);
  font-size: 12px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 520px;
}
.pager {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: 16px;
}
.page-info {
  color: var(--text-dim);
  font-size: 13px;
}
.kb-content :deep(textarea) {
  font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
  font-size: 13px;
  line-height: 1.7;
}
</style>
