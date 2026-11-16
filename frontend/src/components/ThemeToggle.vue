<template>
  <button
    class="theme-toggle"
    :title="title"
    aria-label="切换主题"
    @click="theme.cycle()"
  >
    <span class="theme-icon" :class="{ rotate: rotating }" @transitionend="rotating = false">
      <component :is="iconComp" :size="15" />
    </span>
    <span class="theme-label">{{ label }}</span>
  </button>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { Moon, Sun, Monitor } from 'lucide-vue-next'
import { useThemeStore } from '@/stores/theme'

const theme = useThemeStore()
const rotating = ref(false)

// 用线性图标替代原先的 emoji（emoji 充当功能图标不符合本站视觉规范）
const iconComp = computed(() => {
  if (theme.mode === 'system') return Monitor
  return theme.isDark ? Moon : Sun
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

.theme-toggle:hover {
  border-color: color-mix(in srgb, var(--accent) 55%, transparent);
  color: var(--accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 10%, transparent);
}

.theme-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
  transition: transform var(--dur-base) var(--ease-out);
}

.theme-icon.rotate {
  transform: rotate(180deg);
}

.theme-label {
  font-size: 0.75rem;
}

/* 中窄屏起只保留图标：避免工具簇过宽挤压顶栏导航 */
@media (max-width: 1100px) {
  .theme-label {
    display: none;
  }

  .theme-toggle {
    padding: 0.4rem;
  }
}
</style>
