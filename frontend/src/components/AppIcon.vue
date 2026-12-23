<script setup lang="ts">
import { computed, type Component } from 'vue'
import { BookOpen, Image as ImageIcon, Mail, ShieldCheck } from 'lucide-vue-next'

// 按需注册图标，后续用到新增图标时在这里补充即可
const iconMap: Record<string, Component> = { BookOpen, Image: ImageIcon, Mail, ShieldCheck }

const props = defineProps({
  name: {
    type: String,
    required: true
  },
  size: {
    type: [Number, String],
    default: 20
  },
  strokeWidth: {
    type: [Number, String],
    default: 2
  }
})

const iconComponent = computed(() => iconMap[props.name])
</script>

<template>
  <component
    :is="iconComponent"
    v-if="iconComponent"
    :size="size"
    :stroke-width="strokeWidth"
  />
</template>