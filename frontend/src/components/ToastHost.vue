<script setup lang="ts">
/**
 * Toast 宿主组件（P0-28）：在 App.vue 挂载一次，全站可见。
 * 固定右上角堆叠，消费 stores/toast.ts（P1-13 已 TS 化）。
 */
import { useToastStore } from '@/stores/toast'

const toast = useToastStore()
</script>

<template>
  <div class="toast-host" aria-live="polite" aria-atomic="true">
    <transition-group name="toast" tag="div" class="toast-host__list">
      <div
        v-for="t in toast.items"
        :key="t.id"
        class="toast"
        :class="`toast--${t.type}`"
        role="status"
        @click="toast.dismiss(t.id)"
      >
        <span class="toast__msg">{{ t.message }}</span>
      </div>
    </transition-group>
  </div>
</template>

<style scoped>
.toast-host {
  position: fixed;
  top: 16px;
  right: 16px;
  z-index: 9999;
  pointer-events: none;
}
.toast-host__list {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 8px;
}
.toast {
  pointer-events: auto;
  cursor: pointer;
  max-width: 320px;
  padding: 0.55rem 0.9rem;
  border-radius: var(--radius);
  background: var(--surface);
  border: 1px solid var(--border);
  border-left: 3px solid var(--accent);
  box-shadow: var(--shadow);
  color: var(--text);
  font-size: 0.88rem;
  line-height: 1.5;
  backdrop-filter: blur(4px);
}
.toast--success { border-left-color: #4a7c59; }
.toast--warning { border-left-color: #b07d12; }
.toast--error { border-left-color: var(--state-error); }
.toast--info { border-left-color: var(--accent); }

.toast-enter-active,
.toast-leave-active {
  transition: opacity var(--dur-fast) var(--ease-out),
    transform var(--dur-fast) var(--ease-out);
}
.toast-enter-from {
  opacity: 0;
  transform: translateX(20px);
}
.toast-leave-to {
  opacity: 0;
  transform: translateX(20px);
}
.toast-move {
  transition: transform var(--dur-base) var(--ease-soft);
}
</style>
