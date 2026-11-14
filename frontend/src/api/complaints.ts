import { useApi } from '@/composables/useApi'

/** 投诉类型（与 api/complaint_lib.php 一致） */
export interface ComplaintTypeOption {
  code: 'copyright' | 'privacy' | 'license' | 'other'
  label: string
}

export interface ComplaintMeta {
  ok: boolean
  sla_hours: number
  types: ComplaintTypeOption[]
}

export interface ComplaintSubmitPayload {
  asset_id?: number
  claim_type: string
  contact: string
  content: string
  evidence_url?: string
}

/** 前台：投诉提交 */
export function useComplaintApi() {
  const { get, post } = useApi()

  return {
    getMeta() {
      return get('/complaints.php?action=meta')
    },

    submit(payload: ComplaintSubmitPayload) {
      return post('/complaints.php', payload)
    }
  }
}

/* ---------------- 后台 ---------------- */

export interface AdminComplaintRow {
  id: number
  complaint_no: string
  asset_id: number | null
  asset_title: string
  user_id: number | null
  username: string
  contact: string
  claim_type: string
  claim_label: string
  content: string
  evidence_url: string
  status: 'pending' | 'processing' | 'resolved' | 'rejected'
  status_label: string
  action: string
  resolution_note: string
  created_at: string
  first_response_at: string | null
  resolved_at: string | null
  sla_due_at: string
  sla_overdue: boolean
  sla_hours_left: number
}

export interface ComplaintSummary {
  pending: number
  processing: number
  overdue: number
  resolved_30d: number
}

export function useAdminComplaintApi() {
  const { get, post } = useApi()

  function qs(params: Record<string, string | number | undefined>): string {
    const sp = new URLSearchParams()
    Object.entries(params).forEach(([k, v]) => {
      if (v !== undefined && v !== '') sp.set(k, String(v))
    })
    return sp.toString()
  }

  return {
    getSummary() {
      return get('/admin/complaints.php?action=summary')
    },

    getList(params: { status?: string; type?: string; q?: string; page?: number } = {}) {
      return get(`/admin/complaints.php?action=list&${qs(params)}`)
    },

    handle(payload: {
      id: number
      status: 'processing' | 'resolved' | 'rejected'
      disposition?: 'none' | 'takedown' | 'restored'
      note?: string
    }) {
      return post('/admin/complaints.php', { action: 'handle', ...payload })
    }
  }
}
