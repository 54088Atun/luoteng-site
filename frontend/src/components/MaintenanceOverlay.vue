<template>
  <transition name="mnt-fade">
    <div v-if="blocked" class="mnt-overlay">
      <div class="mnt-box">
        <div class="mnt-badge">维护中</div>
        <h1 class="mnt-title">网站正在维护</h1>
        <p class="mnt-desc">
          {{ state.announcement || '站长正在进行维护升级，请稍后再来～' }}
        </p>
        <router-link to="/admin/login" class="mnt-admin">管理员入口</router-link>
      </div>
    </div>
  </transition>
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { useMaintenance } from '@/composables/useMaintenance.js'

const { state, load, siteBlocked } = useMaintenance()
const blocked = computed(() => siteBlocked())

onMounted(() => load())
</script>

<style scoped>
.mnt-overlay {
  position: fixed;
  inset: 0;
  z-index: 9999;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(13, 16, 21, 0.78);
  -webkit-backdrop-filter: blur(8px);
  backdrop-filter: blur(8px);
}

.mnt-box {
  max-width: 420px;
  width: calc(100% - 2rem);
  text-align: center;
  padding: 2.5rem 2rem;
  border-radius: 18px;
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
}

.mnt-badge {
  display: inline-block;
  font-size: 0.8rem;
  font-weight: 700;
  letter-spacing: 2px;
  color: var(--accent);
  border: 1px solid var(--accent-glow);
  border-radius: 999px;
  padding: 0.25rem 0.9rem;
  margin-bottom: 1rem;
}

.mnt-title {
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--text);
  margin: 0 0 0.75rem;
}

.mnt-desc {
  font-size: 0.95rem;
  line-height: 1.8;
  color: var(--text-dim);
  margin: 0 0 1.6rem;
}

.mnt-admin {
  display: inline-block;
  font-size: 0.85rem;
  color: var(--accent);
  text-decoration: none;
  border-bottom: 1px dashed var(--accent);
  padding-bottom: 2px;
}

.mnt-admin:hover {
  color: var(--accent2);
  border-color: var(--accent2);
}

.mnt-fade-enter-active,
.mnt-fade-leave-active {
  transition: opacity 0.35s ease;
}

.mnt-fade-enter-from,
.mnt-fade-leave-to {
  opacity: 0;
}
</style>
