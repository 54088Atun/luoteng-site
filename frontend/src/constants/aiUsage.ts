/**
 * AI 调用场景枚举与文案，「数据概览」的 AI 用量区块使用。
 *
 * 场景白名单以后端 api/ai_usage_lib.php 的 ai_usage_scenes() 为权威来源，
 * 本文件仅负责中文展示；两端新增场景时需同步（漏加不会出错，只会显示原始英文 scene）。
 */

export const AI_SCENE_LABELS: Record<string, string> = {
  // 客服（含多轮对话）
  chatbot: '智能客服',
  // 前台 L1 短文案
  sign: '写签',
  unlock: '解签',
  luck: '牌运点评',
  countdown: '开牌祝福',
  rain: '听雨短句',
  secret: '隐藏页留言',
  // 后台文案助手
  polish: '文案润色',
  expand: '文案扩写',
  simplify: '文案精简',
  translate_en: '译英',
  translate_ja: '译日',
  extract_tags: '标签提取',
  // P0-8：投稿图片 → 简介/标签建议（有图直读画面，无图退回 OCR + 元数据）
  image_meta: '图片简介/标签',
  // 投稿自动审核
  moderation: '投稿审核',
  // 未识别场景（后端归一后的兜底值）
  generic: '其他'
}

/** el-tag 类型（与 Element Plus 的 type 枚举一致） */
export type TagType = 'primary' | 'success' | 'info' | 'warning' | 'danger'

/**
 * 场景文案。未知 scene 直接原样显示，便于发现后端新增了未登记的场景。
 */
export function aiSceneLabel(scene?: string | null): string {
  const s = String(scene || '').trim()
  if (!s) return '未知'
  return AI_SCENE_LABELS[s] || s
}

/** 场景对应的 el-tag 类型：按「成本敏感度」区分，便于一眼看出哪些是主要开销 */
export function aiSceneTagType(scene?: string | null): TagType {
  const s = String(scene || '')
  if (s === 'chatbot') return 'warning'    // 输入侧占用最大，重点观察
  if (s === 'moderation') return 'danger'  // 直接决定内容能否上线，异常需优先看
  if (['sign', 'unlock', 'luck', 'countdown', 'rain', 'secret'].includes(s)) return 'success'
  return 'info'
}

/**
 * 千分位整数。null / 非数字统一显示为 '0'，避免面板出现 NaN。
 */
export function fmtInt(n: unknown): string {
  const num = Number(n)
  if (!Number.isFinite(num)) return '0'
  return num.toLocaleString('zh-CN')
}

/**
 * token 数的紧凑显示：超过 1 万折算为「x.x万」，避免 KPI 卡片被长数字挤爆。
 * 注意：这里刻意不做单位换算成 K，因为中文界面下「万」更易读。
 */
export function fmtTokens(n: unknown): string {
  const num = Number(n)
  if (!Number.isFinite(num) || num <= 0) return '0'
  if (num >= 10000) return `${(num / 10000).toFixed(1)}万`
  return num.toLocaleString('zh-CN')
}

/** 百分比，保留一位小数（整数则不带小数位） */
export function fmtPct(n: unknown): string {
  const num = Number(n)
  if (!Number.isFinite(num)) return '0%'
  return `${Number.isInteger(num) ? num : num.toFixed(1)}%`
}
