<template>
  <button
    class="theme-toggle"
    :title="title"
    aria-label="切换主题"
    @click="theme.cycle()"
  >
    <span class="theme-icon" :class="{ rotate: rotating }" @transitionend="rotating = false">
      {{ icon }}
    </span>
    <span class="theme-label">{{ label }}</span>
  </button>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useThemeStore } from '@/stores/theme.js'

const theme = useThemeStore()
const rotating = ref(false)

const icon = computed(() => {
  if (theme.mode === 'system') return '🌓'
  return theme.isDark ? '🌙' : '☀️'
})

const label = computed(() => {
  if (theme.mode === 'system') return '跟随系统'
  return theme.isDark ? '深色' : '浅色'
})

const title = computed(() => {
  return `当前：${label.value}，点击切换`
})

watch(() => theme.mode, () => {
  rotating.value = true
})
</script>

<style scoped>
.theme-toggle {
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

.theme-toggle:hover {
  border-color: var(--accent);
  color: var(--accent);
  box-shadow: 0 0 12px var(--accent-glow);
}

.theme-icon {
  display: inline-block;
  font-size: 1rem;
  line-height: 1;
  transition: transform 0.3s ease;
}

.theme-icon.rotate {
  transform: rotate(180deg);
}

.theme-label {
  font-size: 0.75rem;
}

@media (max-width: 768px) {
  .theme-label {
    display: none;
  }

  .theme-toggle {
    padding: 0.4rem;
  }
}
</style>
