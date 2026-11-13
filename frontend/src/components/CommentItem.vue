<template>
  <div :id="`comment-${comment.id}`" class="comment-item" :class="{ reply: !!comment.parent_id }">
    <div class="comment-header">
      <div class="comment-avatar">
        <img v-if="comment.avatar" :src="comment.avatar" alt="" decoding="async" @error="onAvatarError" />
        <span v-else>{{ initial }}</span>
      </div>
      <span class="comment-nickname">{{ comment.nickname || '匿名' }}</span>
      <span class="comment-time">{{ formatTime(comment.created_at) }}</span>
      <div class="comment-actions">
        <button class="btn-reply" @click="showReply = true">回复</button>
        <button v-if="canDelete" class="btn-delete" @click="$emit('delete', comment.id)">删除</button>
      </div>
    </div>
    <div class="comment-body">
      <p>{{ comment.content }}</p>
    </div>

    <div v-if="showReply" class="comment-reply-form">
      <textarea v-model="replyContent" :placeholder="'回复 ' + (comment.nickname || '匿名') + '...'"></textarea>
      <div class="comment-actions">
        <button class="btn-cancel" @click="cancelReply">取消</button>
        <button class="btn-submit" :disabled="!replyContent.trim()" @click="submitReply">回复</button>
      </div>
    </div>

    <div v-if="replies.length > 0" class="replies">
      <CommentItem
        v-for="reply in replies"
        :key="reply.id"
        :comment="reply"
        :replies="[]"
        :current-user="currentUser"
        @reply="(pid, content) => $emit('reply', pid, content)"
        @delete="$emit('delete', $event)"
      />
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'

/** 评论（与 /api/comments.php 返回字段一致） */
interface CommentLike {
  id: number
  content: string
  user_id?: number | null
  parent_id?: number | null
  nickname?: string | null
  avatar?: string | null
  created_at?: string | null
}

/** 当前登录用户（仅用于判断能否删除） */
interface CurrentUser {
  id?: number
  role?: string
}

const props = defineProps<{
  comment: CommentLike
  replies: CommentLike[]
  currentUser?: CurrentUser | null
}>()

const emit = defineEmits<{
  reply: [pid: number, content: string]
  delete: [id: number]
}>()

const showReply = ref(false)
const replyContent = ref('')

const initial = computed(() => {
  return (props.comment.nickname || '匿').charAt(0).toUpperCase()
})

const canDelete = computed(() => {
  if (!props.currentUser) return false
  const isOwn = props.currentUser.id == props.comment.user_id
  const isAdmin = ['admin', 'super_admin'].includes(props.currentUser.role || '')
  return isOwn || isAdmin
})

function onAvatarError(e: Event) {
  const el = e.target as HTMLElement | null
  if (el) el.style.display = 'none'
}

function cancelReply() {
  showReply.value = false
  replyContent.value = ''
}

function submitReply() {
  if (!replyContent.value.trim()) return
  emit('reply', props.comment.id, replyContent.value.trim())
  cancelReply()
}

function formatTime(t?: string | null): string {
  if (!t) return ''
  return t.replace('T', ' ').substring(0, 16)
}
</script>

<style scoped>
.comment-item {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1rem;
  margin-bottom: 1rem;
}

.comment-item.reply {
  margin-left: 2rem;
  background: var(--bg);
}

.comment-header {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-bottom: 0.75rem;
}

.comment-avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.85rem;
  font-weight: 700;
  overflow: hidden;
}

.comment-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.comment-nickname {
  font-weight: 600;
  font-size: 0.9rem;
}

.comment-time {
  font-size: 0.75rem;
  color: var(--text-dim);
  margin-left: auto;
}

.comment-actions {
  display: flex;
  gap: 0.5rem;
}

.comment-actions button {
  font-size: 0.75rem;
  padding: 0.2rem 0.5rem;
  border: none;
  border-radius: 4px;
  cursor: pointer;
  background: transparent;
  color: var(--text-dim);
}

.comment-actions button:hover {
  color: var(--accent);
}

.comment-body p {
  font-size: 0.9rem;
  line-height: 1.6;
}

.comment-reply-form {
  margin-top: 0.75rem;
}

.comment-reply-form textarea {
  width: 100%;
  padding: 0.6rem;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--bg);
  color: var(--text);
  font-family: inherit;
  resize: vertical;
  min-height: 60px;
  margin-bottom: 0.5rem;
}

.btn-cancel {
  color: var(--text-dim);
}

.replies {
  margin-top: 1rem;
}

@media (max-width: 768px) {
  .comment-item.reply {
    margin-left: 1rem;
  }
}
</style>
