<template>
  <div class="upload-view">
    <section class="hero">
      <h1>投稿中心</h1>
      <p>作品经 AI+人工审核后上架画廊；小页面审核通过后出现在「小小众页面」</p>
      <!-- 内容外发告知（2026-10-15）：投稿人对「图片会不会离开本站」应有明确预期 -->
      <p class="hero-privacy">
        投稿的<strong>文字</strong>会进入 AI 安全审核；投稿的<strong>图片默认只在本站服务器本地检查</strong>，
        仅在审核员点击「生成简介 / 标签」时才会上传至第三方 AI 服务商处理。
        <router-link to="/privacy">查看内容与隐私说明</router-link>
      </p>
      <router-link to="/" class="btn-home">返回首页</router-link>
    </section>

    <!-- 未登录门禁 -->
    <section v-if="!auth.isLoggedIn" class="gate-card fx-card">
      <p class="gate-icon">🔐</p>
      <h2>登录后即可投稿</h2>
      <p class="gate-text">投稿前需要先登录陆筒工作室账号，投稿记录可在个人中心查看。</p>
      <button type="button" class="btn-primary" @click="goLogin">去登录</button>
    </section>

    <template v-else>
      <!-- Tab 切换 -->
      <div class="tabs" role="tablist" aria-label="投稿类型">
        <button
          v-for="t in TYPE_TABS"
          :key="t.value"
          type="button"
          role="tab"
          class="tab"
          :class="{ active: activeType === t.value }"
          :aria-selected="String(activeType === t.value)"
          @click="switchType(t.value)"
        >{{ t.label }}</button>
      </div>

      <p v-if="editingHint" class="edit-mode-hint">✏️ {{ editingHint }}</p>

      <!-- 审核结果横幅（常驻到下次编辑 / 切 Tab） -->
      <section
        v-if="submitResult"
        ref="submitResultEl"
        class="result-banner"
        :class="'result--' + submitResult.kind"
        role="status"
      >
        <template v-if="submitResult.kind === 'approved'">
          <p class="result-title">审核通过，内容已发布</p>
          <router-link to="/profile" class="result-link">去个人中心查看 →</router-link>
        </template>
        <template v-else-if="submitResult.kind === 'rejected'">
          <p class="result-title">未通过审核</p>
          <p class="result-reason">{{ submitResult.reason || '内容不符合平台规范' }}</p>
        </template>
        <template v-else-if="submitResult.kind === 'manual'">
          <p class="result-title">已进入人工审核</p>
          <p class="result-reason">预计 24 小时内处理，请稍后在个人中心查看结果。</p>
        </template>
        <template v-else>
          <p class="result-title">提交失败</p>
          <p class="result-reason">{{ submitResult.msg || '请稍后重试' }}</p>
        </template>
      </section>

      <p v-if="formError" class="form-error" role="alert">{{ formError }}</p>

      <!-- 作品投稿表单 -->
      <section v-show="activeType === 'artwork'" class="form-card fx-card">
        <h2 class="card-title">作品投稿</h2>

        <!-- 图片上传区 -->
        <div class="field">
          <div class="field-head">
            <label class="field-label req">作品图片</label>
            <span class="field-count">已上传 {{ images.length }}/6 张</span>
          </div>
          <div class="drop-zone">
            <div class="drop-actions">
              <label
                class="btn-ghost btn-file"
                :class="{ disabled: canAddImages === false }"
              >
                选择图片
                <input
                  class="file-hidden"
                  type="file"
                  accept="image/jpeg,image/png,image/gif,image/webp"
                  multiple
                  :disabled="canAddImages === false"
                  @change="onPickArtImages"
                />
              </label>
              <button
                type="button"
                class="btn-ghost"
                :disabled="uploading || waitUploadCount === 0"
                @click="startUpload"
              >开始上传</button>
              <span v-if="uploading" class="upload-progress">上传中 {{ uploadDoneCount }}/{{ uploadTotal }}</span>
              <span v-else-if="waitUploadCount > 0" class="upload-hint">有 {{ waitUploadCount }} 张待上传</span>
              <span v-else-if="imgTip" class="upload-hint">{{ imgTip }}</span>
            </div>
            <p class="drop-tip">支持 jpg / png / gif / webp，单张 ≤ 8MB，最多 6 张；提交前请先上传完毕</p>
            <!-- 端侧预检（P0-15）：结果在浏览器本地算出，图片未上传 -->
            <p v-if="localReport" class="local-check" role="status">
              <span class="local-check__tag">端侧预检 · 图片未上传</span> {{ localReport }}
            </p>
          </div>

          <!-- 本地预览缩略图 -->
          <div v-if="pending.length" class="thumb-grid">
            <div v-for="it in pending" :key="it.uid" class="thumb" :class="{ 'is-fail': it.state === 'fail' }" :title="it.local ? (it.local.tip || '端侧预检通过') : ''">
              <img :src="it.preview" :alt="'待上传图片 ' + it.name" decoding="async" />
              <span v-if="it.local && it.local.level === 'warn'" class="thumb-local" aria-label="端侧预检有提示" :title="it.local.tip">!</span>
              <span v-if="it.state === 'wait'" class="thumb-badge">待上传</span>
              <span v-else-if="it.state === 'uploading'" class="thumb-badge is-up">上传中</span>
              <span v-else-if="it.state === 'fail'" class="thumb-badge is-fail">失败</span>
              <span v-else class="thumb-badge is-ok">已传</span>
              <button
                type="button"
                class="thumb-del"
                :disabled="uploading"
                aria-label="移除该图片"
                @click="removePending(it.uid)"
              >×</button>
            </div>
          </div>
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label">作品附件（选填）</label>
          </div>
          <div class="drop-zone zip-zone">
            <div class="drop-actions">
              <template v-if="!artZip.url">
                <label class="btn-ghost btn-file" :class="{ disabled: zipUploading }">
                  选择 ZIP 文件
                  <input
                    class="file-hidden"
                    type="file"
                    accept=".zip,application/zip,application/x-zip-compressed"
                    :disabled="zipUploading"
                    @change="onPickZip"
                  />
                </label>
                <span class="upload-hint">源文件 / 工程包等，≤ 50MB；需通过审核后可见</span>
              </template>
              <template v-else>
                <span class="zip-name">📦 {{ artZip.name }}</span>
                <button type="button" class="btn-ghost" :disabled="zipUploading" @click="removeZip">移除附件</button>
              </template>
              <span v-if="zipTip" class="zone-tip">{{ zipTip }}</span>
            </div>
          </div>
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label req" for="art-title">标题</label>
            <span class="field-count">{{ artForm.title.length }}/100</span>
          </div>
          <input
            id="art-title"
            v-model="artForm.title"
            type="text"
            maxlength="100"
            placeholder="给作品起个名字"
            @input="markEdited"
          />
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label req" for="art-category">分类</label>
            <span class="field-count">来自后台「分类管理」</span>
          </div>
          <select id="art-category" v-model="artForm.category" @change="markEdited">
            <option value="" disabled>请选择分类</option>
            <option v-for="c in categoryOptions" :key="c" :value="c">{{ c }}</option>
          </select>
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label" for="art-desc">简介</label>
            <span class="field-count">{{ artForm.description.length }}/2000</span>
          </div>
          <textarea
            id="art-desc"
            v-model="artForm.description"
            rows="3"
            maxlength="2000"
            placeholder="简单介绍一下这幅作品（创作思路、背景故事等）"
            @input="markEdited"
          ></textarea>
          <!-- P0-9 语音输入：不支持的浏览器自动隐藏 -->
          <div v-if="voiceSupported" class="field-voice">
            <span v-if="voiceError" class="voice-err">{{ voiceError }}</span>
            <button
              type="button"
              class="btn-voice"
              :class="{ 'is-listening': voiceListening }"
              :aria-pressed="voiceListening"
              :aria-label="voiceListening ? '停止语音输入' : '语音输入简介'"
              @click="onVoiceDesc"
            >
              <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="9" y="2" width="6" height="12" rx="3" />
                <path d="M5 10a7 7 0 0 0 14 0" />
                <line x1="12" y1="19" x2="12" y2="22" />
              </svg>
              <span>{{ voiceListening ? '正在聆听…' : '语音输入' }}</span>
            </button>
          </div>
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label" for="art-content">内容</label>
            <span class="field-count">可选 · {{ artForm.content.length }}/20000</span>
          </div>
          <textarea
            id="art-content"
            v-model="artForm.content"
            rows="5"
            maxlength="20000"
            placeholder="支持多行图文描述，可进一步介绍作品细节"
            @input="markEdited"
          ></textarea>
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label" for="art-tags">标签</label>
            <span class="field-count">{{ tagOptions.length ? '点选常用标签，或用逗号自行添加' : '用逗号分隔，如 赛博,机甲' }}</span>
          </div>
          <input
            id="art-tags"
            v-model="artForm.tags"
            type="text"
            placeholder="标签用逗号分隔，如 赛博,机甲"
            @input="markEdited"
          />
          <!-- 常用标签来自后台「标签管理」的规范池，与作品集筛选共用同一套词表 -->
          <div v-if="tagOptions.length" class="tag-picks">
            <button
              v-for="t in tagOptions"
              :key="t.name"
              type="button"
              class="tag-pick"
              :class="{ 'is-on': pickedTags.includes(t.name) }"
              @click="toggleTag(t.name)"
            >
              <span class="tag-pick__name">{{ t.name }}</span>
              <span v-if="t.count" class="tag-pick__count">{{ t.count }}</span>
            </button>
          </div>
        </div>

        <button
          type="button"
          class="btn-primary btn-submit"
          :disabled="submitting || uploading"
          @click="handleSubmit"
        >{{ submitting ? 'AI 安全审核中…约几秒' : (editingId ? '保存修改并提交审核' : '提交审核') }}</button>
      </section>

      <!-- 外链小页面表单 -->
      <section v-show="activeType === 'mini'" class="form-card fx-card">
        <h2 class="card-title">外链小页面</h2>

        <!-- 当前图标预览 -->
        <div class="field">
          <div class="field-head">
            <label class="field-label">当前图标</label>
          </div>
          <div class="icon-preview">
            <img v-if="isImageIcon(miniForm.icon)" :src="miniForm.icon" alt="页面图标预览" decoding="async" />
            <span v-else class="icon-preview-emoji">{{ miniForm.icon || '🔗' }}</span>
          </div>

          <div class="emoji-row" aria-label="选择 emoji 图标">
            <button
              v-for="e in EMOJI_ICONS"
              :key="e"
              type="button"
              class="emoji-btn"
              :class="{ active: miniForm.icon === e }"
              @click="pickEmoji(e)"
            >{{ e }}</button>
          </div>

          <div class="icon-upload-row">
            <label class="btn-ghost btn-file">
              <span v-if="iconUploading">上传中…</span>
              <span v-else>上传图标图</span>
              <input
                class="file-hidden"
                type="file"
                accept="image/png,image/jpeg,image/webp"
                :disabled="iconUploading"
                @change="onPickIcon"
              />
            </label>
            <span class="upload-hint">png / jpg / webp，单张 ≤ 1MB</span>
          </div>
          <p v-if="iconTip" class="zone-tip">{{ iconTip }}</p>
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label req" for="mini-name">名称</label>
            <span class="field-count">{{ miniForm.name.length }}/50</span>
          </div>
          <input
            id="mini-name"
            v-model="miniForm.name"
            type="text"
            maxlength="50"
            placeholder="小页面名称，如 每日一筒"
            @input="markEdited"
          />
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label req" for="mini-url">网址</label>
          </div>
          <input
            id="mini-url"
            v-model="miniForm.url"
            type="url"
            placeholder="https://example.com/"
            @input="markEdited"
          />
        </div>

        <div class="field">
          <div class="field-head">
            <label class="field-label" for="mini-desc">简介</label>
            <span class="field-count">{{ miniForm.description.length }}/120</span>
          </div>
          <textarea
            id="mini-desc"
            v-model="miniForm.description"
            rows="3"
            maxlength="120"
            placeholder="一句话介绍这个小页面"
            @input="markEdited"
          ></textarea>
        </div>

        <button
          type="button"
          class="btn-primary btn-submit"
          :disabled="submitting || iconUploading"
          @click="handleSubmit"
        >{{ submitting ? 'AI 安全审核中…约几秒' : (editingId ? '保存修改并提交审核' : '提交审核') }}</button>
      </section>

      <p class="legal-note">请勿提交色情、赌博、毒品及其他违法内容，违规投稿将被拒绝并记录；含图作品将由人工复核后决定是否上架。</p>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useSubmissionsApi } from '@/api/submissions'
import { useArtworkApi } from '@/api/artworks.js'
import { useVoiceInput } from '@/composables/useVoiceInput'
import { analyzeImageFile } from '@/utils/imageLocalCheck.js'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const api = useSubmissionsApi()
const { getTaxonomy } = useArtworkApi()

// P0-9 语音输入（Web Speech API）：把语音实时转写进作品简介，零后端成本
const {
  supported: voiceSupported,
  listening: voiceListening,
  error: voiceError,
  toggle: toggleVoice
} = useVoiceInput('zh-CN')

function onVoiceDesc() {
  toggleVoice(artForm.value.description, (text) => {
    artForm.value.description = text.slice(0, 2000)
    markEdited()
  })
}

// 打开登录弹窗（与 NavBar 同机制）
function goLogin() {
  router.push({ query: { ...route.query, action: 'login' } })
}

/* ---------- 类型 / 常量 ---------- */
const TYPE_TABS = [
  { value: 'artwork', label: '作品投稿' },
  { value: 'mini', label: '外链小页面' }
]

/* 分类与标签的可选项统一来自后台管理（artwork_categories.json / artwork_tags.json），
   不再在前端写死一份，避免「后台加了、投稿页选不到」。下面两个常量只作接口不可用时的兜底。 */
const DEFAULT_CATEGORIES = ['插画', 'CG 插画', '像素画', '摄影', '设计', 'AI 创作', '手绘', '其他']
const MAX_TAG_PICKS = 24
const EMOJI_ICONS = ['🎯', '🀄', '🎮', '🎨', '🌙', '🍀', '✨', '🔥', '📌', '💎']

const IMAGE_MIME = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']
const ICON_MIME = ['image/png', 'image/jpeg', 'image/webp']
const MAX_IMAGES = 6
const MAX_IMAGE_SIZE = 8 * 1024 * 1024
const MAX_ICON_SIZE = 1 * 1024 * 1024
const MAX_ZIP_SIZE = 50 * 1024 * 1024

/* ---------- 基础状态 ---------- */
const activeType = ref(route.query.type === 'mini' ? 'mini' : 'artwork')
const submitResult = ref(null)
const submitResultEl = ref(null)
const formError = ref('')

const artForm = ref({ title: '', category: '', description: '', content: '', tags: '' })
const miniForm = ref({ name: '', url: '', description: '', icon: '' })

/* ---------- 分类 / 标签选项：与后台管理同一份数据源 ---------- */
const categoryOptions = ref([...DEFAULT_CATEGORIES])
const tagOptions = ref([])

// 当前输入框里已选的标签（用于点亮常用标签按钮）
const pickedTags = computed(() => parseTags(artForm.value.tags))

/**
 * 载入后台维护的分类与标签。
 * 接口异常时保留兜底分类，保证投稿流程不被阻断。
 */
async function loadTaxonomy() {
  try {
    const res = await getTaxonomy()
    if (!res?.success) return
    const cats = res.data?.categories || []
    const pickable = Array.isArray(cats) ? cats.filter((c) => String(c).trim() !== '') : []
    if (pickable.length) {
      // 编辑重投时原分类可能已被后台删除，补进列表避免下拉框显示为空
      const current = artForm.value.category
      if (current && !pickable.includes(current)) pickable.unshift(current)
      categoryOptions.value = pickable
    }
    const tagList = res.data?.tags || []
    tagOptions.value = (Array.isArray(tagList) ? tagList : [])
      .filter((t) => t && String(t.name || '').trim() !== '')
      .slice(0, MAX_TAG_PICKS)
  } catch {
    // 静默降级：沿用兜底分类，用户仍可用逗号手填标签
  }
}

/** 点选常用标签：已选则取消，未选则追加到输入框 */
function toggleTag(name) {
  const list = parseTags(artForm.value.tags)
  const idx = list.indexOf(name)
  if (idx >= 0) list.splice(idx, 1)
  else list.push(name)
  artForm.value.tags = list.join(', ')
  markEdited()
}

const pending = ref([]) // { uid, name, file, preview, state: 'wait'|'uploading'|'done'|'fail' }
const images = ref([]) // 新上传成功的图片 URL
const reusedUrlSet = ref(new Set()) // 编辑重投沿用的已发布原图 URL
let uidSeq = 0

const uploading = ref(false)
const uploadTotal = ref(0)
const uploadDoneCount = ref(0)
const imgTip = ref('')

// —— 端侧预检（P0-15）：选图后在浏览器本地评估尺寸/长宽比/清晰度，图片不上传 ——
// 属于「隐私敏感 + 高频低价」任务，按端云分工留在端侧；生成/规划才交给云端。
async function runLocalCheck(items) {
  for (const it of items) {
    if (it.local) continue
    try {
      it.local = await analyzeImageFile(it.file)
    } catch (e) {
      it.local = { level: 'warn', tip: '本地预检失败（不影响上传）' }
    }
  }
}

const localReport = computed(() => {
  const done = pending.value.filter((it) => it.local)
  if (!done.length) return ''
  const warn = done.filter((it) => it.local.level === 'warn')
  if (!warn.length) return `${done.length} 张已完成本地预检：尺寸与清晰度正常`
  const detail = warn.slice(0, 2).map((it) => it.local.tip).filter(Boolean).join('；')
  return `${done.length} 张本地预检：${warn.length} 张需留意 — ${detail}`
})

const iconUploading = ref(false)
const iconTip = ref('')

const zipUploading = ref(false)
const zipTip = ref('')
const artZip = ref({ name: '', url: '' }) // 已上传附件

const submitting = ref(false)

/* 编辑模式：query.edit 指向要更新重审的投稿记录 */
const editingId = Number(route.query.edit) || 0
const editingHint = editingId > 0 ? '正在编辑已有内容：提交后重新审核，通过后将同步更新原作品（不会产生重复内容）' : ''

/* 从「编辑重投」入口带入的原内容（profile → /upload?type=&title=...） */
function applyPrefill() {
  const q = route.query
  if (q.type === 'mini') {
    miniForm.value = {
      name: String(q.name || ''),
      url: String(q.url || ''),
      description: String(q.description || ''),
      icon: String(q.icon || '🔗')
    }
  } else if (q.type === 'artwork') {
    artForm.value = {
      title: String(q.title || ''),
      category: String(q.category || ''),
      description: String(q.description || ''),
      content: String(q.content || ''),
      tags: String(q.tags || '')
    }
    // 原内容带入（编辑重投）：已发布原图仅作参考展示，不入本次提交队列
    const urls = String(q.image_urls || '')
      .split(',')
      .map((s) => s.trim())
      .filter(Boolean)
    if (urls.length) {
      pending.value = urls.map((u, i) => ({
        uid: ++uidSeq,
        name: '原图 ' + (i + 1) + '（发布中将沿用该图，可删除后重传替换）',
        file: null,
        preview: u,
        url: u,
        state: 'done',
        reuse: true
      }))
      reusedUrlSet.value = new Set(urls)
      imgTip.value = '已带入 ' + urls.length + ' 张已发布原图，编辑重投将直接沿用（也可删除后重新上传）'
    }
    if (q.file_url) artZip.value = { name: '已上传附件（沿用）', url: String(q.file_url) }
  }
}

const canAddImages = computed(() => pending.value.length < MAX_IMAGES)
const waitUploadCount = computed(() => pending.value.filter((p) => p.state === 'wait').length)

function isImageIcon(v) {
  if (!v || typeof v !== 'string') return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

function markEdited() {
  submitResult.value = null
  formError.value = ''
}

function switchType(t) {
  if (activeType.value === t) return
  activeType.value = t
  markEdited()
  imgTip.value = ''
  iconTip.value = ''
  zipTip.value = ''
}

// 路由 query.type 变化时跟随（如从导航携带 ?type=mini 进入 /upload）
watch(
  () => route.query.type,
  (v) => {
    if (v === 'artwork' || v === 'mini') switchType(v)
  }
)

onMounted(() => {
  applyPrefill()
  // 预填之后再拉分类/标签，才能把「原分类已被后台删除」的情况补进下拉框
  loadTaxonomy()
  if (!auth.user) auth.checkSession()
})

onBeforeUnmount(() => {
  pending.value.forEach((p) => {
    if (p.preview) URL.revokeObjectURL(p.preview)
  })
})

/* ---------- 作品图片上传 ---------- */
function onPickArtImages(e) {
  const files = Array.from(e.target.files || [])
  e.target.value = '' // 允许重复选择同一文件
  markEdited()
  if (!files.length) return

  const space = MAX_IMAGES - pending.value.length
  if (space <= 0) {
    imgTip.value = '最多上传 6 张，请先删除部分图片再选择'
    return
  }
  const take = files.slice(0, space)
  if (files.length > space) {
    imgTip.value = `最多 6 张，已忽略 ${files.length - space} 个多余文件`
  }

  let skipped = 0
  let addedCount = 0
  take.forEach((file) => {
    if (!IMAGE_MIME.includes(file.type) || file.size > MAX_IMAGE_SIZE) {
      skipped += 1
      return
    }
    pending.value.push({
      uid: ++uidSeq,
      name: file.name,
      file,
      preview: URL.createObjectURL(file),
      state: 'wait',
      // 端侧预检结果（P0-15）：选图后在浏览器本地算出，图片不经过网络
      local: null
    })
    addedCount += 1
  })
  // 关键：push 进去的是**原始对象**，而 `pending.value[i]` 才是响应式代理。
  // 必须用 slice 取回代理引用再赋值，否则 `it.local = …` 绕过代理、不触发更新
  // （表现为：缩略图正常但预检结果永远不显示）。
  if (addedCount) runLocalCheck(pending.value.slice(-addedCount))
  if (skipped > 0) {
    const base = `已跳过 ${skipped} 个不符合要求的文件（支持 jpg/png/gif/webp，≤ 8MB）`
    imgTip.value = imgTip.value ? `${imgTip.value}；${base}` : base
  }
  imgTip.value = imgTip.value || ''
}

function removePending(uid) {
  const idx = pending.value.findIndex((p) => p.uid === uid)
  if (idx === -1 || uploading.value) return
  const item = pending.value[idx]
  if (item.state === 'done' && item.url) {
    if (item.reuse) {
      const set = new Set(reusedUrlSet.value)
      set.delete(item.url)
      reusedUrlSet.value = set
    } else {
      const i = images.value.indexOf(item.url)
      if (i !== -1) images.value.splice(i, 1)
    }
  }
  pending.value.splice(idx, 1)
  if (item.preview) URL.revokeObjectURL(item.preview)
  markEdited()
}

async function startUpload() {
  if (uploading.value) return
  const todo = pending.value.filter((p) => p.state === 'wait')
  if (!todo.length) return
  markEdited()

  uploading.value = true
  uploadTotal.value = todo.length
  uploadDoneCount.value = 0
  imgTip.value = ''

  let okCount = 0
  let failCount = 0
  for (let i = 0; i < todo.length; i++) {
    const item = todo[i]
    item.state = 'uploading'
    try {
      const res = await api.uploadImage(item.file)
      if (res.ok && res.url) {
        item.state = 'done'
        item.url = res.url
        images.value.push(res.url)
        okCount += 1
      } else {
        item.state = 'fail'
        failCount += 1
        imgTip.value = res.msg || res.message || '上传失败，可重试或移除该图'
      }
    } catch (err) {
      item.state = 'fail'
      failCount += 1
      imgTip.value = '上传失败（网络异常），可重试或移除该图'
    }
    uploadDoneCount.value = i + 1
  }

  uploading.value = false
  uploadDoneCount.value = 0
  if (okCount && !failCount) imgTip.value = `全部 ${okCount} 张上传完成`
  else if (okCount && failCount) imgTip.value = `${okCount} 张成功，${failCount} 张失败，可重新点击开始上传重试失败项`
}

/* ---------- 小页面图标 ---------- */
function pickEmoji(e) {
  markEdited()
  miniForm.value.icon = e
  iconTip.value = ''
}

async function onPickIcon(e) {
  const file = e.target.files && e.target.files[0]
  e.target.value = ''
  markEdited()
  if (!file) return
  if (!ICON_MIME.includes(file.type) || file.size > MAX_ICON_SIZE) {
    iconTip.value = '图标需为 png / jpg / webp 且 ≤ 1MB'
    return
  }
  iconUploading.value = true
  iconTip.value = ''
  try {
    const res = await api.uploadImage(file)
    if (res.ok && res.url) {
      miniForm.value.icon = res.url
      iconTip.value = '图标上传成功'
    } else {
      iconTip.value = res.msg || res.message || '图标上传失败，请重试'
    }
  } catch (err) {
    iconTip.value = '图标上传失败（网络异常），请重试'
  } finally {
    iconUploading.value = false
  }
}

/* ---------- 作品附件 ZIP ---------- */
async function onPickZip(e) {
  const file = e.target.files && e.target.files[0]
  e.target.value = ''
  markEdited()
  if (!file) return
  if (!/\.zip$/i.test(file.name)) {
    zipTip.value = '附件仅支持 .zip 格式'
    return
  }
  if (file.size > MAX_ZIP_SIZE) {
    zipTip.value = '压缩包不能超过 50MB'
    return
  }
  zipUploading.value = true
  zipTip.value = ''
  try {
    const res = await api.uploadImage(file, 'zip')
    if (res.ok && res.url) {
      artZip.value = { name: file.name, url: res.url }
      zipTip.value = '附件上传成功，提交后进入审核'
    } else {
      zipTip.value = res.msg || res.message || '附件上传失败，请重试'
    }
  } catch (err) {
    zipTip.value = '附件上传失败（网络异常），请重试'
  } finally {
    zipUploading.value = false
  }
}

function removeZip() {
  artZip.value = { name: '', url: '' }
  zipTip.value = ''
  markEdited()
}

/* ---------- 提交 ---------- */
function parseTags(raw) {
  return raw
    .split(/[,，]/)
    .map((s) => s.trim())
    .filter(Boolean)
}

function scrollToSubmitResult() {
  nextTick(() => {
    const el = submitResultEl.value
    if (el) {
      requestAnimationFrame(() => {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' })
      })
    }
  })
}

function resetArtForm() {
  pending.value.forEach((p) => {
    if (p.preview) URL.revokeObjectURL(p.preview)
  })
  pending.value = []
  images.value = []
  reusedUrlSet.value = new Set()
  artForm.value = { title: '', category: '', description: '', content: '', tags: '' }
  artZip.value = { name: '', url: '' }
  imgTip.value = ''
  zipTip.value = ''
}

function resetMiniForm() {
  miniForm.value = { name: '', url: '', description: '', icon: '' }
  iconTip.value = ''
}

async function handleSubmit() {
  if (submitting.value || uploading.value || iconUploading.value) return
  formError.value = ''
  submitResult.value = null

  const isArtwork = activeType.value === 'artwork'
  let payload = {}

  if (isArtwork) {
    const title = artForm.value.title.trim()
    if (!title) {
      formError.value = '请填写作品标题'
      return
    }
    if (!artForm.value.category) {
      formError.value = '请选择作品分类'
      return
    }
    if (pending.value.some((p) => p.state === 'wait')) {
      formError.value = '还有图片未上传，请先点击「开始上传」'
      return
    }
    if (!images.value.length && reusedUrlSet.value.size === 0) {
      formError.value = '请至少上传 1 张作品图片'
      return
    }
    payload = {
      title,
      category: artForm.value.category,
      description: artForm.value.description.trim(),
      content: artForm.value.content.trim(),
      tags: parseTags(artForm.value.tags),
      image_urls: images.value.slice(),
      reuse_urls: [...reusedUrlSet.value],
      file_url: artZip.value.url || ''
    }
  } else {
    const name = miniForm.value.name.trim()
    const url = miniForm.value.url.trim()
    if (!name) {
      formError.value = '请填写小页面名称'
      return
    }
    if (!url) {
      formError.value = '请填写小页面网址'
      return
    }
    if (!/^https?:\/\//i.test(url)) {
      formError.value = '网址需以 http(s):// 开头'
      return
    }
    payload = {
      name,
      description: miniForm.value.description.trim(),
      url,
      icon: miniForm.value.icon
    }
  }

  submitting.value = true
  try {
    const isEdit = editingId > 0
    const res = isEdit
      ? await api.resubmit(editingId, activeType.value, payload)
      : await api.submit(activeType.value, payload)
    if (!res.ok) {
      submitResult.value = { kind: 'error', msg: res.msg || res.message || '提交失败，请稍后重试' }
    } else {
      const status = res.status
      if (status === 'approved') {
        submitResult.value = { kind: 'approved' }
      } else if (status === 'rejected') {
        submitResult.value = { kind: 'rejected', reason: res.reason || res.msg || '' }
      } else if (status === 'manual') {
        submitResult.value = { kind: 'manual' }
      } else {
        submitResult.value = { kind: 'error', msg: res.msg || res.message || '已受理，请稍后到个人中心查看审核状态' }
      }
      // 新投稿提交成功后清空表单；编辑重投保留现场供查看结果
      if (!isEdit) {
        if (isArtwork) resetArtForm()
        else resetMiniForm()
      }
    }
  } catch (err) {
    submitResult.value = { kind: 'error', msg: '网络异常，请稍后重试' }
  } finally {
    submitting.value = false
    scrollToSubmitResult()
  }
}
</script>

<style scoped>
.upload-view {
  max-width: 760px;
  margin: 0 auto;
}

/* === Hero（对齐 ExtrasView） === */
.hero {
  text-align: center;
  padding: 4rem 1rem 2rem;
}

.hero h1 {
  font-size: 2.5rem;
  margin-bottom: 1rem;
}

.hero p {
  font-size: 1.05rem;
  color: var(--text-dim);
  max-width: 560px;
  margin: 0 auto 2rem;
}

/* 内容外发告知：比主副标题更小、更紧，靠近主副标题而不是喧宾夺主。
   选择器写 .hero .hero-privacy（而非 .hero-privacy）：后者特异性低于 .hero p，
   会被主副标题与移动端媒体查询里的 .hero p 规则盖掉（故不需要 !important）。 */
.hero .hero-privacy {
  font-size: 0.86rem;
  line-height: 1.75;
  max-width: 620px;
  margin: -0.8rem auto 1.8rem;
  opacity: 0.9;
}

.hero .hero-privacy strong {
  color: var(--text);
}

.hero .hero-privacy a {
  color: var(--accent);
  text-decoration: none;
  white-space: nowrap;
}

.hero .hero-privacy a:hover {
  text-decoration: underline;
}

.btn-home {
  display: inline-block;
  padding: 0.75rem 1.5rem;
  background: var(--accent);
  color: var(--accent-ink);
  text-decoration: none;
  border-radius: var(--radius);
  font-weight: 600;
  transition: filter var(--dur-base) var(--ease-soft);
}

.btn-home:hover {
  filter: brightness(1.1);
}

/* === 登录门禁 === */
.gate-card {
  max-width: 420px;
  margin: 0 auto;
  text-align: center;
  padding: 2.5rem 2rem;
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: var(--radius);
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
  margin-bottom: 4rem;
}

.gate-icon {
  font-size: 2.4rem;
  margin-bottom: 0.75rem;
}

.gate-card h2 {
  font-size: 1.3rem;
  margin-bottom: 0.5rem;
}

.gate-text {
  font-size: 0.9rem;
  color: var(--text-dim);
  margin-bottom: 1.5rem;
}

/* === Tab === */
.tabs {
  display: flex;
  gap: 0.4rem;
  justify-content: center;
  margin-bottom: 1.5rem;
  padding: 0.3rem;
  width: fit-content;
  margin-left: auto;
  margin-right: auto;
  background: color-mix(in srgb, var(--surface) 60%, transparent);
  border: 1px solid var(--border);
  border-radius: 999px;
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
}

.tab {
  border: none;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.95rem;
  font-weight: 500;
  padding: 0.5rem 1.4rem;
  border-radius: 999px;
  cursor: pointer;
  transition:
    background var(--dur-base) var(--ease-soft),
    color var(--dur-base) var(--ease-soft);
  font-family: inherit;
}

.tab.active {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-weight: 600;
}

.tab:hover:not(.active) {
  color: var(--accent);
}

/* === 结果横幅 === */
.result-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.5rem 1rem;
  padding: 0.9rem 1.2rem;
  border-radius: var(--radius);
  margin-bottom: 1rem;
  border: 1px solid;
}

.result-title {
  font-weight: 600;
}

.result-reason {
  flex-basis: 100%;
  font-size: 0.9rem;
  color: var(--text-dim);
}

.result-link {
  font-weight: 600;
  color: inherit;
  text-decoration: underline;
  text-underline-offset: 3px;
}

.result--ok {
  background: color-mix(in srgb, #2f9e63 14%, transparent);
  border-color: color-mix(in srgb, #2f9e63 45%, var(--border));
  color: #1f6e44;
}

.result--rejected {
  background: color-mix(in srgb, #d64541 12%, transparent);
  border-color: color-mix(in srgb, #d64541 45%, var(--border));
  color: #a03430;
}

.result--manual {
  background: color-mix(in srgb, #d99a2b 15%, transparent);
  border-color: color-mix(in srgb, #d99a2b 45%, var(--border));
  color: #8a611a;
}

.result--error {
  background: color-mix(in srgb, var(--accent2) 14%, transparent);
  border-color: color-mix(in srgb, var(--accent2) 40%, var(--border));
  color: var(--text);
}

.form-error {
  background: color-mix(in srgb, #d64541 10%, transparent);
  border: 1px solid color-mix(in srgb, #d64541 40%, var(--border));
  color: #a03430;
  padding: 0.7rem 1rem;
  border-radius: 10px;
  font-size: 0.9rem;
  margin-bottom: 1rem;
}

/* === 表单卡（glass，对齐 ExtrasView 卡片语言） === */
.form-card {
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: var(--radius);
  padding: 1.8rem;
  margin-bottom: 1.2rem;
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
  position: relative;
}

.card-title {
  font-size: 1.25rem;
  font-weight: 600;
  margin-bottom: 1.5rem;
  padding-bottom: 0.7rem;
  border-bottom: 1px solid var(--border);
}

.field {
  margin-bottom: 1.35rem;
}

.field-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 0.45rem;
}

/* P0-9 语音输入：文本域下方的次要按钮，不干扰主表单版式 */
.field-voice {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 0.5rem;
  margin-top: 0.4rem;
}
.voice-err {
  font-size: 0.75rem;
  color: var(--state-error, #dc2626);
}
.btn-voice {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.3rem 0.7rem;
  font-size: 0.78rem;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--accent);
  cursor: pointer;
  transition: all 0.2s;
}
.btn-voice:hover {
  border-color: var(--accent);
}
.btn-voice.is-listening {
  background: var(--state-error, #dc2626);
  border-color: var(--state-error, #dc2626);
  color: #fff;
}
@media (prefers-reduced-motion: reduce) {
  .btn-voice { transition: none; }
}

.field-label {
  font-size: 0.95rem;
  font-weight: 600;
}

.field-label.req::after {
  content: ' *';
  color: #d64541;
}

.field-count {
  font-size: 0.75rem;
  color: var(--text-dim);
  white-space: nowrap;
}

/* ---------- 常用标签点选 ----------
   标签词表与后台「标签管理」共用，点选即写入输入框；
   窄屏允许横向滚动而不折成一堆碎块。 */
.tag-picks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 0.5rem;
}

.tag-pick {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 0.25rem 0.6rem;
  border: 1px solid var(--border);
  border-radius: 999px;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.78rem;
  font-family: inherit;
  line-height: 1.5;
  cursor: pointer;
  transition:
    border-color var(--dur-base) var(--ease-soft),
    color var(--dur-base) var(--ease-soft),
    background-color var(--dur-base) var(--ease-soft);
}

.tag-pick__count {
  font-size: 0.68rem;
  opacity: 0.7;
  font-variant-numeric: tabular-nums;
}

/* 已选：用强调色描边 + 极淡底，和表单其他选中态一致 */
.tag-pick.is-on {
  border-color: var(--accent);
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 10%, transparent);
}

.tag-pick:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

@media (hover: hover) {
  .tag-pick:hover {
    border-color: var(--accent);
    color: var(--accent);
  }
}

.form-card input[type='text'],
.form-card input[type='url'],
.form-card select,
.form-card textarea {
  width: 100%;
  padding: 0.65rem 0.85rem;
  background: color-mix(in srgb, var(--bg) 62%, var(--surface));
  border: 1px solid var(--border);
  border-radius: 10px;
  color: var(--text);
  font-size: 0.95rem;
  font-family: inherit;
  transition:
    border-color var(--dur-base) var(--ease-soft),
    box-shadow var(--dur-base) var(--ease-soft);
}

.form-card textarea {
  resize: vertical;
  line-height: 1.6;
}

.form-card input:focus,
.form-card select:focus,
.form-card textarea:focus {
  outline: none;
  border-color: var(--accent);
  box-shadow: 0 0 0 3px var(--accent-glow);
}

.form-card input::placeholder,
.form-card textarea::placeholder {
  color: var(--text-dim);
  opacity: 0.75;
}

/* === 通用按钮 === */
.btn-ghost,
.btn-primary {
  border: none;
  cursor: pointer;
  font-family: inherit;
  font-size: 0.95rem;
  font-weight: 600;
  border-radius: 10px;
  transition:
    filter var(--dur-base) var(--ease-soft),
    background var(--dur-base) var(--ease-soft),
    opacity var(--dur-base) var(--ease-soft),
    transform var(--dur-fast) var(--ease-soft);
}

.btn-ghost {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.55rem 1.1rem;
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 40%, var(--border));
  color: var(--text);
}

.btn-ghost:hover:not(:disabled) {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 24%, transparent);
}

.btn-primary {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  padding: 0.7rem 1.6rem;
}

.btn-primary:hover:not(:disabled) {
  filter: brightness(1.05);
}

.btn-primary:active:not(:disabled) {
  transform: translateY(1px);
}

.btn-ghost:disabled,
.btn-primary:disabled,
.btn-file.disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.btn-file {
  position: relative;
  overflow: hidden;
}

.file-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.btn-submit {
  width: 100%;
  margin-top: 0.4rem;
}

/* === 图片上传区 === */
.drop-zone {
  border: 1px dashed color-mix(in srgb, var(--accent) 40%, var(--border));
  border-radius: 10px;
  padding: 1rem;
  background: color-mix(in srgb, var(--bg) 50%, transparent);
}

.drop-actions {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.6rem;
}

.upload-progress,
.upload-hint,
.zone-tip {
  font-size: 0.85rem;
  color: var(--text-dim);
}

.upload-progress {
  font-weight: 600;
  color: var(--accent);
}

.drop-tip {
  margin-top: 0.6rem;
  font-size: 0.78rem;
  color: var(--text-dim);
}

.thumb-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(86px, 1fr));
  gap: 0.7rem;
  margin-top: 0.9rem;
}

.thumb {
  position: relative;
  aspect-ratio: 1;
  border-radius: 10px;
  overflow: hidden;
  border: 1px solid var(--border);
  background: color-mix(in srgb, var(--bg) 60%, var(--surface));
}

/* 端侧预检（P0-15）：结果在浏览器本地算得，用强调色而非报错色，
   避免被误读为「不合格」——它是提示，不阻断提交。 */
.local-check {
  margin: 0.45rem 0 0;
  font-size: 0.75rem;
  line-height: 1.6;
  color: var(--text-dim);
}
.local-check__tag {
  display: inline-block;
  margin-right: 0.45rem;
  padding: 0.05rem 0.45rem;
  border: 1px solid var(--border);
  border-radius: 999px;
  color: var(--accent);
  font-size: 0.72rem;
}
.thumb-local {
  position: absolute;
  top: 4px;
  right: 4px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--accent);
  color: #12100e;
  font-size: 11px;
  font-weight: 700;
  line-height: 16px;
  text-align: center;
}

.thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.thumb-del {
  position: absolute;
  top: 4px;
  right: 4px;
  width: 22px;
  height: 22px;
  line-height: 1;
  border-radius: 50%;
  border: none;
  background: rgba(15, 18, 24, 0.65);
  color: #fff;
  font-size: 1rem;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
}

.thumb-del:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.thumb-badge {
  position: absolute;
  left: 4px;
  bottom: 4px;
  font-size: 0.62rem;
  line-height: 1;
  padding: 0.22rem 0.4rem;
  border-radius: 999px;
  background: rgba(15, 18, 24, 0.6);
  color: #fff;
}

.thumb-badge.is-ok {
  background: rgba(47, 158, 99, 0.85);
}

.thumb-badge.is-fail {
  background: rgba(214, 69, 65, 0.9);
}

.thumb-badge.is-up {
  background: var(--accent);
  color: var(--accent-ink);
}

.thumb.is-fail {
  border-color: rgba(214, 69, 65, 0.6);
}

/* === 小页面图标 === */
.icon-preview {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 76px;
  height: 76px;
  border-radius: 18px;
  background: color-mix(in srgb, var(--bg) 55%, var(--surface));
  border: 1px solid var(--border);
  overflow: hidden;
  margin-bottom: 0.9rem;
}

.icon-preview img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.icon-preview-emoji {
  font-size: 2.4rem;
  line-height: 1;
}

.emoji-row {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin-bottom: 0.9rem;
}

.emoji-btn {
  width: 40px;
  height: 40px;
  font-size: 1.25rem;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: color-mix(in srgb, var(--bg) 55%, var(--surface));
  cursor: pointer;
  transition:
    transform var(--dur-fast) var(--ease-spring),
    border-color var(--dur-base) var(--ease-soft),
    background var(--dur-base) var(--ease-soft);
}

.emoji-btn:hover {
  transform: translateY(-2px);
  border-color: var(--accent);
}

.emoji-btn.active {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 26%, transparent);
}

.icon-upload-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.6rem;
}

.zone-tip {
  margin-top: 0.5rem;
}

/* 附件 ZIP 区 */
.zip-zone {
  background: color-mix(in srgb, var(--bg) 44%, transparent);
}

.zip-name {
  font-weight: 600;
  font-size: 0.9rem;
  color: var(--text);
  word-break: break-all;
}

/* === 底部说明 === */
.edit-mode-hint {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  justify-content: center;
  margin: 0 auto 1rem;
  max-width: 640px;
  padding: 0.55rem 1rem;
  border-radius: 999px;
  font-size: 0.85rem;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 30%, var(--border));
}

.legal-note {
  text-align: center;
  font-size: 0.78rem;
  color: var(--text-dim);
  max-width: 560px;
  margin: 1.5rem auto 4rem;
  line-height: 1.7;
}

/* === 移动端 === */
@media (max-width: 768px) {
  .hero {
    padding: 1.5rem 1rem 1.2rem;
  }

  .hero h1 {
    font-size: 1.6rem;
    margin-bottom: 0.5rem;
  }

  .hero p {
    font-size: 0.85rem;
    margin-bottom: 1.2rem;
  }

  .btn-home {
    padding: 0.6rem 1.25rem;
    font-size: 0.9rem;
  }

  .gate-card {
    padding: 2rem 1.2rem;
  }

  .tabs {
    width: 100%;
    border-radius: 12px;
  }

  .tab {
    flex: 1;
    padding: 0.55rem 0.5rem;
    font-size: 0.9rem;
  }

  .form-card {
    padding: 1.2rem;
  }

  .drop-actions {
    flex-direction: column;
    align-items: stretch;
  }

  .drop-actions .btn-file,
  .drop-actions .btn-ghost {
    width: 100%;
    justify-content: center;
  }

  .result-banner {
    padding: 0.8rem 1rem;
  }
}

@media (max-width: 480px) {
  .upload-view {
    padding: 0 0.15rem;
  }

  .hero {
    padding: 1.2rem 0.75rem 1rem;
  }

  .hero h1 {
    font-size: 1.4rem;
  }

  .hero p {
    font-size: 0.82rem;
    line-height: 1.6;
  }

  .btn-home {
    padding: 0.55rem 1.1rem;
    font-size: 0.86rem;
  }

  .gate-card {
    padding: 1.6rem 1rem;
    margin-bottom: 2.5rem;
  }

  .gate-card h2 {
    font-size: 1.15rem;
  }

  .tabs {
    padding: 0.25rem;
    border-radius: 10px;
    margin-bottom: 1.2rem;
  }

  .tab {
    padding: 0.5rem 0.35rem;
    font-size: 0.84rem;
  }

  .edit-mode-hint {
    font-size: 0.78rem;
    padding: 0.5rem 0.8rem;
    border-radius: 12px;
    line-height: 1.5;
  }

  .form-card {
    padding: 1rem;
    border-radius: 14px;
    margin-bottom: 1rem;
  }

  .card-title {
    font-size: 1.1rem;
    margin-bottom: 1.2rem;
  }

  .field {
    margin-bottom: 1.15rem;
  }

  .field-label {
    font-size: 0.9rem;
  }

  .form-card input[type='text'],
  .form-card input[type='url'],
  .form-card select,
  .form-card textarea {
    padding: 0.6rem 0.7rem;
    font-size: 0.9rem;
  }

  .drop-zone {
    padding: 0.8rem;
  }

  .btn-ghost,
  .btn-primary {
    font-size: 0.9rem;
  }

  .btn-ghost {
    padding: 0.5rem 0.9rem;
  }

  .drop-actions .btn-file,
  .drop-actions .btn-ghost {
    padding: 0.55rem 0.9rem;
  }

  .upload-progress,
  .upload-hint,
  .zone-tip {
    font-size: 0.8rem;
  }

  .drop-tip {
    font-size: 0.74rem;
    line-height: 1.5;
  }

  .thumb-grid {
    grid-template-columns: repeat(auto-fill, minmax(72px, 1fr));
    gap: 0.5rem;
  }

  .thumb-del {
    width: 20px;
    height: 20px;
    font-size: 0.9rem;
  }

  .thumb-badge {
    font-size: 0.56rem;
    padding: 0.18rem 0.32rem;
  }

  .icon-preview {
    width: 64px;
    height: 64px;
    border-radius: 15px;
  }

  .icon-preview-emoji {
    font-size: 2rem;
  }

  .emoji-row {
    gap: 0.3rem;
  }

  .emoji-btn {
    width: 36px;
    height: 36px;
    font-size: 1.1rem;
  }

  .icon-upload-row {
    gap: 0.5rem;
  }

  .icon-upload-row .btn-file {
    width: 100%;
    justify-content: center;
  }

  .zip-name {
    font-size: 0.84rem;
  }

  .result-banner {
    padding: 0.75rem 0.85rem;
    border-radius: 12px;
  }

  .result-title {
    font-size: 0.92rem;
  }

  .result-reason {
    font-size: 0.84rem;
  }

  .form-error {
    font-size: 0.84rem;
    padding: 0.6rem 0.8rem;
  }

  .legal-note {
    font-size: 0.72rem;
    padding: 0 0.5rem;
    margin: 1.2rem auto 3rem;
  }
}
</style>
