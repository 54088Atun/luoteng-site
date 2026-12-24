<script lang="ts">
export type LicenseType = 'free' | 'attribution' | 'public' | 'noattr' | 'personal'
export type LicenseBadgeSize = 'sm' | 'md' | 'lg'
</script>

<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    type: LicenseType
    size?: LicenseBadgeSize
    label?: string
  }>(),
  {
    size: 'md',
    label: undefined
  }
)

const LICENSE_LABELS: Record<LicenseType, string> = {
  free: '可商用 · 免署名',
  attribution: '可商用 · 需署名',
  public: '公共领域',
  noattr: '无需署名',
  personal: '仅个人使用'
}

const label = computed(() => props.label?.trim() || LICENSE_LABELS[props.type])
</script>

<template>
  <span class="lic-badge" :class="[`lic-badge--${type}`, `lic-badge--${size}`]">
    <i class="lic-badge__dot" aria-hidden="true"></i>
    <span class="lic-badge__label">{{ label }}</span>
  </span>
</template>

<style scoped>
.lic-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 8px;
  border: 1px solid transparent;
  border-radius: var(--radius-pill);
  font-size: 12px;
  line-height: 1;
  white-space: nowrap;
  vertical-align: middle;
}

.lic-badge__dot {
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: currentColor;
  flex: 0 0 auto;
}

.lic-badge__label {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.lic-badge--sm {
  height: 18px;
  padding: 0 6px;
  font-size: 11px;
}

.lic-badge--md {
  height: 22px;
  padding: 0 8px;
  font-size: 12px;
}

.lic-badge--lg {
  height: 36px;
  gap: 8px;
  padding: 0 16px;
  font-size: 15px;
  font-weight: 800;
  border-radius: var(--radius-pill);
}

.lic-badge--lg .lic-badge__dot {
  width: 7px;
  height: 7px;
}

.lic-badge--free {
  color: var(--lic-free);
  background: var(--lic-free-bg);
  border-color: color-mix(in srgb, var(--lic-free) 28%, transparent);
}

.lic-badge--attribution {
  color: var(--lic-attribution);
  background: var(--lic-attribution-bg);
  border-color: color-mix(in srgb, var(--lic-attribution) 28%, transparent);
}

.lic-badge--public {
  color: var(--lic-public);
  background: var(--lic-public-bg);
  border-color: color-mix(in srgb, var(--lic-public) 28%, transparent);
}

.lic-badge--noattr {
  color: var(--lic-noattr);
  background: var(--lic-noattr-bg);
  border-color: color-mix(in srgb, var(--lic-noattr) 28%, transparent);
}

.lic-badge--personal {
  color: var(--lic-personal);
  background: var(--lic-personal-bg);
  border-color: color-mix(in srgb, var(--lic-personal) 28%, transparent);
}

/* 浅色半透明衬底会压低前景对比度，按类型混入正文色以达到 4.5:1 */
:root:not([data-theme='dark']) .lic-badge--free {
  color: color-mix(in srgb, var(--lic-free) 76%, var(--text));
}

:root:not([data-theme='dark']) .lic-badge--attribution {
  color: color-mix(in srgb, var(--lic-attribution) 82%, var(--text));
}

:root:not([data-theme='dark']) .lic-badge--public {
  color: color-mix(in srgb, var(--lic-public) 94%, var(--text));
}
</style>
