import { useApi } from '@/composables/useApi.js'

/** 知识库列表查询参数（与 api/kb.php 的 GET 参数一致） */
export interface KbListParams {
  page?: number | string
  limit?: number | string
  q?: string
  type?: string
}

/** 知识库公开接口（api/kb.php） */
export function useKbApi() {
  const { get, post } = useApi()

  return {
    /** 列表：params { page, limit, q, type } */
    getEntries(params: KbListParams = {}) {
      const qs = new URLSearchParams()
      Object.entries(params).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined) qs.set(k, String(v))
      })
      return get(`/kb.php?${qs.toString()}`)
    },

    /** 单条详情 */
    getEntry(id: number | string) {
      return get(`/kb.php?id=${id}`)
    },

    /**
     * 保存 AI 翻译（写接口，需登录）
     * POST /api/kb.php?action=save_translation
     * body: { id, language, text }
     * → 后端写入 ai_translation JSON 列 + 置 ai_assisted=1
     */
    saveTranslation(id: number | string, language: string, text: string) {
      return post(`/kb.php?action=save_translation`, { id, language, text })
    }
  }
}

/** type ENUM → 中文标签 */
export function kbTypeLabel(t: string): string {
  const map: Record<string, string> = {
    knowledge: '知识点',
    tutorial: '教程',
    case: '案例',
    faq: '问答'
  }
  return map[t] || t
}
