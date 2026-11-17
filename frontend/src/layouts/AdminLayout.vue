<template>
  <el-container class="admin-layout">
    <div v-if="sidebarOpen" class="sidebar-mask" @click="sidebarOpen = false"></div>
    <el-aside width="220px" class="admin-sidebar" :class="{ open: sidebarOpen }">
      <div class="sidebar-brand">
        管理<span>后台</span>
        <button type="button" class="sidebar-close" aria-label="关闭菜单" @click="sidebarOpen = false">✕</button>
      </div>
      <el-menu
        :default-active="activeMenu"
        router
        class="admin-menu"
        background-color="transparent"
      >
        <el-menu-item index="/admin/dashboard">
          <el-icon><DataLine /></el-icon>
          <span>数据概览</span>
        </el-menu-item>
        <!-- 筒长 Agent 紧跟在数据概览下方：运营最常用的两个入口放在一起 -->
        <el-menu-item v-if="visibleMenu('agent')" index="/admin/agent">
          <el-icon><ChatDotRound /></el-icon>
          <span>筒长 Agent</span>
        </el-menu-item>
        <!-- 内容管理 -->
        <el-sub-menu v-if="menuVisible(['artworks', 'sources', 'ingest', 'licenses', 'categories', 'banners', 'media', 'comments', 'changelog', 'extras', 'review', 'kb'])" index="grp-content">
          <template #title>
            <el-icon><Picture /></el-icon>
            <span>内容管理</span>
          </template>
          <el-menu-item v-if="visibleMenu('artworks')" index="/admin/artworks">
            <span>素材管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('sources')" index="/admin/sources">
            <span>采集源管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('ingest')" index="/admin/ingest">
            <span>采集任务</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('licenses')" index="/admin/licenses">
            <span>许可字典</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('categories')" index="/admin/categories">
            <span>素材分类</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('banners')" index="/admin/banners">
            <span>轮播 Banner</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('media')" index="/admin/media">
            <span>媒体库</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('comments')" index="/admin/comments">
            <span>素材评论</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('changelog')" index="/admin/changelog">
            <span>更新日志</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('extras')" index="/admin/extra-pages">
            <span>小玩意管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('review')" index="/admin/review">
            <span>素材投稿</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('kb')" index="/admin/kb">
            <span>知识库</span>
          </el-menu-item>
        </el-sub-menu>

        <!-- 运营互动 -->
        <el-sub-menu v-if="menuVisible(['announcements', 'feedback', 'mahjong', 'export', 'billing', 'complaints'])" index="grp-ops">
          <template #title>
            <el-icon><Bell /></el-icon>
            <span>运营互动</span>
          </template>
          <el-menu-item v-if="visibleMenu('announcements')" index="/admin/announcement">
            <span>公告管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('feedback')" index="/admin/feedback">
            <span>反馈管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('mahjong')" index="/admin/mahjong">
            <span>麻将管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('export')" index="/admin/export-quota">
            <span>导出限免</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('billing')" index="/admin/billing">
            <span>会员与订单</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('complaints')" index="/admin/complaints">
            <span>投诉工单</span>
          </el-menu-item>
        </el-sub-menu>

        <!-- 系统设置 -->
        <el-sub-menu v-if="menuVisible(['users', 'mail', 'visits', 'config', 'nav', 'maintenance', 'backup'])" index="grp-system">
          <template #title>
            <el-icon><Setting /></el-icon>
            <span>系统设置</span>
          </template>
          <el-menu-item v-if="visibleMenu('users')" index="/admin/users">
            <span>用户管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('mail')" index="/admin/mail-logs">
            <span>邮件去向管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('visits')" index="/admin/visit-logs">
            <span>访问日志管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('config')" index="/admin/config">
            <span>站点配置</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('nav')" index="/admin/nav">
            <span>导航管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('maintenance')" index="/admin/maintenance">
            <span>维护管理</span>
          </el-menu-item>
          <el-menu-item v-if="visibleMenu('backup')" index="/admin/backup">
            <span>数据备份</span>
          </el-menu-item>
          <el-menu-item index="/admin/logs">
            <span>操作日志</span>
          </el-menu-item>
        </el-sub-menu>
      </el-menu>
      <div class="sidebar-footer">
        <span>{{ roleDisplay }}</span>
        <router-link to="/" class="back-link">返回前台</router-link>
      </div>
    </el-aside>

    <el-container>
      <el-header class="admin-header">
        <div class="header-left">
          <button type="button" class="header-burger" aria-label="打开菜单" @click="sidebarOpen = true">☰</button>
          <div class="header-title">{{ pageTitle }}</div>
        </div>
        <div class="header-actions">
          <ThemeToggle />
          <AccentToggle />
          <span class="text-sm text-gray-400">{{ auth.user?.nickname || auth.user?.username }}</span>
          <el-button type="danger" size="small" plain @click="logout">退出</el-button>
        </div>
      </el-header>
      <el-main class="admin-main">
        <router-view v-slot="{ Component: ViewComponent }">
          <transition name="page" mode="out-in">
            <component :is="ViewComponent" v-if="ViewComponent" :key="route.path" />
          </transition>
        </router-view>
      </el-main>
    </el-container>
  </el-container>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import ThemeToggle from '@/components/ThemeToggle.vue'
import AccentToggle from '@/components/AccentToggle.vue'
import {
  DataLine, Picture, Bell, Setting, ChatDotRound
} from '@element-plus/icons-vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

// 移动端：侧栏抽屉开合（路由切换后自动收起）
const sidebarOpen = ref(false)
watch(
  () => route.path,
  () => {
    sidebarOpen.value = false
  }
)

const activeMenu = computed(() => route.path)

const roleDisplay = computed(() => {
  const role = auth.user?.role
  if (role === 'super_admin') return '超级管理员'
  if (role === 'observer') return '观察者'
  return '管理员'
})

// A-09：菜单可见性，观察者只读可见（用户管理与数据备份为纯管理/导出模块，不开放）；
// admin/backend 按模块权限过滤（perms 为空=全模块）
function visibleMenu(key: string): boolean {
  if (auth.isObserver) return key !== 'users' && key !== 'backup'
  return auth.canManageModule(key)
}

// 分组可见性：组内任一菜单可见即显示（操作日志对所有后台角色只读开放）
function menuVisible(keys: string[]): boolean {
  return keys.some((k) => (k === 'logs' ? true : visibleMenu(k)))
}

const pageTitle = computed(() => route.meta.title || '管理后台')

async function logout(): Promise<void> {
  await auth.logout()
  router.push('/admin/login')
}
</script>

<style scoped>
.admin-layout {
  min-height: 100vh;
  background: var(--bg);
}

.admin-sidebar {
  position: fixed;
  left: 0;
  top: 0;
  bottom: 0;
  width: 220px;
  z-index: 100;
  background: var(--surface);
  border-right: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  overflow-y: auto;
}

.admin-layout > .el-container {
  margin-left: 220px;
  min-height: 100vh;
  overflow-y: auto;
}

.sidebar-brand {
  padding: 20px;
  font-size: 1.25rem;
  font-weight: 700;
  color: var(--text);
  border-bottom: 1px solid var(--border);
}

.sidebar-brand span {
  color: var(--accent);
}

.admin-menu {
  flex: 1;
  border-right: none;
  background-color: transparent;
}

.admin-menu :deep(.el-menu-item) {
  gap: 10px;
  color: var(--text-dim);
}

.admin-menu :deep(.el-sub-menu__title) {
  gap: 10px;
  color: var(--text-dim);
  font-weight: 600;
}

.admin-menu :deep(.el-sub-menu__title:hover) {
  color: var(--text);
  background: var(--surface-hover) !important;
}

.admin-menu :deep(.el-menu-item:hover) {
  color: var(--text);
  background: var(--surface-hover) !important;
}

.admin-menu :deep(.el-menu-item.is-active) {
  color: var(--accent) !important;
  background: var(--surface-hover) !important;
}

/* 子菜单层级缩进 + 图标隐藏 */
.admin-menu :deep(.el-menu--inline .el-menu-item) {
  padding-left: 40px !important;
  font-size: 0.9rem;
}

.sidebar-footer {
  padding: 16px;
  border-top: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  gap: 8px;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.back-link {
  color: var(--accent);
  text-decoration: none;
}

.back-link:hover {
  text-decoration: underline;
}

.admin-header {
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  color: var(--text);
}

.header-left {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.header-title {
  font-size: 1.1rem;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.header-burger {
  display: none;
  border: 1px solid var(--border);
  background: transparent;
  color: var(--text);
  border-radius: 6px;
  width: 34px;
  height: 34px;
  font-size: 1.05rem;
  line-height: 1;
  cursor: pointer;
}

.sidebar-close {
  display: none;
  border: none;
  background: transparent;
  color: var(--text-dim);
  font-size: 1rem;
  cursor: pointer;
  margin-left: auto;
  padding: 4px 6px;
}

.sidebar-mask {
  display: none;
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 12px;
}

.admin-main {
  background: var(--bg);
  color: var(--text);
}

@media (max-width: 768px) {
  /* 侧栏抽屉化：默认移出屏幕，顶栏汉堡打开 */
  .admin-sidebar {
    width: 248px !important;
    transform: translateX(-105%);
    transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 8px 0 28px rgba(0, 0, 0, 0.14);
  }

  .admin-sidebar.open {
    transform: translateX(0);
  }

  .sidebar-brand {
    display: flex;
    align-items: center;
    padding: 16px;
  }

  .sidebar-close {
    display: block;
  }

  .sidebar-mask {
    display: block;
    position: fixed;
    inset: 0;
    z-index: 99;
    background: rgba(10, 12, 16, 0.45);
    backdrop-filter: blur(2px);
    animation: maskIn 0.2s ease-out;
  }

  @keyframes maskIn {
    from { opacity: 0; }
    to { opacity: 1; }
  }

  .admin-layout > .el-container {
    margin-left: 0;
  }

  .admin-header {
    padding-left: 0.75rem;
    padding-right: 0.75rem;
    height: 52px !important;
  }

  .header-burger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }

  .header-title {
    font-size: 1rem;
  }

  .header-actions {
    gap: 4px;
  }

  .header-actions .text-sm {
    display: none;
  }

  .admin-main {
    padding: 0.75rem !important;
  }
}
</style>
