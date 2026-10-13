<script setup lang="ts">
/**
 * 思考轨迹（P0-18 前端侧）
 *
 * 把 SSE 的 thinking / tool_call 两类事件按到达顺序排成一条时间线，
 * 让「AI 在干什么」这件事对访客可见——这也是评审看得到的「agent 感」。
 *
 * 交互约定：
 *   - 生成中默认展开，实时追加；
 *   - 生成结束自动收起（答案已经在下面了，过程留着会挤走正文），
 *     但用户手动点过之后就尊重用户的选择，不再自动收起。
 *
 * P1-13：props 已类型化（`AiTraceStep` 见 types/ai.ts）。
 */
import { computed, ref, watch } from 'vue'
import AiToolCallChip from '@/components/AiToolCallChip.vue'
import type { AiTraceStep } from '@/types/ai'

const props = withDefaults(
  defineProps<{
    /** 有序时间线（思考步 + 工具步） */
    steps?: AiTraceStep[]
    /** 是否仍在生成中 */
    active?: boolean
  }>(),
  {
    steps: () => [],
    active: false
  }
)

const PHASE_LABELS: Record<string, string> = {
  analyze: '理解问题',
  tool: '查询数据',
  answer: '整理回答'
}

const expanded = ref(true)
// 用户是否手动干预过折叠状态
const touched = ref(false)

watch(
  () => props.active,
  (now, before) => {
    if (before && !now && !touched.value) expanded.value = false
  }
)

function toggle(): void {
  touched.value = true
  expanded.value = !expanded.value
}

const toolCount = computed(() => props.steps.filter((s) => s.kind === 'tool').length)

/** 步骤耗时：≥1s 用秒（1 位小数），否则毫秒；无值返回空串 */
function fmtMs(ms?: number | null): string {
  if (ms == null) return ''
  return ms >= 1000 ? (ms / 1000).toFixed(1) + 's' : ms + 'ms'
}

const headText = computed(() => {
  const parts = [`思考过程 · ${props.steps.length} 步`]
  if (toolCount.value > 0) parts.push(`· ${toolCount.value} 次数据查询`)
  return parts.join(' ')
})
</script>

<template>
  <div class="trace" :class="{ 'trace--active': active }">
    <button
      type="button"
      class="trace-head"
      :aria-expanded="expanded ? 'true' : 'false'"
      @click="toggle"
    >
      <span class="trace-dot" aria-hidden="true"></span>
      <span class="trace-title">{{ headText }}</span>
      <span class="trace-caret" :class="{ 'trace-caret--open': expanded }" aria-hidden="true">▾</span>
    </button>

    <ul v-show="expanded" class="trace-list">
      <li v-for="s in steps" :key="s.id" class="trace-item">
        <AiToolCallChip
          v-if="s.kind === 'tool'"
          :name="s.name"
          :label="s.label"
          :ok="s.ok"
          :ms="s.ms ?? undefined"
        />
        <template v-else>
          <span class="trace-phase">{{ PHASE_LABELS[s.phase ?? ''] || '思考' }}</span>
          <span class="trace-text">{{ s.text }}</span>
          <span v-if="fmtMs(s.ms)" class="trace-ms">{{ fmtMs(s.ms) }}</span>
        </template>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.trace {
  border-left: 2px solid var(--border);
  padding-left: 8px;
}

.trace--active {
  border-left-color: var(--accent);
}

.trace-head {
  display: flex;
  align-items: center;
  gap: 6px;
  width: 100%;
  padding: 2px 0;
  background: none;
  border: none;
  cursor: pointer;
  color: var(--text-dim);
  font-size: 0.7rem;
  font-family: inherit;
  text-align: left;
}

.trace-head:hover .trace-title {
  color: var(--text);
}

.trace-dot {
  flex-shrink: 0;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--text-dim);
}

.trace--active .trace-dot {
  background: var(--accent);
  animation: trace-pulse 1.1s ease-in-out infinite;
}

@keyframes trace-pulse {
  0%, 100% { opacity: 0.35; transform: scale(0.85); }
  50% { opacity: 1; transform: scale(1); }
}

.trace-title {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.trace-caret {
  flex-shrink: 0;
  font-size: 0.9em;
  transition: transform var(--dur-fast, 0.16s) ease;
}

.trace-caret--open {
  transform: rotate(180deg);
}

.trace-list {
  list-style: none;
  margin: 2px 0 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.trace-item {
  display: flex;
  align-items: baseline;
  gap: 6px;
  font-size: 0.72rem;
  line-height: 1.5;
  color: var(--text-dim);
  min-width: 0;
}

.trace-phase {
  flex-shrink: 0;
  padding: 0 0.45em;
  border-radius: 4px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.9em;
}

.trace-text {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* 思考步骤耗时（P0-29②）：等宽字体、次级色，不与正文抢视觉 */
.trace-ms {
  flex-shrink: 0;
  font-family: var(--font-mono);
  font-size: 0.9em;
  opacity: 0.7;
}

@media (prefers-reduced-motion: reduce) {
  .trace--active .trace-dot {
    animation: none;
    opacity: 1;
    transform: none;
  }
  .trace-caret {
    transition: none;
  }
}
</style>
