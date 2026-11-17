import { useApi } from '@/composables/useApi'

/** 套餐额度（api/pricing.php 的输出，数字全部来自 plans.limits_json） */
export interface PlanLimitView {
  export_packs_per_day: number
  items_per_pack: number
  agent_runs_per_day: number
  unlimited_export: boolean
}

export interface PlanItem {
  code: string
  name: string
  tagline: string
  price_month: number
  price_year: number
  limits: PlanLimitView
  is_public: number
}

export interface BillingOrderView {
  order_no: string
  plan_code: string
  cycle: 'month' | 'year'
  amount: number
  status: 'pending' | 'paid' | 'cancelled' | 'refunded'
  source: 'manual' | 'redeem' | 'payment'
  created_at: string
  paid_at: string | null
}

export interface BillingSubscriptionView {
  plan_code: string
  plan_name: string
  started_at: string
  expires_at: string
  days_left: number
}

export interface MyBilling {
  ok: boolean
  plan_code: string
  plan_name: string
  subscription: BillingSubscriptionView | null
  limits: {
    export_packs_per_day: number
    items_per_pack: number
    max_bytes: number
    unlimited_export: boolean
    agent_runs_per_day: number
  }
  usage: {
    export_packs_today: number
    agent_runs_today: number
  }
  orders: BillingOrderView[]
}

/** 前台：定价页与个人中心的套餐信息 */
export function useBillingApi() {
  const { get, post } = useApi()

  return {
    getPlans() {
      return get('/pricing.php')
    },

    getMyBilling() {
      return get('/billing.php?action=me')
    },

    createOrder(plan: string, cycle: 'month' | 'year') {
      return post('/billing.php', { action: 'create_order', plan, cycle })
    },

    /** 模拟支付（演示用）：把本人 pending 订单入账并开通订阅 */
    mockPay(orderNo: string) {
      return post('/billing.php', { action: 'mock_pay', order_no: orderNo })
    },

    redeem(code: string) {
      return post('/billing.php', { action: 'redeem', code })
    }
  }
}

/* ---------------- 后台 ---------------- */

export interface AdminPlanRow {
  code: string
  name: string
  tagline: string
  price_month: number
  price_year: number
  is_public: number
  enabled: number
  sort_order: number
  limits: {
    export?: {
      packs_per_day?: number
      items_per_pack?: number
      max_bytes?: number
      min_interval?: number
      unlimited?: boolean
      variants?: string[]
    }
    agent_runs_per_day?: number
  }
}

export interface AdminOrderRow {
  id: number
  order_no: string
  user_id: number
  username: string
  nickname: string
  plan_code: string
  cycle: string
  amount: number
  status: string
  source: string
  pay_channel: string
  paid_at: string | null
  created_at: string
  remark: string
}

export interface AdminSubscriptionRow {
  user_id: number
  username: string
  nickname: string
  plan_code: string
  started_at: string
  expires_at: string
  status: string
  source: string
}

export interface AdminCodeRow {
  id?: number
  code: string
  plan_code: string
  months: number
  max_uses: number
  used_count: number
  expires_at: string | null
  note?: string
  created_at?: string
}

export function useAdminBillingApi() {
  const { get, post } = useApi()

  function qs(params: Record<string, string | number | undefined>): string {
    const sp = new URLSearchParams()
    Object.entries(params).forEach(([k, v]) => {
      if (v !== undefined && v !== '') sp.set(k, String(v))
    })
    return sp.toString()
  }

  return {
    getOverview() {
      return get('/admin/billing.php?action=overview')
    },

    getOrders(params: { status?: string; plan?: string; q?: string; page?: number } = {}) {
      return get(`/admin/billing.php?action=orders&${qs(params)}`)
    },

    getCodes() {
      return get('/admin/billing.php?action=codes')
    },

    savePlan(payload: Record<string, unknown>) {
      return post('/admin/billing.php', { action: 'save_plan', ...payload })
    },

    openSubscription(payload: { user_id: number; plan_code: string; months: number; note?: string }) {
      return post('/admin/billing.php', { action: 'open', ...payload })
    },

    cancelSubscription(userId: number) {
      return post('/admin/billing.php', { action: 'cancel', user_id: userId })
    },

    refundOrder(orderId: number, reason = '') {
      return post('/admin/billing.php', { action: 'refund', order_id: orderId, reason })
    },

    createCodes(payload: {
      plan_code: string
      months: number
      count: number
      max_uses: number
      expires_at?: string
      note?: string
    }) {
      return post('/admin/billing.php', { action: 'create_codes', ...payload })
    }
  }
}
