// 统一 AI 调用封装：所有「小页面 + AI」能力走后端 /api/ai-proxy.php（需登录会话）
import { useApi } from '@/composables/useApi.js'

export function useAi() {
  const { post } = useApi()

  /**
   * 发起一次 AI 生成请求
   * @param {string} system  系统指令（角色设定 / 输出约束）
   * @param {string} user    用户内容
   * @param {object} [opts]  { provider, temperature, scene }
   *                         scene 用于后端用量统计分账（P0-2），需为后端白名单值；
   *                         未传则归为 generic，不影响功能。
   * @returns {Promise<{ok:boolean, text?:string, message?:string, needLogin?:boolean}>}
   */
  async function ask(system, user, opts = {}) {
    const prompt = (system ? `${system}\n\n${user}` : user).trim()
    let res
    try {
      res = await post('/ai-proxy.php', {
        prompt,
        provider: opts.provider || 'deepseek',
        temperature: typeof opts.temperature === 'number' ? opts.temperature : 0.7,
        scene: opts.scene || 'generic'
      })
    } catch (e) {
      return { ok: false, message: '网络异常，请稍后再试' }
    }
    if (res && res._status === 401) {
      return { ok: false, needLogin: true, message: '请先登录后再使用 AI 能力' }
    }
    if (res && res.ok && typeof res.reply === 'string' && res.reply.trim()) {
      return { ok: true, text: res.reply.trim() }
    }
    return { ok: false, message: res?.msg || res?.message || 'AI 暂时走神了，请稍后再试' }
  }

  return { ask }
}
