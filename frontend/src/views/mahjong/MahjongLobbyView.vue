<template>
  <div class="mahjong-page min-h-screen">
    <header class="mj-header">
      <div class="flex items-center gap-2">
        <router-link to="/" class="mj-back-btn">&larr; 首页</router-link>
        <router-link to="/games" class="mj-back-btn">游戏中心</router-link>
      </div>
      <h1 class="mj-title">麻将大厅</h1>
      <div class="mj-header-right">
        <button class="mj-hdr-btn" @click="introVisible = true">游戏介绍</button>
        <button class="mj-hdr-btn mj-hdr-btn-sign" @click="openSignin">每日签到</button>
        <div class="mj-user-info flex items-center gap-2">
          <span class="mj-nickname">{{ displayName }}</span>
          <button class="mj-hdr-btn mj-hdr-btn-friend" @click="openFriendModal">
            好友 <span id="friendCount">{{ friendCount }}</span>
          </button>
          <span class="mj-beans">🫘 {{ beansText }}</span>
        </div>
      </div>
    </header>

    <main class="mj-lobby">
      <h2 class="mj-lobby-subtitle">选择地区麻将类型</h2>
      <div class="mj-region-grid">
        <div
          v-for="region in regions"
          :key="region.type"
          class="mj-region-card"
          :data-type="region.type"
          @click="selectRegion(region.type)"
        >
          <div class="mj-region-icon">{{ region.icon }}</div>
          <div class="mj-region-name">{{ region.name }}</div>
          <div class="mj-region-desc">{{ region.desc }}</div>
          <div class="mj-region-diff">难度: {{ region.diff }}</div>
        </div>
      </div>
      <button class="mj-join-room-btn" @click="joinRoomVisible = true">输入房间号加入</button>

      <section class="mj-stats-section" aria-label="战绩周榜与变化趋势">
        <h3 class="mj-stats-title">战绩周榜</h3>
        <div v-if="statsLoading" class="mj-stats-loading">榜单加载中...</div>
        <!-- HTML 由 renderMjStats() 用固定模板拼接，用户可控字段（昵称等）均已 escapeHtml() 转义 -->
        <!-- eslint-disable-next-line vue/no-v-html -->
        <div v-else class="mj-stats-body" v-html="statsHtml"></div>
      </section>

      <section class="mj-stats-section" aria-label="牌谱数据分析">
        <h3 class="mj-stats-title">牌谱数据分析</h3>
        <div v-if="stats2Loading" class="mj-stats-loading">数据分析加载中...</div>
        <!-- HTML 由 renderMjStats2() 用固定模板拼接，用户可控字段（昵称/番型）均已 escapeHtml() 转义 -->
        <!-- eslint-disable-next-line vue/no-v-html -->
        <div v-else class="mj-stats-body" v-html="stats2Html"></div>
      </section>
    </main>

    <!-- 游戏介绍 -->
    <MahjongModal v-model="introVisible" wide>
      <h3>📖 游戏介绍</h3>
      <div class="text-left space-y-4 mt-4 text-sm text-gray-300">
        <section>
          <h4 class="text-white font-bold mb-1">各地区麻将规则</h4>
          <p><strong>贵阳捉鸡麻将</strong> — 翻鸡定乾坤，冲锋鸡加倍，七对龙七对等多种番型</p>
          <p><strong>重庆换三张</strong> — 开局换三张策略博弈，缺一门翻倍，血战到底</p>
          <p><strong>成都血战麻将</strong> — 血流成河，胡牌后继续打，刮风下雨番型丰富</p>
          <p><strong>广东推倒胡</strong> — 鸡胡平胡皆可胡，自摸加番，马牌翻倍</p>
          <p><strong>北方推倒胡</strong> — 吃碰杠听，点炮包庄，门清算番</p>
        </section>
        <section>
          <h4 class="text-white font-bold mb-1">麻将豆获取方式</h4>
          <p><strong>首次进入</strong> — 每位玩家自动获得 100 豆</p>
          <p><strong>每日签到</strong> — 签到固定获得 50 豆</p>
          <p><strong>累积里程碑奖励</strong> — 当月累计签到满5/10/15/20/25/30天，可领取递增奖励</p>
        </section>
        <section>
          <h4 class="text-white font-bold mb-1">房间类型</h4>
          <p><strong>创建房间（免费）</strong> — 自定义规则，邀请好友免费畅玩</p>
          <p><strong>快速匹配（10豆/局）</strong> — 15秒匹配对手，无人时AI补齐，每局消耗10豆</p>
        </section>
      </div>
    </MahjongModal>

    <!-- 模式选择 -->
    <MahjongModal v-model="modeVisible">
      <h3>选择模式 - {{ selectedRegionName }}</h3>
      <div class="mj-mode-options">
        <button class="mj-mode-btn mj-mode-private" @click="chooseMode('private')">
          <div class="mj-mode-icon">🏠</div>
          <div class="mj-mode-label">创建房间</div>
          <div class="mj-mode-desc">开房：邀请好友免费玩</div>
        </button>
        <button class="mj-mode-btn mj-mode-match" @click="chooseMode('match')">
          <div class="mj-mode-icon">⚡</div>
          <div class="mj-mode-label">快速匹配</div>
          <div class="mj-mode-desc">匹配：10豆/局，15秒无人AI补齐</div>
        </button>
      </div>
    </MahjongModal>

    <!-- 规则配置 -->
    <MahjongModal v-model="ruleVisible" wide>
      <h3>自定义规则</h3>
      <div class="text-left space-y-4 mt-4">
        <div class="mj-rule-section">
          <label>上下鸡规则</label>
          <select v-model="ruleForm.chickenAlgorithm">
            <option value="x+1">翻牌 +1（默认）</option>
            <option value="x-1">翻牌 -1</option>
          </select>
        </div>
        <div class="mj-rule-section">
          <label>幺鸡/八筒倍率</label>
          <select v-model.number="ruleForm.goldenMultiplier">
            <option :value="2">×2</option>
            <option :value="3">×3</option>
          </select>
        </div>
        <div class="mj-rule-section">
          <label>条一/筒一金一倍率</label>
          <select v-model.number="ruleForm.goldenOneMultiplier">
            <option :value="2">×2</option>
            <option :value="3">×3</option>
          </select>
        </div>
        <div class="mj-rule-section">
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input v-model="ruleForm.goldenOneEnabled" type="checkbox" />
            条一、筒一也算金鸡
          </label>
        </div>
        <div class="mj-rule-section">
          <label>基础底分</label>
          <input v-model.number="ruleForm.baseScore" type="number" min="1" step="10" />
        </div>
        <div class="mj-rule-section">
          <label>荒庄罚分</label>
          <input v-model.number="ruleForm.drawPenalty" type="number" min="0" step="10" />
        </div>
        <div class="mj-rule-section">
          <label>启用番型</label>
          <div class="flex flex-wrap gap-4">
            <label v-for="h in handOptions" :key="h.key" class="inline-flex items-center gap-2 cursor-pointer">
              <input v-model="ruleForm.enabledHands[h.key]" type="checkbox" />
              {{ h.label }}
            </label>
          </div>
        </div>
        <div v-if="advancedVisible" class="mj-advanced-panel open">
          <h4>高级设置 · 番数倍率</h4>
          <div class="mj-fan-grid">
            <div v-for="f in fanOptions" :key="f.key" class="mj-fan-item">
              <label>{{ f.label }}</label>
              <input v-model.number="ruleForm.fanMultipliers[f.key]" type="number" min="1" step="1" />
            </div>
          </div>
        </div>
        <div class="flex justify-center gap-3 mt-4">
          <button class="mj-modal-primary" @click="confirmCreatePrivateRoom">创建房间</button>
          <button class="mj-modal-close" @click="ruleVisible = false">取消</button>
          <button class="mj-advanced-toggle" type="button" @click="advancedVisible = !advancedVisible">
            {{ advancedVisible ? '收起' : '高级' }}
          </button>
        </div>
      </div>
    </MahjongModal>

    <!-- 加入房间 -->
    <MahjongModal v-model="joinRoomVisible">
      <h3>加入房间</h3>
      <input
        v-model="joinRoomCode"
        type="text"
        class="mj-join-input"
        placeholder="请输入6位房间号"
        maxlength="6"
        autocomplete="off"
        @input="joinRoomCode = joinRoomCode.toUpperCase()"
      />
      <p v-if="joinRoomError" class="mj-join-error">{{ joinRoomError }}</p>
      <button class="mj-btn-join" @click="doJoinRoom">加入房间</button>
    </MahjongModal>

    <!-- 签到 -->
    <SigninModal v-model="signinVisible" />

    <!-- 好友 -->
    <FriendModal v-model="friendVisible" @update-count="friendCount = $event" />

    <!-- 邀请通知 -->
    <InviteNotify
      v-if="currentInvite"
      :invite="currentInvite"
      :countdown="inviteCountdown"
      @accept="respondInvite('accept')"
      @reject="showRejectReasons"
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
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useMahjongStore } from '@/stores/mahjong'
import type { MahjongInvite } from '@/stores/mahjong'
import { useApi } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'
import MahjongModal from './components/MahjongModal.vue'
import SigninModal from './components/SigninModal.vue'
import FriendModal from './components/FriendModal.vue'
import InviteNotify from './components/InviteNotify.vue'
import '@/styles/game-mahjong.css'

type RegionType = 'guizhou' | 'chongqing' | 'chengdu' | 'guangdong' | 'beifang'
type RoomType = 'private' | 'match'
type ChickenAlgorithm = 'x+1' | 'x-1'
type HandKey = 'qidui' | 'qingYiSe' | 'daDuizi' | 'tianHu'
type FanKey = 'pinghu' | 'qidui' | 'longQidui' | 'haoHuaLongQidui' | 'daDuizi' | 'qingYiSe' | 'qingDaDuizi' | 'tianHu'

interface RegionOption {
  type: RegionType
  name: string
  icon: string
  desc: string
  diff: string
}

interface RuleForm {
  chickenAlgorithm: ChickenAlgorithm
  goldenMultiplier: number
  goldenOneMultiplier: number
  goldenOneEnabled: boolean
  baseScore: number
  drawPenalty: number
  enabledHands: Record<HandKey, boolean>
  fanMultipliers: Record<FanKey, number>
}

interface DailyCount {
  date: string
  count: number
}

interface TopWinner {
  name: string
  count: number
  diff: number
  trend: 'up' | 'down' | 'equal'
}

interface Streak {
  name: string
  count: number
}

interface HotGame {
  winner: string
  fan_type: string
  fan: number
  golden: number
  full_house: number
  time: string
}

interface MjStats {
  daily: DailyCount[]
  topWinners: TopWinner[]
  streaks: Streak[]
  hottest: HotGame[]
}

interface MjSummary {
  total: number
  win_count: number
  avg_fan: number
  self_draw: number
  golden: number
  full_house: number
}

interface WinTypes {
  self_draw: number
  discard: number
}

interface FanTypeCount {
  type: string
  count: number
}

interface MjStats2 {
  summary: MjSummary
  winTypes: WinTypes
  fanTypeDist: FanTypeCount[]
  dailyWin: DailyCount[]
}

type CreateRoomResult =
  | { ok: true; roomId: string }
  | { ok: false; error: string }

const API_BASE = '/mj'
const router = useRouter()
const auth = useAuthStore()
const store = useMahjongStore()
const { get } = useApi()
const toast = useToast()

const regions: RegionOption[] = [
  { type: 'guizhou', name: '贵阳捉鸡麻将', icon: '🐔', desc: '翻鸡定乾坤 · 冲锋鸡加倍 · 七对龙七对', diff: '★★★☆☆' },
  { type: 'chongqing', name: '重庆换三张', icon: '🌶️', desc: '缺一门翻倍 · 换三张策略 · 血战到底', diff: '★★★★★' },
  { type: 'chengdu', name: '成都血战麻将', icon: '🐼', desc: '血流成河 · 胡牌不停 · 刮风下雨', diff: '★★★☆☆' },
  { type: 'guangdong', name: '广东推倒胡', icon: '🦁', desc: '鸡胡平胡 · 自摸加番 · 马牌翻倍', diff: '★★★☆☆' },
  { type: 'beifang', name: '北方推倒胡', icon: '🏮', desc: '吃碰杠听 · 点炮包庄 · 门清算番', diff: '★★★☆☆' }
]

const handOptions: Array<{ key: HandKey; label: string }> = [
  { key: 'qidui', label: '七对' },
  { key: 'qingYiSe', label: '清一色' },
  { key: 'daDuizi', label: '大对子' },
  { key: 'tianHu', label: '天胡' }
]

const fanOptions: Array<{ key: FanKey; label: string }> = [
  { key: 'pinghu', label: '平胡' },
  { key: 'qidui', label: '七对' },
  { key: 'longQidui', label: '龙七对' },
  { key: 'haoHuaLongQidui', label: '豪华龙七对' },
  { key: 'daDuizi', label: '大对子' },
  { key: 'qingYiSe', label: '清一色' },
  { key: 'qingDaDuizi', label: '清大对' },
  { key: 'tianHu', label: '天胡' }
]

const selectedRegion = ref<RegionType | ''>('')
const introVisible = ref<boolean>(false)
const modeVisible = ref<boolean>(false)
const ruleVisible = ref<boolean>(false)
const joinRoomVisible = ref<boolean>(false)
const signinVisible = ref<boolean>(false)
const friendVisible = ref<boolean>(false)
const rejectVisible = ref<boolean>(false)
const advancedVisible = ref<boolean>(false)
const joinRoomCode = ref<string>('')
const joinRoomError = ref<string>('')
const friendCount = ref<number>(0)
const statsLoading = ref<boolean>(true)
const statsHtml = ref<string>('')
const stats2Loading = ref<boolean>(true)
const stats2Html = ref<string>('')

const currentInvite = computed<MahjongInvite | null>(() => store.currentInvite)
const inviteCountdown = computed<number>(() => store.inviteCountdown)
const beansText = computed<string | number>(() => (store.beans == null ? '--' : store.beans))
const displayName = computed<string>(() => auth.user?.nickname || auth.user?.username || '玩家')
const selectedRegionName = computed<string>(() => regions.find((r) => r.type === selectedRegion.value)?.name || '')

const ruleForm = ref<RuleForm>({
  chickenAlgorithm: 'x+1',
  goldenMultiplier: 2,
  goldenOneMultiplier: 2,
  goldenOneEnabled: true,
  baseScore: 100,
  drawPenalty: 100,
  enabledHands: { qidui: true, qingYiSe: true, daDuizi: true, tianHu: true },
  fanMultipliers: { pinghu: 1, qidui: 4, longQidui: 6, haoHuaLongQidui: 8, daDuizi: 4, qingYiSe: 6, qingDaDuizi: 8, tianHu: 20 }
})

const rejectReasons = ['有点忙，下次再玩', '现在不太方便', '下次一定！', '不想玩', '不会玩', '先不玩了']

let invitePollTimer: number | null = null

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function readString(value: unknown): string {
  return typeof value === 'string' ? value : ''
}

function readNumber(value: unknown): number {
  return typeof value === 'number' && Number.isFinite(value) ? value : 0
}

function parseArray<T>(value: unknown, parseItem: (_item: unknown) => T | null): T[] {
  if (!Array.isArray(value)) return []
  const result: T[] = []
  for (const item of value) {
    const parsed = parseItem(item)
    if (parsed !== null) result.push(parsed)
  }
  return result
}

function parseCreateRoomResult(value: unknown): CreateRoomResult {
  if (!isRecord(value)) return { ok: false, error: '' }
  if (value.ok !== true) {
    return { ok: false, error: readString(value.error) }
  }
  if (typeof value.room_id !== 'string') return { ok: false, error: '' }
  return { ok: true, roomId: value.room_id }
}

function parseInvite(value: unknown): MahjongInvite | null {
  if (!isRecord(value)) return null
  return {
    ...value,
    id: typeof value.id === 'number' || typeof value.id === 'string' ? value.id : undefined,
    invite_id: typeof value.invite_id === 'number' || typeof value.invite_id === 'string' ? value.invite_id : undefined,
    room_id: typeof value.room_id === 'string' ? value.room_id : undefined,
    roomId: typeof value.roomId === 'string' ? value.roomId : undefined,
    remaining_seconds:
      typeof value.remaining_seconds === 'number' && Number.isFinite(value.remaining_seconds)
        ? value.remaining_seconds
        : undefined
  }
}

function unwrapApiData(value: unknown): unknown {
  return isRecord(value) && value.data ? value.data : value
}

function parseDailyCount(value: unknown): DailyCount | null {
  if (!isRecord(value)) return null
  return { date: readString(value.date), count: readNumber(value.count) }
}

function parseTopWinner(value: unknown): TopWinner | null {
  if (!isRecord(value)) return null
  const trend = value.trend === 'up' || value.trend === 'down' || value.trend === 'equal'
    ? value.trend
    : 'equal'
  return {
    name: readString(value.name),
    count: readNumber(value.count),
    diff: readNumber(value.diff),
    trend
  }
}

function parseStreak(value: unknown): Streak | null {
  if (!isRecord(value)) return null
  return { name: readString(value.name), count: readNumber(value.count) }
}

function parseHotGame(value: unknown): HotGame | null {
  if (!isRecord(value)) return null
  return {
    winner: readString(value.winner),
    fan_type: readString(value.fan_type),
    fan: readNumber(value.fan),
    golden: readNumber(value.golden),
    full_house: readNumber(value.full_house),
    time: readString(value.time)
  }
}

function parseFanTypeCount(value: unknown): FanTypeCount | null {
  if (!isRecord(value)) return null
  return { type: readString(value.type), count: readNumber(value.count) }
}

function parseMjStats(value: unknown): MjStats | null {
  if (!isRecord(value) || value.ok !== true) return null
  return {
    daily: parseArray(value.daily, parseDailyCount),
    topWinners: parseArray(value.topWinners, parseTopWinner),
    streaks: parseArray(value.streaks, parseStreak),
    hottest: parseArray(value.hottest, parseHotGame)
  }
}

function parseMjStats2(value: unknown): MjStats2 | null {
  if (!isRecord(value) || value.ok !== true) return null
  const summary = isRecord(value.summary) ? value.summary : {}
  const winTypes = isRecord(value.winTypes) ? value.winTypes : {}
  return {
    summary: {
      total: readNumber(summary.total),
      win_count: readNumber(summary.win_count),
      avg_fan: readNumber(summary.avg_fan),
      self_draw: readNumber(summary.self_draw),
      golden: readNumber(summary.golden),
      full_house: readNumber(summary.full_house)
    },
    winTypes: {
      self_draw: readNumber(winTypes.self_draw),
      discard: readNumber(winTypes.discard)
    },
    fanTypeDist: parseArray(value.fanTypeDist, parseFanTypeCount),
    dailyWin: parseArray(value.dailyWin, parseDailyCount)
  }
}

function selectRegion(type: RegionType): void {
  selectedRegion.value = type
  modeVisible.value = true
}

function chooseMode(mode: RoomType): void {
  modeVisible.value = false
  if (mode === 'private') {
    ruleVisible.value = true
  } else {
    createMatchRoom()
  }
}

async function createRoom(roomType: RoomType, settings: Record<string, unknown>): Promise<void> {
  const response: unknown = await store.createRoom(selectedRegion.value, roomType, settings)
  const res = parseCreateRoomResult(response)
  if (!res.ok) {
    toast.error(res.error || '创建房间失败')
    return
  }
  router.push(`/games/mahjong/room/${res.roomId}?type=${selectedRegion.value}${roomType === 'match' ? '&mode=match' : ''}`)
}

async function createMatchRoom(): Promise<void> {
  await createRoom('match', { chickenAlgorithm: 'x+1' })
}

async function confirmCreatePrivateRoom(): Promise<void> {
  if (!ruleForm.value.baseScore || ruleForm.value.baseScore < 1) {
    toast.warning('基础底分至少为 1')
    return
  }
  if (ruleForm.value.drawPenalty < 0) {
    toast.warning('荒庄罚分不能为负数')
    return
  }
  const settings = {
    chickenAlgorithm: ruleForm.value.chickenAlgorithm,
    baseScore: ruleForm.value.baseScore,
    draw: { basePenalty: ruleForm.value.drawPenalty },
    enabledHands: { ...ruleForm.value.enabledHands },
    chicken: {
      algorithm: ruleForm.value.chickenAlgorithm,
      flipAt: 'on_hu',
      goldenMultiplier: ruleForm.value.goldenMultiplier,
      goldenOneEnabled: ruleForm.value.goldenOneEnabled,
      goldenOneMultiplier: ruleForm.value.goldenOneMultiplier
    },
    fanMultipliers: { ...ruleForm.value.fanMultipliers }
  }
  ruleVisible.value = false
  await createRoom('private', settings)
}

async function doJoinRoom(): Promise<void> {
  joinRoomError.value = ''
  const code = joinRoomCode.value.trim()
  if (!code || code.length !== 6) {
    joinRoomError.value = '请输入6位房间号'
    return
  }
  const response: unknown = await store.joinRoom(code)
  const data = isRecord(response) ? response : null
  if (!data || data.ok !== true) {
    const message = data && typeof data.error === 'string' ? data.error : ''
    joinRoomError.value = message || '加入失败'
    return
  }
  joinRoomVisible.value = false
  router.push(`/games/mahjong/room/${code}?type=guizhou`)
}

function openSignin(): void {
  signinVisible.value = true
}

function openFriendModal(): void {
  friendVisible.value = true
}

function showRejectReasons(): void {
  rejectVisible.value = true
}

async function respondInvite(response: string, reason?: string): Promise<void> {
  rejectVisible.value = false
  await store.respondInvite(response, reason)
}

async function loadUserInfo(): Promise<void> {
  await auth.checkSession()
  await store.loadBeans()
}

async function loadFriendCount(): Promise<void> {
  const response: unknown = await store.loadFriends()
  if (!isRecord(response) || response.ok !== true || !Array.isArray(response.friends)) return
  friendCount.value = response.friends.length
}

async function checkInvites(): Promise<void> {
  if (currentInvite.value) return
  const response: unknown = await store.checkInvites()
  if (!isRecord(response) || response.ok !== true || !Array.isArray(response.invites)) return
  const invite = parseInvite(response.invites[0])
  if (invite) store.showInviteNotify(invite)
}

async function loadMjStats(): Promise<void> {
  statsLoading.value = true
  try {
    const response: unknown = await get(`${API_BASE}/stats.php?days=7`)
    const data = parseMjStats(unwrapApiData(response))
    if (!data) {
      statsHtml.value = '<p class="mj-stats-empty">榜单暂不可用</p>'
      return
    }
    statsHtml.value = renderMjStats(data)
  } catch {
    statsHtml.value = '<p class="mj-stats-empty">榜单加载失败</p>'
  } finally {
    statsLoading.value = false
  }
}

async function loadMjStats2(): Promise<void> {
  stats2Loading.value = true
  try {
    const response: unknown = await get(`${API_BASE}/stats2.php?days=30`)
    const data = parseMjStats2(unwrapApiData(response))
    if (!data) {
      stats2Html.value = '<p class="mj-stats-empty">分析暂不可用</p>'
      return
    }
    stats2Html.value = renderMjStats2(data)
  } catch {
    stats2Html.value = '<p class="mj-stats-empty">分析加载失败</p>'
  } finally {
    stats2Loading.value = false
  }
}

function renderMjStats(data: MjStats): string {
  let html = ''
  const daily = data.daily || []
  let maxC = 1
  daily.forEach((d) => { if (d.count > maxC) maxC = d.count })
  const W = 600, H = 130, padL = 8, padR = 8, padT = 14, padB = 20
  const iw = W - padL - padR, ih = H - padT - padB
  const pts = daily.map((d, i) => {
    const x = padL + (daily.length === 1 ? iw / 2 : (iw * i) / (daily.length - 1))
    const y = padT + ih - (ih * d.count / maxC)
    return `${x.toFixed(1)},${y.toFixed(1)}`
  })
  // SVG path 必须以 M 起点：左下角 → 沿线数据点 → 右下角闭合
  const area = pts.length ? `M${padL},${padT + ih} L${pts.join(' L')} L${padL + iw},${padT + ih} Z` : ''
  html += '<div class="mj-stat-card mj-trend-card">'
  html += '<h4>近7天胡牌趋势</h4>'
  html += `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="近7天每日胡牌次数趋势图" class="mj-trend-svg">`
  html += '<defs><linearGradient id="mjTrendFill" x1="0" y1="0" x2="0" y2="1">'
  html += '<stop offset="0%" stop-color="rgba(255,156,60,0.35)"/><stop offset="100%" stop-color="rgba(255,156,60,0.02)"/></linearGradient></defs>'
  if (area) html += `<path d="${area}" fill="url(#mjTrendFill)"/>`
  if (pts.length) html += `<polyline points="${pts.join(' ')}" fill="none" stroke="#ff9c3c" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>`
  daily.forEach((d, i) => {
    const x = padL + (daily.length === 1 ? iw / 2 : (iw * i) / (daily.length - 1))
    const y = padT + ih - (ih * d.count / maxC)
    html += `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="3.2" fill="#ff9c3c"/>`
    html += `<text x="${x.toFixed(1)}" y="${H - 6}" text-anchor="middle" font-size="10" fill="#aaa">${d.date.slice(5)}</text>`
  })
  html += '</svg></div>'

  if (data.topWinners?.length) {
    html += '<div class="mj-stat-card"><h4>胡牌榜 TOP10</h4><ol class="mj-rank-list">'
    data.topWinners.forEach((w) => {
      const arrow = w.trend === 'up' ? `<span class="mj-trend-up">▲ +${w.diff}</span>` : (w.trend === 'down' ? `<span class="mj-trend-down">▼ ${w.diff}</span>` : '<span class="mj-trend-eq">— 0</span>')
      html += `<li><span class="mj-rank-name">${escapeHtml(w.name)}</span><span class="mj-rank-count">${w.count} 胡</span>${arrow}</li>`
    })
    html += '</ol></div>'
  }

  if (data.streaks?.length) {
    html += '<div class="mj-stat-card"><h4>连庄纪录</h4><ul class="mj-streak-list">'
    data.streaks.forEach((s) => {
      html += `<li><span class="mj-rank-name">${escapeHtml(s.name)}</span><span class="mj-streak-count">连庄 ${s.count} 局</span></li>`
    })
    html += '</ul></div>'
  }

  if (data.hottest?.length) {
    html += '<div class="mj-stat-card"><h4>最热牌局</h4><ul class="mj-hot-list">'
    data.hottest.forEach((h) => {
      const tag = h.full_house ? '· 满堂红' : (h.golden ? '· 金鸡' : '')
      html += `<li><span class="mj-rank-name">${escapeHtml(h.winner)}</span><span class="mj-hot-fan">${escapeHtml(h.fan_type || '胡牌')} ${h.fan}番${tag}</span><span class="mj-hot-time">${h.time.slice(5, 16)}</span></li>`
    })
    html += '</ul></div>'
  }

  if (!html) html = '<p class="mj-stats-empty">本周暂无战绩数据</p>'
  return html
}

function renderMjStats2(data: MjStats2): string {
  let html = ''
  const s = data.summary
  html += '<div class="mj-stat-summary">'
  html += `<div class="mj-stat-summary-item"><div class="mj-stat-summary-num">${s.total || 0}</div><div class="mj-stat-summary-label">总牌局</div></div>`
  html += `<div class="mj-stat-summary-item"><div class="mj-stat-summary-num">${s.win_count || 0}</div><div class="mj-stat-summary-label">胡牌局</div></div>`
  html += `<div class="mj-stat-summary-item"><div class="mj-stat-summary-num">${s.avg_fan || 0}</div><div class="mj-stat-summary-label">平均番数</div></div>`
  html += `<div class="mj-stat-summary-item"><div class="mj-stat-summary-num">${s.self_draw || 0}</div><div class="mj-stat-summary-label">自摸次数</div></div>`
  html += '</div>'

  const wt = data.winTypes || { self_draw: 0, discard: 0 }
  const wTotal = wt.self_draw + wt.discard
  if (wTotal > 0) {
    const pSelf = Math.round(wt.self_draw / wTotal * 100)
    const pDisc = 100 - pSelf
    const r = 42, c = 2 * Math.PI * r
    const arcSelf = (pSelf / 100) * c
    const arcDisc = (pDisc / 100) * c
    html += '<div class="mj-stat-card"><h4>和牌类型分布（近30天）</h4>'
    html += '<div class="mj-donut-wrap">'
    html += `<svg viewBox="0 0 120 120" width="120" height="120" role="img" aria-label="和牌类型分布环形图">`
    html += `<circle cx="60" cy="60" r="${r}" fill="none" stroke="#eee" stroke-width="14"/>`
    html += `<circle cx="60" cy="60" r="${r}" fill="none" stroke="#ff9c3c" stroke-width="14" stroke-dasharray="${arcSelf.toFixed(1)} ${c.toFixed(1)}" stroke-linecap="round" transform="rotate(-90 60 60)"/>`
    html += `<circle cx="60" cy="60" r="${r}" fill="none" stroke="#7aa5d6" stroke-width="14" stroke-dasharray="${arcDisc.toFixed(1)} ${c.toFixed(1)}" stroke-linecap="round" transform="rotate(${pSelf / 100 * 360 - 90} 60 60)"/>`
    html += `<text x="60" y="64" text-anchor="middle" font-size="16" font-weight="bold" fill="#333">${wTotal}</text>`
    html += '</svg>'
    html += '<div class="mj-donut-legend">'
    html += `<div><span class="mj-legend-dot" style="background:#ff9c3c"></span>自摸 ${wt.self_draw}（${pSelf}%）</div>`
    html += `<div><span class="mj-legend-dot" style="background:#7aa5d6"></span>点炮/其他 ${wt.discard}（${pDisc}%）</div>`
    html += '</div></div></div>'
  }

  if (data.fanTypeDist?.length) {
    let maxF = 1
    data.fanTypeDist.forEach((f) => { if (f.count > maxF) maxF = f.count })
    html += '<div class="mj-stat-card"><h4>番型分布 TOP8</h4><div class="mj-bar-chart">'
    data.fanTypeDist.forEach((f) => {
      const w = Math.round(f.count / maxF * 100)
      html += `<div class="mj-bar-row"><span class="mj-bar-label">${escapeHtml(f.type)}</span><div class="mj-bar-track"><div class="mj-bar-fill" style="width:${w}%">${f.count}</div></div></div>`
    })
    html += '</div></div>'
  }

  const daily = data.dailyWin || []
  let maxC = 1
  daily.forEach((d) => { if (d.count > maxC) maxC = d.count })
  const W = 600, H = 130, padL = 8, padR = 8, padT = 14, padB = 20
  const iw = W - padL - padR, ih = H - padT - padB
  const pts = daily.map((d, i) => {
    const x = padL + (daily.length === 1 ? iw / 2 : (iw * i) / (daily.length - 1))
    const y = padT + ih - (ih * d.count / maxC)
    return `${x.toFixed(1)},${y.toFixed(1)}`
  })
  // SVG path 必须以 M 起点：左下角 → 沿线数据点 → 右下角闭合
  const area = pts.length ? `M${padL},${padT + ih} L${pts.join(' L')} L${padL + iw},${padT + ih} Z` : ''
  html += '<div class="mj-stat-card"><h4>近30天每日胡牌趋势</h4>'
  html += `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="近30天每日胡牌次数趋势图" class="mj-trend-svg">`
  html += '<defs><linearGradient id="mjTrendFill2" x1="0" y1="0" x2="0" y2="1">'
  html += '<stop offset="0%" stop-color="rgba(122,165,214,0.35)"/><stop offset="100%" stop-color="rgba(122,165,214,0.02)"/></linearGradient></defs>'
  if (area) html += `<path d="${area}" fill="url(#mjTrendFill2)"/>`
  if (pts.length) html += `<polyline points="${pts.join(' ')}" fill="none" stroke="#7aa5d6" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>`
  daily.forEach((d, i) => {
    const x = padL + (daily.length === 1 ? iw / 2 : (iw * i) / (daily.length - 1))
    const y = padT + ih - (ih * d.count / maxC)
    html += `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="3" fill="#7aa5d6"/>`
    if (i % 5 === 0) html += `<text x="${x.toFixed(1)}" y="${H - 6}" text-anchor="middle" font-size="10" fill="#aaa">${d.date.slice(5)}</text>`
  })
  html += '</svg></div>'

  if (!html) html = '<p class="mj-stats-empty">暂无牌谱数据</p>'
  return html
}

function escapeHtml(str: unknown): string {
  const entities: Record<string, string> = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }
  return String(str == null ? '' : str).replace(/[&<>"']/g, (c) => entities[c] ?? c)
}

onMounted(() => {
  loadUserInfo()
  loadFriendCount()
  loadMjStats()
  loadMjStats2()
  checkInvites()
  invitePollTimer = window.setInterval(checkInvites, 3000)
})

onUnmounted(() => {
  if (invitePollTimer) window.clearInterval(invitePollTimer)
})
</script>
