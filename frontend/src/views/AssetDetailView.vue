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
        <p class="detail__author">{{ asset.author || '未知作者' }}</p>

        <dl class="specs">
          <div class="specs__row">
            <dt>来源</dt>
            <dd>
              <a v-if="asset.source_url" :href="asset.source_url" target="_blank" rel="noopener noreferrer">
                {{ sourceName }}
              </a>
              <span v-else>{{ sourceName }}</span>
            </dd>
          </div>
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

        <div class="license">
          <div class="license__head">
            <span class="license__name">{{ license.name || license.code }}</span>
            <span class="pill" :class="license.commercial ? 'pill--ok' : 'pill--no'">
              {{ license.commercial ? '可商用' : '不可商用' }}
            </span>
            <span v-if="license.attribution" class="pill">需署名</span>
          </div>

          <p v-if="license.attribution_text" class="license__text">
            {{ license.attribution_text }}
            <button class="license__copy" @click="copyText">复制</button>
          </p>
          <p v-else class="license__text license__text--muted">该许可无需署名。</p>
          <p v-if="translatedAttribution && showTranslated" class="license__text license__text--trans">
            {{ translatedAttribution }}
          </p>

          <a
            v-if="license.license_url"
            class="license__link"
            :href="license.license_url"
            target="_blank"
            rel="noopener noreferrer"
          >查看许可原文 →</a>
        </div>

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

        <a
          v-if="canDownload && asset.original_url"
          class="detail__download"
          :href="asset.original_url"
          target="_blank"
          rel="noopener noreferrer"
        >下载原文件</a>
        <p v-else-if="!canDownload" class="detail__note">该许可不提供站内下载，请通过来源页获取。</p>

        <button
          v-if="license.exportable"
          type="button"
          class="detail__export"
          :disabled="exportBusy"
          @click="exportPack"
        >{{ exportBusy ? '打包中…' : '打包导出（含授权清单）' }}</button>
        <p v-if="exportMsg" class="detail__note">{{ exportMsg }}</p>

        <!-- 互动：点赞 / 收藏 -->
        <div class="interact">
          <button
            type="button"
            class="interact__btn"
            :class="{ 'is-active': interact.liked }"
            @click="toggleLike"
          >♥ 点赞 <span>{{ interact.like_count }}</span></button>
          <button
            type="button"
            class="interact__btn"
            :class="{ 'is-active': interact.favorited }"
            @click="toggleFavorite"
          >★ 收藏 <span>{{ interact.favorite_count }}</span></button>
        </div>
        <p v-if="interactMsg" class="interact__msg">{{ interactMsg }}</p>
      </div>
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
import { ref, computed, onMounted } from 'vue'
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

async function copyText() {
  try {
    await navigator.clipboard.writeText(license.value.attribution_text || '')
  } catch {
    // 剪贴板不可用时静默失败，用户仍可手动选中文本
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
  min-height: 320px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface-hover);
  overflow: hidden;
}
.detail__media img {
  max-width: 100%;
  max-height: 70vh;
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

@media (max-width: 760px) {
  .detail__grid {
    grid-template-columns: 1fr;
    gap: 20px;
  }
  .detail__media {
    min-height: 220px;
  }
  .comments {
    margin-top: 20px;
    padding: 16px;
  }
}
</style>
