<template>
  <section class="detail">
    <router-link to="/assets" class="detail__back">← 返回素材库</router-link>

    <div v-if="loading" class="detail__state">加载中…</div>
    <div v-else-if="error" class="detail__state">{{ error }}</div>

    <div v-else-if="asset" class="detail__grid">
      <div class="detail__media">
        <img v-if="preview" :src="preview" :alt="asset.title" />
        <span v-else class="detail__ph">{{ kindLabel(asset.kind) }} · 无预览图</span>
      </div>

      <div class="detail__info">
        <div class="detail__verdict-badges" aria-label="许可核心结论">
          <LicenseBadge
            size="lg"
            :type="license.commercial ? 'free' : 'personal'"
            :label="license.commercial ? '可商用' : '不可商用'"
          />
          <LicenseBadge
            size="lg"
            :type="license.attribution ? 'attribution' : 'noattr'"
            :label="license.attribution ? '需署名' : '无需署名'"
          />
        </div>

        <div class="detail__title-row">
          <h1 class="detail__title">{{ asset.title }}</h1>
          <button
            class="detail__trans"
            :disabled="translating || !canAiTranslate"
            :title="canAiTranslate ? '' : '需登录才能使用 AI 翻译'"
            @click="toggleTranslate"
          >
            <span v-if="translating">翻译中…</span>
            <span v-else-if="hasTranslation">{{ showTranslated ? '收起译文' : '查看译文' }}</span>
            <span v-else>翻译全部（AI）</span>
          </button>
        </div>
        <p v-if="translatedTitle && showTranslated" class="detail__title-trans">{{ translatedTitle }}</p>
        <p v-if="transError" class="detail__trans-err">{{ transError }}</p>

        <p class="detail__meta">
          <span class="detail__meta-item">
            来源：
            <a v-if="asset.source_url" :href="asset.source_url" target="_blank" rel="noopener noreferrer">
              {{ sourceName }}
            </a>
            <span v-else>{{ sourceName }}</span>
          </span>
          <span class="detail__meta-sep" aria-hidden="true">·</span>
          <span class="detail__meta-item">{{ license.name || license.code || '许可待核实' }}</span>
          <template v-if="formatDate(asset.created_at)">
            <span class="detail__meta-sep" aria-hidden="true">·</span>
            <span class="detail__meta-item">{{ formatDate(asset.created_at) }}</span>
          </template>
        </p>

        <section class="permission-grid" aria-label="许可速查">
          <div
            v-for="cell in permissionCells"
            :key="cell.key"
            class="permission-card"
            :class="[`permission-card--${cell.tone}`, `permission-card--${cell.key}`]"
          >
            <span class="permission-card__icon" aria-hidden="true">
              <svg v-if="cell.key === 'commercial'" viewBox="0 0 24 24" width="21" height="21" fill="none">
                <path d="M6 8h12l-1 12H7L6 8Z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" />
                <path d="M9 8a3 3 0 0 1 6 0" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
              </svg>
              <svg v-else-if="cell.key === 'attribution'" viewBox="0 0 24 24" width="21" height="21" fill="none">
                <circle cx="12" cy="8" r="3.4" stroke="currentColor" stroke-width="1.9" />
                <path d="M5.5 20a6.5 6.5 0 0 1 13 0" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" />
              </svg>
              <svg v-else-if="cell.key === 'modify'" viewBox="0 0 24 24" width="21" height="21" fill="none">
                <path d="m15.5 5.5 3 3M4 20l1-4L16.5 4.5a2.12 2.12 0 0 1 3 3L8 19l-4 1Z" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              <svg v-else viewBox="0 0 24 24" width="21" height="21" fill="none">
                <path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" />
                <path d="m4.5 7.8 7.5 4.4 7.5-4.4M12 12.2V21" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" />
              </svg>
            </span>
            <span class="permission-card__body">
              <span class="permission-card__label">{{ cell.label }}</span>
              <span class="permission-card__hint">{{ cell.hint }}</span>
            </span>
            <span class="permission-card__value">{{ cell.value ? '是' : '否' }}</span>
          </div>
        </section>

        <section class="cite-block" aria-labelledby="cite-title">
          <div class="cite-block__head">
            <h2 id="cite-title">引用格式</h2>
            <button
              type="button"
              class="cite-block__copy"
              :class="{ 'is-copied': copyState === 'copied', 'is-failed': copyState === 'failed' }"
              :aria-live="'polite'"
              @click="copyCitation"
            >
              <svg v-if="copyState !== 'copied'" viewBox="0 0 24 24" width="15" height="15" fill="none" aria-hidden="true">
                <rect x="8" y="8" width="12" height="12" rx="2.5" stroke="currentColor" stroke-width="1.8" />
                <path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" stroke="currentColor" stroke-width="1.8" />
              </svg>
              <svg v-else viewBox="0 0 24 24" width="15" height="15" fill="none" aria-hidden="true">
                <path d="m5 12.5 4.2 4.2L19 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              {{ copyButtonLabel }}
            </button>
          </div>
          <pre class="cite-block__code"><code>{{ citationText }}</code></pre>
          <p v-if="copyState === 'failed'" class="cite-block__error" role="alert">复制失败，请手动选择代码块文本复制。</p>
        </section>

        <div class="detail__actions">
          <a
            v-if="primaryAction.href"
            class="detail__primary-action"
            :href="primaryAction.href"
            :target="primaryAction.external ? '_blank' : undefined"
            :rel="primaryAction.external ? 'noopener noreferrer' : undefined"
          >
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" aria-hidden="true">
              <path d="M12 4v11m0 0 4-4m-4 4-4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
              <path d="M5 19h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            </svg>
            {{ primaryAction.label }}
          </a>
          <button v-else type="button" class="detail__primary-action" disabled>
            {{ primaryAction.label }}
          </button>
          <a
            v-if="licenseUrl"
            class="detail__secondary-action"
            :href="licenseUrl"
            target="_blank"
            rel="noopener noreferrer"
          >
            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" aria-hidden="true">
              <path d="M7 4h7l4 4v12a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 6 20V5.5A1.5 1.5 0 0 1 7.5 4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
              <path d="M14 4v4h4M9.5 13h5M9.5 16.5h3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </svg>
            查看原许可
          </a>
          <button v-else type="button" class="detail__secondary-action" disabled title="该素材未提供许可原文链接">
            查看原许可
          </button>
        </div>

        <dl class="specs detail__specs">
          <div class="specs__row">
            <dt>类型</dt>
            <dd>{{ kindLabel(asset.kind) }}</dd>
          </div>
          <div v-if="asset.width && asset.height" class="specs__row">
            <dt>尺寸</dt>
            <dd>{{ asset.width }} × {{ asset.height }}</dd>
          </div>
          <div v-if="asset.bytes" class="specs__row">
            <dt>大小</dt>
            <dd>{{ formatBytes(asset.bytes) }}</dd>
          </div>
        </dl>

        <p class="detail__note complaint-entry">
          发现版权或隐私问题？<router-link :to="`/complaint?asset_id=${route.params.id}`">提交投诉</router-link>，我们会在 48 小时内首次响应。
        </p>

        <div v-if="topic" class="detail__tags detail__tags--topic">
          <span class="tag tag--topic" :title="topic.name">{{ topic.name }}</span>
        </div>

        <div v-if="tags.length" class="detail__tags">
          <span
            v-for="(t, i) in tags"
            :key="t.slug"
            class="tag"
            :title="t.name"
          >{{ showTranslated && translatedTags[i] ? translatedTags[i] : t.name }}</span>
        </div>

        <button
          v-if="license.exportable"
          type="button"
          class="detail__export"
          :disabled="exportBusy"
          @click="exportPack"
        >{{ exportBusy ? '打包中…' : '打包导出（含授权清单）' }}</button>
        <p v-if="exportMsg" class="detail__note">{{ exportMsg }}</p>

        <!-- 互动：点赞 / 收藏；收藏在移动端由底部操作条承接 -->
        <div class="interact">
          <button
            type="button"
            class="interact__btn"
            :class="{ 'is-active': interact.liked }"
            @click="toggleLike"
          >♥ 点赞 <span>{{ interact.like_count }}</span></button>
          <button
            type="button"
            class="interact__btn interact__favorite"
            :class="{ 'is-active': interact.favorited }"
            :aria-pressed="interact.favorited"
            @click="toggleFavorite"
          >★ 收藏 <span>{{ interact.favorite_count }}</span></button>
        </div>
        <p v-if="interactMsg" class="interact__msg">{{ interactMsg }}</p>
      </div>
    </div>

    <!-- 移动端固定操作条：不占用正文布局，收藏状态与正文互动区共用同一接口状态 -->
    <div v-if="asset" class="mobile-action-bar" aria-label="素材快捷操作">
      <a
        v-if="primaryAction.href"
        class="mobile-action-bar__download"
        :href="primaryAction.href"
        :target="primaryAction.external ? '_blank' : undefined"
        :rel="primaryAction.external ? 'noopener noreferrer' : undefined"
      >
        <svg viewBox="0 0 24 24" width="19" height="19" fill="none" aria-hidden="true">
          <path d="M12 4v11m0 0 4-4m-4 4-4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
          <path d="M5 19h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
        </svg>
        {{ primaryAction.label }}
      </a>
      <button v-else type="button" class="mobile-action-bar__download" disabled>
        {{ primaryAction.label }}
      </button>
      <button
        type="button"
        class="mobile-action-bar__favorite"
        :class="{ 'is-active': interact.favorited }"
        :aria-pressed="interact.favorited"
        @click="toggleFavorite"
      >
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true">
          <path
            d="M12 20s-7.2-4.3-9.2-9.1C1.5 7.4 3.7 4.5 6.8 4.5c1.9 0 3.5 1 4.2 2.5h2c.7-1.5 2.3-2.5 4.2-2.5 3.1 0 5.3 2.9 4 6.4C19.2 15.7 12 20 12 20Z"
            stroke="currentColor"
            stroke-width="1.9"
            stroke-linejoin="round"
          />
        </svg>
        {{ interact.favorited ? '已收藏' : '收藏' }}
      </button>
    </div>

    <!-- 评论（先审后显） -->
    <section v-if="asset" class="comments">
      <h2 class="comments__title">评论 <span>{{ interact.comment_count }}</span></h2>

      <p v-if="!auth.isLoggedIn" class="comments__tip">登录后可发表评论，审核通过后展示。</p>
      <div v-else class="comments__form">
        <textarea
          v-model="commentText"
          maxlength="500"
          rows="3"
          placeholder="说点什么…（500 字以内，审核通过后展示）"
        ></textarea>
        <div class="comments__form-foot">
          <span>{{ commentText.length }} / 500</span>
          <button type="button" :disabled="commentBusy || !commentText.trim()" @click="submitComment">
            {{ commentBusy ? '提交中…' : '发表评论' }}
          </button>
        </div>
      </div>
      <p v-if="commentMsg" class="comments__msg">{{ commentMsg }}</p>

      <ul v-if="comments.length" class="comments__list">
        <li v-for="c in comments" :key="c.id" class="comments__item">
          <img v-if="c.avatar" class="comments__avatar" :src="c.avatar" alt="" loading="lazy" />
          <span v-else class="comments__avatar comments__avatar--ph">{{ c.nickname.charAt(0) }}</span>
          <div class="comments__body">
            <div class="comments__head">
              <b>{{ c.nickname }}</b>
              <time>{{ c.created_at.slice(0, 16) }}</time>
            </div>
            <p>{{ c.content }}</p>
          </div>
        </li>
      </ul>
      <p v-else class="comments__empty">还没有评论</p>
    </section>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRoute } from 'vue-router'
import {
  useAssetApi,
  assetPreview,
  formatBytes,
  exportAssetPack,
  ExportPackError
} from '@/api/assets'
import { useSeo } from '@/composables/useSeo'
import type { AssetLike, AssetInteractionState, AssetComment } from '@/api/assets'
import { streamAiRequest } from '@/composables/useAi'
import { useAuthStore } from '@/stores/auth'
import LicenseBadge from '@/components/LicenseBadge.vue'

/** 详情页用到的素材字段 */
interface AssetDetail extends AssetLike {
  title: string
  kind: string
  author?: string | null
  source_url?: string | null
  source_name?: string | null
  width?: number | null
  height?: number | null
  bytes?: number | null
  created_at?: string | null
}

/** 许可信息（api/license_lib.php 返回的子集） */
interface LicenseInfo {
  code?: string
  name?: string
  commercial?: boolean
  attribution?: boolean
  attribution_text?: string | null
  license_url?: string | null
  download?: boolean
  exportable?: boolean
}

interface AssetTag {
  slug: string
  name: string
}

const route = useRoute()
const {
  getAsset,
  getAssetState,
  getAssetComments,
  toggleAssetLike,
  toggleAssetFavorite,
  postAssetComment
} = useAssetApi()
const auth = useAuthStore()

const asset = ref<AssetDetail | null>(null)
const license = ref<LicenseInfo>({})
const tags = ref<AssetTag[]>([])
/** 受控题材独立于普通标签，避免影响标签翻译的下标对应 */
const topic = ref<{ code: string; name: string } | null>(null)
const sourceName = ref('')
const loading = ref(true)
const error = ref('')

// 互动：点赞 / 收藏 / 评论
const interact = ref<AssetInteractionState>({
  like_count: 0,
  favorite_count: 0,
  comment_count: 0,
  liked: false,
  favorited: false
})
const interactMsg = ref('')
const comments = ref<AssetComment[]>([])
const commentText = ref('')
const commentBusy = ref(false)
const commentMsg = ref('')

// 素材信息 AI 翻译（标题 + 标签 + 署名，英→中 / 中→英 自动判断方向）
const translatedTitle = ref('')
const translatedTags = ref<string[]>([])
const translatedAttribution = ref('')
const showTranslated = ref(false)
const translating = ref(false)
const transError = ref('')

const hasTranslation = computed(
  () => !!(translatedTitle.value || translatedTags.value.length || translatedAttribution.value)
)
const canAiTranslate = computed(() => auth.isLoggedIn)
const titleHasCjk = computed(() => /[\u4e00-\u9fa5]/.test(asset.value?.title || ''))

/** AI 返回 JSON；解析失败时退回「整段文本当标题」，避免按钮直接报错 */
function parseAssetTranslation(raw: string): {
  title: string
  tags: string[]
  attribution: string
} {
  const cleaned = raw.trim().replace(/^```(?:json)?\s*/i, '').replace(/```\s*$/, '').trim()
  try {
    const obj = JSON.parse(cleaned) as Record<string, unknown>
    return {
      title: typeof obj.title === 'string' ? obj.title.trim() : '',
      tags: Array.isArray(obj.tags) ? obj.tags.map((x) => String(x).trim()).filter(Boolean) : [],
      attribution: typeof obj.attribution === 'string' ? obj.attribution.trim() : ''
    }
  } catch {
    return { title: cleaned, tags: [], attribution: '' }
  }
}

const preview = computed(() => assetPreview(asset.value))
const canDownload = computed(() => !!license.value.download)

type PermissionTone = 'yes' | 'no' | 'warn'
interface PermissionCell {
  key: 'commercial' | 'attribution' | 'modify' | 'redistribute'
  label: string
  hint: string
  value: boolean
  tone: PermissionTone
}

/**
 * 详情接口的 license_view 目前只给 commercial/attribution/download，未展开
 * licenses 表的修改/再分发字段。这里仅对仓库许可字典中的标准 code 做展示层归并；
 * custom/mixed/unknown 从严显示为否，避免在证据不足时给出可修改/可分发承诺。
 */
const canModify = computed<boolean>(() => {
  const code = String(license.value.code || '').trim().toLowerCase()
  return !['by-nd', 'custom', 'mixed', 'unknown', ''].includes(code)
})

const canRedistribute = computed<boolean>(() => {
  if (typeof license.value.download === 'boolean') return license.value.download
  return ['cc0', 'pd', 'apache-2', 'by', 'by-sa'].includes(
    String(license.value.code || '').trim().toLowerCase()
  )
})

const permissionCells = computed<PermissionCell[]>(() => [
  {
    key: 'commercial',
    label: '可商用',
    hint: license.value.commercial ? '可用于商业用途' : '当前许可限制商用',
    value: !!license.value.commercial,
    tone: license.value.commercial ? 'yes' : 'no'
  },
  {
    key: 'attribution',
    label: '需署名',
    hint: license.value.attribution ? '使用时标注原作者与来源' : '无强制署名要求',
    value: !!license.value.attribution,
    tone: license.value.attribution ? 'warn' : 'yes'
  },
  {
    key: 'modify',
    label: '可修改',
    hint: canModify.value ? '允许改编与二次创作' : '禁止衍生或需逐条核定',
    value: canModify.value,
    tone: canModify.value ? 'yes' : 'no'
  },
  {
    key: 'redistribute',
    label: '可再分发',
    hint: canRedistribute.value ? '允许按许可条款分享' : '以来源页条款为准',
    value: canRedistribute.value,
    tone: canRedistribute.value ? 'yes' : 'no'
  }
])

const licenseUrl = computed<string>(() => String(license.value.license_url || '').trim())

const primaryAction = computed<{ href?: string; label: string; disabled: boolean; external: boolean }>(() => {
  if (canDownload.value && asset.value?.original_url) {
    return { href: asset.value.original_url, label: '下载原图', disabled: false, external: true }
  }
  if (asset.value?.source_url) {
    return { href: asset.value.source_url, label: '前往来源获取', disabled: false, external: true }
  }
  return { label: '暂不提供下载', disabled: true, external: false }
})

function formatDate(value?: string | null): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value || ''))
  return m ? `${m[1]}.${m[2]}.${m[3]}` : ''
}

/** 引用块复制实际展示的文本；署名型许可把后端生成的署名模板一并附加，避免复制内容漏掉义务 */
const citationText = computed<string>(() => {
  const a = asset.value
  if (!a) return ''
  const parts: string[] = []
  const author = String(a.author || '').trim()
  const year = /^(\d{4})/.exec(String(a.created_at || ''))?.[1]
  if (author) parts.push(`${author}.`)
  if (year) parts.push(`(${year}).`)
  parts.push(`${a.title} [${kindLabel(a.kind)}].`)
  if (sourceName.value) parts.push(`来源：${sourceName.value}.`)
  const sourceUrl = String(a.source_url || '').trim()
  if (sourceUrl) parts.push(sourceUrl)
  const licenseName = String(license.value.name || license.value.code || '').trim()
  if (licenseName) parts.push(`许可：${licenseName}.`)
  const attribution = String(license.value.attribution_text || '').trim()
  if (attribution) parts.push(`署名要求：${attribution}`)
  return parts.join(' ')
})

const copyState = ref<'idle' | 'copied' | 'failed'>('idle')
let copyResetTimer: ReturnType<typeof setTimeout> | undefined

const copyButtonLabel = computed<string>(() => {
  if (copyState.value === 'copied') return '已复制'
  if (copyState.value === 'failed') return '复制失败'
  return '复制'
})

async function copyCitation(): Promise<void> {
  const text = citationText.value
  if (!text) return
  try {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(text)
    } else {
      const textarea = document.createElement('textarea')
      textarea.value = text
      textarea.setAttribute('readonly', '')
      textarea.style.position = 'fixed'
      textarea.style.opacity = '0'
      document.body.appendChild(textarea)
      textarea.select()
      let fallbackOk = false
      try {
        fallbackOk = document.execCommand('copy')
      } finally {
        textarea.remove()
      }
      if (!fallbackOk) throw new Error('clipboard unavailable')
    }
    copyState.value = 'copied'
  } catch {
    copyState.value = 'failed'
  }
  if (copyResetTimer) clearTimeout(copyResetTimer)
  copyResetTimer = setTimeout(() => {
    copyState.value = 'idle'
  }, 2000)
}

onBeforeUnmount(() => {
  if (copyResetTimer) clearTimeout(copyResetTimer)
})

// SEO：标题 / 描述 / canonical / ImageObject 结构化数据（SPA 运行时注入）
useSeo(() => {
  const a = asset.value
  const path = `/assets/${route.params.id}`
  if (!a) return { path }

  const desc = [a.title, a.author, license.value.name || license.value.code, sourceName.value]
    .filter(Boolean)
    .join(' · ')
  return {
    title: `${a.title} - 素材库 - 陆筒分享`,
    description: `开放许可素材：${desc}`,
    path,
    jsonLd: {
      '@context': 'https://schema.org',
      '@type': 'ImageObject',
      name: a.title,
      description: desc,
      contentUrl: a.original_url || preview.value || undefined,
      thumbnailUrl: preview.value || undefined,
      license: license.value.license_url || undefined,
      creditText: sourceName.value || undefined,
      creator: a.author ? { '@type': 'Person', name: a.author } : undefined
    }
  }
})

function kindLabel(k: string): string {
  const map: Record<string, string> = {
    photo: '图片',
    illustration: '插画',
    icon: '图标',
    texture: '纹理',
    model: '模型',
    audio: '音频',
    video: '视频',
    other: '其他'
  }
  return map[k] || '素材'
}

const exportBusy = ref(false)
const exportMsg = ref('')

/** 打包导出当前素材：成功后直接触发浏览器下载 */
async function exportPack(): Promise<void> {
  if (exportBusy.value) return
  exportBusy.value = true
  exportMsg.value = ''
  try {
    const id = Number(route.params.id)
    const { blob, filename } = await exportAssetPack([id])
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = filename
    link.click()
    URL.revokeObjectURL(url)
    exportMsg.value = '已生成压缩包，内含素材文件与授权清单（licenses.html / licenses.txt）'
  } catch (err) {
    if (err instanceof ExportPackError && err.code === 'login_required') {
      exportMsg.value = '请先登录后再导出'
    } else {
      exportMsg.value = err instanceof Error ? err.message : '导出失败，请稍后重试'
    }
  } finally {
    exportBusy.value = false
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await getAsset(String(route.params.id))
    if (!res || res.success === false) {
      error.value = (res && res.message) || '素材不存在'
      return
    }
    const data = res.data || {}
    asset.value = data.asset || null
    license.value = data.license || {}
    tags.value = data.tags || []
    topic.value = data.topic || null
    sourceName.value = data.source?.name || data.asset?.source_name || '来源'
    loadInteractions()
  } catch {
    error.value = '加载失败，请稍后重试'
  } finally {
    loading.value = false
  }
}

/** 互动状态 + 已审核评论（失败静默，不阻塞素材详情） */
async function loadInteractions(): Promise<void> {
  const id = String(route.params.id)
  try {
    const [stateRes, commentsRes] = await Promise.all([
      getAssetState(id),
      getAssetComments(id)
    ])
    if (stateRes?.ok && stateRes.state) {
      interact.value = { ...interact.value, ...stateRes.state }
    }
    if (commentsRes?.ok && Array.isArray(commentsRes.comments)) {
      comments.value = commentsRes.comments
    }
  } catch {
    // 互动区失败不影响主内容
  }
}

function requireLogin(): boolean {
  if (auth.isLoggedIn) return true
  interactMsg.value = '请先登录后再点赞 / 收藏'
  return false
}

async function toggleLike(): Promise<void> {
  if (!requireLogin()) return
  interactMsg.value = ''
  const res = await toggleAssetLike(String(route.params.id))
  if (res?.ok && res.state) {
    interact.value = { ...interact.value, ...res.state, liked: !!res.active }
  } else {
    interactMsg.value = res?.msg || res?.message || '操作失败，请稍后重试'
  }
}

async function toggleFavorite(): Promise<void> {
  if (!requireLogin()) return
  interactMsg.value = ''
  const res = await toggleAssetFavorite(String(route.params.id))
  if (res?.ok && res.state) {
    interact.value = { ...interact.value, ...res.state, favorited: !!res.active }
  } else {
    interactMsg.value = res?.msg || res?.message || '操作失败，请稍后重试'
  }
}

async function submitComment(): Promise<void> {
  const content = commentText.value.trim()
  if (!content || commentBusy.value) return
  commentBusy.value = true
  commentMsg.value = ''
  try {
    const res = await postAssetComment(String(route.params.id), content)
    if (res?.ok) {
      commentText.value = ''
      commentMsg.value = res.msg || '评论已提交，审核通过后展示'
    } else {
      commentMsg.value = res?.msg || res?.message || '评论提交失败'
    }
  } finally {
    commentBusy.value = false
  }
}

/** 已翻译 → 切换显示；未翻译 → 一次性翻译标题 / 标签 / 署名 */
async function toggleTranslate() {
  if (hasTranslation.value && !translating.value) {
    showTranslated.value = !showTranslated.value
    return
  }
  if (!canAiTranslate.value || !asset.value || translating.value) return

  translating.value = true
  translatedTitle.value = ''
  translatedTags.value = []
  translatedAttribution.value = ''
  transError.value = ''

  const target = titleHasCjk.value ? '英文' : '简体中文'
  const payload = {
    title: asset.value.title || '',
    tags: tags.value.map((t) => t.name),
    attribution: license.value.attribution_text || ''
  }
  const prompt =
    `你是翻译助手。把下面素材信息里所有需要展示给读者的文字翻译成${target}；` +
    '已经是目标语言的保持原样。只输出一个 JSON 对象，不要代码块、不要解释，格式为 ' +
    '{"title":"标题译文","tags":["标签1","标签2"],"attribution":"署名文本译文"}。\n\n' +
    JSON.stringify(payload)

  let raw = ''
  try {
    const result = await streamAiRequest(
      '/ai-proxy.php',
      { scene: 'asset_translate', prompt },
      {
        timeoutMs: 60_000,
        onDelta({ text }: { text: string }) {
          // JSON 要完整才能解析，流式阶段只累积不渲染
          raw += text
        }
      }
    )

    if (result.needLogin) {
      transError.value = '登录已过期，请重新登录后再试'
      return
    }
    if (!result.ok) {
      transError.value = result.message || '翻译失败，请稍后再试'
      return
    }

    const parsed = parseAssetTranslation(result.text || raw)
    translatedTitle.value = parsed.title
    translatedTags.value = parsed.tags
    translatedAttribution.value = parsed.attribution
    if (!hasTranslation.value) {
      transError.value = '翻译结果为空，请稍后再试'
      return
    }
    showTranslated.value = true
  } catch (e) {
    transError.value = '翻译失败：' + ((e as { message?: string } | null)?.message || '未知错误')
  } finally {
    translating.value = false
  }
}

onMounted(async () => {
  if (!auth.user) await auth.checkSession()
  await load()
})
</script>

<style scoped>
.detail {
  max-width: 1100px;
  margin: 0 auto;
  padding: 28px 20px 64px;
}
.detail__back {
  display: inline-block;
  margin-bottom: 20px;
  color: var(--text-dim);
  font-size: 0.9rem;
  text-decoration: none;
}
.detail__back:hover {
  color: var(--text);
}
.detail__state {
  padding: 60px 0;
  text-align: center;
  color: var(--text-dim);
}
.detail__grid {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  gap: 32px;
}
.detail__media {
  display: flex;
  align-items: center;
  justify-content: center;
  align-self: start;
  min-height: 320px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface-hover);
  overflow: hidden;
}
.detail__media img {
  width: auto;
  max-width: 100%;
  height: auto;
  max-height: 72vh;
  object-fit: contain;
}
.detail__ph {
  color: var(--text-3);
  font-size: 0.9rem;
}
.detail__title-row {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 10px;
  margin-bottom: 6px;
}
.detail__title {
  margin: 0;
  font-size: 1.6rem;
  line-height: 1.3;
}
.detail__trans {
  flex: 0 0 auto;
  padding: 3px 10px;
  border: 1px solid var(--line);
  border-radius: 999px;
  background: var(--surface);
  color: var(--text-dim);
  font-size: 0.74rem;
  cursor: pointer;
  transition: color 0.15s ease, border-color 0.15s ease;
}
.detail__trans:hover:not(:disabled) {
  color: var(--text);
  border-color: var(--text-dim);
}
.detail__trans:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.detail__title-trans {
  margin: 0 0 8px;
  color: var(--text-dim);
  font-size: 1.02rem;
  line-height: 1.5;
}
.detail__trans-err {
  margin: 0 0 8px;
  color: #b91c1c;
  font-size: 0.8rem;
}
.detail__author {
  margin: 0 0 20px;
  color: var(--text-dim);
  font-size: 0.95rem;
}
.specs {
  margin: 0 0 20px;
  padding: 0;
  border-top: 1px solid var(--line);
}
.specs__row {
  display: flex;
  gap: 12px;
  padding: 8px 0;
  border-bottom: 1px solid var(--line);
  font-size: 0.9rem;
}
.specs__row dt {
  flex: 0 0 56px;
  color: var(--text-3);
}
.specs__row dd {
  margin: 0;
  color: var(--text);
  word-break: break-all;
}
.specs__row a {
  color: var(--accent);
  text-decoration: none;
}
.license {
  padding: 16px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--surface);
}
.license__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 10px;
}
.license__name {
  color: var(--text);
  font-weight: 600;
  font-size: 0.95rem;
}
.pill {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.72rem;
}
.pill--ok {
  background: #ecfdf5;
  color: #047857;
}
.pill--no {
  background: #fef2f2;
  color: #b91c1c;
}
.license__text {
  margin: 0 0 8px;
  font-size: 0.86rem;
  line-height: 1.6;
  color: var(--text);
  word-break: break-word;
}
.license__text--muted {
  color: var(--text-3);
}
.license__text--trans {
  color: var(--text-dim);
  padding-left: 10px;
  border-left: 2px solid color-mix(in srgb, var(--accent) 35%, transparent);
}
.license__copy {
  margin-left: 8px;
  padding: 1px 8px;
  border: 1px solid var(--line);
  border-radius: 6px;
  background: var(--surface);
  font-size: 0.75rem;
  cursor: pointer;
}
.license__link {
  font-size: 0.82rem;
  color: var(--accent);
  text-decoration: none;
}
.detail__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 18px 0;
}
.detail__tags--topic {
  margin-bottom: 0;
}
.tag {
  padding: 3px 10px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.76rem;
}
.tag--topic {
  background: var(--surface);
  border: 1px solid var(--line);
  color: var(--text);
}
.detail__download {
  display: inline-block;
  margin-top: 4px;
  padding: 10px 20px;
  border-radius: 8px;
  background: var(--text);
  color: var(--bg);
  font-size: 0.9rem;
  text-decoration: none;
}
.detail__note {
  margin: 0;
  color: var(--text-3);
  font-size: 0.84rem;
}

.complaint-entry {
  margin-top: 12px;
}

.complaint-entry a {
  color: var(--accent);
  text-decoration: none;
}

.complaint-entry a:hover {
  text-decoration: underline;
}
.detail__export {
  display: inline-block;
  margin-top: 10px;
  padding: 10px 20px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.9rem;
  cursor: pointer;
}
.detail__export:hover:not(:disabled) {
  border-color: var(--accent);
  color: var(--accent);
}
.detail__export:disabled {
  opacity: 0.6;
  cursor: wait;
}
/* 互动：点赞 / 收藏 */
.interact {
  display: flex;
  gap: 10px;
  margin-top: 16px;
  flex-wrap: wrap;
}
.interact__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 14px;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--text-dim) 22%, transparent);
  background: transparent;
  color: var(--text);
  font-size: 0.88rem;
  cursor: pointer;
  transition: border-color 0.18s ease, color 0.18s ease, background 0.18s ease;
}
.interact__btn:hover {
  border-color: var(--accent);
  color: var(--accent);
}
.interact__btn.is-active {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--accent);
}
.interact__btn span {
  font-variant-numeric: tabular-nums;
  opacity: 0.75;
}
.interact__msg {
  margin: 8px 0 0;
  font-size: 0.8rem;
  color: var(--text-3);
}

/* 评论 */
.comments {
  max-width: 1080px;
  margin: 32px auto 0;
  padding: 22px;
  border-radius: 14px;
  border: 1px solid color-mix(in srgb, var(--text-dim) 14%, transparent);
  background: var(--surface);
}
.comments__title {
  margin: 0 0 14px;
  font-size: 1.1rem;
  color: var(--text);
}
.comments__title span {
  font-size: 0.85rem;
  color: var(--text-3);
  font-weight: 400;
}
.comments__tip,
.comments__empty {
  margin: 0;
  color: var(--text-3);
  font-size: 0.86rem;
}
.comments__form textarea {
  width: 100%;
  box-sizing: border-box;
  padding: 10px 12px;
  border-radius: 10px;
  border: 1px solid color-mix(in srgb, var(--text-dim) 22%, transparent);
  background: var(--bg);
  color: var(--text);
  font: inherit;
  font-size: 0.9rem;
  resize: vertical;
}
.comments__form-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 8px;
  color: var(--text-3);
  font-size: 0.78rem;
}
.comments__form-foot button {
  padding: 7px 16px;
  border-radius: 999px;
  border: none;
  background: var(--accent);
  color: var(--bg);
  font-size: 0.85rem;
  cursor: pointer;
}
.comments__form-foot button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.comments__msg {
  margin: 10px 0 0;
  font-size: 0.82rem;
  color: var(--accent2);
}
.comments__list {
  list-style: none;
  margin: 16px 0 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.comments__item {
  display: flex;
  gap: 10px;
}
.comments__avatar {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  object-fit: cover;
  flex: none;
}
.comments__avatar--ph {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: color-mix(in srgb, var(--accent) 18%, transparent);
  color: var(--accent);
  font-size: 0.85rem;
}
.comments__body p {
  margin: 3px 0 0;
  color: var(--text);
  font-size: 0.9rem;
  line-height: 1.6;
  word-break: break-word;
}
.comments__head {
  display: flex;
  align-items: baseline;
  gap: 10px;
  color: var(--text);
  font-size: 0.86rem;
}
.comments__head time {
  color: var(--text-3);
  font-size: 0.76rem;
}

@media (max-width: 1023px) {
  .detail__grid {
    grid-template-columns: 1fr;
    gap: 24px;
  }

  .detail__media {
    height: clamp(260px, 42vh, 420px);
    min-height: 0;
  }

  .detail__media img {
    width: 100%;
    height: 100%;
    max-height: none;
    object-fit: contain;
  }
}

@media (max-width: 760px) {
  .detail__media {
    min-height: 220px;
  }
  .comments {
    margin-top: 20px;
    padding: 16px;
  }
}

/* 批次 7：许可优先信息栏、2×2 速查、引用块、操作与移动底栏 */
.detail__verdict-badges {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  margin: 2px 0 var(--space-5);
}

.detail__title-row {
  align-items: flex-start;
  gap: var(--space-3);
}

.detail__title {
  flex: 1 1 auto;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.12;
  letter-spacing: -0.02em;
}

.detail__trans {
  margin-top: 6px;
}

.detail__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0 0 var(--space-5);
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.6;
}

.detail__meta a {
  color: var(--accent);
  text-decoration: none;
}

.detail__meta a:hover {
  text-decoration: underline;
}

.detail__meta-sep {
  color: var(--text-3);
  opacity: 0.62;
}

.permission-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
  margin: 0 0 var(--space-6);
}

.permission-card {
  display: grid;
  grid-template-columns: 42px minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-4);
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: 0 22px 60px -46px rgba(0, 0, 0, 0.8);
}

.permission-card__icon {
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: var(--radius-md);
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  color: var(--accent);
}

.permission-card__body {
  display: flex;
  flex-direction: column;
  min-width: 0;
  gap: 4px;
}

.permission-card__label {
  color: var(--text);
  font-size: 15px;
  font-weight: 800;
  line-height: 1.2;
}

.permission-card__hint {
  overflow: hidden;
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.45;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.permission-card__value {
  font-size: 15px;
  font-weight: 900;
  line-height: 1;
}

.permission-card--yes .permission-card__icon,
.permission-card--yes .permission-card__value {
  color: var(--lic-free);
}

.permission-card--yes .permission-card__icon {
  background: var(--lic-free-bg);
}

.permission-card--warn .permission-card__icon,
.permission-card--warn .permission-card__value {
  color: var(--lic-attribution);
}

.permission-card--warn .permission-card__icon {
  background: var(--lic-attribution-bg);
}

.permission-card--no .permission-card__icon,
.permission-card--no .permission-card__value {
  color: var(--lic-personal);
}

.permission-card--no .permission-card__icon {
  background: var(--lic-personal-bg);
}

.cite-block {
  margin-bottom: var(--space-5);
}

.cite-block__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin-bottom: var(--space-3);
}

.cite-block__head h2 {
  margin: 0;
  color: var(--text);
  font-size: 16px;
  font-weight: 800;
}

.cite-block__copy {
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 14px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg);
  color: var(--text);
  font-size: 13px;
  font-weight: 800;
  cursor: pointer;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    background-color var(--dur-fast) var(--ease-out);
}

.cite-block__copy:hover {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  color: var(--accent);
}

.cite-block__copy.is-copied {
  color: var(--lic-free);
  border-color: color-mix(in srgb, var(--lic-free) 46%, var(--glass-line));
  background: var(--lic-free-bg);
}

.cite-block__copy.is-failed {
  color: var(--lic-personal);
  border-color: color-mix(in srgb, var(--lic-personal) 46%, var(--glass-line));
  background: var(--lic-personal-bg);
}

.cite-block__code {
  margin: 0;
  padding: var(--space-4) var(--space-5);
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--surface);
  color: var(--text-dim);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 13px;
  line-height: 1.72;
  white-space: pre-wrap;
  word-break: break-word;
}

.cite-block__error {
  margin: 8px 0 0;
  color: var(--lic-personal);
  font-size: 12px;
}

.detail__actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  margin-bottom: var(--space-5);
}

.detail__primary-action,
.detail__secondary-action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  min-height: 46px;
  padding: 0 22px;
  border-radius: var(--radius-pill);
  font-size: 15px;
  font-weight: 800;
  line-height: 1;
  text-decoration: none;
  cursor: pointer;
  transition:
    transform var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
}

.detail__primary-action {
  border: 0;
  color: var(--accent-ink, #fff);
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  box-shadow: 0 20px 44px -22px color-mix(in srgb, var(--accent) 96%, transparent);
}

.detail__primary-action:hover:not(:disabled) {
  transform: translateY(-1px);
}

.detail__secondary-action {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg);
  color: var(--text);
}

.detail__secondary-action:hover:not(:disabled) {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  transform: translateY(-1px);
}

.detail__primary-action:disabled,
.detail__secondary-action:disabled {
  opacity: 0.55;
  cursor: not-allowed;
  transform: none;
}

.detail__specs {
  margin-bottom: var(--space-4);
}

.mobile-action-bar {
  display: none;
}

@media (max-width: 760px) {
  .detail {
    padding: 18px 14px calc(104px + env(safe-area-inset-bottom));
  }

  .detail__back {
    margin-bottom: 14px;
  }

  .detail__media {
    height: clamp(220px, 38vh, 340px);
    min-height: 0;
  }

  .detail__media img {
    width: 100%;
    height: 100%;
    max-height: none;
    object-fit: contain;
  }

  .detail__verdict-badges {
    gap: 8px;
    margin-bottom: 14px;
  }

  .detail__verdict-badges :deep(.lic-badge--lg) {
    height: 32px;
    padding: 0 13px;
    font-size: 14px;
  }

  .detail__title {
    font-size: 27px;
  }

  .detail__meta {
    gap: 6px;
    font-size: 13px;
  }

  .permission-grid {
    gap: 9px;
    margin-bottom: 18px;
  }

  .permission-card {
    grid-template-columns: 34px minmax(0, 1fr) auto;
    gap: 9px;
    padding: 11px;
    border-radius: var(--radius-md);
  }

  .permission-card__icon {
    width: 34px;
    height: 34px;
    border-radius: 10px;
  }

  .permission-card__icon svg {
    width: 18px;
    height: 18px;
  }

  .permission-card__label,
  .permission-card__value {
    font-size: 14px;
  }

  .permission-card__hint {
    font-size: 11px;
  }

  .cite-block__code {
    padding: 13px 14px;
    font-size: 12px;
  }

  .detail__actions .detail__primary-action {
    display: none;
  }

  .detail__secondary-action {
    flex: 1 1 auto;
    min-height: 44px;
  }

  .interact__favorite {
    display: none;
  }

  .mobile-action-bar {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 50;
    display: flex;
    gap: 10px;
    /* 右侧预留全站聊天浮球位置，避免收藏按钮被浮层覆盖；批次 8 接入底部 tab 后再统一收敛 */
    padding: 10px 82px calc(10px + env(safe-area-inset-bottom)) 14px;
    border-top: 1px solid var(--glass-line);
    background: color-mix(in srgb, var(--bg) 90%, transparent);
    -webkit-backdrop-filter: blur(18px) saturate(150%);
    backdrop-filter: blur(18px) saturate(150%);
  }

  .mobile-action-bar__download,
  .mobile-action-bar__favorite {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 48px;
    border-radius: var(--radius-pill);
    font-size: 16px;
    font-weight: 900;
    line-height: 1;
    cursor: pointer;
  }

  .mobile-action-bar__download {
    flex: 1.15 1 0;
    border: 0;
    color: var(--accent-ink, #fff);
    background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
    box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 96%, transparent);
  }

  .mobile-action-bar__favorite {
    flex: 0.85 1 0;
    border: 1px solid color-mix(in srgb, var(--accent) 52%, var(--glass-line));
    background: var(--glass-bg);
    color: var(--text);
  }

  .mobile-action-bar__favorite.is-active {
    color: var(--accent);
    background: color-mix(in srgb, var(--accent) 13%, transparent);
  }
}

/* 批次 8：<=639px 底部四格 tab 常驻，详情操作条叠在 tab 正上方，安全区交给 tab 处理 */
@media (max-width: 639px) {
  .detail {
    padding-bottom: calc(var(--mobile-tabbar-height, 64px) + 82px + env(safe-area-inset-bottom));
  }

  .mobile-action-bar {
    bottom: calc(var(--mobile-tabbar-height, 64px) + env(safe-area-inset-bottom));
    /* 聊天浮球上抬后仍位于操作条右侧高度带内，按 76px 球宽 + 14px 右边距 + 间隙预留 */
    padding-right: 96px;
    padding-bottom: 10px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .detail__primary-action,
  .detail__secondary-action,
  .cite-block__copy {
    transition: none;
  }

  .detail__primary-action:hover:not(:disabled),
  .detail__secondary-action:hover:not(:disabled) {
    transform: none;
  }
}
</style>

<style>
/* 非 scoped：详情页存在固定操作条时，给外层布局补足等量底部留白，
   避免页脚备案行在滚到底时被操作条/底部 tab 盖住 */
@media (max-width: 760px) {
  .app-wrapper:has(.mobile-action-bar) {
    padding-bottom: calc(var(--mobile-tabbar-height, 0px) + 78px + env(safe-area-inset-bottom));
  }
}
</style>
