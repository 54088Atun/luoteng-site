<template>
  <div
    v-if="!isAssistantPage"
    class="chatbot"
    :class="{ 'chatbot--above-composer': isAssistantPage && !open }"
    :style="fabStyle"
  >
    <transition name="chat-panel">
      <div v-if="open" class="chat-panel" role="dialog" aria-label="AI 导览智能体 小筒">
        <div class="chat-header">
          <div class="chat-title">
            <!-- 与悬浮球同一形象（团子本体），复用 pet__ 系列的形状与配色，
                 避免「外面是团子、里面是麻将牌」两套形象对不上 -->
            <span class="chat-avatar" aria-hidden="true">
              <svg class="avatar-pet" viewBox="0 0 120 116">
                <path class="pet__blob" d="M60 22 C92 22 110 42 110 68 C110 96 88 110 60 110 C32 110 10 96 10 68 C10 42 28 22 60 22 Z" />
                <path class="avatar-pet__smile" d="M51 84 Q60 91 69 84" />
                <g class="pet__blink">
                  <circle class="pet__pupil" cx="44" cy="64" r="7" />
                  <circle class="pet__pupil" cx="76" cy="64" r="7" />
                  <circle class="pet__shine" cx="41.6" cy="61.6" r="2.4" />
                  <circle class="pet__shine" cx="73.6" cy="61.6" r="2.4" />
                </g>
              </svg>
            </span>
            <div>
              <div class="chat-name">小筒</div>
              <div class="chat-status">{{ status }}</div>
            </div>
          </div>
          <div class="chat-head-actions">
            <router-link
              to="/assistant"
              class="chat-expand"
              title="打开完整助手页（支持素材卡与执行轨迹）"
              @click="open = false"
            >全屏</router-link>
            <button class="chat-close" aria-label="关闭" @click="open = false">×</button>
          </div>
        </div>

        <div class="chat-body-wrap">
          <div ref="bodyRef" class="chat-body" @scroll="onBodyScroll">
          <div v-for="(m, i) in messages" :key="i" class="msg-row" :class="m.role">
            <div class="msg-col">
              <AiThinkingTrace
                v-if="m.steps && m.steps.length"
                :steps="m.steps"
                :active="m.streaming"
              />
              <div class="msg-bubble">
                <template v-if="m.role === 'user'">
                  <span class="msg-text">{{ m.content }}</span>
                </template>
                <template v-else>
                  <span v-if="m.streaming && !m.content && !(m.steps && m.steps.length)" class="typing">
                    <span></span><span></span><span></span>
                  </span>
                  <AiStreamText v-else :text="m.content" :streaming="m.streaming" />
                  <span v-if="m.stopped && !m.failed" class="msg-flag">已停止生成</span>
                  <!-- 错误边界：失败/空停止时给「重试」入口，而不是只留一句报错 -->
                  <button
                    v-if="m.failed && !m.streaming"
                    type="button"
                    class="btn-retry"
                    :disabled="busy"
                    @click="retry(m)"
                  >
                    <span aria-hidden="true">↻</span> 重试
                  </button>
                  <!-- 合规：仅模型生成内容挂 AI 标识；FAQ 兜底为人工撰写文案，不挂 -->
                  <AiGeneratedBadge v-if="m.ai" variant="block" note="回复" />
                </template>
              </div>
              <!-- P1-11 生成式 UI：把工具结果渲染成卡片/列表（而非纯文本） -->
              <AiUiBlocks v-if="m.ui && m.ui.length" :blocks="m.ui" />
              <!-- P0-7 检索溯源：回答依据（作品/公告），可点击跳转 -->
              <AiSourceList v-if="m.sources && m.sources.length" :sources="m.sources" />
            </div>
          </div>

          <div v-if="messages.length <= 1" class="quick-asks">
            <button v-for="q in quickQuestions" :key="q" class="quick-chip" @click="send(q)">
              {{ q }}
            </button>
          </div>
          </div>
          <!-- 用户上滑查看历史时暂停跟随：出现「回到最新」，避免正文被自动滚动拽走 -->
          <button v-if="!following" type="button" class="jump-latest" @click="jumpToLatest">
            <span aria-hidden="true">↓</span> 回到最新
          </button>
        </div>

        <!-- P1-12 多模态输入：拖拽 / 粘贴 / 选择图片提问（图片**仅在端侧分析，不上传**） -->
        <div v-if="attached" class="attach-row">
          <img :src="attached.preview" alt="" class="attach-thumb" />
          <div class="attach-meta">
            <p class="attach-name">{{ attached.name }}</p>
            <p class="attach-note">{{ attachNote }}</p>
          </div>
          <button type="button" class="attach-remove" aria-label="移除图片" @click="removeAttach">×</button>
        </div>

        <form class="chat-input" @submit.prevent="onSend" @dragover.prevent @drop.prevent="onDrop">
          <button
            v-if="voiceSupported"
            type="button"
            class="btn-mic"
            :class="{ 'is-listening': voiceListening }"
            :aria-pressed="voiceListening"
            :aria-label="voiceListening ? '停止语音输入' : '语音输入'"
            :disabled="busy"
            @click="onVoice"
          >
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="9" y="2" width="6" height="12" rx="3" />
              <path d="M5 10a7 7 0 0 0 14 0" />
              <line x1="12" y1="19" x2="12" y2="22" />
            </svg>
          </button>
          <button v-if="!busy" type="button" class="btn-img" aria-label="选择图片提问" @click="pickImage">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="3" y="3" width="18" height="18" rx="2" />
              <circle cx="8.5" cy="8.5" r="1.5" />
              <path d="m21 15-5-5L5 21" />
            </svg>
          </button>
          <input
            v-model="draft"
            type="text"
            placeholder="问问小筒…（可拖入图片）"
            maxlength="500"
            :disabled="busy"
            @paste="onPaste"
          />
          <input
            ref="fileInput"
            class="file-hidden"
            type="file"
            accept="image/*"
            @change="onFileChange"
          />
          <button v-if="busy" type="button" class="btn-stop" aria-label="停止生成" @click="stop">
            <span aria-hidden="true">■</span>
          </button>
          <button v-else type="submit" :disabled="!draft.trim() && !attached" aria-label="发送">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M22 2 11 13" /><path d="M22 2 15 22l-4-9-9-4 20-7z" />
            </svg>
          </button>
        </form>

        <!-- 读屏播报只在粗粒度里程碑上更新：逐字更新 live region 会念个不停 -->
        <p class="sr-only" role="status" aria-live="polite">{{ announce }}</p>
      </div>
    </transition>

    <!-- P0-32 悬浮球 = 小筒本体（拟态软 UI）。
         本体是不规则团子，故按钮本身透明无边框，视觉形状完全由 SVG 承担；
         可拖动、位置本地记忆等既有能力全部保留。 -->
    <button
      class="chat-pet"
      :class="[`is-${petState}`, { 'is-dragging': fabDragging }]"
      :aria-label="open ? '关闭与小筒的对话（可拖动）' : '打开与小筒的对话（可拖动）'"
      @click="onFabClick"
      @pointerdown="onFabDown"
      @pointermove="onPetMove"
      @pointerup="onFabUp"
      @pointercancel="onFabUp"
      @pointerenter="onPetEnter"
      @pointerleave="onPetLeave"
    >
      <svg class="pet" viewBox="0 0 120 116" aria-hidden="true">
        <g ref="leanRef" class="pet__lean">
          <!-- mood：状态驱动的静态形变（如困惑歪头），夹在 JS 探头与动画层之间 -->
          <g class="pet__mood">
            <g class="pet__form">
              <g class="pet__volume">
                <path class="pet__blob" d="M60 22 C92 22 110 42 110 68 C110 96 88 110 60 110 C32 110 10 96 10 68 C10 42 28 22 60 22 Z" />
              </g>
              <circle class="pet__cheek" cx="30" cy="84" r="6.5" />
              <circle class="pet__cheek" cx="90" cy="84" r="6.5" />
              <!-- 眼：常态（会跟随、会眨） -->
              <g class="pet__look">
                <g ref="gazeRef" class="pet__gaze">
                  <g class="pet__blink">
                    <circle class="pet__pupil" cx="44" cy="64" r="7" />
                    <circle class="pet__pupil" cx="76" cy="64" r="7" />
                    <circle class="pet__shine" cx="41.6" cy="61.6" r="2.4" />
                    <circle class="pet__shine" cx="73.6" cy="61.6" r="2.4" />
                  </g>
                </g>
              </g>
              <!-- 眼：开心 ^^ -->
              <g class="pet__arcs">
                <path d="M36 66 Q44 56 52 66" />
                <path d="M68 66 Q76 56 84 66" />
              </g>
              <!-- 眼：惊讶（瞳孔放大） -->
              <g class="pet__eyes-wide">
                <circle class="pet__pupil" cx="44" cy="64" r="9.5" />
                <circle class="pet__pupil" cx="76" cy="64" r="9.5" />
                <circle class="pet__shine" cx="41" cy="60.5" r="2.6" />
                <circle class="pet__shine" cx="73" cy="60.5" r="2.6" />
              </g>
              <!-- 眼：出错（下弯闭眼 + 皱眉） -->
              <g class="pet__eyes-sad">
                <path d="M36 59 Q44 68 52 59" />
                <path d="M68 59 Q76 68 84 59" />
                <path d="M34 47 L52 53" />
                <path d="M86 47 L68 53" />
              </g>
              <!-- 眼：打盹（平闭） -->
              <g class="pet__eyes-shut">
                <path d="M37 64 L51 64" />
                <path d="M69 64 L83 64" />
              </g>
              <path class="pet__mouth pet__mouth--idle" d="M51 84 Q60 91 69 84" />
              <ellipse class="pet__mouth pet__mouth--speak" cx="60" cy="86" rx="5.5" ry="4" />
              <path class="pet__mouth pet__mouth--happy" d="M48 83 Q60 97 72 83" />
              <path class="pet__mouth pet__mouth--flat" d="M50 87 L70 87" />
              <circle class="pet__mouth pet__mouth--o" cx="60" cy="87" r="3.4" />
              <g class="pet__dots">
                <circle cx="42" cy="10" r="4" />
                <circle cx="60" cy="10" r="4" />
                <circle cx="78" cy="10" r="4" />
              </g>
              <!-- 符号：困惑 ? / 打盹 z z -->
              <g class="pet__marks">
                <text class="pet__mark pet__mark--q" x="98" y="32">?</text>
                <text class="pet__mark pet__mark--z1" x="92" y="34">z</text>
                <text class="pet__mark pet__mark--z2" x="102" y="22">z</text>
              </g>
            </g>
          </g>
        </g>
      </svg>
      <!-- 打开时给一个关闭暗示；宠物本体即开关，故这里不需要独立按钮 -->
      <span v-if="open" class="pet-close" aria-hidden="true">×</span>
    </button>
  </div>
</template>

<script setup lang="ts">
/**
 * AI 导览 Agent 小筒（P1-13 已 TS 化）
 *
 * 本组件是 AI 交互的主门面：会话 / 流式 / 思考轨迹 / 检索溯源 / 生成式 UI /
 * 多模态输入 / 语音 / 悬浮球拖动都集中在此。
 *
 * 类型边界（迁移时踩到的两处，值得记住）：
 *   1. store 的 `AiSessionMessage` 有意保持宽松（`{role, content, [extra]: unknown}`，
 *      「元素结构由消费方定义」），故本文件在消费侧收紧为 `ChatMessage`；
 *   2. SSE 回调载荷是 `Record<string, unknown>`，赋给具体字段前一律 `String()/Number()` 收窄，
 *      否则 `unknown` 不能直接写进有类型的字段。
 */
import { ref, reactive, computed, nextTick, watch, onMounted, onBeforeUnmount } from 'vue'
import type { Ref } from 'vue'
import { useRoute } from 'vue-router'
import { storeToRefs } from 'pinia'
import { useApi } from '@/composables/useApi'
import { chatSessionId } from '@/composables/useAi'
import { useAiSessionStore } from '@/stores/aiSession'
import type { AiSessionMessage, AiStreamResult } from '@/stores/aiSession'
import { useVoiceInput } from '@/composables/useVoiceInput'
import { analyzeImageFile } from '@/utils/imageLocalCheck'
import type { AiSource, AiTraceStep, AiUiBlock } from '@/types/ai'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'
import AiSourceList from '@/components/AiSourceList.vue'
import AiUiBlocks from '@/components/AiUiBlocks.vue'
import AiStreamText from '@/components/AiStreamText.vue'
import AiThinkingTrace from '@/components/AiThinkingTrace.vue'

const { post } = useApi()
// P1-15：AI 会话 / 流式状态机 / 错误边界统一由 store 持有（此前散落在本组件内）
const ai = useAiSessionStore()

/** 本组件消费的消息形状（store 侧有意宽松，故在消费侧收紧） */
interface ChatMessage extends AiSessionMessage {
  /** 该条回复是否由模型生成；欢迎语与 FAQ 兜底属人工撰写，不挂 AI 标识 */
  ai: boolean
  /**
   * 收尾帧 fallback=true：走的是关键词 FAQ 兜底，等于「这次没答上来」。
   * 宠物据此显示「困惑」表情，注意它和 ai=false 不是一回事：
   * 欢迎语也是 ai=false，但那是人工撰写、不是答不上来。
   */
  fallback: boolean
  steps: AiTraceStep[]
  sources: AiSource[]
  ui: AiUiBlock[]
  streaming: boolean
  stopped: boolean
  failed: boolean
}

/** 端侧图片分析结果：直接取 P0-15 `imageLocalCheck` 的真实返回类型，避免重复定义 */
type ImageAnalysis = Awaited<ReturnType<typeof analyzeImageFile>>

interface ChatAttachment {
  name: string
  preview: string
  local: ImageAnalysis | null
}

// 必须走 storeToRefs：直接写 `const busy = ai.busy` 只会快照一个布尔值，之后不再响应。
const { busy, messages: rawMessages } = storeToRefs(ai)
// `messages` 在 store 里是已解包的数组（Pinia 解包 state ref），元素结构由消费方定义，
// 故此处按本组件的 `ChatMessage` 收紧；其余代码与模板照旧用 `messages.value`。
const messages = rawMessages as unknown as Ref<ChatMessage[]>

// P0-9 语音输入（Web Speech API）：零后端成本；不支持的浏览器自动隐藏入口
const {
  supported: voiceSupported,
  listening: voiceListening,
  error: voiceError,
  toggle: toggleVoice,
  stop: stopVoice
} = useVoiceInput('zh-CN')

watch(voiceError, (msg) => {
  if (msg) setStatus(msg, msg)
})

function onVoice() {
  toggleVoice(draft.value, (text) => {
    draft.value = text.slice(0, 500)
  })
}

const WELCOME = '你好呀！我是小筒，陆筒分享自主研发的 AI 导览智能体。想了解作品、小游戏，还是怎么登录？随时问我～'
const IDLE_STATUS = '许可顾问 · 在线'

const open = ref(false)
const draft = ref('')

/* ---- P1-12 多模态输入：拖拽 / 粘贴 / 选择图片提问 ----
 * 边界（重要）：图片只在端侧分析（尺寸 / 比例 / 清晰度，复用 P0-15 的 imageLocalCheck），
 * 图片本身不上传；分析结论作为「线索」并入提问文字。
 * 注：站内另有独立的图片理解链路（后台投稿审核 P0-8，多模态直读作品图片），与本处「提问附图」不是同一条路。
 *     2026-10-15 实测站内 deepseek 通道本身具备多模态能力，故这里不再用「本站未接视觉供应商」作理由，
 *     本处不上传是产品选择（端侧预检即可满足诉求），而非能力缺失。
 */
const attached = ref<ChatAttachment | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const attachChecking = ref(false)

const attachNote = computed(() => {
  if (attachChecking.value) return '端侧分析中…'
  const d = attached.value?.local
  if (!d) return '仅在本机分析，不上传'
  const sharp = d.level === 'ok' ? '清晰度正常' : '清晰度偏低'
  return `${d.width}×${d.height} · ${sharp} · （仅本机分析，不上传）`
})
// 正在生成中（禁用输入 + 显示「停止生成」）：busy 由上方 storeToRefs 提供
// 头部状态行
const status = ref(IDLE_STATUS)
// 读屏播报（与头部状态行分开，避免同一句话被念两遍）
const announce = ref('')
const bodyRef = ref<HTMLElement | null>(null)
// 是否跟随自动滚动到底：用户上滑查看历史时置 false，暂停跟随
const following = ref(true)

// 当前流式请求句柄由 aiSession store 持有（「停止生成」走 ai.cancel()）
let stepSeq = 0
// 步骤计时基准：记录上一步开始的时刻，用于换算「步骤耗时」（P0-29②）
let stepClockAt = 0

function newMsg(role: 'user' | 'assistant', content: string, extra: Partial<ChatMessage> = {}): ChatMessage {
  return {
    role,
    content,
    // ai=true 表示该条回复由模型生成；欢迎语与 FAQ 兜底均属人工撰写，不挂 AI 标识
    ai: false,
    // FAQ 兜底标记（收尾帧下发），宠物据此判断「这次没答上来」
    fallback: false,
    steps: [],
    // P0-7 检索溯源：本条回答的依据（作品/公告），随收尾帧下发
    sources: [],
    // P1-11 生成式 UI：结构化块（作品卡片/热度榜/公告列表），随收尾帧下发
    ui: [],
    streaming: false,
    stopped: false,
    // 失败可重试（错误边界：给出可操作的重试入口，而非只显示一句报错）
    failed: false,
    ...extra
  }
}

// 会话消息由 store 持有（P1-15）；先播种欢迎语
ai.clearMessages(newMsg('assistant', WELCOME))

const quickQuestions = [
  '这张图能商用吗？',
  'CC0 和 CC BY 有什么区别？',
  '引用格式怎么写？',
  '商用被投诉了怎么办？'
]

function setStatus(text: string, say?: string): void {
  status.value = text
  // say 省略表示只改头部文案，不重复播报
  if (say !== undefined) announce.value = say
}

function toggle() {
  open.value = !open.value
  // 打开面板时强制回到最新（此前可能因上滑处于暂停跟随态）
  if (open.value) {
    following.value = true
    scrollToBottom(true)
  }
  // 开关面板也算「有人在」：开着时取消打盹，关掉时重新计时
  pokePet()
}

/* ---- 悬浮球可拖动（默认右下角，可拖到任意位置，位置本地记忆）----
 * 交互约定：
 *   - 拖动超过阈值（5px）判定为「拖动」，抬手不触发展开；小于阈值仍视为点击；
 *   - 位置记为相对默认角落的位移（x/y ≤ 0，因为默认锚定右下），并夹取在视口内；
 *   - 面板与悬浮球同处 .chatbot 容器，位移作用在容器上 → 面板跟着球走。
 */
const FAB_STORAGE_KEY = 'luto-chat-fab-pos'
/**
 * 宠物本体占位尺寸：SVG viewBox 为 120×116，按宽 76 等比得高 ≈73.5。
 * 它同时是拖动夹取的边界依据，改尺寸时这两个值和样式里的 .chat-pet 要一起改。
 */
const PET_W = 76
const PET_H = 74
const FAB_MARGIN = 20
const DRAG_THRESHOLD = 5

const fabOffset = reactive({ x: 0, y: 0 })
const fabDragging = ref(false)
// 本次指针交互是否发生了实际位移（决定抬手后要不要吞掉这次 click）
let fabDragMoved = false
let fabPointerId: number | null = null
let fabStart = { px: 0, py: 0, x: 0, y: 0 }

const fabStyle = computed(() => `transform: translate(${fabOffset.x}px, ${fabOffset.y}px)`)

// 小筒助手页有底部输入区：窄屏时把宠物抬到输入区上方，避免遮住发送按钮
const route = useRoute()
const isAssistantPage = computed(() => route.path.startsWith('/assistant'))

/** 夹取位移，保证悬浮球始终完整留在视口内 */
function clampFab(): void {
  const maxLeft = -(window.innerWidth - PET_W - FAB_MARGIN * 2)
  const maxUp = -(window.innerHeight - PET_H - FAB_MARGIN * 2)
  fabOffset.x = Math.min(0, Math.max(maxLeft, fabOffset.x))
  fabOffset.y = Math.min(0, Math.max(maxUp, fabOffset.y))
}

function onFabDown(e: PointerEvent): void {
  fabDragging.value = true
  fabDragMoved = false
  fabPointerId = e.pointerId
  fabStart = { px: e.clientX, py: e.clientY, x: fabOffset.x, y: fabOffset.y }
  // 捕获指针：拖出按钮范围也能继续收到 move/up
  ;(e.currentTarget as HTMLElement | null)?.setPointerCapture?.(e.pointerId)
}

function onFabMove(e: PointerEvent): void {
  if (!fabDragging.value || e.pointerId !== fabPointerId) return
  const dx = e.clientX - fabStart.px
  const dy = e.clientY - fabStart.py
  if (!fabDragMoved && Math.hypot(dx, dy) < DRAG_THRESHOLD) return
  fabDragMoved = true
  fabOffset.x = fabStart.x + dx
  fabOffset.y = fabStart.y + dy
  clampFab()
}

function onFabUp(e?: PointerEvent): void {
  if (!fabDragging.value) return
  fabDragging.value = false
  if (e) {
    ;(e.currentTarget as HTMLElement | null)?.releasePointerCapture?.(e.pointerId)
  }
  fabPointerId = null
  if (fabDragMoved) {
    try {
      localStorage.setItem(FAB_STORAGE_KEY, JSON.stringify({ x: fabOffset.x, y: fabOffset.y }))
    } catch (err) {
      /* 隐私模式等场景写不了 localStorage：仅不记忆位置，不影响拖动 */
    }
  }
}

function onFabClick(): void {
  // 拖动后的抬手会照常派发 click，这里吞掉，避免「拖一下就把面板打开了」
  if (fabDragMoved) {
    fabDragMoved = false
    return
  }
  toggle()
}

function loadFabPos(): void {
  try {
    const raw = localStorage.getItem(FAB_STORAGE_KEY)
    if (raw) {
      const p = JSON.parse(raw)
      if (Number.isFinite(p?.x) && Number.isFinite(p?.y)) {
        fabOffset.x = p.x
        fabOffset.y = p.y
      }
    }
  } catch (err) {
    /* 解析失败按默认位置处理 */
  }
  clampFab()
}

/* ---- P0-32 拟态宠物球：活体状态机 + 探头 + 眼珠跟随 ----
 *
 * 一个元素只能有一个 transform，所以「谁动哪一层」必须拆开、各占一层：
 *   .pet__lean  ← 本组件 JS：探头（跟着光标平移 + 侧倾）
 *   .pet__mood  ← CSS：状态形变（如困惑歪头）
 *   .pet__form  ← CSS：呼吸 / 摆动 / 跳跃（按状态切 animation）
 *   .pet__look  ← CSS：思考态眼珠上瞟
 *   .pet__gaze  ← 本组件 JS：眼珠跟随光标
 *   .pet__blink ← CSS：眨眼
 * 合并任意两层都会互相覆盖。
 */
/**
 * 表情状态：前 4 个是「过程态」，后 4 个是「结果态 / 环境态」。
 * 全部挂在真实信号上，不凭空调度：
 *   think      ← busy 且还没吐字
 *   speak      ← busy 且正文在增长
 *   happy      ← 一轮正常答完（短暂，随后自己回落）
 *   surprised  ← 输入框里有字（它在「听」你打字）
 *   confused   ← 收尾帧 fallback=true（关键词 FAQ 兜底 = 这次没答上来）
 *   error      ← 该轮失败或被中断
 *   sleepy     ← 面板关着且长时间无人理会
 *   idle       ← 其余
 */
type PetState =
  | 'idle'
  | 'think'
  | 'speak'
  | 'happy'
  | 'confused'
  | 'error'
  | 'surprised'
  | 'sleepy';

const leanRef = ref<SVGGElement | null>(null)
const gazeRef = ref<SVGGElement | null>(null)

/** 「开心」只在位一小会儿，随后自己回到待机，不必等下一次交互 */
const HAPPY_MS = 1600
/** 面板关着且静置这么久 → 打盹；任何交互都会重新计时 */
const SLEEPY_MS = 45000

const happyOn = ref(false)
const sleepyOn = ref(false)
let happyTimer: number | null = null
let sleepyTimer: number | null = null

/** 正在流式的那条回复正文；空串 = 还没吐字（或在生成中但尚无内容） */
const streamingText = computed<string>(() => {
  const list = messages.value
  const last = list[list.length - 1]
  return last && last.role === 'assistant' && last.streaming ? last.content : ''
})

/** 最近一条助手消息：失败与 FAQ 兜底都从它读 */
const lastAnswer = computed<ChatMessage | null>(() => {
  const list = messages.value
  for (let i = list.length - 1; i >= 0; i--) {
    if (list[i].role === 'assistant') return list[i]
  }
  return null
})

function clearHappyTimer(): void {
  if (happyTimer !== null) {
    window.clearTimeout(happyTimer)
    happyTimer = null
  }
}

/**
 * 表情优先级，自上而下命中即停。有两处顺序不能调换：
 *   1. busy 必须排在 error / confused 之前，否则出一次错之后，后续每次提问
 *      的整个等待过程都会卡在「出错」脸上，看不到「思考中」；
 *   2. error 必须排在 happy 之前，失败结束时 happyOn 也会被置位，
 *      靠这里的优先级把「开心」压下去（否则刚报错还在笑）。
 */
const petState = computed<PetState>(() => {
  if (busy.value) return streamingText.value ? 'speak' : 'think'

  const ans = lastAnswer.value
  if (ans && ans.failed) return 'error'
  if (ans && ans.fallback && !ans.streaming) return 'confused'
  if (happyOn.value) return 'happy'
  if (draft.value.trim() !== '') return 'surprised'
  if (sleepyOn.value) return 'sleepy'
  return 'idle'
})

// 一轮结束：正常答完就开心一下；出错与 FAQ 兜底不庆祝（它们各有自己的表情）
watch(busy, (isBusy) => {
  if (isBusy) {
    clearHappyTimer()
    happyOn.value = false
    return
  }
  const ans = lastAnswer.value
  if (ans && (ans.failed || ans.fallback)) return
  happyOn.value = true
  clearHappyTimer()
  happyTimer = window.setTimeout(() => {
    happyOn.value = false
    happyTimer = null
  }, HAPPY_MS)
})

/**
 * 任何交互都算「有人在」：取消打盹并重新计时。
 * 面板开着时不排打盹计时器（用户正在看对话），关掉时 toggle() 会重新排。
 */
function pokePet(): void {
  sleepyOn.value = false
  if (sleepyTimer !== null) {
    window.clearTimeout(sleepyTimer)
    sleepyTimer = null
  }
  if (open.value) return
  sleepyTimer = window.setTimeout(() => {
    // 面板关着但还在生成（用户折叠了面板）：不算没人理，重新计时
    if (busy.value) {
      pokePet()
      return
    }
    sleepyOn.value = true
    sleepyTimer = null
  }, SLEEPY_MS)
}

/**
 * 跟随参数。位移值是 viewBox 用户单位（不是屏幕像素）：SVG 元素的 CSS
 * transform 走用户坐标系，viewBox 120 宽渲染成 76px 时 1 单位 ≈ 0.63px，
 * 所以这里的数字看着偏大，实际落到屏幕上才是合适的幅度。
 * AIM_GAIN < 1 表示「光标还没到球心就已经看满」，跟随显得更机灵。
 */
const AIM_GAIN = 0.6
const GAZE_X = 3
const GAZE_Y = 2.4
const LEAN_X = 4
const LEAN_Y = 2.6
const LEAN_DEG = 5

function unit(v: number): number {
  return Math.max(-1, Math.min(1, v / AIM_GAIN))
}

/** 探头与眼珠跟随共用同一次指针位置计算 */
function updatePetAim(e: PointerEvent): void {
  const el = e.currentTarget as HTMLElement | null
  if (!el) return
  const r = el.getBoundingClientRect()
  if (!r.width || !r.height) return

  const nx = unit((e.clientX - (r.left + r.width / 2)) / (r.width / 2))
  const ny = unit((e.clientY - (r.top + r.height / 2)) / (r.height / 2))

  if (leanRef.value) {
    leanRef.value.style.transform =
      `translate(${(nx * LEAN_X).toFixed(2)}px, ${(ny * LEAN_Y).toFixed(2)}px) ` +
      `rotate(${(nx * LEAN_DEG).toFixed(2)}deg)`
  }
  if (gazeRef.value) {
    gazeRef.value.style.transform =
      `translate(${(nx * GAZE_X).toFixed(2)}px, ${(ny * GAZE_Y).toFixed(2)}px)`
  }
}

function resetPetAim(): void {
  if (leanRef.value) leanRef.value.style.transform = ''
  if (gazeRef.value) gazeRef.value.style.transform = ''
}

/**
 * 拖拽中不做探头/跟随：位置一直在变，跟随会抖，而且让人分不清是「在拖」还是「在看」。
 * 指针事件仍要交给 onFabMove 处理拖动。
 */
function onPetMove(e: PointerEvent): void {
  onFabMove(e)
  if (fabDragging.value && fabDragMoved) return
  updatePetAim(e)
}

function onPetEnter(e: PointerEvent): void {
  pokePet()
  if (fabDragging.value) return
  updatePetAim(e)
}

function onPetLeave(): void {
  resetPetAim()
}

function onSend() {
  send(draft.value)
}

/* ---- P1-12 图片附件的取用与清理 ---- */

function pickImage(): void {
  fileInput.value?.click()
}

function onFileChange(e: Event): void {
  const input = e.target as HTMLInputElement | null
  acceptImage(input?.files?.[0])
  if (input) input.value = '' // 允许重复选同一张图
}

function onDrop(e: DragEvent): void {
  acceptImage(e?.dataTransfer?.files?.[0])
}

function onPaste(e: ClipboardEvent): void {
  const items = Array.from(e?.clipboardData?.items || [])
  const img = items.find((i) => String(i.type || '').startsWith('image/'))
  if (img) acceptImage(img.getAsFile())
}

function removeAttach(): void {
  if (attached.value?.preview) URL.revokeObjectURL(attached.value.preview)
  attached.value = null
}

/** 接收图片并在端侧分析；图片不落服务器 */
async function acceptImage(file?: File | null): Promise<void> {
  if (!file || !String(file.type || '').startsWith('image/')) return
  if (file.size > 6 * 1024 * 1024) {
    setStatus(IDLE_STATUS, '图片超过 6MB，换一张小一点的好不好～')
    return
  }
  if (attached.value) removeAttach()
  attached.value = { name: file.name || '粘贴的图片', preview: URL.createObjectURL(file), local: null }
  attachChecking.value = true
  try {
    attached.value.local = await analyzeImageFile(file)
  } catch (e) {
    attached.value.local = null
  } finally {
    attachChecking.value = false
  }
}

/**
 * 把图片线索并入提问文字。
 * 口径：只带端侧可得的客观结论（尺寸 / 比例 / 清晰度），不臆测画面内容。
 */
function attachLine(question: string): string {
  const a = attached.value
  if (!a) return ''
  const d = a.local
  const info = d
    ? `${d.width}×${d.height}，比例 ${d.ratio}，清晰度${d.level === 'ok' ? '正常' : '偏低'}`
    : '端侧分析不可用'
  const line = `（附图片：${a.name}｜端侧分析：${info}）`
  return question ? '\n' + line : line
}

function stop(): void {
  ai.cancel()
}

/** 追加一条轨迹（思考 / 工具）；相邻重复的思考文案不叠加 */
function pushStep(bot: ChatMessage, step: Omit<AiTraceStep, 'id'>): void {
  const last = bot.steps[bot.steps.length - 1]
  if (
    step.kind === 'thinking' &&
    last &&
    last.kind === 'thinking' &&
    last.phase === step.phase &&
    last.text === step.text
  ) {
    return
  }
  // 收束「上一步」耗时：本步开始 − 上一步开始。
  // 工具步自带后端耗时（step.ms），不覆盖；思考步无耗时，交由这里补。
  const now = performance.now()
  if (last && last.ms == null) last.ms = Math.round(now - stepClockAt)
  stepClockAt = now
  bot.steps.push({ id: ++stepSeq, ms: null, ...step })
  scrollToBottom()
}

/** 收尾：把最后一步的耗时也补上（否则末步永远显示不出耗时） */
function sealSteps(bot: ChatMessage): void {
  const last = bot.steps[bot.steps.length - 1]
  if (last && last.ms == null) last.ms = Math.round(performance.now() - stepClockAt)
}

/**
 * 发起一次流式对话：状态机与错误边界交给 aiSession store（P1-15），
 * 本组件只负责把回调里的碎片写进对应气泡。
 */
function streamOnce(
  message: string,
  history: Array<{ role: string; content: string }>,
  bot: ChatMessage
): Promise<AiStreamResult> {
  return ai.runChat({
    message,
    history,
    scene: 'chatbot',
    onThinking: (d) => {
      // SSE 载荷是 Record<string, unknown>，写进有类型的字段前先收窄
      const phase = String(d.phase || 'analyze')
      pushStep(bot, { kind: 'thinking', phase, text: String(d.text || '') })
      if (phase === 'tool') setStatus('正在查询站点数据…', '小筒正在查询站点数据')
      else if (phase === 'answer') setStatus('正在整理回答…', '小筒正在整理回答')
    },
    onToolCall: (d) => {
      // 只用人话摘要（label）+ 成败 + 耗时，不回显工具返回的原始数据
      pushStep(bot, {
        kind: 'tool',
        name: String(d.name || ''),
        label: String(d.label || ''),
        ok: d.ok !== false,
        ms: Number(d.ms) || 0
      })
    },
    onDelta: (d) => {
      const first = !bot.content
      bot.content += d.text
      if (first) setStatus('正在作答…')
      scrollToBottom()
    }
  })
}

/**
 * 降级：流式端点根本没给出 SSE 时（老浏览器没有 ReadableStream / 网关拦截 / 405），
 * 退回非流式端点，功能不丢，只是没有逐字与轨迹。
 * 注意：服务端明确回 error 帧（如限流）时不走这里，重试只会再撞一次墙。
 */
async function fallbackNonStream(
  message: string,
  history: Array<{ role: string; content: string }>,
  bot: ChatMessage
): Promise<AiStreamResult & { degraded?: boolean }> {
  setStatus('正在思考…')
  try {
    const res = await post('/chatbot.php', { message, history, session_id: chatSessionId() })
    if (res && res.success) {
      const data = res.data || {}
      bot.content = data.reply || '抱歉，我好像走神了，再问一次试试？'
      // 后端 fallback=true 表示走了关键词 FAQ 兜底（人工撰写文案），不是模型生成，
      // 因此不挂 AI 标识，避免把固定问答误标成 AI 生成（合规标识必须真实）。
      bot.ai = !data.fallback
      bot.fallback = !!data.fallback
      return { ok: true, degraded: true }
    }
    return { ok: false, message: res?.message || '' }
  } catch (e) {
    return { ok: false, message: '' }
  }
}

// 错误文案统一由 aiSession store 的 describeError() 提供（P1-15）：
// 同一类错误（限流 / 未登录 / 上游异常）在前后台表现一致，且绝不暴露裸错误码。

function finishMessage(bot: ChatMessage, res: AiStreamResult): void {
  bot.streaming = false
  sealSteps(bot)

  if (res && res.cancelled) {
    bot.stopped = true
    if (!bot.content) {
      bot.content = '（已停止生成）'
      bot.ai = false
      // 空结果被停止：给一个重试入口，否则用户只能重新打字
      bot.failed = true
    }
    setStatus(IDLE_STATUS, '已停止生成')
    scrollToBottom()
    return
  }

  if (!res || !res.ok) {
    const msg = ai.describeError(res)
    // 失败时保留已收到的片段（如果有），没有就给一句可读的兜底
    if (!bot.content) bot.content = msg
    bot.ai = false
    // 错误边界：标记为「可重试」，气泡内给出重试按钮（不暴露裸错误码）
    bot.failed = true
    setStatus(IDLE_STATUS, '回答失败，可重试')
    scrollToBottom()
    return
  }

  const done = res.done || {}
  bot.ai = !done.fallback
  // 宠物表情要用：FAQ 兜底代表「这次没答上来」，切「困惑」
  bot.fallback = done.fallback === true
  // P0-7：回答依据（工具命中的作品/公告），后端在收尾帧下发
  if (Array.isArray(done.sources) && done.sources.length) {
    bot.sources = done.sources
  }
  // P1-11：生成式 UI 块（与 sources 同一来源，改由结构化卡片渲染）
  if (Array.isArray(done.ui) && done.ui.length) {
    bot.ui = done.ui
  }
  if (!bot.content) {
    // 正常路径下 done 之前必有 delta（含 FAQ 兜底帧），这里是防御性兜底
    bot.content = '抱歉，我好像走神了，再问一次试试？'
    bot.ai = false
  }
  setStatus(IDLE_STATUS, '回答已生成')
  scrollToBottom()
}

async function send(text?: string, opts: { pushUser?: boolean } = {}): Promise<void> {
  // P1-12：带图提问 → 端侧线索并入文字（图片不上传）
  const raw = String(text || '').trim()
  const clean = raw + attachLine(raw)
  if (!clean.trim() || busy.value) return
  // 真发出去才算「有人在」（空提交/连点被上面的守卫挡掉了）
  pokePet()

  // 重试路径传 pushUser:false：用户气泡已在，不重复插入
  if (opts.pushUser !== false) {
    draft.value = ''
    stopVoice() // 发送即停止语音识别，避免转写继续写入已清空的输入框
    messages.value.push(newMsg('user', clean))
    // 附件随本条消息一次性使用，避免下一条被重复带上
    if (attached.value) removeAttach()
  }

  // 只携带最近 6 轮上下文：不含欢迎语、不含正在流式的空占位气泡
  const history = messages.value
    .filter((m) => m.content && m.content !== WELCOME && !m.streaming)
    .slice(-12, -1)
    .map((m) => ({ role: m.role, content: m.content }))

  // 追加占位气泡：store.appendMessage 返回的是「响应式代理引用」，
  // 直接改 push 进去的原始对象不会触发更新，必须用返回值承接流式碎片。
  // 类型上：store 有意返回宽松的 AiSessionMessage（元素结构由消费方定义），此处收紧为本组件的 ChatMessage。
  const bot = ai.appendMessage(newMsg('assistant', '', { streaming: true })) as ChatMessage
  // 新的一轮：恢复跟随并重置步骤计时基准
  following.value = true
  stepClockAt = performance.now()
  setStatus('正在思考…', '小筒正在思考')
  scrollToBottom(true)

  let res: AiStreamResult & { degraded?: boolean }
  try {
    res = await streamOnce(clean, history, bot)
  } catch (e) {
    res = { ok: false, streamUnavailable: false, message: '' }
  }

  if (!res.ok && res.streamUnavailable) {
    res = await fallbackNonStream(clean, history, bot)
  }

  finishMessage(bot, res)
}

/**
 * 错误重试：删掉失败的回复气泡，用上一条用户消息重发一轮（不重复插入用户气泡）。
 */
function retry(bot: ChatMessage): void {
  if (busy.value) return
  const idx = messages.value.indexOf(bot)
  if (idx <= 0) return
  const prev = messages.value[idx - 1]
  if (!prev || prev.role !== 'user') return
  const text = prev.content
  messages.value.splice(idx, 1)
  send(text, { pushUser: false })
}

/**
 * 滚到底部。
 * @param {boolean} force 强制跟随（新提问 / 手动点「回到最新」）：
 *   用户上滑查看历史时（following=false）不强制，避免把正在阅读的内容拽走。
 */
function scrollToBottom(force: boolean = false): void {
  if (!force && !following.value) return
  nextTick(() => {
    const el = bodyRef.value
    if (!el) return
    el.scrollTop = el.scrollHeight
    if (force) following.value = true
  })
}

/** 滚动位置判定：距底部 <32px 视为「在跟随」，否则暂停跟随并提示有新内容 */
function onBodyScroll(): void {
  const el = bodyRef.value
  if (!el) return
  const distance = el.scrollHeight - el.scrollTop - el.clientHeight
  following.value = distance < 32
}

function jumpToLatest(): void {
  following.value = true
  scrollToBottom(true)
}

onMounted(() => {
  // 恢复上次拖动的悬浮球位置（按当前视口夹取，避免换屏幕尺寸后跑出可视区）
  loadFabPos()
  window.addEventListener('resize', clampFab)
  // 首次排上打盹计时（页面静置一段时间后宠物自己睡）
  pokePet()
})

onBeforeUnmount(() => {
  window.removeEventListener('resize', clampFab)
  // 卸载时清掉「开心」回落到待机、以及打盹的定时器，避免组件已卸载还去改状态
  clearHappyTimer()
  if (sleepyTimer !== null) {
    window.clearTimeout(sleepyTimer)
    sleepyTimer = null
  }
  // 面板卸载时中止未完成的流，避免连接悬着不放
  stop()
})
</script>

<style scoped>
/* P1-12 图片附件（拖拽/粘贴/选择） */
.attach-row {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 10px 6px;
  padding: 6px 8px;
  border: 1px solid var(--border, rgba(0, 0, 0, 0.1));
  border-radius: 8px;
  background: var(--surface-2, rgba(0, 0, 0, 0.03));
}

.attach-thumb {
  flex: 0 0 auto;
  width: 40px;
  height: 40px;
  object-fit: cover;
  border-radius: 6px;
}

.attach-meta {
  flex: 1 1 auto;
  min-width: 0;
}

.attach-name {
  margin: 0;
  font-size: 12px;
  font-weight: 600;
  color: var(--text, #222);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.attach-note {
  margin: 2px 0 0;
  font-size: 11px;
  color: var(--text-dim, #777);
}

.attach-remove {
  flex: 0 0 auto;
  border: 0;
  background: transparent;
  font-size: 16px;
  line-height: 1;
  cursor: pointer;
  color: var(--text-dim, #888);
}

.file-hidden {
  display: none;
}
.chatbot {
  position: fixed;
  right: 20px;
  bottom: 20px;
  z-index: 1000;
  font-family: inherit;
}

/* 小筒助手页窄屏：输入区会一直铺到右下角，宠物上移让出「发送」按钮；
 * 面板展开时不抬（面板以宠物为锚点向上展开，抬高会顶出视口）。 */
@media (max-width: 1100px) {
  .chatbot--above-composer {
    right: 16px;
    bottom: 168px;
  }
}

/* ---- P0-32 拟态宠物球（悬浮球本体）----
 * 拟态的成立前提是「同色底 + 左上高光 + 右下暗影」：--neu-light / --neu-dark
 * 在 main.css 里按明暗两套定义（全站纸面规范刻意不堆阴影，宠物球是例外，
 * 它浮在任意页面内容之上，需要靠光影自证体积）。
 * 按钮本身透明：本体是不规则团子，命中区保持矩形，对触摸反而更宽容。
 */
.chat-pet {
  position: relative;
  width: 76px;
  height: 74px;
  padding: 0;
  border: 0;
  background: none;
  /* 可拖动（P1）：触摸拖拽时不触发页面滚动；拖拽中给 grabbing 光标；避免拖出文本选区 */
  touch-action: none;
  user-select: none;
  /* 悬浮球可拖动，故用 grab（拖拽中由 .is-dragging 覆盖为 grabbing） */
  cursor: grab;
  display: block;
  -webkit-tap-highlight-color: transparent;
}

.chat-pet.is-dragging {
  cursor: grabbing;
}

.chat-pet:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
  border-radius: 999px;
}

.pet {
  display: block;
  width: 100%;
  height: 100%;
}

/* 每个动效独占一层，避免多个 transform 互相覆盖（见 script 里的层级说明） */
.pet__lean {
  transform-box: fill-box;
  transform-origin: center bottom;
  transition: transform var(--dur-fast) var(--ease-out);
}

.pet__mood {
  transform-box: fill-box;
  transform-origin: center bottom;
  transition: transform var(--dur-base) var(--ease-soft);
}

.pet__form {
  transform-box: fill-box;
  transform-origin: center;
}

/* 球体：与页面底色同源，体积完全由双光源阴影建立 */
.pet__volume {
  filter: drop-shadow(-3px -3px 5px var(--neu-light)) drop-shadow(3px 4px 6px var(--neu-dark));
}

/* 球体：填充走 --neu-surface（浅色=白、暗色比 --surface 亮一档），
   体积由双光源阴影建立。若直接用 --surface，暗色下 #1a1815 压 #12100e
   几乎看不出轮廓。 */
.pet__blob {
  fill: var(--neu-surface);
  stroke: var(--border);
  stroke-width: 1;
}

.pet__pupil { fill: var(--text); }
/* 高光点要跟球体同色，才像「挖」出来的反光；用 --surface 会在暗色下穿帮 */
.pet__shine { fill: var(--neu-surface); opacity: 0.9; }

.pet__look { transition: transform var(--dur-fast) var(--ease-out); }
.pet__gaze {
  transform-box: fill-box;
  transform-origin: center;
  transition: transform var(--dur-fast) var(--ease-out);
}
.pet__blink {
  transform-box: fill-box;
  transform-origin: center;
}

.pet__mouth {
  fill: none;
  stroke: var(--text);
  stroke-width: 2.6;
  stroke-linecap: round;
  transform-box: fill-box;
  transform-origin: center;
  opacity: 0;
}
.pet__mouth--speak { fill: var(--text); stroke: none; }

.pet__arcs { opacity: 0; }
.pet__arcs path {
  fill: none;
  stroke: var(--text);
  stroke-width: 2.6;
  stroke-linecap: round;
}

.pet__cheek { fill: var(--accent2); opacity: 0; }

.pet__dots { opacity: 0; }
.pet__dots circle { fill: var(--accent); }

/* 备选眼型：默认全隐，由状态规则决定露哪一套（同一时刻只露一套）。
   注意别写 `.pet__eyes-wide circle { fill: ... }` —— 那会连高光点一起覆盖
   （权重压过 .pet__shine），瞳孔/高光的填充由 .pet__pupil / .pet__shine 管。 */
.pet__eyes-wide,
.pet__eyes-sad,
.pet__eyes-shut { opacity: 0; }

.pet__eyes-sad path,
.pet__eyes-shut path {
  fill: none;
  stroke: var(--text);
  stroke-width: 2.6;
  stroke-linecap: round;
}

/* 表情符号（? / z z）：位置在团子右上角外侧，仍在 viewBox 内 */
.pet__marks > text {
  fill: var(--accent);
  font-size: 15px;
  font-weight: 700;
  opacity: 0;
}
.pet__mark--z1 { font-size: 11px; }
.pet__mark--z2 { font-size: 16px; }

/* ---- 各状态露出哪套眼 / 哪张嘴 / 哪个符号 ----
   常态眼（.pet__look）不设 opacity，默认可见；换眼型的状态显式把它收起来。 */
.chat-pet.is-idle .pet__mouth--idle,
.chat-pet.is-think .pet__mouth--idle,
.chat-pet.is-sleepy .pet__mouth--idle,
.chat-pet.is-speak .pet__mouth--speak,
.chat-pet.is-happy .pet__mouth--happy,
.chat-pet.is-error .pet__mouth--flat,
.chat-pet.is-confused .pet__mouth--o,
.chat-pet.is-surprised .pet__mouth--o { opacity: 1; }

/* 惊讶时嘴张得更大 */
.chat-pet.is-surprised .pet__mouth--o { transform: scale(1.3); }

/* 思考：头顶三点呼吸 + 眼珠上瞟 */
.chat-pet.is-think .pet__dots { opacity: 1; }
.chat-pet.is-think .pet__look { transform: translateY(-2.5px); }

/* 腮红：情绪外放的三个状态才给 */
.chat-pet.is-speak .pet__cheek,
.chat-pet.is-happy .pet__cheek,
.chat-pet.is-surprised .pet__cheek { opacity: 0.55; }

/* 换眼型的状态，先把常态眼收起来 */
.chat-pet.is-happy .pet__look,
.chat-pet.is-surprised .pet__look,
.chat-pet.is-error .pet__look,
.chat-pet.is-sleepy .pet__look { opacity: 0; }

.chat-pet.is-happy .pet__arcs,
.chat-pet.is-surprised .pet__eyes-wide,
.chat-pet.is-error .pet__eyes-sad,
.chat-pet.is-sleepy .pet__eyes-shut { opacity: 1; }

/* 困惑：不换眼型，用歪头 + 小圆嘴 + 问号来表达 */
.chat-pet.is-confused .pet__mood { transform: rotate(-7deg); }
.chat-pet.is-confused .pet__mark--q { opacity: 1; }

/* 打盹：两个 z 飘起来 */
.chat-pet.is-sleepy .pet__mark--z1,
.chat-pet.is-sleepy .pet__mark--z2 { opacity: 1; }

@media (prefers-reduced-motion: no-preference) {
  .chat-pet.is-idle .pet__form { animation: pet-breathe 3.8s ease-in-out infinite; }
  .chat-pet.is-speak .pet__form { animation: pet-bob 1.2s ease-in-out infinite; }
  .chat-pet.is-happy .pet__form { animation: pet-hop 1.1s ease-in-out infinite; }
  /* 睡着了呼吸更慢，是「睡着」而不是「停机」的关键线索 */
  .chat-pet.is-sleepy .pet__form { animation: pet-breathe 5.4s ease-in-out infinite; }
  .pet__blink { animation: pet-blink 4.6s steps(1, end) infinite; }
  .chat-pet.is-speak .pet__mouth--speak { animation: pet-talk 0.34s ease-in-out infinite; }
  .chat-pet.is-think .pet__dots circle { animation: pet-pulse 1.35s ease-in-out infinite; }
  .chat-pet.is-think .pet__dots circle:nth-child(2) { animation-delay: 0.18s; }
  .chat-pet.is-think .pet__dots circle:nth-child(3) { animation-delay: 0.36s; }
  .chat-pet.is-sleepy .pet__mark--z1 { animation: pet-zzz 2.6s ease-in-out infinite; }
  .chat-pet.is-sleepy .pet__mark--z2 { animation: pet-zzz 2.6s ease-in-out infinite 0.5s; }
  .chat-pet.is-confused .pet__mark--q { animation: pet-mark-pulse 1.8s ease-in-out infinite; }
}

@keyframes pet-breathe {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.03); }
}

@keyframes pet-bob {
  0%, 100% { transform: translateY(0) rotate(-1.5deg); }
  50% { transform: translateY(-4px) rotate(1.5deg); }
}

@keyframes pet-hop {
  0%, 100% { transform: translateY(0); }
  45% { transform: translateY(-9px); }
}

@keyframes pet-blink {
  0%, 91% { transform: scaleY(1); }
  94%, 96% { transform: scaleY(0.12); }
  100% { transform: scaleY(1); }
}

@keyframes pet-talk {
  0%, 100% { transform: scaleY(0.5); }
  50% { transform: scaleY(1.2); }
}

@keyframes pet-pulse {
  0%, 100% { opacity: 0.28; transform: translateY(0); }
  45% { opacity: 1; transform: translateY(-4px); }
}

/* 打盹：z 缓缓向上飘散 */
@keyframes pet-zzz {
  0% { opacity: 0; transform: translateY(4px); }
  35% { opacity: 1; }
  100% { opacity: 0; transform: translateY(-9px); }
}

/* 困惑：问号轻轻起伏，像在等人解释 */
@keyframes pet-mark-pulse {
  0%, 100% { opacity: 0.35; transform: translateY(0); }
  50% { opacity: 1; transform: translateY(-2px); }
}

/* 打开时给一个关闭暗示；本体即开关，故不另设按钮 */
.pet-close {
  position: absolute;
  top: 0;
  right: 0;
  width: 20px;
  height: 20px;
  border-radius: 999px;
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text-dim);
  font-size: 14px;
  line-height: 17px;
  text-align: center;
  box-shadow: 0 1px 3px var(--neu-dark);
  pointer-events: none;
}

.chat-panel {
  position: absolute;
  right: 0;
  /* 让开宠物本体（74 高）+ 12 间距；原来是按 52px 圆按钮定的 64 */
  bottom: 86px;
  width: 340px;
  max-width: calc(100vw - 32px);
  height: 480px;
  max-height: calc(100vh - 120px);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 16px;
  box-shadow: 0 16px 48px rgba(0, 0, 0, 0.25);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.chat-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 14px;
  background: var(--accent);
  color: var(--accent-ink);
}

.chat-title {
  display: flex;
  align-items: center;
  gap: 10px;
}

/* 头像槽位：团子本体自带形状与对比度，故不再需要以前的半透明圆形衬底 */
.chat-avatar {
  flex: 0 0 auto;
  width: 36px;
  height: 36px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.avatar-pet {
  display: block;
  width: 34px;
  height: 34px;
}

/* 头像里常驻一个微笑：pet__mouth--idle 那套是按悬浮球状态切换的，
   而头像是静态展示，单独立一条更直白 */
.avatar-pet__smile {
  fill: none;
  stroke: var(--text);
  stroke-width: 2.6;
  stroke-linecap: round;
}

.chat-name {
  font-weight: 700;
  font-size: 0.95rem;
}

.chat-status {
  font-size: 0.72rem;
  opacity: 0.85;
}

.chat-head-actions {
  display: flex;
  align-items: center;
  gap: 10px;
}

/* W8：悬浮面板 → 完整助手页 */
.chat-expand {
  padding: 2px 9px;
  border: 1px solid color-mix(in srgb, var(--accent-ink) 45%, transparent);
  border-radius: 999px;
  color: var(--accent-ink);
  font-size: 0.75rem;
  line-height: 1.6;
  text-decoration: none;
  opacity: 0.9;
}

.chat-expand:hover {
  opacity: 1;
  background: color-mix(in srgb, var(--accent-ink) 12%, transparent);
}

.chat-close {
  background: none;
  border: none;
  color: var(--accent-ink);
  font-size: 1.5rem;
  cursor: pointer;
  line-height: 1;
  padding: 0 4px;
}

/* 包裹层：让「回到最新」悬浮在滚动区之上，不随正文滚走 */
.chat-body-wrap {
  position: relative;
  flex: 1;
  min-height: 0;
  display: flex;
  flex-direction: column;
}

.chat-body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 14px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  background: var(--bg);
}

/* 上滑暂停跟随时出现；点击回到最新并恢复跟随 */
.jump-latest {
  position: absolute;
  left: 50%;
  bottom: 10px;
  transform: translateX(-50%);
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 5px 12px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--accent);
  font-size: 0.74rem;
  font-family: inherit;
  cursor: pointer;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.18);
  z-index: 2;
}

.jump-latest:hover {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
}

.msg-row {
  display: flex;
  max-width: 100%;
}

.msg-row.user {
  justify-content: flex-end;
}

/* 气泡列：思考轨迹与气泡共享同一宽度上限，工具胶囊过长时截断 */
.msg-col {
  display: flex;
  flex-direction: column;
  gap: 5px;
  max-width: 82%;
  min-width: 0;
}

.msg-row.user .msg-col {
  align-items: flex-end;
}

.msg-bubble {
  max-width: 100%;
  padding: 9px 13px;
  border-radius: 14px;
  font-size: 0.88rem;
  line-height: 1.55;
  word-break: break-word;
}

/* 保留换行的范围收在文本节点内：气泡同时容纳 AI 标识块时，
   若把 pre-wrap 放在气泡上，模板缩进会被渲染成可见空白 */
.msg-text {
  white-space: pre-wrap;
}

.msg-row.assistant .msg-bubble {
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
  border-bottom-left-radius: 4px;
}

.msg-row.user .msg-bubble {
  background: var(--accent);
  color: var(--accent-ink);
  border-bottom-right-radius: 4px;
}

.msg-flag {
  display: inline-block;
  margin-top: 0.5em;
  font-size: 0.7rem;
  color: var(--text-dim);
}

/* 错误边界：失败气泡内的重试入口 */
.btn-retry {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-top: 0.5em;
  padding: 3px 10px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--bg);
  color: var(--accent);
  font-size: 0.74rem;
  font-family: inherit;
  cursor: pointer;
}

.btn-retry:hover:not(:disabled) {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
}

.btn-retry:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.typing {
  display: inline-flex;
  gap: 4px;
  align-items: flex-end;
  height: 1.2em;
}

.typing span {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--text-dim);
  animation: blink 1.2s infinite ease-in-out;
}

.typing span:nth-child(2) { animation-delay: 0.2s; }
.typing span:nth-child(3) { animation-delay: 0.4s; }

@keyframes blink {
  0%, 80%, 100% { opacity: 0.3; transform: translateY(0); }
  40% { opacity: 1; transform: translateY(-3px); }
}

.quick-asks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 4px;
}

.quick-chip {
  font-size: 0.78rem;
  padding: 5px 11px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--accent);
  cursor: pointer;
  transition: all 0.2s;
}

.quick-chip:hover {
  background: var(--accent);
  color: var(--accent-ink);
  border-color: var(--accent);
}

.chat-input {
  display: flex;
  gap: 8px;
  padding: 10px;
  border-top: 1px solid var(--border);
  background: var(--surface);
}

.chat-input input {
  flex: 1;
  border: 1px solid var(--border);
  border-radius: 999px;
  padding: 8px 14px;
  background: var(--bg);
  color: var(--text);
  font-size: 0.88rem;
  outline: none;
}

.chat-input input:focus {
  border-color: var(--accent);
}

.chat-input button {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  border: none;
  background: var(--accent);
  color: var(--accent-ink);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.chat-input button:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

/* 生成中：同一位置换成「停止生成」，尺寸不变避免输入框跳动 */
.btn-stop {
  font-size: 0.7rem;
}

/* 语音输入：次要样式，不与发送按钮抢视觉焦点；识别中转为红色呼吸提示 */
.chat-input .btn-mic {
  background: var(--bg);
  color: var(--accent);
  border: 1px solid var(--border);
}
.chat-input .btn-mic.is-listening {
  background: var(--state-error, #dc2626);
  border-color: var(--state-error, #dc2626);
  color: #fff;
  animation: mic-pulse 1.2s ease-in-out infinite;
}
@keyframes mic-pulse {
  0%, 100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.35); }
  50% { box-shadow: 0 0 0 6px rgba(220, 38, 38, 0); }
}
@media (prefers-reduced-motion: reduce) {
  .chat-input .btn-mic.is-listening { animation: none; }
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: -1px;
  padding: 0;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

.chat-panel-enter-active,
.chat-panel-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
  transform-origin: bottom right;
}

.chat-panel-enter-from,
.chat-panel-leave-to {
  opacity: 0;
  transform: translateY(12px) scale(0.96);
}

@media (prefers-reduced-motion: reduce) {
  .chat-pet,
  .pet__lean,
  .pet__mood,
  .pet__look,
  .pet__gaze,
  .chat-panel-enter-active,
  .chat-panel-leave-active,
  .quick-chip {
    transition: none;
  }
  /* 宠物球的呼吸/眨眼/摆动本身就在 no-preference 分支里，这里只兜住
     「本该在动、但在 reduce 下要静止」的元素，避免留下半个动效 */
  .pet__form,
  .pet__blink,
  .pet__mouth--speak,
  .pet__dots circle,
  .pet__marks > text {
    animation: none;
  }
  /* 静止时 z 不能再靠动画维持可见——直接给静态不透明度 */
  .chat-pet.is-sleepy .pet__mark--z1,
  .chat-pet.is-sleepy .pet__mark--z2,
  .chat-pet.is-confused .pet__mark--q {
    opacity: 0.85;
  }
  .typing span {
    animation: none;
    opacity: 0.6;
  }
}

@media (max-width: 768px) {
  .chatbot {
    right: 14px;
    bottom: 14px;
  }
  .chat-panel {
    width: calc(100vw - 28px);
    height: 70vh;
  }
}

/* 批次 8：<=639px 底部四格 tab 常驻，浮球上抬到 tab 与安全区之上 */
@media (max-width: 639px) {
  .chatbot {
    bottom: calc(var(--mobile-tabbar-height, 64px) + env(safe-area-inset-bottom) + 12px);
  }
}

/* ---------- 极光玻璃皮肤 ---------- */
.chat-panel {
  border: 1px solid var(--glass-line);
  border-radius: 20px;
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(28px) saturate(160%);
  backdrop-filter: blur(28px) saturate(160%);
  box-shadow:
    inset 0 1px 0 var(--glass-highlight),
    0 40px 80px -40px rgba(0, 0, 0, 0.95),
    0 0 60px -30px color-mix(in srgb, var(--accent) 55%, transparent);
}

/* 头部：从纯色块换成极光渐变条 */
.chat-header {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 12px 28px -20px color-mix(in srgb, var(--accent) 95%, transparent);
}

.chat-body {
  background: transparent;
}

.jump-latest {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg);
  -webkit-backdrop-filter: blur(14px);
  backdrop-filter: blur(14px);
}

.chat-input {
  border-top: 1px solid var(--line);
  background: color-mix(in srgb, var(--surface) 45%, transparent);
}
</style>
