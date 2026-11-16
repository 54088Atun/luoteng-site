<template>
  <teleport to="body">
    <div v-if="visible" class="announcement-overlay" @click.self="close">
      <div class="announcement-modal" role="dialog" aria-modal="true" :aria-label="current?.title || '站点公告'">
        <button class="announcement-close" aria-label="关闭" @click="close">×</button>

        <div class="announcement-header">
          <span class="announcement-icon">📢</span>
          <h2 class="announcement-title">{{ current?.title || '公告' }}</h2>
        </div>

        <div class="announcement-body">
          <pre class="announcement-content">{{ current?.content }}</pre>
        </div>

        <div class="announcement-footer">
          <button class="announcement-btn" @click="close">我知道了</button>
        </div>
      </div>
    </div>
  </teleport>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useApi } from '@/composables/useApi'

/** 公告条目（api/announcement.php 返回的子集） */
interface Announcement {
  id: number | string
  title?: string | null
  content?: string | null
}

const { get } = useApi()

const announcements = ref<Announcement[]>([])
const currentIndex = ref(0)
const dismissedIds = ref<Set<string>>(new Set())
const loading = ref(false)
// A-06：记录已上报「展示」的公告，同一会话避免重复计数
const trackedViews = ref<Set<string>>(new Set())

const current = computed(() => announcements.value[currentIndex.value] || null)
const visible = computed(() => !!current.value && !dismissedIds.value.has(String(current.value.id)))

function track(id: Announcement['id'], type: 'view' | 'close') {
  if (!id) return
  // 展示类埋点仅一次/会话；关闭类每次真实操作都计
  if (type === 'view') {
    if (trackedViews.value.has(String(id))) return
    trackedViews.value.add(String(id))
  }
  get(`/announcement.php?action=track&id=${id}&type=${type}`).catch(() => {})
}

// 公告真正弹出时上报一次展示
watch(visible, (v) => {
  if (v && current.value) track(current.value.id, 'view')
})

function loadDismissed() {
  try {
    const raw = localStorage.getItem('announcement_dismissed')
    if (raw) {
      dismissedIds.value = new Set(JSON.parse(raw))
    }
  } catch {
    dismissedIds.value = new Set()
  }
}

function saveDismissed(id: Announcement['id']) {
  dismissedIds.value.add(String(id))
  try {
    localStorage.setItem('announcement_dismissed', JSON.stringify([...dismissedIds.value]))
  } catch {
    // ignore
  }
}

function next() {
  saveDismissed(current.value.id)
  // 查找下一条未关闭的公告
  let idx = currentIndex.value + 1
  while (idx < announcements.value.length) {
    if (!dismissedIds.value.has(String(announcements.value[idx].id))) {
      currentIndex.value = idx
      return
    }
    idx++
  }
  currentIndex.value = announcements.value.length
}

function close() {
  if (current.value) {
    // 用户主动关闭（点 × / 我知道了 / 遮罩）计一次关闭
    track(current.value.id, 'close')
    saveDismissed(current.value.id)
  }
  next()
}

async function loadAnnouncements() {
  loading.value = true
  try {
    const res = await get('/announcement.php')
    if (res.success && Array.isArray(res.data)) {
      announcements.value = res.data
      // 找到第一条未关闭的公告
      const idx = res.data.findIndex((a: Announcement) => !dismissedIds.value.has(String(a.id)))
      currentIndex.value = idx >= 0 ? idx : res.data.length
    }
  } catch (e) {
    console.error('[AnnouncementModal] 加载公告失败', e)
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  loadDismissed()
  loadAnnouncements()
})
</script>

<style scoped>
.announcement-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1100;
  padding: 1rem;
  animation: fadeIn 0.2s ease;
}

.announcement-modal {
  position: relative;
  width: 100%;
  max-width: 520px;
  max-height: 80vh;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  display: flex;
  flex-direction: column;
  animation: slideUp 0.25s ease;
}

.announcement-close {
  position: absolute;
  top: 0.75rem;
  right: 0.75rem;
  width: 32px;
  height: 32px;
  border: none;
  background: transparent;
  color: var(--text-dim);
  font-size: 1.4rem;
  line-height: 1;
  cursor: pointer;
  border-radius: 50%;
  transition: background 0.2s, color 0.2s;
}

.announcement-close:hover {
  background: var(--surface-hover);
  color: var(--text);
}

.announcement-header {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 1.25rem 1.5rem 0.75rem;
  border-bottom: 1px solid var(--border);
}

.announcement-icon {
  font-size: 1.5rem;
}

.announcement-title {
  font-size: 1.25rem;
  font-weight: 700;
  color: var(--text);
  margin: 0;
}

.announcement-body {
  padding: 1.25rem 1.5rem;
  overflow-y: auto;
}

.announcement-content {
  white-space: pre-wrap;
  word-break: break-word;
  color: var(--text);
  font-family: inherit;
  font-size: 0.95rem;
  line-height: 1.7;
  margin: 0;
}

.announcement-footer {
  padding: 0.75rem 1.5rem 1.25rem;
  display: flex;
  justify-content: flex-end;
}

.announcement-btn {
  padding: 0.6rem 1.4rem;
  border: none;
  border-radius: 8px;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.95rem;
  font-weight: 600;
  cursor: pointer;
  transition: opacity 0.2s, transform 0.2s;
}

.announcement-btn:hover {
  transform: translateY(-1px);
  opacity: 0.95;
}

@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes slideUp {
  from { opacity: 0; transform: translateY(16px); }
  to { opacity: 1; transform: translateY(0); }
}

@media (max-width: 640px) {
  .announcement-modal {
    max-height: 85vh;
  }

  .announcement-header,
  .announcement-body,
  .announcement-footer {
    padding-left: 1rem;
    padding-right: 1rem;
  }
}

/* ---------- 极光玻璃皮肤 ---------- */
.announcement-overlay {
  background: rgba(3, 5, 16, 0.72);
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
}

.announcement-modal {
  max-width: 540px;
  border: 1px solid var(--glass-line);
  border-radius: 22px;
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(26px) saturate(160%);
  backdrop-filter: blur(26px) saturate(160%);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 60px 100px -60px rgba(0, 0, 0, 0.95),
    0 0 70px -34px color-mix(in srgb, var(--accent) 60%, transparent);
  overflow: hidden;
}

/* 顶部一条极光，替代旧的一像素灰线 */
.announcement-modal::before {
  content: '';
  position: absolute;
  top: 0;
  left: 20px;
  right: 20px;
  height: 1px;
  background: linear-gradient(
    90deg,
    transparent,
    color-mix(in srgb, var(--accent) 65%, transparent) 35%,
    color-mix(in srgb, var(--accent2) 45%, transparent) 65%,
    transparent
  );
}

.announcement-header {
  border-bottom: 1px solid var(--line);
  padding: 1.4rem 1.6rem 0.9rem;
}

.announcement-icon {
  filter: drop-shadow(0 4px 12px color-mix(in srgb, var(--accent) 45%, transparent));
}

.announcement-title {
  font-size: 1.2rem;
  letter-spacing: -0.01em;
  line-height: 1.45;
  padding-right: 1.5rem;
}

.announcement-content {
  color: var(--text-dim);
  line-height: 1.85;
}

.announcement-btn {
  border-radius: 999px;
  padding: 0.65rem 1.6rem;
  box-shadow: 0 14px 30px -18px color-mix(in srgb, var(--accent) 95%, transparent);
}

.announcement-close:hover {
  background: color-mix(in srgb, var(--accent) 16%, transparent);
}
</style>
