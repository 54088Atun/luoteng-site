<template>
  <div class="chatbot">
    <transition name="chat-panel">
      <div v-if="open" class="chat-panel" role="dialog" aria-label="智能客服小筒">
        <div class="chat-header">
          <div class="chat-title">
            <span class="chat-avatar">🀥</span>
            <div>
              <div class="chat-name">小筒</div>
              <div class="chat-status">{{ thinking ? '正在输入…' : '在线，随时问我' }}</div>
            </div>
          </div>
          <button class="chat-close" aria-label="关闭" @click="open = false">×</button>
        </div>

        <div ref="bodyRef" class="chat-body">
          <div v-for="(m, i) in messages" :key="i" class="msg-row" :class="m.role">
            <div class="msg-bubble">
              <span class="msg-text">{{ m.content }}</span>
              <AiGeneratedBadge v-if="m.ai" variant="block" note="回复" />
            </div>
          </div>
          <div v-if="thinking" class="msg-row assistant">
            <div class="msg-bubble typing">
              <span></span><span></span><span></span>
            </div>
          </div>

          <div v-if="messages.length <= 1" class="quick-asks">
            <button v-for="q in quickQuestions" :key="q" class="quick-chip" @click="send(q)">
              {{ q }}
            </button>
          </div>
        </div>

        <form class="chat-input" @submit.prevent="onSend">
          <input
            v-model="draft"
            type="text"
            placeholder="问问小筒…"
            maxlength="500"
            :disabled="thinking"
          />
          <button type="submit" :disabled="thinking || !draft.trim()" aria-label="发送">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M22 2 11 13" /><path d="M22 2 15 22l-4-9-9-4 20-7z" />
            </svg>
          </button>
        </form>
      </div>
    </transition>

    <button class="chat-fab" :class="{ active: open }" aria-label="智能客服" @click="toggle">
      <svg v-if="!open" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
      </svg>
      <span v-else>×</span>
    </button>
  </div>
</template>

<script setup>
import { ref, reactive, nextTick, onMounted } from 'vue'
import { useApi } from '@/composables/useApi.js'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'

const { post } = useApi()

const open = ref(false)
const draft = ref('')
const thinking = ref(false)
const bodyRef = ref(null)

const WELCOME = '你好呀！我是小筒，陆筒工作室的智能客服。想了解作品、小游戏，还是怎么登录？随时问我～'

const messages = reactive([
  // ai 标记表示该条回复是否由模型生成；欢迎语与 FAQ 兜底均属人工撰写，不挂 AI 标识
  { role: 'assistant', content: WELCOME, ai: false }
])

const quickQuestions = [
  '作品集怎么看？',
  '有哪些小游戏？',
  '麻将怎么玩？',
  '怎么登录注册？'
]

function toggle() {
  open.value = !open.value
  if (open.value) scrollToBottom()
}

async function onSend() {
  const text = draft.value.trim()
  if (!text || thinking.value) return
  draft.value = ''
  await send(text)
}

async function send(text) {
  if (thinking.value) return
  messages.push({ role: 'user', content: text })
  thinking.value = true
  scrollToBottom()

  // 只携带最近 6 轮上下文
  const history = messages
    .filter((m) => m.content !== WELCOME)
    .slice(-12, -1)
    .map((m) => ({ role: m.role, content: m.content }))

  try {
    const res = await post('/chatbot.php', { message: text, history })
    if (res.success) {
      const data = res.data || {}
      // 后端 fallback=true 表示走了关键词 FAQ 兜底（人工撰写文案），不是模型生成，
      // 因此不挂 AI 标识——避免把固定问答误标成 AI 生成（合规标识必须真实）。
      messages.push({
        role: 'assistant',
        content: data.reply || '抱歉，我好像走神了，再问一次试试？',
        ai: !data.fallback
      })
    } else {
      messages.push({ role: 'assistant', content: res.message || '网络开小差了，稍后再试试吧～', ai: false })
    }
  } catch (e) {
    messages.push({ role: 'assistant', content: '网络开小差了，稍后再试试吧～', ai: false })
  } finally {
    thinking.value = false
    scrollToBottom()
  }
}

function scrollToBottom() {
  nextTick(() => {
    if (bodyRef.value) {
      bodyRef.value.scrollTop = bodyRef.value.scrollHeight
    }
  })
}

onMounted(() => {
  // 占位，避免 SSR 问题；未来可在此做未读提示
})
</script>

<style scoped>
.chatbot {
  position: fixed;
  right: 20px;
  bottom: 20px;
  z-index: 1000;
  font-family: inherit;
}

.chat-fab {
  width: 52px;
  height: 52px;
  border-radius: 50%;
  border: none;
  background: var(--accent);
  color: var(--accent-ink);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.6rem;
  line-height: 1;
  box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
  transition: transform 0.25s, box-shadow 0.25s;
}

.chat-fab:hover {
  transform: translateY(-2px) scale(1.05);
  box-shadow: 0 10px 28px rgba(0, 0, 0, 0.28);
}

.chat-panel {
  position: absolute;
  right: 0;
  bottom: 64px;
  width: 340px;
  max-width: calc(100vw - 32px);
  height: 480px;
  max-height: calc(100vh - 120px);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 16px;
  box-shadow: 0 16px 48px rgba(0, 0, 0, 0.25);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.chat-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 14px;
  background: var(--accent);
  color: var(--accent-ink);
}

.chat-title {
  display: flex;
  align-items: center;
  gap: 10px;
}

.chat-avatar {
  font-size: 1.4rem;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.2);
  display: flex;
  align-items: center;
  justify-content: center;
}

.chat-name {
  font-weight: 700;
  font-size: 0.95rem;
}

.chat-status {
  font-size: 0.72rem;
  opacity: 0.85;
}

.chat-close {
  background: none;
  border: none;
  color: var(--bg);
  font-size: 1.5rem;
  cursor: pointer;
  line-height: 1;
  padding: 0 4px;
}

.chat-body {
  flex: 1;
  overflow-y: auto;
  padding: 14px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  background: var(--bg);
}

.msg-row {
  display: flex;
  max-width: 100%;
}

.msg-row.user {
  justify-content: flex-end;
}

.msg-bubble {
  max-width: 82%;
  padding: 9px 13px;
  border-radius: 14px;
  font-size: 0.88rem;
  line-height: 1.55;
  word-break: break-word;
}

/* 保留换行的范围收在文本节点内：气泡同时容纳 AI 标识块时，
   若把 pre-wrap 放在气泡上，模板缩进会被渲染成可见空白 */
.msg-text {
  white-space: pre-wrap;
}

.msg-row.assistant .msg-bubble {
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
  border-bottom-left-radius: 4px;
}

.msg-row.user .msg-bubble {
  background: var(--accent);
  color: var(--accent-ink);
  border-bottom-right-radius: 4px;
}

.typing {
  display: flex;
  gap: 4px;
  align-items: center;
}

.typing span {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--text-dim);
  animation: blink 1.2s infinite ease-in-out;
}

.typing span:nth-child(2) { animation-delay: 0.2s; }
.typing span:nth-child(3) { animation-delay: 0.4s; }

@keyframes blink {
  0%, 80%, 100% { opacity: 0.3; transform: translateY(0); }
  40% { opacity: 1; transform: translateY(-3px); }
}

.quick-asks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 4px;
}

.quick-chip {
  font-size: 0.78rem;
  padding: 5px 11px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--accent);
  cursor: pointer;
  transition: all 0.2s;
}

.quick-chip:hover {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
}

.chat-input {
  display: flex;
  gap: 8px;
  padding: 10px;
  border-top: 1px solid var(--border);
  background: var(--surface);
}

.chat-input input {
  flex: 1;
  border: 1px solid var(--border);
  border-radius: 999px;
  padding: 8px 14px;
  background: var(--bg);
  color: var(--text);
  font-size: 0.88rem;
  outline: none;
}

.chat-input input:focus {
  border-color: var(--accent);
}

.chat-input button {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  border: none;
  background: var(--accent);
  color: var(--accent-ink);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.chat-input button:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.chat-panel-enter-active,
.chat-panel-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
  transform-origin: bottom right;
}

.chat-panel-enter-from,
.chat-panel-leave-to {
  opacity: 0;
  transform: translateY(12px) scale(0.96);
}

@media (max-width: 768px) {
  .chatbot {
    right: 14px;
    bottom: 14px;
  }
  .chat-panel {
    width: calc(100vw - 28px);
    height: 70vh;
  }
}
</style>
