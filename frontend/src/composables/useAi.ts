// 统一 AI 调用封装
//  - ask()            : 前台一次性问答，走 /api/ai-proxy.php（SSE，需登录会话）
//  - streamChat()     : 客服流式对话，走 /api/chatbot_stream.php（SSE，逐字返回 + 思考/工具轨迹）
//  - streamAiRequest(): 通用 SSE 客户端（P0-17），ai-proxy / ai_writer 等流式端点共用
import { buildApiUrl, buildApiHeaders, refreshCsrfToken } from '@/composables/useApi'
import { reportError } from '@/utils/errorMonitor'

/** 单个 SSE 帧：data 为解析后的 JSON，raw 保留原文便于诊断 */
export interface SSEFrame {
  event: string
  data: any
  raw: string
}

export type SSECallback = (data: any) => void

export interface StreamChatOptions {
  message?: string
  history?: Array<{ role: string; content: string }>
  onMeta?: SSECallback
  onThinking?: SSECallback
  onToolCall?: SSECallback
  onDelta?: SSECallback
  onError?: SSECallback
  onDone?: SSECallback
  timeoutMs?: number
}

export interface StreamAiOptions {
  onMeta?: SSECallback
  onThinking?: SSECallback
  onToolCall?: SSECallback
  onDelta?: SSECallback
  onError?: SSECallback
  onDone?: SSECallback
  /** W8：Agent 规划帧 */
  onPlan?: SSECallback
  /** W8：单步观察摘要 */
  onObservation?: SSECallback
  /** W8：产物帧（v1 预留） */
  onArtifact?: SSECallback
  /** W8：生成式 UI 块 */
  onUi?: SSECallback
  timeoutMs?: number
}

/** 小筒多轮规划上下文：只用于理解追问，不进入回答事实来源 */
export interface StreamAgentOptions extends StreamAiOptions {
  history?: Array<{ role: 'user' | 'assistant'; content: string }>
  /** 会话 id：登录用户的续写目标；匿名传 0/不传即新会话且不落库 */
  conversationId?: number
}

/**
 * 流式结果：字段随端点与中断时机而不同，全部可选；
 * 索引签名保留端点自定义字段（如 done 的 fallback / 用量）。
 */
export interface StreamResult {
  ok?: boolean
  cancelled?: boolean
  streamUnavailable?: boolean
  httpStatus?: number
  message?: string
  errorCode?: string
  needLogin?: boolean
  done?: any
  text?: string
  raw?: string
  [key: string]: any
}

export type Cancellable<T> = Promise<T> & { cancel: () => void }

export interface AskOptions {
  provider?: string
  temperature?: number
  scene?: string
  onDelta?: SSECallback
  onMeta?: SSECallback
  timeoutMs?: number
}

export interface AskResult {
  ok: boolean
  text?: string
  message?: string
  needLogin?: boolean
}

/* ================================================================== */
/* SSE 解析                                                            */
/* ================================================================== */

/**
 * 规整换行：SSE 规范允许 \r\n / \r / \n 三种行结束符。
 *
 * 逐块规整对「\r 与 \n 被切在两个 chunk 里」是安全的，前者变成 \n、后者本来是 \n，
 * 拼接后依然是 \n\n，帧边界不会丢。若改成只在整段缓冲上 replace，就会漏掉这一刀。
 */
function normalizeNewlines(text: string): string {
  return text.replace(/\r\n?/g, '\n')
}

/**
 * 解析单个 SSE 帧（不含末尾空行）。
 *
 * 只取 event / data 两个字段：本端点的契约里没有 id / retry，多写就是无用假设。
 * 注释帧（以 : 开头，如保活 `: ping`）返回 null，由调用方忽略。
 */
function parseFrame(block: string): SSEFrame | null {
  let event = 'message'
  const dataLines: string[] = []

  for (const line of block.split('\n')) {
    if (!line || line.charAt(0) === ':') continue
    const colon = line.indexOf(':')
    const field = colon === -1 ? line : line.slice(0, colon)
    let value = colon === -1 ? '' : line.slice(colon + 1)
    if (value.charAt(0) === ' ') value = value.slice(1)

    if (field === 'event') event = value
    else if (field === 'data') dataLines.push(value)
  }

  if (!dataLines.length) return null

  const raw = dataLines.join('\n')
  let data: any = null
  try {
    data = JSON.parse(raw)
  } catch {
    // 非法 JSON 不抛：宁可丢一帧，也不能让整段对话炸掉
    data = null
  }
  return { event, data, raw }
}

/** 从缓冲中切出所有完整帧，返回剩余的不完整尾巴 */
function extractFrames(buffer: string): { frames: SSEFrame[]; rest: string } {
  const frames: SSEFrame[] = []
  let rest = buffer
  let idx = rest.indexOf('\n\n')

  while (idx !== -1) {
    const block = rest.slice(0, idx)
    rest = rest.slice(idx + 2)
    const frame = parseFrame(block)
    if (frame) frames.push(frame)
    idx = rest.indexOf('\n\n')
  }

  return { frames, rest }
}

/* ================================================================== */
/* 流式请求                                                            */
/* ================================================================== */

const STREAM_PATH = '/chatbot_stream.php'

// 上限保护（不是「空闲超时」）：后端不做保活帧，且单轮上游最慢可到 40s、
// 最多 3 轮，中途静默十几秒是正常的，用空闲超时会把正常长回答误杀。
// 这里只兜「连接彻底卡死」，用户也可随时手动停止。
const STREAM_TIMEOUT_MS = 180000

/* ------------------------------------------------------------------ */
/* 会话号（P0-26 实验二：客服一轮解决率）                                */
/* ------------------------------------------------------------------ */

// 为什么在前端生成：服务端没有「会话」概念（游客 user_id 为 NULL），而「一轮解决率」需要
// 把同一会话的多次调用聚合起来。这里生成一个随机不透明标识（不含用户身份、不含任何正文），
// 后端 ai_usage_record 入库前还会再做一次白名单过滤。
// 存 sessionStorage：同一标签页刷新不换号、关标签页即结束；号内带日期前缀，避免跨天对话被并进同一会话。
const SESSION_KEY = 'luto_chat_session_id'

/** 取当前客服会话号（按需生成并缓存） */
export function chatSessionId(): string {
  try {
    const today = new Date().toISOString().slice(0, 10)
    const raw = sessionStorage.getItem(SESSION_KEY) || ''
    if (raw.indexOf(today + '-') === 0) return raw
    const rnd =
      typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : Math.random().toString(36).slice(2, 10) + Date.now().toString(36)
    const id = today + '-' + rnd
    sessionStorage.setItem(SESSION_KEY, id)
    return id
  } catch {
    return ''
  }
}

/**
 * 发起客服流式对话。
 *
 * ⚠️ 不复用 useApi().post()：request() 内部 `await res.json()` 会把整个响应体
 * 当成 JSON 解析，SSE 流会被一次性吞掉（首帧之前就报错）。流式必须自己拿
 * ReadableStream 逐块读。
 *
 * 返回：resolve { ok, cancelled, streamUnavailable, httpStatus, message, errorCode, done, text }。
 * streamUnavailable=true 表示「这个端点根本没给出 SSE」（网络异常、405、致命错误
 * 的 JSON 兜底），调用方可以安全降级到非流式 /chatbot.php；而服务端明确回了
 * error 帧（如 rate_limited）时不会置位，降级重试只会再撞一次墙。
 */
export function streamChat(opts: StreamChatOptions = {}): Cancellable<StreamResult> {
  const {
    message,
    history = [],
    onMeta,
    onThinking,
    onToolCall,
    onDelta,
    onError,
    onDone
  } = opts

  const controller = new AbortController()
  let timedOut = false
  const timer = setTimeout(() => {
    timedOut = true
    controller.abort()
  }, Number(opts.timeoutMs) > 0 ? Number(opts.timeoutMs) : STREAM_TIMEOUT_MS)

  const finish = (result: StreamResult): StreamResult => {
    clearTimeout(timer)
    return result
  }

  const run = async (): Promise<StreamResult> => {
    let res: Response
    try {
      res = await fetch(buildApiUrl(STREAM_PATH), {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
          ...buildApiHeaders(),
          'Content-Type': 'application/json',
          // 让中间层（nginx / 代理）知道这是流式响应，别攒着发
          Accept: 'text/event-stream'
        },
        body: JSON.stringify({ message, history, session_id: chatSessionId() }),
        signal: controller.signal
      })
    } catch (e) {
      const err = e as { message?: string } | null
      if (controller.signal.aborted) {
        return finish({
          ok: false,
          cancelled: true,
          streamUnavailable: false,
          httpStatus: 0,
          message: timedOut ? '回答超时了，请再试一次～' : ''
        })
      }
      reportError('api', { message: err?.message || '流式请求异常', source: STREAM_PATH })
      return finish({
        ok: false,
        streamUnavailable: true,
        httpStatus: 0,
        message: '网络异常，请稍后再试'
      })
    }

    const contentType = (res.headers.get('content-type') || '').toLowerCase()

    // 非 SSE：说明请求没能进入流式主流程（405 / 参数校验前的致命错误 / nginx 拦截）。
    // 读成文本给调用方留个诊断依据，然后交给非流式兜底。
    if (!contentType.includes('text/event-stream')) {
      let detail = ''
      try {
        detail = (await res.text()).slice(0, 300)
      } catch {
        // ignore
      }
      if (!res.ok) {
        reportError('api', { message: `流式端点异常 ${res.status}`, source: STREAM_PATH })
      }
      return finish({
        ok: false,
        streamUnavailable: true,
        httpStatus: res.status,
        message: '',
        raw: detail
      })
    }

    if (!res.body || typeof res.body.getReader !== 'function') {
      // 浏览器不支持流式读取（老 Safari / 被 polyfill 掉）：降级
      return finish({
        ok: false,
        streamUnavailable: true,
        httpStatus: res.status,
        message: ''
      })
    }

    const reader = res.body.getReader()
    const decoder = new TextDecoder('utf-8')
    let buffer = ''
    let text = ''
    let done: any = null
    let errorCode = ''
    let errorMsg = ''

    try {
      // eslint-disable-next-line no-constant-condition
      while (true) {
        const { value, done: streamDone } = await reader.read()
        if (streamDone) break

        buffer += normalizeNewlines(decoder.decode(value, { stream: true }))
        const { frames, rest } = extractFrames(buffer)
        buffer = rest

        let sawDone = false
        for (const frame of frames) {
          const data: any = frame.data || {}
          switch (frame.event) {
            case 'meta':
              if (onMeta) onMeta(data)
              break
            case 'thinking':
              if (onThinking) onThinking(data)
              break
            case 'tool_call':
              if (onToolCall) onToolCall(data)
              break
            case 'delta':
              if (typeof data.text === 'string' && data.text) {
                text += data.text
                if (onDelta) onDelta(data)
              }
              break
            case 'error':
              errorCode = data.code || 'unknown'
              errorMsg = data.msg || ''
              if (onError) onError(data)
              break
            case 'done':
              done = data
              sawDone = true
              if (onDone) onDone(data)
              break
            default:
              // 未知事件忽略：老前端遇到新事件不该崩（契约向后兼容）
              break
          }
        }

        // 契约规定 done 恒为最后一帧：拿到就收工，不必等连接关闭
        if (sawDone) break
      }
    } catch (e) {
      const err = e as { message?: string } | null
      if (controller.signal.aborted) {
        return finish({
          ok: false,
          cancelled: true,
          streamUnavailable: false,
          httpStatus: res.status,
          message: timedOut ? '回答超时了，请再试一次～' : '',
          errorCode,
          text
        })
      }
      reportError('api', { message: err?.message || '流式读取异常', source: STREAM_PATH })
      return finish({
        ok: false,
        streamUnavailable: false,
        httpStatus: res.status,
        message: '回答中断了，请再试一次～',
        errorCode,
        text
      })
    } finally {
      // 已 break 时主动取消读端，避免连接悬着不释放
      try {
        reader.cancel()
      } catch {
        // ignore
      }
    }

    return finish({
      ok: !!(done && done.ok),
      cancelled: false,
      streamUnavailable: false,
      httpStatus: res.status,
      message: errorMsg,
      errorCode,
      done,
      text
    })
  }

  const promise = run() as Cancellable<StreamResult>
  // 供 UI 挂「停止生成」按钮
  promise.cancel = () => controller.abort()
  return promise
}

/* ================================================================== */
/* 通用流式请求（P0-17）                                                */
/* ================================================================== */

// ai-proxy / ai_writer 都是「单轮上游」（无工具多轮循环）：上游自身 timeout 已提到
// 30 秒下限，这里留 2 倍余量即可。刻意比客服的 180s 更紧，这两个端点没有工具轮次，
// 超过一分半还没收尾基本只可能是链路卡死，让用户早点看到失败比继续转圈好。
const AI_STREAM_TIMEOUT_MS = 90000

/**
 * 助手 Agent 整轮上限 90s（后端 AGENT_MAX_SECONDS），前端留 30s 余量。
 * 比客服的 180s 短，比普通 AI 请求的 90s 长：Agent 要跑多步工具。
 */
const AGENT_STREAM_TIMEOUT_MS = 120000

/**
 * 向任意 SSE 端点发一次流式 POST 请求（P0-17）。
 *
 * 与 streamChat() 的分工：本函数是通用客户端，不含客服专属语义（工具轨迹、
 * 非流式兜底路径）；body 由调用方给全，事件回调按需挂。ai-proxy.php 与
 * api/admin/ai_writer.php 都改成了流式端点，若各自再写一份读流代码，
 * 「帧解析 / CSRF 自愈 / 超时」三处逻辑就会各漂各的。
 *
 * ⚠️ 不复用 useApi().post()：request() 内部 `await res.json()` 会把整个响应体
 * 当 JSON 解析，SSE 流会被一次性吞掉。
 *
 * 返回：{ ok, cancelled, streamUnavailable, httpStatus, message, errorCode,
 *        needLogin, done, text }
 *   - ok            : done.ok === true
 *   - needLogin     : 未登录（后端 error/done 帧带 need_login=true）
 *   - message       : 服务端 error 帧文案；消费方自行兜默认提示语
 *   - text          : 累积的 delta 正文（ai-proxy 的 done 帧不带 text，只能这样拿）
 *   - streamUnavailable: 端点没给出 SSE（网络异常 / 非 POST / 致命 JSON 兜底）
 */
export function streamAiRequest(
  path: string,
  body: unknown,
  opts: StreamAiOptions = {}
): Cancellable<StreamResult> {
  const { onMeta, onThinking, onToolCall, onDelta, onError, onDone, onPlan, onObservation, onArtifact, onUi } = opts

  const controller = new AbortController()
  let timedOut = false
  const timeoutMs = Number(opts.timeoutMs) > 0 ? Number(opts.timeoutMs) : AI_STREAM_TIMEOUT_MS
  const timer = setTimeout(() => {
    timedOut = true
    controller.abort()
  }, timeoutMs)

  const finalize = (partial: StreamResult): StreamResult =>
    Object.assign(
      {
        ok: false,
        cancelled: false,
        streamUnavailable: false,
        httpStatus: 0,
        message: '',
        errorCode: '',
        needLogin: false,
        done: null,
        text: ''
      },
      partial
    )

  interface AttemptResult {
    csrf: boolean
    partial: StreamResult
  }

  /** 单次尝试；返回 { csrf, partial } —— csrf=true 表示「令牌失效，值得重试一次」 */
  const runOnce = async (): Promise<AttemptResult> => {
    let res: Response
    try {
      res = await fetch(buildApiUrl(path), {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
          ...buildApiHeaders(),
          'Content-Type': 'application/json',
          Accept: 'text/event-stream'
        },
        body: JSON.stringify(body || {}),
        signal: controller.signal
      })
    } catch (e) {
      const err = e as { message?: string } | null
      if (controller.signal.aborted) {
        return { csrf: false, partial: { cancelled: true, message: timedOut ? '请求超时了，请再试一次～' : '' } }
      }
      reportError('api', { message: err?.message || '流式请求异常', source: path })
      return { csrf: false, partial: { streamUnavailable: true, message: '网络异常，请稍后再试' } }
    }

    const contentType = (res.headers.get('content-type') || '').toLowerCase()

    // 非 SSE：请求没能进入流式主流程（PHP 致命错误 / 中间层拦截等）。
    // 唯一的例外是「CSRF 令牌失效」：它在本端点确实会被 config.php 的全局 JSON
    // 兜底以 403 抢先输出，此时必须识别出来重试，否则会呈现为「AI 无缘无故失败」。
    if (!contentType.includes('text/event-stream')) {
      let raw = ''
      let data: any = null
      try {
        raw = (await res.text()).slice(0, 500)
        data = JSON.parse(raw)
      } catch {
        // ignore：非 JSON 体只留 raw 供诊断
      }
      const code = (data && data.code) || ''
      if (res.status === 403 && code === 'csrf') {
        return { csrf: true, partial: { httpStatus: res.status, errorCode: 'csrf' } }
      }
      if (!res.ok) {
        reportError('api', { message: `流式端点异常 ${res.status}`, source: path })
      }
      return {
        csrf: false,
        partial: {
          streamUnavailable: true,
          httpStatus: res.status,
          message: (data && (data.message || data.msg)) || '',
          errorCode: code,
          needLogin: !!(data && data.need_login),
          raw
        }
      }
    }

    if (!res.body || typeof res.body.getReader !== 'function') {
      // 浏览器不支持流式读取（老 Safari / 被 polyfill 掉）
      return { csrf: false, partial: { streamUnavailable: true, httpStatus: res.status } }
    }

    const reader = res.body.getReader()
    const decoder = new TextDecoder('utf-8')
    let buffer = ''
    let text = ''
    let done: any = null
    let errorCode = ''
    let errorMsg = ''
    let needLogin = false

    try {
      // eslint-disable-next-line no-constant-condition
      while (true) {
        const { value, done: streamDone } = await reader.read()
        if (streamDone) break

        buffer += normalizeNewlines(decoder.decode(value, { stream: true }))
        const { frames, rest } = extractFrames(buffer)
        buffer = rest

        let sawDone = false
        for (const frame of frames) {
          const data: any = frame.data || {}
          switch (frame.event) {
            case 'meta':
              if (onMeta) onMeta(data)
              break
            case 'thinking':
              if (onThinking) onThinking(data)
              break
            case 'tool_call':
              if (onToolCall) onToolCall(data)
              break
            case 'plan':
              if (onPlan) onPlan(data)
              break
            case 'observation':
              if (onObservation) onObservation(data)
              break
            case 'artifact':
              if (onArtifact) onArtifact(data)
              break
            case 'ui':
              if (onUi) onUi(data)
              break
            case 'delta':
              if (typeof data.text === 'string' && data.text) {
                text += data.text
                if (onDelta) onDelta(data)
              }
              break
            case 'error':
              // CSRF 令牌失效：交给外层刷新后重试。此刻尚未产出正文，重试是安全的；
              // 也刻意不回调 onError：用户不该看到一次「本可自愈」的报错。
              if (data.code === 'csrf' && !text) {
                return { csrf: true, partial: { httpStatus: res.status, errorCode: 'csrf' } }
              }
              errorCode = data.code || 'unknown'
              errorMsg = data.msg || ''
              if (data.need_login) needLogin = true
              if (onError) onError(data)
              break
            case 'done':
              done = data
              sawDone = true
              if (data.need_login) needLogin = true
              if (onDone) onDone(data)
              break
            default:
              // 未知事件忽略：老前端遇到新事件不该崩（契约向后兼容）
              break
          }
        }

        // 契约规定 done 恒为最后一帧：拿到就收工，不必等连接关闭
        if (sawDone) break
      }
    } catch (e) {
      const err = e as { message?: string } | null
      if (controller.signal.aborted) {
        return {
          csrf: false,
          partial: {
            cancelled: true,
            httpStatus: res.status,
            message: timedOut ? '请求超时了，请再试一次～' : '',
            errorCode,
            text
          }
        }
      }
      reportError('api', { message: err?.message || '流式读取异常', source: path })
      return {
        csrf: false,
        partial: {
          httpStatus: res.status,
          message: '回答中断了，请再试一次～',
          errorCode,
          text
        }
      }
    } finally {
      // 已 break 时主动取消读端，避免连接悬着不释放
      try {
        reader.cancel()
      } catch {
        // ignore
      }
    }

    return {
      csrf: false,
      partial: {
        ok: !!(done && done.ok),
        httpStatus: res.status,
        message: errorMsg,
        errorCode,
        needLogin,
        done,
        text
      }
    }
  }

  const run = async (): Promise<StreamResult> => {
    let out = await runOnce()

    // CSRF 自愈：与 useApi 的 request() 同一口径（刷新令牌 + 只重试一次）。
    // 少了这一步，登录态空闲超 30 分钟后会出现「普通接口能自愈、AI 接口一直失败」的分裂。
    if (out.csrf) {
      const fresh = await refreshCsrfToken()
      if (fresh && !controller.signal.aborted) {
        out = await runOnce()
      } else if (!out.partial.message) {
        out.partial.message = '登录状态已更新，请重试'
      }
    }

    clearTimeout(timer)
    return finalize(out.partial)
  }

  const promise = run() as Cancellable<StreamResult>
  // 供 UI 挂「停止生成」按钮
  promise.cancel = () => controller.abort()
  return promise
}

/* ================================================================== */
/* W8 助手 Agent（四帧）                                                */
/* ================================================================== */

/**
 * 调用前台导览 Agent「小筒」（/api/agent/agent_run.php）。
 *
 * 与 streamAiRequest 的关系：帧解析、CSRF 自愈、超时都在同一处，
 * 本函数只是把端点与默认超时固定下来，并透传 plan / observation / ui 回调。
 * 后端 `done.ui` 是 `{ blocks: [...] }`（与客服端点的数组不同），消费方自行取 blocks。
 */
export function streamAgent(goal: string, opts: StreamAgentOptions = {}): Cancellable<StreamResult> {
  const { history, conversationId, ...rest } = opts
  return streamAiRequest(
    '/agent/agent_run.php',
    { goal, history: history ?? [], conversation_id: Number(conversationId) > 0 ? Number(conversationId) : 0 },
    {
      ...rest,
      timeoutMs: Number(opts.timeoutMs) > 0 ? Number(opts.timeoutMs) : AGENT_STREAM_TIMEOUT_MS
    }
  )
}

/**
 * 调用后台运营 Agent「筒长」（/api/agent/admin_run.php）。
 * 帧集合与前台一致；权限与额度由后端按管理员身份校验。
 */
export function streamAdminAgent(goal: string, opts: StreamAiOptions = {}): Cancellable<StreamResult> {
  return streamAiRequest(
    '/agent/admin_run.php',
    { goal },
    {
      ...opts,
      timeoutMs: Number(opts.timeoutMs) > 0 ? Number(opts.timeoutMs) : AGENT_STREAM_TIMEOUT_MS
    }
  )
}

/* ================================================================== */
/* 对外 composable                                                     */
/* ================================================================== */

export function useAi() {
  /**
   * 发起一次 AI 生成请求。
   *
   * P0-17：内部已改为消费 /ai-proxy.php 的 SSE 流（该端点不再返回一次性 JSON，
   * 用 post() 会把整个流当 JSON 解析而失败）。外部签名与返回结构保持不变，
   * 因此 6 处前台视图（写签/解签/牌运/倒计时/听雨/隐藏页）无需改动。
   *
   * @param system  系统指令（角色设定 / 输出约束）
   * @param user    用户内容
   * @param opts    { provider, temperature, scene, onDelta }
   *                scene 用于后端用量统计分账（P0-2），需为后端白名单值；
   *                未传则归为 generic，不影响功能。
   *                onDelta 可选：想「边生成边显示」的视图可挂它。
   */
  async function ask(system: string, user: string, opts: AskOptions = {}): Promise<AskResult> {
    const prompt = (system ? `${system}\n\n${user}` : user).trim()
    const res = await streamAiRequest(
      '/ai-proxy.php',
      {
        prompt,
        provider: opts.provider || 'deepseek',
        temperature: typeof opts.temperature === 'number' ? opts.temperature : 0.7,
        scene: opts.scene || 'generic'
      },
      { onDelta: opts.onDelta, onMeta: opts.onMeta, timeoutMs: opts.timeoutMs }
    )

    if (res.needLogin) {
      return { ok: false, needLogin: true, message: '请先登录后再使用 AI 能力' }
    }

    // 正文取累积的 delta；若 done 帧带了 text（如 ai_writer 端点）则优先，避免两处口径不一
    const fromDone = res.done && typeof res.done.text === 'string' ? res.done.text.trim() : ''
    const text = (fromDone || res.text || '').trim()

    if (res.ok && text) {
      return { ok: true, text }
    }
    return { ok: false, message: res.message || 'AI 暂时走神了，请稍后再试' }
  }

  return { ask, streamChat, streamAiRequest }
}
