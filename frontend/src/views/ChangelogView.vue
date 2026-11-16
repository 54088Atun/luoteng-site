<template>
  <div>
    <h1 class="section-title">更新日志</h1>
    <p class="section-subtitle">记录每一次功能迭代与体验打磨</p>

    <div class="cl-container">
      <div v-if="loading" class="cl-status">更新日志加载中...</div>
      <div v-else-if="error" class="cl-status cl-status-error">{{ error }}</div>
      <div v-else-if="!list.length" class="cl-status">暂无更新记录</div>

      <div v-else class="cl-timeline">
        <article
          v-for="item in list"
          :key="item.id"
          class="cl-item"
          tabindex="0"
        >
          <div class="cl-item-head">
            <span v-if="item.version" class="cl-version">{{ item.version }}</span>
            <h2>{{ item.title }}</h2>
            <span class="cl-date">{{ formatDate(item.created_at) }}</span>
          </div>
          <pre class="cl-content">{{ item.content }}</pre>
        </article>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useChangelogApi } from '@/api/changelog'

/** 更新日志条目 */
interface ChangelogItem {
  id: number
  title: string
  content: string
  version?: string | null
  created_at?: string | null
}

const { fetchList } = useChangelogApi()

const list = ref<ChangelogItem[]>([])
const loading = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    const res = await fetchList()
    if (res.success) {
      list.value = res.data || []
    } else {
      error.value = res.message || '更新日志暂不可用'
    }
  } catch {
    error.value = '更新日志加载失败'
  } finally {
    loading.value = false
  }
})

function formatDate(value?: string | null): string {
  if (!value) return ''
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  return d.toISOString().slice(0, 10)
}
</script>

<style scoped>
.section-subtitle {
  text-align: center;
  color: var(--text-dim);
  margin-top: -1.5rem;
  margin-bottom: 2rem;
}

.cl-container {
  max-width: 860px;
  margin: 0 auto;
  padding: 0 1.5rem 3rem;
}

.cl-status {
  text-align: center;
  color: var(--text-dim);
  padding: 2rem 0;
}

.cl-status-error {
  color: #f66;
}

.cl-timeline {
  position: relative;
  margin-top: 2rem;
  padding-left: 1.4rem;
}

.cl-timeline::before {
  content: '';
  position: absolute;
  left: 4px;
  top: 6px;
  bottom: 6px;
  width: 2px;
  background: var(--border);
  border-radius: 2px;
}

.cl-item {
  position: relative;
  margin-bottom: 1.4rem;
  padding: 1rem 1.2rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface);
  transition:
    transform 0.3s ease-out,
    opacity 0.3s ease-out,
    border-color 0.3s ease-out,
    box-shadow 0.3s ease-out,
    background-color 0.3s ease-out;
}

@media (hover: hover) {
  .cl-item:hover {
    transform: translateY(-2px);
    border-color: var(--accent2);
    background: var(--bg);
    box-shadow: var(--shadow);
  }

  .cl-item:hover .cl-version {
    background: var(--accent2);
  }

  .cl-item:hover::before {
    transform: translateX(-50%) scale(1.25);
    background: var(--accent2);
  }
}

.cl-item::before {
  content: '';
  position: absolute;
  left: -1.4rem;
  top: 1.35rem;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--accent);
  border: 2px solid var(--surface);
  transform: translateX(-50%);
  transition: transform 0.3s ease-out, background-color 0.3s ease-out;
}

.cl-item:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.cl-item-head {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 8px;
}

.cl-version {
  font-size: 0.78rem;
  font-weight: 700;
  color: var(--bg);
  background: var(--text);
  border-radius: 999px;
  padding: 2px 10px;
  transition: background-color 0.3s ease-out;
}

.cl-item h2 {
  font-size: 1.08rem;
  color: var(--text);
  margin: 0;
}

.cl-date {
  font-size: 0.78rem;
  color: var(--text-dim);
  margin-left: auto;
}

.cl-content {
  margin: 0.6rem 0 0;
  font-size: 0.9rem;
  color: var(--text);
  line-height: 1.9;
  white-space: pre-line;
  font-family: inherit;
}

@media (max-width: 640px) {
  .cl-container {
    padding: 0 1rem 2.5rem;
  }

  .cl-item {
    padding: 0.9rem;
  }

  .cl-date {
    margin-left: 0;
    width: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .cl-item,
  .cl-version,
  .cl-item::before {
    transition: none;
  }
}

/* ---------- 极光玻璃皮肤 ---------- */
.cl-timeline::before {
  width: 2px;
  background: linear-gradient(
    180deg,
    color-mix(in srgb, var(--accent) 55%, transparent),
    color-mix(in srgb, var(--accent2) 30%, transparent) 55%,
    transparent
  );
}

.cl-item {
  border: 1px solid var(--glass-line);
  border-radius: 18px;
  background: var(--glass-bg-soft);
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
  box-shadow: inset 0 1px 0 var(--glass-highlight);
}

@media (hover: hover) {
  .cl-item:hover {
    transform: translateY(-3px);
    border-color: color-mix(in srgb, var(--accent) 44%, transparent);
    background: color-mix(in srgb, var(--surface) 50%, transparent);
    box-shadow:
      inset 0 1px 0 var(--glass-highlight),
      0 22px 46px -32px color-mix(in srgb, var(--accent) 80%, transparent);
  }
}

/* 版本号：从"实心墨块"换成发光渐变胶囊 */
.cl-version {
  color: var(--accent-ink);
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 8px 20px -14px color-mix(in srgb, var(--accent) 95%, transparent);
}

.cl-item::before {
  background: var(--accent);
  border-color: var(--bg);
  box-shadow: 0 0 12px color-mix(in srgb, var(--accent) 70%, transparent);
}

.cl-date {
  font-family: var(--font-mono);
  color: var(--text-3);
}

.cl-content {
  color: var(--text-dim);
  line-height: 1.85;
}

.section-subtitle {
  color: var(--text-3);
}
</style>