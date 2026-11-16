import { useApi } from '@/composables/useApi'

/** 聚合搜索命中的素材 */
export interface SearchAssetHit {
  id: number
  title: string
  author: string
  kind: string
  thumb_path?: string | null
  original_url?: string | null
  mime?: string | null
  license_code: string
  license_name: string
  commercial_ok: boolean
  source_name: string
  topic?: { code: string; name: string } | null
}

/** 聚合搜索命中的知识条目 */
export interface SearchKbHit {
  id: number
  type: string
  title: string
  summary: string
  license_code: string
}

export interface SearchResult {
  q: string
  assets: SearchAssetHit[]
  kb: SearchKbHit[]
}

/** 双库聚合搜索（api/search.php） */
export function useSearchApi() {
  const { get } = useApi()

  return {
    searchAll(query: string, limit = 5) {
      const sp = new URLSearchParams()
      sp.set('q', query)
      sp.set('limit', String(limit))
      return get(`/search.php?${sp.toString()}`)
    }
  }
}
