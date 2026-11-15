<template>
  <section class="kdetail">
    <router-link to="/kb" class="kdetail__back">← 返回知识库</router-link>

    <div v-if="loading" class="kdetail__state">加载中…</div>
    <div v-else-if="error" class="kdetail__state">{{ error }}</div>

    <div v-else-if="entry" class="kdetail__body">
      <div class="kdetail__meta">
        <span class="kdetail__type">{{ kbTypeLabel(entry.type) }}</span>
        <span v-if="entry.author" class="kdetail__author">{{ entry.author }}</span>
        <span v-if="entry.published_at" class="kdetail__date">· {{ formatDate(entry.published_at) }}</span>
      </div>

      <h1 class="kdetail__title">{{ entry.title }}</h1>

      <div class="kdetail__lic">
        <span class="kdetail__lic-name">{{ license.name || license.code }}</span>
        <span class="pill" :class="license.commercial ? 'pill--ok' : 'pill--no'">
          {{ license.commercial ? '可商用' : '不可商用' }}
        </span>
        <span v-if="license.attribution" class="pill">需署名</span>
      </div>

      <div class="kdetail__content">
        <!-- 正文统一经 renderMarkdown() 的 marked + DOMPurify 净化，此处注入的是净化后 HTML -->
        <!-- eslint-disable vue/no-v-html -->
        <!-- 原文 -->
        <div v-show="showOriginal" class="markdown-body" v-html="renderMarkdown(entry.content)"></div>
        <!-- 翻译：要么是已缓存的，要么是流式刚生成的 -->
        <div
          v-show="!showOriginal && (currentTranslation || translating)"
          class="markdown-body"
          v-html="renderMarkdown(currentTranslation || '')"
        ></div>
        <!-- eslint-enable vue/no-v-html -->
      </div>

      <div class="kdetail__bar">
        <button
          class="translate-btn"
          :disabled="translating || !canAiTranslate"
          @click="toggleTranslation"
        >
          <span v-if="translating">翻译中…</span>
          <span v-else-if="currentTranslation">
            {{ showOriginal ? '查看英文翻译' : '查看原文' }}
          </span>
          <span v-else>翻译成英文（AI）</span>
        </button>
        <span v-if="!canAiTranslate" class="kdetail__hint">需登录才能使用 AI 翻译</span>
        <span v-if="entry.ai_assisted" class="pill">曾用 AI 辅助</span>
      </div>

      <div v-if="entry.tags && entry.tags.length" class="kdetail__tags">
        <span v-for="t in entry.tags" :key="t" class="tag">{{ t }}</span>
      </div>

      <!-- 引用格式：一次给两种常用格式，便于论文/公众号直接取用 -->
      <div class="kdetail__cite">
        <p class="kdetail__section-head">引用格式</p>
        <div v-for="c in citations" :key="c.label" class="kdetail__cite-row">
          <span class="kdetail__cite-label">{{ c.label }}</span>
          <code class="kdetail__cite-text">{{ c.text }}</code>
          <button type="button" class="kdetail__cite-copy" @click="copyCitation(c)">复制</button>
        </div>
        <p v-if="copyMsg" class="kdetail__hint">{{ copyMsg }}</p>
      </div>

      <!-- 相关条目：同类型下一篇更容易连读 -->
      <div v-if="related.length" class="kdetail__related">
        <p class="kdetail__section-head">相关条目</p>
        <ul class="kdetail__related-list">
          <li v-for="r in related" :key="r.id">
            <router-link :to="`/kb/${r.id}`" class="kdetail__related-link">
              <span class="kdetail__related-type">{{ kbTypeLabel(r.type) }}</span>
              <span class="kdetail__related-title">{{ r.title }}</span>
            </router-link>
            <p v-if="r.summary" class="kdetail__related-summary">{{ r.summary }}</p>
          </li>
        </ul>
      </div>

      <!-- 关联素材 -->
      <div v-if="assetLinks.length" class="kdetail__assets">
        <p class="kdetail__assets-head">关联素材（{{ assetLinks.length }}）</p>
        <div class="kdetail__assets-row">
          <router-link v-for="aid in assetLinks" :key="aid" :to="`/assets/${aid}`" class="tag">
            #{{ aid }} → 素材详情
          </router-link>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { marked } from 'marked'
import DOMPurify from 'dompurify'
import { useKbApi, kbTypeLabel } from '@/api/kb'
import { streamAiRequest } from '@/composables/useAi'
import { useSeo } from '@/composables/useSeo'
import { useAuthStore } from '@/stores/auth'

/** 详情页用到的条目字段 */
interface KbEntry {
  id: number
  type: string
  title: string
  content: string
  summary?: string | null
  author?: string | null
  published_at?: string | null
  tags?: string[] | null
  asset_ids?: number[] | null
  ai_translation?: Record<string, string> | null
  ai_assisted?: boolean
}

/** 相关条目（api/kb.php 的 related 字段） */
interface RelatedEntry {
  id: number
  type: string
  title: string
  summary?: string
}

interface Citation {
  label: string
  text: string
}

/** 许可信息（api/license_lib.php 返回的子集） */
interface LicenseInfo {
  code?: string
  name?: string
  commercial?: boolean
  attribution?: boolean
}

const route = useRoute()
const { getEntry, saveTranslation } = useKbApi()
const auth = useAuthStore()

// ---- 数据 ----
const entry = ref<KbEntry | null>(null)
const license = ref<LicenseInfo>({})
const related = ref<RelatedEntry[]>([])
const copyMsg = ref('')
const loading = ref(true)
const error = ref('')

// ---- 翻译状态 ----
const showOriginal = ref(true)
const translating = ref(false)
/** 当前在屏幕上显示的翻译：优先用缓存的 ai_translation.en，其次是流式生成中的 */
const currentTranslation = ref('')

const canAiTranslate = computed(() => auth.isLoggedIn)

// SEO：标题 / 描述 / canonical / Article 结构化数据（SPA 运行时注入）
useSeo(() => {
  const e = entry.value
  const path = `/kb/${route.params.id}`
  if (!e) return { path }

  return {
    title: `${e.title} - 知识库 - 陆筒分享`,
    description: e.summary || `${e.title}：来源、许可与引用格式。`,
    path,
    jsonLd: {
      '@context': 'https://schema.org',
      '@type': 'Article',
      headline: e.title,
      description: e.summary || undefined,
      datePublished: e.published_at || undefined,
      author: { '@type': 'Organization', name: e.author || '陆筒分享' },
      isAccessibleForFree: true,
      inLanguage: 'zh-CN'
    }
  }
})

// asset_ids → 链接
const assetLinks = computed(() => {
  const ids = entry.value?.asset_ids
  if (!Array.isArray(ids)) return []
  return ids.filter((x) => Number.isInteger(x) && x > 0)
})

// ---- 引用格式（GB/T 7714 与 APA 7，取材于条目自身字段） ----
function pad2(n: number): string {
  return String(n).padStart(2, '0')
}

function dateParts(s?: string | null): { y: string; m: string; d: string } | null {
  if (!s) return null
  const dt = new Date(s.replace(' ', 'T'))
  if (isNaN(dt.getTime())) return null
  return { y: String(dt.getFullYear()), m: pad2(dt.getMonth() + 1), d: pad2(dt.getDate()) }
}

const citations = computed<Citation[]>(() => {
  const e = entry.value
  if (!e) return []
  const author = (e.author || '陆筒').trim()
  const url = `${window.location.origin}/kb/${e.id}`
  const p = dateParts(e.published_at)
  const gb = p
    ? `${author}. ${e.title}[EB/OL]. 陆筒分享, ${p.y}-${p.m}-${p.d}. ${url}.`
    : `${author}. ${e.title}[EB/OL]. 陆筒分享. ${url}.`
  const apa = p
    ? `${author}. (${p.y}, ${Number(p.m)}月${Number(p.d)}日). ${e.title}. 陆筒分享. ${url}`
    : `${author}. (n.d.). ${e.title}. 陆筒分享. ${url}`
  return [
    { label: 'GB/T 7714', text: gb },
    { label: 'APA 7', text: apa }
  ]
})

async function copyCitation(c: Citation): Promise<void> {
  try {
    await navigator.clipboard.writeText(c.text)
    copyMsg.value = `已复制 ${c.label} 引用`
  } catch {
    copyMsg.value = '复制失败，请手动选中文本'
  }
  window.setTimeout(() => {
    copyMsg.value = ''
  }, 2500)
}

// ---- Markdown 渲染 ----
marked.setOptions({ breaks: true, gfm: true })
function renderMarkdown(md: string): string {
  if (!md) return ''
  const rawHtml = marked.parse(md) as string
  // dompurify 防 XSS：允许 markdown 产生的合法标签，拒绝 script/iframe 等
  // href 保留（DOMPurify 默认会拦掉 javascript: 等危险协议），否则正文里的链接全失效
  return DOMPurify.sanitize(rawHtml, {
    ADD_ATTR: ['target', 'rel'],
    FORBID_TAGS: ['script', 'iframe', 'object', 'embed', 'style', 'link'],
    FORBID_ATTR: ['onerror', 'onclick', 'onload', 'onmouseover']
  }) as string
}

// ---- 日期格式化 ----
function formatDate(s?: string | null): string {
  if (!s) return ''
  const d = new Date(s)
  if (isNaN(d.getTime())) return s
  return d.toLocaleDateString('zh-CN', { year: 'numeric', month: '2-digit', day: '2-digit' })
}

// ---- 加载 ----
async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await getEntry(String(route.params.id))
    if (!res || res.success === false) {
      error.value = (res && res.message) || '条目不存在'
      return
    }
    const data = res.data || {}
    entry.value = data.entry || null
    license.value = data.license || {}
    related.value = Array.isArray(data.related) ? data.related : []
    // 预取已缓存的翻译
    const cached = entry.value?.ai_translation
    if (cached && typeof cached === 'object' && cached.en) {
      currentTranslation.value = cached.en
    }
  } catch {
    error.value = '加载失败，请稍后重试'
  } finally {
    loading.value = false
  }
}

// ---- 翻译 ----
async function toggleTranslation() {
  // 如果已有翻译（缓存的或刚刚生成的），直接切换显示
  if (currentTranslation.value && !translating.value) {
    showOriginal.value = !showOriginal.value
    return
  }
  // 没翻译 → 流式生成
  if (!canAiTranslate.value) return
  await doTranslate()
}

async function doTranslate() {
  if (!entry.value || translating.value) return
  translating.value = true
  currentTranslation.value = ''

  const prompt =
    '把下面这段 Markdown 知识条目翻译成英文。' +
    '要求：保留所有 Markdown 结构（标题、表格、代码块、列表等），' +
    '自然流畅，专业术语准确。' +
    '\n\n---\n\n' +
    entry.value.content

  try {
    const result = await streamAiRequest(
      '/ai-proxy.php',
      { scene: 'kb_translate', prompt },
      {
        timeoutMs: 120_000,
        onDelta({ text }: { text: string }) {
          // 逐帧增量必须累加：赋值会被下一帧覆盖，仅剩最后一两个字（且会被存进库）
          currentTranslation.value += text
        }
      }
    )

    if (result.needLogin) {
      error.value = '登录已过期，请重新登录后再试'
      return
    }

    if (!result.ok) {
      error.value = result.message || '翻译失败，请稍后再试'
      return
    }
    // 以累积正文收口，避免个别帧丢失导致存库内容不完整
    if (result.text) currentTranslation.value = result.text

    // 保存到后端（幂等：JSON_SET 覆盖 en 键，重复保存不产生新行）
    if (entry.value && currentTranslation.value) {
      await saveTranslation(entry.value.id, 'en', currentTranslation.value)
      // 回填 ai_assisted（后端 SET 过，但前端没重新拉，手动置 true 避免界面上 "曾用 AI 辅助" 不显示）
      entry.value.ai_assisted = true
    }
    // 显示翻译
    showOriginal.value = false
  } catch (e) {
    error.value = '翻译失败：' + ((e as { message?: string } | null)?.message || '未知错误')
  } finally {
    translating.value = false
  }
}

onMounted(async () => {
  // 确保登录态已加载（store 没有 checked 标记，用 user 是否为 null 判断）
  if (!auth.user) await auth.checkSession()
  await load()
})
</script>

<style scoped>
.kdetail {
  max-width: 720px;
  margin: 0 auto;
  padding: 28px 20px 64px;
}
.kdetail__back {
  display: inline-block;
  margin-bottom: 16px;
  color: var(--text-dim);
  font-size: 0.9rem;
  text-decoration: none;
}
.kdetail__back:hover { color: var(--text); }
.kdetail__state {
  padding: 60px 0;
  text-align: center;
  color: var(--text-dim);
}
.kdetail__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
  margin-bottom: 10px;
  font-size: 0.82rem;
  color: var(--text-3);
}
.kdetail__type {
  padding: 2px 10px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.72rem;
}
.kdetail__author { color: var(--text-dim); }
.kdetail__title {
  margin: 0 0 10px;
  font-size: 1.6rem;
  line-height: 1.35;
}
.kdetail__lic {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: var(--surface);
  margin-bottom: 24px;
}
.kdetail__lic-name { font-weight: 600; font-size: 0.88rem; }
.pill {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.72rem;
}
.pill--ok { background: #ecfdf5; color: #047857; }
.pill--no { background: #fef2f2; color: #b91c1c; }

/* ---- Markdown 渲染 ---- */
.kdetail__content {
  margin-bottom: 24px;
}
.markdown-body {
  font-size: 1rem;
  line-height: 1.75;
  color: var(--text);
}
.markdown-body :deep(h1),
.markdown-body :deep(h2),
.markdown-body :deep(h3) {
  margin-top: 1.6em;
  margin-bottom: 0.5em;
  font-weight: 600;
  line-height: 1.3;
}
.markdown-body :deep(h1) { font-size: 1.4rem; }
.markdown-body :deep(h2) { font-size: 1.2rem; }
.markdown-body :deep(h3) { font-size: 1.08rem; }
.markdown-body :deep(p) { margin: 0.8em 0; }
.markdown-body :deep(a) { color: var(--accent); text-decoration: none; }
.markdown-body :deep(a:hover) { text-decoration: underline; }
.markdown-body :deep(ul),
.markdown-body :deep(ol) { padding-left: 1.6em; margin: 0.6em 0; }
.markdown-body :deep(li) { margin: 0.25em 0; }
.markdown-body :deep(blockquote) {
  margin: 1em 0;
  padding: 0.4em 1em;
  border-left: 3px solid var(--line);
  background: var(--surface-hover);
  color: var(--text-dim);
  border-radius: 0 8px 8px 0;
}
.markdown-body :deep(code) {
  padding: 1px 6px;
  border-radius: 4px;
  background: var(--surface-hover);
  font-size: 0.86em;
  font-family: 'Consolas', 'Fira Code', monospace;
}
.markdown-body :deep(pre) {
  margin: 1em 0;
  padding: 12px 16px;
  border-radius: 8px;
  background: var(--bg);
  border: 1px solid var(--line);
  overflow-x: auto;
}
.markdown-body :deep(pre code) {
  padding: 0;
  background: transparent;
  font-size: 0.85rem;
}
.markdown-body :deep(table) {
  width: 100%;
  margin: 1em 0;
  border-collapse: collapse;
  font-size: 0.9rem;
}
.markdown-body :deep(th),
.markdown-body :deep(td) {
  padding: 8px 12px;
  border: 1px solid var(--line);
  text-align: left;
}
.markdown-body :deep(th) {
  background: var(--surface-hover);
  font-weight: 600;
}
.markdown-body :deep(hr) {
  border: none;
  border-top: 1px solid var(--line);
  margin: 1.6em 0;
}

/* ---- 翻译控制条 ---- */
.kdetail__bar {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 16px;
  border: 1px dashed var(--line);
  border-radius: 10px;
  background: var(--surface);
  margin-bottom: 20px;
}
.translate-btn {
  padding: 8px 18px;
  border: none;
  border-radius: 8px;
  background: var(--accent, #6366f1);
  color: #fff;
  font-size: 0.88rem;
  cursor: pointer;
  transition: opacity 0.15s;
}
.translate-btn:hover:not(:disabled) { opacity: 0.88; }
.translate-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.kdetail__hint {
  font-size: 0.78rem;
  color: var(--text-3);
}

/* ---- tags + assets ---- */
.kdetail__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 18px;
}
.tag {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-3);
  font-size: 0.72rem;
}
.kdetail__assets {
  margin-top: 12px;
}
.kdetail__assets-head {
  margin: 0 0 8px;
  font-size: 0.82rem;
  color: var(--text-dim);
}
.kdetail__assets-row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

/* ---- 引用格式 + 相关条目 ---- */
.kdetail__section-head {
  margin: 22px 0 10px;
  font-size: 0.82rem;
  color: var(--text-dim);
}
.kdetail__cite-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  margin-bottom: 8px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
}
.kdetail__cite-label {
  flex: none;
  padding-top: 1px;
  font-size: 0.72rem;
  color: var(--text-3);
}
.kdetail__cite-text {
  flex: 1;
  min-width: 0;
  font-size: 0.82rem;
  line-height: 1.6;
  word-break: break-all;
  color: var(--text);
}
.kdetail__cite-copy {
  flex: none;
  padding: 3px 10px;
  border: 1px solid var(--line);
  border-radius: 6px;
  background: transparent;
  color: var(--text-dim);
  font-size: 0.76rem;
  cursor: pointer;
}
.kdetail__cite-copy:hover {
  border-color: var(--accent);
  color: var(--accent);
}
.kdetail__related-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.kdetail__related-link {
  display: inline-flex;
  align-items: baseline;
  gap: 8px;
  color: var(--text);
  text-decoration: none;
}
.kdetail__related-link:hover .kdetail__related-title {
  color: var(--accent);
}
.kdetail__related-type {
  flex: none;
  padding: 1px 7px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-3);
  font-size: 0.7rem;
}
.kdetail__related-title {
  font-size: 0.9rem;
  line-height: 1.5;
}
.kdetail__related-summary {
  margin: 4px 0 0;
  color: var(--text-dim);
  font-size: 0.8rem;
  line-height: 1.6;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
