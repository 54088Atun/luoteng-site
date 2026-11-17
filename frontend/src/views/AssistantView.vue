<script setup lang="ts">
/**
 * 前台助手页「小筒」（W8）
 *
 * 与悬浮客服的关系：客服走 `/api/chatbot_stream.php`（问答 + 5 个客服工具），
 * 本页走 `/api/agent/agent_run.php`（会规划、会调 4 个只读工具、有预算刹车）。
 * 两者共用同一形象与 SSE 解析器（useAi.streamAiRequest），但帧集合不同：
 * 本页额外消费 `plan` / `observation` / `ui` 三帧，并展示 `done.run_id` / `cost`。
 *
 * 交互约定：
 *   - 发送后立即插入 assistant 占位消息，plan 帧到达就渲染计划条；
 *   - 每步 observation 追加为一条可折叠的执行摘要（用户能看见「查了什么」）；
 *   - `ui` 帧与 `done.ui.blocks` 都按 type+标题+首个 id 去重后合并；
 *   - 额度超限（quota_exceeded）单独提示，不当作普通错误；
 *   - 用户可随时「停止」，已生成内容保留。
 */
import { computed, nextTick, onBeforeUnmount, ref } from 'vue'
import { useRoute } from 'vue-router'
import { streamAgent } from '@/composables/useAi'
import type { Cancellable, StreamResult } from '@/composables/useAi'
import AssistantUiBlocks from '@/components/AssistantUiBlocks.vue'
import AiSourceList from '@/components/AiSourceList.vue'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'
import { ASSISTANT_UI_BLOCK_TYPES } from '@/types/ai'
import type { AgentObservation, AgentPlanStep, AiSource, AssistantUiBlock } from '@/types/ai'

interface AssistantMessage {
  id: number
  role: 'user' | 'assistant'
  text: string
  streaming: boolean
  stopped: boolean
  plan: AgentPlanStep[]
  observations: AgentObservation[]
  blocks: AssistantUiBlock[]
  sources: AiSource[]
  ai: boolean
  fallback: boolean
  error: string
  cost: number
  steps: number
}

const route = useRoute()

const messages = ref<AssistantMessage[]>([])
const draft = ref('')
const busy = ref(false)
const quotaUsed = ref<number | null>(null)
const quotaLimit = ref<number | null>(null)
const bodyRef = ref<HTMLElement | null>(null)
const following = ref(true)

let seq = 0
let cancelRun: Cancellable<StreamResult> | null = null

const QUICK_ASKS = [
  '帮我找 8 张可商用的 16:9 图片',
  '素材 3334 能印在淘宝包装上吗',
  'CC0 和 CC BY 许可有什么区别',
  '图标素材怎么改颜色'
]

const EXAMPLES = [
  { title: '找素材', desc: '按主题、许可、比例筛选，给出可点开的素材卡' },
  { title: '查许可', desc: '说清能否商用、要不要署名、怎么署名' },
  { title: '答知识', desc: '从知识库找教程与问答，附站内链接' }
]

const quotaText = computed(() => {
  if (quotaUsed.value === null || quotaLimit.value === null) return ''
  return `今日已用 ${quotaUsed.value} / ${quotaLimit.value} 次`
})

/* ------------------------------------------------------------------ */
/* 帧数据收窄（后端字段视为 unknown）                                   */
/* ------------------------------------------------------------------ */

function asRecord(v: unknown): Record<string, unknown> {
  return v && typeof v === 'object' ? (v as Record<string, unknown>) : {}
}

function asPlanSteps(v: unknown): AgentPlanStep[] {
  const list = Array.isArray(v) ? v : []
  const out: AgentPlanStep[] = []
  list.forEach((raw, i) => {
    const r = asRecord(raw)
    const label = typeof r.label === 'string' ? r.label : ''
    if (!label) return
    out.push({
      id: typeof r.id === 'number' ? r.id : i + 1,
      tool: typeof r.tool === 'string' ? r.tool : '',
      label
    })
  })
  return out
}

function asObservation(v: unknown): AgentObservation | null {
  const r = asRecord(v)
  const summary = typeof r.summary === 'string' ? r.summary : ''
  if (!summary) return null
  return {
    step_id: typeof r.step_id === 'number' ? r.step_id : 0,
    tool: typeof r.tool === 'string' ? r.tool : '',
    ok: r.ok === true,
    summary,
    refs: asSources(r.refs)
  }
}

function asSources(v: unknown): AiSource[] {
  if (!Array.isArray(v)) return []
  const out: AiSource[] = []
  v.forEach((raw) => {
    const r = asRecord(raw)
    const title = typeof r.title === 'string' ? r.title : ''
    if (!title) return
    out.push({
      kind: typeof r.kind === 'string' ? (r.kind as AiSource['kind']) : 'page',
      title,
      href: typeof r.href === 'string' ? r.href : undefined,
      id: typeof r.id === 'number' || typeof r.id === 'string' ? r.id : undefined,
      snippet: typeof r.snippet === 'string' ? r.snippet : undefined
    })
  })
  return out
}

/** 正文片段：普通文本或【n】引用编号 */
interface TextSegment {
  text?: string
  cite?: number
}

/** 把正文按【n】拆成片段，渲染时引用可点击、其余文本原样插值（零 XSS） */
function textSegments(text: string): TextSegment[] {
  const out: TextSegment[] = []
  const re = /【(\d{1,2})】/g
  let last = 0
  for (const m of text.matchAll(re)) {
    const at = m.index ?? 0
    if (at > last) out.push({ text: text.slice(last, at) })
    out.push({ cite: Number(m[1]) })
    last = at + m[0].length
  }
  if (last < text.length) out.push({ text: text.slice(last) })
  return out
}

/** 正文【n】→ 对应来源锚点 */
function jumpToSource(msg: AssistantMessage, n: number): void {
  if (n < 1 || n > msg.sources.length) return
  const el = document.getElementById(`msg-${msg.id}-src-${n}`)
  if (!el) return
  el.scrollIntoView({ behavior: 'smooth', block: 'center' })
  el.classList.add('is-cite-target')
  window.setTimeout(() => el.classList.remove('is-cite-target'), 1200)
}

/** 支持 `{ blocks: [...] }` 形状（助手端点） */
function asBlocks(v: unknown): AssistantUiBlock[] {
  const r = asRecord(v)
  const list = Array.isArray(v) ? v : Array.isArray(r.blocks) ? r.blocks : []
  const known = ASSISTANT_UI_BLOCK_TYPES as readonly string[]
  const out: AssistantUiBlock[] = []
  list.forEach((raw) => {
    const b = asRecord(raw)
    const type = typeof b.type === 'string' ? b.type : ''
    if (!known.includes(type) || !Array.isArray(b.items) || b.items.length === 0) return
    out.push(raw as AssistantUiBlock)
  })
  return out
}

/** UI 块去重：同一工具被多个步骤调用时会出现重复块 */
function blockKey(b: AssistantUiBlock): string {
  const first = b.items[0] as unknown as Record<string, unknown>
  const id = first && (typeof first.id === 'number' || typeof first.id === 'string') ? String(first.id) : ''
  return `${b.type}|${b.title || ''}|${id}`
}

function mergeBlocks(prev: AssistantUiBlock[], next: AssistantUiBlock[]): AssistantUiBlock[] {
  const seen = new Set(prev.map(blockKey))
  const out = [...prev]
  next.forEach((b) => {
    const key = blockKey(b)
    if (seen.has(key)) return
    seen.add(key)
    out.push(b)
  })
  return out
}

/* ------------------------------------------------------------------ */
/* 滚动跟随                                                            */
/* ------------------------------------------------------------------ */

function onBodyScroll(): void {
  const el = bodyRef.value
  if (!el) return
  following.value = el.scrollHeight - el.scrollTop - el.clientHeight < 80
}

async function scrollToBottom(): Promise<void> {
  if (!following.value) return
  await nextTick()
  const el = bodyRef.value
  if (el) el.scrollTop = el.scrollHeight
}

function jumpToLatest(): void {
  following.value = true
  scrollToBottom()
}

/* ------------------------------------------------------------------ */
/* 发送与停止                                                          */
/* ------------------------------------------------------------------ */

function newAssistantMessage(): AssistantMessage {
  return {
    id: ++seq,
    role: 'assistant',
    text: '',
    streaming: true,
    stopped: false,
    plan: [],
    observations: [],
    blocks: [],
    sources: [],
    ai: false,
    fallback: false,
    error: '',
    cost: 0,
    steps: 0
  }
}

function finalize(msg: AssistantMessage, patch: Partial<AssistantMessage> = {}): void {
  Object.assign(msg, patch, { streaming: false })
}

async function send(goal?: string): Promise<void> {
  const text = (goal ?? draft.value).trim()
  if (!text || busy.value) return
  if (text.length > 300) {
    draft.value = text.slice(0, 300)
    return
  }
  draft.value = ''
  following.value = true

  // 先取历史再插入本轮用户消息：历史只用于规划，不进入回答事实
  const history = buildHistory(messages.value)
  const userMsg: AssistantMessage = {
    ...newAssistantMessage(),
    role: 'user',
    text,
    streaming: false
  }
  messages.value.push(userMsg)
  const reply = newAssistantMessage()
  messages.value.push(reply)
  await runAgent(text, reply, history)
}

/** 最近 1–2 轮（最多 4 条）文本消息，逐条截断 150 字 */
function buildHistory(before: AssistantMessage[]): Array<{ role: 'user' | 'assistant'; content: string }> {
  return before
    .filter((m) => !m.streaming && m.text.trim() !== '')
    .slice(-4)
    .map((m) => ({ role: m.role, content: m.text.trim().slice(0, 150) }))
}

/** 真正发起一轮 Agent（重试也走这里，避免重复插入用户消息） */
async function runAgent(
  goal: string,
  reply: AssistantMessage,
  history: Array<{ role: 'user' | 'assistant'; content: string }> = []
): Promise<void> {
  busy.value = true
  following.value = true
  await scrollToBottom()

  try {
    cancelRun = streamAgent(goal, {
      history,
      onMeta: (data: unknown) => {
        const r = asRecord(data)
        if (typeof r.used === 'number') quotaUsed.value = r.used
        if (typeof r.limit === 'number') quotaLimit.value = r.limit
      },
      onPlan: (data: unknown) => {
        reply.plan = asPlanSteps(asRecord(data).steps)
        void scrollToBottom()
      },
      onObservation: (data: unknown) => {
        const obs = asObservation(data)
        if (obs) {
          reply.observations.push(obs)
          void scrollToBottom()
        }
      },
      onUi: (data: unknown) => {
        reply.blocks = mergeBlocks(reply.blocks, asBlocks(data))
        void scrollToBottom()
      },
      onDelta: (data: unknown) => {
        const t = asRecord(data).text
        if (typeof t === 'string' && t) {
          reply.text += t
          void scrollToBottom()
        }
      },
      onError: (data: unknown) => {
        const r = asRecord(data)
        const code = typeof r.code === 'string' ? r.code : ''
        const msg = typeof r.msg === 'string' ? r.msg : ''
        reply.error = msg || '这次没有顺利跑完，请稍后再试'
        // 额度超限：顺带把服务端的额度数字展示出来，避免用户反复重试
        if (code === 'quota_exceeded') {
          if (typeof r.used === 'number') quotaUsed.value = r.used
          if (typeof r.limit === 'number') quotaLimit.value = r.limit
        }
        finalize(reply)
      },
      onDone: (data: unknown) => {
        const r = asRecord(data)
        if (r.ok === true) {
          reply.ai = r.ai_generated === true
          reply.fallback = r.fallback === true
          reply.cost = typeof r.cost === 'number' ? r.cost : 0
          reply.steps = typeof r.steps === 'number' ? r.steps : reply.observations.length
          reply.sources = asSources(r.sources)
          reply.blocks = mergeBlocks(reply.blocks, asBlocks(r.ui))
          // meta 是「本次开始前」的已用次数，成功收尾后本地 +1，避免首轮一直显示 0
          if (quotaUsed.value !== null) {
            const next = quotaUsed.value + 1
            quotaUsed.value = quotaLimit.value !== null ? Math.min(quotaLimit.value, next) : next
          }
        }
        finalize(reply)
      }
    })

    const res = await cancelRun
    if (reply.streaming) {
      finalize(reply, {
        stopped: res.cancelled === true,
        error: res.ok ? '' : res.message || '回答中断了，请再试一次'
      })
    }
  } catch {
    finalize(reply, { error: '网络异常，请稍后再试' })
  } finally {
    cancelRun = null
    busy.value = false
    await scrollToBottom()
  }
}

function stop(): void {
  if (cancelRun) cancelRun.cancel()
}

function retry(msg: AssistantMessage): void {
  const idx = messages.value.findIndex((m) => m.id === msg.id)
  if (idx < 1) return
  const prev = messages.value[idx - 1]
  if (prev.role !== 'user') return
  const reply = newAssistantMessage()
  const history = buildHistory(messages.value.slice(0, idx - 1))
  messages.value.splice(idx, 1, reply)
  void runAgent(prev.text, reply, history)
}

function onComposerKeydown(e: KeyboardEvent): void {
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
    e.preventDefault()
    void send()
  }
}

onBeforeUnmount(() => {
  if (cancelRun) cancelRun.cancel()
})

// 支持 /assistant?q=... 直接带问题进入
const initial = typeof route.query.q === 'string' ? route.query.q.trim() : ''
if (initial) void send(initial)
</script>

<template>
  <section class="assistant">
    <header class="assistant__head">
      <div class="assistant__id">
        <span class="assistant__avatar" aria-hidden="true">筒</span>
        <div>
          <h1>小筒 · 素材导览助手</h1>
          <p>会先规划、再查素材库与知识库，给出可点开的依据；查不到会直接说。</p>
        </div>
      </div>
      <p v-if="quotaText" class="assistant__quota">{{ quotaText }}</p>
    </header>

    <div class="assistant__body-wrap">
      <div ref="bodyRef" class="assistant__body" @scroll="onBodyScroll">
        <div v-if="!messages.length" class="assistant__empty">
          <p class="assistant__empty-title">可以这样问</p>
          <div class="assistant__examples">
            <div v-for="ex in EXAMPLES" :key="ex.title" class="assistant__example">
              <p class="assistant__example-title">{{ ex.title }}</p>
              <p class="assistant__example-desc">{{ ex.desc }}</p>
            </div>
          </div>
          <div class="assistant__chips">
            <button v-for="q in QUICK_ASKS" :key="q" type="button" class="chip" @click="send(q)">{{ q }}</button>
          </div>
        </div>

        <div
          v-for="m in messages"
          :key="m.id"
          class="msg"
          :class="m.role === 'user' ? 'msg--user' : 'msg--ai'"
        >
          <div v-if="m.role === 'assistant'" class="msg__col">
            <!-- plan 帧：本次计划 -->
            <ol v-if="m.plan.length" class="plan">
              <li v-for="s in m.plan" :key="s.id" class="plan__item">
                <span class="plan__no">{{ s.id }}</span>
                <span class="plan__label">{{ s.label }}</span>
              </li>
            </ol>

            <!-- observation 帧：每步执行摘要 -->
            <ul v-if="m.observations.length" class="obs">
              <li v-for="(o, i) in m.observations" :key="i" class="obs__item" :class="{ 'is-fail': !o.ok }">
                <span class="obs__dot" aria-hidden="true"></span>
                <span class="obs__text">{{ o.summary }}</span>
              </li>
            </ul>

            <div class="bubble">
              <span v-if="m.streaming && !m.text" class="typing" aria-label="正在生成">
                <span></span><span></span><span></span>
              </span>
              <p v-else-if="m.text" class="bubble__text">
                <template v-for="(seg, i) in textSegments(m.text)" :key="i">
                  <button
                    v-if="seg.cite"
                    type="button"
                    class="bubble__cite"
                    :disabled="seg.cite > m.sources.length"
                    :title="seg.cite <= m.sources.length ? m.sources[seg.cite - 1]?.title : '该编号没有对应来源'"
                    @click="jumpToSource(m, seg.cite)"
                  >【{{ seg.cite }}】</button>
                  <span v-else>{{ seg.text }}</span>
                </template>
              </p>
              <p v-if="m.stopped && !m.error" class="bubble__flag">已停止生成</p>
              <p v-if="m.error" class="bubble__error">
                {{ m.error }}
                <button v-if="!m.streaming" type="button" class="bubble__retry" @click="retry(m)">重试</button>
              </p>
              <AiGeneratedBadge v-if="m.ai" variant="block" note="回复" />
            </div>

            <AssistantUiBlocks v-if="m.blocks.length" :blocks="m.blocks" />
            <AiSourceList v-if="m.sources.length" :sources="m.sources" :id-prefix="'msg-' + m.id" />

            <p v-if="!m.streaming && m.steps > 0" class="msg__meta">
              执行 {{ m.steps }} 步<span v-if="m.cost > 0"> · 本次消耗约 ¥{{ m.cost.toFixed(4) }}</span>
              <span v-if="m.fallback"> · 已降级为检索结果</span>
            </p>
          </div>

          <div v-else class="msg__user">{{ m.text }}</div>
        </div>
      </div>

      <button v-if="!following" type="button" class="jump" @click="jumpToLatest">↓ 回到最新</button>
    </div>

    <form class="composer" @submit.prevent="send()">
      <textarea
        v-model="draft"
        class="composer__input"
        rows="2"
        maxlength="300"
        placeholder="问小筒：找素材、查许可、问知识库…（Enter 发送，Shift+Enter 换行）"
        :disabled="busy"
        @keydown="onComposerKeydown"
      ></textarea>
      <div class="composer__actions">
        <span class="composer__hint">免费 20 次/日 · 结果仅供参考</span>
        <button v-if="busy" type="button" class="btn btn--ghost" @click="stop">停止</button>
        <button v-else type="submit" class="btn" :disabled="!draft.trim()">发送</button>
      </div>
    </form>
  </section>
</template>

<style scoped>
.assistant {
  max-width: 880px;
  margin: 0 auto;
  padding: 24px 16px 40px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.assistant__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.assistant__id {
  display: flex;
  align-items: center;
  gap: 12px;
}

.assistant__avatar {
  flex: 0 0 auto;
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  font-size: 18px;
  font-weight: 700;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 14%, var(--surface));
  border: 1px solid color-mix(in srgb, var(--accent) 30%, var(--border));
}

.assistant__head h1 {
  margin: 0;
  font-size: 20px;
  line-height: 1.3;
  color: var(--text);
}

.assistant__head p {
  margin: 4px 0 0;
  font-size: 13px;
  line-height: 1.6;
  color: var(--text-dim);
}

.assistant__quota {
  margin: 0;
  padding: 4px 10px;
  border-radius: 999px;
  border: 1px solid var(--border);
  font-size: 12px;
  color: var(--text-dim);
  white-space: nowrap;
}

/* ---------------- 消息区 ---------------- */
.assistant__body-wrap {
  position: relative;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: color-mix(in srgb, var(--surface) 96%, transparent);
  overflow: hidden;
}

.assistant__body {
  max-height: min(62vh, 640px);
  min-height: 260px;
  overflow-y: auto;
  padding: 16px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.assistant__empty {
  margin: auto 0;
  padding: 8px 0;
}

.assistant__empty-title {
  margin: 0 0 10px;
  font-size: 13px;
  color: var(--text-dim);
}

.assistant__examples {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 8px;
  margin-bottom: 12px;
}

.assistant__example {
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface);
}

.assistant__example-title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
}

.assistant__example-desc {
  margin: 4px 0 0;
  font-size: 12px;
  line-height: 1.5;
  color: var(--text-dim);
}

.assistant__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.chip {
  padding: 6px 12px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  font-size: 12.5px;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease;
}

.chip:hover {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 8%, var(--surface));
}

.msg {
  display: flex;
}

.msg--user {
  justify-content: flex-end;
}

.msg--ai {
  justify-content: flex-start;
}

.msg__col {
  width: 100%;
  max-width: 100%;
}

.msg__user {
  max-width: 78%;
  padding: 9px 13px;
  border-radius: 14px 14px 4px 14px;
  background: color-mix(in srgb, var(--accent) 14%, var(--surface));
  color: var(--text);
  font-size: 13.5px;
  line-height: 1.6;
  white-space: pre-wrap;
  word-break: break-word;
}

.msg__meta {
  margin: 6px 0 0;
  font-size: 11px;
  color: var(--text-dim);
}

/* ---------------- 计划 / 观察 ---------------- */
.plan {
  list-style: none;
  margin: 0 0 8px;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.plan__item {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px 3px 4px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  font-size: 11.5px;
  color: var(--text-dim);
}

.plan__no {
  width: 16px;
  height: 16px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-size: 10px;
  font-weight: 700;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
}

.plan__label {
  color: var(--text);
}

.obs {
  list-style: none;
  margin: 0 0 8px;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.obs__item {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  font-size: 11.5px;
  line-height: 1.55;
  color: var(--text-dim);
}

.obs__dot {
  flex: 0 0 6px;
  width: 6px;
  height: 6px;
  margin-top: 6px;
  border-radius: 50%;
  background: var(--accent);
}

.obs__item.is-fail .obs__dot {
  background: var(--text-dim);
}

.obs__text {
  word-break: break-word;
}

/* ---------------- 气泡 ---------------- */
.bubble {
  padding: 11px 14px;
  border-radius: 14px 14px 14px 4px;
  border: 1px solid var(--border);
  background: var(--surface);
}

.bubble__text {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.7;
  color: var(--text);
  white-space: pre-wrap;
  word-break: break-word;
}

.bubble__cite {
  margin: 0 1px;
  padding: 0;
  border: 0;
  background: none;
  color: var(--accent);
  font: inherit;
  cursor: pointer;
}

.bubble__cite:hover:not(:disabled) {
  text-decoration: underline;
}

.bubble__cite:disabled {
  color: var(--text-dim);
  cursor: default;
}

.bubble__flag {
  margin: 6px 0 0;
  font-size: 11px;
  color: var(--text-dim);
}

.bubble__error {
  margin: 6px 0 0;
  font-size: 12px;
  color: var(--text);
  line-height: 1.6;
}

.bubble__retry {
  margin-left: 6px;
  padding: 2px 8px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--accent);
  font-size: 11px;
  cursor: pointer;
}

.typing {
  display: inline-flex;
  gap: 4px;
  padding: 2px 0;
}

.typing span {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--text-dim);
  animation: blink 1.2s infinite ease-in-out;
}

.typing span:nth-child(2) {
  animation-delay: 0.15s;
}

.typing span:nth-child(3) {
  animation-delay: 0.3s;
}

@keyframes blink {
  0%, 80%, 100% { opacity: 0.25; }
  40% { opacity: 1; }
}

/* ---------------- 回到最新 ---------------- */
.jump {
  position: absolute;
  right: 14px;
  bottom: 12px;
  padding: 5px 12px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--accent);
  font-size: 12px;
  cursor: pointer;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
}

/* ---------------- 输入区 ---------------- */
.composer {
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface);
  padding: 10px;
}

.composer__input {
  width: 100%;
  min-height: 48px;
  max-height: 140px;
  resize: vertical;
  border: 0;
  outline: none;
  background: transparent;
  color: var(--text);
  font-size: 13.5px;
  line-height: 1.6;
  font-family: inherit;
}

.composer__input::placeholder {
  color: var(--text-dim);
}

.composer__actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  padding-top: 6px;
}

.composer__hint {
  margin-right: auto;
  font-size: 11px;
  color: var(--text-dim);
}

.btn {
  padding: 7px 18px;
  border-radius: 999px;
  border: 1px solid var(--accent);
  background: var(--accent);
  color: #fff;
  font-size: 13px;
  cursor: pointer;
  transition: opacity 0.15s ease;
}

.btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.btn--ghost {
  background: transparent;
  color: var(--accent);
}

@media (max-width: 640px) {
  .assistant {
    padding: 16px 12px 28px;
  }

  .assistant__body {
    max-height: 58vh;
    padding: 12px;
  }

  .msg__user {
    max-width: 88%;
  }
}
</style>
