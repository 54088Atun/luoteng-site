<template>
  <div v-loading="loading" class="admin-categories">
    <h1 class="page-title">作品分类 / 标签</h1>

    <el-card class="admin-card" shadow="never">
      <template #header>
        <div class="card-header">
          <span>作品分类</span>
          <el-button v-if="!auth.isObserver" type="primary" size="small" @click="openAdd">
            新增分类
          </el-button>
        </div>
      </template>

      <el-table :data="categories" stripe style="width: 100%" class="desk-table">
        <el-table-column prop="sort_order" label="排序" width="80" />
        <el-table-column prop="name" label="分类名称" min-width="160" />
        <el-table-column prop="count" label="作品数" width="100" />
        <el-table-column v-if="!auth.isObserver" label="操作" width="220">
          <template #default="{ row }">
            <el-button link type="primary" size="small" @click="openRename(row)">重命名</el-button>
            <el-button link type="danger" size="small" @click="confirmDelete(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端分类卡片列表（窄屏替换表格） -->
      <div v-if="categories.length" class="mob-cards">
        <article v-for="c in categories" :key="c.name" class="mob-card">
          <div class="mob-head">
            <div class="mob-avatar">{{ (c.name || '?').charAt(0) }}</div>
            <div class="mob-main">
              <p class="mob-name mob-name--single">{{ c.name }}</p>
              <div class="mob-tags">
                <span class="mob-tag">{{ c.count || 0 }} 个作品</span>
              </div>
            </div>
          </div>
          <div class="mob-fields">
            <div class="mob-field"><label>排序</label><span>{{ c.sort_order || 0 }}</span></div>
          </div>
          <div v-if="!auth.isObserver" class="mob-actions mob-actions--2">
            <button type="button" class="mob-action mob-action--primary" @click="openRename(c)">重命名</button>
            <button type="button" class="mob-action mob-action--danger" @click="confirmDelete(c)">删除</button>
          </div>
          <p v-else class="mob-readonly">仅查看</p>
        </article>
      </div>
      <p v-else class="empty-hint mob-cats-empty">{{ auth.isObserver ? '暂无分类。' : '暂无分类，可点击「新增分类」创建。' }}</p>
    </el-card>

    <el-card class="admin-card" shadow="never">
      <template #header>
        <div class="card-header">
          <span>作品标签</span>
          <el-button v-if="!auth.isObserver" type="primary" size="small" @click="openAddTag">
            新增标签
          </el-button>
        </div>
      </template>

      <p class="card-hint">
        这里的标签就是投稿页「标签」可选项的来源，与分类同一套词表，不再出现后台改了、投稿页看不到的情况。
      </p>

      <el-table :data="tags" stripe style="width: 100%" class="desk-table">
        <el-table-column prop="name" label="标签名称" min-width="160" />
        <el-table-column prop="count" label="使用作品数" width="120" />
        <el-table-column label="来源" width="140">
          <template #default="{ row }">
            <el-tag v-if="row.in_pool" type="success" size="small" effect="plain">规范标签</el-tag>
            <el-tag v-else type="info" size="small" effect="plain">仅作品在用</el-tag>
          </template>
        </el-table-column>
        <el-table-column v-if="!auth.isObserver" label="操作" width="220">
          <template #default="{ row }">
            <el-button link type="primary" size="small" @click="openRenameTag(row)">重命名</el-button>
            <el-button link type="danger" size="small" @click="confirmDeleteTag(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端标签卡片列表（窄屏替换表格） -->
      <div v-if="tags.length" class="mob-cards">
        <article v-for="t in tags" :key="t.name" class="mob-card">
          <div class="mob-head">
            <div class="mob-avatar">{{ (t.name || '?').charAt(0) }}</div>
            <div class="mob-main">
              <p class="mob-name mob-name--single">{{ t.name }}</p>
              <div class="mob-tags">
                <span class="mob-tag">{{ t.count || 0 }} 个作品</span>
                <span v-if="!t.in_pool" class="mob-tag">仅作品在用</span>
              </div>
            </div>
          </div>
          <div v-if="!auth.isObserver" class="mob-actions mob-actions--2">
            <button type="button" class="mob-action mob-action--primary" @click="openRenameTag(t)">重命名</button>
            <button type="button" class="mob-action mob-action--danger" @click="confirmDeleteTag(t)">删除</button>
          </div>
          <p v-else class="mob-readonly">仅查看</p>
        </article>
      </div>
      <p v-else class="empty-hint mob-cats-empty">{{ auth.isObserver ? '暂无标签。' : '暂无标签，可点击「新增标签」创建。' }}</p>

      <!-- 标签云预览：一眼看出版面分布，不承担管理职责 -->
      <div v-if="tags.length" class="tag-cloud">
        <el-tag
          v-for="t in tags"
          :key="'cloud-' + t.name"
          class="tag-item"
          :style="tagStyle(t.count)"
          effect="plain"
        >
          {{ t.name }} · {{ t.count }}
        </el-tag>
      </div>
    </el-card>

    <!-- 新增 / 重命名 弹窗 -->
    <el-dialog
      v-model="dialogVisible"
      :title="dialogTitle"
      width="420px"
      :close-on-click-modal="false"
    >
      <el-form label-position="top">
        <el-form-item :label="dialogMode === 'add_tag' || dialogMode === 'rename_tag' ? '标签名称' : '分类名称'">
          <el-input
            v-model="categoryName"
            :placeholder="dialogMode === 'add_tag' || dialogMode === 'rename_tag' ? '如：赛博 / 机甲 / 手绘' : '如：插画 / 设计 / 网页'"
            maxlength="20"
            show-word-limit
          />
        </el-form-item>
        <el-form-item v-if="dialogMode === 'delete'" label="该分类下作品将迁移到">
          <el-select v-model="fallback" style="width: 100%">
            <el-option
              v-for="c in categories.filter((c) => c.name !== deleting?.name)"
              :key="c.name"
              :label="c.name"
              :value="c.name"
            />
          </el-select>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submitCategory">确定</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'

/** 分类行 */
interface CategoryRow {
  name: string
  count: number
  sort_order?: number
}

/** 标签行 */
interface TagRow {
  name: string
  count: number
  in_pool?: boolean
}

const auth = useAuthStore()
const {
  getCategories, getTagCloud,
  addCategory, renameCategory, deleteCategory,
  addTag, renameTag, deleteTag
} = useAdminApi()

const loading = ref(false)
const saving = ref(false)
const categories = ref<CategoryRow[]>([])
const tags = ref<TagRow[]>([])

const dialogVisible = ref(false)
// add | rename（分类）；add_tag | rename_tag（标签）
const dialogMode = ref('add')
const categoryName = ref('')
const editingName = ref('')
const deleting = ref<CategoryRow | null>(null)
const fallback = ref('其他')

const dialogTitle = computed(() => {
  switch (dialogMode.value) {
    case 'add': return '新增分类'
    case 'rename': return '重命名分类'
    case 'add_tag': return '新增标签'
    case 'rename_tag': return '重命名标签'
    default: return '操作'
  }
})

async function load() {
  loading.value = true
  try {
    const [catRes, tagRes] = await Promise.all([getCategories(), getTagCloud()])
    if (catRes.success) {
      categories.value = catRes.data?.categories || []
    } else {
      ElMessage.error(catRes.message || '加载分类失败')
    }
    if (tagRes.success) {
      tags.value = tagRes.data?.tags || []
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '加载失败')
  } finally {
    loading.value = false
  }
}

function openAdd() {
  dialogMode.value = 'add'
  categoryName.value = ''
  editingName.value = ''
  dialogVisible.value = true
}

function openRename(row: CategoryRow) {
  dialogMode.value = 'rename'
  editingName.value = row.name
  categoryName.value = row.name
  dialogVisible.value = true
}

function openAddTag() {
  dialogMode.value = 'add_tag'
  categoryName.value = ''
  editingName.value = ''
  dialogVisible.value = true
}

function openRenameTag(row: TagRow) {
  dialogMode.value = 'rename_tag'
  editingName.value = row.name
  categoryName.value = row.name
  dialogVisible.value = true
}

async function submitCategory() {
  const name = categoryName.value.trim()
  if (!name) {
    ElMessage.warning('请输入名称')
    return
  }
  saving.value = true
  try {
    let res
    if (dialogMode.value === 'add') res = await addCategory(name)
    else if (dialogMode.value === 'rename') res = await renameCategory(editingName.value, name)
    else if (dialogMode.value === 'add_tag') res = await addTag(name)
    else res = await renameTag(editingName.value, name)

    if (res.success) {
      ElMessage.success(res.message || '操作成功')
      dialogVisible.value = false
      load()
    } else {
      ElMessage.error(res.message || '操作失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '操作失败')
  } finally {
    saving.value = false
  }
}

function confirmDelete(row: CategoryRow) {
  const options = categories.value.filter((c) => c.name !== row.name).map((c) => c.name)
  ElMessageBox.prompt(
    `删除分类「${row.name}」后，该分类下 ${row.count} 个作品将迁移到：`,
    '删除分类',
    {
      confirmButtonText: '删除',
      cancelButtonText: '取消',
      type: 'warning',
      inputType: 'text',
      inputValue: options.includes('其他') ? '其他' : (options[0] || ''),
      inputValidator: (v) => (v && v.trim() ? true : '请填写迁移目标分类')
    }
  )
    .then(async ({ value }) => {
      const res = await deleteCategory(row.name, value.trim())
      if (res.success) {
        ElMessage.success(res.message || '已删除')
        load()
      } else {
        ElMessage.error(res.message || '删除失败')
      }
    })
    .catch(() => {})
}

function confirmDeleteTag(row: TagRow) {
  const inPool = row.in_pool
  const ask = inPool
    ? `删除标签「${row.name}」：将该标签移出规范池，投稿页不再可选；作品上已使用的标签会保留。`
    : `标签「${row.name}」仅在作品上使用、不在规范池中。删除后将从 ${row.count} 个作品上一并移除。`
  ElMessageBox.confirm(ask, inPool ? '移出规范池' : '删除标签', {
    confirmButtonText: '确定',
    cancelButtonText: '取消',
    type: 'warning'
  })
    .then(async () => {
      const res = await deleteTag(row.name, !inPool)
      if (res.success) {
        ElMessage.success(res.message || '已删除')
        load()
      } else {
        ElMessage.error(res.message || '删除失败')
      }
    })
    .catch(() => {})
}

// 标签字号随使用量轻微缩放，形成标签云层次
function tagStyle(count: number) {
  const max = Math.max(1, ...tags.value.map((t) => t.count))
  const scale = 0.85 + 0.35 * (count / max)
  return { fontSize: `${scale.toFixed(2)}rem` }
}

onMounted(load)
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

.card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.tag-cloud {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
  /* 与上方表格留出间距，作为「预览」而非管理区 */
  margin-top: 16px;
  padding-top: 16px;
  border-top: 1px dashed var(--border);
}

/* 卡片说明：解释该区块与投稿页的对应关系 */
.card-hint {
  margin: 0 0 12px;
  font-size: 12px;
  line-height: 1.6;
  color: var(--text-dim);
}

.tag-item {
  margin: 0;
}

.empty-hint {
  color: var(--text-dim);
  font-size: 0.9rem;
}

:deep(.el-table) {
  background: transparent;
  --el-table-row-hover-bg-color: var(--surface-hover);
  --el-table-header-bg-color: var(--surface);
  --el-table-tr-bg-color: var(--surface);
  --el-table-border-color: var(--border);
  color: var(--text);
}

:deep(.el-table th.el-table__cell) {
  background: var(--surface);
  color: var(--text);
}

:deep(.el-table td.el-table__cell) {
  background: var(--surface);
  color: var(--text);
  border-bottom-color: var(--border);
}

:deep(.el-table--striped .el-table__body tr.el-table__row--striped td.el-table__cell) {
  background: var(--bg);
}

/* 移动端分类空态提示：仅窄屏展示 */
.mob-cats-empty {
  display: none;
}

/* ===== 移动端：外框卡片透明、内层 .mob-cards 呈现，窄屏 ≤768px 生效 ===== */
@media (max-width: 768px) {
  .admin-categories {
    padding: 0;
  }

  .admin-categories .admin-card {
    background: transparent;
    border: none;
    box-shadow: none;
    margin-bottom: 16px;
  }

  .admin-categories .admin-card :deep(.el-card__header) {
    padding: 4px 0 10px;
    border-bottom: none;
  }

  .admin-categories .admin-card :deep(.el-card__body) {
    background: transparent;
    padding: 0;
  }

  .admin-categories .card-header .el-button {
    height: 36px;
    padding: 0 16px;
  }

  .mob-cats-empty {
    display: block;
    text-align: center;
    padding: 8px 0 2px;
    font-size: 0.9rem;
  }
}
</style>
