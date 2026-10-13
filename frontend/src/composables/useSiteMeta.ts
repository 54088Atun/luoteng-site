import { watchEffect } from 'vue'
import { useSiteStatus } from '@/composables/useSiteStatus'

/**
 * 站点全局 meta 同步（A-01）
 * 根据后台配置动态更新 favicon / description / keywords / theme-color。
 * 页面标题仍由 router 守卫按路由 meta.title 设置，这里不覆盖。
 */
export function useSiteMeta(): void {
  const { config } = useSiteStatus()

  watchEffect(() => {
    const cfg = config.value
    if (!cfg) return

    // Favicon
    const favicon = cfg.favicon || cfg.logo_2d || '/favicon.ico'
    let link = document.querySelector<HTMLLinkElement>("link[rel~='icon']")
    if (!link) {
      link = document.createElement('link')
      link.rel = 'icon'
      document.head.appendChild(link)
    }
    link.href = favicon

    // SEO description
    if (cfg.seo_description) {
      setMeta('description', cfg.seo_description)
    }
    // SEO keywords
    if (cfg.seo_keywords) {
      setMeta('keywords', cfg.seo_keywords)
    }
  })
}

function setMeta(name: string, content: string): void {
  let el = document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)
  if (!el) {
    el = document.createElement('meta')
    el.setAttribute('name', name)
    document.head.appendChild(el)
  }
  el.setAttribute('content', content)
}
