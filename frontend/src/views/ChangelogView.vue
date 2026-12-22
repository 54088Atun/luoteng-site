<template>
  <section class="article-page">
    <header class="article-head">
      <h1>更新日志</h1>
      <p>记录每一次功能迭代与体验打磨</p>
    </header>

    <div v-if="loading" class="article-state" aria-busy="true">更新日志加载中…</div>
    <div v-else-if="error" class="article-state article-state--error" role="alert">{{ error }}</div>
    <div v-else-if="!list.length" class="article-state">暂无更新记录</div>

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
  </section>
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
/* ---------- 内容页骨架：文章流（对应知识详情页单列窄版心，不使用目录侧栏） ---------- */
.article-page {
  display: flex;
  flex-direction: column;
  gap: 20px;
  max-width: 760px;
  margin: 0 auto;
  padding: 8px 0 64px;
  color: var(--text);
}

.article-head h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.article-head p {
  margin: 0;
  color: var(--text-3);
  font-size: 14px;
  line-height: 1.75;
}

.article-state {
  padding: 48px 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  color: var(--text-dim);
  font-size: 14px;
  text-align: center;
}

.article-state--error {
  color: var(--state-error);
}

/* ---------- 时间线文章流 ---------- */
.cl-timeline {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 14px;
  padding-left: 22px;
}

.cl-timeline::before {
  content: '';
  position: absolute;
  top: 8px;
  bottom: 8px;
  left: 4px;
  width: 2px;
  border-radius: 2px;
  background: linear-gradient(
    180deg,
    color-mix(in srgb, var(--accent) 55%, transparent),
    color-mix(in srgb, var(--accent2) 30%, transparent) 55%,
    transparent
  );
}

.cl-item {
  position: relative;
  padding: 18px 20px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  box-shadow: inset 0 1px 0 var(--glass-highlight);
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease),
    background-color var(--dur-fast, 160ms) var(--ease-out, ease);
}

@media (hover: hover) {
  .cl-item:hover {
    transform: translateY(-2px);
    border-color: color-mix(in srgb, var(--accent) 44%, transparent);
    background: color-mix(in srgb, var(--surface) 52%, transparent);
    box-shadow:
      inset 0 1px 0 var(--glass-highlight),
      0 22px 46px -32px color-mix(in srgb, var(--accent) 80%, transparent);
  }

  .cl-item:hover::before {
    transform: translateX(-50%) scale(1.25);
  }
}

.cl-item::before {
  content: '';
  position: absolute;
  top: 22px;
  left: -22px;
  width: 10px;
  height: 10px;
  border: 2px solid var(--bg);
  border-radius: 50%;
  background: var(--accent);
  box-shadow: 0 0 12px color-mix(in srgb, var(--accent) 70%, transparent);
  transform: translateX(-50%);
  transition: transform var(--dur-fast, 160ms) var(--ease-out, ease);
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
  padding: 2px 10px;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.78rem;
  font-weight: 800;
  box-shadow: 0 8px 20px -14px color-mix(in srgb, var(--accent) 95%, transparent);
}

.cl-item h2 {
  margin: 0;
  color: var(--text);
  font-size: 1.06rem;
  font-weight: 800;
  line-height: 1.45;
}

.cl-date {
  margin-left: auto;
  color: var(--text-3);
  font-family: var(--font-mono);
  font-size: 0.78rem;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.cl-content {
  margin: 10px 0 0;
  color: var(--text-dim);
  font-family: inherit;
  font-size: 0.9rem;
  line-height: 1.85;
  white-space: pre-line;
}

@media (max-width: 640px) {
  .article-page {
    gap: 14px;
    padding: 4px 0 48px;
  }

  .cl-item {
    padding: 14px 14px 15px;
  }

  .cl-date {
    width: 100%;
    margin-left: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .cl-item,
  .cl-item::before {
    transition: none;
  }

  .cl-item:hover {
    transform: none;
  }

  .cl-item:hover::before {
    transform: translateX(-50%);
  }
}
</style>
