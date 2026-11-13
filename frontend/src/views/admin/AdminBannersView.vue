<template>
  <div v-loading="loading" class="admin-banners">
    <div class="page-title-row">
      <h1 class="page-title">轮播 Banner 管理</h1>
      <el-button v-if="!auth.isObserver" type="primary" @click="openAdd">新增 Banner</el-button>
    </div>

    <el-alert
      v-if="!hasFile && !loading"
      title="首次使用：请在下方新增 Banner，并上传图片到媒体库后填写图片地址。"
      type="info"
      show-icon
      :closable="false"
      style="margin-bottom: 16px"
    />

    <el-card class="admin-card" shadow="never">
      <template #header>
        <div class="card-header">
          <span>首页轮播（{{ enabledCount }}/{{ items.length }} 启用）</span>
        </div>
      </template>

      <el-table :data="items" stripe class="desk-table" style="width: 100%" empty-text="暂无轮播，点右上角新增">
        <el-table-column label="排序" width="150">
          <template #default="{ row }">
            <el-button size="small" text :disabled="isFirst(row)" @click="move(row, 'up')">↑</el-button>
            <el-button size="small" text :disabled="isLast(row)" @click="move(row, 'down')">↓</el-button>
          </template>
        </el-table-column>
        <el-table-column label="预览" width="160">
          <template #default="{ row }">
            <el-image :src="row.image" fit="cover" class="banner-thumb" :preview-src-list="[row.image]" />
          </template>
        </el-table-column>
        <el-table-column label="文案" min-width="200">
          <template #default="{ row }">
            <div class="banner-title">{{ row.title || '（无标题）' }}</div>
            <div v-if="row.subtitle" class="banner-subtitle">{{ row.subtitle }}</div>
            <div v-if="row.description" class="banner-desc">{{ row.description }}</div>
            <div v-else class="banner-desc banner-desc--empty">未填详细简介</div>
          </template>
        </el-table-column>
        <el-table-column label="跳转" min-width="160">
          <template #default="{ row }">
            <el-tag size="small" effect="plain" :type="row.type === 'external' ? 'warning' : ''">
              {{ row.type === 'external' ? '外链' : '站内' }}
            </el-tag>
            <span class="link-text">{{ row.type === 'external' ? row.url : (row.path || '无') }}</span>
          </template>
        </el-table-column>
        <el-table-column label="显示" width="80">
          <template #default="{ row }">
            <el-switch :model-value="row.enabled" :disabled="auth.isObserver" @change="toggle(row)" />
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
        <article v-for="row in items" :key="row.id" class="mob-card">
          <div class="mob-head">
            <div class="mob-banner-thumb">
              <el-image :src="row.image" fit="cover" :preview-src-list="[row.image]" />
            </div>
            <div class="mob-main">
              <p class="mob-name mob-name--single">{{ row.title || '（无标题）' }}</p>
              <p v-if="row.subtitle" class="mob-sub">{{ row.subtitle }}</p>
              <div class="mob-tags">
                <el-tag size="small" :type="row.enabled ? 'success' : 'info'">
                  {{ row.enabled ? '启用' : '停用' }}
                </el-tag>
              </div>
            </div>
            <div v-if="!auth.isObserver" class="mob-arrows">
              <button type="button" class="mob-action" :disabled="isFirst(row)" @click="move(row, 'up')">↑</button>
              <button type="button" class="mob-action" :disabled="isLast(row)" @click="move(row, 'down')">↓</button>
            </div>
          </div>

          <p v-if="row.description" class="mob-desc">{{ row.description }}</p>
          <p v-else class="mob-desc mob-desc--empty">未填详细简介</p>

          <div class="mob-fields">
            <div class="mob-field">
              <label>跳转</label>
              <span>
                <el-tag size="small" effect="plain" :type="row.type === 'external' ? 'warning' : ''">
                  {{ row.type === 'external' ? '外链' : '站内' }}
                </el-tag>
                <span class="mob-link-text">{{ row.type === 'external' ? row.url : (row.path || '无') }}</span>
              </span>
            </div>
            <div class="mob-field">
              <label>显示</label>
              <span :class="row.enabled ? 'mob-state-on' : 'mob-state-off'">{{ row.enabled ? '启用中' : '已停用' }}</span>
            </div>
          </div>

          <p v-if="auth.isObserver" class="mob-readonly">仅查看</p>
          <div v-else class="mob-actions mob-actions--3">
            <button type="button" class="mob-action mob-action--primary" @click="openEdit(row)">编辑</button>
            <button
              type="button"
              class="mob-action"
              :class="row.enabled ? 'mob-action--warn' : ''"
              @click="toggle(row)"
            >{{ row.enabled ? '停用' : '启用' }}</button>
            <button type="button" class="mob-action mob-action--danger" @click="confirmDelete(row)">删除</button>
          </div>
        </article>
      </div>
    </el-card>

    <el-dialog v-model="dialogVisible" :title="form.id ? '编辑 Banner' : '新增 Banner'" width="520px">
      <el-form label-position="top">
        <el-form-item label="图片地址" required>
          <el-input v-model="form.image" placeholder="/uploads/images/xxx.png 或 https://..." />
        </el-form-item>
        <el-row :gutter="12">
          <el-col :span="12">
            <el-form-item label="铺满方式">
              <el-select v-model="form.fit" style="width: 100%">
                <el-option label="铺满裁剪（cover）" value="cover" />
                <el-option label="完整显示（contain）" value="contain" />
                <el-option label="拉伸铺满（fill）" value="fill" />
                <el-option label="原图尺寸（none）" value="none" />
                <el-option label="缩小完整显示（scale-down）" value="scale-down" />
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="12">
            <el-form-item label="画面比例">
              <el-select v-model="form.ratio" filterable allow-create default-first-option style="width: 100%">
                <el-option label="宽幅 21:9" value="21/9" />
                <el-option label="横幅 16:9" value="16/9" />
                <el-option label="方形 4:3" value="4/3" />
                <el-option label="正方形 1:1" value="1/1" />
                <el-option label="原图比例（auto）" value="auto" />
              </el-select>
            </el-form-item>
          </el-col>
        </el-row>
        <el-row :gutter="12">
          <el-col :span="12">
            <el-form-item label="对齐方向">
              <el-select v-model="form.position" style="width: 100%">
                <el-option label="居中（推荐）" value="center" />
                <el-option label="顶部对齐" value="top" />
                <el-option label="底部对齐" value="bottom" />
              </el-select>
            </el-form-item>
          </el-col>
        </el-row>
        <p class="form-tip">画面比例可直接输入如 3/2、2/1 自定义；选「原图比例」时高度随图片自适应。contain / cover 与对齐方向共同决定图片留边或裁切方向。</p>
        <el-row :gutter="12">
          <el-col :span="12">
            <el-form-item label="标题">
              <el-input v-model="form.title" maxlength="60" placeholder="主标题（可空）" />
            </el-form-item>
          </el-col>
          <el-col :span="12">
            <el-form-item label="副标题">
              <el-input v-model="form.subtitle" maxlength="120" placeholder="副标题（可空）" />
            </el-form-item>
          </el-col>
        </el-row>
        <p class="form-tip">标题与副标题显示在图片下方的浮层；详细简介显示在主页轮播右侧。</p>
        <el-form-item label="详细简介（主页轮播右侧）">
          <el-input
            v-model="form.description"
            type="textarea"
            :rows="4"
            maxlength="300"
            show-word-limit
            placeholder="填写后显示在主页轮播图右侧，并随图片切换而变化（可空）"
          />
        </el-form-item>
        <el-form-item label="点击跳转">
          <el-radio-group v-model="form.type">
            <el-radio value="internal">站内路由</el-radio>
            <el-radio value="external">外部链接</el-radio>
            <el-radio value="none">不跳转</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item v-if="form.type === 'internal'" label="站内地址">
          <el-input v-model="form.path" placeholder="/gallery（留空则不跳转）" />
        </el-form-item>
        <el-form-item v-else-if="form.type === 'external'" label="外链地址">
          <el-input v-model="form.url" placeholder="https://..." />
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
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'

/** 轮播项 */
interface BannerItem {
  id: string | number
  image: string
  title: string
  subtitle?: string
  description?: string
  fit?: string
  position?: string
  ratio?: string
  type: string
  path?: string
  url?: string
  enabled?: boolean
}

/** 表单模型（type 别名便于直接传给接口的 Body） */
type BannerForm = {
  id: string | number
  image: string
  title: string
  subtitle: string
  description: string
  fit: string
  position: string
  ratio: string
  type: string
  path: string
  url: string
  enabled: boolean
}

const auth = useAuthStore()
const adminApi = useAdminApi()

const loading = ref(false)
const saving = ref(false)
const items = ref<BannerItem[]>([])
const dialogVisible = ref(false)
const hasFile = ref(true)

const emptyForm = (): BannerForm => ({
  id: '',
  image: '',
  title: '',
  subtitle: '',
  description: '',
  fit: 'cover',
  position: 'center',
  ratio: '16/9',
  type: 'internal',
  path: '',
  url: '',
  enabled: true
})
const form = ref<BannerForm>(emptyForm())

const enabledCount = computed(() => items.value.filter(i => i.enabled).length)
const isFirst = (row: BannerItem) => items.value.findIndex(i => i.id === row.id) === 0
const isLast = (row: BannerItem) => items.value.findIndex(i => i.id === row.id) === items.value.length - 1

async function load() {
  loading.value = true
  try {
    const res = await adminApi.getBanners()
    if (res.success) {
      items.value = res.data?.items || []
      hasFile.value = !!res.data?.file_exists
    } else {
      ElMessage.error(res.message || '加载轮播失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '加载轮播失败')
  } finally {
    loading.value = false
  }
}

function openAdd() {
  form.value = emptyForm()
  dialogVisible.value = true
}

function openEdit(row: BannerItem) {
  form.value = {
    id: row.id,
    image: row.image,
    title: row.title,
    subtitle: row.subtitle || '',
    description: row.description || '',
    fit: row.fit || 'cover',
    position: row.position || 'center',
    ratio: row.ratio || '16/9',
    type: row.type,
    path: row.path || '',
    url: row.url || '',
    enabled: !!row.enabled
  }
  dialogVisible.value = true
}

async function save() {
  const f = form.value
  if (!/^(\/|https?:\/\/)/.test(f.image)) {
    ElMessage.warning('请填写以 / 或 http 开头的图片地址')
    return
  }
  if (f.ratio !== 'auto' && !/^\d+(\.\d+)?\s*\/\s*\d+(\.\d+)?$/.test(f.ratio)) {
    ElMessage.warning('画面比例格式应为 auto 或如 16/9、4/3')
    return
  }
  if (f.type === 'internal' && f.path && !/^\//.test(f.path)) {
    ElMessage.warning('站内地址须以 / 开头')
    return
  }
  if (f.type === 'external' && !/^https?:\/\//i.test(f.url)) {
    ElMessage.warning('外链地址须以 http(s):// 开头')
    return
  }
  // 「无跳转」归一化为站内 + 空 path
  const payload = { ...f }
  if (payload.type === 'none') {
    payload.type = 'internal'
    payload.path = ''
    payload.url = ''
  }
  saving.value = true
  try {
    const res = payload.id
      ? await adminApi.updateBanner(payload)
      : await adminApi.addBanner(payload)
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

async function toggle(row: BannerItem) {
  if (auth.isObserver) return
  const res = await adminApi.toggleBanner(row.id)
  if (res.success) {
    load()
  } else {
    ElMessage.error(res.message || '操作失败')
  }
}

async function move(row: BannerItem, direction: 'up' | 'down') {
  const res = await adminApi.moveBanner(row.id, direction)
  if (res.success) {
    load()
  } else {
    ElMessage.error(res.message || '操作失败')
  }
}

function confirmDelete(row: BannerItem) {
  ElMessageBox.confirm(`确定删除该 Banner 吗？`, '删除确认', {
    confirmButtonText: '删除',
    cancelButtonText: '取消',
    type: 'warning'
  })
    .then(async () => {
      const res = await adminApi.deleteBanner(row.id)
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
.admin-banners { padding: 24px; color: var(--text); }
.page-title-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
.page-title { font-size: 24px; font-weight: 600; color: var(--text); margin: 0; }
.card-header { display: flex; align-items: center; justify-content: space-between; }
.form-tip { margin: -6px 0 12px; font-size: 0.75rem; color: var(--text-dim); }
.admin-card { background: var(--surface); border: 1px solid var(--border); border-radius: 8px; }
.admin-card :deep(.el-card__header) { color: var(--text); border-bottom: 1px solid var(--border); font-weight: 600; }
.banner-thumb { width: 140px; height: 60px; border-radius: 6px; }
.banner-title { font-weight: 600; }
.banner-subtitle { font-size: 0.75rem; color: var(--text-dim); margin-top: 2px; }
/* 详细简介：后台列表里限两行，避免长文撑高行 */
.banner-desc {
  font-size: 0.72rem;
  color: var(--text-dim);
  margin-top: 4px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.banner-desc--empty { opacity: 0.6; }
.link-text { font-size: 0.8rem; color: var(--text-dim); margin-left: 6px; }
:deep(.el-table) { background: transparent; --el-table-row-hover-bg-color: var(--surface-hover); --el-table-header-bg-color: var(--surface); --el-table-tr-bg-color: var(--surface); --el-table-border-color: var(--border); color: var(--text); }
:deep(.el-table th.el-table__cell) { background: var(--surface); color: var(--text); }
:deep(.el-table td.el-table__cell) { background: var(--surface); color: var(--text); border-bottom-color: var(--border); }
:deep(.el-table--striped .el-table__body tr.el-table__row--striped td.el-table__cell) { background: var(--bg); }
.text-gray-400 { color: var(--text-dim); }
.text-xs { font-size: 0.75rem; }

/* ===== 移动端：轮播 Banner 卡片化（表格由 .desk-table 隐去后 .mob-cards 呈现） ===== */
@media (max-width: 768px) {
  .admin-banners {
    padding: 0;
  }

  .admin-banners .page-title-row {
    margin-bottom: 12px;
  }

  /* 首用提示条收窄 */
  .admin-banners .el-alert {
    padding: 9px 10px;
    margin-bottom: 12px !important;
  }

  /* 外层卡片透明去边框，卡片视觉交给 .mob-card */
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

  /* 头部左侧宽幅预览区 84x44 */
  .mob-banner-thumb {
    flex: none;
    width: 84px;
    height: 44px;
    border-radius: 8px;
    overflow: hidden;
    background: var(--bg, #f3efe8);
  }

  .mob-banner-thumb :deep(.el-image) {
    display: block;
    width: 100%;
    height: 100%;
  }

  .mob-banner-thumb :deep(.el-image__inner) {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  /* 头部右上角：排序 上移/下移 小圆钮（touch 高 ≥36px） */
  .mob-arrows {
    flex: none;
    display: flex;
    flex-direction: column;
    gap: 6px;
  }

  .mob-arrows .mob-action {
    width: 44px;
    height: 36px;
    min-height: 36px;
    padding: 0;
    border-radius: 18px;
    font-size: 16px;
    line-height: 1;
  }

  .mob-arrows .mob-action:disabled {
    opacity: 0.4;
    cursor: not-allowed;
  }

  /* 详细简介：移动端独立成段，避免挤进 label/值 网格 */
  .mob-desc {
    margin: 10px 0 0;
    font-size: 0.78rem;
    line-height: 1.6;
    color: var(--text-dim);
    display: -webkit-box;
    -webkit-line-clamp: 3;
    line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .mob-desc--empty {
    opacity: 0.6;
  }

  /* 跳转字段：地址文本 */
  .mob-link-text {
    margin-left: 6px;
    font-size: 12px;
    color: var(--text-dim);
    word-break: break-all;
  }

  .mob-state-on {
    color: var(--el-color-success, #67c23a);
    font-weight: 600;
  }

  .mob-state-off {
    color: var(--text-dim);
  }
}
</style>
