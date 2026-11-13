<template>
  <div class="mahjong-page min-h-screen">
    <header class="mj-header">
      <div class="flex items-center gap-2">
        <router-link to="/games/mahjong" class="mj-back-btn">&larr; 大厅</router-link>
        <router-link to="/" class="mj-back-btn">首页</router-link>
      </div>
      <h1 class="mj-title">{{ pageTitle }}</h1>
      <div class="mj-beans">🫘 {{ beansText }}</div>
    </header>

    <main class="mj-room">
      <h2 class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">房间信息</h2>
      <div class="mj-room-info">
        <div class="mj-room-code">房间号: <strong>{{ roomId }}</strong></div>
        <div class="mj-room-type">类型: {{ gameTypeLabel }} | {{ modeLabel }}</div>
      </div>

      <div v-if="isMatch && matchWaitVisible" class="mj-match-wait">
        <div class="mj-match-spinner"></div>
        <div class="mj-match-text">正在匹配对手...</div>
        <div class="mj-match-countdown">{{ matchCountdownText }}</div>
      </div>

      <div class="mj-players-grid">
        <div
          v-for="pos in 4"
          :key="pos - 1"
          class="mj-player-slot"
          :class="{ filled: !!slotPlayer(pos - 1) }"
        >
          <div class="mj-player-avatar">
            <img
              v-if="slotPlayer(pos - 1)?.avatar"
              :src="normalizeAvatar(slotPlayer(pos - 1).avatar)"
              class="mj-player-img"
              alt=""
              decoding="async"
            />
            <template v-else>{{ slotPlayer(pos - 1)?.is_bot ? '🤖' : '👤' }}</template>
          </div>
          <div class="mj-player-name">{{ slotPlayer(pos - 1)?.nickname || '等待加入...' }}</div>
          <div class="mj-player-status mj-status-badge" :class="slotStatusClass(pos - 1)">
            {{ slotStatusText(pos - 1) }}
          </div>
          <div class="mj-slot-actions">
            <template v-if="slotPlayer(pos - 1)">
              <template v-if="!slotPlayer(pos - 1).is_bot && slotPlayer(pos - 1).uid !== store.myUid">
                <button
                  v-if="slotPlayer(pos - 1).friend_status === 'none'"
                  class="mj-slot-btn mj-slot-add"
                  @click="addFriend(slotPlayer(pos - 1).uid, slotPlayer(pos - 1).nickname)"
                >添加好友</button>
                <span v-else-if="slotPlayer(pos - 1).friend_status === 'pending_sent'" class="mj-slot-pending">申请中</span>
                <button
                  v-else-if="slotPlayer(pos - 1).friend_status === 'pending_received'"
                  class="mj-slot-btn mj-slot-accept"
                  @click="acceptFriend(slotPlayer(pos - 1).uid, slotPlayer(pos - 1).nickname)"
                >接受申请</button>
              </template>
            </template>
            <template v-else-if="store.isOwner">
              <button class="mj-slot-btn mj-slot-invite" @click="openInviteModal(pos - 1)">邀请好友</button>
              <button class="mj-slot-btn mj-slot-bot" @click="addBot(pos - 1)">添加人机</button>
            </template>
          </div>
        </div>
      </div>

      <div class="mj-room-actions">
        <button v-if="showCopy" class="mj-btn mj-btn-copy" @click="copyRoomCode">📋 复制房间号邀请好友</button>
        <button v-if="store.isOwner" class="mj-btn mj-btn-start" :disabled="store.players.length < 2" @click="startGame">
          🎮 开始游戏
        </button>
        <button class="mj-btn mj-btn-leave" @click="leaveRoom">🚪 离开房间</button>
      </div>
    </main>

    <!-- 邀请好友弹窗 -->
    <MahjongModal v-model="inviteVisible">
      <h3>邀请好友加入房间</h3>
      <div class="mj-friend-panel">
        <p v-if="inviteLoading" class="mj-friend-empty">加载中...</p>
        <p v-else-if="!onlineFriends.length" class="mj-friend-empty">还没有好友，快去大厅添加吧</p>
        <div v-for="f in onlineFriends" :key="f.friend_id" class="mj-friend-row">
          <span class="mj-friend-name">
            <span class="mj-friend-status-dot mj-online"></span>
            {{ f.nickname }}
          </span>
          <button class="mj-friend-add" @click="inviteFriend(f.friend_id, f.nickname)">邀请</button>
        </div>
      </div>
    </MahjongModal>

    <!-- 邀请通知 -->
    <InviteNotify
      v-if="store.currentInvite"
      :invite="store.currentInvite"
      :countdown="store.inviteCountdown"
      @accept="respondInvite('accept')"
      @reject="rejectVisible = true"
    />

    <!-- 拒绝理由 -->
    <MahjongModal v-model="rejectVisible">
      <h3>选择拒绝理由</h3>
      <div class="space-y-2 mt-4">
        <button
          v-for="r in rejectReasons"
          :key="r"
          class="w-full text-left px-4 py-2 rounded bg-white/5 hover:bg-white/10 text-sm"
          @click="respondInvite('reject', r)"
        >
          {{ r }}
        </button>
      </div>
      <button class="mj-modal-close mt-4" @click="rejectVisible = false">返回</button>
    </MahjongModal>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useMahjongStore } from '@/stores/mahjong'
import { useToast } from '@/composables/useToast'
import type { MahjongWSClient } from '@/composables/useMahjongWS'
import MahjongModal from './components/MahjongModal.vue'
import InviteNotify from './components/InviteNotify.vue'
import '@/styles/game-mahjong.css'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const store = useMahjongStore()
const toast = useToast()

const roomId = computed<string>(() => String(route.params.roomId || ''))
const gameType = computed<string>(() => String(route.query.type || 'guizhou'))
const isMatch = computed<boolean>(() => route.query.mode === 'match')

const gameTypeLabel = computed(() => {
  const map: Record<string, string> = { guizhou: '贵阳捉鸡麻将', chongqing: '重庆换三张', chengdu: '成都血战麻将', guangdong: '广东推倒胡', beifang: '北方推倒胡' }
  return map[gameType.value] || gameType.value
})
const modeLabel = computed(() => isMatch.value ? '快速匹配' : '私人房间')
const pageTitle = computed(() => isMatch.value ? '快速匹配' : `房间 ${roomId.value}`)
const beansText = computed(() => store.beans == null ? '--' : store.beans)
const showCopy = computed(() => !isMatch.value || store.isOwner)

const inviteVisible = ref(false)
const inviteLoading = ref(false)
const onlineFriends = ref<any[]>([])
const invitePosition = ref(-1)
const rejectVisible = ref(false)
const rejectReasons = ['有点忙，下次再玩', '现在不太方便', '下次一定！', '不想玩', '不会玩', '先不玩了']

const matchWaitVisible = ref(true)
const matchCountdown = ref(15)
let matchTimer: ReturnType<typeof setInterval> | null = null

const matchCountdownText = computed(() => {
  const m = Math.floor(matchCountdown.value / 60)
  const s = matchCountdown.value % 60
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
})

function slotPlayer(pos: number): any {
  return store.players.find((p: any) => (p.position !== undefined ? p.position : p.index) === pos)
}

function slotStatusText(pos: number): string {
  const p = slotPlayer(pos)
  if (!p) return '空位'
  let text = ''
  if (p.is_ready) text = '✅ 已准备'
  else if (p.is_online) text = '⏳ 准备中'
  else text = '🔴 离线'
  if (p.uid === store.myUid) text = '⭐ 你 ' + text
  return text
}

function slotStatusClass(pos: number): string {
  const p = slotPlayer(pos)
  if (!p) return 'mj-status-empty'
  if (p.uid === store.myUid) return 'mj-status-you'
  if (p.is_ready) return 'mj-status-ready'
  if (p.is_online) return 'mj-status-wait'
  return 'mj-status-offline'
}

function normalizeAvatar(src?: string | null): string {
  if (!src) return ''
  if (src.startsWith('http') || src.startsWith('/')) return src
  return '/' + src
}

async function loadRoom() {
  const res = await store.syncRoom(roomId.value)
  if (!res.ok) {
    toast.error(res.error || '房间不存在')
    router.replace('/games/mahjong')
  }
}

function connect(): MahjongWSClient | null {
  store.gameType = gameType.value
  store.roomMode = isMatch.value ? 'match' : 'private'
  const client = store.connectWS(roomId.value)
  // 加入房间失败（自动重发一次仍失败）时给出明确提示：此前该失败是静默的，
  // 表现为"人在房间页，但出牌/碰杠/添加人机全部报『未在任何房间』"
  client?.on('join_failed', (msg) => {
    toast.error(msg?.message ? `加入房间失败：${msg.message}` : '加入房间失败，请刷新页面重试')
  })
  return client
}

function startMatchTimer() {
  stopMatchTimer()
  matchCountdown.value = 15
  matchWaitVisible.value = true
  matchTimer = window.setInterval(() => {
    matchCountdown.value--
    if (store.players.length >= 4 && matchCountdown.value > 0) {
      stopMatchTimer()
      matchWaitVisible.value = false
      startGame()
    }
    if (matchCountdown.value <= 0) {
      stopMatchTimer()
      matchWaitVisible.value = false
      if (store.isOwner) startGame()
    }
  }, 1000)
}

function stopMatchTimer() {
  if (matchTimer) {
    window.clearInterval(matchTimer)
    matchTimer = null
  }
}

async function startGame() {
  if (store.ws?.connected) {
    store.ws.startGame()
  } else {
    const res = await store.startGameHttp(roomId.value)
    if (!res.ok) toast.error(res.error || '开始游戏失败')
  }
}

/**
 * 等待 WS 的 `add_bot` 回执（后端会回 `{type:'add_bot', ok:true|…}`）。
 *
 * 背景（冒烟测试发现的缺陷）：原实现对 WS 分支「发出去就 return」，
 * 既不校验回执也不看 `_send` 是否因为连接未就绪而静默入队，
 * 于是一旦 WS 侧失败，用户看到的就是「点了没反应」：无提示、无兜底。
 */
function waitForAddBotAck(
  ws: MahjongWSClient,
  timeoutMs = 1500
): Promise<{ result: string; detail?: string }> {
  return new Promise((resolve) => {
    let settled = false
    const finish = (result: string, detail?: string) => {
      if (settled) return
      settled = true
      ws.off('add_bot', onAck)
      ws.off('error', onErr)
      clearTimeout(timer)
      resolve({ result, detail })
    }
    const onAck = (msg: any) => finish(msg && msg.ok ? 'ok' : 'error', '服务端未接受该座位')
    // 关键：后端失败时会回 `error` 帧（如「只有房主可以添加人机」）。
    // 原来只监听 add_bot 会把错误回执吞掉，表现就是「点了没反应」且查不到原因。
    const onErr = (msg: any) => finish('error', (msg && msg.message) || '实时通道返回错误')
    const timer = setTimeout(() => finish('timeout'), timeoutMs)
    ws.on('add_bot', onAck)
    ws.on('error', onErr)
  })
}

async function addBot(pos: number) {
  // 优先走 WS 广播：后端会向房间内全员推送最新 state_sync，房主界面即时显示新 AI 并解锁「开始游戏」。
  // WS 侧报错或超时都回落 HTTP：实测 WS 连接虽已认证，但服务端认为「未在任何房间」
  // （见 handleAddBot 的 roomId 判定），此时房间内所有 WS 动作都会失败；
  // 而 HTTP 路径带会话是好的，先保证功能可用，再把 WS 的原因作为提示带出来，便于定位。
  let wsReason = ''
  if (store.ws?.connected && store.ws?.authed) {
    // 先挂监听再发送，避免回执早于监听到达而漏掉
    const ackPromise = waitForAddBotAck(store.ws)
    store.ws.addBot(pos)
    const { result, detail } = await ackPromise
    if (result === 'ok') {
      toast.success('已添加人机')
      return
    }
    wsReason = result === 'timeout' ? '实时通道无响应' : (detail || '实时通道无响应')
  }
  const res = await store.addBotHttp(pos)
  if (!res?.ok) {
    toast.error(res?.error || `添加人机失败${wsReason ? `（实时通道：${wsReason}）` : ''}`)
    return
  }
  loadRoom()
  if (wsReason) toast.info(`已通过备用方式添加人机（实时通道：${wsReason}）`)
}

async function addFriend(uid: number, nickname: string) {
  const res = await store.addFriendHttp(uid)
  toast.info(res.message || (res.ok ? `已发送好友申请给 ${nickname}` : res.error || '请求失败'))
  loadRoom()
}

async function acceptFriend(uid: number, nickname: string) {
  const res = await store.acceptFriendHttp(uid)
  if (res.ok) {
    toast.success(`已与 ${nickname} 成为好友`)
    loadRoom()
  }
}

function openInviteModal(pos: number) {
  invitePosition.value = pos
  inviteVisible.value = true
  loadInviteFriends()
}

async function loadInviteFriends() {
  inviteLoading.value = true
  const data = await store.loadFriends()
  inviteLoading.value = false
  if (!data.ok) {
    onlineFriends.value = []
    return
  }
  onlineFriends.value = (data.friends || []).filter((f: any) => f.is_online)
}

async function inviteFriend(friendId: number, nickname: string) {
  const res = await store.sendInviteHttp(friendId, roomId.value)
  inviteVisible.value = false
  toast.info(res.ok ? `已向 ${nickname} 发送邀请，等待对方回应...` : (res.error || '邀请失败'))
}

function respondInvite(response: string, reason?: string) {
  rejectVisible.value = false
  store.respondInvite(response, reason)
}

async function copyRoomCode() {
  try {
    await navigator.clipboard.writeText(roomId.value)
    toast.success(`房间号已复制: ${roomId.value}，发给好友即可加入！`)
  } catch {
    const input = document.createElement('input')
    input.value = roomId.value
    document.body.appendChild(input)
    input.select()
    document.execCommand('copy')
    document.body.removeChild(input)
    toast.success(`房间号已复制: ${roomId.value}，发给好友即可加入！`)
  }
}

async function leaveRoom() {
  if (!confirm('确定离开房间？')) return
  await store.leaveRoomHttp(roomId.value)
  store.disconnectWS()
  router.push('/games/mahjong')
}

let unwatchStatus: (() => void) | null = null

onMounted(async () => {
  await auth.checkSession()
  if (!auth.isLoggedIn) {
    router.replace({ path: '/', query: { action: 'login', redirect: route.fullPath } })
    return
  }
  store.loadBeans()
  await loadRoom()
  // 确保麻将 WS 凭证（mj_jwt）已就绪，避免连 WS 被 401 误踢回登录
  await store.ensureMjJwt()
  connect()
  store.loadPendingInvites()

  if (isMatch.value) startMatchTimer()

  unwatchStatus = watch(() => store.roomStatus, (status) => {
    if (status === 'playing') {
      stopMatchTimer()
      router.replace(`/games/mahjong/game/${roomId.value}?type=${gameType.value}`)
    }
  })
})

onUnmounted(() => {
  stopMatchTimer()
  if (unwatchStatus) unwatchStatus()
  store.disconnectWS()
})
</script>
