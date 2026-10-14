<template>
  <button
    v-if="supported"
    type="button"
    class="speak-btn"
    :class="{ 'is-speaking': speaking }"
    :aria-label="speaking ? '停止播报' : `语音播报：${label}`"
    :title="speaking ? '停止播报' : '语音播报'"
    @click.stop="onClick"
  >
    <Square v-if="speaking" :size="13" aria-hidden="true" />
    <Volume2 v-else :size="13" aria-hidden="true" />
    <span>{{ speaking ? '停止' : label }}</span>
  </button>
</template>

<script setup lang="ts">
import { Volume2, Square } from 'lucide-vue-next'
import { useSpeechSynthesis } from '@/composables/useSpeechSynthesis'

const props = withDefaults(
  defineProps<{
    /** 要播报的文本 */
    text?: string
    /** 按钮文案（默认「朗读」） */
    label?: string
  }>(),
  { text: '', label: '朗读' }
)

// 浏览器不支持原生 TTS 时组件自动隐藏（v-if="supported"）
const { supported, speaking, toggle } = useSpeechSynthesis()

function onClick(): void {
  toggle(props.text)
}
</script>

<style scoped>
.speak-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.18rem 0.6rem;
  font-family: var(--font-mono, monospace);
  font-size: 0.72rem;
  letter-spacing: 0.06em;
  color: var(--text-3, #8a8177);
  background: none;
  border: 1px solid var(--line, #e4ded4);
  border-radius: 999px;
  cursor: pointer;
  transition:
    color var(--dur-fast, 0.16s) var(--ease-out, ease),
    border-color var(--dur-fast, 0.16s) var(--ease-out, ease);
}

.speak-btn:hover,
.speak-btn:focus-visible,
.speak-btn.is-speaking {
  color: var(--accent, #8f5e1e);
  border-color: color-mix(in srgb, var(--accent, #8f5e1e) 55%, var(--line, #e4ded4));
}
</style>
