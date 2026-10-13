const SETTINGS_KEY = 'gameSettings'
const PLAYER_KEY = 'playerNickname'
const HIGH_PREFIX = 'highscore_'
const LB_PREFIX = 'leaderboard_'
const MAX_RECORDS = 10
const MAX_AGE = 30 * 24 * 60 * 60 * 1000

/** 小游戏设置（存 localStorage，后台暂不落库） */
export interface GameSettings {
  soundEnabled: boolean
  musicEnabled: boolean
  soundVolume: number
  musicVolume: number
  [k: string]: unknown
}

/** 排行榜单条记录 */
export interface LeaderboardRecord {
  score: number
  playerName: string
  timestamp: number
  date: string
  [k: string]: unknown
}

const DEFAULT_SETTINGS: GameSettings = {
  soundEnabled: true,
  musicEnabled: true,
  soundVolume: 0.7,
  musicVolume: 0.5
}

export function useGameStorage() {
  function getSettings(): GameSettings {
    try {
      const raw = localStorage.getItem(SETTINGS_KEY)
      return raw ? (JSON.parse(raw) as GameSettings) : { ...DEFAULT_SETTINGS }
    } catch {
      return { ...DEFAULT_SETTINGS }
    }
  }

  function saveSettings(settings: GameSettings): boolean {
    try {
      localStorage.setItem(SETTINGS_KEY, JSON.stringify(settings))
      return true
    } catch {
      return false
    }
  }

  function setPlayerName(name: string): void {
    if (name) localStorage.setItem(PLAYER_KEY, name)
    else localStorage.removeItem(PLAYER_KEY)
  }

  function getPlayerName(): string {
    return localStorage.getItem(PLAYER_KEY) || '玩家'
  }

  function getHighScore(gameId: string): number {
    try {
      const score = localStorage.getItem(HIGH_PREFIX + gameId)
      return score ? parseInt(score, 10) : 0
    } catch {
      return 0
    }
  }

  function saveHighScore(gameId: string, score: number): boolean {
    try {
      const current = getHighScore(gameId)
      if (score > current) {
        localStorage.setItem(HIGH_PREFIX + gameId, String(score))
        return true
      }
      return false
    } catch {
      return false
    }
  }

  function cleanExpiredRecords(gameId: string): void {
    const key = LB_PREFIX + gameId
    try {
      const raw = localStorage.getItem(key)
      if (!raw) return
      const records = JSON.parse(raw) as LeaderboardRecord[]
      const cutoff = Date.now() - MAX_AGE
      const currentPlayer = getPlayerName()
      const valid = records.filter(
        (r) => r.timestamp >= cutoff || (currentPlayer && r.playerName === currentPlayer)
      )
      if (valid.length < records.length) {
        localStorage.setItem(key, JSON.stringify(valid))
      }
    } catch {
      // ignore
    }
  }

  function getTopScores(gameId: string, limit = 10): LeaderboardRecord[] {
    cleanExpiredRecords(gameId)
    try {
      const raw = localStorage.getItem(LB_PREFIX + gameId)
      if (!raw) return []
      const records = JSON.parse(raw) as LeaderboardRecord[]
      return records.slice(0, limit)
    } catch {
      return []
    }
  }

  function addScore(gameId: string, score: number, playerName?: string): boolean {
    const name = playerName || getPlayerName()
    try {
      cleanExpiredRecords(gameId)
      const records = getTopScores(gameId, MAX_RECORDS)
      records.push({
        score,
        playerName: name,
        timestamp: Date.now(),
        date: new Date().toLocaleString('zh-CN')
      })
      records.sort((a, b) => b.score - a.score)
      const top = records.slice(0, MAX_RECORDS)
      localStorage.setItem(LB_PREFIX + gameId, JSON.stringify(top))
      saveHighScore(gameId, score)
      return true
    } catch {
      return false
    }
  }

  function getAllScores(gameIds: string[]): Record<string, number> {
    const scores: Record<string, number> = {}
    gameIds.forEach((id) => {
      scores[id] = getTopScores(id, 1)[0]?.score || 0
    })
    return scores
  }

  function clearAll(): boolean {
    try {
      const keys = Object.keys(localStorage)
      keys.forEach((key) => {
        if (key.startsWith(HIGH_PREFIX) || key.startsWith(LB_PREFIX) || key === SETTINGS_KEY) {
          localStorage.removeItem(key)
        }
      })
      return true
    } catch {
      return false
    }
  }

  function formatNumber(num: number): string {
    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',')
  }

  return {
    getSettings,
    saveSettings,
    setPlayerName,
    getPlayerName,
    getHighScore,
    saveHighScore,
    getTopScores,
    addScore,
    getAllScores,
    clearAll,
    formatNumber
  }
}
