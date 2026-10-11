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
                <div class="head-handle" v-if="profile.username">@{{ profile.username }}</div>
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
              <router-link class="btn-primary sub-empty-btn" to="/upload">去投稿</router-link>
            </div>

            <!-- 列表 -->
            <div v-else class="sub-list">
              <div
                v-for="row in subItems"
                :key="row.id"
                class="sub-row"
                :class="{ expanded: expandedId === row.id }"
              >
                <!-- 行主体：点击展开 -->
                <div
                  class="sub-row-main"
                  role="button"
                  tabindex="0"
                  :aria-expanded="expandedId === row.id ? 'true' : 'false'"
                  @click="toggleExpand(row)"
                  @keydown.enter.prevent="toggleExpand(row)"
                  @keydown.space.prevent="toggleExpand(row)"
                >
                  <div class="sub-cover">
                    <img v-if="isImg(row.cover)" :src="row.cover" :alt="row.title" loading="lazy" decoding="async" />
                    <span v-else-if="row.cover" class="cover-emoji">{{ row.cover }}</span>
                    <span v-else class="cover-emoji">🎨</span>
                  </div>

                  <div class="sub-info">
                    <div class="sub-title-line">
                      <span class="sub-title">{{ row.title }}</span>
                      <span class="type-tag">{{ row.type === 'artwork' ? '作品' : '外链' }}</span>
                    </div>
                    <div class="sub-status-line">
                      <span class="status-chip" :class="statusChipClass(row)">{{ statusLabel(row) }}</span>
                      <span class="sub-time">{{ formatTime(row.created_at) }}</span>
                    </div>
                    <p v-if="row.review_reason && (row.status === 'rejected' || row.status === 'manual' || row.status === 'pending' || row.status === 'draft')" class="sub-reason">
                      {{ row.review_reason }}
                    </p>
                    <p v-if="row.status === 'approved' && row.offline" class="sub-reason sub-reason--trash">
                      已下架：可「重新上架」免审恢复，或「编辑」修改后再投审核，「删除」进入回收站草稿。
                    </p>
                    <p v-if="row.status === 'draft' && row.trashed_at" class="sub-reason sub-reason--trash">
                      回收站草稿：点击「重新编辑」复用内容再次提交审核，通过后同步更新作品；或「彻底删除」。超期自动清理。
                    </p>
                  </div>

                  <div class="sub-actions" @click.stop>
                    <!-- 已上架（展示中）：查看 / 编辑(重审后原地更新) / 下架 -->
                    <template v-if="row.status === 'approved' && !row.offline">
                      <button
                        type="button"
                        class="link-btn view-btn"
                        :disabled="viewBusyId === row.id"
                        @click="viewPublished(row)"
                      >
                        {{ viewBusyId === row.id ? '跳转中...' : '查看' }}
                      </button>
                      <button
                        type="button"
                        class="link-btn edit-btn"
                        @click="editDraft(row)"
                      >
                        编辑
                      </button>
                      <button
                        type="button"
                        class="link-btn takedown-btn"
                        :disabled="actingRow === row.id"
                        @click="confirmTakeDown(row)"
                      >
                        {{ actingRow === row.id ? '处理中...' : '下架' }}
                      </button>
                    </template>

                    <!-- 已下架：重新上架(免审) / 编辑 / 删除(进回收站) -->
                    <template v-else-if="row.status === 'approved' && row.offline">
                      <button
                        type="button"
                        class="link-btn restore-btn"
                        :disabled="actingRow === row.id"
                        @click="republishRow(row)"
                      >
                        {{ actingRow === row.id ? '处理中...' : '重新上架' }}
                      </button>
                      <button
                        type="button"
                        class="link-btn edit-btn"
                        @click="editDraft(row)"
                      >
                        编辑
                      </button>
                      <button
                        type="button"
                        class="link-btn danger-btn"
                        :disabled="removingId === row.id"
                        @click="confirmRemove(row)"
                      >
                        {{ removingId === row.id ? '处理中...' : '删除' }}
                      </button>
                    </template>

                    <!-- 回收站草稿：重新编辑 / 彻底删除 -->
                    <template v-else-if="row.status === 'draft'">
                      <button
                        type="button"
                        class="link-btn edit-btn"
                        :disabled="editingBusyId === row.id"
                        @click="editDraft(row)"
                      >
                        重新编辑
                      </button>
                      <button
                        type="button"
                        class="link-btn danger-btn"
                        :disabled="actingRow === row.id"
                        @click="openPurgeConfirm(row)"
                      >
                        彻底删除
                      </button>
                    </template>

                    <!-- 被驳回：编辑重投 -->
                    <template v-else-if="row.status === 'rejected'">
                      <button
                        type="button"
                        class="link-btn edit-btn"
                        :disabled="editingBusyId === row.id"
                        @click="editDraft(row)"
                      >
                        编辑重投
                      </button>
                      <button
                        type="button"
                        class="link-btn danger-btn"
                        :disabled="removingId === row.id"
                        @click="confirmRemove(row)"
                      >
                        {{ removingId === row.id ? '处理中...' : '删除' }}
                      </button>
                    </template>

                    <!-- 审核中：无操作 -->
                    <span v-else class="sub-inreview">审核中…</span>
                  </div>

                  <span class="chevron" :class="{ open: expandedId === row.id }" aria-hidden="true">▾</span>
                </div>

                <!-- 展开详情 -->
                <div v-if="expandedId === row.id" class="sub-detail">
                  <p v-if="detailLoadingId === row.id" class="detail-loading">详情加载中...</p>
                  <template v-else>
                    <template v-if="subDetails[row.id]">
                      <div class="detail-main">
                        <div class="detail-title-row">
                          <strong class="detail-title">{{ detailTitle(row) }}</strong>
                          <span class="type-tag">{{ row.type === 'artwork' ? '作品' : '外链' }}</span>
                        </div>
                        <p class="detail-desc">{{ detailDesc(row) || '（暂无简介）' }}</p>

                        <template v-if="row.type === 'mini' && detailUrl(row)">
                          <p class="detail-url">
                            外链：
                            <a :href="detailUrl(row)" target="_blank" rel="noopener noreferrer">{{ detailUrl(row) }}</a>
                          </p>
                        </template>

                        <div v-if="detailTags(row).length" class="detail-tags">
                          <span v-for="(t, i) in detailTags(row)" :key="i" class="tag-chip">#{{ t }}</span>
                        </div>
                      </div>

                      <p class="detail-reason" :class="'reason-' + (STATUS_TEXT[subDetails[row.id].status || row.status] ? (subDetails[row.id].status || row.status) : 'pending')">
                        {{ fullReason(row) }}
                      </p>
                    </template>
                    <p v-else class="detail-loading">暂无详情</p>
                  </template>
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

    <!-- 彻底删除强确认弹层 -->
    <Teleport to="body">
      <transition name="purge-fade">
        <div v-if="purgeTarget" class="purge-mask" @click.self="closePurgeConfirm">
          <div class="purge-modal" role="dialog" aria-modal="true" aria-label="彻底删除确认">
            <div class="purge-head">
              <span class="purge-warn-icon" aria-hidden="true">⚠️</span>
              <h3 class="purge-title">真的要彻底删除吗？</h3>
            </div>

            <div class="purge-body">
              <p class="purge-desc">
                即将<span class="purge-strong">永久删除</span>投稿
                <strong class="purge-name">「{{ purgeTarget.title }}」</strong>。
              </p>
              <ul class="purge-effects">
                <li>投稿记录将从回收站中<strong>彻底移除</strong>，无法再恢复或重新编辑；</li>
                <li>已上传的<strong>图片与附件文件</strong>会被物理删除；</li>
                <li>关联的点赞 / 收藏 / 评论数据也会一并清除。</li>
              </ul>
              <p class="purge-tip">此操作<b>不可撤销</b>，请确认后继续。</p>

              <label class="purge-input-row">
                <span class="purge-input-label">请输入「彻底删除」以确认：</span>
                <input
                  v-model="purgeConfirmText"
                  type="text"
                  class="purge-input"
                  placeholder="彻底删除"
                  :disabled="purgeBusy"
                  @keyup.enter="doPurge"
                />
              </label>
            </div>

            <div class="purge-foot">
              <button type="button" class="purge-btn-cancel" :disabled="purgeBusy" @click="closePurgeConfirm">
                取消
              </button>
              <button
                type="button"
                class="purge-btn-confirm"
                :disabled="purgeConfirmText.trim() !== '彻底删除' || purgeBusy"
                :class="{ active: purgeConfirmText.trim() === '彻底删除' }"
                @click="doPurge"
              >
                {{ purgeBusy ? '删除中…' : '确认彻底删除' }}
              </button>
            </div>
          </div>
        </div>
      </transition>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth.js'
import { useProfileApi } from '@/api/profile.js'
import { useAuthApi } from '@/api/auth.js'
import { useSubmissionsApi } from '@/api/submissions.js'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { fetchProfile, fetchHistory, updateProfile, changePassword: apiChangePassword, uploadAvatar: apiUploadAvatar } = useProfileApi()
const { sendVerifyEmail } = useAuthApi()
const submissionsApi = useSubmissionsApi()

const profile = ref({})
const form = ref({ nickname: '', bio: '', phone: '', email: '' })
const history = ref([])
const loading = ref(false)
const saving = ref(false)
const changingPwd = ref(false)
const avatarInput = ref(null)

const profileMsg = ref('')
const profileMsgType = ref('')
const pwdMsg = ref('')
const pwdMsgType = ref('')
const sendingVerify = ref(false)

/* ===== 邮箱验证徽标（D3）===== */
const emailVerifiedFlag = computed(() => Number(profile.value.email_verified) === 1)
const emailExemptFlag = computed(() => Number(profile.value.email_verify_exempt) === 1)
const hasEmailValue = computed(() => !!(profile.value.email || '').trim())

const emailStatusText = computed(() => {
  if (!hasEmailValue.value) return '未绑定'
  return (emailExemptFlag.value || emailVerifiedFlag.value) ? '已验证' : '未验证'
})

const emailBadgeClass = computed(() => {
  if (!hasEmailValue.value) return 'email-badge--none'
  return (emailExemptFlag.value || emailVerifiedFlag.value) ? 'email-badge--ok' : 'email-badge--warn'
})

// 已绑定但未验证：展示重发按钮与「去验证」入口
const showResendVerify = computed(
  () => hasEmailValue.value && !emailExemptFlag.value && !emailVerifiedFlag.value
)

async function resendVerify() {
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

function goBindEmail() {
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
const roleLabels = {
  super_admin: '超级管理员',
  admin: '管理员',
  backend: '运营',
  observer: '观察员',
  member: '成员',
  user: '成员'
}

const displayName = computed(() => profile.value.nickname || profile.value.username || '陆筒用户')

const roleText = computed(() => {
  const r = profile.value.role || auth.user?.role || ''
  return roleLabels[r] || (r ? String(r) : '')
})

const initial = computed(() => {
  const name = profile.value.nickname || profile.value.username || ''
  return name.charAt(0).toUpperCase()
})

const avatarSrc = computed(() => {
  const avatar = profile.value.avatar
  if (!avatar) return ''
  if (avatar.startsWith('/') || avatar.startsWith('http')) return avatar
  if (avatar.includes('/')) return '/' + avatar
  return '/uploads/avatars/' + avatar
})

/* ===== 我的投稿：状态 ===== */
const PAGE_SIZE = 8
const subItems = ref([])
const subTotal = ref(0)
const subPage = ref(1)
const subFilter = ref('all')
const subLoading = ref(false)
const subLoadingMore = ref(false)
const subCounts = ref({ all: 0, approved: 0, reviewing: 0, rejected: 0, draft: 0 })
const expandedId = ref(null)
const subDetails = ref({})
const detailLoadingId = ref(null)
const removingId = ref(null)
const actingRow = ref(null)
const editingBusyId = ref(null)
const viewBusyId = ref(null)
const subMsg = ref('')
const subMsgType = ref('')

const FILTERS = [
  { key: 'all', label: '全部', countKey: 'all' },
  { key: 'reviewing', label: '审核中', countKey: 'reviewing' },
  { key: 'approved', label: '已通过', countKey: 'approved' },
  { key: 'rejected', label: '被驳回', countKey: 'rejected' },
  { key: 'draft', label: '回收站', countKey: 'draft' }
]

const statCards = [
  { key: 'all', label: '我的投稿' },
  { key: 'reviewing', label: '审核中' },
  { key: 'approved', label: '已通过' },
  { key: 'rejected', label: '被驳回' }
]

const STATUS_TEXT = { approved: '已通过', rejected: '已驳回', manual: '待人工', pending: '审核中', draft: '回收站草稿' }

const hasMore = computed(() => subItems.value.length < subTotal.value)

const subEmptyText = computed(() => {
  const map = {
    all: '还没有任何投稿，去创作页投稿吧~',
    reviewing: '暂无审核中的投稿',
    approved: '暂无已通过的投稿',
    rejected: '暂无被驳回的投稿',
    draft: '回收站是空的'
  }
  return map[subFilter.value] || map.all
})

function setSubMsg(text, type) {
  subMsg.value = text
  subMsgType.value = type
}

function isImg(v) {
  return typeof v === 'string' && (v.startsWith('/uploads/') || v.startsWith('http'))
}

function statusText(s) {
  return STATUS_TEXT[s] || s || '未知'
}

/* 状态展示（approved 区分 上架中 / 已下架） */
function statusLabel(row) {
  if (row.status === 'approved') return row.offline ? '已下架' : '已上架'
  return STATUS_TEXT[row.status] || row.status || '未知'
}

function statusChipClass(row) {
  if (row.status === 'approved') return row.offline ? 'status-off' : 'status-approved'
  return 'status-' + row.status
}

/* 单页请求（reviewing = pending + manual 双查合并，对齐后端 counts 口径） */
async function requestSubPage(page) {
  if (subFilter.value === 'reviewing') {
    const [p, m] = await Promise.all([
      submissionsApi.myList({ status: 'pending', page, per_page: PAGE_SIZE }),
      submissionsApi.myList({ status: 'manual', page, per_page: PAGE_SIZE })
    ])
    const counts = (p && p.counts) || (m && m.counts) || subCounts.value
    if (counts) subCounts.value = counts
    const map = new Map()
    ;(p && p.items || []).forEach((i) => map.set(i.id, i))
    ;(m && m.items || []).forEach((i) => map.set(i.id, i))
    return {
      items: [...map.values()].sort((a, b) => b.id - a.id),
      total: (p && p.total || 0) + (m && m.total || 0)
    }
  }

  const params = { page, per_page: PAGE_SIZE }
  if (subFilter.value === 'approved') params.status = 'approved'
  if (subFilter.value === 'rejected') params.status = 'rejected'
  if (subFilter.value === 'draft') params.status = 'draft'
  const res = await submissionsApi.myList(params)
  if (res && res.counts) subCounts.value = res.counts
  return { items: (res && res.items) || [], total: (res && res.total) || 0 }
}

async function loadSubmissions(reset = true) {
  if (!auth.isLoggedIn) return
  if (reset) {
    subPage.value = 1
    subItems.value = []
    subTotal.value = 0
    expandedId.value = null
    subLoading.value = true
  } else {
    subLoadingMore.value = true
  }
  try {
    const { items, total } = await requestSubPage(subPage.value)
    if (reset) {
      subItems.value = items
    } else {
      const map = new Map()
      subItems.value.forEach((i) => map.set(i.id, i))
      items.forEach((i) => map.set(i.id, i))
      subItems.value = [...map.values()].sort((a, b) => b.id - a.id)
    }
    subTotal.value = total
  } catch (e) {
    setSubMsg('投稿加载失败，请稍后重试', 'err')
  } finally {
    subLoading.value = false
    subLoadingMore.value = false
  }
}

function selectStatus(key) {
  if (subFilter.value === key) return
  subFilter.value = key
  loadSubmissions(true)
}

function goStat(key) {
  activeTab.value = 'submissions'
  if (subFilter.value !== key) {
    subFilter.value = key
    loadSubmissions(true)
  }
}

async function loadMore() {
  if (subLoading.value || subLoadingMore.value || !hasMore.value) return
  subPage.value += 1
  await loadSubmissions(false)
}

/* 展开 / 收起详情 */
function toggleExpand(row) {
  if (expandedId.value === row.id) {
    expandedId.value = null
    return
  }
  expandedId.value = row.id
  if (!subDetails.value[row.id] && detailLoadingId.value !== row.id) {
    expandDetail(row)
  }
}

async function expandDetail(row) {
  detailLoadingId.value = row.id
  try {
    const res = await submissionsApi.detail(row.id)
    if (res && res.ok) {
      subDetails.value = { ...subDetails.value, [row.id]: res.item || {} }
    } else {
      subDetails.value = { ...subDetails.value, [row.id]: null }
      setSubMsg((res && res.msg) || '详情加载失败', 'err')
    }
  } catch (e) {
    subDetails.value = { ...subDetails.value, [row.id]: null }
    setSubMsg('详情加载失败', 'err')
  } finally {
    detailLoadingId.value = null
  }
}

/* 已通过 → 跳转已发布内容 */
async function viewPublished(row) {
  viewBusyId.value = row.id
  try {
    let d = subDetails.value[row.id]
    if (!d) {
      const res = await submissionsApi.detail(row.id)
      if (!res || !res.ok) {
        setSubMsg((res && res.msg) || '获取发布信息失败', 'err')
        return
      }
      d = res.item || {}
      subDetails.value = { ...subDetails.value, [row.id]: d }
    }
    const item = d || {}
    const payload = (item.payload && typeof item.payload === 'object') ? item.payload : {}
    const ref = item.result_ref || payload.result_ref || ''
    const rid = item.result_id || payload.result_id
    if (ref === 'artwork' && rid) {
      router.push('/artwork/' + rid)
    } else {
      router.push('/extras')
    }
  } finally {
    viewBusyId.value = null
  }
}

/* 删除投稿 → 移入回收站草稿（15 天内可恢复，过期自动清除） */
async function confirmRemove(row) {
  const sure = window.confirm('确认删除投稿「' + row.title + '」？将移入回收站草稿；可在个人中心重新编辑再投审核，或彻底删除。')
  if (!sure) return
  removingId.value = row.id
  try {
    const res = await submissionsApi.remove(row.id)
    if (res && res.ok) {
      setSubMsg(res.msg || '已移入回收站草稿', 'ok')
      if (expandedId.value === row.id) expandedId.value = null
      await loadSubmissions(true)
    } else {
      setSubMsg((res && res.msg) || '删除失败', 'err')
    }
  } catch (e) {
    setSubMsg('删除失败，请稍后重试', 'err')
  } finally {
    removingId.value = null
  }
}

/* 用户下架已上架作品：作品隐藏（可从作品集消失），记录仍为「已通过-已下架」状态 */
async function confirmTakeDown(row) {
  const sure = window.confirm('下架投稿「' + row.title + '」？作品将从画廊隐藏；可随时「重新上架」免审恢复，或「编辑」修改后再投审核。')
  if (!sure) return
  actingRow.value = row.id
  try {
    const res = await submissionsApi.takedown(row.id)
    if (res && res.ok) {
      setSubMsg(res.msg || '已下架', 'ok')
      if (expandedId.value === row.id) expandedId.value = null
      await loadSubmissions(true)
    } else {
      setSubMsg((res && res.msg) || '下架失败', 'err')
    }
  } catch (e) {
    setSubMsg('下架失败，请稍后重试', 'err')
  } finally {
    actingRow.value = null
  }
}

/* 已下架内容免审重新上架 */
async function republishRow(row) {
  actingRow.value = row.id
  try {
    const res = await submissionsApi.republish(row.id)
    if (res && res.ok) {
      setSubMsg(res.msg || '已重新上架', 'ok')
      await loadSubmissions(true)
    } else {
      setSubMsg((res && res.msg) || '重新上架失败', 'err')
    }
  } catch (e) {
    setSubMsg('重新上架失败，请稍后重试', 'err')
  } finally {
    actingRow.value = null
  }
}

/* ===== 回收站「彻底删除」强确认弹层 ===== */
const purgeTarget = ref(null) // { id, title, type }
const purgeConfirmText = ref('')
const purgeBusy = ref(false)

function openPurgeConfirm(row) {
  purgeTarget.value = { id: row.id, title: row.title, type: row.type }
  purgeConfirmText.value = ''
  purgeBusy.value = false
}

function closePurgeConfirm() {
  if (purgeBusy.value) return
  purgeTarget.value = null
  purgeConfirmText.value = ''
}

/* 必须输入「彻底删除」才能执行，避免误触 */
async function doPurge() {
  const target = purgeTarget.value
  if (!target || purgeBusy.value) return
  if (purgeConfirmText.value.trim() !== '彻底删除') return
  purgeBusy.value = true
  actingRow.value = target.id
  try {
    const res = await submissionsApi.purge(target.id)
    if (res && res.ok) {
      setSubMsg(res.msg || '已彻底删除', 'ok')
      if (expandedId.value === target.id) expandedId.value = null
      purgeTarget.value = null
      purgeConfirmText.value = ''
      await loadSubmissions(true)
    } else {
      setSubMsg((res && res.msg) || '删除失败', 'err')
    }
  } catch (e) {
    setSubMsg('删除失败，请稍后重试', 'err')
  } finally {
    purgeBusy.value = false
    actingRow.value = null
  }
}

/* 草稿/被驳回内容：跳转投稿页复用原始内容，重新编辑并提交审核 */
async function editDraft(row) {
  editingBusyId.value = row.id
  try {
    let d = subDetails.value[row.id]
    if (!d) {
      const res = await submissionsApi.detail(row.id)
      if (!res || !res.ok) {
        setSubMsg((res && res.msg) || '获取投稿内容失败', 'err')
        return
      }
      d = res.item || {}
      subDetails.value = { ...subDetails.value, [row.id]: d }
    }
    // 详情接口的 payload 已解码为对象挂在 item 上
    const raw = d.payload || {}
    const p = raw && typeof raw === 'object' ? raw : {}
    const q = { type: row.type }
    if (row.type === 'artwork') {
      q.title = p.title || ''
      q.category = p.category || ''
      q.description = p.description || ''
      q.content = p.content || ''
      q.tags = Array.isArray(p.tags) ? p.tags.join(',') : ''
      q.image_urls = Array.isArray(p.image_urls) ? p.image_urls.join(',') : ''
      q.file_url = p.file_url || ''
    } else {
      q.name = p.name || ''
      q.url = p.url || ''
      q.description = p.description || ''
      q.icon = p.icon || ''
    }
    // 复用原 submission 记录（编辑提交走 resubmit：审核通过后同步更新原作品）
    q.edit = row.id
    router.push({ path: '/upload', query: q })
  } catch (e) {
    setSubMsg('跳转编辑失败，请稍后重试', 'err')
  } finally {
    editingBusyId.value = null
  }
}

/* 展开详情取值 */
function detailTitle(row) {
  const d = subDetails.value[row.id]
  const p = d && d.payload ? d.payload : {}
  return p.title || p.name || row.title
}

function detailDesc(row) {
  const d = subDetails.value[row.id]
  const p = d && d.payload ? d.payload : {}
  return p.description || p.content || ''
}

function detailUrl(row) {
  const d = subDetails.value[row.id]
  const p = d && d.payload ? d.payload : {}
  return p.url || ''
}

function detailTags(row) {
  const d = subDetails.value[row.id]
  const p = d && d.payload ? d.payload : {}
  return Array.isArray(p.tags) ? p.tags : []
}

function fullReason(row) {
  const d = subDetails.value[row.id]
  const status = (d && d.status) || row.status
  const r = (d && (d.review_reason || (d.ai_result && d.ai_result.reason))) || row.review_reason || ''
  if (status === 'approved') return r || '该投稿已通过审核并发布'
  if (status === 'manual') return r || '内容等待人工审核，请耐心等待'
  if (status === 'rejected') return r || '未通过审核，可删除后重新投稿'
  return r || '内容审核中，请稍后刷新查看结果'
}

/* ===== 原个人中心：资料 / 密码 / 浏览记录 ===== */
function openLogin() {
  router.push({ query: { ...route.query, action: 'login' } })
}

function setProfileMsg(text, type) {
  profileMsg.value = text
  profileMsgType.value = type
}

function setPwdMsg(text, type) {
  pwdMsg.value = text
  pwdMsgType.value = type
}

async function loadProfile() {
  if (!auth.isLoggedIn) return
  loading.value = true
  const [pr, hr] = await Promise.all([fetchProfile(), fetchHistory()])
  loading.value = false

  if (pr.ok) {
    profile.value = pr.user || {}
    form.value = {
      nickname: profile.value.nickname || '',
      bio: profile.value.bio || '',
      phone: profile.value.phone || '',
      email: profile.value.email || ''
    }
    // 同步更新全局用户状态
    auth.setUser({ ...auth.user, ...profile.value })
  } else {
    setProfileMsg(pr.message || '加载失败', 'err')
  }

  if (hr.ok) {
    history.value = hr.history || []
  }
}

async function saveProfile() {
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
    auth.setUser({ ...auth.user, ...profile.value })
    // 改邮箱会强制重置验证状态并自动重发验证邮件：重新拉取以刷新徽标与按钮
    if (res.email_changed) await loadProfile()
  } else {
    setProfileMsg(res.message || '保存失败', 'err')
  }
}

async function changePassword() {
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

function selectAvatar() {
  avatarInput.value?.click()
}

async function uploadAvatar() {
  const file = avatarInput.value.files[0]
  if (!file) return

  if (file.size > 2 * 1024 * 1024) {
    setProfileMsg('文件不能超过 2MB', 'err')
    avatarInput.value.value = ''
    return
  }

  const res = await apiUploadAvatar(file)
  avatarInput.value.value = ''

  if (res.ok) {
    profile.value.avatar = res.avatar
    auth.setUser({ ...auth.user, avatar: res.avatar })
    setProfileMsg('头像上传成功', 'ok')
  } else {
    setProfileMsg(res.message || '上传失败', 'err')
  }
}

function formatTime(value) {
  if (!value) return ''
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  const diff = Date.now() - d.getTime()
  if (diff < 60000) return '刚刚'
  if (diff < 3600000) return Math.floor(diff / 60000) + '分钟前'
  if (diff < 86400000) return Math.floor(diff / 3600000) + '小时前'
  return d.toLocaleDateString('zh-CN') + ' ' + d.toLocaleTimeString('zh-CN', { hour: '2-digit', minute: '2-digit' })
}

const pageUrlMap = {
  'index.html': '/',
  'pages/profile.html': '/profile',
  'pages/gallery.html': '/gallery',
  'pages/contact.html': '/contact',
  'pages/changelog.html': '/changelog',
  'pages/games.html': '/games',
  'pages/confession.html': '/extras/confession',
  'pages/moodboard.html': '/extras/moodboard',
  'pages/fortune.html': '/extras/fortune',
  'pages/spicy-meter.html': '/extras/spicy-meter'
}

function historyLink(url) {
  return pageUrlMap[url] || null
}

function initCenter() {
  if (!auth.isLoggedIn) return

  // 站内消息跳转支持：/profile?tab=submissions&status=draft|approved|rejected|reviewing
  const qTab = route.query.tab
  if (qTab && tabs.some((t) => t.key === qTab)) activeTab.value = qTab
  const qStatus = route.query.status
  if (qTab === 'submissions') {
    if (qStatus === 'draft') subFilter.value = 'draft'
    else if (qStatus === 'approved') subFilter.value = 'approved'
    else if (qStatus === 'rejected') subFilter.value = 'rejected'
    else if (qStatus === 'reviewing') subFilter.value = 'reviewing'
  }

  loadProfile()
  if (activeTab.value === 'submissions') loadSubmissions(true)
}

onMounted(initCenter)
watch(() => auth.isLoggedIn, (loggedIn) => {
  if (loggedIn) initCenter()
})
watch(activeTab, (tab) => {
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
</style>
