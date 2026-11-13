/**
 * 邮件去向相关枚举与文案，「数据概览」与「邮件管理」共用。
 *
 * 文案与后端 api/mail_log_lib.php 的 mail_log_purpose_label() /
 * mail_log_status_label() / MAIL_LOG_CLICK_RESULTS 保持一致；
 * 后端若返回了 purpose_label / status_label 字段，优先采用后端文案（见 mailPurposeLabel）。
 */
import type { TagType } from './aiUsage'

/** 邮件日志行中与文案相关的字段（后端权威文案优先） */
export interface MailLogLabelRow {
  purpose?: string
  purpose_label?: string
  status?: string
  status_label?: string
}

export const MAIL_PURPOSE_LABELS: Record<string, string> = {
  verify: '邮箱验证',
  reset: '重置密码',
  test: '连通性测试',
  notify: '系统通知',
  other: '其他'
}

export const MAIL_STATUS_LABELS: Record<string, string> = {
  pending: '待发送',
  sent: '已发出',
  failed: '发送失败'
}

export const MAIL_CLICK_RESULT_LABELS: Record<string, string> = {
  ok: '点击成功',
  used: '链接已使用',
  expired: '链接已过期',
  mismatch: '校验失败',
  not_found: '链接不存在'
}

/**
 * 邮件种类文案。row.purpose_label 为后端权威文案，缺失时回退本地映射。
 */
export function mailPurposeLabel(row?: MailLogLabelRow | null): string {
  return row?.purpose_label || MAIL_PURPOSE_LABELS[row?.purpose || ''] || row?.purpose || '其他'
}

/** 邮件种类对应的 el-tag 类型 */
export function mailPurposeTagType(purpose?: string | null): TagType {
  if (purpose === 'verify') return 'primary'
  if (purpose === 'reset') return 'warning'
  return 'info'
}

/**
 * 发送状态文案。row.status_label 为后端权威文案，缺失时回退本地映射。
 */
export function mailStatusLabel(row?: MailLogLabelRow | null): string {
  return row?.status_label || MAIL_STATUS_LABELS[row?.status || ''] || row?.status || ''
}

/** 发送状态对应的 el-tag 类型 */
export function mailStatusTagType(status?: string | null): TagType {
  if (status === 'sent') return 'success'
  if (status === 'failed') return 'danger'
  return 'info'
}

/** 最近一次点击结果文案（ok/used/expired/mismatch/not_found） */
export function mailClickResultLabel(code?: string | null): string {
  return MAIL_CLICK_RESULT_LABELS[code || ''] || code || ''
}
