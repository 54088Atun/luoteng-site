import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import { useRouter } from 'vue-router'
import { MahjongWSClient, setJWT } from '@/composables/useMahjongWS.js'
import { useApi } from '@/composables/useApi.js'
import { reportError } from '@/utils/errorMonitor.js'

const API_BASE = '/mj'

export const useMahjongStore = defineStore('mahjong', () => {
  const { get, post } = useApi()
  const router = useRouter()

  // ===== WebSocket =====
  const ws = ref(null)
  const connected = ref(false)
  const authed = ref(false)
  const reconnecting = ref(false)
  const wsError = ref(null)

  // ===== 房间 =====
  const roomId = ref('')
  const gameType = ref('guizhou')
  const roomMode = ref('private')
  const roomStatus = ref('')
  const ownerUid = ref(0)
  const myUid = ref(0)
  const players = ref([])

  // ===== 对局状态 =====
  const gameState = ref(null)
  const selectedTileIdx = ref(-1)
  const pendingAction = ref(null)
  const turnDeadline = ref(0)
  const turnTimerId = ref(null)

  // ===== 用户资产 =====
  const beans = ref(null)

  // ===== 邀请通知 =====
  const currentInvite = ref(null)
  const inviteCountdown = ref(0)
  const inviteTimerId = ref(null)

  // ===== 结算 =====
  const showSettlement = ref(false)

  // ===== 计算属性 =====
  const myPos = computed(() => {
    for (let i = 0; i < players.value.length; i++) {
      if (players.value[i].uid === myUid.value) {
        return players.value[i].position !== undefined ? players.value[i].position : i
      }
    }
    return -1
  })

  const isOwner = computed(() => ownerUid.value && myUid.value && ownerUid.value === myUid.value)

  const isMyTurn = computed(() => {
    return gameState.value && gameState.value.currentPlayer === myPos.value
  })

  const canAutoDraw = computed(() => {
    if (!isMyTurn.value) return false
    if (roomStatus.value !== 'playing') return false
    if (!gameState.value || gameState.value.settled) return false
    if (gameState.value.activeActions && gameState.value.activeActions.length) return false
    if (gameState.value.turnDrawn) return false
    return true
  })

  const remainingTiles = computed(() => {
    if (!gameState.value || !gameState.value.deck) return 0
    return Math.max(0, gameState.value.deck.length - (gameState.value.drawIndex || 0))
  })

  const roundNo = computed(() => gameState.value?.roundNo || 1)

  const currentPlayerName = computed(() => getPlayerName(gameState.value?.currentPlayer ?? -1))

  const isSettled = computed(() => {
    return !!gameState.value?.settled || roomStatus.value === 'finished'
  })

  function getPlayerByPosition(pos) {
    if (!players.value || !players.value.length) return null
    for (let i = 0; i < players.value.length; i++) {
      const pPos = players.value[i].position !== undefined ? players.value[i].position : i
      if (pPos === pos) return players.value[i]
    }
    return players.value[pos] || null
  }

  function getPlayerName(pos) {
    const p = getPlayerByPosition(pos)
    if (p?.nickname) return p.nickname
    const windNames = ['东家', '南家', '西家', '北家']
    return windNames[pos] || `玩家${pos + 1}`
  }

  function isPlayerTingReported(pos) {
    return (gameState.value?.tingPlayers || []).includes(pos)
  }

  // ===== HTTP API =====
  /**
   * 确保存在可用的麻将 JWT（基于主站 Session 签发）
   * 主站登录不会自动产生 mj_jwt，进入房间前必须签发一次，
   * 否则 WS 认证 401 会把玩家误判为未登录。
   */
  let jwtPromise = null
  let wsAuthRetried = false
  async function ensureMjJwt(force = false) {
    if (typeof window === 'undefined') return { ok: false }
    try {
      const existing = window.localStorage.getItem('mj_jwt')
      if (!force && existing) return { ok: true, fromCache: true }
    } catch (e) {
      // ignore
    }
    if (jwtPromise) return jwtPromise
    jwtPromise = (async () => {
      try {
        const res = await get(`${API_BASE}/auth_jwt.php`)
        const data = res.data || res
        if (data.ok && data.token) {
          setJWT(data.token)
          wsAuthRetried = false
          return { ok: true, fromCache: false }
        }
        return { ok: false, error: data.error || '获取麻将凭证失败' }
      } catch (e) {
        return { ok: false, error: e?.message || '获取麻将凭证失败' }
      } finally {
        jwtPromise = null
      }
    })()
    return jwtPromise
  }

  async function loadBeans() {
    const res = await get(`${API_BASE}/getBeans.php`)
    beans.value = typeof res.data?.beans === 'number' ? res.data.beans : null
  }

  async function syncRoom(id) {
    const res = await get(`${API_BASE}/syncRoom.php?room_id=${encodeURIComponent(id || roomId.value)}`)
    if (!res.success || !res.data?.ok) {
      const msg = res.data?.error || res.message || '房间不存在'
      reportError('mahjong_sync', { message: msg })
      return { ok: false, error: msg }
    }
    myUid.value = res.data.you?.uid || myUid.value
    ownerUid.value = res.data.room?.owner_uid || ownerUid.value
    players.value = res.data.players || []
    roomStatus.value = res.data.room?.status || ''
    return { ok: true, data: res.data }
  }

  async function joinRoom(id) {
    const formData = new FormData()
    formData.append('room_id', id)
    const res = await post(`${API_BASE}/joinRoom.php`, formData)
    return res.data || res
  }

  async function leaveRoomHttp(id) {
    const formData = new FormData()
    formData.append('room_id', id || roomId.value)
    await post(`${API_BASE}/leaveRoom.php`, formData)
  }

  async function startGameHttp(id) {
    const formData = new FormData()
    formData.append('room_id', id || roomId.value)
    const res = await post(`${API_BASE}/startGame.php`, formData)
    return res.data || res
  }

  async function addBotHttp(pos) {
    const formData = new FormData()
    formData.append('room_id', roomId.value)
    formData.append('position', pos)
    const res = await post(`${API_BASE}/addBot.php`, formData)
    return res.data || res
  }

  async function loadFriends() {
    const res = await get(`${API_BASE}/friends.php`)
    return res.data || res
  }

  async function addFriendHttp(targetUid) {
    const formData = new FormData()
    formData.append('action', 'request')
    formData.append('target_uid', targetUid)
    const res = await post(`${API_BASE}/friends.php`, formData)
    return res.data || res
  }

  async function acceptFriendHttp(requesterUid) {
    const formData = new FormData()
    formData.append('action', 'accept')
    formData.append('requester_uid', requesterUid)
    const res = await post(`${API_BASE}/friends.php`, formData)
    return res.data || res
  }

  async function checkInvites() {
    const res = await get(`${API_BASE}/check_invite.php`)
    return res.data || res
  }

  async function respondInviteHttpRaw(inviteId, response, reason) {
    const formData = new FormData()
    formData.append('action', 'respond')
    formData.append('response', response)
    formData.append('invite_id', inviteId)
    if (reason) formData.append('reason', reason)
    const res = await post(`${API_BASE}/invite.php`, formData)
    return res.data || res
  }

  async function sendInviteHttp(friendId, id) {
    const formData = new FormData()
    formData.append('action', 'send')
    formData.append('invitee_uid', friendId)
    formData.append('room_id', id || roomId.value)
    const res = await post(`${API_BASE}/invite.php`, formData)
    return res.data || res
  }

  async function createRoom(type, roomType, settings) {
    const formData = new FormData()
    formData.append('game_type', type)
    formData.append('room_type', roomType)
    formData.append('settings', JSON.stringify(settings))
    const res = await post(`${API_BASE}/createRoom.php`, formData)
    return res.data || res
  }

  // ===== WebSocket =====
  function connectWS(id, options = {}) {
    if (ws.value) {
      ws.value.close()
      ws.value = null
    }
    roomId.value = id || roomId.value
    wsError.value = null
    reconnecting.value = false

    const client = new MahjongWSClient({
      roomId: roomId.value,
      autoJoin: true,
      autoReconnect: true,
      ...options
    })
    ws.value = client

    client.on('open', () => {
      connected.value = true
      wsError.value = null
    })
    client.on('auth', (msg) => {
      authed.value = true
      myUid.value = msg.uid || myUid.value
    })
    client.on('close', (info) => {
      connected.value = false
      authed.value = false
      reconnecting.value = client.autoReconnect && !client.intentionalClose
      if (info?.code && info.code !== 1000) {
        wsError.value = `连接断开 (${info.code})`
      }
    })
    client.on('error', (err) => {
      wsError.value = err.message || 'WebSocket 错误'
      if (err.code === 401) {
        const currentPath = router.currentRoute.value.fullPath
        // 主站 Session 有效但 mj_jwt 缺失/过期：先补签再重连一次，避免误踢回登录
        if (!wsAuthRetried) {
          wsAuthRetried = true
          ensureMjJwt(true).then((r) => {
            if (r.ok && client === ws.value && !client.intentionalClose) {
              wsError.value = null
              client.reconnectNow()
            } else if (!r.ok) {
              router.push({ path: '/', query: { action: 'login', redirect: currentPath } })
            }
          })
        } else {
          router.push({ path: '/', query: { action: 'login', redirect: currentPath } })
        }
      }
    })
    client.on('state_sync', (msg) => onStateSync(msg))
    client.on('player_offline', (msg) => markPlayerOnline(msg.uid, false))
    client.on('player_online', (msg) => markPlayerOnline(msg.uid, true))
    client.on('invite_notify', (msg) => showInviteNotify(msg))
    client.on('invite_response', (msg) => onInviteResponse(msg))

    return client
  }

  function disconnectWS() {
    if (ws.value) {
      ws.value.close()
      ws.value = null
    }
    connected.value = false
    authed.value = false
    reconnecting.value = false
    wsError.value = null
    stopTurnTimer()
  }

  // ===== 状态同步 =====
  function normalizeClientState(raw) {
    if (!raw || typeof raw !== 'object') return null
    const playerCount = 4
    const state = { ...raw }

    ;['hands', 'melds', 'discards'].forEach((field) => {
      if (!Array.isArray(state[field])) state[field] = []
      for (let i = 0; i < playerCount; i++) {
        if (!Array.isArray(state[field][i])) state[field][i] = []
      }
    })

    state.tingPlayers = Array.isArray(state.tingPlayers) ? state.tingPlayers : []
    state.tingTiles = Array.isArray(state.tingTiles) ? state.tingTiles : []
    state.lockedHands = Array.isArray(state.lockedHands) ? state.lockedHands : []
    state.rushChickens = Array.isArray(state.rushChickens) ? state.rushChickens : [[], [], [], []]
    state.gangChickens = Array.isArray(state.gangChickens) ? state.gangChickens : [[], [], [], []]
    state.firstDiscardTracked = Array.isArray(state.firstDiscardTracked) ? state.firstDiscardTracked : [false, false, false, false]
    state.invalidGangs = Array.isArray(state.invalidGangs) ? state.invalidGangs : []

    state.currentPlayer = typeof state.currentPlayer === 'number' ? state.currentPlayer : 0
    state.dealerIndex = typeof state.dealerIndex === 'number' ? state.dealerIndex : 0
    state.drawIndex = typeof state.drawIndex === 'number' ? state.drawIndex : 0
    state.turnCount = typeof state.turnCount === 'number' ? state.turnCount : 0
    state.roundNo = typeof state.roundNo === 'number' ? state.roundNo : 1

    if (!state.lastDiscard || typeof state.lastDiscard !== 'object') state.lastDiscard = null
    if (!state.lastDrawnTile || typeof state.lastDrawnTile !== 'object') state.lastDrawnTile = null
    if (!state.lastGang || typeof state.lastGang !== 'object') state.lastGang = null
    if (!state.canSelfDrawHu || typeof state.canSelfDrawHu !== 'object') state.canSelfDrawHu = null
    if (!state.mustDiscardTile || typeof state.mustDiscardTile !== 'object') state.mustDiscardTile = null
    if (!state.activeActions || !Array.isArray(state.activeActions)) state.activeActions = null

    return state
  }

  function onStateSync(msg) {
    if (msg.state) gameState.value = normalizeClientState(msg.state)
    if (msg.players) players.value = msg.players
    if (msg.owner_uid) ownerUid.value = msg.owner_uid
    if (msg.status) roomStatus.value = msg.status
    if (msg.room_type) roomMode.value = msg.room_type

    pendingAction.value = null
    selectedTileIdx.value = -1

    if (myPos.value === -1 && myUid.value) {
      console.warn('[Mahjong] 当前用户不在玩家列表中')
    }

    if (isSettled.value) {
      stopTurnTimer()
      showSettlement.value = true
      return
    }
    showSettlement.value = false

    handleAutoActions()
    startTurnTimer()
  }

  function markPlayerOnline(uid, online) {
    if (!players.value || !players.value.length) return
    let changed = false
    for (let i = 0; i < players.value.length; i++) {
      if (players.value[i].uid === uid) {
        players.value[i].is_online = online
        changed = true
        break
      }
    }
    if (changed) players.value = [...players.value]
  }

  // ===== 回合倒计时 =====
  function startTurnTimer() {
    stopTurnTimer()
    turnDeadline.value = Date.now() + 20000
    turnTimerId.value = window.setInterval(updateTimer, 200)
  }

  function stopTurnTimer() {
    if (turnTimerId.value) {
      window.clearInterval(turnTimerId.value)
      turnTimerId.value = null
    }
  }

  function updateTimer() {
    const cp = gameState.value?.currentPlayer
    const isMyTurnNow = cp === myPos.value && gameState.value?.turnDrawn && !isSettled.value && roomStatus.value === 'playing'
    const ms = Math.max(0, turnDeadline.value - Date.now())

    if (ms <= 0) {
      stopTurnTimer()
      if (isMyTurnNow && !pendingAction.value) {
        autoDiscard()
      }
    }
  }

  function autoDiscard() {
    const hand = gameState.value?.hands?.[myPos.value]
    if (!hand || !hand.length) return
    const idx = selectedTileIdx.value >= 0 ? selectedTileIdx.value : hand.length - 1
    pendingAction.value = 'discard'
    ws.value?.discard(hand[idx])
    selectedTileIdx.value = -1
  }

  // ===== 自动操作与按钮显示 =====
  function findBuGangTile() {
    if (!gameState.value) return null
    const hand = gameState.value.hands?.[myPos.value] || []
    const melds = gameState.value.melds?.[myPos.value] || []
    const handCount = {}
    hand.forEach((t) => { handCount[t] = (handCount[t] || 0) + 1 })
    for (const m of melds) {
      if (m.type === 'pong' && m.tiles?.length === 3 && handCount[m.tiles[0]]) {
        return m.tiles[0]
      }
    }
    return null
  }

  const activeAction = computed(() => {
    const actions = gameState.value?.activeActions
    if (!actions?.length) return null
    return actions.find((a) => a.player === myPos.value) || null
  })

  const canTing = computed(() => {
    const isMyTurnNow = gameState.value?.currentPlayer === myPos.value && gameState.value?.turnDrawn
    const myTingTiles = gameState.value?.tingTiles?.[myPos.value] || []
    return isMyTurnNow && myTingTiles.length > 0 && !isPlayerTingReported(myPos.value)
  })

  const buGangTile = computed(() => {
    const isMyTurnNow = gameState.value?.currentPlayer === myPos.value && gameState.value?.turnDrawn
    return isMyTurnNow ? findBuGangTile() : null
  })

  const actionButtons = computed(() => {
    const buttons = []
    if (!gameState.value || isSettled.value) return buttons

    // 自摸胡
    if (gameState.value.canSelfDrawHu?.player === myPos.value) {
      buttons.push({ type: 'hu', label: '胡', class: 'btn-hu' })
      return buttons
    }

    // 可响应动作（碰/杠/胡）
    if (activeAction.value) {
      const a = activeAction.value
      if (a.type === 'hu') buttons.push({ type: 'hu', label: '胡', class: 'btn-hu' })
      if (a.type === 'pong') buttons.push({ type: 'peng', label: '碰', class: 'btn-peng' })
      if (a.type === 'gang') buttons.push({ type: 'gang', label: '杠', class: 'btn-gang' })
      buttons.push({ type: 'pass', label: '过', class: 'btn-pass' })
      return buttons
    }

    // 回合内：补杠 / 报听
    if (buGangTile.value !== null) {
      buttons.push({ type: 'bugang', label: '补杠', class: 'btn-gang', tile: buGangTile.value })
    }
    if (canTing.value) {
      buttons.push({ type: 'ting', label: '报听', class: 'btn-peng' })
    }
    if (buttons.length) {
      buttons.push({ type: 'pass', label: '过', class: 'btn-pass' })
    }
    return buttons
  })

  function handleAutoActions() {
    if (!gameState.value || isSettled.value) return

    // 报听后必须自动打出摸到的非胡牌
    const mustDiscard = gameState.value.mustDiscardTile
    if (mustDiscard?.player === myPos.value && gameState.value.currentPlayer === myPos.value && !pendingAction.value) {
      pendingAction.value = 'discard'
      ws.value?.discard(mustDiscard.tile)
      return
    }

    // 自动摸牌
    if (canAutoDraw.value && !pendingAction.value) {
      pendingAction.value = 'draw'
      ws.value?.draw()
    }
  }

  function doAction(action, tile = 0) {
    if (!ws.value) return
    let finalAction = action
    let finalTile = tile

    if (action === 'hu' && gameState.value?.canSelfDrawHu?.player === myPos.value) {
      finalTile = gameState.value.canSelfDrawHu.tile
    } else if (gameState.value?.lastDiscard && ['peng', 'gang', 'hu'].includes(action)) {
      finalTile = gameState.value.lastDiscard.tile
    }

    if (action === 'gang' && gameState.value?.currentPlayer === myPos.value && gameState.value?.turnDrawn) {
      const bugang = findBuGangTile()
      if (bugang !== null) {
        finalAction = 'bugang'
        finalTile = bugang
      }
    }

    pendingAction.value = finalAction
    ws.value.sendAction(finalAction, finalTile)
  }

  // ===== 邀请 =====
  function showInviteNotify(invite) {
    if (currentInvite.value) return
    currentInvite.value = invite
    inviteCountdown.value = invite.remaining_seconds || 60
    startInviteCountdown()
  }

  function startInviteCountdown() {
    stopInviteCountdown()
    inviteTimerId.value = window.setInterval(() => {
      inviteCountdown.value--
      if (inviteCountdown.value <= 0) {
        closeInviteNotify()
      }
    }, 1000)
  }

  function stopInviteCountdown() {
    if (inviteTimerId.value) {
      window.clearInterval(inviteTimerId.value)
      inviteTimerId.value = null
    }
  }

  function closeInviteNotify() {
    stopInviteCountdown()
    currentInvite.value = null
    inviteCountdown.value = 0
  }

  async function respondInvite(response, reason) {
    if (!currentInvite.value) return
    const inviteRoomId = currentInvite.value.room_id || currentInvite.value.roomId
    const inviteId = currentInvite.value.id || currentInvite.value.invite_id

    if (ws.value?.connected && ws.value?.authed) {
      const ackTimer = window.setTimeout(() => {
        respondInviteHttp(inviteId, response, reason, inviteRoomId)
      }, 5000)
      const onAck = (msg) => {
        if (msg.type !== 'respond_invite' || msg.invite_id !== inviteId) return
        ws.value.off('respond_invite', onAck)
        window.clearTimeout(ackTimer)
        if (!msg.ok) {
          wsError.value = msg.error || '操作失败'
          closeInviteNotify()
          return
        }
        if (response === 'accept') {
          acceptAndRedirect(inviteRoomId)
        } else {
          closeInviteNotify()
        }
      }
      ws.value.on('respond_invite', onAck)
      ws.value.respondInvite(inviteId, response, reason)
      return
    }

    await respondInviteHttp(inviteId, response, reason, inviteRoomId)
  }

  async function respondInviteHttp(inviteId, response, reason, inviteRoomId) {
    const data = await respondInviteHttpRaw(inviteId, response, reason)
    if (data.ok && response === 'accept') {
      await acceptAndRedirect(inviteRoomId)
    } else if (data.ok && response === 'reject') {
      closeInviteNotify()
    } else {
      wsError.value = data.error || '操作失败'
      closeInviteNotify()
    }
  }

  async function acceptAndRedirect(inviteRoomId) {
    if (roomId.value) {
      await leaveRoomHttp(roomId.value)
    }
    const res = await joinRoom(inviteRoomId)
    closeInviteNotify()
    if (res.ok) {
      router.push(`/games/mahjong/room/${inviteRoomId}?type=guizhou`)
    } else {
      wsError.value = `加入房间失败: ${res.error || '未知错误'}`
    }
  }

  function onInviteResponse(msg) {
    if (msg.response === 'rejected') {
      const reason = msg.reject_reason || '未说明理由'
      wsError.value = `"${msg.invitee_nickname}" 拒绝了你的邀请：${reason}`
    } else if (msg.response === 'accepted') {
      wsError.value = `"${msg.invitee_nickname}" 已接受你的邀请`
    }
  }

  async function loadPendingInvites() {
    if (currentInvite.value) return
    const data = await checkInvites()
    if (data.ok && data.invites?.length) {
      showInviteNotify(data.invites[0])
    }
  }

  // ===== 工具 =====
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

  function resetRoom() {
    disconnectWS()
    roomId.value = ''
    gameType.value = 'guizhou'
    roomMode.value = 'private'
    roomStatus.value = ''
    ownerUid.value = 0
    myUid.value = 0
    players.value = []
    gameState.value = null
    selectedTileIdx.value = -1
    pendingAction.value = null
    showSettlement.value = false
    closeInviteNotify()
  }

  return {
    // state
    ws,
    connected,
    authed,
    reconnecting,
    wsError,
    roomId,
    gameType,
    roomMode,
    roomStatus,
    ownerUid,
    myUid,
    players,
    gameState,
    selectedTileIdx,
    pendingAction,
    turnDeadline,
    turnTimerId,
    beans,
    currentInvite,
    inviteCountdown,
    showSettlement,

    // getters
    myPos,
    isOwner,
    isMyTurn,
    canAutoDraw,
    remainingTiles,
    roundNo,
    currentPlayerName,
    isSettled,
    activeAction,
    canTing,
    buGangTile,
    actionButtons,

    // methods
    API_BASE,
    get,
    post,
    ensureMjJwt,
    getPlayerByPosition,
    getPlayerName,
    isPlayerTingReported,
    loadBeans,
    syncRoom,
    joinRoom,
    leaveRoomHttp,
    startGameHttp,
    addBotHttp,
    loadFriends,
    addFriendHttp,
    acceptFriendHttp,
    checkInvites,
    sendInviteHttp,
    createRoom,
    connectWS,
    disconnectWS,
    onStateSync,
    markPlayerOnline,
    startTurnTimer,
    stopTurnTimer,
    updateTimer,
    autoDiscard,
    findBuGangTile,
    handleAutoActions,
    doAction,
    showInviteNotify,
    startInviteCountdown,
    stopInviteCountdown,
    closeInviteNotify,
    respondInvite,
    respondInviteHttp,
    respondInviteHttpRaw,
    acceptAndRedirect,
    onInviteResponse,
    loadPendingInvites,
    formatTile,
    resetRoom
  }
})
