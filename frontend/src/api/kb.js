import { useApi } from '@/composables/useApi.js'

/** 知识库公开接口（api/kb.php） */
export function useKbApi() {
  const { get, post } = useApi()

  return {
    /** 列表：params { page, limit, q, type } */
    getEntries(params = {}) {
      const qs = new URLSearchParams()
      Object.entries(params).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined) qs.set(k, v)
      })
      return get(`/kb.php?${qs.toString()}`)
    },

    /** 单条详情 */
    getEntry(id) {
      return get(`/kb.php?id=${id}`)
    },

    /**
     * 保存 AI 翻译（写接口，需登录）
     * POST /api/kb.php?action=save_translation
     * body: { id, language, text }
     * → 后端写入 ai_translation JSON 列 + 置 ai_assisted=1
     */
    saveTranslation(id, language, text) {
      return post(`/kb.php?action=save_translation`, { id, language, text })
    }
  }
}

/** type ENUM → 中文标签 */
export function kbTypeLabel(t) {
  const map = {
    knowledge: '知识点',
    tutorial: '教程',
    case: '案例',
    faq: '问答'
  }
  return map[t] || t
}
