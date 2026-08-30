import { useApi } from '@/composables/useApi.js'

export function useSiteApi() {
  const { get } = useApi()

  function getConfig() {
    return get('/config/site')
  }

  function getNav() {
    return get('/nav')
  }

  function getStatus() {
    return get('/site_status')
  }

  return { getConfig, getNav, getStatus }
}