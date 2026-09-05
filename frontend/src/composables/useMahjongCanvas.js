import { ref, nextTick } from 'vue'

const LOGICAL_W = 1100
const LOGICAL_H = 750

export function useMahjongCanvas() {
  const canvasRef = ref(null)
  const ctxRef = ref(null)

  function setupCanvas() {
    const canvas = canvasRef.value
    const ctx = ctxRef.value
    if (!canvas || !ctx) return
    const dpr = window.devicePixelRatio || 1
    const rect = canvas.getBoundingClientRect()
    const cssW = rect.width || LOGICAL_W
    const cssH = rect.height || (cssW * LOGICAL_H) / LOGICAL_W

    if (canvas.width !== Math.floor(cssW * dpr) || canvas.height !== Math.floor(cssH * dpr)) {
      canvas.width = Math.floor(cssW * dpr)
      canvas.height = Math.floor(cssH * dpr)
    }

    ctx.setTransform(
      dpr * (cssW / LOGICAL_W), 0,
      0, dpr * (cssH / LOGICAL_H),
      0, 0
    )
  }

  function formatTile(tile) {
    if (!tile) return '--'
    const suit = Math.floor(tile / 100)
    const num = tile % 100
    const suits = { 1: '条', 2: '筒', 3: '万', 4: '字' }
    const texts = { 1: '一', 2: '二', 3: '三', 4: '四', 5: '五', 6: '六', 7: '七', 8: '八', 9: '九' }
    const zi = { 1: '东', 2: '南', 3: '西', 4: '北', 5: '白', 6: '发', 7: '中' }
    if (suit === 4) return zi[num] || num
    return (texts[num] || num) + suits[suit]
  }

  function drawGame(state, players, myPos, selectedTileIdx) {
    const ctx = ctxRef.value
    if (!ctx || !state) return
    ctx.clearRect(0, 0, LOGICAL_W, LOGICAL_H)
    const W = LOGICAL_W, H = LOGICAL_H

    ctx.fillStyle = '#0d5e2e'
    ctx.fillRect(0, 0, W, H)

    ctx.fillStyle = '#0a3d1e'
    ctx.fillRect(240, 150, W - 480, H - 300)
    ctx.strokeStyle = '#1a6b3a'
    ctx.lineWidth = 3
    ctx.strokeRect(240, 150, W - 480, H - 300)

    for (let i = 0; i < 4; i++) {
      const relPos = (i - myPos + 4) % 4
      try {
        drawPlayerArea(relPos, i, state, players, myPos, selectedTileIdx)
      } catch (e) {
        console.error('[drawGame] 绘制玩家区域失败 relPos=' + relPos + ' actualPos=' + i, e)
      }
    }

    drawCenterInfo(state)
  }

  function drawCenterInfo(state) {
    const ctx = ctxRef.value
    const W = LOGICAL_W, H = LOGICAL_H
    const cx = W / 2, cy = H / 2
    const tileSize = 42

    if (state.flippedTile) {
      drawTile(cx - 80, cy - 50, state.flippedTile, tileSize, false, false)
      ctx.fillStyle = '#f39c12'
      ctx.font = 'bold 14px sans-serif'
      ctx.textAlign = 'center'
      ctx.fillText('翻鸡', cx - 59, cy + 26)
      ctx.fillStyle = '#fff'
      ctx.fillText('鸡牌: ' + formatTile(state.chickenTile), cx - 59, cy + 46)
    } else {
      ctx.fillStyle = 'rgba(255,255,255,0.4)'
      ctx.font = '16px sans-serif'
      ctx.textAlign = 'center'
      ctx.fillText('胡牌后翻鸡', cx - 20, cy)
    }

    if (state.lastDiscard) {
      const ld = state.lastDiscard
      drawTile(cx + 30, cy - 50, ld.tile, tileSize, false, false)
      ctx.strokeStyle = '#f1c40f'
      ctx.lineWidth = 3
      ctx.strokeRect(cx + 30, cy - 50, tileSize, tileSize * 1.4)
      ctx.fillStyle = '#f1c40f'
      ctx.font = 'bold 14px sans-serif'
      ctx.textAlign = 'center'
      ctx.fillText('最新', cx + 51, cy + 28)
    }
  }

  function getPlayerByPosition(pos, players) {
    if (!players || !players.length) return null
    for (let i = 0; i < players.length; i++) {
      const pPos = players[i].position !== undefined ? players[i].position : i
      if (pPos === pos) return players[i]
    }
    return players[pos] || null
  }

  function getPlayerName(pos, players) {
    const p = getPlayerByPosition(pos, players)
    if (p && p.nickname) return p.nickname
    const windNames = ['东家', '南家', '西家', '北家']
    return windNames[pos] || `玩家${pos + 1}`
  }

  function isPlayerTingReported(pos, state) {
    return (state.tingPlayers || []).includes(pos)
  }

  function drawPlayerArea(relPos, actualPos, state, players, myPos, selectedTileIdx) {
    const hand = Array.isArray(state.hands?.[actualPos]) ? state.hands[actualPos] : []
    const melds = Array.isArray(state.melds?.[actualPos]) ? state.melds[actualPos] : []
    const discards = Array.isArray(state.discards?.[actualPos]) ? state.discards[actualPos] : []
    const isCurrent = state.currentPlayer === actualPos

    switch (relPos) {
      case 0:
        drawBottomPlayer(actualPos, hand, melds, discards, isCurrent, state, players, myPos, selectedTileIdx)
        break
      case 1:
        drawRightPlayer(actualPos, hand, melds, discards, isCurrent, state, players)
        break
      case 2:
        drawTopPlayer(actualPos, hand, melds, discards, isCurrent, state, players)
        break
      case 3:
        drawLeftPlayer(actualPos, hand, melds, discards, isCurrent, state, players)
        break
    }
  }

  function drawBottomPlayer(actualPos, hand, melds, discards, isCurrent, state, players, myPos, selectedTileIdx) {
    const W = LOGICAL_W, H = LOGICAL_H
    const tileSize = 48
    const spacing = 6
    const y = H - 110

    drawMelds(30, H - 180, melds, 34, false, false)

    let drawnIdx = -1
    let drawnTile = null
    if (state.lastDrawnTile && state.lastDrawnTile.player === actualPos) {
      drawnTile = state.lastDrawnTile.tile
      for (let k = hand.length - 1; k >= 0; k--) {
        if (hand[k] === drawnTile) { drawnIdx = k; break }
      }
    }

    const showCount = drawnIdx >= 0 ? hand.length - 1 : hand.length
    const gapAfter13 = drawnIdx >= 0 ? tileSize + spacing + 18 : 0
    const mainWidth = showCount * (tileSize + spacing) - spacing
    const startX = W / 2 - (mainWidth + gapAfter13) / 2

    for (let i = 0; i < hand.length; i++) {
      if (i === drawnIdx) continue
      const idx = (drawnIdx >= 0 && i > drawnIdx) ? i - 1 : i
      let x = startX + idx * (tileSize + spacing)
      if (drawnIdx >= 0 && i > drawnIdx) x += gapAfter13
      const isSelected = selectedTileIdx === i
      drawTile(x, isSelected ? y - 12 : y, hand[i], tileSize, false, isSelected)
    }

    if (drawnIdx >= 0) {
      const drawnX = startX + showCount * (tileSize + spacing) + 18
      const isSelected = selectedTileIdx === drawnIdx
      drawTile(drawnX, isSelected ? y - 12 : y, hand[drawnIdx], tileSize, false, isSelected)
      const ctx = ctxRef.value
      ctx.strokeStyle = '#f1c40f'
      ctx.lineWidth = 2
      ctx.strokeRect(drawnX - 2, (isSelected ? y - 12 : y) - 2, tileSize + 4, tileSize * 1.4 + 4)
    }

    drawDiscardGrid(W / 2 - 150, H - 300, discards, 30, 10, 2)
    drawPlayerName(W / 2, H - 20, actualPos, isCurrent, players, myPos, state)
  }

  function drawRightPlayer(actualPos, hand, melds, discards, isCurrent, state, players) {
    const W = LOGICAL_W, H = LOGICAL_H
    const tileSize = 34
    const spacing = 4
    const handLen = hand.length
    const x = W - 85
    const startY = H / 2 - (handLen * (tileSize * 0.5 + spacing * 0.5)) / 2

    for (let i = 0; i < handLen; i++) {
      const y = startY + i * (tileSize * 0.5 + spacing * 0.5)
      drawTileBack(x, y, tileSize, tileSize * 0.7)
    }

    drawMelds(W - 404, 170, melds, 28, false, false)
    drawDiscardGrid(W - 225, 430, discards, 28, 6, 2)
    drawPlayerName(W - 50, 140, actualPos, isCurrent, players, -1, state)
  }

  function drawTopPlayer(actualPos, hand, melds, discards, isCurrent, state, players) {
    const W = LOGICAL_W
    const tileSize = 34
    const spacing = 4
    const handLen = hand.length
    const y = 40
    const startX = W / 2 - (handLen * (tileSize * 0.65 + spacing)) / 2

    for (let i = 0; i < handLen; i++) {
      const x = startX + i * (tileSize * 0.65 + spacing)
      drawTileBack(x, y, tileSize * 0.65, tileSize * 0.9)
    }

    drawMelds(30, 85, melds, 28, false, true)
    drawDiscardGrid(W / 2 - 20, 85, discards, 28, 8, 2)
    drawPlayerName(W / 2, 20, actualPos, isCurrent, players, -1, state)
  }

  function drawLeftPlayer(actualPos, hand, melds, discards, isCurrent, state, players) {
    const H = LOGICAL_H
    const tileSize = 34
    const spacing = 4
    const handLen = hand.length
    const x = 45
    const cardH = tileSize * 0.5 + spacing * 0.5
    const startY = H / 2 - (handLen * cardH) / 2
    const endY = startY + handLen * cardH

    for (let i = 0; i < handLen; i++) {
      const y = startY + i * cardH
      drawTileBack(x, y, tileSize, tileSize * 0.7)
    }

    const meldY = Math.max(85, startY - 65)
    drawMelds(20, meldY, melds, 28, false, false)
    const discardY = Math.min(H - 220, endY + 25)
    drawDiscardGrid(45, discardY, discards, 28, 6, 2)
    drawPlayerName(75, Math.max(35, meldY - 28), actualPos, isCurrent, players, -1, state)
  }

  function drawPlayerName(x, y, actualPos, isCurrent, players, myPos, state) {
    const ctx = ctxRef.value
    let pName = getPlayerName(actualPos, players)
    if (actualPos === myPos) pName += ' (你)'
    if (isPlayerTingReported(actualPos, state)) pName += ' [听]'

    const text = (isCurrent ? '▶ ' : '') + pName
    ctx.font = 'bold 16px sans-serif'
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    const metrics = ctx.measureText(text)
    const pad = 8

    ctx.fillStyle = 'rgba(0,0,0,0.45)'
    ctx.beginPath()
    if (typeof ctx.roundRect === 'function') {
      // 现代浏览器原生圆角矩形
      ctx.roundRect(x - metrics.width / 2 - pad, y - 12, metrics.width + pad * 2, 24, 8)
    } else {
      // 兼容旧内核（Safari <16 / 老 WebView）：手动画圆角路径
      const rx = x - metrics.width / 2 - pad
      const ry = y - 12
      const rw = metrics.width + pad * 2
      const rh = 24
      const r = 8
      ctx.moveTo(rx + r, ry)
      ctx.arcTo(rx + rw, ry, rx + rw, ry + rh, r)
      ctx.arcTo(rx + rw, ry + rh, rx, ry + rh, r)
      ctx.arcTo(rx, ry + rh, rx, ry, r)
      ctx.arcTo(rx, ry, rx + rw, ry, r)
      ctx.closePath()
    }
    ctx.fill()

    ctx.fillStyle = isCurrent ? '#f1c40f' : '#fff'
    ctx.fillText(text, x, y)
  }

  function drawTileBack(x, y, w, h) {
    const ctx = ctxRef.value
    ctx.fillStyle = '#1a3c5a'
    ctx.fillRect(x, y, w, h)
    ctx.strokeStyle = '#0d2a40'
    ctx.lineWidth = 1
    ctx.strokeRect(x, y, w, h)
    ctx.fillStyle = 'rgba(255,255,255,0.15)'
    ctx.fillRect(x + 2, y + 2, w - 4, h - 4)
  }

  function drawMelds(x, y, melds, tileSize, vertical, _topSide) {
    if (!melds || !melds.length) return
    const ctx = ctxRef.value
    const groupSpacing = vertical ? tileSize * 4.0 : tileSize * 3.5
    for (let i = 0; i < melds.length; i++) {
      const m = melds[i]
      const gx = vertical ? x : x + i * groupSpacing
      const gy = vertical ? y + i * groupSpacing : y
      const tiles = m.tiles || []
      const fromPos = m.from !== undefined && m.from !== null ? m.from : -1
      const fromIdx = 0
      for (let j = 0; j < tiles.length; j++) {
        const tx = vertical ? gx : gx + j * (tileSize + 2)
        const ty = vertical ? gy + j * (tileSize * 1.35 + 2) : gy
        // 碰/杠等来自别家的牌在第一张上做黄点标记
        const isFrom = j === fromIdx && fromPos >= 0
        drawTile(tx, ty, tiles[j], tileSize, false, false)
        if (isFrom) {
          ctx.fillStyle = '#f1c40f'
          ctx.beginPath()
          ctx.arc(tx + tileSize / 2, ty + tileSize * 0.15, tileSize * 0.12, 0, Math.PI * 2)
          ctx.fill()
        }
      }
    }
  }

  function drawDiscardGrid(x, y, discards, tileSize, cols) {
    if (!discards || !discards.length) return
    const c = cols || 8
    for (let i = 0; i < discards.length; i++) {
      const col = i % c
      const row = Math.floor(i / c)
      const dx = x + col * (tileSize + 2)
      const dy = y + row * (tileSize * 1.35 + 2)
      drawTile(dx, dy, discards[i], tileSize, false, false)
    }
  }

  function drawTile(x, y, tile, size, flipped, selected) {
    const ctx = ctxRef.value
    ctx.fillStyle = selected ? '#ffeaa7' : '#f5f0e8'
    ctx.fillRect(x, y, size, size * 1.4)
    ctx.strokeStyle = selected ? '#f39c12' : '#999'
    ctx.lineWidth = selected ? 2 : 1
    ctx.strokeRect(x, y, size, size * 1.4)
    if (!flipped) drawTileFace(x + size / 2, y + size * 0.7, tile, size * 0.45)
  }

  function drawTileFace(cx, cy, tile, fontSize) {
    if (!tile) return
    const ctx = ctxRef.value
    const suit = Math.floor(tile / 100)
    const num = tile % 100
    const colors = { 1: '#e74c3c', 2: '#27ae60', 3: '#3498db' }
    ctx.fillStyle = colors[suit] || '#000'
    ctx.font = `bold ${fontSize}px sans-serif`
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    const text = suit === 4 ? ['', '东', '南', '西', '北', '白', '发', '中'][num] : num
    ctx.fillText(String(text), cx, cy)
  }

  function getClickedTileIndex(event, state, myPos, selectedTileIdx = -1) {
    const canvas = canvasRef.value
    if (!canvas || !state || myPos < 0) return -1
    if (state.currentPlayer !== myPos) return -1
    if (state.activeActions && state.activeActions.length) return -1
    if (!state.turnDrawn) return -1

    const rect = canvas.getBoundingClientRect()
    const scaleX = LOGICAL_W / rect.width
    const scaleY = LOGICAL_H / rect.height
    const cx = (event.clientX - rect.left) * scaleX
    const cy = (event.clientY - rect.top) * scaleY

    const hand = state.hands[myPos]
    if (!hand || !hand.length) return -1

    const tileSize = 48
    const spacing = 6
    const y = LOGICAL_H - 110

    let drawnIdx = -1
    if (state.lastDrawnTile && state.lastDrawnTile.player === myPos) {
      for (let k = hand.length - 1; k >= 0; k--) {
        if (hand[k] === state.lastDrawnTile.tile) { drawnIdx = k; break }
      }
    }
    const showCount = drawnIdx >= 0 ? hand.length - 1 : hand.length
    const gapAfter13 = drawnIdx >= 0 ? tileSize + spacing + 18 : 0
    const mainWidth = showCount * (tileSize + spacing) - spacing
    const startX = LOGICAL_W / 2 - (mainWidth + gapAfter13) / 2

    for (let i = 0; i < hand.length; i++) {
      let tx, ty = (selectedTileIdx === i) ? y - 12 : y
      if (i === drawnIdx) {
        tx = startX + showCount * (tileSize + spacing) + 18
      } else {
        const idx = (drawnIdx >= 0 && i > drawnIdx) ? i - 1 : i
        tx = startX + idx * (tileSize + spacing)
        if (drawnIdx >= 0 && i > drawnIdx) tx += gapAfter13
      }
      if (cx >= tx && cx <= tx + tileSize && cy >= ty && cy <= ty + tileSize * 1.4) {
        return i
      }
    }
    return -1
  }

  async function init() {
    await nextTick()
    const canvas = canvasRef.value
    if (!canvas) return false
    ctxRef.value = canvas.getContext('2d')
    setupCanvas()
    return true
  }

  return {
    canvasRef,
    LOGICAL_W,
    LOGICAL_H,
    init,
    setupCanvas,
    drawGame,
    formatTile,
    getClickedTileIndex
  }
}
