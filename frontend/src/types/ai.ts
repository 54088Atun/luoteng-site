/**
 * AI 域类型定义（P0-19）
 *
 * 对齐后端契约：
 *  - SSE 事件白名单（冻结 6 个）：meta / thinking / tool_call / delta / error / done
 *  - 结构化审核/Agent 判定：{ verdict, confidence, reasons[] }
 *  - Function Calling 工具集（冻结 5 个）：search_artworks / get_artwork_detail /
 *    list_rankings / get_announcements / check_mahjong_room_status
 *  - RAG 检索溯源来源（作品/公告）
 *
 * 说明：本文件为纯类型声明（isolatedModules + noEmit），不产生运行时代码。
 * 现有 .js 可渐进导入类型（allowJs + checkJs:false，不强制迁移）。
 */

/* ------------------------------------------------------------------ */
/* SSE 流式契约                                                        */
/* ------------------------------------------------------------------ */

/** SSE 事件名（W2 基础六帧 + W8 Agent 四帧） */
export type SseEventName =
  | 'meta'
  | 'thinking'
  | 'tool_call'
  | 'delta'
  | 'error'
  | 'done'
  | 'plan'
  | 'observation'
  | 'artifact'
  | 'ui'

/** 单个 SSE 帧（解析后） */
export interface SseFrame {
  event: SseEventName | string
  data: unknown
  raw: string
}

/** `meta` 帧：连接建立时的会话元信息 */
export interface SseMeta {
  cached?: boolean
  scene?: string
  /** 实际使用的供应商（多供应商降级后的值） */
  provider?: string
  model?: string
}

/** `thinking` 帧：检索/思考阶段 */
export interface SseThinking {
  /** 人话阶段描述，如「正在检索知识库」 */
  label?: string
  ms?: number
}

/** `tool_call` 帧：一次工具调用 */
export interface SseToolCall {
  /** 工具名（见 AiToolName 白名单），仅进 title 不做主文案 */
  name: string
  /** 人话摘要，如「检索作品 · 命中 3 条」 */
  label?: string
  ok?: boolean
  ms?: number
  /** 工具返回来源（RAG 溯源用，可选） */
  sources?: AiSource[]
}

/** `delta` 帧：正文增量 */
export interface SseDelta {
  text: string
}

/** `error` 帧：可操作错误 */
export interface SseError {
  code: string
  message: string
  retry_after?: number
}

/** `done` 帧：结束汇总 */
export interface SseDone {
  ok?: boolean
  fallback?: boolean
  model?: string
  rounds?: number
  tool_calls?: number
  result?: string
  /** P0-7 回答依据（工具命中的作品/公告，标题级） */
  sources?: AiSource[]
  /** P1-11 生成式 UI 块（作品卡片 / 热度榜 / 公告列表） */
  ui?: AiUiBlock[]
}

/* ------------------------------------------------------------------ */
/* 结构化判定（审核 / Agent）                                          */
/* ------------------------------------------------------------------ */

/** 审核结论白名单 */
export type ModerationVerdict = 'approve' | 'reject' | 'manual'

/** 投稿审核结构化输出（moderation_lib.php） */
export interface ModerationResult {
  verdict: ModerationVerdict
  /** ≤20 字原因 */
  reason: string
  tags: string[]
}

/** Agent 审核结论白名单 */
export type AgentVerdict = 'approved' | 'rejected' | 'manual'

/** Agent 结构化输出（ai_agent_lib.php） */
export interface AgentResult {
  verdict: AgentVerdict
  /** 0~1 */
  confidence: number
  /** 逐条可读理由，单条限 120 字 */
  reasons: string[]
  notes?: string
}

/* ------------------------------------------------------------------ */
/* Function Calling 工具集（冻结 5 个）                                */
/* ------------------------------------------------------------------ */

export type AiToolName =
  | 'search_artworks'
  | 'get_artwork_detail'
  | 'list_rankings'
  | 'get_announcements'
  | 'check_mahjong_room_status'

/* ------------------------------------------------------------------ */
/* RAG 检索溯源                                                        */
/* ------------------------------------------------------------------ */

/** 来源类型 */
export type AiSourceKind = 'artwork' | 'announcement' | 'faq' | 'page'

/** 一条检索来源（供 AiSourceList 展示，可点击跳转） */
export interface AiSource {
  kind: AiSourceKind
  /** 展示标题，如作品名/公告标题 */
  title: string
  /** 跳转目标：站内路由路径或 URL */
  href?: string
  /** 作品 ID / 公告 ID，便于精确跳转 */
  id?: number | string
  /** 命中片段摘要（可选，≤120 字） */
  snippet?: string
}

/* ------------------------------------------------------------------ */
/* 生成式 UI 块（P1-11）                                               */
/* ------------------------------------------------------------------ */

/** 作品卡片项（只含已公开的标题级字段，不含正文） */
export interface AiUiArtworkItem {
  id: number
  title: string
  category?: string
  /** 最多 3 个 */
  tags?: string[]
  likes?: number
  /** 站内路由，如 /artwork/12 */
  url?: string
}

export interface AiUiRankingItem {
  rank: number
  title: string
  likes?: number
  url?: string
}

export interface AiUiAnnouncementItem {
  title: string
  date?: string
}

/**
 * 生成式 UI 块。
 * 前端只按 type 白名单渲染，未知 type 一律忽略（老前端遇新块不崩）。
 */
export type AiUiBlock =
  | { type: 'artwork_cards'; title?: string; items: AiUiArtworkItem[] }
  | { type: 'ranking_list'; title?: string; items: AiUiRankingItem[] }
  | { type: 'announcement_list'; title?: string; items: AiUiAnnouncementItem[] }

/** 已知 UI 块类型（运行时白名单，与后端 ai_tool_ui_blocks() 对齐） */
export const AI_UI_BLOCK_TYPES = ['artwork_cards', 'ranking_list', 'announcement_list'] as const

/* ------------------------------------------------------------------ */
/* 思考轨迹（AiThinkingTrace 消费，P1-13 补齐）                        */
/* ------------------------------------------------------------------ */

/**
 * 思考轨迹中的一步。
 * 注意与 `AgentStep` 的区别：那个是落库/日志用的模型（`type` + `tool`），
 * 本类型是渲染时间线用的形状（`kind` + `phase`/`text`/`name`），二者字段名不同，
 * 由 ChatBot 在收到 SSE 帧时转换（勿混用）。
 */
export interface AiTraceStep {
  id: string | number
  kind: 'thinking' | 'tool'
  /** kind='thinking'：阶段键（映射为「理解问题/查询数据/整理回答」） */
  phase?: string
  /** kind='thinking'：本步文案 */
  text?: string
  /** kind='tool'：工具名（进 title，不做主文案） */
  name?: string
  /** kind='tool'：人话摘要，如「检索作品 · 命中 3 条」 */
  label?: string
  /** kind='tool'：是否成功 */
  ok?: boolean
  /** 耗时（毫秒）；两类步骤共用 */
  ms?: number | null
}

/* ------------------------------------------------------------------ */
/* AI 消息模型（前端会话状态机用）                                     */
/* ------------------------------------------------------------------ */

export type AiMessageRole = 'user' | 'assistant' | 'system'

/** 一条 AI 对话消息 */
export interface AiMessage {
  id: string
  role: AiMessageRole
  text: string
  streaming?: boolean
  /** 思考/工具轨迹（assistant 消息） */
  steps?: AgentStep[]
  /** 检索来源（RAG 溯源） */
  sources?: AiSource[]
  /** 生成式 UI 块（P1-11） */
  ui?: AiUiBlock[]
  createdAt: number
}

/** Agent 执行轨迹的一步（P1-2 时间线） */
export interface AgentStep {
  type: 'thinking' | 'tool_call' | 'delta' | 'error'
  label?: string
  tool?: AiToolName | string
  ok?: boolean
  ms?: number
  sources?: AiSource[]
}

/* ------------------------------------------------------------------ */
/* W8 Agent 运行时（/api/agent/agent_run.php）                          */
/* ------------------------------------------------------------------ */

/** `plan` 帧：本次规划出的步骤（最多 4 步） */
export interface AgentPlanStep {
  id: number
  tool: string
  label: string
}

/** `observation` 帧：某一步的执行摘要 */
export interface AgentObservation {
  step_id: number
  tool: string
  ok: boolean
  summary: string
  refs?: AiSource[]
}

/** 素材卡条目（与后端 search_assets / get_asset 的 data.items 对齐） */
export interface AgentAssetItem {
  id: number
  title: string
  author?: string | null
  kind: string
  width?: number | null
  height?: number | null
  thumb_path?: string | null
  license_code?: string
  license_name?: string
  commercial_ok?: boolean
  attribution_required?: boolean
  attribution_text?: string
  source_name?: string
  source_url?: string
  href?: string
  tags?: string[]
}

/** 许可卡（check_license 的 ui 块） */
export interface AgentLicenseItem {
  license_name: string
  commercial_ok: boolean
  attribution_required: boolean
  attribution_text?: string
  download_ok?: boolean
  export_ok?: boolean
  notes?: string[]
}

/** 知识库卡条目（search_kb 的 data.items） */
export interface AgentKbItem {
  id: number
  type: string
  title: string
  summary?: string
  license_name?: string
  href?: string
}

/**
 * 助手页生成式 UI 块（W8）。
 * 与客服的 `AiUiBlock` 分开：这里多了素材卡 / 许可卡 / 知识库卡，
 * 且后端 `done.ui` 是 `{ blocks: [...] }` 而不是数组。
 */
export type AssistantUiBlock =
  | { type: 'asset_cards'; title?: string; items: AgentAssetItem[] }
  | { type: 'asset_card'; title?: string; items: AgentAssetItem[] }
  | { type: 'license_card'; title?: string; items: AgentLicenseItem[] }
  | { type: 'kb_cards'; title?: string; items: AgentKbItem[] }

/** 助手页 UI 块白名单（未知类型静默忽略） */
export const ASSISTANT_UI_BLOCK_TYPES = ['asset_cards', 'asset_card', 'license_card', 'kb_cards'] as const

/** `done` 帧（助手端点）额外字段。`ui` 形状与客服端点不同，故先 Omit 再声明 */
export interface AgentDone extends Omit<SseDone, 'ui'> {
  run_id?: number
  /** 本次估算成本（元） */
  cost?: number
  /** 实际执行步数 */
  steps?: number
  ai_generated?: boolean
  /** 降级归因：no_keys / plan_parse_fail / timeout / cost_cap / answer_fail；空串=未降级 */
  fallback_reason?: string
  /** 本轮规划是否命中缓存（30 分钟内同一目标复用） */
  plan_cache_hit?: boolean
  /** 会话 id：仅登录用户有值；匿名恒为 0 */
  conversation_id?: number
  /** 助手端点的 ui 是对象而不是数组 */
  ui?: { blocks?: AssistantUiBlock[] }
}

/* ------------------------------------------------------------------ */
/* W8 后台「筒长」Agent UI 块                                          */
/* ------------------------------------------------------------------ */

/** 指标卡（asset_stats / report_card 共用） */
export interface AdminStatItem {
  label: string
  value: string | number
  hint?: string
}

/** 初筛清单条目 */
export interface AdminAuditItem {
  id: number
  title: string
  status: string
  status_label: string
  license_name: string
  issues: string[]
  href: string
}

/** 后台检索行 */
export interface AdminAssetRow {
  id: number
  title: string
  status: string
  status_label: string
  kind: string
  author: string
  license_name: string
  source_name: string
  created_at: string
  href: string
}

/** 后台 Agent 的生成式 UI 块（白名单，未知类型忽略） */
export type AdminAgentUiBlock =
  | { type: 'stat_cards'; title?: string; items: AdminStatItem[] }
  | { type: 'audit_list'; title?: string; items: AdminAuditItem[] }
  | { type: 'asset_rows'; title?: string; items: AdminAssetRow[] }
  | { type: 'report_card'; title?: string; items: AdminStatItem[] }

export const ADMIN_AGENT_UI_BLOCK_TYPES = ['stat_cards', 'audit_list', 'asset_rows', 'report_card'] as const

/** 控制台概览（api/admin/agent_console.php） */
export interface AgentConsoleTotals {
  runs: number
  ok: number
  limited: number
  error: number
  success_rate: number
  avg_steps: number
  avg_cost: number
  total_cost: number
  /** 窗口内命中规划缓存的运行数 */
  plan_cache_hits: number
  tool_calls: number
  front: number
  admin: number
}

export interface AgentConsoleTool {
  tool: string
  calls: number
  ok: number
  fail: number
  success_rate: number
  avg_ms: number
}

export interface AgentConsoleIpDaily {
  ip_hash: string
  runs: number
  cost: number
  run_limit: number
  cost_limit: number
}

export interface AgentConsoleFallbackReason {
  reason: string
  label: string
  runs: number
}

export interface AgentConsoleRun {
  id: number
  user_id: number | null
  user_name: string
  agent: string
  goal: string
  status: string
  status_label: string
  /** 降级归因；空串表示未降级 */
  fallback_reason?: string
  plan_cache_hit?: boolean
  step_count: number
  tool_calls: number
  cost_yuan: number
  duration_ms: number
  created_at: string
}

export interface AgentConsoleSummary {
  window: { days: number; trend_days: number }
  totals: AgentConsoleTotals
  today: { runs: number; cost: number }
  top_tools: AgentConsoleTool[]
  trend: Array<{ date: string; runs: number; cost: number }>
  ip_daily: AgentConsoleIpDaily[]
  fallback_reasons: AgentConsoleFallbackReason[]
  recent: AgentConsoleRun[]
}

/** 小筒会话历史（服务端，仅登录用户） */
export interface AgentConversation {
  id: number
  title: string
  message_count: number
  created_at: string
  updated_at: string
}

export interface AgentConversationMessage {
  id: number
  role: 'user' | 'assistant'
  content: string
  run_id: number | null
  sources: AiSource[]
  created_at: string
}

export interface AgentConversationDetail {
  conversation: AgentConversation
  messages: AgentConversationMessage[]
}

export interface AgentConsoleStep {
  step_no: number
  tool: string
  args: Record<string, unknown>
  ok: boolean
  summary: string
  duration_ms: number
  created_at: string
}

export interface AgentConsoleRunDetail {
  run: AgentConsoleRun & { plan: AgentPlanStep[] }
  steps: AgentConsoleStep[]
}
