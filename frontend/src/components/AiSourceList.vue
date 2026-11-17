<script setup lang="ts">
/**
 * RAG 检索溯源列表（P0-21 / P0-7 前端侧）
 *
 * 在 AI 回答下方展示「依据：作品《X》、公告《Y》」，支持点击跳转。
 * 既是 RAG 完整度证据，也是 AI 可解释性加分项（P0-11）。
 *
 * 安全：只展示后端给的标题/摘要这类「已被判定为来源」的字段，
 * 不把工具返回的原始正文回显到界面（避免给注入内容一个展示位，OWASP LLM01）。
 * 标题走文本插值自动转义，零 XSS。
 *
 * P1-13：props 已类型化（`AiSource` 见 types/ai.ts）。
 */
import { computed } from 'vue'
import type { AiSource } from '@/types/ai'

const props = withDefaults(defineProps<{ sources?: AiSource[]; idPrefix?: string }>(), {
  sources: () => [],
  idPrefix: ''
})

/** 每条来源的锚点 id：正文【n】点击后滚动到这里 */
function anchorId(i: number): string | undefined {
  return props.idPrefix ? `${props.idPrefix}-src-${i + 1}` : undefined
}

const items = computed(() =>
  (props.sources || [])
    .map((s) => ({
      kind: s.kind || 'page',
      title: (s.title || '').trim(),
      href: s.href || '',
      snippet: (s.snippet || '').trim()
    }))
    .filter((s) => s.title !== '')
)

// 来源类型 → 人话标签
const kindLabel: Record<string, string> = {
  artwork: '作品',
  announcement: '公告',
  faq: '问答',
  page: '页面'
}
const labelOf = (k: string): string => kindLabel[k] || '来源'

/**
 * 站内路径判定：以单个 `/` 开头（`//host` 属协议相对外链，排除）。
 * 站内走 router-link 做 SPA 内跳，外链才用原生 a 新标签打开，
 * 此前一律用 `<a href>`，点「依据」会整页重载，丢掉当前会话与滚动位置。
 */
const isInternal = (href: string): boolean => href.startsWith('/') && !href.startsWith('//')
</script>

<template>
  <nav v-if="items.length" class="ai-source" aria-label="回答依据来源">
    <span class="ai-source__head">依据：</span>
    <ul class="ai-source__list">
      <li v-for="(s, i) in items" :id="anchorId(i)" :key="i" class="ai-source__item">
        <router-link
          v-if="s.href && isInternal(s.href)"
          :to="s.href"
          class="ai-source__link"
          :title="s.snippet || s.title"
        >
          <span class="ai-source__kind">{{ labelOf(s.kind) }}</span>
          <span class="ai-source__title">{{ s.title }}</span>
        </router-link>
        <a
          v-else-if="s.href"
          :href="s.href"
          class="ai-source__link"
          :title="s.snippet || s.title"
          target="_blank"
          rel="noopener noreferrer"
        >
          <span class="ai-source__kind">{{ labelOf(s.kind) }}</span>
          <span class="ai-source__title">{{ s.title }}</span>
        </a>
        <span v-else class="ai-source__link" :title="s.snippet || s.title">
          <span class="ai-source__kind">{{ labelOf(s.kind) }}</span>
          <span class="ai-source__title">{{ s.title }}</span>
        </span>
      </li>
    </ul>
  </nav>
</template>

<style scoped>
.ai-source {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 0.3em 0.5em;
  margin-top: 0.6em;
  font-size: 0.78rem;
  line-height: 1.6;
  color: var(--text-dim);
}

.ai-source__item {
  border-radius: 999px;
  transition: background 0.2s ease;
}

/* 正文【n】点击后短暂高亮对应来源 */
.ai-source__item.is-cite-target {
  background: color-mix(in srgb, var(--accent) 16%, transparent);
}

.ai-source__head {
  flex-shrink: 0;
}

.ai-source__list {
  display: flex;
  flex-wrap: wrap;
  gap: 0.3em 0.5em;
  list-style: none;
  margin: 0;
  padding: 0;
}

.ai-source__link {
  display: inline-flex;
  align-items: center;
  gap: 0.35em;
  max-width: 100%;
  padding: 0.05em 0.55em;
  border: 1px solid var(--border);
  border-radius: 999px;
  background: color-mix(in srgb, var(--surface) 70%, transparent);
  color: var(--accent);
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: background 0.15s ease;
}

.ai-source__link:hover {
  background: color-mix(in srgb, var(--accent) 12%, transparent);
}

.ai-source__kind {
  flex-shrink: 0;
  font-size: 0.9em;
  opacity: 0.8;
}

.ai-source__title {
  overflow: hidden;
  text-overflow: ellipsis;
}
</style>
