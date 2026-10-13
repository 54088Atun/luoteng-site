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

// 三套强调色（低饱和莫兰迪）：展示名 + 色点（浅色主色）
const OPTIONS = [
  { key: 'gold', name: '赭金', dot: '#8f5e1e' },
  { key: 'teal', name: '青灰', dot: '#5f7a85' },
  { key: 'rose', name: '灰粉', dot: '#9d7a8c' }
]

const label = computed(() => OPTIONS.find((o) => o.key === theme.accent)?.name || '赭金')
</script>

<style scoped>
.accent-toggle {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.6rem;
  border-radius: 4px;
  border: 1px solid var(--line);
  background: transparent;
  color: var(--text-dim);
  cursor: pointer;
  font-size: 0.8rem;
  transition:
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out);
  white-space: nowrap;
}

.accent-toggle:hover {
  border-color: var(--accent);
  color: var(--accent);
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
