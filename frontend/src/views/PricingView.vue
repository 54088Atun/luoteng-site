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
/* ---------- 内容页骨架：文章流标题 + 价格卡（对应知识详情页版心，定价页保留价格卡） ---------- */
.pricing {
  display: flex;
  flex-direction: column;
  gap: 20px;
  max-width: 1000px;
  margin: 0 auto;
  padding: 8px 0 64px;
  color: var(--text);
}

.pricing__head h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.pricing__sub {
  margin: 0;
  max-width: 720px;
  color: var(--text-3);
  font-size: 14px;
  line-height: 1.75;
}

/* ---------- 当前套餐条 ---------- */
.mine {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 24px;
  align-items: center;
  justify-content: space-between;
  padding: 16px 20px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
}

.mine__main {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: baseline;
}

.mine__label {
  color: var(--text-3);
  font-size: 13px;
}

.mine__plan {
  font-size: 1.1rem;
  font-weight: 800;
}

.mine__expire {
  color: var(--text-dim);
  font-size: 13px;
}

.mine__usage {
  display: flex;
  flex-wrap: wrap;
  gap: 18px;
  color: var(--text-dim);
  font-size: 13px;
}

/* ---------- 计费周期切换：渐变胶囊 chip ---------- */
.cycle {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.cycle button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 40px;
  padding: 0 18px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text-dim);
  font-family: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    color var(--dur-fast, 160ms) var(--ease-out, ease),
    background-color var(--dur-fast, 160ms) var(--ease-out, ease);
}

.cycle button:hover {
  color: var(--text);
  border-color: color-mix(in srgb, var(--accent) 46%, var(--glass-line));
}

.cycle button.on {
  border-color: transparent;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  box-shadow: 0 12px 28px -16px color-mix(in srgb, var(--accent) 95%, transparent);
}

.cycle button:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.cycle__hint {
  color: var(--text-3);
  font-size: 13px;
}

.state {
  padding: 48px 20px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
  color: var(--text-dim);
  font-size: 14px;
  text-align: center;
}

/* ---------- 价格卡 ---------- */
.plans {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
  gap: 16px;
}

.plan {
  display: flex;
  flex-direction: column;
  padding: 22px 20px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.plan--hot {
  border-color: color-mix(in srgb, var(--accent) 58%, var(--glass-line));
  box-shadow: 0 24px 54px -34px color-mix(in srgb, var(--accent) 80%, transparent);
}

.plan--current {
  box-shadow: 0 0 0 1px var(--accent) inset;
}

.plan__head h2 {
  margin: 0 0 4px;
  font-size: 1.15rem;
  font-weight: 800;
}

.plan__tagline {
  margin: 0 0 14px;
  min-height: 2.4em;
  color: var(--text-3);
  font-size: 13px;
  line-height: 1.6;
}

.plan__price {
  margin: 0;
  font-size: 2rem;
  font-weight: 800;
  line-height: 1.2;
}

.plan__cur {
  margin-right: 2px;
  font-size: 1.1rem;
}

.plan__price small {
  color: var(--text-3);
  font-size: 0.85rem;
  font-weight: 500;
}

.plan__monthly {
  margin: 4px 0 0;
  color: var(--text-3);
  font-size: 12px;
}

.plan__list {
  display: grid;
  gap: 8px;
  margin: 18px 0 22px;
  padding: 0;
  color: var(--text);
  font-size: 13.5px;
  line-height: 1.6;
  list-style: none;
}

.plan__list li::before {
  content: '·';
  margin-right: 8px;
  color: var(--accent);
  font-weight: 800;
}

.plan__cta {
  min-height: 44px;
  margin-top: auto;
  padding: 0 20px;
  border: 0;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
  transition: transform var(--dur-fast, 160ms) var(--ease-out, ease);
}

.plan__cta:hover:not(:disabled) {
  transform: translateY(-1px);
}

.plan__cta:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.plan__cta:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------- 兑换码 ---------- */
.redeem {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  align-items: center;
  justify-content: space-between;
  padding: 18px 20px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg-soft);
}

.redeem h2 {
  margin: 0 0 4px;
  font-size: 1rem;
  font-weight: 800;
}

.redeem p {
  margin: 0;
  color: var(--text-3);
  font-size: 13px;
  line-height: 1.6;
}

.redeem__form {
  display: flex;
  gap: 8px;
}

.redeem__form input {
  min-width: 240px;
  min-height: 44px;
  padding: 0 14px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-md);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text);
  font-family: inherit;
  font-size: 14px;
  transition:
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease);
}

.redeem__form input:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 62%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent);
}

.redeem__form button {
  min-height: 44px;
  padding: 0 20px;
  border: 0;
  border-radius: var(--radius-pill);
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.redeem__form button:disabled {
  opacity: 0.55;
  cursor: not-allowed;
  box-shadow: none;
}

.redeem__form button:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.notice {
  margin: 0;
  padding: 12px 16px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-md);
  background: var(--glass-bg);
  color: var(--text);
  font-size: 13.5px;
  line-height: 1.6;
}

.notice--err {
  border-color: color-mix(in srgb, var(--state-error) 48%, var(--glass-line));
  color: var(--state-error);
}

.pricing__foot {
  color: var(--text-3);
  font-size: 12.5px;
  line-height: 1.8;
}

.pricing__foot p {
  margin: 0;
}

/* ---------- 收银台弹层 ---------- */
.cashier {
  position: fixed;
  inset: 0;
  z-index: 2000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}

.cashier__mask {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, var(--bg) 62%, transparent);
  -webkit-backdrop-filter: blur(6px);
  backdrop-filter: blur(6px);
}

.cashier__panel {
  position: relative;
  width: 100%;
  max-width: 400px;
  padding: 24px 22px 20px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: 0 40px 80px -40px color-mix(in srgb, var(--text) 70%, transparent);
  -webkit-backdrop-filter: blur(24px) saturate(160%);
  backdrop-filter: blur(24px) saturate(160%);
}

.cashier__head h2 {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 6px;
  font-size: 1.1rem;
  font-weight: 800;
}

.cashier__badge {
  padding: 2px 9px;
  border: 1px solid color-mix(in srgb, var(--accent) 55%, transparent);
  border-radius: var(--radius-pill);
  color: var(--accent);
  font-size: 0.72rem;
  font-weight: 700;
}

.cashier__tip {
  margin: 0 0 16px;
  color: var(--text-dim);
  font-size: 13px;
  line-height: 1.65;
}

.cashier__rows {
  display: grid;
  gap: 10px;
  margin: 0 0 18px;
}

.cashier__row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  font-size: 14px;
}

.cashier__row dt {
  color: var(--text-3);
}

.cashier__row dd {
  margin: 0;
  text-align: right;
}

.cashier__amount {
  font-size: 1.1rem;
  font-weight: 800;
}

.cashier__no {
  color: var(--text-dim);
  font-family: var(--font-mono);
  font-size: 0.8rem;
  word-break: break-all;
}

.cashier__actions {
  display: flex;
  gap: 10px;
}

.cashier__actions button {
  flex: 1;
  min-height: 44px;
  border-radius: var(--radius-pill);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  transition:
    border-color var(--dur-fast, 160ms) var(--ease-out, ease),
    color var(--dur-fast, 160ms) var(--ease-out, ease);
}

.cashier__cancel {
  border: 1px solid var(--glass-line);
  background: var(--glass-bg-soft);
  color: var(--text);
}

.cashier__cancel:hover:not(:disabled) {
  border-color: color-mix(in srgb, var(--accent) 48%, var(--glass-line));
  color: var(--accent);
}

.cashier__pay {
  border: 0;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.cashier__actions button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.cashier__actions button:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------- 响应式 ---------- */
@media (max-width: 640px) {
  .pricing {
    gap: 14px;
    padding: 4px 0 48px;
  }

  .cycle button {
    min-height: 44px;
  }

  .redeem__form {
    width: 100%;
  }

  .redeem__form input {
    min-width: 0;
    width: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .cycle button,
  .plan,
  .plan__cta,
  .redeem__form input,
  .cashier__actions button {
    transition: none;
  }

  .plan__cta:hover:not(:disabled) {
    transform: none;
  }
}
</style>
