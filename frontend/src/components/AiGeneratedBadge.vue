<script setup lang="ts">
/**
 * AI 生成内容显式标识
 *
 * 依据《人工智能生成合成内容标识办法》（2025-09-01 施行）：生成合成内容应具备
 * 显式标识，以文字、图形等方式呈现、且可被用户明显感知。
 *
 * ================== 总开关（2026-10-14 产品决定） ==================
 * 该标识属**合规能力**，现按产品选择**默认不在界面展示**（能力保留、可一键开启）：
 *   - 默认（未配置）：不渲染任何内容；
 *   - 需要对外演示 / 合规展示时：在 `frontend/.env`（或构建环境变量）置
 *     `VITE_AI_LABEL_ENABLED=true` 后重新构建即可恢复全部挂载位。
 * 注意：关闭的只是这一「视觉标识」；后台 `ai_assisted` 粘性追溯字段与 `ai_usage`
 * 日志均不受影响，AI 内容仍可被追溯到「由哪次模型调用生成」。
 * ==================================================================
 *
 * 使用约定（改动 AI 输出展示处时请一并检查）：
 *   1. 内容由**模型生成**时，在展示位挂本组件；
 *   2. 内容来自本地规则 / 关键词兜底（非模型生成）时**不要**挂，避免误标；
 *      例如客服在未配置密钥或模型失败时返回的 FAQ 固定答案，属人工撰写文案。
 *   3. 主文案统一为「由 AI 生成」，需要点明类型时用 note 传入（如「现写」「解读」）。
 */
import { computed } from 'vue'

/** 总开关：仅当显式配置为 'true' 时展示 */
const ENABLED = import.meta.env.VITE_AI_LABEL_ENABLED === 'true'

const props = defineProps({
  // inline：跟在文本末尾的小字药丸；block：独立一行（用于块级内容下方）
  variant: { type: String, default: 'inline' },
  // 附加说明，如「现写」「解读」，用于点明是哪类生成内容
  note: { type: String, default: '' },
  // 悬停说明：补充「AI 内容可能不准确」的提示，降低误导风险
  hint: {
    type: String,
    default: '本内容由 AI 生成，仅供参考，可能存在不准确之处。'
  }
})

const label = computed(() => (props.note ? `由 AI 生成 · ${props.note}` : '由 AI 生成'))
</script>

<template>
  <span
    v-if="ENABLED"
    class="ai-badge"
    :class="`ai-badge--${variant}`"
    :title="hint"
  >
    <span class="ai-badge__icon" aria-hidden="true">✨</span>
    <span class="ai-badge__text">{{ label }}</span>
  </span>
</template>

<style scoped>
.ai-badge {
  display: inline-flex;
  align-items: center;
  gap: 0.3em;
  font-size: 0.68rem;
  line-height: 1.5;
  /* 用次级文字色而非三级：标识属合规信息，需在明暗两色主题下都清晰可辨
     （三级色 --text-3 实测对比度约 3.8，低于 WCAG AA 4.5） */
  color: var(--text-dim);
  border: 1px solid var(--border);
  border-radius: 999px;
  padding: 0.05em 0.6em;
  white-space: nowrap;
  vertical-align: middle;
  user-select: none;
  background: color-mix(in srgb, var(--surface) 70%, transparent);
}

.ai-badge--block {
  display: flex;
  width: fit-content;
  margin-top: 0.6em;
  font-size: 0.7rem;
}

.ai-badge__icon {
  font-size: 0.9em;
  line-height: 1;
  /* 与文字色混合：保证 teal / rose 等强调色下图标同样清晰
     （纯 --accent2 在浅色主题实测最低 2.7，低于图形元素 3:1 门槛；混合后 ≥3.9） */
  color: color-mix(in srgb, var(--accent2) 70%, var(--text));
}

.ai-badge__text {
  letter-spacing: 0.01em;
}
</style>
