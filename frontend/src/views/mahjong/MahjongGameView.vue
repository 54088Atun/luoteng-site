<template>
  <div class="mahjong-page min-h-screen">
    <h1 class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">麻将对局</h1>

    <div class="mj-info-bar">
      <span><router-link to="/">首页</router-link></span>
      <span>🫘 {{ beansText }}</span>
      <span>第 {{ store.roundNo }} 局</span>
      <span :style="{ color: turnTextColor }">{{ turnText }}</span>
      <span>⏳ {{ turnTimerText }}</span>
      <span>🀄 剩余 {{ store.remainingTiles }} 张</span>
      <span>🐔 {{ chickenText }}</span>
      <button type="button" class="mj-info-exit" @click="askLeave">退出</button>
    </div>

    <!-- 退出二次确认 -->
    <div v-if="exitVisible" class="mj-exit-overlay" role="dialog" aria-modal="true" aria-label="退出对局确认">
      <div class="mj-exit-card">
        <div class="mj-exit-title">确定要退出本局吗？</div>
        <p class="mj-exit-msg">
          对局尚未结束，退出将中止本局，其余玩家会回到大厅（本局不做豆子结算）。
        </p>
        <div class="mj-exit-actions">
          <button type="button" class="mj-settle-btn mj-settle-btn-primary" :disabled="leaving" @click="confirmLeave">
            {{ leaving ? '退出中…' : '退出对局' }}
          </button>
          <button type="button" class="mj-settle-btn mj-settle-btn-secondary" @click="exitVisible = false">继续游戏</button>
        </div>
      </div>
    </div>

    <div class="mj-game-wrap">
      <div class="mj-game-landscape-tip">请旋转手机至横屏，获得最佳对局体验</div>
      <canvas id="gameCanvas" :ref="bindCanvas" width="1100" height="750" @click="onCanvasClick"></canvas>
    </div>

    <div v-if="store.actionButtons.length" class="mj-bottom-bar">
      <button
        v-for="btn in store.actionButtons"
        :key="btn.type"
        :class="btn.class"
        @click="store.doAction(btn.type, btn.tile || 0)"
      >
        {{ btn.label }}
      </button>
    </div>

    <!-- 重连提示 -->
    <div v-if="showReconnect" class="mj-reconnect-overlay">
      <div class="mj-reconnect-spinner"></div>
      <div>网络已断开，正在重连…</div>
      <div class="mj-reconnect-detail">{{ store.wsError || '' }}</div>
    </div>

    <!-- 结算面板 -->
    <div v-if="store.showSettlement" class="mj-settle-overlay">
      <div class="mj-settle-card">
        <div class="mj-settle-title">{{ settleTitle }}</div>
        <div class="mj-settle-subtitle">{{ settleSubtitle }}</div>
        <div class="mj-settle-players">
          <div
            v-for="pos in 4"
            :key="pos - 1"
            class="mj-settle-player"
            :class="{ me: (pos - 1) === store.myPos }"
          >
            <div class="mj-settle-avatar">
              <img v-if="store.getPlayerByPosition(pos - 1)?.avatar" :src="normalizeAvatar(store.getPlayerByPosition(pos - 1)?.avatar)" alt="" decoding="async" />
              <span v-else>🀄</span>
            </div>
            <div class="mj-settle-name">
              {{ store.getPlayerName(pos - 1) }}
              <span v-if="(pos - 1) === store.myPos" class="tag">我</span>
              <span v-if="isTing(pos - 1)" class="tag">听牌</span>
              <span v-if="store.gameState?.winner === (pos - 1)" class="tag">胡牌</span>
              <span v-if="store.gameState?.dealer === (pos - 1)" class="tag">庄</span>
            </div>
            <div class="mj-settle-score-val" :class="scoreClass(scoreDelta(pos - 1))">
              {{ scoreDelta(pos - 1) > 0 ? '+' : '' }}{{ scoreDelta(pos - 1) }} {{ scoreUnit }}
            </div>
          </div>
        </div>
        <div class="mj-settle-details">{{ settleDetails }}</div>
        <div class="mj-settle-actions">
          <button
            v-if="showNextRound"
            class="mj-settle-btn mj-settle-btn-primary"
            :disabled="!store.isOwner"
            @click="store.ws?.startGame()"
          >
            {{ store.isOwner ? '再来一局' : '等待房主继续' }}
          </button>
          <router-link to="/games/mahjong" class="mj-settle-btn mj-settle-btn-secondary">返回大厅</router-link>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useMahjongStore } from '@/stores/mahjong'
import { useMahjongCanvas } from '@/composables/useMahjongCanvas'
import '@/styles/game-mahjong.css'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const store = useMahjongStore()
const { canvasRef, init, setupCanvas, drawGame, getClickedTileIndex } = useMahjongCanvas()

// 用函数 ref 绑定画布：模板里的字符串 ref 不会被 vue-tsc 计入使用，
// 而 canvasRef 必须真正写回 composable，否则 init() 拿不到节点、整块不绘制
function bindCanvas(el: any): void {
  canvasRef.value = (el as HTMLCanvasElement | null) || null
}

const roomId = computed<string>(() => String(route.params.roomId || ''))
const gameType = computed<string>(() => String(route.query.type || 'guizhou'))
const beansText = computed(() => (store.beans == null ? '--' : store.beans))

const now = ref(Date.now())
let timerId: ReturnType<typeof setInterval> | null = null
let resizeHandler: (() => void) | null = null

const showReconnect = computed(() => {
  return store.reconnecting || (!!store.wsError && store.wsError !== '')
})

// 退出对局二次确认
const exitVisible = ref(false)
const leaving = ref(false)

function askLeave() {
  if (store.showSettlement) {
    // 已结算：直接返回大厅，无需确认
    router.replace('/games/mahjong')
    return
  }
  exitVisible.value = true
}

async function confirmLeave() {
  if (leaving.value) return
  leaving.value = true
  // 1) 先经 WS 通知服务端：进行中的对局会被中止并通知其他玩家
  try {
    store.ws?.leaveRoom()
  } catch {
    // 忽略：WS 不可用时走 HTTP 清理
  }
  // 2) HTTP 清理本玩家在房间的座位/房主转移
  try {
    await store.leaveRoomHttp(roomId.value)
  } catch {
    // 断线 + 30s 服务端兜底也会释放座位
  }
  exitVisible.value = false
  leaving.value = false
  router.replace('/games/mahjong')
}

const turnSeconds = computed(() => {
  const ms = Math.max(0, store.turnDeadline - now.value)
  return Math.ceil(ms / 1000)
})

const turnTimerText = computed(() => {
  const cp = store.gameState?.currentPlayer
  if (cp === undefined || cp === null) return '--'
  return `${turnSeconds.value}s`
})

const turnTextColor = computed(() => {
  if (turnSeconds.value <= 10) return '#e74c3c'
  return '#fff'
})

const turnText = computed(() => {
  if (!store.gameState) return '连接中...'
  const cp = store.gameState.currentPlayer
  const actions = store.gameState.activeActions
  if (actions?.length) {
    const myAction = actions.find((a) => a.player === store.myPos)
    if (myAction) return '你可以操作：'
    return '等待其他玩家操作...'
  }
  if (store.gameState.canSelfDrawHu?.player === store.myPos) {
    return '自摸！请胡牌或出牌'
  }
  if (cp === store.myPos) {
    if (store.buGangTile !== null) return `可补杠 ${store.formatTile(store.buGangTile)}`
    if (store.canTing) return '你已听牌，可报听锁定手牌'
    return store.gameState.turnDrawn ? '你的回合，请出牌' : '你的回合，请摸牌'
  }
  return `轮到 ${store.getPlayerName(cp)}`
})

const chickenText = computed(() => {
  if (!store.gameState) return '--'
  if (store.gameState.flippedTile) {
    return `${store.formatTile(store.gameState.flippedTile)} → ${store.formatTile(store.gameState.chickenTile)}`
  }
  return '未翻'
})

const settlement = computed<any>(() => store.gameState?.settlement || {})
const isLiuJu = computed(() => {
  const s = settlement.value
  return s.type === 'draw' || store.gameState?.winner === null || store.gameState?.winner === undefined
})
const isAbort = computed(() => settlement.value?.type === 'abort' || settlement.value?.reason?.includes('中止'))
const scoreUnit = computed(() => (store.roomMode === 'match' ? '豆' : '分'))

function scoreDelta(pos: number): number {
  const s = settlement.value
  if (isLiuJu.value || isAbort.value) return (s.scores || [])[pos] || 0
  return (s.scoreDeltas || [])[pos] || 0
}

function scoreClass(v: number): string {
  return v > 0 ? 'pos' : v < 0 ? 'neg' : 'zero'
}

function isTing(pos: number): boolean {
  return isLiuJu.value && (settlement.value.tingList || []).includes(pos)
}

const settleTitle = computed(() => {
  if (isAbort.value) return '对局中止'
  if (isLiuJu.value) return '荒庄（流局）'
  return store.gameState?.winner === store.myPos ? '🎉 恭喜胡牌！' : '对局结束'
})

const settleSubtitle = computed(() => {
  if (isAbort.value) return settlement.value.reason || '本局未结算'
  if (isLiuJu.value) {
    return settlement.value.allTing ? '全部听牌，庄家连庄' : '未听牌玩家赔付听牌玩家'
  }
  return `${settlement.value.fanType || '-'} ×${settlement.value.fanMultiplier || 0}`
})

const settleDetails = computed(() => {
  const s = settlement.value
  let details = ''
  if (isAbort.value) {
    details += '本局因玩家离开而中止，不进行豆子结算。\n'
    details += '返回大厅后可重新开局。'
    return details
  }
  if (!isLiuJu.value) {
    details += `鸡牌数: ${s.chickenCount || 0} 只`
    if (s.gangChickenCount) details += `（含杠牌鸡 ${s.gangChickenCount} 只）`
    details += '\n'
    details += `鸡倍率: ×${s.chickenMultiplier || 1}\n`
    if (s.goldenChicken && s.goldenMultiplier) details += `金鸡: ${store.formatTile(s.goldenTile)}（×${s.goldenMultiplier}）\n`
    if (s.fullHouseChicken) details += '满堂鸡: 是（×2）\n'
    if (s.flippedTile) details += `翻鸡牌: ${store.formatTile(s.flippedTile)}\n`
    if (s.chickenTile) details += `鸡牌: ${store.formatTile(s.chickenTile)}\n`
    if (s.isSelfDraw) details += '自摸: 是\n'
    if (s.baoJiDetails?.length) {
      details += '包鸡赔付（未听者→听者）:\n'
      s.baoJiDetails.forEach((bj: any) => {
        details += `  ${store.getPlayerName(bj.from)} 亮出 ${bj.exposed || 0} 只鸡，赔付${bj.perTing || 0}${scoreUnit.value}/听者\n`
      })
    }
    if (s.isHotPao) {
      details += `放热炮: ${store.getPlayerName(s.hotPaoPlayer)} 杠后点炮，该杠失效\n`
      details += '额外赔付: 1倍底分\n'
    }
    if (s.isRobGang) {
      details += `抢杠胡: ${store.getPlayerName(s.robbedPlayer)} 补杠被抢，该杠失效\n`
      details += '被抢杠者包三家\n'
    }
    if (s.isKillTing) {
      details += `杀报: ${store.getPlayerName(s.killTingPlayer)} 报听被杀\n`
      details += `按报听番数: ${s.fanType || '-'} ×${s.fanMultiplier || 0}\n`
    }
  } else {
    details += '荒庄不翻鸡\n'
  }
  details += `下局庄家: ${['东家', '南家', '西家', '北家'][s.nextDealer] || `位置${s.nextDealer}`}`
  return details
})

const showNextRound = computed(() => {
  return store.roomMode === 'private' && !isAbort.value
})

function normalizeAvatar(src?: unknown): string {
  if (typeof src !== 'string' || !src) return ''
  if (src.startsWith('http') || src.startsWith('/')) return src
  return '/' + src
}

function render() {
  if (!store.gameState) return
  setupCanvas()
  drawGame(store.gameState, store.players, store.myPos, store.selectedTileIdx)
}

function onCanvasClick(e: MouseEvent): void {
  const gs = store.gameState
  if (!gs) return
  const idx = getClickedTileIndex(e, gs, store.myPos, store.selectedTileIdx)
  if (idx === -1) {
    store.selectedTileIdx = -1
    render()
    return
  }
  if (store.selectedTileIdx === idx) {
    const tile = gs.hands?.[store.myPos]?.[idx]
    store.pendingAction = 'discard'
    store.ws?.discard(tile)
    store.selectedTileIdx = -1
  } else {
    store.selectedTileIdx = idx
    render()
  }
}

onMounted(async () => {
  await auth.checkSession()
  if (!auth.isLoggedIn) {
    router.replace({ path: '/', query: { action: 'login', redirect: route.fullPath } })
    return
  }
  if (!roomId.value) {
    router.replace('/games/mahjong')
    return
  }
  store.gameType = gameType.value
  store.loadBeans()
  await store.syncRoom(roomId.value)
  // 确保麻将 WS 凭证（mj_jwt）已就绪，避免连 WS 被 401 误踢回登录
  await store.ensureMjJwt()
  store.connectWS(roomId.value)

  const ok = await init()
  if (ok) render()

  timerId = window.setInterval(() => {
    now.value = Date.now()
  }, 200)

  resizeHandler = () => {
    setupCanvas()
    render()
  }
  window.addEventListener('resize', resizeHandler)
})

onUnmounted(() => {
  if (timerId) window.clearInterval(timerId)
  if (resizeHandler) window.removeEventListener('resize', resizeHandler)
  store.disconnectWS()
})

watch(() => store.gameState, () => {
  render()
}, { deep: true })

watch(() => store.myPos, () => {
  render()
})
</script>
