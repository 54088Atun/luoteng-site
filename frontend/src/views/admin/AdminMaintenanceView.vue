<template>
  <div v-loading="loading">
    <h1 class="page-title">维护管理</h1>

    <el-card class="admin-card" shadow="never">
      <template #header>
        <span>全站控制</span>
      </template>
      <div class="toggle-row">
        <div>
          <div class="toggle-name">全站闭站</div>
          <div class="toggle-desc">关闭后所有前台页面将显示维护页；可设置维护公告与预计恢复时间</div>
        </div>
        <el-switch
          :model-value="state.site_closed"
          :disabled="!canEditSite"
          active-text="站点已关闭"
          inactive-text="站点运行中"
          @change="onSiteSwitchChange"
        />
      </div>
      <div v-if="state.site_closed && siteDetailText" class="site-detail">
        {{ siteDetailText }}
      </div>
    </el-card>

    <el-card class="admin-card" shadow="never">
      <template #header>
        <span>作品集</span>
      </template>
      <div class="toggle-row">
        <div>
          <div class="toggle-name">作品集</div>
          <div class="toggle-desc">首页 gallery 区域</div>
        </div>
        <el-switch
          v-model="state.maintenance.gallery"
          :disabled="isObserver"
          active-text="运行中"
          inactive-text="已关闭"
          @change="toggle('gallery')"
        />
      </div>
    </el-card>

    <!-- 前台页面：一级分组（首页·内容 / 小小众页面 / 互动·服务）-->
    <el-card
      v-for="group in pageGroups"
      :key="group.key"
      class="admin-card page-group"
      shadow="never"
    >
      <template #header>
        <div class="group-header">
          <span>{{ group.label }}</span>
          <el-tag v-if="groupDesc(group)" size="small" effect="plain" type="info">{{ groupDesc(group) }}</el-tag>
        </div>
      </template>
      <div class="group-banner">{{ group.desc }}</div>
      <div
        v-for="page in group.items"
        :key="page.key"
        class="toggle-row"
      >
        <div>
          <div class="toggle-name">{{ page.name }}</div>
          <div class="toggle-desc">{{ page.path }}</div>
        </div>
        <el-switch
          :model-value="state.maintenance.pages[page.key]"
          :disabled="isObserver"
          active-text="运行中"
          inactive-text="已关闭"
          @change="togglePage(page.key, $event)"
        />
      </div>
    </el-card>

    <!-- 闭站设置：维护公告 + 预计恢复时间 -->
    <el-dialog
      v-model="siteDialogVisible"
      title="关闭网站"
      width="500px"
      :close-on-click-modal="false"
    >
      <div class="dialog-tip">关闭期间所有访客将看到维护页，管理员与超管仍可访问。确认关闭可补充以下信息（选填）。</div>
      <el-form label-position="top">
        <el-form-item label="维护公告">
          <el-input
            v-model="siteForm.announcement"
            type="textarea"
            :rows="3"
            maxlength="200"
            show-word-limit
            placeholder="例：正在升级数据库与缓存服务，预计很快完成…（留空则显示默认文案）"
          />
        </el-form-item>
        <el-form-item label="预计恢复时间">
          <el-date-picker
            v-model="siteForm.resumeAt"
            type="datetime"
            placeholder="选择预计恢复时间"
            value-format="YYYY-MM-DD HH:mm:ss"
            format="YYYY-MM-DD HH:mm"
            style="width: 100%"
            :disabled-date="disablePastDate"
            :shortcuts="timeShortcuts"
          />
          <div class="field-hint">不填则维护页不显示倒计时；建议填写以便访客知道何时恢复。</div>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="cancelSiteClose">取消</el-button>
        <el-button type="danger" :loading="siteSubmitting" @click="confirmSiteClose">确认关闭网站</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'

/** 单个前台页面的维护开关配置 */
interface PageToggle {
  key: string
  name: string
  path: string
}

/** 一级分组（组内为二级页面开关） */
interface PageGroup {
  key: string
  label: string
  desc: string
  items: PageToggle[]
}

/** 维护状态（后端返回的 site_closed + maintenance） */
interface MaintenanceState {
  site_closed: boolean
  maintenance: {
    gallery: boolean
    pages: Record<string, boolean>
  }
}

const auth = useAuthStore()
const { getMaintenance, toggleMaintenance } = useAdminApi()

const loading = ref(false)
const state = reactive<MaintenanceState>({
  site_closed: false,
  maintenance: { gallery: true, pages: {} }
})
const siteDetail = reactive({ announcement: '', resume_at: '' })

// 闭站弹窗
const siteDialogVisible = ref(false)
const siteSubmitting = ref(false)
const siteForm = reactive({ announcement: '', resumeAt: '' })

const isObserver = computed(() => auth.user?.role === 'observer')
const canEditSite = computed(() => auth.user?.role === 'super_admin')

// 前台页面分组（一级 → 二级），与后端 loadMaintenance 默认键一一对应
const pageGroups: PageGroup[] = [
  {
    key: 'content',
    label: '内容 · 作品集',
    desc: '作品集页、作品详情与更新日志',
    items: [
      { key: 'gallery-page', name: '作品集页', path: '/gallery' },
      { key: 'artwork', name: '作品详情', path: '/artwork/:id' },
      { key: 'changelog', name: '更新日志', path: '/changelog' }
    ]
  },
  {
    key: 'mini',
    label: '小小众小页面',
    desc: '分散的轻量小页面与趣味页',
    items: [
      { key: 'extras', name: '小页面总览', path: '/extras' },
      { key: 'fortune', name: '每日一筒', path: '/extras/fortune' },
      { key: 'spicy-meter', name: '牌运测试', path: '/extras/luck-meter' },
      { key: 'confession', name: '告白墙', path: '/extras/confession' },
      { key: 'moodboard', name: '心情板', path: '/extras/moodboard' },
      { key: 'clock', name: '摸牌倒计时', path: '/extras/countdown' },
      { key: 'rain', name: '听雨', path: '/extras/rain' },
      { key: 'secret', name: '悄悄话', path: '/extras/secret' }
    ]
  },
  {
    key: 'service',
    label: '互动 · 服务',
    desc: '游戏、麻将与个人服务',
    items: [
      { key: 'games', name: '游戏中心', path: '/games' },
      { key: 'mahjong', name: '一键麻将', path: '/games/mahjong' },
      { key: 'contact', name: '联系我们', path: '/contact' },
      { key: 'profile', name: '个人中心', path: '/profile' }
    ]
  }
]

// 某组当前关闭数量（用于组头提示）
function groupDesc(group: PageGroup): string {
  const closed = group.items.filter((p) => state.maintenance.pages[p.key] === false)
  return closed.length ? `${closed.length} 个已关闭` : ''
}

// 已在闭站时的摘要展示
const siteDetailText = computed(() => {
  const parts: string[] = []
  if (state.site_closed) {
    if (siteDetail.announcement) parts.push(`公告：${siteDetail.announcement}`)
    if (siteDetail.resume_at) parts.push(`预计 ${siteDetail.resume_at} 恢复`)
  }
  return parts.join(' · ')
})

// 恢复时间快捷项
const timeShortcuts: Array<{ text: string; value: () => Date }> = [
  {
    text: '30 分钟后',
    value: () => new Date(Date.now() + 30 * 60000)
  },
  {
    text: '1 小时后',
    value: () => new Date(Date.now() + 60 * 60000)
  },
  {
    text: '2 小时后',
    value: () => new Date(Date.now() + 2 * 3600000)
  },
  {
    text: '4 小时后',
    value: () => new Date(Date.now() + 4 * 3600000)
  },
  {
    text: '明天上午 9 点',
    value: () => {
      const d = new Date()
      d.setDate(d.getDate() + 1)
      d.setHours(9, 0, 0, 0)
      return d
    }
  }
]

function disablePastDate(date: Date): boolean {
  return date.getTime() < Date.now() - 3600000
}

// 默认预计恢复 = 1 小时后，取整到分钟
function defaultResumeAt(): string {
  const d = new Date(Date.now() + 3600000)
  d.setSeconds(0, 0)
  const p = (n: number): string => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:00`
}

async function load(): Promise<void> {
  loading.value = true
  try {
    const res = await getMaintenance()
    if (res.success) {
      state.site_closed = res.data.site_closed
      state.maintenance = res.data.maintenance
      siteDetail.announcement = res.data.announcement || ''
      siteDetail.resume_at = res.data.resume_at || ''
    } else {
      ElMessage.error(res.message || '加载维护状态失败')
    }
  } catch (e) {
    const err = e as { message?: string } | null
    ElMessage.error(err?.message || '加载维护状态失败')
  } finally {
    loading.value = false
  }
}

// 全站开关：开启 → 弹窗补公告与恢复时间；关闭 → 直接开放
async function onSiteSwitchChange(val: string | number | boolean): Promise<void> {
  if (!canEditSite.value) {
    ElMessage.warning('仅超级管理员可操作全站闭站')
    state.site_closed = !val
    return
  }
  if (val) {
    await load()
    siteForm.announcement = siteDetail.announcement || ''
    siteForm.resumeAt = siteDetail.resume_at || defaultResumeAt()
    siteDialogVisible.value = true
    return
  }
  await doSiteToggle({})
}

function cancelSiteClose(): void {
  siteDialogVisible.value = false
  state.site_closed = false
}

async function confirmSiteClose(): Promise<void> {
  siteSubmitting.value = true
  try {
    await doSiteToggle({
      announcement: siteForm.announcement.trim(),
      resume_at: siteForm.resumeAt || ''
    })
    siteDialogVisible.value = false
  } finally {
    siteSubmitting.value = false
  }
}

async function doSiteToggle(extra: Record<string, string>): Promise<void> {
  const res = await toggleMaintenance('site', extra)
  if (res.success) {
    ElMessage.success(res.msg || '操作成功')
    await load()
  } else {
    ElMessage.error(res.message || '操作失败')
    await load()
  }
}

async function toggle(target: string): Promise<void> {
  const res = await toggleMaintenance(target)
  if (res.success) {
    ElMessage.success(res.msg || '操作成功')
    if (target === 'gallery') {
      state.maintenance.gallery = res.data.gallery
    }
  } else {
    ElMessage.error(res.message || '操作失败')
    await load()
  }
}

async function togglePage(key: string, _value: string | number | boolean): Promise<void> {
  if (isObserver.value) return
  const target = `pages.${key}`
  const res = await toggleMaintenance(target)
  if (res.success) {
    state.maintenance.pages[key] = res.data.enabled
    ElMessage.success(res.msg || '操作成功')
  } else {
    ElMessage.error(res.message || '操作失败')
    await load()
  }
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
}

.toggle-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 0;
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 8%, transparent);
}

.toggle-row:last-child {
  border-bottom: none;
}

.toggle-name {
  color: var(--text);
  font-weight: 600;
}

.toggle-desc {
  color: var(--text-dim);
  font-size: 0.8rem;
  margin-top: 2px;
}

.site-detail {
  margin: -6px 0 10px;
  padding: 10px 12px;
  font-size: 0.82rem;
  line-height: 1.7;
  color: var(--text-dim);
  background: color-mix(in srgb, var(--accent2) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent2) 28%, transparent);
  border-radius: 8px;
  word-break: break-all;
}

.dialog-tip {
  font-size: 0.85rem;
  color: var(--text-dim);
  background: color-mix(in srgb, var(--accent2) 10%, transparent);
  border-radius: 8px;
  padding: 8px 12px;
  margin-bottom: 14px;
  line-height: 1.7;
}

.field-hint {
  font-size: 0.75rem;
  color: var(--text-dim);
  line-height: 1.6;
  margin-top: 4px;
}

.group-header {
  display: flex;
  align-items: center;
  gap: 10px;
}

.group-banner {
  font-size: 0.8rem;
  color: var(--text-dim);
  padding: 10px 0 2px;
  border-bottom: 1px dashed color-mix(in srgb, var(--accent) 14%, transparent);
  margin-bottom: 4px;
}

.page-group + .page-group {
  margin-top: -10px;
}

/* ===== 移动端：开关行整行排布 + 紧凑层级 ===== */
@media (max-width: 768px) {
  .page-title {
    margin-bottom: 14px;
  }

  .admin-card {
    margin-bottom: 12px;
    border-radius: 12px;
  }

  .admin-card :deep(.el-card__body) {
    padding: 6px 12px;
  }

  .admin-card :deep(.el-card__header) {
    padding: 12px 12px 8px;
  }

  /* 开关行：描述区占满剩余宽度可折行，开关贴右 */
  .toggle-row {
    gap: 12px;
    padding: 11px 0;
    align-items: center;
  }

  .toggle-row > div:first-child {
    flex: 1;
    min-width: 0;
  }

  .toggle-name {
    font-size: 0.95rem;
  }

  .toggle-desc {
    font-size: 0.72rem;
    line-height: 1.5;
    word-break: break-all;
  }

  /* 开关紧凑（隐藏开关旁长文案，颜色本身表状态） */
  .toggle-row :deep(.el-switch) {
    flex: none;
    transform: scale(1.12);
    transform-origin: right center;
  }

  .toggle-row :deep(.el-switch__label) {
    display: none;
  }

  .group-banner {
    font-size: 0.75rem;
    padding: 8px 0 2px;
  }

  .group-header {
    flex-wrap: wrap;
    row-gap: 4px;
  }

  .site-detail {
    font-size: 0.78rem;
    padding: 8px 10px;
    margin-top: 2px;
  }
}
</style>
