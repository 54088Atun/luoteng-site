import { ref, onBeforeUnmount } from 'vue'

/**
 * P2-2 AI 语音播报（浏览器原生 TTS）
 *
 * 为什么用原生 `speechSynthesis` 而不是云端 TTS：
 * - 零后端成本、零密钥、零新增依赖；与 P0-9 的语音输入（Web Speech ASR）同属官方推荐栈，
 *   两者合起来构成「语音问 → 语音答」闭环。
 * - 代价（如实说）：音色取决于用户系统语音库，质量不如商用 TTS；不支持的环境下
 *   调用方应隐藏入口（见 `supported`）。
 *
 * 长文本按句切块顺序播报：Chrome 对超长 utterance 会在约 15s 后**静默截断**，
 * 切块后既避免截断，也让「停止」更快生效。
 */

/** 单块最大字符数：中文 TTS 约 4–6 字/秒，60 字约 10–15s，处于截断阈值以内 */
const MAX_CHUNK = 60

/** 按句末标点切句，再把超长句硬切；合并短句以减少块数 */
function splitChunks(text: string): string[] {
  const normalized = String(text || '')
    .replace(/[ \t\u3000]+/g, ' ')
    .trim()
  if (!normalized) return []

  const sentences = normalized.match(/[^。！？!?；;\n]+[。！？!?；;]?/g) || [normalized]
  const chunks: string[] = []
  let buf = ''
  const flush = () => {
    if (buf) {
      chunks.push(buf)
      buf = ''
    }
  }

  for (const raw of sentences) {
    const s = raw.trim()
    if (!s) continue
    if (s.length > MAX_CHUNK) {
      flush()
      for (let i = 0; i < s.length; i += MAX_CHUNK) chunks.push(s.slice(i, i + MAX_CHUNK))
      continue
    }
    if ((buf + s).length > MAX_CHUNK) flush()
    buf += s
  }
  flush()
  return chunks
}

export function useSpeechSynthesis(lang = 'zh-CN') {
  const supported =
    typeof window !== 'undefined' &&
    'speechSynthesis' in window &&
    typeof window.SpeechSynthesisUtterance === 'function'

  const speaking = ref(false)

  let chunks: string[] = []
  let cursor = 0

  /**
   * 优先精确匹配目标语言，其次任意中文语音；都没有则交给浏览器默认。
   * 注意：返回类型不做显式标注 —— `SpeechSynthesisVoice` 是纯类型接口（无运行时全局绑定），
   * 写出来会被 eslint 基础规则 `no-undef` 误报；此处靠推断即可得到精确类型。
   */
  function pickVoice() {
    if (!supported) return null
    const voices = window.speechSynthesis.getVoices()
    if (!voices || !voices.length) return null
    return (
      voices.find((v) => v.lang === lang) ||
      voices.find((v) => (v.lang || '').toLowerCase().startsWith('zh')) ||
      null
    )
  }

  function reset(): void {
    speaking.value = false
    chunks = []
    cursor = 0
  }

  function speakNext(): void {
    if (cursor >= chunks.length) {
      reset()
      return
    }
    const u = new SpeechSynthesisUtterance(chunks[cursor])
    const voice = pickVoice()
    if (voice) u.voice = voice
    u.lang = lang
    u.rate = 1
    u.pitch = 1
    u.onend = () => {
      cursor += 1
      speakNext()
    }
    // 取消（cancel）与合成失败都会走这里：统一收尾，避免状态卡在"播报中"
    u.onerror = () => reset()
    window.speechSynthesis.speak(u)
  }

  function stop(): void {
    if (!supported) return
    try {
      window.speechSynthesis.cancel()
    } catch {
      // ignore
    }
    reset()
  }

  function speak(text: string): void {
    if (!supported) return
    const next = splitChunks(text)
    if (!next.length) return
    stop()
    chunks = next
    cursor = 0
    speaking.value = true
    speakNext()
  }

  /** 点同一按钮：播报中则停止，否则开始播报 */
  function toggle(text: string): void {
    if (speaking.value) stop()
    else speak(text)
  }

  onBeforeUnmount(stop)

  return { supported, speaking, speak, stop, toggle }
}
