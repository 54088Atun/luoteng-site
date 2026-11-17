<template>
  <section class="pricing">
    <header class="pricing__head">
      <h1>会员与额度</h1>
      <p class="pricing__sub">
        订阅买到的是更省事的工具：更大的导出包、更低的操作间隔、更多的助手次数。
        站内素材按开放许可分级，CC0 / 公有领域才能打包导出。
      </p>
    </header>

    <div v-if="auth.isLoggedIn" class="mine">
      <div class="mine__main">
        <span class="mine__label">当前套餐</span>
        <strong class="mine__plan">{{ mine?.plan_name || '免费版' }}</strong>
        <span v-if="mine?.subscription" class="mine__expire">
          有效期至 {{ mine.subscription.expires_at.slice(0, 10) }}（剩 {{ mine.subscription.days_left }} 天）
        </span>
        <span v-else class="mine__expire">未订阅 · 按免费额度使用</span>
      </div>
      <div v-if="mine" class="mine__usage">
        <span>今日导出 {{ mine.usage.export_packs_today }} / {{ mine.limits.unlimited_export ? '不限' : mine.limits.export_packs_per_day }}</span>
        <span>今日助手 {{ mine.usage.agent_runs_today }} / {{ mine.limits.agent_runs_per_day }}</span>
      </div>
    </div>

    <div class="cycle">
      <button :class="{ on: cycle === 'month' }" @click="cycle = 'month'">按月</button>
      <button :class="{ on: cycle === 'year' }" @click="cycle = 'year'">按年</button>
      <span class="cycle__hint">年付更划算，按自然月顺延</span>
    </div>

    <div v-if="loading" class="state">加载中…</div>
    <div v-else-if="error" class="state">{{ error }}</div>
    <div v-else class="plans">
      <article v-for="plan in plans" :key="plan.code" class="plan" :class="{ 'plan--hot': plan.code === 'pro', 'plan--current': mine?.plan_code === plan.code }">
        <header class="plan__head">
          <h2>{{ plan.name }}</h2>
          <p class="plan__tagline">{{ plan.tagline }}</p>
          <p class="plan__price">
            <template v-if="priceOf(plan) > 0">
              <span class="plan__cur">¥</span>{{ priceOf(plan) }}
              <small>/{{ cycle === 'year' ? '年' : '月' }}</small>
            </template>
            <template v-else>免费</template>
          </p>
          <p v-if="cycle === 'year' && plan.price_year > 0" class="plan__monthly">
            折合 ¥{{ Math.round(plan.price_year / 12) }}/月
          </p>
        </header>

        <ul class="plan__list">
          <li>导出 <b>{{ plan.limits.unlimited_export ? '不限' : plan.limits.export_packs_per_day }}</b> 个包/日</li>
          <li>单包最多 <b>{{ plan.limits.items_per_pack }}</b> 张</li>
          <li>助手 <b>{{ plan.limits.agent_runs_per_day }}</b> 次/日</li>
          <li>{{ plan.code === 'free' ? '仅缩略图与预览图' : '含原图与授权清单' }}</li>
        </ul>

        <button
          class="plan__cta"
          :disabled="submitting === plan.code"
          @click="choose(plan)"
        >
          <template v-if="plan.code === 'free'">
            {{ mine?.plan_code === 'free' ? '当前套餐' : '免费使用' }}
          </template>
          <template v-else-if="plan.is_public !== 1">联系我们开通</template>
          <template v-else>{{ submitting === plan.code ? '处理中…' : '订阅' + plan.name }}</template>
        </button>
      </article>
    </div>

    <div class="redeem">
      <div>
        <h2>兑换码</h2>
        <p>活动或合作方会发兑换码，兑换后立即生效并顺延有效期。</p>
      </div>
      <div class="redeem__form">
        <input v-model.trim="code" maxlength="32" placeholder="输入兑换码，例如 LTXXXXXXXXXX" @keyup.enter="redeem" />
        <button :disabled="redeeming || !code" @click="redeem">{{ redeeming ? '兑换中…' : '兑换' }}</button>
      </div>
    </div>

    <p v-if="notice" class="notice" :class="{ 'notice--err': noticeErr }">{{ notice }}</p>

    <div v-if="payOrder" class="cashier" role="dialog" aria-modal="true" aria-labelledby="cashier-title">
      <div class="cashier__mask" @click="closeCashier"></div>
      <div class="cashier__panel">
        <header class="cashier__head">
          <h2 id="cashier-title">收银台 <span class="cashier__badge">模拟支付</span></h2>
          <p class="cashier__tip">演示环境：点击「模拟支付成功」即开通，不会跳转支付渠道，也不会产生真实扣款。</p>
        </header>
        <dl class="cashier__rows">
          <div class="cashier__row">
            <dt>套餐</dt>
            <dd>{{ payOrder.plan_name }}（{{ payOrder.cycle === 'year' ? '按年' : '按月' }}）</dd>
          </div>
          <div class="cashier__row">
            <dt>应付金额</dt>
            <dd class="cashier__amount">¥{{ payOrder.amount }}</dd>
          </div>
          <div class="cashier__row">
            <dt>订单号</dt>
            <dd class="cashier__no">{{ payOrder.order_no }}</dd>
          </div>
        </dl>
        <div class="cashier__actions">
          <button class="cashier__cancel" :disabled="paying" @click="closeCashier">取消</button>
          <button class="cashier__pay" :disabled="paying" @click="mockPayNow">
            {{ paying ? '处理中…' : '模拟支付成功' }}
          </button>
        </div>
      </div>
    </div>

    <footer class="pricing__foot">
      <p>{{ paymentHint }}</p>
      <p>署名与许可：CC0 / 公有领域可打包导出；CC BY 及以上仅提供外链与署名展示，不进付费包。</p>
    </footer>
  </section>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useBillingApi } from '@/api/billing'
import type { PlanItem, MyBilling } from '@/api/billing'
import { useAuthStore } from '@/stores/auth'
import { useSeo } from '@/composables/useSeo'

const { getPlans, getMyBilling, createOrder, mockPay, redeem: redeemCode } = useBillingApi()
const auth = useAuthStore()
const router = useRouter()

/** 收银台订单：下单成功后展示，模拟支付完成即关闭 */
interface CashierOrder {
  order_no: string
  plan_name: string
  cycle: 'month' | 'year'
  amount: number
}

const plans = ref<PlanItem[]>([])
const mine = ref<MyBilling | null>(null)
const loading = ref(false)
const error = ref('')
const cycle = ref<'month' | 'year'>('month')
const submitting = ref('')
const redeeming = ref(false)
const code = ref('')
const notice = ref('')
const noticeErr = ref(false)
const payOrder = ref<CashierOrder | null>(null)
const paying = ref(false)
const paymentHint = ref('演示环境：下单后在收银台完成「模拟支付」即可开通，不会产生真实扣款。')

useSeo(() => ({
  description: '陆筒分享会员：更大的导出包、更低的操作间隔、更多的助手次数。查看免费版、创作者版与专业版的额度与价格。',
  path: '/pricing'
}))

function priceOf(plan: PlanItem): number {
  return cycle.value === 'year' ? plan.price_year : plan.price_month
}

function flash(text: string, isErr = false) {
  notice.value = text
  noticeErr.value = isErr
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await getPlans()
    const payload = res.data as { plans?: PlanItem[]; payment?: { msg?: string } } | null
    if (!res.success || !payload) {
      error.value = res.message || '套餐加载失败'
      return
    }
    plans.value = Array.isArray(payload.plans) ? payload.plans : []
    if (payload.payment?.msg) paymentHint.value = payload.payment.msg
  } catch {
    error.value = '套餐加载失败，请稍后重试'
  } finally {
    loading.value = false
  }
}

async function loadMine() {
  if (!auth.isLoggedIn) return
  try {
    const res = await getMyBilling()
    const payload = res.data as MyBilling | null
    if (res.success && payload) mine.value = payload
  } catch (e) {
    console.error('[PricingView] 我的套餐加载失败', e)
  }
}

async function choose(plan: PlanItem) {
  if (plan.code === 'free') {
    if (!auth.isLoggedIn) router.push({ path: '/pricing', query: { action: 'login' } })
    return
  }
  if (plan.is_public !== 1) {
    router.push('/contact')
    return
  }
  if (!auth.isLoggedIn) {
    router.push({ path: '/pricing', query: { action: 'login' } })
    return
  }

  submitting.value = plan.code
  const orderCycle = cycle.value
  try {
    const res = await createOrder(plan.code, orderCycle)
    const payload = res.data as { order_no?: string; amount?: number; msg?: string } | null
    if (res.success && payload?.order_no) {
      payOrder.value = {
        order_no: payload.order_no,
        plan_name: plan.name,
        cycle: orderCycle,
        amount: Number(payload.amount ?? priceOf(plan))
      }
    } else {
      flash(res.message || (payload?.msg ?? '下单失败'), true)
    }
  } catch {
    flash('下单失败，请稍后重试', true)
  } finally {
    submitting.value = ''
  }
}

function closeCashier() {
  if (paying.value) return
  payOrder.value = null
}

/** 模拟支付：把本人 pending 订单入账并开通订阅（演示用，无真实扣款） */
async function mockPayNow() {
  if (!payOrder.value) return
  paying.value = true
  try {
    const res = await mockPay(payOrder.value.order_no)
    const payload = res.data as { msg?: string } | null
    if (res.success) {
      payOrder.value = null
      flash(payload?.msg || '模拟支付成功，已开通')
      await loadMine()
    } else {
      flash(payload?.msg || res.message || '模拟支付失败', true)
    }
  } catch {
    flash('模拟支付失败，请稍后重试', true)
  } finally {
    paying.value = false
  }
}

async function redeem() {
  if (!auth.isLoggedIn) {
    router.push({ path: '/pricing', query: { action: 'login' } })
    return
  }
  if (!code.value) return

  redeeming.value = true
  try {
    const res = await redeemCode(code.value)
    const payload = res.data as { msg?: string; code?: string } | null
    if (res.success) {
      flash(payload?.msg || '兑换成功')
      code.value = ''
      await loadMine()
    } else {
      flash(payload?.msg || res.message || '兑换失败', true)
    }
  } catch {
    flash('兑换失败，请稍后重试', true)
  } finally {
    redeeming.value = false
  }
}

onMounted(async () => {
  await load()
  await loadMine()
})
</script>

<style scoped>
.pricing {
  max-width: 1100px;
  margin: 0 auto;
  padding: 32px 20px 64px;
}
.pricing__head h1 {
  margin: 0 0 8px;
  font-size: 2rem;
  letter-spacing: 0.02em;
}
.pricing__sub {
  margin: 0 0 24px;
  max-width: 720px;
  color: var(--text-dim);
  font-size: 0.95rem;
  line-height: 1.7;
}
.mine {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 24px;
  align-items: center;
  justify-content: space-between;
  padding: 16px 18px;
  margin-bottom: 20px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--surface);
}
.mine__main {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: baseline;
}
.mine__label {
  color: var(--text-dim);
  font-size: 0.85rem;
}
.mine__plan {
  font-size: 1.1rem;
}
.mine__expire {
  color: var(--text-dim);
  font-size: 0.85rem;
}
.mine__usage {
  display: flex;
  gap: 18px;
  color: var(--text-dim);
  font-size: 0.85rem;
}
.cycle {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 18px;
}
.cycle button {
  height: 34px;
  padding: 0 16px;
  border: 1px solid var(--line);
  border-radius: 999px;
  background: transparent;
  color: var(--text);
  font-size: 0.88rem;
  cursor: pointer;
}
.cycle button.on {
  border-color: var(--accent);
  color: var(--accent);
}
.cycle__hint {
  color: var(--text-dim);
  font-size: 0.82rem;
}
.state {
  padding: 48px 0;
  text-align: center;
  color: var(--text-dim);
}
.plans {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
  gap: 16px;
}
.plan {
  display: flex;
  flex-direction: column;
  padding: 22px 20px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface);
}
.plan--hot {
  border-color: var(--accent);
}
.plan--current {
  box-shadow: 0 0 0 1px var(--accent) inset;
}
.plan__head h2 {
  margin: 0 0 4px;
  font-size: 1.15rem;
}
.plan__tagline {
  margin: 0 0 14px;
  color: var(--text-dim);
  font-size: 0.85rem;
  min-height: 2.4em;
}
.plan__price {
  margin: 0;
  font-size: 2rem;
  font-weight: 600;
  line-height: 1.2;
}
.plan__cur {
  font-size: 1.1rem;
  margin-right: 2px;
}
.plan__price small {
  font-size: 0.85rem;
  font-weight: 400;
  color: var(--text-dim);
}
.plan__monthly {
  margin: 4px 0 0;
  color: var(--text-dim);
  font-size: 0.8rem;
}
.plan__list {
  list-style: none;
  padding: 0;
  margin: 18px 0 22px;
  display: grid;
  gap: 8px;
  color: var(--text);
  font-size: 0.88rem;
}
.plan__list li::before {
  content: '·';
  margin-right: 8px;
  color: var(--accent);
}
.plan__cta {
  margin-top: auto;
  height: 40px;
  border: 1px solid var(--line);
  border-radius: 9px;
  background: var(--text);
  color: var(--bg);
  font-size: 0.9rem;
  cursor: pointer;
}
.plan__cta:disabled {
  opacity: 0.6;
  cursor: default;
}
.redeem {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  align-items: center;
  justify-content: space-between;
  margin-top: 28px;
  padding: 18px 20px;
  border: 1px dashed var(--line);
  border-radius: 12px;
}
.redeem h2 {
  margin: 0 0 4px;
  font-size: 1rem;
}
.redeem p {
  margin: 0;
  color: var(--text-dim);
  font-size: 0.85rem;
}
.redeem__form {
  display: flex;
  gap: 8px;
}
.redeem__form input {
  height: 38px;
  min-width: 240px;
  padding: 0 12px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.9rem;
}
.redeem__form button {
  height: 38px;
  padding: 0 18px;
  border: none;
  border-radius: 8px;
  background: var(--text);
  color: var(--bg);
  font-size: 0.9rem;
  cursor: pointer;
}
.redeem__form button:disabled {
  opacity: 0.5;
  cursor: default;
}
.notice {
  margin: 18px 0 0;
  padding: 12px 14px;
  border-radius: 10px;
  background: var(--surface);
  border: 1px solid var(--line);
  font-size: 0.88rem;
  color: var(--text);
}
.notice--err {
  border-color: #d9534f;
  color: #d9534f;
}
.pricing__foot {
  margin-top: 28px;
  color: var(--text-dim);
  font-size: 0.82rem;
  line-height: 1.8;
}
.pricing__foot p {
  margin: 0;
}
.cashier {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}
.cashier__mask {
  position: absolute;
  inset: 0;
  background: rgba(10, 14, 24, 0.55);
}
.cashier__panel {
  position: relative;
  width: 100%;
  max-width: 380px;
  padding: 22px 22px 18px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--bg);
  box-shadow: 0 18px 48px rgba(0, 0, 0, 0.28);
}
.cashier__head h2 {
  margin: 0 0 6px;
  font-size: 1.1rem;
  display: flex;
  align-items: center;
  gap: 8px;
}
.cashier__badge {
  padding: 2px 8px;
  border-radius: 999px;
  border: 1px solid var(--accent);
  color: var(--accent);
  font-size: 0.72rem;
  font-weight: 400;
}
.cashier__tip {
  margin: 0 0 16px;
  color: var(--text-dim);
  font-size: 0.82rem;
  line-height: 1.6;
}
.cashier__rows {
  margin: 0 0 18px;
  display: grid;
  gap: 10px;
}
.cashier__row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  font-size: 0.88rem;
}
.cashier__row dt {
  color: var(--text-dim);
}
.cashier__row dd {
  margin: 0;
  text-align: right;
}
.cashier__amount {
  font-size: 1.1rem;
  font-weight: 600;
}
.cashier__no {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 0.8rem;
  color: var(--text-dim);
  word-break: break-all;
}
.cashier__actions {
  display: flex;
  gap: 10px;
}
.cashier__actions button {
  flex: 1;
  height: 40px;
  border-radius: 9px;
  font-size: 0.9rem;
  cursor: pointer;
}
.cashier__cancel {
  border: 1px solid var(--line);
  background: transparent;
  color: var(--text);
}
.cashier__pay {
  border: 1px solid var(--accent);
  background: var(--accent);
  color: #fff;
}
.cashier__actions button:disabled {
  opacity: 0.6;
  cursor: default;
}
@media (max-width: 640px) {
  .redeem__form input {
    min-width: 0;
    width: 100%;
  }
  .redeem__form {
    width: 100%;
  }
}
</style>
