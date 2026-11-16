<template>
  <div>
    <h1 class="section-title">个人中心</h1>

    <div class="profile-container">
      <!-- 登录门禁 -->
      <div v-if="!auth.isLoggedIn" class="profile-card login-hint">
        <p>请先登录后查看个人中心</p>
        <button class="btn-primary" @click="openLogin">去登录</button>
      </div>

      <!-- 初次加载 -->
      <div v-else-if="loading" class="profile-loading">
        加载中...
      </div>

      <template v-else>
        <!-- ============ 头部身份区 ============ -->
        <section class="profile-card head-card">
          <div class="head-wrap">
            <div class="head-identity">
              <div class="profile-avatar" title="点击更换头像" @click="selectAvatar">
                <img v-if="avatarSrc" :src="avatarSrc" alt="头像" decoding="async" />
                <span v-else class="avatar-initial">{{ initial }}</span>
                <div class="avatar-overlay">更换头像</div>
              </div>
              <input
                ref="avatarInput"
                type="file"
                accept="image/jpeg,image/png,image/gif,image/webp"
                style="display: none"
                @change="uploadAvatar"
              />

              <div class="head-meta">
                <div class="head-name-row">
                  <span class="head-name">{{ displayName }}</span>
                  <span v-if="roleText" class="role-tag">{{ roleText }}</span>
                </div>
                <div v-if="profile.username" class="head-handle">@{{ profile.username }}</div>
              </div>
            </div>

            <div class="stat-grid" aria-label="我的投稿状态统计">
              <button
                v-for="s in statCards"
                :key="s.key"
                type="button"
                class="stat-card"
                @click="goStat(s.key)"
              >
                <span class="stat-num">{{ subCounts[s.key] }}</span>
                <span class="stat-label">{{ s.label }}</span>
              </button>
            </div>
          </div>
          <div class="head-links">
            <router-link to="/pricing" class="head-link head-link--plan">
              <span class="head-link-icon">◈</span>
              我的套餐：{{ billing ? billing.plan_name : '加载中…' }}
              <template v-if="billing">
                · 今日导出 {{ billing.usage.export_packs_today }}/{{ billing.limits.unlimited_export ? '不限' : billing.limits.export_packs_per_day }}
                · 助手 {{ billing.usage.agent_runs_today }}/{{ billing.limits.agent_runs_per_day }}
                <template v-if="billing.subscription"> · 至 {{ billing.subscription.expires_at.slice(0, 10) }}</template>
              </template>
              → 管理与升级
            </router-link>
            <router-link to="/profile/collections" class="head-link">
              <span class="head-link-icon">♥</span> 我的互动（赞过/收藏/评论）
            </router-link>
          </div>
        </section>

        <!-- ============ Tab 条 ============ -->
        <nav class="profile-tabs" role="tablist">
          <button
            v-for="t in tabs"
            :key="t.key"
            type="button"
            role="tab"
            class="profile-tab"
            :aria-selected="activeTab === t.key ? 'true' : 'false'"
            :class="{ active: activeTab === t.key }"
            @click="activeTab = t.key"
          >
            {{ t.label }}
          </button>
        </nav>

        <!-- ============ Tab：基本资料 ============ -->
        <section v-show="activeTab === 'profile'" class="tab-panel">
          <div class="profile-card">
            <h2 class="card-heading">基本资料</h2>
            <div class="profile-info">
              <div class="profile-row">
                <span class="profile-label">用户名</span>
                <span class="profile-value readonly">{{ profile.username }}</span>
              </div>
              <div class="profile-row">
                <span class="profile-label">邮箱</span>
                <span class="profile-value">
                  <span class="email-line">
                    <input v-model="form.email" type="email" maxlength="50" placeholder="设置邮箱" />
                    <span class="email-badge" :class="emailBadgeClass">{{ emailStatusText }}</span>
                  </span>
                  <span v-if="showResendVerify" class="email-verify-actions">
                    <button type="button" class="btn-resend" :disabled="sendingVerify" @click="resendVerify">
                      {{ sendingVerify ? '发送中…' : '重新发送验证邮件' }}
                    </button>
                    <button type="button" class="btn-bind" @click="goBindEmail">去验证</button>
                  </span>
                </span>
              </div>
              <div class="profile-row">
                <span class="profile-label">昵称</span>
                <span class="profile-value">
                  <input v-model="form.nickname" type="text" maxlength="30" placeholder="设置昵称" />
                </span>
              </div>
              <div class="profile-row profile-row--area">
                <span class="profile-label">个人简介</span>
                <span class="profile-value">
                  <textarea
                    v-model="form.bio"
                    rows="2"
                    maxlength="200"
                    placeholder="一句话介绍自己（将在你的作者主页展示）"
                  ></textarea>
                  <span class="profile-count">{{ form.bio.length }}/200</span>
                </span>
              </div>
              <div class="profile-row">
                <span class="profile-label">手机号</span>
                <span class="profile-value">
                  <input v-model="form.phone" type="tel" maxlength="11" placeholder="设置手机号" />
                </span>
              </div>
            </div>

            <div class="profile-actions">
              <button class="btn-save" type="button" :disabled="saving" @click="saveProfile">
                {{ saving ? '保存中...' : '保存修改' }}
              </button>
            </div>
            <p v-if="profileMsg" class="profile-msg" :class="profileMsgType">{{ profileMsg }}</p>
          </div>

          <div class="profile-card password-card">
            <h2>修改密码</h2>
            <div class="password-row">
              <span class="password-label">原密码</span>
              <span class="password-value">
                <input v-model="pwd.old" type="password" autocomplete="current-password" maxlength="20" placeholder="请输入原密码" />
              </span>
            </div>
            <div class="password-row">
              <span class="password-label">新密码</span>
              <span class="password-value">
                <input v-model="pwd.new" type="password" autocomplete="new-password" maxlength="20" placeholder="8-20 位，数字/字母/字符" />
              </span>
            </div>
            <div class="password-row">
              <span class="password-label">确认新密码</span>
              <span class="password-value">
                <input v-model="pwd.confirm" type="password" autocomplete="new-password" maxlength="20" placeholder="再次输入新密码" />
              </span>
            </div>
            <p class="password-hint">新密码需为 8-20 位，可使用数字、字母和特殊字符</p>
            <div class="password-actions">
              <button class="btn-save" type="button" :disabled="changingPwd" @click="changePassword">
                {{ changingPwd ? '修改中...' : '修改密码' }}
              </button>
            </div>
            <p v-if="pwdMsg" class="password-msg" :class="pwdMsgType">{{ pwdMsg }}</p>
          </div>
        </section>

        <!-- ============ Tab：我的投稿 ============ -->
        <section v-show="activeTab === 'submissions'" class="tab-panel">
          <div class="submissions-panel">
            <!-- 顶部筛选行 -->
            <div class="sub-toolbar">
              <div class="sub-filters" role="group" aria-label="按审核状态筛选投稿">
                <button
                  v-for="f in FILTERS"
                  :key="f.key"
                  type="button"
                  class="filter-btn"
                  :class="{ active: subFilter === f.key }"
                  @click="selectStatus(f.key)"
                >
                  {{ f.label }}
                  <span class="filter-badge">{{ subCounts[f.countKey] }}</span>
                </button>
              </div>
            </div>

            <p v-if="subMsg" class="sub-msg" :class="subMsgType">{{ subMsg }}</p>

            <!-- 首屏加载 -->
            <div v-if="subLoading && subItems.length === 0" class="profile-loading sub-loading">
              加载投稿中...
            </div>

            <!-- 空态 -->
            <div v-else-if="subItems.length === 0" class="sub-empty">
              <span class="sub-empty-icon">🗂️</span>
              <p class="sub-empty-text">{{ subEmptyText }}</p>
              <router-link class="btn-primary sub-empty-btn" to="/assets/submit">去投稿</router-link>
            </div>

            <!-- 列表 -->
            <div v-else class="sub-list">
              <div v-for="row in subItems" :key="row.id" class="sub-row">
                <div class="sub-row-main">
                  <div class="sub-cover">
                    <img :src="row.cover" :alt="row.title" loading="lazy" decoding="async" />
                  </div>

                  <div class="sub-info">
                    <div class="sub-title-line">
                      <span class="sub-title">{{ row.title }}</span>
                      <span class="type-tag">{{ kindLabel(row.kind) }}</span>
                    </div>
                    <div class="sub-status-line">
                      <span class="status-chip" :class="statusChipClass(row.status)">{{ statusLabel(row.status) }}</span>
                      <span class="sub-time">{{ formatTime(row.created_at) }}</span>
                    </div>
                    <p class="sub-license">{{ row.license_name || row.license_code }} · {{ row.author }}</p>
                    <p v-if="row.status === 'rejected' && row.review_note" class="sub-reason">{{ row.review_note }}</p>
                  </div>

                  <div class="sub-actions">
                    <router-link
                      v-if="row.status === 'approved' && row.asset_id"
                      class="link-btn view-btn"
                      :to="`/assets/${row.asset_id}`"
                    >查看素材</router-link>
                    <span v-else-if="row.status === 'pending'" class="sub-inreview">审核中…</span>
                    <router-link v-else class="link-btn edit-btn" to="/assets/submit">重新投稿</router-link>
                  </div>
                </div>
              </div>
            </div>

            <!-- 分页：加载更多 / 到底提示 -->
            <div v-if="subItems.length > 0" class="sub-pager">
              <template v-if="hasMore">
                <button
                  type="button"
                  class="load-more-btn"
                  :disabled="subLoadingMore"
                  @click="loadMore"
                >
                  {{ subLoadingMore ? '加载中...' : '加载更多' }}
                </button>
                <span class="sub-pager-info">已显示 {{ subItems.length }} / {{ subTotal }} 条</span>
              </template>
              <span v-else-if="subTotal > PAGE_SIZE" class="sub-pager-end">已加载全部 {{ subTotal }} 条</span>
            </div>
          </div>
        </section>

        <!-- ============ Tab：浏览记录 ============ -->
        <section v-show="activeTab === 'history'" class="tab-panel">
          <div class="history-section">
            <div class="history-title-row">
              <h2>浏览记录</h2>
              <span class="history-count">共 {{ history.length }} 条</span>
            </div>
            <div class="history-list">
              <div v-if="history.length === 0" class="history-empty">
                还没有浏览记录，去逛逛吧~
              </div>
              <div v-for="(h, i) in history" :key="i" class="history-item">
                <router-link v-if="historyLink(h.page_url)" :to="historyLink(h.page_url)">
                  {{ h.page_name }}
                </router-link>
                <span v-else>{{ h.page_name }}</span>
                <span class="time">{{ formatTime(h.visited_at) }}</span>
              </div>
            </div>
          </div>
        </section>
      </template>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useProfileApi } from '@/api/profile'
import { useAuthApi } from '@/api/auth'
import { useAssetApi } from '@/api/assets'
import type { AssetSubmission } from '@/api/assets'
import { useBillingApi } from '@/api/billing'
import type { MyBilling } from '@/api/billing'

/** 个人资料（api/profile.php 返回的 user 子集） */
interface ProfileInfo {
  nickname?: string
  username?: string
  bio?: string
  phone?: string
  email?: string
  role?: string
  avatar?: string
  email_verified?: number | string
  email_verify_exempt?: boolean
}

/** 浏览记录行 */
interface HistoryItem {
  page_url?: string
  page_name?: string
  visited_at?: string
}

/** 我的素材投稿（列表展示字段） */
interface SubRow {
  id: number
  title: string
  cover: string
  kind: string
  status: AssetSubmission['status']
  review_note: string
  license_name: string
  license_code: string
  author: string
  asset_id: number | null
  created_at: string
}

type MsgType = '' | 'ok' | 'err'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { fetchProfile, fetchHistory, updateProfile, changePassword: apiChangePassword, uploadAvatar: apiUploadAvatar } = useProfileApi()
const { sendVerifyEmail } = useAuthApi()
const { getMyBilling } = useBillingApi()

const profile = ref<ProfileInfo>({})
const form = ref({ nickname: '', bio: '', phone: '', email: '' })
const history = ref<HistoryItem[]>([])
/** 套餐与额度（W10）：加载失败不影响个人中心其它区块 */
const billing = ref<MyBilling | null>(null)
const loading = ref(false)
const saving = ref(false)
const changingPwd = ref(false)
const avatarInput = ref<HTMLInputElement | null>(null)

const profileMsg = ref('')
const profileMsgType = ref<MsgType>('')
const pwdMsg = ref('')
const pwdMsgType = ref<MsgType>('')
const sendingVerify = ref(false)

/* ===== 邮箱验证徽标（D3）===== */
const emailVerifiedFlag = computed<boolean>(() => Number(profile.value.email_verified) === 1)
const emailExemptFlag = computed<boolean>(() => Number(profile.value.email_verify_exempt) === 1)
const hasEmailValue = computed<boolean>(() => !!(profile.value.email || '').trim())

const emailStatusText = computed<string>(() => {
  if (!hasEmailValue.value) return '未绑定'
  return (emailExemptFlag.value || emailVerifiedFlag.value) ? '已验证' : '未验证'
})

const emailBadgeClass = computed<string>(() => {
  if (!hasEmailValue.value) return 'email-badge--none'
  return (emailExemptFlag.value || emailVerifiedFlag.value) ? 'email-badge--ok' : 'email-badge--warn'
})

// 已绑定但未验证：展示重发按钮与「去验证」入口
const showResendVerify = computed<boolean>(
  () => hasEmailValue.value && !emailExemptFlag.value && !emailVerifiedFlag.value
)

async function resendVerify(): Promise<void> {
  sendingVerify.value = true
  if (!auth.csrfToken) await auth.checkSession()
  const res = await sendVerifyEmail()
  sendingVerify.value = false
  if (res.ok) {
    setProfileMsg(res.message || res.msg || '验证邮件已发送，请查收（含垃圾箱）', 'ok')
  } else {
    setProfileMsg(res.message || res.msg || '发送失败，请稍后重试', 'err')
  }
}

function goBindEmail(): void {
  router.push('/bind-email')
}

const pwd = ref({ old: '', new: '', confirm: '' })

/* ===== 页面重组：Tab 状态 ===== */
const activeTab = ref('profile')
const tabs = [
  { key: 'profile', label: '基本资料' },
  { key: 'submissions', label: '我的投稿' },
  { key: 'history', label: '浏览记录' }
]

/* ===== 头部身份区 ===== */
const roleLabels: Record<string, string> = {
  super_admin: '超级管理员',
  admin: '管理员',
  backend: '运营',
  observer: '观察员',
  member: '成员',
  user: '成员'
}

const displayName = computed<string>(() => profile.value.nickname || profile.value.username || '陆筒用户')

const roleText = computed<string>(() => {
  const r = profile.value.role || auth.user?.role || ''
  return roleLabels[r] || (r ? String(r) : '')
})

const initial = computed<string>(() => {
  const name = profile.value.nickname || profile.value.username || ''
  return name.charAt(0).toUpperCase()
})

const avatarSrc = computed<string>(() => {
  const avatar = profile.value.avatar
  if (!avatar) return ''
  if (avatar.startsWith('/') || avatar.startsWith('http')) return avatar
  if (avatar.includes('/')) return '/' + avatar
  return '/uploads/avatars/' + avatar
})

/* ===== 我的投稿（素材投稿） ===== */
const PAGE_SIZE = 20
const subAll = ref<SubRow[]>([])
const subTotal = ref(0)
const subPage = ref(1)
const subFilter = ref('all')
const subLoading = ref(false)
const subLoadingMore = ref(false)
const subCounts = ref<Record<string, number>>({ all: 0, approved: 0, reviewing: 0, rejected: 0 })
const subMsg = ref('')
const subMsgType = ref<MsgType>('')

const { getMyAssetSubmissions } = useAssetApi()

const FILTERS: Array<{ key: string; label: string; countKey: string }> = [
  { key: 'all', label: '全部', countKey: 'all' },
  { key: 'reviewing', label: '审核中', countKey: 'reviewing' },
  { key: 'approved', label: '已通过', countKey: 'approved' },
  { key: 'rejected', label: '未通过', countKey: 'rejected' }
]

const statCards: Array<{ key: string; label: string }> = [
  { key: 'all', label: '我的投稿' },
  { key: 'reviewing', label: '审核中' },
  { key: 'approved', label: '已通过' },
  { key: 'rejected', label: '未通过' }
]

const STATUS_TEXT: Record<string, string> = { pending: '审核中', approved: '已通过', rejected: '未通过' }
const KIND_TEXT: Record<string, string> = { photo: '图片', illustration: '插画', icon: '图标', texture: '纹理', other: '其他' }

const hasMore = computed<boolean>(() => subAll.value.length < subTotal.value)

const subItems = computed<SubRow[]>(() => {
  if (subFilter.value === 'all') return subAll.value
  const status = subFilter.value === 'reviewing' ? 'pending' : subFilter.value
  return subAll.value.filter((row) => row.status === status)
})

const subEmptyText = computed<string>(() => {
  const map: Record<string, string> = {
    all: '还没有任何素材投稿，去投稿吧~',
    reviewing: '暂无审核中的投稿',
    approved: '暂无已通过的投稿',
    rejected: '暂无未通过的投稿'
  }
  return map[subFilter.value] || map.all
})

function setSubMsg(text: string, type: MsgType = ''): void {
  subMsg.value = text
  subMsgType.value = type
}

function kindLabel(kind: string): string {
  return KIND_TEXT[kind] || '素材'
}

function statusLabel(status: string): string {
  return STATUS_TEXT[status] || status || '未知'
}

function statusChipClass(status: string): string {
  return 'status-' + (status || 'pending')
}

/** 接口行 → 列表展示字段 */
function mapSubmission(item: AssetSubmission): SubRow {
  return {
    id: item.id,
    title: item.title,
    cover: item.file_path,
    kind: item.kind,
    status: item.status,
    review_note: item.review_note || '',
    license_name: item.license_name || '',
    license_code: item.license_code || '',
    author: item.author || '',
    asset_id: item.asset_id || null,
    created_at: item.created_at || ''
  }
}

async function loadSubmissions(reset = true): Promise<void> {
  if (!auth.isLoggedIn) return
  if (reset) {
    subPage.value = 1
    subAll.value = []
    subTotal.value = 0
    subLoading.value = true
  } else {
    subLoadingMore.value = true
  }
  try {
    const res = await getMyAssetSubmissions(subPage.value)
    if (!res || !res.ok) {
      setSubMsg((res && (res.msg || res.message)) || '投稿加载失败', 'err')
      return
    }
    const rows = ((res.items || []) as AssetSubmission[]).map(mapSubmission)
    subAll.value = reset ? rows : [...subAll.value, ...rows]
    subTotal.value = Number(res.total) || subAll.value.length

    const c = res.counts || {}
    const pending = Number(c.pending) || 0
    const approved = Number(c.approved) || 0
    const rejected = Number(c.rejected) || 0
    subCounts.value = { all: pending + approved + rejected, reviewing: pending, approved, rejected }
  } catch (e) {
    setSubMsg('投稿加载失败，请稍后重试', 'err')
  } finally {
    subLoading.value = false
    subLoadingMore.value = false
  }
}

function selectStatus(key: string): void {
  subFilter.value = key
}

function goStat(key: string): void {
  activeTab.value = 'submissions'
  subFilter.value = key
}

async function loadMore(): Promise<void> {
  if (subLoading.value || subLoadingMore.value || !hasMore.value) return
  subPage.value += 1
  await loadSubmissions(false)
}

/* ===== 原个人中心：资料 / 密码 / 浏览记录 ===== */
function openLogin(): void {
  router.push({ query: { ...route.query, action: 'login' } })
}

function setProfileMsg(text: string, type: MsgType = ''): void {
  profileMsg.value = text
  profileMsgType.value = type
}

function setPwdMsg(text: string, type: MsgType = ''): void {
  pwdMsg.value = text
  pwdMsgType.value = type
}

async function loadProfile(): Promise<void> {
  if (!auth.isLoggedIn) return
  loading.value = true
  const [pr, hr] = await Promise.all([fetchProfile(), fetchHistory()])
  loading.value = false

  if (pr.ok) {
    profile.value = (pr.user || {}) as ProfileInfo
    form.value = {
      nickname: profile.value.nickname || '',
      bio: profile.value.bio || '',
      phone: profile.value.phone || '',
      email: profile.value.email || ''
    }
    // 同步更新全局用户状态
    auth.setUser({ ...(auth.user || {}), ...profile.value })
  } else {
    setProfileMsg(pr.message || '加载失败', 'err')
  }

  if (hr.ok) {
    history.value = (hr.history || []) as HistoryItem[]
  }
}

async function loadBilling(): Promise<void> {
  if (!auth.isLoggedIn) return
  try {
    const res = await getMyBilling()
    const payload = res.data as MyBilling | null
    if (res.success && payload) billing.value = payload
  } catch (e) {
    console.error('[ProfileView] 套餐加载失败', e)
  }
}

async function saveProfile(): Promise<void> {
  setProfileMsg('保存中...', '')
  saving.value = true
  const res = await updateProfile({
    nickname: form.value.nickname.trim(),
    bio: form.value.bio.trim(),
    phone: form.value.phone.trim(),
    email: form.value.email.trim()
  })
  saving.value = false

  if (res.ok) {
    setProfileMsg(res.message || '资料更新成功', 'ok')
    profile.value.nickname = form.value.nickname.trim() || profile.value.nickname
    profile.value.bio = form.value.bio.trim()
    profile.value.phone = form.value.phone.trim() || profile.value.phone
    profile.value.email = form.value.email.trim() || profile.value.email
    auth.setUser({ ...(auth.user || {}), ...profile.value })
    // 改邮箱会强制重置验证状态并自动重发验证邮件：重新拉取以刷新徽标与按钮
    if (res.email_changed) await loadProfile()
  } else {
    setProfileMsg(res.message || '保存失败', 'err')
  }
}

async function changePassword(): Promise<void> {
  setPwdMsg('', '')

  if (!pwd.value.old) {
    setPwdMsg('请输入原密码', 'err')
    return
  }
  if (!/^\S{8,20}$/.test(pwd.value.new)) {
    setPwdMsg('新密码需为 8-20 位，可使用数字、字母和特殊字符', 'err')
    return
  }
  if (pwd.value.new !== pwd.value.confirm) {
    setPwdMsg('两次输入的新密码不一致', 'err')
    return
  }

  changingPwd.value = true
  const res = await apiChangePassword({
    oldPassword: pwd.value.old,
    newPassword: pwd.value.new,
    confirmPassword: pwd.value.confirm
  })
  changingPwd.value = false

  if (res.ok) {
    setPwdMsg(res.message || '密码修改成功', 'ok')
    pwd.value = { old: '', new: '', confirm: '' }
  } else {
    setPwdMsg(res.message || '修改失败', 'err')
  }
}

function selectAvatar(): void {
  avatarInput.value?.click()
}

async function uploadAvatar(): Promise<void> {
  const input = avatarInput.value
  const file = input?.files?.[0]
  if (!input || !file) return

  if (file.size > 2 * 1024 * 1024) {
    setProfileMsg('文件不能超过 2MB', 'err')
    input.value = ''
    return
  }

  const res = await apiUploadAvatar(file)
  input.value = ''

  if (res.ok) {
    profile.value.avatar = res.avatar
    auth.setUser({ ...(auth.user || {}), avatar: res.avatar })
    setProfileMsg('头像上传成功', 'ok')
  } else {
    setProfileMsg(res.message || '上传失败', 'err')
  }
}

function formatTime(value?: string | null): string {
  if (!value) return ''
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  const diff = Date.now() - d.getTime()
  if (diff < 60000) return '刚刚'
  if (diff < 3600000) return Math.floor(diff / 60000) + '分钟前'
  if (diff < 86400000) return Math.floor(diff / 3600000) + '小时前'
  return d.toLocaleDateString('zh-CN') + ' ' + d.toLocaleTimeString('zh-CN', { hour: '2-digit', minute: '2-digit' })
}

const pageUrlMap: Record<string, string> = {
  'index.html': '/',
  'pages/profile.html': '/profile',
  'pages/contact.html': '/contact',
  'pages/changelog.html': '/changelog',
  'pages/games.html': '/games',
  'pages/confession.html': '/extras/confession',
  'pages/moodboard.html': '/extras/moodboard',
  'pages/fortune.html': '/extras/fortune',
  'pages/spicy-meter.html': '/extras/spicy-meter'
}

function historyLink(url?: string): string {
  return (url && pageUrlMap[url]) || ''
}

function initCenter(): void {
  if (!auth.isLoggedIn) return

  // 站内消息跳转支持：/profile?tab=submissions&status=approved|rejected|reviewing
  const qTab = route.query.tab
  if (typeof qTab === 'string' && tabs.some((t) => t.key === qTab)) activeTab.value = qTab
  const qStatus = route.query.status
  if (qTab === 'submissions' && typeof qStatus === 'string') {
    if (qStatus === 'approved') subFilter.value = 'approved'
    else if (qStatus === 'rejected') subFilter.value = 'rejected'
    else if (qStatus === 'reviewing') subFilter.value = 'reviewing'
  }

  loadProfile()
  loadBilling()
  if (activeTab.value === 'submissions') loadSubmissions(true)
}

onMounted(initCenter)
watch(() => auth.isLoggedIn, (loggedIn: boolean) => {
  if (loggedIn) initCenter()
})
watch(activeTab, (tab: string) => {
  if (tab === 'submissions' && !subLoading.value && subItems.value.length === 0) {
    loadSubmissions(true)
  }
})
</script>

<style scoped>
.profile-container {
  max-width: 880px;
  margin: 0 auto;
}

.profile-loading {
  text-align: center;
  color: var(--text-dim);
  padding: 2rem;
}

/* 玻璃感卡片基底 */
.profile-card {
  background: var(--surface);
  background: color-mix(in srgb, var(--surface) 88%, transparent);
  backdrop-filter: blur(10px) saturate(1.15);
  -webkit-backdrop-filter: blur(10px) saturate(1.15);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 2rem;
  margin-bottom: 1.5rem;
  box-shadow: var(--shadow);
}

.card-heading {
  font-size: 1rem;
  font-weight: 700;
  margin: 0 0 0.5rem;
  color: var(--text);
}

.login-hint {
  text-align: center;
}

.login-hint p {
  color: var(--text-dim);
  margin-bottom: 1rem;
}

/* ===== 头部身份区 ===== */
.head-card {
  padding: 1.75rem;
}

.head-wrap {
  display: flex;
  align-items: center;
  gap: 2rem;
  flex-wrap: wrap;
}

.head-identity {
  display: flex;
  align-items: center;
  gap: 1.25rem;
  flex: 1 1 300px;
  min-width: 260px;
}

.profile-avatar {
  width: 84px;
  height: 84px;
  border-radius: 50%;
  background: var(--accent);
  color: var(--accent-ink);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2.1rem;
  font-weight: 900;
  flex-shrink: 0;
  position: relative;
  cursor: pointer;
  overflow: hidden;
  transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.profile-avatar:hover {
  transform: scale(1.05);
  box-shadow: 0 8px 20px rgba(74, 69, 64, 0.18);
}

.profile-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 50%;
}

.avatar-overlay {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  background: rgba(0, 0, 0, 0.45);
  color: var(--bg);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.72rem;
  font-weight: 600;
  opacity: 0;
  transition: opacity 0.3s ease;
}

.profile-avatar:hover .avatar-overlay {
  opacity: 1;
}

.avatar-initial {
  font-size: 2.1rem;
  font-weight: 900;
}

.head-meta {
  min-width: 0;
}

.head-name-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-bottom: 0.2rem;
}

.head-name {
  font-size: 1.35rem;
  font-weight: 800;
  color: var(--text);
  line-height: 1.3;
}

.role-tag {
  font-size: 0.72rem;
  font-weight: 700;
  padding: 0.14rem 0.65rem;
  border-radius: 999px;
  background: var(--accent);
  color: var(--accent-ink);
  white-space: nowrap;
}

.head-handle {
  font-size: 0.85rem;
  color: var(--text-dim);
}

.head-links {
  display: flex;
  flex-wrap: wrap;
  gap: 0.6rem;
  margin-top: 1rem;
}

.head-link {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.86rem;
  font-weight: 600;
  color: var(--text);
  text-decoration: none;
  padding: 0.45rem 0.95rem;
  border-radius: 999px;
  background: var(--bg);
  border: 1px solid var(--border);
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;
}

.head-link:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.head-link-icon {
  color: var(--accent);
}

/* 状态统计卡 */
.stat-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(72px, 1fr));
  gap: 0.65rem;
  flex: 1 1 400px;
}

.stat-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.15rem;
  padding: 0.8rem 0.4rem;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 12px;
  cursor: pointer;
  transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
  font-family: inherit;
}

.stat-card:hover {
  transform: translateY(-2px);
  border-color: var(--accent);
  box-shadow: 0 6px 14px rgba(74, 69, 64, 0.12);
}

.stat-num {
  font-size: 1.3rem;
  font-weight: 800;
  color: var(--text);
  line-height: 1.2;
}

.stat-label {
  font-size: 0.72rem;
  color: var(--text-dim);
  white-space: nowrap;
}

/* ===== Tab 条 ===== */
.profile-tabs {
  display: flex;
  gap: 0.4rem;
  margin-bottom: 1.5rem;
  padding: 0.4rem;
  background: var(--surface);
  background: color-mix(in srgb, var(--surface) 80%, transparent);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
}

.profile-tab {
  flex: 1;
  padding: 0.75rem 1rem;
  border: none;
  border-radius: 10px;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.95rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
  font-family: inherit;
}

.profile-tab:hover {
  color: var(--text);
}

.profile-tab.active {
  background: var(--accent);
  color: var(--accent-ink);
  box-shadow: 0 2px 10px var(--accent-glow);
}

.tab-panel {
  padding-bottom: 1rem;
}

/* ===== 基本资料 / 修改密码（原样式保留） ===== */
.profile-info {
  margin-bottom: 1.5rem;
}

.profile-row {
  display: flex;
  align-items: center;
  padding: 0.8rem 0;
  border-bottom: 1px solid var(--border);
}

.profile-row:last-child {
  border-bottom: none;
}

.profile-label {
  width: 80px;
  flex-shrink: 0;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.profile-value {
  flex: 1;
  font-size: 0.95rem;
  color: var(--text);
}

.profile-value input,
.profile-value textarea {
  width: 100%;
  padding: 0.5rem 0.7rem;
  border-radius: 6px;
  background: var(--bg);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
  font-family: inherit;
}

.profile-value textarea {
  resize: vertical;
  min-height: 54px;
  line-height: 1.6;
}

.profile-value input:focus,
.profile-value textarea:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.profile-count {
  display: block;
  text-align: right;
  font-size: 0.72rem;
  color: var(--text-dim);
  margin-top: 0.2rem;
}

.profile-row--area {
  align-items: flex-start;
}

/* ===== 邮箱验证徽标 + 重发入口 ===== */
.email-line {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.email-line input {
  flex: 1;
  min-width: 0;
}

.email-badge {
  flex-shrink: 0;
  padding: 0.16rem 0.5rem;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 700;
  line-height: 1.7;
  white-space: nowrap;
  border: 1px solid transparent;
}

.email-badge--ok {
  color: #2f7d52;
  background: rgba(47, 125, 82, 0.12);
  border-color: rgba(47, 125, 82, 0.3);
}

.email-badge--warn {
  color: #a5691a;
  background: rgba(197, 138, 42, 0.14);
  border-color: rgba(197, 138, 42, 0.32);
}

.email-badge--none {
  color: var(--text-dim);
  background: var(--surface-hover);
  border-color: var(--border);
}

.email-verify-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 0.5rem;
}

.btn-resend,
.btn-bind {
  padding: 0.35rem 0.8rem;
  border-radius: 6px;
  font-size: 0.8rem;
  cursor: pointer;
  transition: border-color 0.2s, color 0.2s, box-shadow 0.2s, opacity 0.2s;
}

.btn-resend {
  border: 1px solid var(--border);
  background: var(--bg);
  color: var(--text);
}

.btn-resend:hover:not(:disabled) {
  border-color: var(--accent);
  color: var(--accent);
}

.btn-resend:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.btn-bind {
  border: none;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-weight: 700;
}

.btn-bind:hover {
  box-shadow: 0 0 16px var(--accent-glow);
}

@media (max-width: 480px) {
  .email-line {
    flex-direction: column;
    align-items: stretch;
  }

  .email-badge {
    align-self: flex-start;
  }

  .email-verify-actions {
    flex-direction: column;
  }

  .btn-resend,
  .btn-bind {
    width: 100%;
    text-align: center;
  }
}

.profile-value.readonly {
  color: var(--text-dim);
}

.profile-actions,
.password-actions {
  text-align: center;
  margin-top: 1.5rem;
}

.btn-save {
  padding: 0.7rem 2rem;
  border-radius: 8px;
  background: var(--accent);
  color: var(--accent-ink);
  border: none;
  font-weight: 700;
  cursor: pointer;
  font-size: 0.95rem;
  transition: transform 0.2s, box-shadow 0.2s, filter 0.2s;
  font-family: inherit;
}

.btn-save:hover:not(:disabled) {
  filter: brightness(1.05);
  transform: translateY(-1px);
  box-shadow: 0 6px 16px rgba(74, 69, 64, 0.15);
}

.btn-save:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.profile-msg,
.password-msg {
  text-align: center;
  margin-top: 0.75rem;
  font-size: 0.85rem;
  min-height: 20px;
}

.profile-msg.ok,
.password-msg.ok {
  color: #4caf50;
}

.profile-msg.err,
.password-msg.err {
  color: #ff6b6b;
}

.password-card h2 {
  font-size: 1rem;
  font-weight: 700;
  margin: 0 0 1rem;
  color: var(--text);
}

.password-row {
  display: flex;
  align-items: center;
  padding: 0.7rem 0;
  border-bottom: 1px solid var(--border);
}

.password-row:last-of-type {
  border-bottom: none;
}

.password-label {
  width: 80px;
  flex-shrink: 0;
  font-size: 0.85rem;
  color: var(--text-dim);
}

.password-value {
  flex: 1;
}

.password-value input {
  width: 100%;
  padding: 0.5rem 0.7rem;
  border-radius: 6px;
  background: var(--bg);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.password-value input:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.password-hint {
  font-size: 0.78rem;
  color: var(--text-dim);
  margin-top: 0.5rem;
}

/* ===== 浏览记录（原样式保留） ===== */
.history-section {
  margin-bottom: 1rem;
}

.history-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 1rem;
}

.history-title-row h2 {
  font-size: 1.1rem;
  font-weight: 700;
}

.history-count {
  font-size: 0.8rem;
  color: var(--text-dim);
}

.history-list {
  background: var(--surface);
  background: color-mix(in srgb, var(--surface) 88%, transparent);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.25rem;
  box-shadow: var(--shadow);
}

.history-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0.6rem 0;
  border-bottom: 1px solid var(--border);
  font-size: 0.9rem;
}

.history-item:last-child {
  border-bottom: none;
}

.history-item a {
  color: var(--text);
  text-decoration: none;
}

.history-item a:hover {
  color: var(--accent);
}

.history-item .time {
  color: var(--text-dim);
  font-size: 0.8rem;
}

.history-empty {
  text-align: center;
  color: var(--text-dim);
  padding: 1.5rem;
}

/* ===== 我的投稿 ===== */
.submissions-panel {
  background: var(--surface);
  background: color-mix(in srgb, var(--surface) 84%, transparent);
  backdrop-filter: blur(10px) saturate(1.15);
  -webkit-backdrop-filter: blur(10px) saturate(1.15);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.25rem;
  box-shadow: var(--shadow);
}

.sub-toolbar {
  margin-bottom: 1rem;
}

.sub-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.filter-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.4rem 0.85rem;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--bg);
  color: var(--text-dim);
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
  font-family: inherit;
}

.filter-btn:hover {
  border-color: var(--accent);
  color: var(--text);
}

.filter-btn.active {
  background: var(--accent);
  border-color: var(--accent);
  color: var(--accent-ink);
}

.filter-badge {
  min-width: 1.25rem;
  height: 1.25rem;
  padding: 0 0.3rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.7rem;
  font-weight: 700;
}

.filter-btn.active .filter-badge {
  background: rgba(0, 0, 0, 0.16);
  color: inherit;
}

.sub-msg {
  margin: 0 0 0.75rem;
  font-size: 0.85rem;
  text-align: center;
}

.sub-msg.ok {
  color: #2e9e6b;
}

.sub-msg.err {
  color: #c0392b;
}

.sub-loading {
  padding: 2.5rem 0;
}

.sub-empty {
  text-align: center;
  padding: 2.5rem 1rem;
  color: var(--text-dim);
}

.sub-empty-icon {
  display: block;
  font-size: 2.2rem;
  margin-bottom: 0.5rem;
}

.sub-empty-text {
  margin-bottom: 1rem;
}

.sub-empty-btn {
  display: inline-block;
  text-decoration: none;
}

.sub-list {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.sub-row {
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 12px;
  overflow: hidden;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.sub-row:hover {
  border-color: var(--accent);
}

.sub-row.expanded {
  border-color: var(--accent);
  box-shadow: 0 4px 16px var(--accent-glow);
}

.sub-row-main {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 0.9rem 1rem;
  cursor: pointer;
  user-select: none;
}

.sub-cover {
  width: 56px;
  height: 56px;
  border-radius: 10px;
  background: var(--surface-hover);
  border: 1px solid var(--border);
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.sub-cover img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.cover-emoji {
  font-size: 1.5rem;
  line-height: 1;
}

.sub-info {
  flex: 1;
  min-width: 0;
}

.sub-title-line {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  flex-wrap: wrap;
  margin-bottom: 0.2rem;
}

.sub-title {
  font-size: 0.98rem;
  font-weight: 700;
  color: var(--text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 100%;
}

.type-tag {
  flex-shrink: 0;
  font-size: 0.7rem;
  font-weight: 600;
  padding: 0.08rem 0.5rem;
  border-radius: 6px;
  background: var(--surface-hover);
  border: 1px solid var(--border);
  color: var(--text-dim);
}

.sub-status-line {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  flex-wrap: wrap;
}

.sub-time {
  font-size: 0.76rem;
  color: var(--text-dim);
}

.sub-license {
  margin: 0.25rem 0 0;
  font-size: 0.76rem;
  color: var(--text-dim);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sub-reason {
  font-size: 0.76rem;
  color: var(--text-dim);
  margin-top: 0.25rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sub-reason--trash {
  color: #a16207;
  white-space: normal;
  line-height: 1.5;
}

.sub-inreview {
  font-size: 0.78rem;
  color: var(--text-dim);
  white-space: nowrap;
}

/* 状态 chip */
.status-chip {
  font-size: 0.72rem;
  font-weight: 700;
  line-height: 1;
  padding: 0.28rem 0.6rem;
  border-radius: 999px;
  white-space: nowrap;
}

.status-approved {
  background: rgba(46, 158, 107, 0.16);
  color: #2e9e6b;
}

.status-rejected {
  background: rgba(192, 57, 43, 0.14);
  color: #c0392b;
}

.status-manual {
  background: rgba(196, 142, 48, 0.18);
  color: #a16207;
}

.status-pending {
  background: var(--surface-hover);
  color: var(--text-dim);
}

.status-draft {
  background: rgba(196, 142, 48, 0.14);
  color: #8a611a;
}

/* 已下架：琥珀色提示 */
.status-off {
  background: rgba(196, 142, 48, 0.16);
  color: #a16207;
}

html[data-theme='dark'] .status-draft {
  color: #e0b258;
}

html[data-theme='dark'] .status-approved {
  color: #5ad69e;
}

html[data-theme='dark'] .status-rejected {
  color: #ff8a80;
}

html[data-theme='dark'] .status-manual {
  color: #e0b258;
}

/* 行内操作 */
.sub-actions {
  flex-shrink: 0;
  display: flex;
  gap: 0.5rem;
}

.link-btn {
  border: none;
  background: transparent;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  padding: 0.35rem 0.6rem;
  border-radius: 8px;
  transition: background-color 0.2s ease, opacity 0.2s ease;
  font-family: inherit;
  white-space: nowrap;
}

.link-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.view-btn {
  color: #2e9e6b;
}

.view-btn:hover:not(:disabled) {
  background: rgba(46, 158, 107, 0.12);
}

.restore-btn {
  color: #2e9e6b;
}

.restore-btn:hover:not(:disabled) {
  background: rgba(46, 158, 107, 0.12);
}

.edit-btn {
  color: #2e6e9e;
}

.edit-btn:hover:not(:disabled) {
  background: rgba(46, 110, 158, 0.12);
}

.takedown-btn {
  color: #b45309;
}

.takedown-btn:hover:not(:disabled) {
  background: rgba(180, 83, 9, 0.12);
}

.danger-btn {
  color: #c0392b;
}

.danger-btn:hover:not(:disabled) {
  background: rgba(192, 57, 43, 0.12);
}

html[data-theme='dark'] .view-btn {
  color: #5ad69e;
}

html[data-theme='dark'] .restore-btn {
  color: #5ad69e;
}

html[data-theme='dark'] .edit-btn {
  color: #6cb2e8;
}

html[data-theme='dark'] .takedown-btn {
  color: #f0b35a;
}

html[data-theme='dark'] .danger-btn {
  color: #ff8a80;
}

.chevron {
  flex-shrink: 0;
  color: var(--text-dim);
  font-size: 0.9rem;
  transition: transform 0.25s ease;
}

.chevron.open {
  transform: rotate(180deg);
}

/* 展开详情 */
.sub-detail {
  border-top: 1px dashed var(--border);
  background: var(--surface-hover);
  padding: 1rem 1.1rem;
  animation: detail-in 0.22s ease-out;
}

@keyframes detail-in {
  from {
    opacity: 0;
    transform: translateY(-4px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.detail-loading {
  color: var(--text-dim);
  font-size: 0.85rem;
}

.detail-main {
  margin-bottom: 0.8rem;
}

.detail-title-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.4rem;
}

.detail-title {
  font-size: 0.95rem;
  color: var(--text);
}

.detail-desc {
  font-size: 0.85rem;
  color: var(--text);
  line-height: 1.7;
  margin-bottom: 0.4rem;
  word-break: break-word;
  white-space: pre-wrap;
}

.detail-url {
  font-size: 0.85rem;
  color: var(--text-dim);
  margin-bottom: 0.5rem;
  word-break: break-all;
}

.detail-url a {
  color: var(--accent);
  text-decoration: underline;
  text-underline-offset: 3px;
}

.detail-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin-bottom: 0.5rem;
}

.tag-chip {
  font-size: 0.75rem;
  color: var(--accent2);
  background: var(--accent-glow);
  padding: 0.15rem 0.6rem;
  border-radius: 999px;
}

.detail-reason {
  font-size: 0.82rem;
  line-height: 1.6;
  padding: 0.6rem 0.8rem;
  border-radius: 8px;
  background: var(--bg);
  border: 1px solid var(--border);
  word-break: break-word;
}

.reason-approved {
  color: #2e9e6b;
}

.reason-rejected {
  color: #c0392b;
}

.reason-manual {
  color: #a16207;
}

.reason-pending {
  color: var(--text-dim);
}

html[data-theme='dark'] .reason-approved {
  color: #5ad69e;
}

html[data-theme='dark'] .reason-rejected {
  color: #ff8a80;
}

html[data-theme='dark'] .reason-manual {
  color: #e0b258;
}

/* 分页 */
.sub-pager {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  margin-top: 1.1rem;
}

.load-more-btn {
  padding: 0.6rem 2rem;
  border-radius: 999px;
  border: 1px solid var(--accent);
  background: transparent;
  color: var(--accent);
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
  font-family: inherit;
}

.load-more-btn:hover:not(:disabled) {
  background: var(--accent);
  color: var(--accent-ink);
}

.load-more-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.sub-pager-info,
.sub-pager-end {
  font-size: 0.78rem;
  color: var(--text-dim);
}

/* ===== 通用按钮 ===== */
.btn-primary {
  padding: 0.6rem 1.25rem;
  border-radius: 8px;
  background: var(--accent);
  color: var(--accent-ink);
  border: none;
  font-weight: 600;
  cursor: pointer;
  transition: transform 0.2s, box-shadow 0.2s;
  font-family: inherit;
}

.btn-primary:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 16px var(--accent-glow);
}

/* ===== 移动端适配 ===== */
@media (max-width: 768px) {
  .profile-container {
    max-width: 100%;
  }

  .profile-card {
    padding: 1.25rem;
  }

  .head-card {
    padding: 1.25rem;
  }

  .head-wrap {
    flex-direction: column;
    align-items: stretch;
    gap: 1.25rem;
  }

  .head-identity {
    justify-content: center;
    flex-direction: column;
    text-align: center;
  }

  .head-name-row {
    justify-content: center;
  }

  .stat-grid {
    width: 100%;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.4rem;
  }

  .stat-card {
    padding: 0.7rem 0.2rem;
  }

  .stat-num {
    font-size: 1.15rem;
  }

  .stat-label {
    font-size: 0.66rem;
  }

  .profile-tabs {
    gap: 0.25rem;
  }

  .profile-tab {
    padding: 0.65rem 0.3rem;
    font-size: 0.88rem;
  }

  /* 投稿列表卡片贴边 */
  .submissions-panel {
    padding: 0.85rem;
    margin: 0 -4px;
  }

  .sub-row-main {
    flex-wrap: wrap;
    gap: 0.6rem;
    padding: 0.8rem;
  }

  .sub-cover {
    width: 48px;
    height: 48px;
  }

  .sub-info {
    flex: 1 1 200px;
  }

  .sub-title {
    white-space: normal;
  }

  .sub-reason {
    white-space: normal;
  }

  .sub-actions {
    margin-left: auto;
  }

  .filter-btn {
    padding: 0.35rem 0.65rem;
    font-size: 0.8rem;
  }

  .profile-label,
  .password-label {
    width: 72px;
  }

  .history-list {
    padding: 1rem;
  }
}

@media (max-width: 480px) {
  .profile-card {
    padding: 1rem;
    margin-bottom: 1rem;
    border-radius: 14px;
  }

  .head-card {
    padding: 1rem;
  }

  .profile-avatar {
    width: 68px;
    height: 68px;
  }

  .avatar-initial {
    font-size: 1.7rem;
  }

  .head-name {
    font-size: 1.15rem;
  }

  .head-link {
    width: 100%;
    justify-content: center;
    font-size: 0.82rem;
    padding: 0.5rem 0.9rem;
  }

  /* 统计卡改为 2 列，避免数字拥挤 */
  .stat-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
  }

  .stat-card {
    padding: 0.65rem 0.3rem;
  }

  .stat-num {
    font-size: 1.05rem;
  }

  .profile-tabs {
    flex-wrap: nowrap;
    padding: 0.3rem;
    margin-bottom: 1rem;
  }

  .profile-tab {
    padding: 0.6rem 0.2rem;
    font-size: 0.82rem;
  }

  .submissions-panel {
    padding: 0.7rem;
    margin: 0 -6px;
    border-radius: 14px;
  }

  .sub-filters {
    gap: 0.35rem;
  }

  .filter-btn {
    padding: 0.3rem 0.55rem;
    font-size: 0.76rem;
  }

  .filter-badge {
    min-width: 1.1rem;
    height: 1.1rem;
    font-size: 0.66rem;
  }

  .sub-list {
    gap: 0.6rem;
  }

  .sub-row-main {
    padding: 0.7rem;
    gap: 0.5rem;
  }

  .sub-cover {
    width: 42px;
    height: 42px;
  }

  .sub-info {
    flex: 1 1 100%;
    order: 2;
  }

  .sub-cover {
    order: 1;
  }

  .chevron {
    order: 1;
    margin-left: auto;
  }

  .sub-actions {
    order: 3;
    flex: 1 1 100%;
    margin-left: 0;
    flex-wrap: wrap;
    gap: 0.35rem;
    border-top: 1px dashed var(--border);
    padding-top: 0.5rem;
  }

  .link-btn {
    flex: 1 1 auto;
    text-align: center;
    padding: 0.4rem 0.5rem;
    font-size: 0.78rem;
    border: 1px solid var(--border);
  }

  .sub-inreview {
    flex: 1 1 100%;
    text-align: center;
    padding: 0.3rem 0;
  }

  .sub-title {
    font-size: 0.92rem;
  }

  .sub-detail {
    padding: 0.8rem 0.85rem;
  }

  .detail-desc,
  .detail-url,
  .detail-reason {
    font-size: 0.82rem;
  }

  .load-more-btn {
    width: 100%;
    padding: 0.6rem 1rem;
    font-size: 0.86rem;
  }

  .profile-row,
  .password-row {
    flex-direction: column;
    align-items: stretch;
    gap: 0.35rem;
  }

  .profile-row--area {
    align-items: stretch;
  }

  .profile-label,
  .password-label {
    width: auto;
  }

  .profile-value input,
  .profile-value textarea,
  .password-value input {
    font-size: 0.9rem;
  }

  .btn-save {
    width: 100%;
    padding: 0.7rem 1rem;
  }

  .history-item {
    font-size: 0.86rem;
    gap: 0.5rem;
  }
}

/* ===== 彻底删除强确认弹层（Teleport 到 body） ===== */
.purge-mask {
  position: fixed;
  inset: 0;
  z-index: 3000;
  background: rgba(10, 12, 16, 0.55);
  -webkit-backdrop-filter: blur(4px);
  backdrop-filter: blur(4px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}

.purge-modal {
  width: min(440px, 100%);
  max-height: calc(100vh - 40px);
  overflow-y: auto;
  background: var(--surface, #fff);
  color: var(--text, #1a1a1a);
  border: 1px solid rgba(214, 69, 65, 0.4);
  border-radius: 16px;
  box-shadow: 0 24px 60px -16px rgba(0, 0, 0, 0.4);
  animation: purge-pop 0.22s ease-out;
}

@keyframes purge-pop {
  from {
    opacity: 0;
    transform: translateY(10px) scale(0.97);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.purge-fade-enter-active,
.purge-fade-leave-active {
  transition: opacity 0.2s ease;
}

.purge-fade-enter-active .purge-modal,
.purge-fade-leave-active .purge-modal {
  transition: transform 0.2s ease, opacity 0.2s ease;
}

.purge-fade-enter-from,
.purge-fade-leave-to {
  opacity: 0;
}

.purge-fade-enter-from .purge-modal,
.purge-fade-leave-to .purge-modal {
  transform: translateY(10px) scale(0.97);
}

.purge-head {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 1.1rem 1.25rem 0.9rem;
  border-bottom: 1px solid var(--border, #eee);
}

.purge-warn-icon {
  font-size: 1.3rem;
  line-height: 1;
}

.purge-title {
  margin: 0;
  font-size: 1.05rem;
  font-weight: 800;
  color: var(--text, #1a1a1a);
}

.purge-body {
  padding: 1rem 1.25rem;
}

.purge-desc {
  margin: 0 0 0.7rem;
  font-size: 0.92rem;
  line-height: 1.7;
  color: var(--text, #1a1a1a);
}

.purge-strong {
  color: #d64541;
  font-weight: 800;
}

.purge-name {
  color: var(--text, #1a1a1a);
  word-break: break-all;
}

.purge-effects {
  margin: 0 0 0.7rem;
  padding-left: 1.2rem;
  font-size: 0.86rem;
  line-height: 1.9;
  color: var(--text-dim, #777);
}

.purge-effects strong {
  color: var(--text, #1a1a1a);
}

.purge-tip {
  margin: 0 0 0.8rem;
  font-size: 0.86rem;
  color: #d64541;
}

.purge-tip b {
  font-weight: 800;
}

.purge-input-row {
  display: block;
}

.purge-input-label {
  display: block;
  margin-bottom: 0.4rem;
  font-size: 0.84rem;
  color: var(--text-dim, #777);
}

.purge-input {
  width: 100%;
  box-sizing: border-box;
  padding: 0.55rem 0.7rem;
  border-radius: 10px;
  border: 1px solid var(--border, #ddd);
  background: var(--bg, #fafafa);
  color: var(--text, #1a1a1a);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.purge-input:focus {
  border-color: #d64541;
  box-shadow: 0 0 0 3px rgba(214, 69, 65, 0.16);
}

.purge-foot {
  display: flex;
  justify-content: flex-end;
  gap: 0.6rem;
  padding: 0.9rem 1.25rem 1.15rem;
}

.purge-btn-cancel,
.purge-btn-confirm {
  padding: 0.55rem 1.15rem;
  border-radius: 10px;
  border: none;
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
  transition: opacity 0.2s, background-color 0.2s, transform 0.1s;
}

.purge-btn-cancel {
  background: var(--surface-hover, #eee);
  color: var(--text-dim, #777);
}

.purge-btn-cancel:hover:not(:disabled) {
  background: var(--border, #ddd);
}

.purge-btn-confirm {
  background: #c8c8c8;
  color: #fff;
  cursor: not-allowed;
}

.purge-btn-confirm.active {
  background: #d64541;
  cursor: pointer;
}

.purge-btn-confirm.active:hover:not(:disabled) {
  background: #b93632;
}

.purge-btn-confirm:active:not(:disabled) {
  transform: translateY(1px);
}

.purge-btn-cancel:disabled,
.purge-btn-confirm:disabled {
  opacity: 0.65;
}

/* ===== 彻底删除弹层：小屏适配（置于样式末尾以覆盖上方基础规则） ===== */
@media (max-width: 480px) {
  .purge-mask {
    padding: 0.75rem;
  }

  .purge-modal {
    width: 100%;
    border-radius: 14px;
  }

  .purge-head {
    padding: 0.9rem 1rem 0.75rem;
  }

  .purge-body {
    padding: 0.85rem 1rem;
  }

  .purge-title {
    font-size: 0.98rem;
  }

  .purge-desc,
  .purge-effects,
  .purge-tip {
    font-size: 0.84rem;
  }

  .purge-input {
    font-size: 0.9rem;
  }

  .purge-foot {
    flex-direction: column-reverse;
    gap: 0.5rem;
    padding: 0.75rem 1rem 1rem;
  }

  .purge-btn-cancel,
  .purge-btn-confirm {
    width: 100%;
    padding: 0.6rem 1rem;
  }
}

/* ---------- 极光玻璃皮肤 ---------- */
.profile-card {
  border: 1px solid var(--glass-line);
  border-radius: 20px;
  background: var(--glass-bg-soft);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 26px 60px -50px rgba(0, 0, 0, 0.9);
}

.card-heading {
  letter-spacing: -0.01em;
}

/* 头像：外圈极光环，交代"这是谁"的视觉落点 */
.profile-avatar {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow:
    0 0 0 1px color-mix(in srgb, var(--accent) 45%, transparent),
    0 18px 40px -22px color-mix(in srgb, var(--accent) 85%, transparent);
}

.profile-avatar:hover {
  box-shadow:
    0 0 0 1px color-mix(in srgb, var(--accent) 65%, transparent),
    0 20px 44px -20px color-mix(in srgb, var(--accent) 95%, transparent);
}

/* 数据格：小玻璃块，数字走渐变 */
.stat-card {
  background: var(--glass-bg-soft);
  border: 1px solid var(--glass-line);
  border-radius: 14px;
  transition:
    border-color var(--dur-base) var(--ease-out),
    background-color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out),
    transform var(--dur-base) var(--ease-spring);
}

.stat-card:hover {
  border-color: color-mix(in srgb, var(--accent) 48%, transparent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  box-shadow: 0 12px 28px -20px color-mix(in srgb, var(--accent) 90%, transparent);
}

.stat-num {
  font-size: 1.45rem;
  letter-spacing: -0.02em;
  background: linear-gradient(120deg, var(--accent), var(--accent2));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.stat-label {
  color: var(--text-3);
}

/* Tab 条：整条做成玻璃胶囊，选中项用渐变 */
.profile-tabs {
  border: 1px solid var(--glass-line);
  border-radius: 999px;
  background: var(--glass-bg-soft);
  padding: 0.3rem;
  box-shadow: inset 0 1px 0 var(--glass-highlight);
}

.profile-tab {
  border-radius: 999px;
  transition:
    background-color var(--dur-base) var(--ease-out),
    color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out);
}

.profile-tab.active {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  box-shadow: 0 12px 26px -18px color-mix(in srgb, var(--accent) 95%, transparent);
}

.profile-row {
  border-bottom: 1px solid var(--line);
}

.profile-label {
  color: var(--text-3);
}

.profile-value input,
.profile-value textarea {
  border: 1px solid var(--glass-line);
  border-radius: 10px;
  background: color-mix(in srgb, var(--surface) 62%, transparent);
  transition: border-color var(--dur-base) var(--ease-out), box-shadow var(--dur-base) var(--ease-out);
}

.profile-value input:focus,
.profile-value textarea:focus {
  border-color: color-mix(in srgb, var(--accent) 62%, transparent);
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--accent) 12%, transparent);
}

/* 彻底删除弹层：跟着玻璃体系走，但保留危险语义的红色 */
.purge-modal {
  border-radius: 20px;
  border: 1px solid var(--glass-line);
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(24px) saturate(160%);
  backdrop-filter: blur(24px) saturate(160%);
  box-shadow: 0 50px 90px -50px rgba(0, 0, 0, 0.95);
}

.purge-input {
  border: 1px solid var(--glass-line);
  border-radius: 12px;
  background: color-mix(in srgb, var(--surface) 62%, transparent);
}
</style>
