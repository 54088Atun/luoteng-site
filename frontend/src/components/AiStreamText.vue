<script setup lang="ts">
/**
 * 流式正文片段（P0-17 前端侧）
 *
 * 只负责「已收到的正文 + 生成中的光标」，不做节流、不做打字机重放：
 * 文本是按上游节奏逐块到达的，再人为延时反而让首字变慢。
 *
 * 无障碍：这里刻意不挂 aria-live。逐 token 更新 live region 会让读屏
 * 把每个字都念一遍（几乎不可用）。对读屏的播报由 ChatBot 在粗粒度里程碑上
 * 用独立的 role="status" 区域完成。
 *
 * ---- 链接化（P0-32） ----
 * 回答里的外链与站内路径会被渲染成可点元素：
 *   - 站内路径 → router-link，SPA 内跳转，不整页重载；
 *   - http(s) 外链 → 新标签打开，带 rel="noopener noreferrer"。
 *
 * 安全口径（两条，缺一不可）：
 *   1. 不使用 v-html。文本被切成「纯文本片段 + 元素片段」数组，全部走模板
 *      插值渲染；模型输出永远进不了 HTML 解析器，从根上没有 XSS 面。
 *   2. 站内路径必须过白名单（对齐 router/index.js 的公开路由）。模型若编造
 *      `/admin/xxx` 或 `/foo/bar`，只会保持纯文本，不会变成能点的链接。
 */
import { computed } from 'vue'

const props = defineProps({
  text: { type: String, default: '' },
  streaming: { type: Boolean, default: false }
})

/**
 * 站内可跳转路径白名单（前缀口径）。
 * 以 `/` 结尾的项表示「必须还有下一段」，例如 `/assets/` 只放行 `/assets/3250`，
 * 不放行光秃秃的 `/assets/`。
 *
 * 维护提醒：router/index.ts 新增公开路由时要同步加到这里，否则新页面的路径
 * 在回答里不会被链接化（只是不可点，不会出错）。
 */
const INTERNAL_PATHS = [
  '/assets',
  '/assets/',
  '/assistant',
  '/kb',
  '/kb/',
  '/contact',
  '/extras',
  '/messages',
  '/profile',
  '/user/',
  '/games',
  '/changelog',
  '/privacy',
  '/maintenance',
  '/forgot-password',
  '/reset-password',
  '/verify-email',
  '/bind-email'
] as const

type Segment =
  | { kind: 'text'; text: string }
  | { kind: 'link'; text: string; href: string; external: boolean }

/** 句末标点不属于链接本体，命中后要还原成普通文本 */
const TRAILING_RE = /[.,;:!?。，、；：！？]+$/
/** 一条候选：http(s) 外链，或以 / 开头的站内路径（引号/括号一律视为边界，避免把「（/gallery）」整段吞掉） */
const CANDIDATE_RE = /https?:\/\/[^\s<>()"'）】]+|\/[^\s<>()"'）】]*/g

function splitTrailing(token: string): [string, string] {
  const tail = token.match(TRAILING_RE)?.[0] ?? ''
  return tail ? [token.slice(0, -tail.length), tail] : [token, '']
}

function isInternalPath(path: string): boolean {
  // query / hash 不参与前缀判定，避免 /gallery?a=1 被判成未知路径
  const bare = path.split(/[?#]/)[0]
  return INTERNAL_PATHS.some((p) =>
    p.endsWith('/')
      ? bare.startsWith(p) && bare.length > p.length
      : bare === p || bare.startsWith(p + '/')
  )
}

function linkify(raw: string): Segment[] {
  const out: Segment[] = []
  if (!raw) return out

  let last = 0
  let m: RegExpExecArray | null
  CANDIDATE_RE.lastIndex = 0

  while ((m = CANDIDATE_RE.exec(raw)) !== null) {
    const token = m[0]
    if (m.index > last) out.push({ kind: 'text', text: raw.slice(last, m.index) })

    const [core, tail] = splitTrailing(token)
    if (/^https?:\/\//i.test(core)) {
      out.push({ kind: 'link', text: core, href: core, external: true })
    } else if (core.length > 1 && isInternalPath(core)) {
      out.push({ kind: 'link', text: core, href: core, external: false })
    } else {
      out.push({ kind: 'text', text: core })
    }
    if (tail) out.push({ kind: 'text', text: tail })

    last = m.index + token.length
  }

  if (last < raw.length) out.push({ kind: 'text', text: raw.slice(last) })
  return out
}

/**
 * 生成中一律按纯文本渲染：半截 URL / 路径会随 token 逐个补全，
 * 中途链接化会让文字反复重排（闪一下）。收尾后再一次性渲染成链接。
 */
const segments = computed<Segment[]>(() =>
  props.streaming ? [{ kind: 'text', text: props.text }] : linkify(props.text)
)
</script>

<template>
  <!-- 模板里刻意把 `>` 写到行首：片段之间不能夹任何空白文本节点，
       否则 pre-wrap 下每个片段前后都会多出一个空格 -->
  <span class="stream-text" :aria-busy="streaming ? 'true' : 'false'"><span class="stream-text__body"><template
      v-for="(seg, i) in segments"
      :key="i"
    ><router-link
        v-if="seg.kind === 'link' && !seg.external"
        :to="seg.href"
        class="stream-link"
      >{{ seg.text }}</router-link><a
        v-else-if="seg.kind === 'link'"
        :href="seg.href"
        class="stream-link stream-link--external"
        target="_blank"
        rel="noopener noreferrer"
      >{{ seg.text }}<span class="stream-link__mark" aria-hidden="true">↗</span></a><template
        v-else
      >{{ seg.text }}</template></template></span><span v-if="streaming" class="stream-caret" aria-hidden="true"></span></span>
</template>

<style scoped>
.stream-text {
  display: inline;
}

/* 换行/空格原样保留，且只承载纯文本节点：
   若把 pre-wrap 提到气泡层，模板缩进会被渲染成可见空白 */
.stream-text__body {
  white-space: pre-wrap;
}

/* 回答里的可点链接：站内走 router-link（SPA 内跳），外链新标签打开 */
.stream-link {
  color: var(--accent);
  text-decoration: underline;
  text-decoration-thickness: 1px;
  text-underline-offset: 2px;
  /* 长 URL 不断行会把气泡撑破 */
  word-break: break-all;
  transition: opacity var(--dur-fast) var(--ease-out);
}

.stream-link:hover {
  opacity: 0.78;
}

.stream-link__mark {
  margin-left: 1px;
  font-size: 0.85em;
  opacity: 0.7;
}

.stream-caret {
  display: inline-block;
  width: 0.42em;
  height: 1em;
  margin-left: 2px;
  vertical-align: -0.14em;
  background: var(--accent);
  border-radius: 1px;
  animation: caret-blink 1s steps(2, start) infinite;
}

@keyframes caret-blink {
  0%, 50% { opacity: 1; }
  50.01%, 100% { opacity: 0.15; }
}

/* 关闭动效时保持「有光标」这一状态提示，只是不再闪烁 */
@media (prefers-reduced-motion: reduce) {
  .stream-caret {
    animation: none;
    opacity: 0.75;
  }
}
</style>
