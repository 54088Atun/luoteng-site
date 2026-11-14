<template>
  <div>
    <h1 class="section-title">告白墙</h1>
    <p class="wall-tip">说点什么吧，可以匿名也可以留名。限 140 字。</p>

    <div class="wall-container">
      <div v-if="!auth.isLoggedIn" class="login-hint">
        <p>登录后即可发布告白和点赞。</p>
        <button class="btn-primary" @click="openLogin">去登录</button>
      </div>

      <div v-else class="wall-input-area">
        <label class="wall-anon">
          <input v-model="isAnonymous" type="checkbox" />
          匿名
        </label>
        <input
          v-model="content"
          type="text"
          maxlength="140"
          placeholder="写点什么..."
          @keydown.enter="post"
        />
        <button :disabled="submitting" @click="post">
          {{ submitting ? '发布中...' : '发送' }}
        </button>
      </div>

      <p v-if="message" class="wall-message" :class="messageType">{{ message }}</p>

      <div class="wall-items">
        <div v-if="loading && confessions.length === 0" class="wall-empty">加载中...</div>
        <div v-else-if="confessions.length === 0" class="wall-empty">
          还没有人告白，来做第一个吧~
        </div>
        <div
          v-for="item in visibleConfessions"
          :key="item.id"
          class="wall-item"
        >
          <div class="wall-meta">
            <span :class="{ 'wall-nickname': item.nickname !== '匿名' }">
              {{ displayAuthor(item) }}
            </span>
            <span>· {{ formatTime(item.created_at) }}</span>
            <button
              v-if="canDelete(item)"
              class="wall-delete"
              @click="remove(item.id)"
            >
              删除
            </button>
          </div>
          <div class="wall-text">{{ item.content }}</div>
          <div class="wall-actions">
            <button
              :class="['like-btn', { liked: item.liked }]"
              @click="toggleLike(item)"
            >
              <span class="like-heart">♥</span>
              <span class="like-count">{{ item.like_count || 0 }}</span>
            </button>
          </div>
        </div>
      </div>

      <div v-if="confessions.length > displayCount" class="load-more-wrap">
        <button class="btn-secondary" @click="loadMore">加载更多</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useConfessionsApi } from '@/api/confessions'

type EntityId = string | number
type MessageType = '' | 'success' | 'error'

interface ConfessionItem {
  id: EntityId
  user_id: EntityId
  nickname: string
  author_nickname: string
  content: string
  created_at: string
  like_count: number
  liked: boolean
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function isEntityId(value: unknown): value is EntityId {
  return typeof value === 'string' || typeof value === 'number'
}

function isConfession(value: unknown): value is ConfessionItem {
  return isRecord(value) &&
    isEntityId(value.id) &&
    isEntityId(value.user_id) &&
    typeof value.nickname === 'string' &&
    typeof value.author_nickname === 'string' &&
    typeof value.content === 'string' &&
    typeof value.created_at === 'string' &&
    typeof value.like_count === 'number' &&
    typeof value.liked === 'boolean'
}

function responseMessage(response: unknown, fallback: string): string {
  return isRecord(response) && typeof response.message === 'string' && response.message
    ? response.message
    : fallback
}

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { fetchList, post: postConfession, remove: removeConfession, toggleLike: apiToggleLike } = useConfessionsApi()

const confessions = ref<ConfessionItem[]>([])
const loading = ref(false)
const submitting = ref(false)
const content = ref('')
const isAnonymous = ref(true)
const displayCount = ref(10)
const message = ref('')
const messageType = ref<MessageType>('')

let pollTimer: number | null = null
let lastCount = 0

const visibleConfessions = computed<ConfessionItem[]>(() => confessions.value.slice(0, displayCount.value))

function canDelete(item: ConfessionItem): boolean {
  if (!auth.isLoggedIn) return false
  const uid = auth.user?.id
  return Boolean(uid && (Number(item.user_id) === Number(uid) || auth.isAdmin))
}

function displayAuthor(item: ConfessionItem): string {
  if (item.nickname === '匿名') return '匿名'
  return item.author_nickname || item.nickname || '匿名'
}

function formatTime(value: string): string {
  if (!value) return ''
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  return d.toLocaleString('zh-CN', {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  })
}

function showMessage(text: string, type: Exclude<MessageType, ''>): void {
  message.value = text
  messageType.value = type
}

function clearMessage(): void {
  message.value = ''
}

function openLogin(): void {
  void router.push({ query: { ...route.query, action: 'login' } })
}

async function loadConfessions(): Promise<void> {
  loading.value = confessions.value.length === 0
  const res: unknown = await fetchList()
  loading.value = false

  if (isRecord(res) && res.ok === true) {
    confessions.value = Array.isArray(res.confessions) ? res.confessions.filter(isConfession) : []
    if (confessions.value.length !== lastCount) {
      lastCount = confessions.value.length
    }
  } else {
    showMessage(responseMessage(res, '加载失败'), 'error')
  }
}

async function post(): Promise<void> {
  clearMessage()
  if (!auth.isLoggedIn) {
    openLogin()
    return
  }

  const text = content.value.trim()
  if (!text) return

  submitting.value = true
  const nickname = isAnonymous.value ? '' : (auth.user?.nickname || '')
  const res: unknown = await postConfession(text, nickname)
  submitting.value = false

  if (isRecord(res) && res.ok === true) {
    content.value = ''
    showMessage(responseMessage(res, '发布成功'), 'success')
    await loadConfessions()
  } else if (isRecord(res) && res._status === 401) {
    openLogin()
  } else {
    showMessage(responseMessage(res, '发布失败'), 'error')
  }
}

async function remove(id: EntityId): Promise<void> {
  if (!confirm('确定删除这条留言吗？')) return
  const res: unknown = await removeConfession(id)
  if (isRecord(res) && res.ok === true) {
    await loadConfessions()
  } else {
    showMessage(responseMessage(res, '删除失败'), 'error')
  }
}

async function toggleLike(item: ConfessionItem): Promise<void> {
  if (!auth.isLoggedIn) {
    openLogin()
    return
  }

  const res: unknown = await apiToggleLike(item.id)
  if (isRecord(res) && res.ok === true && typeof res.liked === 'boolean' && typeof res.like_count === 'number') {
    item.liked = res.liked
    item.like_count = res.like_count
  } else if (isRecord(res) && res._status === 401) {
    openLogin()
  } else {
    showMessage(responseMessage(res, '操作失败'), 'error')
  }
}

function loadMore(): void {
  displayCount.value += 10
}

onMounted(() => {
  void loadConfessions()
  pollTimer = window.setInterval(loadConfessions, 5000)
})

onUnmounted(() => {
  if (pollTimer !== null) window.clearInterval(pollTimer)
})
</script>

<style scoped>
.wall-tip {
  text-align: center;
  color: var(--text-dim);
  font-size: 0.9rem;
  margin-bottom: 1rem;
}

.wall-container {
  max-width: 600px;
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

.wall-input-area {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-bottom: 1rem;
}

.wall-input-area input[type='text'] {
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

.wall-input-area input[type='text']:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-glow);
}

.wall-anon {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 0.9rem;
  color: var(--text-dim);
  cursor: pointer;
  white-space: nowrap;
  user-select: none;
}

.wall-input-area button {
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

.wall-input-area button:hover:not(:disabled) {
  transform: translateY(-1px);
  opacity: 0.95;
}

.wall-input-area button:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.wall-message {
  text-align: center;
  font-size: 0.9rem;
  margin-bottom: 1rem;
}

.wall-message.success {
  color: #0f6;
}

.wall-message.error {
  color: #f66;
}

.wall-items {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.wall-empty {
  text-align: center;
  color: var(--text-dim);
  padding: 2rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
}

.wall-item {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1rem 1.25rem;
  animation: fadeUp 0.4s ease;
}

@keyframes fadeUp {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.wall-meta {
  font-size: 0.75rem;
  color: var(--text-dim);
  margin-bottom: 0.4rem;
  display: flex;
  align-items: center;
  gap: 0.35rem;
}

.wall-nickname {
  color: var(--accent2);
  font-weight: 600;
}

.wall-delete {
  margin-left: auto;
  font-size: 0.75rem;
  color: var(--text-dim);
  background: transparent;
  border: none;
  cursor: pointer;
  padding: 0;
}

.wall-delete:hover {
  color: #f66;
}

.wall-text {
  font-size: 1rem;
  line-height: 1.6;
  margin-bottom: 0.5rem;
  white-space: pre-wrap;
  word-break: break-word;
}

.wall-actions {
  display: flex;
  align-items: center;
}

.like-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.7rem;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: transparent;
  color: var(--text-dim);
  font-size: 0.85rem;
  cursor: pointer;
  transition: all 0.2s;
}

.like-btn:hover {
  border-color: var(--accent);
  color: var(--accent);
}

.like-btn.liked {
  border-color: #f66;
  color: #f66;
  background: rgba(255, 102, 102, 0.08);
}

.like-heart {
  display: inline-block;
}

.like-btn.liked .like-heart {
  animation: likePop 0.3s ease;
}

@keyframes likePop {
  0% {
    transform: scale(1);
  }
  50% {
    transform: scale(1.35);
  }
  100% {
    transform: scale(1);
  }
}

.load-more-wrap {
  text-align: center;
  margin-top: 1.5rem;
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

.btn-secondary {
  padding: 0.7rem 1.5rem;
  border-radius: 8px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s;
}

.btn-secondary:hover {
  border-color: var(--accent);
  color: var(--accent);
}

@media (max-width: 768px) {
  .wall-input-area {
    flex-wrap: wrap;
  }

  .wall-input-area input[type='text'] {
    width: 100%;
    order: 1;
  }

  .wall-anon {
    order: 2;
  }

  .wall-input-area button {
    order: 2;
    margin-left: auto;
  }
}
</style>
