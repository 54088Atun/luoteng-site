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

<script setup lang="ts">
import { computed } from 'vue'
import { useThemeStore } from '@/stores/theme'

const theme = useThemeStore()

// 三套极光双色：展示名 + 色点（取深色主题下的主色，暗底上最准）
const OPTIONS = [
  { key: 'aurora', name: '紫电', dot: '#8b6bff' },
  { key: 'nova', name: '星玫', dot: '#ff5fa2' },
  { key: 'jade', name: '极昼', dot: '#34e0b0' }
]

const label = computed(() => OPTIONS.find((o) => o.key === theme.accent)?.name || '紫电')
</script>

<style scoped>
.accent-toggle {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.4rem 0.65rem;
  border-radius: 10px;
  border: 1px solid var(--glass-line);
  background: color-mix(in srgb, var(--surface) 42%, transparent);
  color: var(--text-dim);
  cursor: pointer;
  font-size: 0.8rem;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-fast) var(--ease-out);
  white-space: nowrap;
}

.accent-toggle:hover {
  border-color: color-mix(in srgb, var(--accent) 55%, transparent);
  color: var(--accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 10%, transparent);
}

.accent-swatches {
  display: inline-flex;
  gap: 3px;
  line-height: 1;
}

.accent-swatches i {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  border: 1.5px solid transparent;
  box-shadow: 0 0 6px -1px currentColor;
  transition: transform 0.2s;
}

.accent-swatches i.on {
  border-color: color-mix(in srgb, var(--text) 80%, transparent);
  transform: scale(1.28);
}

.accent-label {
  font-size: 0.75rem;
}

/* 中窄屏起只保留色点：避免工具簇过宽挤压顶栏导航 */
@media (max-width: 1100px) {
  .accent-label {
    display: none;
  }

  .accent-toggle {
    padding: 0.4rem;
  }
}
</style>
