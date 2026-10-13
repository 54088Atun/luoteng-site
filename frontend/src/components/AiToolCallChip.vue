<script setup lang="ts">
/**
 * 工具调用胶囊（P0-18）
 *
 * 展示「模型查了什么站点数据、命中什么结果」——只用后端给的人话摘要（label），
 * 不展示工具名之外的任何原始数据：工具返回的正文可能含用户投稿标题/标签，
 * 把正文回显到界面等于给注入内容一个展示位（OWASP LLM01）。
 * 工具名仅在 title 里保留，便于排查问题时对照日志。
 */
import { computed } from 'vue'

const props = defineProps({
  // 工具名，如 search_artworks；只进 title，不作为主文案（对访客不可读）
  name: { type: String, default: '' },
  // 人话摘要，如「检索作品 · 命中 3 条」
  label: { type: String, default: '' },
  ok: { type: Boolean, default: true },
  ms: { type: Number, default: 0 }
})

const text = computed(() => props.label || props.name || '查询站点数据')
const stateText = computed(() => (props.ok ? '调用成功' : '调用失败，已忽略'))

const title = computed(() => {
  const parts: string[] = []
  if (props.name) parts.push(`工具：${props.name}`)
  parts.push(stateText.value)
  if (props.ms > 0) parts.push(`耗时 ${props.ms}ms`)
  return parts.join(' · ')
})
</script>

<template>
  <span class="tool-chip" :class="{ 'tool-chip--fail': !ok }" :title="title">
    <span class="tool-chip__dot" aria-hidden="true"></span>
    <span class="tool-chip__label">{{ text }}</span>
    <span v-if="ms > 0" class="tool-chip__ms">{{ ms }}ms</span>
    <!-- 成功与否不能只靠颜色传达：补一段读屏可读的状态文字 -->
    <span class="sr-only">{{ stateText }}</span>
  </span>
</template>

<style scoped>
.tool-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.4em;
  max-width: 100%;
  padding: 0.1em 0.6em;
  border: 1px solid var(--border);
  border-radius: 999px;
  background: color-mix(in srgb, var(--surface) 70%, transparent);
  /* 合规/状态类元信息用次级文字色，避免三级色 --text-3（对比度低于 WCAG AA） */
  color: var(--text-dim);
  font-size: 0.7rem;
  line-height: 1.6;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.tool-chip__dot {
  flex-shrink: 0;
  width: 0.36em;
  height: 0.36em;
  border-radius: 50%;
  background: var(--accent);
}

.tool-chip--fail .tool-chip__dot {
  background: var(--state-error);
}

.tool-chip__label {
  overflow: hidden;
  text-overflow: ellipsis;
}

.tool-chip__ms {
  flex-shrink: 0;
  font-family: var(--font-mono);
  font-size: 0.9em;
  opacity: 0.75;
}

/* 读屏专用：视觉上不占位，但保留在无障碍树里 */
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: -1px;
  padding: 0;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}
</style>
