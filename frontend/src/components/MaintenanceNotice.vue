<template>
  <transition name="notice">
    <div
      v-if="mnt.notice.visible"
      class="pg-notice-mask"
      @click.self="close"
    >
      <div class="pg-notice-card" role="alertdialog" aria-modal="true" :aria-label="`${mnt.notice.name}维护中`">
        <div class="pg-icon" aria-hidden="true">
          <svg viewBox="0 0 48 48" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <g class="pg-gear">
              <circle cx="24" cy="24" r="7" />
              <path d="M24 6v5M24 37v5M6 24h5M37 24h5M12 12l3.5 3.5M32.5 32.5L36 36M36 12l-3.5 3.5M15.5 32.5L12 36" />
            </g>
            <circle cx="24" cy="24" r="2.4" fill="currentColor" stroke="none" />
          </svg>
        </div>
        <p class="pg-eyebrow">Under Maintenance</p>
        <h2 class="pg-title">「{{ mnt.notice.name }}」正在维护中</h2>
        <p class="pg-desc">该页面正在维护升级，暂时无法访问。工程师正在加急处理，请稍后再来看看～</p>
        <div class="pg-actions">
          <router-link to="/" class="pg-btn ghost" @click="close">返回首页</router-link>
          <button type="button" class="pg-btn primary" @click="close">知道了</button>
        </div>
      </div>
    </div>
  </transition>
</template>

<script setup lang="ts">
import { useMaintenance } from '@/composables/useMaintenance.js'

const mnt = useMaintenance()

function close() {
  mnt.closePageNotice()
}
</script>

<style scoped>
.pg-notice-mask {
  position: fixed;
  inset: 0;
  z-index: 6000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(10, 12, 18, 0.42);
  -webkit-backdrop-filter: blur(6px);
  backdrop-filter: blur(6px);
}

.pg-notice-card {
  width: 100%;
  max-width: 400px;
  text-align: center;
  padding: 2.1rem 1.8rem 1.7rem;
  border-radius: 22px;
  background: var(--surface);
  border: 1px solid color-mix(in srgb, var(--accent) 18%, transparent);
  box-shadow: var(--shadow);
}

.pg-icon {
  width: 64px;
  height: 64px;
  margin: 0 auto 0.9rem;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 20px;
  color: var(--accent2);
  background: color-mix(in srgb, var(--accent2) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent2) 22%, transparent);
}

.pg-gear {
  transform-origin: center;
  animation: pg-spin 7s linear infinite;
}

@keyframes pg-spin {
  to { transform: rotate(360deg); }
}

.pg-eyebrow {
  font-size: 0.64rem;
  font-weight: 700;
  letter-spacing: 3px;
  text-transform: uppercase;
  color: var(--accent);
  margin-bottom: 0.35rem;
}

.pg-title {
  font-size: 1.25rem;
  font-weight: 800;
  color: var(--text);
  margin: 0 0 0.6rem;
}

.pg-desc {
  font-size: 0.9rem;
  line-height: 1.8;
  color: var(--text-dim);
  margin: 0 0 1.4rem;
}

.pg-actions {
  display: flex;
  justify-content: center;
  gap: 10px;
  flex-wrap: wrap;
}

.pg-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 96px;
  padding: 0.55rem 1.2rem;
  border-radius: 999px;
  font-size: 0.88rem;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.2s;
  border: none;
  font-family: inherit;
}

.pg-btn.primary {
  background: var(--accent);
  color: var(--accent-ink);
  box-shadow: 0 6px 16px -6px var(--accent-glow);
}

.pg-btn.primary:hover {
  filter: brightness(1.07);
  transform: translateY(-1px);
}

.pg-btn.ghost {
  background: transparent;
  color: var(--text);
  border: 1px solid var(--border);
}

.pg-btn.ghost:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.notice-enter-active,
.notice-leave-active {
  transition: opacity 0.25s ease;
}

.notice-enter-active .pg-notice-card,
.notice-leave-active .pg-notice-card {
  transition: transform 0.25s ease;
}

.notice-enter-from,
.notice-leave-to {
  opacity: 0;
}

.notice-enter-from .pg-notice-card,
.notice-leave-to .pg-notice-card {
  transform: translateY(10px) scale(0.97);
}

@media (prefers-reduced-motion: reduce) {
  .pg-gear {
    animation: none;
  }
}
</style>
