const SETTINGS_KEY = 'gameSettings'
const PLAYER_KEY = 'playerNickname'
const HIGH_PREFIX = 'highscore_'
const LB_PREFIX = 'leaderboard_'
const MAX_RECORDS = 10
const MAX_AGE = 30 * 24 * 60 * 60 * 1000

export function useGameStorage() {
  function getSettings() {
    try {
      const raw = localStorage.getItem(SETTINGS_KEY)
      return raw ? JSON.parse(raw) : {
        soundEnabled: true,
        musicEnabled: true,
        soundVolume: 0.7,
        musicVolume: 0.5
      }
    } catch {
      return {
        soundEnabled: true,
        musicEnabled: true,
        soundVolume: 0.7,
        musicVolume: 0.5
      }
    }
  }

  function saveSettings(settings) {
    try {
      localStorage.setItem(SETTINGS_KEY, JSON.stringify(settings))
      return true
    } catch {
      return false
    }
  }

  function setPlayerName(name) {
    if (name) localStorage.setItem(PLAYER_KEY, name)
    else localStorage.removeItem(PLAYER_KEY)
  }

  function getPlayerName() {
    return localStorage.getItem(PLAYER_KEY) || '玩家'
  }

  function getHighScore(gameId) {
    try {
      const score = localStorage.getItem(HIGH_PREFIX + gameId)
      return score ? parseInt(score, 10) : 0
    } catch {
      return 0
    }
  }

  function saveHighScore(gameId, score) {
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

  function cleanExpiredRecords(gameId) {
    const key = LB_PREFIX + gameId
    try {
      const raw = localStorage.getItem(key)
      if (!raw) return
      const records = JSON.parse(raw)
      const cutoff = Date.now() - MAX_AGE
      const currentPlayer = getPlayerName()
      const valid = records.filter(r => r.timestamp >= cutoff || (currentPlayer && r.playerName === currentPlayer))
      if (valid.length < records.length) {
        localStorage.setItem(key, JSON.stringify(valid))
      }
    } catch {
      // ignore
    }
  }

  function getTopScores(gameId, limit = 10) {
    cleanExpiredRecords(gameId)
    try {
      const raw = localStorage.getItem(LB_PREFIX + gameId)
      if (!raw) return []
      const records = JSON.parse(raw)
      return records.slice(0, limit)
    } catch {
      return []
    }
  }

  function addScore(gameId, score, playerName) {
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

  function getAllScores(gameIds) {
    const scores = {}
    gameIds.forEach(id => {
      scores[id] = getTopScores(id, 1)[0]?.score || 0
    })
    return scores
  }

  function clearAll() {
    try {
      const keys = Object.keys(localStorage)
      keys.forEach(key => {
        if (key.startsWith(HIGH_PREFIX) || key.startsWith(LB_PREFIX) || key === SETTINGS_KEY) {
          localStorage.removeItem(key)
        }
      })
      return true
    } catch {
      return false
    }
  }

  function formatNumber(num) {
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
