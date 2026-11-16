import { ref, watch, onBeforeUnmount } from 'vue'
import { useSearchApi } from '@/api/search'
import type { SearchResult } from '@/api/search'

const EMPTY: SearchResult = { q: '', assets: [], kb: [] }

/**
 * 双库即时搜索：输入后防抖请求，丢弃过期响应。
 * 首页搜索框与快捷导航共用，避免两套节流/竞态逻辑。
 */
export function useGlobalSearch(delay = 260) {
  const { searchAll } = useSearchApi()

  const query = ref('')
  const loading = ref(false)
  const result = ref<SearchResult>({ ...EMPTY })

  let timer: number | null = null
  let seq = 0

  function reset(): void {
    if (timer) {
      window.clearTimeout(timer)
      timer = null
    }
    seq++
    loading.value = false
    result.value = { ...EMPTY }
  }

  watch(query, (value) => {
    if (timer) {
      window.clearTimeout(timer)
      timer = null
    }
    const q = value.trim()
    if (!q) {
      reset()
      return
    }
    loading.value = true
    timer = window.setTimeout(async () => {
      const mine = ++seq
      try {
        const res = await searchAll(q, 5)
        if (mine !== seq) return
        const data = res && res.success !== false ? res.data : null
        result.value = {
          q,
          assets: Array.isArray(data?.assets) ? data.assets : [],
          kb: Array.isArray(data?.kb) ? data.kb : []
        }
      } catch {
        if (mine === seq) result.value = { ...EMPTY, q }
      } finally {
        if (mine === seq) loading.value = false
      }
    }, delay)
  })

  function clear(): void {
    query.value = ''
    reset()
  }

  onBeforeUnmount(reset)

  return { query, loading, result, clear }
}
