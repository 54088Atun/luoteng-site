import { ref, computed, type Ref } from 'vue'
import { reportError } from '@/utils/errorMonitor'

// WS 地址：优先显式环境变量，否则按当前站点域名自动派生。
//
// 生产域名（luoteng.top / www.luoteng.top）已接入阿里云 ESA 边缘加速，而 ESA 免费版
// 不支持 WebSocket。因此生产必须走旁路子域 ws.luoteng.top：该子域以 A 记录
// 直连源站（不经 ESA），与主站同一台服务器、同一个 Workerman(8282) 与数据库。
//
// 其余来源（测试站 test.luoteng.top、本机 dev、预发节点 IP + 本地 Host）仍按
// location.host 自适应，保证 WS 与 HTTP API 落在同一服务器/数据库，
// 避免「房间不存在 / 开局不了」。
//
// 注意：不要改用 VITE_WS_URL 硬写死。同一份 dist 产物同时服务 luoteng.top 与
// test.luoteng.top，硬写会把测试站也指向生产旁路。
const WS_BYPASS_DOMAINS = ['luoteng.top', 'www.luoteng.top']
const WS_BYPASS_URL = 'wss://ws.luoteng.top/ws'

function defaultWsUrl(): string {
  if (typeof window === 'undefined') return 'wss://luoteng.top/ws'
  const proto = window.location.protocol === 'https:' ? 'wss:' : 'ws:'
  if (WS_BYPASS_DOMAINS.includes(window.location.hostname)) return WS_BYPASS_URL
  return `${proto}//${window.location.host}/ws`
}
const WS_URL: string = import.meta.env.VITE_WS_URL || defaultWsUrl()

function getJWT(): string {
  try {
    return localStorage.getItem('mj_jwt') || ''
  } catch {
    return ''
  }
}

export function setJWT(token?: string | null): void {
  try {
    if (token) localStorage.setItem('mj_jwt', token)
  } catch {
    // no-op
  }
}

/** join_room 失败后的最大自动重发次数（重发一次即可覆盖瞬时故障，避免无限重试） */
const MAX_JOIN_RETRY = 1
/** 重发 join_room 前的等待（毫秒），给服务端一点缓冲 */
const JOIN_RETRY_DELAY = 800

export interface MahjongWSClientOptions {
  url?: string
  token?: string
  roomId?: string
  autoJoin?: boolean
  autoReconnect?: boolean
}

/** WS 下行消息：字段随 type 变化，保持宽松以免拖累调用方 */
type WSMessage = Record<string, any>
type WSListener = (data: any) => void

/**
 * 麻将 WebSocket 客户端封装
 * 职责：自动连接、JWT 认证、心跳保活、断线重连、消息队列、事件订阅。
 */
export class MahjongWSClient {
  url: string
  token: string
  roomId: string
  autoJoin: boolean
  autoReconnect: boolean

  ws: WebSocket | null
  connected: boolean
  authed: boolean
  intentionalClose: boolean
  uid: string | number | null

  state: any
  players: any[]
  status: string

  _listeners: Record<string, WSListener[]>
  _queue: WSMessage[]
  _reconnectTimer: ReturnType<typeof setTimeout> | null
  _reconnectAttempts: number
  _heartbeatTimer: ReturnType<typeof setInterval> | null
  _pongTimer: ReturnType<typeof setTimeout> | null

  /** 已确认入房的房间号：收到与 roomId 一致的 state_sync 才置为 roomId */
  joinedRoomId: string | null
  /** join_room 连续失败次数（入房成功即清零） */
  _joinRetries: number
  _joinRetryTimer: ReturnType<typeof setTimeout> | null

  constructor(options: MahjongWSClientOptions = {}) {
    this.url = options.url || WS_URL
    this.token = options.token || getJWT()
    this.roomId = options.roomId || ''
    this.autoJoin = options.autoJoin !== false
    this.autoReconnect = options.autoReconnect !== false

    this.ws = null
    this.connected = false
    this.authed = false
    this.intentionalClose = false
    this.uid = null

    this.state = null
    this.players = []
    this.status = ''

    this._listeners = {}
    this._queue = []
    this._reconnectTimer = null
    this._reconnectAttempts = 0
    this._heartbeatTimer = null
    this._pongTimer = null

    this.joinedRoomId = null
    this._joinRetries = 0
    this._joinRetryTimer = null

    this.connect()
  }

  on(type: string, fn: WSListener): this {
    if (!this._listeners[type]) this._listeners[type] = []
    this._listeners[type].push(fn)
    return this
  }

  off(type: string, fn?: WSListener): this {
    if (!this._listeners[type]) return this
    if (!fn) {
      this._listeners[type] = []
      return this
    }
    this._listeners[type] = this._listeners[type].filter((cb) => cb !== fn)
    return this
  }

  _emit(type: string, data: any): void {
    const list = this._listeners[type]
    if (!list || !list.length) return
    list.forEach((fn) => {
      try {
        fn(data)
      } catch (e) {
        console.error('[WS] listener error', e)
      }
    })
  }

  connect(): void {
    if (this.ws) {
      try {
        this.ws.close()
      } catch {
        // no-op
      }
      this.ws = null
    }
    this.intentionalClose = false
    try {
      this.ws = new WebSocket(this.url)
    } catch (e) {
      const detail = e instanceof Error ? e.message : String(e)
      this._emit('error', { code: 0, message: '创建 WebSocket 失败', detail })
      this._scheduleReconnect()
      return
    }

    this.ws.onopen = () => this._onOpen()
    this.ws.onmessage = (ev) => this._onMessage(ev)
    this.ws.onclose = (ev) => this._onClose(ev)
    this.ws.onerror = () => this._onError()
  }

  _onOpen(): void {
    this.connected = true
    this._reconnectAttempts = 0
    // 新连接尚未入房，重置入房状态与重试计数，等待 auth 后重新 join
    this.joinedRoomId = null
    this._joinRetries = 0
    this._clearJoinRetry()
    this._startHeartbeat()
    this._emit('open', {})

    const token = this.token || getJWT()
    if (token) {
      this.auth(token)
    } else if (this.roomId && this.autoJoin) {
      this.joinRoom(this.roomId)
    }
  }

  _onMessage(ev: MessageEvent): void {
    let msg: WSMessage
    try {
      msg = JSON.parse(ev.data)
    } catch {
      console.error('[WS] 非法 JSON 消息', ev.data)
      return
    }

    this._resetPongTimeout()

    switch (msg.type) {
      case 'auth':
        if (msg.ok) {
          this.authed = true
          this.uid = msg.uid || null
          this._flushQueue()
          this._emit('auth', msg)
          if (this.roomId && this.autoJoin) this.joinRoom(this.roomId)
        } else {
          this._emit('error', { code: 401, message: msg.error || '认证失败' })
          this.close(false)
        }
        break
      case 'state_sync':
        this.state = msg.state || null
        this.players = msg.players || []
        if (msg.status) this.status = msg.status
        // 收到与目标房间一致的脱敏房态 = 服务端已确认入房（join 成功无独立回执，
        // 成功发 state_sync、失败只回 error）；据此清零重试计数
        if (msg.room_id && msg.room_id === this.roomId) {
          this.joinedRoomId = this.roomId
          this._joinRetries = 0
          this._clearJoinRetry()
        }
        this._emit('state_sync', msg)
        break
      case 'player_joined':
      case 'player_leave':
      case 'player_offline':
      case 'player_online':
      case 'chat':
      case 'pong':
      case 'send_invite':
      case 'respond_invite':
      case 'invite_notify':
      case 'invite_response':
      case 'add_bot':
        this._emit(msg.type, msg)
        break
      case 'error':
        // 已认证、有目标房间、却仍未入房 → 这条 error 基本就是 join_room 被拒。
        // 此前这里是静默失败，表现为「人在房间页，但出牌/碰杠/添加人机全部报『未在任何房间』」。
        if (this.authed && this.roomId && this.joinedRoomId !== this.roomId) {
          this._handleJoinFailure(msg)
          break
        }
        this._emit('error', { code: msg.code, message: msg.message, detail: msg.detail })
        break
      default:
        this._emit(msg.type, msg)
    }
  }

  _onClose(ev: CloseEvent): void {
    this.connected = false
    this.authed = false
    this.joinedRoomId = null
    this._joinRetries = 0
    this._clearJoinRetry()
    this._stopHeartbeat()
    const info = { code: ev ? ev.code : null, reason: ev ? ev.reason : '' }
    this._emit('close', info)
    if (!this.intentionalClose && this.autoReconnect) {
      this._scheduleReconnect()
    }
  }

  _onError(): void {
    this._emit('error', { code: 0, message: 'WebSocket 连接错误' })
  }

  _scheduleReconnect(): void {
    if (this._reconnectTimer) return
    const delay = Math.min(1000 * Math.pow(2, this._reconnectAttempts), 10000)
    this._reconnectAttempts++
    this._reconnectTimer = setTimeout(() => {
      this._reconnectTimer = null
      this.connect()
    }, delay)
  }

  _startHeartbeat(): void {
    this._stopHeartbeat()
    this._heartbeatTimer = setInterval(() => {
      if (this.connected) {
        this.ping()
        this._waitForPong()
      }
    }, 25000)
  }

  _stopHeartbeat(): void {
    if (this._heartbeatTimer) {
      clearInterval(this._heartbeatTimer)
      this._heartbeatTimer = null
    }
    this._resetPongTimeout()
  }

  _waitForPong(): void {
    this._resetPongTimeout()
    this._pongTimer = setTimeout(() => {
      this._emit('error', { code: 0, message: '心跳超时，正在重连' })
      try {
        if (this.ws) this.ws.close()
      } catch {
        // no-op
      }
      this._scheduleReconnect()
    }, 15000)
  }

  _resetPongTimeout(): void {
    if (this._pongTimer) {
      clearTimeout(this._pongTimer)
      this._pongTimer = null
    }
  }

  _clearJoinRetry(): void {
    if (this._joinRetryTimer) {
      clearTimeout(this._joinRetryTimer)
      this._joinRetryTimer = null
    }
  }

  /**
   * 处理 join_room 失败：先自动重发一次；仍失败则抛 join_failed 让界面明确提示。
   * 判定依据：服务端 join 成功会下发 state_sync，失败只回 error，且客户端已被认证。
   */
  _handleJoinFailure(msg: WSMessage): void {
    const message = (msg && msg.message) || '加入房间失败'
    if (this._joinRetries < MAX_JOIN_RETRY) {
      this._joinRetries++
      this._emit('join_retry', { message, attempt: this._joinRetries })
      this._clearJoinRetry()
      this._joinRetryTimer = setTimeout(() => {
        this._joinRetryTimer = null
        if (this.connected && this.roomId) this.joinRoom(this.roomId)
      }, JOIN_RETRY_DELAY)
      return
    }
    this._emit('join_failed', { message, code: msg ? msg.code : undefined })
  }

  _send(msg: WSMessage): void {
    if (this.connected && this.ws && this.ws.readyState === WebSocket.OPEN) {
      this.ws.send(JSON.stringify(msg))
    } else {
      this._queue.push(msg)
    }
  }

  _flushQueue(): void {
    while (this._queue.length) {
      const msg = this._queue.shift()
      if (!msg) continue
      if (this.connected && this.ws && this.ws.readyState === WebSocket.OPEN) {
        this.ws.send(JSON.stringify(msg))
      }
    }
  }

  close(intentional?: boolean): void {
    this.intentionalClose = intentional !== false
    this.autoReconnect = false
    this.joinedRoomId = null
    this._joinRetries = 0
    this._clearJoinRetry()
    this._stopHeartbeat()
    if (this._reconnectTimer) {
      clearTimeout(this._reconnectTimer)
      this._reconnectTimer = null
    }
    if (this.ws) {
      try {
        this.ws.close()
      } catch {
        // no-op
      }
      this.ws = null
    }
    this.connected = false
    this.authed = false
  }

  reconnectNow(): void {
    this.intentionalClose = false
    this.autoReconnect = true
    this.connect()
  }

  auth(token?: string): void {
    this.token = token || this.token
    this._send({ type: 'auth', token: this.token })
  }

  send(msg: WSMessage): void {
    this._send(msg)
  }

  joinRoom(roomId?: string): void {
    if (roomId) this.roomId = roomId
    if (!this.roomId) return
    // 每次（重新）发起加入都先视为未入房，等 state_sync 回来才算确认
    this.joinedRoomId = null
    this._send({ type: 'join_room', room_id: this.roomId })
  }

  leaveRoom(): void {
    this._send({ type: 'leave_room' })
  }

  sendAction(action: string, tile: number | string = 0): void {
    this._send({ type: 'player_action', action, tile })
  }

  draw(): void {
    this.sendAction('draw')
  }

  discard(tile?: number | string): void {
    this.sendAction('discard', tile)
  }

  peng(tile?: number | string): void {
    this.sendAction('peng', tile)
  }

  gang(tile?: number | string): void {
    this.sendAction('gang', tile)
  }

  hu(tile?: number | string): void {
    this.sendAction('hu', tile)
  }

  pass(): void {
    this.sendAction('pass')
  }

  chat(text: string): void {
    if (!text) return
    this._send({ type: 'chat', text: String(text) })
  }

  startGame(): void {
    this._send({ type: 'start_game' })
  }

  addBot(position: number | string): void {
    this._send({ type: 'add_bot', position })
  }

  sendInvite(inviteeUid: number | string): void {
    this._send({ type: 'send_invite', invitee_uid: inviteeUid })
  }

  respondInvite(inviteId?: number | string, response?: string, reason?: string): void {
    this._send({ type: 'respond_invite', invite_id: inviteId, response, reason })
  }

  ping(): void {
    this._send({ type: 'ping' })
  }

  myPos(): number {
    if (!this.uid || !this.players) return -1
    for (let i = 0; i < this.players.length; i++) {
      if (this.players[i].uid === this.uid) return i
    }
    return -1
  }

  isMyTurn(): boolean {
    return this.state && this.state.currentPlayer === this.myPos()
  }

  canAutoDraw(): boolean {
    if (!this.isMyTurn()) return false
    if (this.status !== 'playing') return false
    if (!this.state || this.state.settled) return false
    if (this.state.activeActions && this.state.activeActions.length) return false
    if (this.state.turnDrawn) return false
    return true
  }
}

/**
 * Vue Composable：useMahjongWS
 * 返回响应式状态与 WS 操作方法，组件卸载时自动关闭连接。
 */
export function useMahjongWS() {
  const client: Ref<MahjongWSClient | null> = ref(null)
  const connected = ref(false)
  const authed = ref(false)
  const uid = ref<string | number | null>(null)
  const status = ref('')
  const error = ref<string | null>(null)
  const reconnecting = ref(false)

  const state = computed(() => client.value?.state || null)
  const players = computed(() => client.value?.players || [])

  function connect(options: MahjongWSClientOptions = {}): MahjongWSClient {
    if (client.value) {
      client.value.close()
      client.value = null
    }
    error.value = null
    reconnecting.value = false

    const c = new MahjongWSClient(options)
    client.value = c

    c.on('open', () => {
      connected.value = true
      error.value = null
    })
    c.on('auth', (msg) => {
      authed.value = true
      uid.value = msg.uid || null
    })
    c.on('close', (info) => {
      connected.value = false
      authed.value = false
      reconnecting.value = c.autoReconnect && !c.intentionalClose
      if (info && info.code && info.code !== 1000) {
        error.value = `连接断开 (${info.code})`
      }
    })
    c.on('error', (err) => {
      error.value = err.message || 'WebSocket 错误'
      if (err.code !== 401) {
        reportError('websocket', { message: err.message, code: err.code, detail: err.detail })
      }
    })
    c.on('state_sync', (msg) => {
      if (msg.status) status.value = msg.status
    })

    return c
  }

  function disconnect(): void {
    if (client.value) {
      client.value.close()
      client.value = null
    }
    connected.value = false
    authed.value = false
    uid.value = null
    status.value = ''
    error.value = null
    reconnecting.value = false
  }

  function send(msg: WSMessage): void {
    client.value?.send(msg)
  }

  return {
    client,
    connected,
    authed,
    uid,
    status,
    error,
    reconnecting,
    state,
    players,
    connect,
    disconnect,
    send,
    getJWT,
    setJWT
  }
}
