import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import { streamChat, streamAiRequest } from '@/composables/useAi.js'
import { reportError } from '@/utils/errorMonitor.js'

/**
 * ✅ 由 AI 生成：本文件为 AI 辅助编写，已人工复核。
 *
 * 统一 AI 会话状态（P1-15）
 *
 * 背景：此前「AI 会话 / 流式状态 / 错误文案」散落在各消费方——ChatBot.vue 自带
 * busy + activeStream + ERROR_TEXT + friendlyError，后台审核页又各写一份。结果是
 * 同一类问题（限流、未登录、上游异常）在不同页面表现不一致，改一处漏一处。
 *
 * 本 store 收拢三件事：
 *   1) **流式状态机**：idle → connecting → streaming → done | error（`phase` / `busy`）；
 *   2) **错误边界**：把 useAi 的原始结果归一成 { code, message, retryable, needLogin }，
 *      并保证**绝不把裸错误码渲染到界面**（对外只给 `describeError()` 的可读文案）；
 *   3) **会话**：消息列表（`messages`）+ 追加/清空。
 *
 * 边界说明：本 store 以「同一时刻只有一条在途流」为模型（单 `active` 句柄）。前台
 * 客服与后台各页不在同一路由下同时发起，因此够用；若将来需要并发多路，应改为
 * 按 key 分桶，而不是在这里硬塞。
 */
export const useAiSessionStore = defineStore('aiSession', () => {
  /** 错误码 → 访客可读文案（后端已给可读 message 时优先用后端的） */
  const AI_ERROR_TEXT = {
    rate_limited: '问得有点快，稍等片刻再试一次～',
    upstream_error: 'AI 服务暂时不可用，请稍后重试～',
    not_configured: 'AI 服务暂未开通，稍后再试试～',
    server_error: 'AI 服务开小差了，请稍后重试～',
    csrf: '登录状态已更新，请重试',
    need_login: '登录状态已失效，请重新登录后再试'
  }

  /** 流式状态机当前相位 */
  const phase = ref('idle')
  /** 当前流所属场景（后端 scene 口径，便于排查与统计对齐） */
  const scene = ref('')
  /** 归一后的错误（null 表示无错）；形如 { code, message, retryable, needLogin } */
  const error = ref(null)
  /** 最近一次成功结果（供消费方读取 done / text） */
  const lastResult = ref(null)
  /** 会话消息（元素结构由消费方定义，store 只负责持有与增删） */
  const messages = ref([])

  let active = null // 当前在途流句柄（{ cancel() }）

  const busy = computed(() => phase.value === 'connecting' || phase.value === 'streaming')

  /* ---------------- 状态机 ---------------- */

  function beginStream(sc) {
    phase.value = 'connecting'
    scene.value = sc || ''
    error.value = null
    lastResult.value = null
    active = null
  }

  function markStreaming() {
    if (phase.value === 'connecting') phase.value = 'streaming'
  }

  function settle(res) {
    active = null
    if (res && res.cancelled) {
      phase.value = 'idle'
      return res
    }
    if (res && res.ok) {
      phase.value = 'done'
      lastResult.value = res
      return res
    }
    phase.value = 'error'
    error.value = normalizeError(res)
    return res
  }

  /** 停止当前生成（无在途流时为空操作） */
  function cancel() {
    if (active && typeof active.cancel === 'function') active.cancel()
  }

  /** 复位状态机（不清会话；离开页面/换件时调用） */
  function reset() {
    active = null
    phase.value = 'idle'
    scene.value = ''
    error.value = null
  }

  /* ---------------- 错误边界 ---------------- */

  /** 把 useAi 的原始结果归一成结构化错误（对外唯一错误形状） */
  function normalizeError(res) {
    if (res && (res.needLogin || res.errorCode === 'need_login')) {
      return { code: 'need_login', message: AI_ERROR_TEXT.need_login, retryable: false, needLogin: true }
    }
    if (res && res.errorCode === 'rate_limited') {
      return { code: 'rate_limited', message: res.message || AI_ERROR_TEXT.rate_limited, retryable: true, needLogin: false }
    }
    if (res && res.streamUnavailable) {
      return { code: 'stream_unavailable', message: res.message || 'AI 服务暂时不可用，请稍后再试', retryable: true, needLogin: false }
    }
    if (res && res.errorCode) {
      return { code: res.errorCode, message: res.message || AI_ERROR_TEXT[res.errorCode] || 'AI 服务返回错误', retryable: true, needLogin: false }
    }
    return { code: 'failed', message: (res && res.message) || AI_ERROR_TEXT.server_error, retryable: true, needLogin: false }
  }

  /**
   * 给用户看的一句话。**绝不返回裸错误码**（P0-29③ 的既有约束）。
   * 口径：后端已给可读 message → 用它；否则错误码映射；再否则通用兜底。
   */
  function describeError(res) {
    if (res && res.message) return res.message
    const code = (res && res.errorCode) || ''
    return AI_ERROR_TEXT[code] || '网络开小差了，稍后再试试吧～'
  }

  /* ---------------- 会话 ---------------- */

  function appendMessage(msg) {
    messages.value.push(msg)
    // 取回响应式代理引用：直接改 push 进去的原始对象不会触发更新
    return messages.value[messages.value.length - 1]
  }

  function clearMessages(seed) {
    // 原地清空（不替换数组对象）：保证外部通过 storeToRefs 拿到的引用始终有效，
    // 否则「先取引用再清空」的组件会握着旧数组，欢迎语永远渲染不出来。
    messages.value.splice(0, messages.value.length)
    if (seed) messages.value.push(seed)
  }

  /* ---------------- 执行入口（状态机 + 错误边界统一在此） ---------------- */

  function guardBusy() {
    if (busy.value) return { ok: false, busy: true, cancelled: false, message: '上一个回答还在生成中，请稍候' }
    return null
  }

  /**
   * 客服流式对话（chatbot_stream.php）。
   * 只负责状态机与错误边界；「把碎片写进哪条气泡」由调用方在回调里决定。
   */
  async function runChat(opts = {}) {
    const blocked = guardBusy()
    if (blocked) return blocked
    beginStream(opts.scene || 'chatbot')

    const promise = streamChat({
      message: opts.message,
      history: opts.history || [],
      timeoutMs: opts.timeoutMs,
      onThinking: opts.onThinking,
      onToolCall: opts.onToolCall,
      onDelta: (d) => {
        markStreaming()
        if (opts.onDelta) opts.onDelta(d)
      }
    })
    active = promise
    try {
      return settle(await promise)
    } catch (e) {
      reportError('api', { message: e?.message || 'AI 会话异常', source: 'chatbot_stream.php' })
      return settle({ ok: false, message: 'AI 服务异常，请稍后再试' })
    }
  }

  /**
   * 通用 SSE（ai-proxy / admin/ai_writer / admin/ai_agent …）。
   * 与 runChat 共用同一状态机与错误边界，差别仅在底层客户端与回调集合。
   */
  async function runStream(opts = {}) {
    const blocked = guardBusy()
    if (blocked) return blocked
    beginStream(opts.scene || 'generic')

    const promise = streamAiRequest(opts.path, opts.body || {}, {
      timeoutMs: opts.timeoutMs,
      onMeta: opts.onMeta,
      onThinking: opts.onThinking,
      onToolCall: opts.onToolCall,
      onDone: opts.onDone,
      onDelta: (d) => {
        markStreaming()
        if (opts.onDelta) opts.onDelta(d)
      }
    })
    active = promise
    try {
      return settle(await promise)
    } catch (e) {
      reportError('api', { message: e?.message || 'AI 会话异常', source: opts.path })
      return settle({ ok: false, message: 'AI 服务异常，请稍后再试' })
    }
  }

  return {
    // 状态
    phase,
    scene,
    error,
    lastResult,
    messages,
    busy,
    // 动作
    runChat,
    runStream,
    cancel,
    reset,
    // 工具
    describeError,
    normalizeError,
    appendMessage,
    clearMessages
  }
})
