// 统一 AI 调用封装
//  - ask()        : 一次性问答，走 /api/ai-proxy.php（需登录会话）
//  - streamChat() : 客服流式对话，走 /api/chatbot_stream.php（SSE，逐字返回 + 思考/工具轨迹）
import { useApi, buildApiUrl, buildApiHeaders } from '@/composables/useApi.js'
import { reportError } from '@/utils/errorMonitor.js'

/* ================================================================== */
/* SSE 解析                                                            */
/* ================================================================== */

/**
 * 规整换行：SSE 规范允许 \r\n / \r / \n 三种行结束符。
 *
 * 逐块规整对「\r 与 \n 被切在两个 chunk 里」是安全的——前者变成 \n、后者本来是 \n，
 * 拼接后依然是 \n\n，帧边界不会丢。若改成只在整段缓冲上 replace，就会漏掉这一刀。
 */
function normalizeNewlines(text) {
  return text.replace(/\r\n?/g, '\n')
}

/**
 * 解析单个 SSE 帧（不含末尾空行）。
 *
 * 只取 event / data 两个字段：本端点的契约里没有 id / retry，多写就是无用假设。
 * 注释帧（以 : 开头，如保活 `: ping`）返回 null，由调用方忽略。
 */
function parseFrame(block) {
  let event = 'message'
  const dataLines = []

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
  let data = null
  try {
    data = JSON.parse(raw)
  } catch (e) {
    // 非法 JSON 不抛：宁可丢一帧，也不能让整段对话炸掉
    data = null
  }
  return { event, data, raw }
}

/** 从缓冲中切出所有完整帧，返回剩余的不完整尾巴 */
function extractFrames(buffer) {
  const frames = []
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

/**
 * 发起客服流式对话。
 *
 * ⚠️ 不复用 useApi().post()：request() 内部 `await res.json()` 会把整个响应体
 * 当成 JSON 解析，SSE 流会被一次性吞掉（首帧之前就报错）。流式必须自己拿
 * ReadableStream 逐块读。
 *
 * @param {object}   opts
 * @param {string}   opts.message   本轮问题
 * @param {Array}    [opts.history] 历史轮次 [{role, content}]
 * @param {Function} [opts.onMeta]      (meta)                  {stream, configured}
 * @param {Function} [opts.onThinking]  ({phase, text})         思考轨迹
 * @param {Function} [opts.onToolCall]  ({name, label, ok, ms}) 工具调用轨迹
 * @param {Function} [opts.onDelta]     ({text})                正文增量
 * @param {Function} [opts.onError]     ({code, msg, ...})      服务端错误帧
 * @param {Function} [opts.onDone]      (done)                  收尾帧（含 fallback / 用量）
 * @returns {Promise<object> & {cancel: Function}}
 *   resolve: { ok, cancelled, streamUnavailable, httpStatus, message, errorCode, done, text }
 *   streamUnavailable=true 表示「这个端点根本没给出 SSE」（网络异常、405、致命错误
 *   的 JSON 兜底），调用方可以安全降级到非流式 /chatbot.php；而服务端明确回了
 *   error 帧（如 rate_limited）时不会置位——降级重试只会再撞一次墙。
 */
export function streamChat(opts = {}) {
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

  const finish = (result) => {
    clearTimeout(timer)
    return result
  }

  const run = async () => {
    let res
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
        body: JSON.stringify({ message, history }),
        signal: controller.signal
      })
    } catch (e) {
      if (controller.signal.aborted) {
        return finish({
          ok: false,
          cancelled: true,
          streamUnavailable: false,
          httpStatus: 0,
          message: timedOut ? '回答超时了，请再试一次～' : ''
        })
      }
      reportError('api', { message: e?.message || '流式请求异常', source: STREAM_PATH })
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
      } catch (e) {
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
      // 浏览器不支持流式读取（老 Safari / 被 polyfill 掉）——降级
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
    let done = null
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
          const data = frame.data || {}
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
      reportError('api', { message: e?.message || '流式读取异常', source: STREAM_PATH })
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
      } catch (e) {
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

  const promise = run()
  // 供 UI 挂「停止生成」按钮
  promise.cancel = () => controller.abort()
  return promise
}

/* ================================================================== */
/* 对外 composable                                                     */
/* ================================================================== */

export function useAi() {
  const { post } = useApi()

  /**
   * 发起一次 AI 生成请求（非流式，一次性返回）
   * @param {string} system  系统指令（角色设定 / 输出约束）
   * @param {string} user    用户内容
   * @param {object} [opts]  { provider, temperature, scene }
   *                         scene 用于后端用量统计分账（P0-2），需为后端白名单值；
   *                         未传则归为 generic，不影响功能。
   * @returns {Promise<{ok:boolean, text?:string, message?:string, needLogin?:boolean}>}
   */
  async function ask(system, user, opts = {}) {
    const prompt = (system ? `${system}\n\n${user}` : user).trim()
    let res
    try {
      res = await post('/ai-proxy.php', {
        prompt,
        provider: opts.provider || 'deepseek',
        temperature: typeof opts.temperature === 'number' ? opts.temperature : 0.7,
        scene: opts.scene || 'generic'
      })
    } catch (e) {
      return { ok: false, message: '网络异常，请稍后再试' }
    }
    if (res && res._status === 401) {
      return { ok: false, needLogin: true, message: '请先登录后再使用 AI 能力' }
    }
    if (res && res.ok && typeof res.reply === 'string' && res.reply.trim()) {
      return { ok: true, text: res.reply.trim() }
    }
    return { ok: false, message: res?.msg || res?.message || 'AI 暂时走神了，请稍后再试' }
  }

  return { ask, streamChat }
}
