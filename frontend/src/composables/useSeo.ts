import { watchEffect, onUnmounted } from 'vue'

/**
 * 轻量 SEO：canonical / description / JSON-LD（不做 SSR，运行时注入）。
 *
 * 用法（页面 setup 内，依赖响应式数据即可自动更新）：
 *   useSeo(() => ({
 *     title: `${entry.value?.title} - 陆筒分享`,
 *     description: entry.value?.summary || '',
 *     path: `/kb/${entry.value?.id ?? ''}`,
 *     jsonLd: { '@context': 'https://schema.org', '@type': 'Article', ... }
 *   }))
 */
export interface SeoOptions {
  /** 页面标题；不传则保留路由 meta 设置的标题 */
  title?: string
  /** meta description；不传则保留站点默认描述 */
  description?: string
  /** 站内路径（不含域名），用于拼 canonical；不传则不写 canonical */
  path?: string
  /** 结构化数据（schema.org），支持单对象或数组 */
  jsonLd?: Record<string, unknown> | Record<string, unknown>[] | null
}

const JSON_LD_ATTR = 'data-seo-jsonld'
const DEFAULT_DESCRIPTION =
  '陆筒分享（Luto Share）——开放许可的素材库与知识库：找图、查许可、打包导出，并把能不能商用、要不要署名一次讲清。'

function upsertMeta(name: string, content: string): void {
  if (!content) return
  let el = document.head.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)
  if (!el) {
    el = document.createElement('meta')
    el.setAttribute('name', name)
    document.head.appendChild(el)
  }
  el.setAttribute('content', content)
}

function upsertCanonical(href: string): void {
  let el = document.head.querySelector<HTMLLinkElement>('link[rel="canonical"]')
  if (!el) {
    el = document.createElement('link')
    el.setAttribute('rel', 'canonical')
    document.head.appendChild(el)
  }
  el.setAttribute('href', href)
}

function replaceJsonLd(data: SeoOptions['jsonLd']): void {
  document.head.querySelectorAll(`script[${JSON_LD_ATTR}]`).forEach((old) => old.remove())
  if (!data) return

  const payload = Array.isArray(data) ? data : [data]
  payload.forEach((item) => {
    if (!item || typeof item !== 'object') return
    const script = document.createElement('script')
    script.type = 'application/ld+json'
    script.setAttribute(JSON_LD_ATTR, '1')
    script.textContent = JSON.stringify(item)
    document.head.appendChild(script)
  })
}

export function useSeo(getOptions: () => SeoOptions): void {
  const stop = watchEffect(() => {
    const opts = getOptions()
    if (opts.title) document.title = opts.title

    const description = (opts.description || DEFAULT_DESCRIPTION).replace(/\s+/g, ' ').trim()
    upsertMeta('description', description.slice(0, 200))

    if (opts.path) {
      const clean = opts.path.split('?')[0]
      upsertCanonical(`${window.location.origin}${clean}`)
    }

    replaceJsonLd(opts.jsonLd ?? null)
  })

  onUnmounted(() => {
    stop()
    document.head.querySelectorAll(`script[${JSON_LD_ATTR}]`).forEach((old) => old.remove())
  })
}
