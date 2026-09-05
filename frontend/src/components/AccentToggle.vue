<template>
  <button
    class="accent-toggle"
    :title="`强调色：${label}，点击切换`"
    :aria-label="`切换强调色，当前：${label}`"
    @click="theme.cycleAccent()"
  >
    <span class="accent-swatches" aria-hidden="true">
      <i
        v-for="opt in OPTIONS"
        :key="opt.key"
        :class="{ on: theme.accent === opt.key }"
        :style="{ background: opt.dot }"
      ></i>
    </span>
    <span class="accent-label">{{ label }}</span>
  </button>
</template>

<script setup>
import { computed } from 'vue'
import { useThemeStore } from '@/stores/theme.js'

const theme = useThemeStore()

// 三套强调色：展示名 + 色点（浅色主色）
const OPTIONS = [
  { key: 'teal', name: '青瓷', dot: '#8cb4c5' },
  { key: 'gold', name: '暖金', dot: '#c9a96e' },
  { key: 'rose', name: '雾粉', dot: '#c08da4' }
]

const label = computed(() => OPTIONS.find((o) => o.key === theme.accent)?.name || '青瓷')
</script>

<style scoped>
.accent-toggle {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.6rem;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  cursor: pointer;
  font-size: 0.8rem;
  transition: all 0.25s ease;
  white-space: nowrap;
}

.accent-toggle:hover {
  border-color: var(--accent);
  color: var(--accent);
  box-shadow: 0 0 12px var(--accent-glow);
}

.accent-swatches {
  display: inline-flex;
  gap: 2px;
  line-height: 1;
}

.accent-swatches i {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  border: 1.5px solid transparent;
  transition: transform 0.2s;
}

.accent-swatches i.on {
  border-color: var(--text);
  transform: scale(1.25);
}

.accent-label {
  font-size: 0.75rem;
}

@media (max-width: 768px) {
  .accent-label {
    display: none;
  }

  .accent-toggle {
    padding: 0.4rem;
  }
}
</style>
