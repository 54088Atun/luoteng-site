<template>
  <div v-loading="loading" class="admin-nav">
    <div class="page-title-row">
      <h1 class="page-title">导航菜单管理</h1>
      <el-button v-if="!auth.isObserver" type="primary" @click="openAdd">新增菜单</el-button>
    </div>

    <el-card class="admin-card" shadow="never">
      <template #header><span>前台顶部导航</span></template>

      <el-table :data="items" stripe style="width: 100%" class="desk-table">
        <el-table-column label="排序" width="150">
          <template #default="{ row }">
            <div class="order-btns">
              <el-button size="small" text :disabled="isFirst(row)" @click="move(row, 'up')">↑</el-button>
              <el-button size="small" text :disabled="isLast(row)" @click="move(row, 'down')">↓</el-button>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="名称" min-width="140">
          <template #default="{ row }">
            <span :class="{ disabled: !row.enabled }">{{ row.label }}</span>
          </template>
        </el-table-column>
        <el-table-column label="类型" width="90">
          <template #default="{ row }">
            <el-tag size="small" :type="row.type === 'external' ? 'warning' : ''" effect="plain">
              {{ row.type === 'external' ? '外链' : '站内' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="地址" min-width="200">
          <template #default="{ row }">
            <span class="path-text">{{ row.type === 'external' ? row.url : row.path }}</span>
          </template>
        </el-table-column>
        <el-table-column label="高亮方式" width="110">
          <template #default="{ row }">{{ row.match === 'exact' ? '精确' : '前缀' }}</template>
        </el-table-column>
        <el-table-column label="显示" width="90">
          <template #default="{ row }">
            <el-switch
              :model-value="row.enabled"
              :disabled="auth.isObserver"
              @change="toggle(row)"
            />
          </template>
        </el-table-column>
        <el-table-column label="操作" width="130">
          <template #default="{ row }">
            <template v-if="!auth.isObserver">
              <el-button link type="primary" size="small" @click="openEdit(row)">编辑</el-button>
              <el-button link type="danger" size="small" @click="confirmDelete(row)">删除</el-button>
            </template>
            <span v-else class="text-gray-400 text-xs">仅查看</span>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-if="items.length" class="mob-cards">
        <article v-for="(row, idx) in items" :key="row.id" class="mob-card">
          <div class="mob-head">
            <div class="mob-badge" :class="{ disabled: !row.enabled }">
              {{ (row.label || '').trim().charAt(0) || (row.type === 'external' ? '🔗' : '🧭') }}
            </div>
            <div class="mob-main">
              <p class="mob-name mob-name--single" :class="{ disabled: !row.enabled }">{{ row.label }}</p>
              <p class="mob-sub">{{ row.type === 'external' ? row.url : row.path }}</p>
              <div class="mob-tags">
                <el-tag size="small" effect="plain" :type="row.type === 'external' ? 'warning' : ''">
                  {{ row.type === 'external' ? '外链' : '站内' }}
                </el-tag>
                <span class="mob-tag" :class="{ 'mob-tag--off': !row.enabled }">
                  {{ row.enabled ? '已启用' : '已停用' }}
                </span>
              </div>
            </div>
          </div>
          <div class="mob-fields">
            <div class="mob-field"><label>位置</label><span>{{ idx + 1 }} / {{ items.length }}</span></div>
            <div class="mob-field"><label>高亮方式</label><span>{{ row.match === 'exact' ? '精确' : '前缀' }}</span></div>
          </div>
          <div v-if="!auth.isObserver" class="mob-actions">
            <button type="button" class="mob-action" :disabled="isFirst(row)" @click="move(row, 'up')">↑ 上移</button>
            <button type="button" class="mob-action" :disabled="isLast(row)" @click="move(row, 'down')">↓ 下移</button>
            <button type="button" class="mob-action mob-action--primary" @click="openEdit(row)">编辑</button>
            <button
              type="button"
              class="mob-action"
              :class="row.enabled ? 'mob-action--warn' : ''"
              @click="toggle(row)"
            >{{ row.enabled ? '隐藏' : '显示' }}</button>
            <button type="button" class="mob-action mob-action--danger" @click="confirmDelete(row)">删除</button>
          </div>
          <p v-else class="mob-readonly">仅查看</p>
        </article>
      </div>
    </el-card>

    <el-dialog v-model="dialogVisible" :title="form.id ? '编辑菜单' : '新增菜单'" width="480px">
      <el-form label-position="top">
        <el-form-item label="名称" required>
          <el-input v-model="form.label" maxlength="20" placeholder="如：作品集" />
        </el-form-item>
        <el-form-item label="类型">
          <el-radio-group v-model="form.type">
            <el-radio value="internal">站内路由</el-radio>
            <el-radio value="external">外部链接</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item v-if="form.type === 'internal'" label="站内地址" required>
          <el-input v-model="form.path" placeholder="/gallery" />
        </el-form-item>
        <el-form-item v-else label="外链地址" required>
          <el-input v-model="form.url" placeholder="https://example.com" />
        </el-form-item>
        <el-form-item v-if="form.type === 'internal'" label="高亮方式">
          <el-radio-group v-model="form.match">
            <el-radio value="prefix">前缀匹配（子页面也高亮）</el-radio>
            <el-radio value="exact">仅精确匹配</el-radio>
          </el-radio-group>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="save">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'

/** 导航菜单项 */
interface NavItem {
  id: string | number
  label: string
  type: string
  path?: string
  url?: string
  match?: string
  enabled?: boolean
}

/** 表单模型（type 别名便于直接传给接口的 Body） */
type NavForm = {
  id: string | number
  label: string
  type: string
  path: string
  url: string
  match: string
}

const auth = useAuthStore()
const adminApi = useAdminApi()

const loading = ref(false)
const saving = ref(false)
const items = ref<NavItem[]>([])
const dialogVisible = ref(false)

const emptyForm = (): NavForm => ({
  id: '',
  label: '',
  type: 'internal',
  path: '/gallery',
  url: '',
  match: 'prefix'
})
const form = ref<NavForm>(emptyForm())

const isFirst = (row: NavItem) => items.value.findIndex(i => i.id === row.id) === 0
const isLast = (row: NavItem) => items.value.findIndex(i => i.id === row.id) === items.value.length - 1

async function load() {
  loading.value = true
  try {
    const res = await adminApi.getNavConfig()
    if (res.success) {
      items.value = res.data?.items || []
    } else {
      ElMessage.error(res.message || '加载导航失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '加载导航失败')
  } finally {
    loading.value = false
  }
}

function openAdd() {
  form.value = emptyForm()
  dialogVisible.value = true
}

function openEdit(row: NavItem) {
  form.value = {
    id: row.id,
    label: row.label,
    type: row.type,
    path: row.path || '',
    url: row.url || '',
    match: row.match || 'prefix'
  }
  dialogVisible.value = true
}

async function save() {
  const f = form.value
  if (!f.label.trim()) {
    ElMessage.warning('请输入菜单名称')
    return
  }
  if (f.type === 'internal' && !/^\//.test(f.path)) {
    ElMessage.warning('站内地址须以 / 开头')
    return
  }
  if (f.type === 'external' && !/^https?:\/\//i.test(f.url)) {
    ElMessage.warning('外链地址须以 http(s):// 开头')
    return
  }
  saving.value = true
  try {
    const res = f.id
      ? await adminApi.updateNavItem(f)
      : await adminApi.addNavItem(f)
    if (res.success) {
      ElMessage.success(res.message || '保存成功')
      dialogVisible.value = false
      load()
    } else {
      ElMessage.error(res.message || '保存失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function toggle(row: NavItem) {
  if (auth.isObserver) return
  const res = await adminApi.updateNavItem({ id: row.id, enabled: !row.enabled })
  if (res.success) {
    load()
  } else {
    ElMessage.error(res.message || '操作失败')
  }
}

async function move(row: NavItem, direction: 'up' | 'down') {
  const res = await adminApi.moveNavItem(row.id, direction)
  if (res.success) {
    load()
  } else {
    ElMessage.error(res.message || '操作失败')
  }
}

function confirmDelete(row: NavItem) {
  ElMessageBox.confirm(`确定删除菜单「${row.label}」吗？`, '删除确认', {
    confirmButtonText: '删除',
    cancelButtonText: '取消',
    type: 'warning'
  })
    .then(async () => {
      const res = await adminApi.deleteNavItem(row.id)
      if (res.success) {
        ElMessage.success(res.message || '已删除')
        load()
      } else {
        ElMessage.error(res.message || '删除失败')
      }
    })
    .catch(() => {})
}

onMounted(load)
</script>

<style scoped>
.admin-nav {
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

.admin-card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
}

.admin-card :deep(.el-card__header) {
  color: var(--text);
  border-bottom: 1px solid var(--border);
  font-weight: 600;
}

.order-btns {
  display: flex;
  gap: 2px;
}

.path-text {
  font-family: 'SFMono-Regular', Consolas, monospace;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.disabled {
  opacity: 0.45;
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

.text-gray-400 { color: var(--text-dim); }
.text-xs { font-size: 0.75rem; }

/* ===== 移动端：导航卡片化（表格隐藏后由 .mob-cards 呈现） ===== */
@media (max-width: 768px) {
  .admin-nav {
    padding: 0;
  }

  .admin-card {
    background: transparent;
    border: none;
  }

  .admin-card :deep(.el-card__header) {
    padding: 14px 0 10px;
    border-bottom: none;
    font-size: 0.95rem;
  }

  .admin-card :deep(.el-card__body) {
    padding: 0;
  }

  /* 40px 圆角方块徽标：取导航 label 首字符，无内容时按类型回退 emoji */
  .mob-badge {
    flex: none;
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: var(--bg, #f3efe8);
    border: 1px solid var(--border);
    color: var(--accent, #8cb4c5);
    font-size: 17px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .mob-tag--off {
    opacity: 0.55;
  }

  .mob-action:disabled {
    opacity: 0.4;
    cursor: not-allowed;
  }
}
</style>
