import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import { useRouter } from 'vue-router'
import { MahjongWSClient, setJWT } from '@/composables/useMahjongWS'
import { useApi } from '@/composables/useApi'
import { reportError } from '@/utils/errorMonitor'

const API_BASE = '/mj'

/* ------------------------------------------------------------------ */
/* 类型（P1-13 已 TS 化）                                              */
/* ------------------------------------------------------------------ */

/** 玩家：后端 syncRoom / state_sync 下发；此处只约束本 store 直接读写的字段，其余用索引签名放行 */
export interface MahjongPlayer {
  uid: number
  position?: number
  nickname?: string
  is_online?: boolean
  [k: string]: unknown
}

/** 副露（碰/杠/吃） */
export interface MahjongMeld {
  type?: string
  tiles?: number[]
  [k: string]: unknown
}

/**
 * 对局状态。
 * 说明（诚实的取舍）：后端 state 形状较大且会随玩法演进，前端只约束自己真正读写的字段，
 * 其余以索引签名放行；`normalizeClientState()` 内部按 `Record<string, unknown>` 做归一后
 * 在出口断言为本类型，避免为每个新增字段改类型。
 */
export interface MahjongGameState {
  hands?: number[][]
  melds?: MahjongMeld[][]
  discards?: number[][]
  tingPlayers?: number[]
  tingTiles?: number[][]
  lockedHands?: unknown[]
  rushChickens?: unknown[][]
  gangChickens?: unknown[][]
  firstDiscardTracked?: boolean[]
  invalidGangs?: unknown[]
  currentPlayer?: number
  dealerIndex?: number
  drawIndex?: number
  turnCount?: number
  roundNo?: number
  deck?: number[]
  settled?: boolean
  turnDrawn?: boolean
  lastDiscard?: { tile?: number; player?: number } | null
  lastDrawnTile?: Record<string, unknown> | null
  lastGang?: Record<string, unknown> | null
  canSelfDrawHu?: { player?: number; tile?: number } | null
  mustDiscardTile?: { player?: number; tile?: number } | null
  activeActions?: MahjongActiveAction[] | null
  [k: string]: unknown
}

/** 可响应的动作（碰/杠/胡） */
export interface MahjongActiveAction {
  type?: string
  player?: number
  tile?: number
  [k: string]: unknown
}

/** 界面动作按钮 */
export interface MahjongActionButton {
  type: string
  label: string
  class: string
  tile?: number
}

/** 邀请通知 */
export interface MahjongInvite {
  id?: number | string
  invite_id?: number | string
  room_id?: string
  roomId?: string
  remaining_seconds?: number
  [k: string]: unknown
}

/** 麻将 JWT 签发结果 */
export interface MjJwtResult {
  ok: boolean
  fromCache?: boolean
  error?: string
}

type MjTimerId = number | null

export const useMahjongStore = defineStore('mahjong', () => {
  const { get, post } = useApi()
  const router = useRouter()

  // ---- WebSocket ----
  const ws = ref<InstanceType<typeof MahjongWSClient> | null>(null)
  const connected = ref(false)
  const authed = ref(false)
  const reconnecting = ref(false)
  const wsError = ref<string | null>(null)

  // ---- 房间 ----
  const roomId = ref('')
  const gameType = ref('guizhou')
  const roomMode = ref('private')
  const roomStatus = ref('')
  const ownerUid = ref(0)
  const myUid = ref(0)
  const players = ref<MahjongPlayer[]>([])

  // ---- 对局状态 ----
  const gameState = ref<MahjongGameState | null>(null)
  const selectedTileIdx = ref(-1)
  const pendingAction = ref<string | null>(null)
  const turnDeadline = ref(0)
  const turnTimerId = ref<MjTimerId>(null)

  // ---- 用户资产 ----
  const beans = ref<number | null>(null)

  // ---- 邀请通知 ----
  const currentInvite = ref<MahjongInvite | null>(null)
  const inviteCountdown = ref(0)
  const inviteTimerId = ref<MjTimerId>(null)

  // ---- 结算 ----
  const showSettlement = ref(false)

  // ---- 计算属性 ----
  const myPos = computed(() => {
    for (let i = 0; i < players.value.length; i++) {
      // 取局部常量：这样才能让 `position !== undefined` 的收窄生效（否则计算属性会退化成 number | undefined）
      const p = players.value[i]
      if (p.uid === myUid.value) {
        return p.position !== undefined ? p.position : i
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

  function getPlayerByPosition(pos?: number): MahjongPlayer | null {
    if (pos === undefined || pos === null) return null
    if (!players.value || !players.value.length) return null
    for (let i = 0; i < players.value.length; i++) {
      const pPos = players.value[i].position !== undefined ? players.value[i].position : i
      if (pPos === pos) return players.value[i]
    }
    return players.value[pos] || null
  }

  function getPlayerName(pos?: number): string {
    const p = getPlayerByPosition(pos)
    if (p?.nickname) return p.nickname
    const windNames = ['东家', '南家', '西家', '北家']
    if (pos === undefined || pos === null) return '未知玩家'
    return windNames[pos] || `玩家${pos + 1}`
  }

  function isPlayerTingReported(pos: number): boolean {
    return (gameState.value?.tingPlayers || []).includes(pos)
  }

  // ---- HTTP API ----
  /**
   * 确保存在可用的麻将 JWT（基于主站 Session 签发）
   * 主站登录不会自动产生 mj_jwt，进入房间前必须签发一次，
   * 否则 WS 认证 401 会把玩家误判为未登录。
   */
  let jwtPromise: Promise<MjJwtResult> | null = null
  let wsAuthRetried = false
  async function ensureMjJwt(force: boolean = false): Promise<MjJwtResult> {
    if (typeof window === 'undefined') return { ok: false }
    try {
      const existing = window.localStorage.getItem('mj_jwt')
      if (!force && existing) return { ok: true, fromCache: true }
    } catch {
      // ignore（localStorage 不可用时按未缓存处理，不影响后续签发）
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
        return { ok: false, error: (e as Error)?.message || '获取麻将凭证失败' }
      } finally {
        jwtPromise = null
      }
    })()
    return jwtPromise
  }

  async function loadBeans(): Promise<void> {
    const res = await get(`${API_BASE}/getBeans.php`)
    beans.value = typeof res.data?.beans === 'number' ? res.data.beans : null
  }

  async function syncRoom(id?: string) {
    const res = await get(`${API_BASE}/syncRoom.php?room_id=${encodeURIComponent(id || roomId.value)}`)
    if (!res.success || !res.data?.ok) {
      const msg = res.data?.error || res.message || '房间不存在'
      reportError('mahjong_sync', { message: msg })
      return { ok: false, error: msg }
    }
    myUid.value = res.data.you?.uid || myUid.value
    ownerUid.value = res.data.room?.owner_uid || ownerUid.value
    players.value = (res.data.players || []) as MahjongPlayer[]
    roomStatus.value = res.data.room?.status || ''
    return { ok: true, data: res.data }
  }

  async function joinRoom(id: string) {
    const formData = new FormData()
    formData.append('room_id', id)
    const res = await post(`${API_BASE}/joinRoom.php`, formData)
    return res.data || res
  }

  async function leaveRoomHttp(id?: string): Promise<void> {
    const formData = new FormData()
    formData.append('room_id', id || roomId.value)
    await post(`${API_BASE}/leaveRoom.php`, formData)
  }

  async function startGameHttp(id?: string) {
    const formData = new FormData()
    formData.append('room_id', id || roomId.value)
    const res = await post(`${API_BASE}/startGame.php`, formData)
    return res.data || res
  }

  async function addBotHttp(pos: number) {
    const formData = new FormData()
    formData.append('room_id', roomId.value)
    formData.append('position', String(pos))
    const res = await post(`${API_BASE}/addBot.php`, formData)
    return res.data || res
  }

  async function loadFriends() {
    const res = await get(`${API_BASE}/friends.php`)
    return res.data || res
  }

  async function addFriendHttp(targetUid: number) {
    const formData = new FormData()
    formData.append('action', 'request')
    formData.append('target_uid', String(targetUid))
    const res = await post(`${API_BASE}/friends.php`, formData)
    return res.data || res
  }

  async function acceptFriendHttp(requesterUid: number) {
    const formData = new FormData()
    formData.append('action', 'accept')
    formData.append('requester_uid', String(requesterUid))
    const res = await post(`${API_BASE}/friends.php`, formData)
    return res.data || res
  }

  async function checkInvites() {
    const res = await get(`${API_BASE}/check_invite.php`)
    return res.data || res
  }

  async function respondInviteHttpRaw(inviteId: number | string | undefined, response: string, reason?: string) {
    const formData = new FormData()
    formData.append('action', 'respond')
    formData.append('response', response)
    formData.append('invite_id', String(inviteId))
    if (reason) formData.append('reason', reason)
    const res = await post(`${API_BASE}/invite.php`, formData)
    return res.data || res
  }

  async function sendInviteHttp(friendId: number, id?: string) {
    const formData = new FormData()
    formData.append('action', 'send')
    formData.append('invitee_uid', String(friendId))
    formData.append('room_id', id || roomId.value)
    const res = await post(`${API_BASE}/invite.php`, formData)
    return res.data || res
  }

  async function createRoom(type: string, roomType: string, settings: unknown) {
    const formData = new FormData()
    formData.append('game_type', type)
    formData.append('room_type', roomType)
    formData.append('settings', JSON.stringify(settings))
    const res = await post(`${API_BASE}/createRoom.php`, formData)
    return res.data || res
  }

  // ---- WebSocket ----
  function connectWS(id?: string, options: Record<string, unknown> = {}) {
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
    client.on('auth', (msg: Record<string, unknown>) => {
      authed.value = true
      myUid.value = Number(msg.uid) || myUid.value
    })
    client.on('close', (info: { code?: number } | undefined) => {
      connected.value = false
      authed.value = false
      reconnecting.value = client.autoReconnect && !client.intentionalClose
      if (info?.code && info.code !== 1000) {
        wsError.value = `连接断开 (${info.code})`
      }
    })
    client.on('error', (err: { message?: string; code?: number }) => {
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
    client.on('state_sync', (msg: Record<string, unknown>) => onStateSync(msg))
    client.on('player_offline', (msg: { uid?: unknown }) => markPlayerOnline(Number(msg.uid), false))
    client.on('player_online', (msg: { uid?: unknown }) => markPlayerOnline(Number(msg.uid), true))
    client.on('invite_notify', (msg: Record<string, unknown>) => showInviteNotify(msg as MahjongInvite))
    client.on('invite_response', (msg: Record<string, unknown>) => onInviteResponse(msg))
    // join_room 自动重发一次仍失败：记录原因（房间页据此弹 toast）。
    // 此前该失败是静默的，表现为"人在房间页，但出牌/碰杠/添加人机全报『未在任何房间』"
    client.on('join_failed', (msg: { message?: string }) => {
      wsError.value = msg?.message ? `加入房间失败：${msg.message}` : '加入房间失败，请刷新页面重试'
    })

    return client
  }

  function disconnectWS(): void {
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

  // ---- 状态同步 ----
  /**
   * 归一化后端下发的对局状态。
   * 实现口径：内部按 `Record<string, unknown>` 逐字段兜底（与原 JS 行为一致），
   * 出口再断言为 `MahjongGameState`：这样既能给出调用侧类型，又不必为后端每个新字段改类型。
   */
  function normalizeClientState(raw: unknown): MahjongGameState | null {
    if (!raw || typeof raw !== 'object') return null
    const playerCount = 4
    const state = { ...(raw as Record<string, unknown>) }

    const gridFields = ['hands', 'melds', 'discards'] as const
    gridFields.forEach((field) => {
      if (!Array.isArray(state[field])) state[field] = []
      const grid = state[field] as unknown[][]
      for (let i = 0; i < playerCount; i++) {
        if (!Array.isArray(grid[i])) grid[i] = []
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

    return state as MahjongGameState
  }

  function onStateSync(msg: Record<string, unknown>): void {
    if (msg.state) gameState.value = normalizeClientState(msg.state)
    if (msg.players) players.value = msg.players as MahjongPlayer[]
    if (msg.owner_uid) ownerUid.value = Number(msg.owner_uid)
    if (msg.status) roomStatus.value = String(msg.status)
    if (msg.room_type) roomMode.value = String(msg.room_type)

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

  function markPlayerOnline(uid: number, online: boolean): void {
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

  // ---- 回合倒计时 ----
  function startTurnTimer(): void {
    stopTurnTimer()
    turnDeadline.value = Date.now() + 20000
    turnTimerId.value = window.setInterval(updateTimer, 200)
  }

  function stopTurnTimer(): void {
    if (turnTimerId.value) {
      window.clearInterval(turnTimerId.value)
      turnTimerId.value = null
    }
  }

  function updateTimer(): void {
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

  function autoDiscard(): void {
    const hand = gameState.value?.hands?.[myPos.value]
    if (!hand || !hand.length) return
    const idx = selectedTileIdx.value >= 0 ? selectedTileIdx.value : hand.length - 1
    pendingAction.value = 'discard'
    ws.value?.discard(hand[idx])
    selectedTileIdx.value = -1
  }

  // ---- 自动操作与按钮显示 ----
  function findBuGangTile(): number | null {
    if (!gameState.value) return null
    const hand = gameState.value.hands?.[myPos.value] || []
    const melds = gameState.value.melds?.[myPos.value] || []
    const handCount: Record<number, number> = {}
    hand.forEach((t: number) => {
      handCount[t] = (handCount[t] || 0) + 1
    })
    for (const m of melds) {
      if (m.type === 'pong' && m.tiles?.length === 3 && handCount[m.tiles[0]]) {
        return m.tiles[0]
      }
    }
    return null
  }

  const activeAction = computed<MahjongActiveAction | null>(() => {
    const actions = gameState.value?.activeActions
    if (!actions?.length) return null
    return (actions.find((a) => a.player === myPos.value) as MahjongActiveAction | undefined) || null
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

  const actionButtons = computed<MahjongActionButton[]>(() => {
    const buttons: MahjongActionButton[] = []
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

  function handleAutoActions(): void {
    if (!gameState.value || isSettled.value) return

    // 报听后必须自动打出摸到的非胡牌
    const mustDiscard = gameState.value.mustDiscardTile
    if (
      mustDiscard &&
      mustDiscard.player === myPos.value &&
      gameState.value.currentPlayer === myPos.value &&
      !pendingAction.value
    ) {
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

  function doAction(action: string, tile: number = 0): void {
    if (!ws.value) return
    let finalAction = action
    let finalTile = tile

    const selfHu = gameState.value?.canSelfDrawHu
    if (action === 'hu' && selfHu?.player === myPos.value) {
      finalTile = selfHu.tile as number
    } else if (gameState.value?.lastDiscard && ['peng', 'gang', 'hu'].includes(action)) {
      finalTile = gameState.value.lastDiscard.tile as number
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

  // ---- 邀请 ----
  function showInviteNotify(invite: MahjongInvite): void {
    if (currentInvite.value) return
    currentInvite.value = invite
    inviteCountdown.value = invite.remaining_seconds || 60
    startInviteCountdown()
  }

  function startInviteCountdown(): void {
    stopInviteCountdown()
    inviteTimerId.value = window.setInterval(() => {
      inviteCountdown.value--
      if (inviteCountdown.value <= 0) {
        closeInviteNotify()
      }
    }, 1000)
  }

  function stopInviteCountdown(): void {
    if (inviteTimerId.value) {
      window.clearInterval(inviteTimerId.value)
      inviteTimerId.value = null
    }
  }

  function closeInviteNotify(): void {
    stopInviteCountdown()
    currentInvite.value = null
    inviteCountdown.value = 0
  }

  async function respondInvite(response: string, reason?: string): Promise<void> {
    if (!currentInvite.value) return
    const inviteRoomId = currentInvite.value.room_id || currentInvite.value.roomId
    const inviteId = currentInvite.value.id || currentInvite.value.invite_id

    if (ws.value?.connected && ws.value?.authed) {
      const ackTimer = window.setTimeout(() => {
        respondInviteHttp(inviteId, response, reason, inviteRoomId)
      }, 5000)
      const onAck = (msg: Record<string, unknown>) => {
        if (msg.type !== 'respond_invite' || msg.invite_id !== inviteId) return
        ws.value?.off('respond_invite', onAck)
        window.clearTimeout(ackTimer)
        if (!msg.ok) {
          wsError.value = String(msg.error || '操作失败')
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

  async function respondInviteHttp(
    inviteId: number | string | undefined,
    response: string,
    reason?: string,
    inviteRoomId?: string
  ): Promise<void> {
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

  async function acceptAndRedirect(inviteRoomId?: string): Promise<void> {
    if (roomId.value) {
      await leaveRoomHttp(roomId.value)
    }
    const res = await joinRoom(String(inviteRoomId || ''))
    closeInviteNotify()
    if (res.ok) {
      router.push(`/games/mahjong/room/${inviteRoomId}?type=guizhou`)
    } else {
      wsError.value = `加入房间失败: ${res.error || '未知错误'}`
    }
  }

  function onInviteResponse(msg: Record<string, unknown>): void {
    if (msg.response === 'rejected') {
      const reason = msg.reject_reason || '未说明理由'
      wsError.value = `"${msg.invitee_nickname}" 拒绝了你的邀请：${reason}`
    } else if (msg.response === 'accepted') {
      wsError.value = `"${msg.invitee_nickname}" 已接受你的邀请`
    }
  }

  async function loadPendingInvites(): Promise<void> {
    if (currentInvite.value) return
    const data = await checkInvites()
    if (data.ok && data.invites?.length) {
      showInviteNotify(data.invites[0] as MahjongInvite)
    }
  }

  // ---- 工具 ----
  function formatTile(tile?: unknown): string | number {
    if (!tile) return '--'
    const n = Number(tile)
    const suit = Math.floor(n / 100)
    const num = n % 100
    const suits: Record<number, string> = { 1: '条', 2: '筒', 3: '万', 4: '字' }
    const texts: Record<number, string> = { 1: '一', 2: '二', 3: '三', 4: '四', 5: '五', 6: '六', 7: '七', 8: '八', 9: '九' }
    const zi: Record<number, string> = { 1: '东', 2: '南', 3: '西', 4: '北', 5: '白', 6: '发', 7: '中' }
    if (suit === 4) return zi[num] || num
    return (texts[num] || num) + suits[suit]
  }

  function resetRoom(): void {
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
