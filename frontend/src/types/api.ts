/**
 * 非 AI 域接口类型（P1-14）
 *
 * 与 `output/API接口文档.md` 对齐：本文件只声明**前端实际调用**的接口请求/响应形状。
 * 维护约定：接口契约变更时，**先改文档、再改本文件**，两者必须同步（避免"文档说是 A、
 * 代码按 B 写"的漂移）。
 *
 * 说明：本文件为纯类型声明，不产生运行时代码；现有 .js / .vue 可渐进导入。
 */

/* ------------------------------------------------------------------ */
/* 通用响应封装                                                        */
/* ------------------------------------------------------------------ */

/**
 * 站点统一响应封装。
 * 后端仍在 `{ok,msg}` 与 `{success,message,data}` 之间过渡（见 useApi.js 的 normalizeResponse），
 * 故这里把两套字段都标为可选，消费方**以 useApi 归一后的结果为准**。
 */
export interface ApiResponse<T = unknown> {
  success: boolean
  ok: boolean
  message: string
  msg: string
  data: T | null
  /** HTTP 状态码（useApi 注入） */
  _status?: number
}

/** 列表类接口的通用返回 */
export interface ApiListData<T> {
  items: T[]
  total?: number
}

/* ------------------------------------------------------------------ */
/* 会话与鉴权                                                          */
/* ------------------------------------------------------------------ */

/** POST /api/login.php */
export interface LoginRequest {
  account: string
  password: string
  /** 图形/滑块验证码（后端启用时必填） */
  captcha?: string
}

export interface LoginResponse {
  ok: boolean
  msg?: string
  /** 登录后的角色，管理员为 'admin' */
  role?: string
  user?: { id: number; nickname?: string; avatar?: string }
}

/** GET /api/check_session.php */
export interface CheckSessionResponse {
  ok: boolean
  logged_in: boolean
  /** 写操作需在 X-CSRF-Token 头回传 */
  csrf_token?: string
  user?: { id: number; nickname?: string; role?: string }
}

/* ------------------------------------------------------------------ */
/* 后台写入（示例：与 API接口文档.md 的字段同名）                       */
/* ------------------------------------------------------------------ */

/** POST /api/admin/ai_writer.php 的 action 白名单（与后端 $allowed 一致） */
export type AiWriterAction = 'polish' | 'expand' | 'simplify' | 'translate_en' | 'translate_ja' | 'extract_tags' | 'image_meta'

export interface AiWriterRequest {
  action: AiWriterAction
  /** 原文或「线索」（image_meta 时为线索） */
  text: string
  /** 使用场景说明（可选） */
  context?: string
}

/** POST /api/admin/submissions.php 的动作 */
export type SubmissionAction = 're_ai' | 'apply_meta'

export interface SubmissionApplyMetaRequest {
  action: 'apply_meta'
  id: number
  /** AI 产出的简介（人工采纳后写入 payload） */
  description?: string
  /** AI 产出的标签（人工采纳后写入 payload，最多 8 个） */
  tags?: string[]
}
