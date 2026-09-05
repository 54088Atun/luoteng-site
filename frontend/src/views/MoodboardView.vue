<template>
  <div>
    <h1 class="section-title">心情板</h1>
    <p class="mood-tip">记录今日心情，和所有访客一起分享此刻的喜乐与阴晴。</p>

    <div class="mood-container">
      <div v-if="!auth.isLoggedIn" class="login-hint">
        <p>登录后即可贴心情。</p>
        <button class="btn-primary" @click="openLogin">去登录</button>
      </div>

      <div v-else class="mood-input-area">
        <input
          v-model="content"
          type="text"
          maxlength="140"
          placeholder="随便写点什么..."
          @keydown.enter="post"
        />
        <select v-model="moodType">
          <option value="happy">开心</option>
          <option value="sad">难过</option>
          <option value="angry">生气</option>
          <option value="calm">平静</option>
          <option value="spicy">上火</option>
        </select>
        <button :disabled="submitting" @click="post">
          {{ submitting ? '发布中...' : '贴上去' }}
        </button>
      </div>

      <p v-if="message" class="mood-message" :class="messageType">{{ message }}</p>

      <div class="mood-grid">
        <div v-if="loading && moods.length === 0" class="mood-empty">加载中...</div>
        <div v-else-if="moods.length === 0" class="mood-empty">
          还没有心情记录，贴一张吧~
        </div>
        <div
          v-for="item in moods"
          :key="item.id"
          :class="['mood-note', `note-${item.mood_type}`]"
        >
          <button
            v-if="canDelete(item)"
            class="note-close"
            @click="remove(item.id)"
          >
            ✕
          </button>
          <div class="note-time">
            {{ moodEmoji(item.mood_type) }} {{ formatTime(item.created_at) }}
          </div>
          <div class="note-content">{{ item.content }}</div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth.js'
import { useMoodsApi } from '@/api/moods.js'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { fetchList, post: postMood, remove: removeMood } = useMoodsApi()

const moods = ref([])
const loading = ref(false)
const submitting = ref(false)
const content = ref('')
const moodType = ref('happy')
const message = ref('')
const messageType = ref('')

let pollTimer = null

const moodEmojis = {
  happy: '😊',
  sad: '😢',
  angry: '😤',
  calm: '😌',
  spicy: '🥵'
}

function canDelete(item) {
  if (!auth.isLoggedIn) return false
  const uid = auth.user?.id
  return uid && (Number(item.user_id) === Number(uid) || auth.isAdmin)
}

function moodEmoji(type) {
  return moodEmojis[type] || '😌'
}

function formatTime(value) {
  if (!value) return ''
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  return d.toLocaleTimeString('zh-CN', { hour: '2-digit', minute: '2-digit' })
}

function showMessage(text, type) {
  message.value = text
  messageType.value = type
}

function clearMessage() {
  message.value = ''
}

function openLogin() {
  router.push({ query: { ...route.query, action: 'login' } })
}

async function loadMoods() {
  loading.value = moods.value.length === 0
  const res = await fetchList()
  loading.value = false

  if (res.ok) {
    moods.value = res.moods || []
  } else {
    showMessage(res.message || '加载失败', 'error')
  }
}

async function post() {
  clearMessage()
  if (!auth.isLoggedIn) {
    openLogin()
    return
  }

  const text = content.value.trim()
  if (!text) return

  submitting.value = true
  const res = await postMood(text, moodType.value)
  submitting.value = false

  if (res.ok) {
    content.value = ''
    showMessage(res.message || '发布成功', 'success')
    await loadMoods()
  } else if (res._status === 401) {
    openLogin()
  } else {
    showMessage(res.message || '发布失败', 'error')
  }
}

async function remove(id) {
  if (!confirm('确定删除这条心情吗？')) return
  const res = await removeMood(id)
  if (res.ok) {
    await loadMoods()
  } else {
    showMessage(res.message || '删除失败', 'error')
  }
}

onMounted(() => {
  loadMoods()
  pollTimer = window.setInterval(loadMoods, 5000)
})

onUnmounted(() => {
  if (pollTimer) window.clearInterval(pollTimer)
})
</script>

<style scoped>
.mood-tip {
  text-align: center;
  color: var(--text-dim);
  font-size: 0.9rem;
  margin-bottom: 1.5rem;
}

.mood-container {
  max-width: 700px;
  margin: 0 auto;
}

.login-hint {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1rem 1.25rem;
  margin-bottom: 1.5rem;
}

.login-hint p {
  color: var(--text-dim);
  font-size: 0.9rem;
}

.mood-input-area {
  display: flex;
  gap: 0.75rem;
  margin-bottom: 1.5rem;
}

.mood-input-area input[type='text'] {
  flex: 1;
  min-width: 0;
  padding: 0.7rem;
  border-radius: 8px;
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.95rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.mood-input-area input[type='text']:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.mood-input-area select {
  padding: 0.7rem;
  border-radius: 8px;
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.95rem;
  cursor: pointer;
  outline: none;
}

.mood-input-area select:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.mood-input-area button {
  padding: 0.7rem 1.5rem;
  border-radius: 8px;
  background: var(--accent);
  color: var(--accent-ink);
  border: none;
  font-weight: 700;
  cursor: pointer;
  white-space: nowrap;
  transition: opacity 0.2s, transform 0.2s;
}

.mood-input-area button:hover:not(:disabled) {
  transform: translateY(-1px);
  opacity: 0.95;
}

.mood-input-area button:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.mood-message {
  text-align: center;
  font-size: 0.9rem;
  margin-bottom: 1rem;
}

.mood-message.success {
  color: #0f6;
}

.mood-message.error {
  color: #f66;
}

.mood-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 1rem;
}

.mood-empty {
  grid-column: 1 / -1;
  text-align: center;
  color: var(--text-dim);
  padding: 2rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
}

.mood-note {
  padding: 1rem;
  border-radius: var(--radius);
  border: 1px solid var(--border);
  position: relative;
  min-height: 80px;
  word-break: break-word;
  transition: transform 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease;
}

@media (hover: hover) {
  .mood-note:hover {
    transform: rotate(-1deg) scale(1.02);
    border-color: var(--accent);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.08);
  }
}

.note-time {
  font-size: 0.7rem;
  color: var(--text-dim);
  margin-bottom: 0.4rem;
}

.note-content {
  font-size: 0.95rem;
  line-height: 1.5;
  white-space: pre-wrap;
}

.note-close {
  position: absolute;
  top: 0.4rem;
  right: 0.5rem;
  background: none;
  border: none;
  color: var(--text-dim);
  cursor: pointer;
  font-size: 0.8rem;
  padding: 0.2rem;
  line-height: 1;
}

.note-close:hover {
  color: #f66;
}

.note-happy {
  background: rgba(255, 200, 0, 0.08);
}

.note-sad {
  background: rgba(100, 140, 255, 0.08);
}

.note-angry {
  background: color-mix(in srgb, var(--accent) 8%, transparent);
}

.note-calm {
  background: rgba(100, 200, 150, 0.08);
}

.note-spicy {
  background: rgba(255, 140, 0, 0.08);
}

.btn-primary {
  padding: 0.6rem 1.25rem;
  border-radius: 8px;
  background: var(--accent);
  color: var(--accent-ink);
  border: none;
  font-weight: 600;
  cursor: pointer;
}

@media (max-width: 768px) {
  .mood-input-area {
    flex-wrap: wrap;
  }

  .mood-input-area input[type='text'] {
    width: 100%;
    order: 1;
  }

  .mood-input-area select {
    order: 2;
  }

  .mood-input-area button {
    order: 2;
    margin-left: auto;
  }
}
</style>
