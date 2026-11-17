<template>
  <div class="admin-billing">
    <h1 class="page-title">会员与订单</h1>
    <p class="page-sub">
      套餐额度同时决定「打包导出」与「小筒助手」的每日上限；当前使用模拟支付，也支持手动开通或兑换码，不发生真实扣款。
    </p>

    <div class="kpis">
      <div class="kpi"><span>近 30 天已付</span><b>{{ stats.paid_30d }}</b><small>笔</small></div>
      <div class="kpi"><span>近 30 天流水</span><b>¥{{ stats.revenue_30d.toFixed(2) }}</b></div>
      <div class="kpi"><span>生效订阅</span><b>{{ stats.active_subs }}</b><small>人</small></div>
      <div class="kpi"><span>待支付订单</span><b>{{ stats.pending_orders }}</b><small>笔</small></div>
    </div>

    <div class="card">
      <el-tabs v-model="tab" @tab-change="onTabChange">
        <el-tab-pane label="订单" name="orders">
          <div class="toolbar">
            <el-select v-model="orderFilter.status" placeholder="全部状态" clearable style="width: 130px" @change="loadOrders(1)">
              <el-option label="待支付" value="pending" />
              <el-option label="已支付" value="paid" />
              <el-option label="已取消" value="cancelled" />
              <el-option label="已退款" value="refunded" />
            </el-select>
            <el-select v-model="orderFilter.plan" placeholder="全部套餐" clearable style="width: 140px" @change="loadOrders(1)">
              <el-option v-for="p in plans" :key="p.code" :label="p.name" :value="p.code" />
            </el-select>
            <el-input v-model="orderFilter.q" placeholder="订单号 / 用户名" clearable style="width: 200px" @keyup.enter="loadOrders(1)" />
            <el-button @click="loadOrders(1)">查询</el-button>
            <span class="spacer"></span>
            <el-button type="primary" @click="openGrant">手动开通</el-button>
          </div>

          <el-table v-loading="loading" :data="orders" stripe style="width: 100%">
            <el-table-column label="订单号" width="200" prop="order_no" />
            <el-table-column label="用户" min-width="150">
              <template #default="{ row }">
                <b>{{ row.nickname || row.username || '—' }}</b>
                <span class="sub">UID {{ row.user_id }}</span>
              </template>
            </el-table-column>
            <el-table-column label="套餐" width="110">
              <template #default="{ row }">{{ planName(row.plan_code) }}</template>
            </el-table-column>
            <el-table-column label="周期" width="80">
              <template #default="{ row }">{{ row.cycle === 'year' ? '年付' : '月付' }}</template>
            </el-table-column>
            <el-table-column label="金额" width="90">
              <template #default="{ row }">¥{{ Number(row.amount).toFixed(2) }}</template>
            </el-table-column>
            <el-table-column label="状态" width="90">
              <template #default="{ row }">
                <el-tag size="small" :type="orderTag(row.status)">{{ orderStatus(row.status) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="来源" width="90">
              <template #default="{ row }">{{ sourceText(row.source) }}</template>
            </el-table-column>
            <el-table-column label="支付渠道" width="100">
              <template #default="{ row }">{{ channelText(row.pay_channel) }}</template>
            </el-table-column>
            <el-table-column label="创建时间" width="165" prop="created_at" />
            <el-table-column label="操作" width="90" fixed="right">
              <template #default="{ row }">
                <el-button v-if="row.status === 'paid'" link type="danger" size="small" @click="refund(row)">退款</el-button>
                <span v-else class="sub">—</span>
              </template>
            </el-table-column>
          </el-table>
          <div class="pager">
            <el-pagination
              v-model:current-page="orderPage"
              :page-size="20"
              :total="orderTotal"
              layout="prev, pager, next, total"
              @current-change="loadOrders"
            />
          </div>
        </el-tab-pane>

        <el-tab-pane label="套餐" name="plans">
          <el-table :data="plans" stripe style="width: 100%">
            <el-table-column label="套餐" min-width="150">
              <template #default="{ row }">
                <b>{{ row.name }}</b>
                <span class="sub">{{ row.code }} · {{ row.tagline || '—' }}</span>
              </template>
            </el-table-column>
            <el-table-column label="月付 / 年付" width="130">
              <template #default="{ row }">¥{{ row.price_month }} / ¥{{ row.price_year }}</template>
            </el-table-column>
            <el-table-column label="导出包/日" width="110">
              <template #default="{ row }">{{ row.limits?.export?.unlimited ? '不限' : row.limits?.export?.packs_per_day }}</template>
            </el-table-column>
            <el-table-column label="单包张数" width="100">
              <template #default="{ row }">{{ row.limits?.export?.items_per_pack }}</template>
            </el-table-column>
            <el-table-column label="助手次数/日" width="110">
              <template #default="{ row }">{{ row.limits?.agent_runs_per_day }}</template>
            </el-table-column>
            <el-table-column label="前台可见" width="100">
              <template #default="{ row }">
                <el-tag size="small" :type="row.is_public ? 'success' : 'info'">{{ row.is_public ? '公开' : '仅后台' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="启用" width="80">
              <template #default="{ row }">
                <el-tag size="small" :type="row.enabled ? 'success' : 'danger'">{{ row.enabled ? '是' : '否' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="操作" width="90" fixed="right">
              <template #default="{ row }">
                <el-button link type="primary" size="small" @click="openPlan(row)">编辑</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane label="订阅" name="subs">
          <div class="toolbar">
            <span class="sub">按到期时间倒序，最多 10 条；完整用户列表请在「用户管理」查询。</span>
            <span class="spacer"></span>
            <el-button type="primary" @click="openGrant">手动开通 / 顺延</el-button>
          </div>
          <el-table :data="subs" stripe style="width: 100%">
            <el-table-column label="用户" min-width="160">
              <template #default="{ row }">
                <b>{{ row.nickname || row.username }}</b>
                <span class="sub">UID {{ row.user_id }}</span>
              </template>
            </el-table-column>
            <el-table-column label="套餐" width="110">
              <template #default="{ row }">{{ planName(row.plan_code) }}</template>
            </el-table-column>
            <el-table-column label="开通时间" width="165" prop="started_at" />
            <el-table-column label="到期时间" width="165" prop="expires_at" />
            <el-table-column label="状态" width="90">
              <template #default="{ row }">
                <el-tag size="small" :type="row.status === 'active' ? 'success' : 'info'">{{ subStatus(row.status) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="来源" width="90">
              <template #default="{ row }">{{ sourceText(row.source) }}</template>
            </el-table-column>
            <el-table-column label="操作" width="90" fixed="right">
              <template #default="{ row }">
                <el-button v-if="row.status === 'active'" link type="danger" size="small" @click="cancelSub(row)">退订</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane label="兑换码" name="codes">
          <div class="toolbar">
            <span class="sub">兑换码一次可用 1–1000 次；兑换后按自然月顺延，不可退款。</span>
            <span class="spacer"></span>
            <el-button type="primary" @click="openCodes">生成兑换码</el-button>
          </div>
          <el-table :data="codes" stripe style="width: 100%">
            <el-table-column label="兑换码" width="180" prop="code" />
            <el-table-column label="套餐" width="110">
              <template #default="{ row }">{{ planName(row.plan_code) }}</template>
            </el-table-column>
            <el-table-column label="时长" width="90">
              <template #default="{ row }">{{ row.months }} 个月</template>
            </el-table-column>
            <el-table-column label="已用 / 可用" width="120">
              <template #default="{ row }">{{ row.used_count }} / {{ row.max_uses }}</template>
            </el-table-column>
            <el-table-column label="过期时间" width="165">
              <template #default="{ row }">{{ row.expires_at || '不过期' }}</template>
            </el-table-column>
            <el-table-column label="备注" min-width="140">
              <template #default="{ row }">{{ row.note || '—' }}</template>
            </el-table-column>
          </el-table>
        </el-tab-pane>
      </el-tabs>
    </div>

    <!-- 套餐编辑 -->
    <el-dialog v-model="planDialog" title="编辑套餐" width="560px" :close-on-click-modal="false">
      <el-form label-width="110px">
        <el-form-item label="套餐">
          <el-input :model-value="`${planForm.name}（${planForm.code}）`" disabled />
        </el-form-item>
        <el-form-item label="名称">
          <el-input v-model="planForm.name" maxlength="64" />
        </el-form-item>
        <el-form-item label="一句话卖点">
          <el-input v-model="planForm.tagline" maxlength="128" />
        </el-form-item>
        <el-form-item label="月付（元）">
          <el-input-number v-model="planForm.price_month" :min="0" :precision="2" :step="1" />
        </el-form-item>
        <el-form-item label="年付（元）">
          <el-input-number v-model="planForm.price_year" :min="0" :precision="2" :step="10" />
        </el-form-item>
        <el-form-item label="导出包/日">
          <el-input-number v-model="planForm.packs" :min="0" :step="1" />
          <span class="hint">0 且勾选「不限」时表示不限包数</span>
        </el-form-item>
        <el-form-item label="单包张数">
          <el-input-number v-model="planForm.items" :min="1" :max="500" />
        </el-form-item>
        <el-form-item label="单包体积">
          <el-input-number v-model="planForm.maxMb" :min="1" :max="2048" />
          <span class="hint">MB</span>
        </el-form-item>
        <el-form-item label="最小间隔">
          <el-input-number v-model="planForm.interval" :min="0" :max="600" />
          <span class="hint">秒</span>
        </el-form-item>
        <el-form-item label="助手次数/日">
          <el-input-number v-model="planForm.agent" :min="1" :max="100000" />
        </el-form-item>
        <el-form-item label="前台可见">
          <el-switch v-model="planForm.is_public" />
        </el-form-item>
        <el-form-item label="启用">
          <el-switch v-model="planForm.enabled" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="planDialog = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="savePlan">保存</el-button>
      </template>
    </el-dialog>

    <!-- 手动开通 -->
    <el-dialog v-model="grantDialog" title="手动开通 / 顺延订阅" width="520px" :close-on-click-modal="false">
      <el-form label-width="90px">
        <el-form-item label="用户" required>
          <el-select
            v-model="grantForm.userId"
            filterable
            remote
            reserve-keyword
            :remote-method="searchUsers"
            :loading="userLoading"
            placeholder="输入用户名或昵称搜索"
            style="width: 100%"
          >
            <el-option
              v-for="u in userOptions"
              :key="u.id"
              :label="`${u.nickname || u.username}（@${u.username} / UID ${u.id}）`"
              :value="u.id"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="套餐" required>
          <el-select v-model="grantForm.planCode" style="width: 100%">
            <el-option v-for="p in plans" :key="p.code" :label="p.name" :value="p.code" />
          </el-select>
        </el-form-item>
        <el-form-item label="时长" required>
          <el-input-number v-model="grantForm.months" :min="1" :max="36" />
          <span class="hint">个月（按自然月顺延，可与剩余时长叠加）</span>
        </el-form-item>
        <el-form-item label="备注">
          <el-input v-model="grantForm.note" maxlength="100" placeholder="例如：合作方试用 / 活动补偿" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="grantDialog = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submitGrant">开通</el-button>
      </template>
    </el-dialog>

    <!-- 生成兑换码 -->
    <el-dialog v-model="codeDialog" title="生成兑换码" width="560px" :close-on-click-modal="false">
      <el-form label-width="100px">
        <el-form-item label="套餐" required>
          <el-select v-model="codeForm.planCode" style="width: 100%">
            <el-option v-for="p in plans" :key="p.code" :label="p.name" :value="p.code" />
          </el-select>
        </el-form-item>
        <el-form-item label="时长" required>
          <el-input-number v-model="codeForm.months" :min="1" :max="36" />
          <span class="hint">个月</span>
        </el-form-item>
        <el-form-item label="数量" required>
          <el-input-number v-model="codeForm.count" :min="1" :max="50" />
          <span class="hint">个（单次最多 50）</span>
        </el-form-item>
        <el-form-item label="每码可用">
          <el-input-number v-model="codeForm.maxUses" :min="1" :max="1000" />
          <span class="hint">次</span>
        </el-form-item>
        <el-form-item label="过期时间">
          <el-date-picker
            v-model="codeForm.expiresAt"
            type="datetime"
            value-format="YYYY-MM-DD HH:mm:ss"
            placeholder="不填则不过期"
            style="width: 100%"
          />
        </el-form-item>
        <el-form-item label="备注">
          <el-input v-model="codeForm.note" maxlength="100" placeholder="例如：双十一活动" />
        </el-form-item>
      </el-form>
      <div v-if="madeCodes.length" class="made">
        <p>本次生成（复制后分发）：</p>
        <code v-for="c in madeCodes" :key="c">{{ c }}</code>
      </div>
      <template #footer>
        <el-button @click="codeDialog = false">关闭</el-button>
        <el-button type="primary" :loading="saving" @click="submitCodes">生成</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAdminBillingApi } from '@/api/billing'
import type { AdminPlanRow, AdminOrderRow, AdminSubscriptionRow, AdminCodeRow } from '@/api/billing'

interface UserOption {
  id: number
  username: string
  nickname?: string | null
}

const api = useAdminApi()
const billing = useAdminBillingApi()

const tab = ref('orders')
const loading = ref(false)
const saving = ref(false)

const stats = reactive({ paid_30d: 0, revenue_30d: 0, active_subs: 0, pending_orders: 0 })
const plans = ref<AdminPlanRow[]>([])
const orders = ref<AdminOrderRow[]>([])
const subs = ref<AdminSubscriptionRow[]>([])
const codes = ref<AdminCodeRow[]>([])

const orderFilter = reactive({ status: '', plan: '', q: '' })
const orderPage = ref(1)
const orderTotal = ref(0)

const planDialog = ref(false)
const planForm = reactive({
  code: '',
  name: '',
  tagline: '',
  price_month: 0,
  price_year: 0,
  packs: 0,
  items: 1,
  maxMb: 20,
  interval: 60,
  agent: 20,
  is_public: true,
  enabled: true
})

const grantDialog = ref(false)
const userLoading = ref(false)
const userOptions = ref<UserOption[]>([])
const grantForm = reactive({ userId: 0, planCode: '', months: 1, note: '' })

const codeDialog = ref(false)
const codeForm = reactive({ planCode: '', months: 1, count: 1, maxUses: 1, expiresAt: '', note: '' })
const madeCodes = ref<string[]>([])

function unwrap<T>(res: unknown): T | null {
  const rec = res as { success?: boolean; data?: Record<string, unknown> } | null
  if (!rec) return null
  if (rec.data && typeof rec.data === 'object') return rec.data as T
  return rec as T
}

function planName(code: string): string {
  const hit = plans.value.find((p) => p.code === code)
  return hit ? hit.name : code
}

function orderStatus(s: string): string {
  return { pending: '待支付', paid: '已支付', cancelled: '已取消', refunded: '已退款' }[s] || s
}

function orderTag(s: string): 'success' | 'warning' | 'info' | 'danger' {
  if (s === 'paid') return 'success'
  if (s === 'pending') return 'warning'
  if (s === 'refunded') return 'danger'
  return 'info'
}

function subStatus(s: string): string {
  return { active: '生效中', expired: '已过期', cancelled: '已退订' }[s] || s
}

function sourceText(s: string): string {
  return { manual: '后台开通', redeem: '兑换码', payment: '在线支付' }[s] || s
}

function channelText(c: string): string {
  if (!c) return '—'
  return { mock: '模拟支付', alipay: '支付宝', wechat: '微信支付' }[c] || c
}

async function loadOverview(): Promise<void> {
  loading.value = true
  try {
    const res = await billing.getOverview()
    const data = unwrap<{
      stats: { paid_30d: number; revenue_30d: number; active_subs: number; pending_orders: number }
      plans: AdminPlanRow[]
      orders: AdminOrderRow[]
      subscriptions: AdminSubscriptionRow[]
      codes: AdminCodeRow[]
    }>(res)
    if (!data) {
      ElMessage.error('概览加载失败')
      return
    }
    Object.assign(stats, data.stats || {})
    plans.value = Array.isArray(data.plans) ? data.plans : []
    orders.value = Array.isArray(data.orders) ? data.orders : []
    subs.value = Array.isArray(data.subscriptions) ? data.subscriptions : []
    codes.value = Array.isArray(data.codes) ? data.codes : []
    orderTotal.value = orders.value.length
  } catch (e) {
    console.error('[AdminBilling] 概览加载失败', e)
    ElMessage.error('概览加载失败')
  } finally {
    loading.value = false
  }
}

async function loadOrders(page = 1): Promise<void> {
  loading.value = true
  orderPage.value = page
  try {
    const res = await billing.getOrders({
      status: orderFilter.status,
      plan: orderFilter.plan,
      q: orderFilter.q,
      page
    })
    const data = unwrap<{ orders: AdminOrderRow[]; total: number }>(res)
    orders.value = data && Array.isArray(data.orders) ? data.orders : []
    orderTotal.value = data && typeof data.total === 'number' ? data.total : orders.value.length
  } catch (e) {
    console.error('[AdminBilling] 订单加载失败', e)
    ElMessage.error('订单加载失败')
  } finally {
    loading.value = false
  }
}

async function loadCodes(): Promise<void> {
  try {
    const res = await billing.getCodes()
    const data = unwrap<{ codes: AdminCodeRow[] }>(res)
    codes.value = data && Array.isArray(data.codes) ? data.codes : []
  } catch (e) {
    console.error('[AdminBilling] 兑换码加载失败', e)
  }
}

function onTabChange(name: string | number): void {
  if (name === 'orders') loadOrders(1)
  if (name === 'codes') loadCodes()
  if (name === 'subs' || name === 'plans') loadOverview()
}

function openPlan(row: AdminPlanRow): void {
  const exp = row.limits?.export || {}
  planForm.code = row.code
  planForm.name = row.name
  planForm.tagline = row.tagline || ''
  planForm.price_month = Number(row.price_month) || 0
  planForm.price_year = Number(row.price_year) || 0
  planForm.packs = Number(exp.packs_per_day) || 0
  planForm.items = Number(exp.items_per_pack) || 1
  planForm.maxMb = Math.max(1, Math.round((Number(exp.max_bytes) || 0) / 1024 / 1024))
  planForm.interval = Number(exp.min_interval) || 0
  planForm.agent = Number(row.limits?.agent_runs_per_day) || 20
  planForm.is_public = !!row.is_public
  planForm.enabled = !!row.enabled
  planDialog.value = true
}

async function savePlan(): Promise<void> {
  const f = planForm
  if (!f.code) return
  saving.value = true
  try {
    const res = await billing.savePlan({
      code: f.code,
      name: f.name,
      tagline: f.tagline,
      price_month: f.price_month,
      price_year: f.price_year,
      is_public: f.is_public ? 1 : 0,
      enabled: f.enabled ? 1 : 0,
      limits: {
        packs_per_day: f.packs,
        items_per_pack: f.items,
        max_bytes: Math.round(f.maxMb * 1024 * 1024),
        min_interval: f.interval,
        agent_runs_per_day: f.agent
      }
    })
    const rec = res as { success?: boolean; message?: string }
    if (rec.success) {
      ElMessage.success('已保存')
      planDialog.value = false
      await loadOverview()
    } else {
      ElMessage.error(rec.message || '保存失败')
    }
  } catch (e) {
    console.error('[AdminBilling] 保存套餐失败', e)
    ElMessage.error('保存失败')
  } finally {
    saving.value = false
  }
}

async function searchUsers(keyword: string): Promise<void> {
  const kw = keyword.trim()
  if (!kw) {
    userOptions.value = []
    return
  }
  userLoading.value = true
  try {
    const res = await api.getUsers({ search: kw, page: 1 })
    const data = unwrap<{ users: UserOption[] }>(res)
    userOptions.value = data && Array.isArray(data.users) ? data.users : []
  } catch (e) {
    console.error('[AdminBilling] 用户搜索失败', e)
  } finally {
    userLoading.value = false
  }
}

function openGrant(): void {
  grantForm.userId = 0
  grantForm.planCode = plans.value[1]?.code || 'creator'
  grantForm.months = 1
  grantForm.note = ''
  userOptions.value = []
  grantDialog.value = true
}

async function submitGrant(): Promise<void> {
  if (!grantForm.userId) {
    ElMessage.warning('请选择用户')
    return
  }
  if (!grantForm.planCode) {
    ElMessage.warning('请选择套餐')
    return
  }
  saving.value = true
  try {
    const res = await billing.openSubscription({
      user_id: grantForm.userId,
      plan_code: grantForm.planCode,
      months: grantForm.months,
      note: grantForm.note
    })
    const rec = res as { success?: boolean; message?: string }
    if (rec.success) {
      ElMessage.success(rec.message || '已开通')
      grantDialog.value = false
      await loadOverview()
    } else {
      ElMessage.error(rec.message || '开通失败')
    }
  } catch (e) {
    console.error('[AdminBilling] 开通失败', e)
    ElMessage.error('开通失败')
  } finally {
    saving.value = false
  }
}

async function cancelSub(row: AdminSubscriptionRow): Promise<void> {
  try {
    await ElMessageBox.confirm(
      `确定给 ${row.nickname || row.username} 退订吗？退订后立即恢复免费额度。`,
      '退订',
      { confirmButtonText: '退订', cancelButtonText: '取消', type: 'warning' }
    )
  } catch {
    return
  }
  const res = await billing.cancelSubscription(row.user_id)
  const rec = res as { success?: boolean; message?: string }
  if (rec.success) {
    ElMessage.success(rec.message || '已退订')
    loadOverview()
  } else {
    ElMessage.error(rec.message || '退订失败')
  }
}

async function refund(row: AdminOrderRow): Promise<void> {
  try {
    await ElMessageBox.confirm(
      `确定给订单 ${row.order_no} 标记退款吗？若订阅由这笔订单开通，会同时结束订阅。`,
      '退款',
      { confirmButtonText: '退款', cancelButtonText: '取消', type: 'warning' }
    )
  } catch {
    return
  }
  const res = await billing.refundOrder(row.id)
  const rec = res as { success?: boolean; message?: string }
  if (rec.success) {
    ElMessage.success(rec.message || '已退款')
    await loadOrders(orderPage.value)
    await loadOverview()
  } else {
    ElMessage.error(rec.message || '退款失败')
  }
}

function openCodes(): void {
  codeForm.planCode = plans.value[1]?.code || 'creator'
  codeForm.months = 1
  codeForm.count = 1
  codeForm.maxUses = 1
  codeForm.expiresAt = ''
  codeForm.note = ''
  madeCodes.value = []
  codeDialog.value = true
}

async function submitCodes(): Promise<void> {
  if (!codeForm.planCode) {
    ElMessage.warning('请选择套餐')
    return
  }
  saving.value = true
  try {
    const res = await billing.createCodes({
      plan_code: codeForm.planCode,
      months: codeForm.months,
      count: codeForm.count,
      max_uses: codeForm.maxUses,
      expires_at: codeForm.expiresAt,
      note: codeForm.note
    })
    const data = unwrap<{ codes: string[]; message?: string }>(res)
    const rec = res as { success?: boolean; message?: string }
    if (rec.success && data) {
      madeCodes.value = Array.isArray(data.codes) ? data.codes : []
      ElMessage.success(rec.message || '已生成')
      await loadCodes()
    } else {
      ElMessage.error(rec.message || '生成失败')
    }
  } catch (e) {
    console.error('[AdminBilling] 生成兑换码失败', e)
    ElMessage.error('生成失败')
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadOverview()
  await loadOrders(1)
})
</script>

<style scoped>
.admin-billing {
  padding: 24px;
  color: var(--text);
}
.page-title {
  margin: 0 0 6px;
  font-size: 24px;
  font-weight: 600;
}
.page-sub {
  margin: 0 0 20px;
  color: var(--text-dim);
  font-size: 13px;
}
.kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}
.kpi {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 14px 16px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface);
}
.kpi span {
  color: var(--text-dim);
  font-size: 12px;
}
.kpi b {
  font-size: 22px;
}
.kpi small {
  color: var(--text-dim);
}
.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 18px;
}
.toolbar {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}
.spacer {
  flex: 1;
}
.sub {
  display: block;
  margin-top: 2px;
  color: var(--text-dim);
  font-size: 12px;
}
.hint {
  margin-left: 8px;
  color: var(--text-dim);
  font-size: 12px;
}
.pager {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}
.made {
  margin-top: 8px;
  padding: 12px;
  border: 1px dashed var(--border);
  border-radius: 8px;
}
.made p {
  margin: 0 0 8px;
  color: var(--text-dim);
  font-size: 12px;
}
.made code {
  display: inline-block;
  margin: 0 8px 6px 0;
  padding: 2px 8px;
  border-radius: 4px;
  background: var(--bg);
  font-size: 13px;
}
</style>
