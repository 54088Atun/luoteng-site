<template>
  <section class="kb">
    <header class="kb__head">
      <h1>知识库</h1>
      <p class="kb__sub">素材怎么用、许可怎么看、采集中踩过的坑——都写在这。</p>
    </header>

    <div class="kb__filters">
      <input
        v-model.trim="q"
        class="kb__input"
        type="search"
        placeholder="搜索标题 / 摘要…"
        @keyup.enter="search"
      />
      <select v-model="type" class="kb__select" @change="search">
        <option value="">全部类型</option>
        <option value="knowledge">知识点</option>
        <option value="tutorial">教程</option>
        <option value="case">案例</option>
        <option value="faq">问答</option>
      </select>
      <button class="kb__btn" @click="search">搜索</button>
    </div>

    <div v-if="loading" class="kb__state">加载中…</div>
    <div v-else-if="error" class="kb__state">{{ error }}</div>
    <div v-else-if="!list.length" class="kb__state">还没有匹配的条目</div>

    <div v-else class="kb__grid">
      <router-link v-for="item in list" :key="item.id" :to="`/kb/${item.id}`" class="kcard">
        <div class="kcard__head">
          <span class="kcard__type">{{ kbTypeLabel(item.type) }}</span>
          <span v-if="item.license_name" class="kcard__lic">{{ item.license_name }}</span>
        </div>
        <h3 class="kcard__title">{{ item.title }}</h3>
        <p v-if="item.summary" class="kcard__sum">{{ item.summary }}</p>
        <div v-if="item.tags && item.tags.length" class="kcard__tags">
          <span v-for="t in item.tags" :key="t" class="tag">{{ t }}</span>
        </div>
      </router-link>
    </div>

    <div v-if="totalPages > 1" class="kb__pager">
      <button :disabled="page <= 1" @click="go(page - 1)">上一页</button>
      <span class="kb__pageinfo">{{ page }} / {{ totalPages }}</span>
      <button :disabled="page >= totalPages" @click="go(page + 1)">下一页</button>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useKbApi, kbTypeLabel } from '@/api/kb'
import { useSeo } from '@/composables/useSeo'

/** 列表卡片用到的条目字段（接口返回的子集） */
interface KbEntry {
  id: number
  type: string
  title: string
  summary?: string | null
  tags?: string[] | null
  license_name?: string | null
}

const { getEntries } = useKbApi()
const route = useRoute()

useSeo(() => ({
  description: '知识库：词条、古籍与公版书、开放教材与教程，每条都标来源、许可与引用格式，可直接复制引用。',
  path: '/kb'
}))

const list = ref<KbEntry[]>([])
const total = ref(0)
const page = ref(1)
const totalPages = ref(1)
const loading = ref(false)
const error = ref('')

const q = ref('')
const type = ref('')

const LIMIT = 12

async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await getEntries({
      page: page.value,
      limit: LIMIT,
      q: q.value,
      type: type.value
    })
    if (!res || res.success === false) {
      error.value = (res && res.message) || '加载失败'
      list.value = []
      return
    }
    const data = res.data || {}
    list.value = data.list || []
    total.value = data.total || 0
    totalPages.value = data.totalPages || 1
  } catch {
    error.value = '加载失败，请稍后重试'
    list.value = []
  } finally {
    loading.value = false
  }
}

function search() {
  page.value = 1
  load()
}

function go(p: number) {
  if (p < 1 || p > totalPages.value) return
  page.value = p
  load()
  window.scrollTo({ top: 0 })
}

/** 从路由读关键词，供首页/快捷搜索「查看全部」直接落到列表 */
function routeQueryQ(): string {
  return typeof route.query.q === 'string' ? route.query.q : ''
}

onMounted(() => {
  q.value = routeQueryQ()
  load()
})

watch(
  () => route.query.q,
  () => {
    const next = routeQueryQ()
    if (next === q.value) return
    q.value = next
    search()
  }
)
</script>

<style scoped>
.kb {
  max-width: 860px;
  margin: 0 auto;
  padding: 32px 20px 64px;
}
.kb__head h1 {
  margin: 0 0 6px;
  font-size: 2rem;
  letter-spacing: 0.02em;
}
.kb__sub {
  margin: 0 0 24px;
  color: var(--text-dim);
  font-size: 0.95rem;
}
.kb__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
  margin-bottom: 24px;
}
.kb__input,
.kb__select {
  height: 38px;
  padding: 0 12px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.9rem;
}
.kb__input {
  flex: 1 1 240px;
  min-width: 180px;
}
.kb__btn {
  height: 38px;
  padding: 0 18px;
  border: none;
  border-radius: 8px;
  background: var(--text);
  color: var(--bg);
  font-size: 0.9rem;
  cursor: pointer;
}
.kb__btn:hover { opacity: 0.86; }
.kb__state {
  padding: 48px 0;
  text-align: center;
  color: var(--text-dim);
}
.kb__grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 14px;
}
.kcard {
  display: block;
  padding: 18px 20px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--surface);
  text-decoration: none;
  color: inherit;
  transition: border-color 0.18s ease, transform 0.18s ease;
}
.kcard:hover {
  border-color: var(--accent);
  transform: translateY(-1px);
}
.kcard__head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 8px;
}
.kcard__type {
  padding: 2px 10px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.72rem;
}
.kcard__lic {
  font-size: 0.72rem;
  color: var(--text-3);
}
.kcard__title {
  margin: 0 0 6px;
  font-size: 1.05rem;
  color: var(--text);
  line-height: 1.4;
}
.kcard__sum {
  margin: 0 0 10px;
  color: var(--text-dim);
  font-size: 0.88rem;
  line-height: 1.55;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.kcard__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.tag {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-3);
  font-size: 0.72rem;
}
.kb__pager {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
  margin-top: 32px;
}
.kb__pager button {
  height: 36px;
  padding: 0 16px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  cursor: pointer;
}
.kb__pager button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.kb__pageinfo {
  font-size: 0.88rem;
  color: var(--text-dim);
}
@media (max-width: 640px) {
  .kb { padding: 20px 14px 48px; }
}
</style>
