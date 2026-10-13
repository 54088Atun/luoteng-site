import { ref, onBeforeUnmount } from 'vue'

/* Web Speech API 未包含在 TS 标准 DOM 库里，这里按用到的子集声明最小结构 */
interface SpeechAlternativeLike {
  transcript: string
}
interface SpeechResultLike {
  length: number
  [index: number]: SpeechAlternativeLike
}
interface SpeechResultListLike {
  length: number
  [index: number]: SpeechResultLike
}
interface SpeechResultEventLike {
  results: SpeechResultListLike
}
interface SpeechErrorEventLike {
  error?: string
}
interface SpeechRecognitionLike {
  lang: string
  interimResults: boolean
  continuous: boolean
  onstart: (() => void) | null
  onresult: ((e: SpeechResultEventLike) => void) | null
  onerror: ((e: SpeechErrorEventLike) => void) | null
  onend: (() => void) | null
  start(): void
  stop(): void
}
type SpeechRecognitionCtor = new () => SpeechRecognitionLike

/**
 * P0-9 语音输入（Web Speech API）：把语音实时转写为文本，零后端成本。
 *
 * - 不支持的浏览器（如 Firefox）`supported=false`，调用方据此隐藏入口；
 * - `toggle(getBase, onText)`：开始/停止识别；`getBase` 为当前已输入文本（语音追加其后），
 *   `onText` 接收转写结果（含中间态，可实时回填输入框）；
 * - 权限被拒 / 无语音 等异常通过 `error` 暴露可读文案，调用方按需提示。
 *
 * @param lang 识别语言，默认中文（zh-CN）
 */
export function useVoiceInput(lang = 'zh-CN') {
  const supported = ref(false)
  const listening = ref(false)
  const error = ref('')

  let recognition: SpeechRecognitionLike | null = null
  let base = ''
  let onText: ((text: string) => void) | null = null

  const speechWindow =
    typeof window !== 'undefined'
      ? (window as unknown as {
          SpeechRecognition?: SpeechRecognitionCtor
          webkitSpeechRecognition?: SpeechRecognitionCtor
        })
      : null
  const SR: SpeechRecognitionCtor | null = speechWindow
    ? speechWindow.SpeechRecognition || speechWindow.webkitSpeechRecognition || null
    : null

  if (SR) {
    supported.value = true
    recognition = new SR()
    const rec = recognition
    rec.lang = lang
    rec.interimResults = true // 边说边出字
    rec.continuous = false // 一次一句，说完自动结束

    rec.onstart = () => {
      listening.value = true
      error.value = ''
    }
    rec.onresult = (e: SpeechResultEventLike) => {
      let text = ''
      for (let i = 0; i < e.results.length; i++) {
        text += e.results[i][0].transcript
      }
      if (onText) onText(base + text)
    }
    rec.onerror = (e: SpeechErrorEventLike) => {
      listening.value = false
      const code = e && e.error
      if (code === 'not-allowed' || code === 'service-not-allowed') error.value = '麦克风未授权'
      else if (code === 'no-speech') error.value = '没听清，请再说一次'
      else if (code !== 'aborted') error.value = '语音识别失败了'
    }
    rec.onend = () => {
      listening.value = false
    }
  }

  /**
   * 开始/停止语音识别。
   * @param getBase 当前输入框已有文本（转写结果追加其后）
   * @param onResult 转写回调
   */
  function toggle(getBase: string, onResult: (text: string) => void): void {
    if (!recognition) return
    onText = onResult
    if (listening.value) {
      try {
        recognition.stop()
      } catch {
        /* ignore */
      }
      return
    }
    base = typeof getBase === 'string' ? getBase : ''
    try {
      recognition.start()
    } catch {
      // 上一次 start 尚未结束时再调 start 会抛——忽略即可
    }
  }

  function stop(): void {
    if (recognition && listening.value) {
      try {
        recognition.stop()
      } catch {
        /* ignore */
      }
    }
  }

  onBeforeUnmount(stop)

  return { supported, listening, error, toggle, stop }
}
