<template>
  <div v-loading="loading" class="admin-licenses">
    <div class="page-title-row">
      <h1 class="page-title">许可字典</h1>
      <span class="page-sub">共 {{ list.length }} 种 · 可商用 {{ commercialCount }} · 可再分发 {{ redistributeCount }}</span>
    </div>

    <p class="tips">
      许可字典直接决定前台「可商用 / 需署名 / 可导出」的判定结果，只有超级管理员可以修改。投诉工单请到「投诉工单」页处理。
    </p>

    <el-empty v-if="!list.length" description="暂无许可数据" />

    <el-table v-else :data="list" stripe style="width: 100%" class="desk-table">
      <el-table-column label="许可" min-width="200">
        <template #default="{ row }">
          <p class="cell-title">{{ row.name }}</p>
          <p class="cell-sub">{{ row.code }}</p>
        </template>
      </el-table-column>
      <el-table-column label="分层" width="80">
        <template #default="{ row }">L{{ row.tier }}</template>
      </el-table-column>
      <el-table-column label="四要素" min-width="240">
        <template #default="{ row }">
          <el-tag :type="row.commercial_ok ? 'success' : 'info'" size="small">
            {{ row.commercial_ok ? '可商用' : '仅非商用' }}
          </el-tag>
          <el-tag v-if="row.attribution_required" size="small" class="tag-gap">需署名</el-tag>
          <el-tag v-if="row.share_alike" type="warning" size="small" class="tag-gap">相同方式共享</el-tag>
          <el-tag v-if="row.redistribute_ok" type="success" size="small" class="tag-gap">可再分发</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="素材数" width="120">
        <template #default="{ row }">
          {{ row.asset_count }}<span class="cell-sub"> / 已公开 {{ row.public_count }}</span>
        </template>
      </el-table-column>
      <el-table-column label="署名模板" min-width="220">
        <template #default="{ row }">
          <span v-if="row.template" class="cell-sub">{{ row.template }}</span>
          <span v-else class="text-muted text-xs">未设置</span>
        </template>
      </el-table-column>
      <el-table-column prop="sort_order" label="排序" width="80" />
      <el-table-column label="操作" width="100">
        <template #default="{ row }">
          <el-button v-if="auth.isSuperAdmin" size="small" @click="openEdit(row)">编辑</el-button>
          <span v-else class="text-muted text-xs">仅超管可改</span>
        </template>
      </el-table-column>
    </el-table>

    <el-dialog v-model="editOpen" title="编辑许可" width="520px">
      <el-form label-width="110px">
        <el-form-item label="许可代码">
          <el-input :model-value="form.code" disabled />
        </el-form-item>
        <el-form-item label="展示名称">
          <el-input v-model="form.name" maxlength="64" show-word-limit />
        </el-form-item>
        <el-form-item label="分层">
          <el-select v-model="form.tier" style="width: 160px">
            <el-option v-for="t in 5" :key="t" :label="`L${t - 1}`" :value="t - 1" />
          </el-select>
        </el-form-item>
        <el-form-item label="四要素">
          <el-checkbox v-model="form.commercial_ok">可商用</el-checkbox>
          <el-checkbox v-model="form.attribution_required">需署名</el-checkbox>
          <el-checkbox v-model="form.share_alike">相同方式共享</el-checkbox>
          <el-checkbox v-model="form.redistribute_ok">可再分发</el-checkbox>
        </el-form-item>
        <el-form-item label="署名模板">
          <el-input
            v-model="form.template"
            type="textarea"
            :rows="3"
            maxlength="255"
            placeholder="占位符：{title} / {author} / {source}"
          />
        </el-form-item>
        <el-form-item label="排序">
          <el-input-number v-model="form.sort_order" :min="0" :max="9999" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="editOpen = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="save">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

interface LicenseRow {
  code: string
  name: string
  commercial_ok: boolean
  attribution_required: boolean
  share_alike: boolean
  redistribute_ok: boolean
  tier: number
  template?: string | null
  sort_order: number
  asset_count: number
  public_count: number
}

const auth = useAuthStore()
const { getLicenses, updateLicense } = useAdminApi()

const loading = ref(false)
const list = ref<LicenseRow[]>([])
const editOpen = ref(false)
const saving = ref(false)
const form = ref({
  code: '',
  name: '',
  commercial_ok: false,
  attribution_required: false,
  share_alike: false,
  redistribute_ok: false,
  tier: 0,
  template: '',
  sort_order: 0
})

const commercialCount = computed<number>(() => list.value.filter((row) => row.commercial_ok).length)
const redistributeCount = computed<number>(() => list.value.filter((row) => row.redistribute_ok).length)

async function loadList(): Promise<void> {
  loading.value = true
  try {
    const res = await getLicenses()
    if (res?.ok) {
      list.value = (res.items || []) as LicenseRow[]
    } else {
      ElMessage.error(res?.msg || '获取许可字典失败')
    }
  } catch {
    ElMessage.error('获取许可字典失败，请稍后重试')
  } finally {
    loading.value = false
  }
}

function openEdit(row: LicenseRow): void {
  form.value = {
    code: row.code,
    name: row.name,
    commercial_ok: row.commercial_ok,
    attribution_required: row.attribution_required,
    share_alike: row.share_alike,
    redistribute_ok: row.redistribute_ok,
    tier: row.tier,
    template: row.template || '',
    sort_order: row.sort_order
  }
  editOpen.value = true
}

async function save(): Promise<void> {
  if (!form.value.name.trim()) {
    ElMessage.warning('展示名称不能为空')
    return
  }
  if (form.value.redistribute_ok && !form.value.commercial_ok) {
    ElMessage.warning('允许再分发的前提是可商用')
    return
  }
  if (form.value.commercial_ok && form.value.tier > 1) {
    ElMessage.warning('可商用许可的分层只能是 L0 或 L1')
    return
  }

  saving.value = true
  try {
    const res = await updateLicense({
      code: form.value.code,
      name: form.value.name.trim(),
      commercial_ok: form.value.commercial_ok,
      attribution_required: form.value.attribution_required,
      share_alike: form.value.share_alike,
      redistribute_ok: form.value.redistribute_ok,
      tier: form.value.tier,
      template: form.value.template.trim(),
      sort_order: form.value.sort_order
    })
    if (res?.ok) {
      ElMessage.success(res.msg || '已保存')
      editOpen.value = false
      void loadList()
    } else {
      ElMessage.error(res?.msg || '保存失败')
    }
  } catch {
    ElMessage.error('保存失败，请稍后重试')
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  void loadList()
})
</script>

<style scoped>
.admin-licenses {
  padding-bottom: 24px;
}
.tips {
  margin: 12px 0 16px;
  font-size: 0.82rem;
  color: var(--text-dim);
}
.cell-title {
  margin: 0;
  font-size: 0.9rem;
  color: var(--text);
}
.cell-sub {
  margin: 2px 0 0;
  font-size: 0.78rem;
  color: var(--text-dim);
}
.tag-gap {
  margin-left: 6px;
}
</style>
