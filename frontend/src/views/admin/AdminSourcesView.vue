<template>
  <div v-loading="loading" class="admin-sources">
    <div class="page-title-row">
      <h1 class="page-title">采集源管理</h1>
      <span class="page-sub">
        共 {{ list.length }} 个源 · 启用 {{ enabledCount }} · 停用 {{ list.length - enabledCount }}
      </span>
    </div>

    <div class="toolbar">
      <el-input
        v-model="search"
        placeholder="搜索源代码或名称..."
        clearable
        class="search-input"
        @keyup.enter="loadList"
      />
      <el-select v-model="enabledFilter" placeholder="状态" class="filter-select" clearable @change="loadList">
        <el-option label="全部状态" value="" />
        <el-option label="已启用" value="1" />
        <el-option label="已停用" value="0" />
      </el-select>
      <el-button type="primary" @click="loadList">搜索</el-button>
    </div>

    <el-empty v-if="!list.length" description="暂无采集源" />

    <el-table v-else :data="list" stripe style="width: 100%" class="desk-table">
      <el-table-column label="源" min-width="200">
        <template #default="{ row }">
          <p class="cell-title">{{ row.name }}</p>
          <p class="cell-sub">{{ row.code }}</p>
        </template>
      </el-table-column>
      <el-table-column label="默认许可" min-width="170">
        <template #default="{ row }">
          <p class="cell-title">{{ row.license_name || row.default_license }}</p>
          <p class="cell-sub">
            L{{ row.license_tier ?? row.tier }}
            <template v-if="row.commercial_ok"> · 可商用</template>
            <template v-if="row.attribution_required"> · 需署名</template>
          </p>
        </template>
      </el-table-column>
      <el-table-column label="限速" width="100">
        <template #default="{ row }">{{ row.rate_per_sec }} req/s</template>
      </el-table-column>
      <el-table-column label="条款快照" min-width="190">
        <template #default="{ row }">
          <span v-if="row.tos_snapshot" class="cell-sub">{{ row.tos_snapshot }}</span>
          <span v-else class="text-muted text-xs">未取证</span>
        </template>
      </el-table-column>
      <el-table-column label="素材数" width="110">
        <template #default="{ row }">
          {{ row.asset_count }}<span class="cell-sub"> / 已公开 {{ row.public_count }}</span>
        </template>
      </el-table-column>
      <el-table-column label="最近采集" width="170">
        <template #default="{ row }">
          <span v-if="row.last_run_at">{{ row.last_run_at }}</span>
          <span v-else class="text-muted text-xs">从未运行</span>
          <p v-if="row.fail_streak > 0" class="cell-sub">连续失败 {{ row.fail_streak }} 次</p>
        </template>
      </el-table-column>
      <el-table-column label="状态" width="90">
        <template #default="{ row }">
          <el-tag :type="row.enabled ? 'success' : 'info'" size="small">
            {{ row.enabled ? '启用' : '停用' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="120">
        <template #default="{ row }">
          <span v-if="auth.isObserver" class="text-muted text-xs">仅查看</span>
          <el-button
            v-else
            :type="row.enabled ? 'danger' : 'success'"
            size="small"
            :loading="busyId === row.id"
            @click="toggle(row)"
          >{{ row.enabled ? '停用' : '启用' }}</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

interface SourceRow {
  id: number
  code: string
  name: string
  homepage: string
  default_license: string
  license_name?: string | null
  license_tier?: number | null
  tier: number
  rate_per_sec: number
  ua_required: boolean
  tos_snapshot?: string | null
  enabled: boolean
  last_run_at?: string | null
  fail_streak: number
  note?: string | null
  commercial_ok?: boolean | null
  attribution_required?: boolean | null
  asset_count: number
  public_count: number
}

const auth = useAuthStore()
const { getSources, patchSourceEnabled } = useAdminApi()

const loading = ref(false)
const list = ref<SourceRow[]>([])
const search = ref('')
const enabledFilter = ref('')
const busyId = ref(0)

const enabledCount = computed<number>(() => list.value.filter((row) => row.enabled).length)

async function loadList(): Promise<void> {
  loading.value = true
  try {
    const res = await getSources({ q: search.value, enabled: enabledFilter.value })
    if (res?.ok) {
      list.value = (res.items || []) as SourceRow[]
    } else {
      ElMessage.error(res?.msg || '获取采集源失败')
    }
  } catch {
    ElMessage.error('获取采集源失败，请稍后重试')
  } finally {
    loading.value = false
  }
}

async function toggle(row: SourceRow): Promise<void> {
  const next = !row.enabled
  const action = next ? '启用' : '停用'
  try {
    await ElMessageBox.confirm(
      next
        ? `启用后采集脚本会重新拉取「${row.name}」，确认继续？`
        : `停用后「${row.name}」将不再参与采集，已有素材不受影响，确认继续？`,
      `${action}采集源`,
      { type: 'warning' }
    )
  } catch {
    return
  }

  busyId.value = row.id
  try {
    const res = await patchSourceEnabled(row.id, next ? 1 : 0)
    if (res?.ok) {
      row.enabled = Boolean(res.enabled)
      ElMessage.success(res.msg || `已${action}`)
    } else {
      ElMessage.error(res?.msg || `${action}失败`)
    }
  } catch {
    ElMessage.error(`${action}失败，请稍后重试`)
  } finally {
    busyId.value = 0
  }
}

onMounted(() => {
  void loadList()
})
</script>

<style scoped>
.admin-sources {
  padding-bottom: 24px;
}
.toolbar {
  display: flex;
  gap: 12px;
  margin: 16px 0;
  flex-wrap: wrap;
}
.search-input {
  max-width: 260px;
}
.filter-select {
  width: 150px;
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
</style>
