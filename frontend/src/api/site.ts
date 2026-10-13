import { useApi } from '@/composables/useApi.js'

export function useSiteApi() {
  const { get } = useApi()

  // 统一使用带 .php 后缀的真实文件路径：
  // 服务器 nginx 对 /api/ 无后缀请求会回退到首页 HTML（而非 API），
  // 显式 .php 可直连后端文件，避免返回 HTML 导致配置加载失败。
  function getConfig() {
    return get('/config/site.php')
  }

  function getNav() {
    return get('/nav.php')
  }

  function getStatus() {
    return get('/site_status.php')
  }

  function getBanners() {
    return get('/banners.php')
  }

  function getExtraPages() {
    return get('/extra_pages.php')
  }

  return { getConfig, getNav, getStatus, getBanners, getExtraPages }
}
