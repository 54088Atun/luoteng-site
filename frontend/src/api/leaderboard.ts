import { useApi } from '@/composables/useApi.js'

// 当前月份 key：YYYY-MM（本地时区）
export function currentMonthKey(): string {
  const d = new Date()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  return `${d.getFullYear()}-${m}`
}

/**
 * 账号月度排行榜（服务端 /api/leaderboard.php）
 * 每个账号每款游戏每月只保留最高分，仅登录后提交有效。
 */
export function useLeaderboardApi() {
  const { get, post } = useApi()

  // 拉取某游戏当月榜单（无需登录可读；登录后返回 is_me / my_rank）
  function getMonthly(game: string, month = currentMonthKey()) {
    return get(`/leaderboard.php?game=${encodeURIComponent(game)}&month=${encodeURIComponent(month)}`)
  }

  // 提交分数（仅登录有效；低于当月已有成绩会被服务端忽略）
  function submitScore(game: string, score: string | number) {
    const s = Math.max(0, Math.floor(Number(score) || 0))
    if (!game || s <= 0) return Promise.resolve({ success: false })
    return post('/leaderboard.php', { game, score: s })
  }

  return { getMonthly, submitScore, currentMonthKey }
}
