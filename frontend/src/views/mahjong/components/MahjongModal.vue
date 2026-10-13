<template>
  <div v-if="modelValue" class="mj-modal" @click.self="close">
    <div class="mj-modal-overlay" @click="close"></div>
    <div class="mj-modal-content" :class="{ 'mj-modal-wide': wide }">
      <button class="mj-modal-x" @click="close">✕</button>
      <slot />
    </div>
  </div>
</template>

<script setup lang="ts">
defineProps({
  modelValue: { type: Boolean, default: false },
  wide: { type: Boolean, default: false }
})
const emit = defineEmits(['update:modelValue'])

function close() {
  emit('update:modelValue', false)
}
</script>

<style scoped>
.mj-modal-x {
  position: absolute;
  top: 12px;
  right: 14px;
  background: none;
  border: none;
  color: #888;
  font-size: 18px;
  cursor: pointer;
  transition: color 0.15s;
}
.mj-modal-x:hover { color: var(--bg); }
</style>
