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
          <div class="toggle-desc">关闭后所有前台页面将显示闭站提示</div>
        </div>
        <el-switch
          v-model="state.site_closed"
          :disabled="!canEditSite"
          active-text="站点已关闭"
          inactive-text="站点运行中"
          @change="toggle('site')"
        />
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
          active-text="已关闭"
          inactive-text="运行中"
          @change="toggle('gallery')"
        />
      </div>
    </el-card>

    <el-card class="admin-card" shadow="never">
      <template #header>
        <span>小小众小页面</span>
      </template>
      <div
        v-for="page in pagesConfig"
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
          active-text="已关闭"
          inactive-text="运行中"
          @change="togglePage(page.key, $event)"
        />
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { reactive, ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { useAuthStore } from '@/stores/auth.js'
import { useAdminApi } from '@/api/admin.js'

const auth = useAuthStore()
const { getMaintenance, toggleMaintenance } = useAdminApi()

const loading = ref(false)
const state = reactive({
  site_closed: false,
  maintenance: { gallery: true, pages: {} }
})

const isObserver = computed(() => auth.user?.role === 'observer')
const canEditSite = computed(() => auth.user?.role === 'super_admin')

const pagesConfig = [
  { key: 'fortune', name: '每日一筒', path: 'pages/fortune.html' },
  { key: 'clock', name: '摸牌倒计时', path: 'pages/clock.html' },
  { key: 'moodboard', name: '心情板', path: 'pages/moodboard.html' },
  { key: 'spicy-meter', name: '牌运测试', path: 'pages/spicy-meter.html' },
  { key: 'confession', name: '告白墙', path: 'pages/confession.html' },
  { key: 'rain', name: '听雨', path: 'pages/rain.html' },
  { key: 'wuweiqiyue', name: '无畏契约准星生成器', path: 'pages/wuweiqiyue.html' },
  { key: 'games', name: '经典小游戏合集', path: 'pages/games/index.php' },
  { key: 'contact', name: '联系我们', path: 'pages/contact.html' },
  { key: 'mahjong', name: '一键麻将', path: 'pages/games/mahjong.html' }
]

async function load() {
  loading.value = true
  try {
    const res = await getMaintenance()
    if (res.success) {
      state.site_closed = res.data.site_closed
      state.maintenance = res.data.maintenance
    } else {
      ElMessage.error(res.message || '加载维护状态失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '加载维护状态失败')
  } finally {
    loading.value = false
  }
}

async function toggle(target) {
  if (target === 'site' && !canEditSite.value) {
    ElMessage.warning('仅超级管理员可操作全站闭站')
    return
  }
  const res = await toggleMaintenance(target)
  if (res.success) {
    ElMessage.success(res.msg || '操作成功')
    if (target === 'site') {
      state.site_closed = res.data.site_closed
    } else if (target === 'gallery') {
      state.maintenance.gallery = res.data.gallery
    }
  } else {
    ElMessage.error(res.message || '操作失败')
    await load()
  }
}

async function togglePage(key, _value) {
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
</style>
