<script lang="ts">
export type AssetCardLayout = 'grid' | 'row'
</script>

<script setup lang="ts">
import { computed } from 'vue'
import LicenseBadge from './LicenseBadge.vue'
import type { LicenseType } from './LicenseBadge.vue'

const props = withDefaults(
  defineProps<{
    id: number | string
    title: string
    thumb: string
    licenses: LicenseType[]
    source?: string
    date?: string
    layout?: AssetCardLayout
  }>(),
  {
    source: '',
    date: '',
    layout: 'grid'
  }
)

const detailPath = computed(() => `/assets/${encodeURIComponent(String(props.id))}`)

const sourceShort = computed(() => {
  const s = props.source || ''
  if (!s) return ''
  if (/cleveland/i.test(s)) return 'Cleveland'
  if (/met\b|metmuseum/i.test(s)) return 'The Met'
  if (/iconpark/i.test(s)) return 'IconPark'
  return s.length > 14 ? s.slice(0, 14) + '…' : s
})

const metaText = computed(() => [sourceShort.value, props.date].filter(Boolean).join(' · '))
</script>

<template>
  <article class="asset-card" :class="`asset-card--${layout}`">
    <div class="asset-card__thumb">
      <img :src="thumb" alt="" loading="lazy" decoding="async" />
    </div>

    <div class="asset-card__body">
      <h3 class="asset-card__title">
        <router-link class="asset-card__title-link" :to="detailPath">{{ title }}</router-link>
      </h3>

      <div v-if="licenses.length" class="asset-card__licenses">
        <LicenseBadge v-for="license in licenses" :key="license" :type="license" />
      </div>

      <p v-if="metaText" class="asset-card__meta" :title="props.source">{{ metaText }}</p>
    </div>
  </article>
</template>

<style scoped>
.asset-card {
  position: relative;
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow: hidden;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  transition:
    transform var(--dur-base) var(--ease-spring),
    border-color var(--dur-base) var(--ease-soft);
}

.asset-card:hover {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--accent) 40%, var(--glass-line));
}

.asset-card__thumb {
  overflow: hidden;
  background: var(--surface-hover);
}

.asset-card__thumb img {
  display: block;
  width: 100%;
  aspect-ratio: 4 / 3;
  object-fit: cover;
}

.asset-card__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--space-2);
  min-width: 0;
  padding: var(--space-4);
}

.asset-card__title {
  margin: 0;
  min-width: 0;
  font-size: 16px;
  line-height: 1.4;
}

.asset-card__title-link {
  display: block;
  overflow: hidden;
  color: var(--text);
  text-decoration: none;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.asset-card__title-link::after {
  position: absolute;
  inset: 0;
  content: '';
  border-radius: inherit;
}

.asset-card__title-link:hover {
  color: var(--text);
}

.asset-card__title-link:focus-visible {
  outline: none;
}

.asset-card:has(.asset-card__title-link:focus-visible) {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.asset-card__licenses {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  min-width: 0;
}

.asset-card__meta {
  margin: auto 0 0;
  overflow: hidden;
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.4;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.asset-card--row {
  flex-direction: row;
}

.asset-card--row .asset-card__thumb {
  flex: 0 0 clamp(128px, 38%, 200px);
}

.asset-card--row .asset-card__thumb img {
  height: 100%;
  aspect-ratio: auto;
}

.asset-card--row .asset-card__body {
  justify-content: center;
}
</style>
