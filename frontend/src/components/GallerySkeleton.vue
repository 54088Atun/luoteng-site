<template>
  <div class="gallery-grid" aria-hidden="true">
    <div v-for="n in count" :key="n" class="gallery-card fx-card">
      <div class="card-image">
        <div class="sk-shimmer sk-img" />
      </div>
      <div class="card-body">
        <div class="sk-shimmer sk-tag" />
        <div class="sk-shimmer sk-title" />
        <div class="sk-shimmer sk-line" />
        <div class="sk-shimmer sk-line short" />
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
defineProps({ count: { type: Number, default: 9 } })
</script>

<style scoped>
.gallery-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
  gap: 1.25rem;
}
.sk-shimmer {
  border-radius: var(--radius, 8px);
  background: linear-gradient(
    90deg,
    var(--surface, #eee) 25%,
    var(--line, #e4e4e7) 37%,
    var(--surface, #eee) 63%
  );
  background-size: 400% 100%;
  animation: sk-shimmer 1.4s ease infinite;
}
.sk-img { aspect-ratio: 4 / 3; }
.sk-tag { width: 30%; height: 0.75rem; margin-bottom: 0.6rem; }
.sk-title { width: 80%; height: 1.1rem; margin-bottom: 0.5rem; }
.sk-line { width: 100%; height: 0.7rem; margin-bottom: 0.4rem; }
.sk-line.short { width: 55%; }
.card-body { padding: 0.75rem; }
@keyframes sk-shimmer {
  0% { background-position: 100% 50%; }
  100% { background-position: 0 50%; }
}
@media (prefers-reduced-motion: reduce) {
  .sk-shimmer { animation: none; }
}
</style>
