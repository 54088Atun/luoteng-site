<template>
  <section class="formpage">
    <header class="formpage__head">
      <h1>版权与内容投诉</h1>
      <p class="formpage__sub">
        如果站内素材侵犯了你的著作权、肖像权或隐私，或者许可标注有误，请在这里提交。
        我们承诺 <b>{{ slaHours }} 小时</b>内首次响应；核实侵权会先下架、再处理后续。
      </p>
    </header>

    <div v-if="receipt" class="formcard receipt">
      <div class="receipt__icon" aria-hidden="true">✓</div>
      <h2 class="receipt__title">已收到你的投诉</h2>
      <p class="receipt__line">回执编号：<code>{{ receipt.no }}</code></p>
      <p class="receipt__line">首次响应截止：{{ receipt.dueAt }}</p>
      <p class="receipt__hint">{{ receipt.msg }}</p>
      <div class="f-actions">
        <button type="button" class="f-btn f-btn--primary" @click="resetForm">再提交一条</button>
      </div>
    </div>

    <form v-else class="formcard" @submit.prevent="submit">
      <div class="asset-ref">
        <span class="f-label">关联素材</span>
        <p v-if="assetId && assetTitle" class="asset-ref__title">{{ assetTitle }}</p>
        <p v-else-if="assetId" class="asset-ref__title asset-ref__title--muted">素材 #{{ assetId }}（加载中或不可见）</p>
        <p v-else class="asset-ref__title asset-ref__title--muted">未指定具体素材（可描述页面或链接）</p>
      </div>

      <label class="f-row">
        <span class="f-label">投诉类型</span>
        <select v-model="claimType" class="f-input">
          <option v-for="t in types" :key="t.code" :value="t.code">{{ t.label }}</option>
        </select>
      </label>

      <label class="f-row">
        <span class="f-label">联系方式 <em class="f-req">*</em></span>
        <input v-model.trim="contact" class="f-input" maxlength="100" placeholder="邮箱或电话，用于回复处理结果" />
      </label>

      <label class="f-row">
        <span class="f-label">说明 <em class="f-req">*</em></span>
        <textarea
          v-model.trim="content"
          class="f-input f-textarea"
          rows="6"
          maxlength="2000"
          placeholder="请说明涉及的作品、权利归属，以及希望的处理方式（至少 10 个字）"
        ></textarea>
        <span class="f-count">{{ content.length }} / 2000</span>
      </label>

      <label class="f-row">
        <span class="f-label">证据链接</span>
        <input v-model.trim="evidenceUrl" class="f-input" maxlength="255" placeholder="选填，原创发布页 / 权属证明的 http(s) 链接" />
      </label>

      <p v-if="error" class="f-error" role="alert">{{ error }}</p>

      <div class="f-actions">
        <button class="f-btn f-btn--primary" type="submit" :disabled="submitting">
          {{ submitting ? '提交中…' : '提交投诉' }}
        </button>
        <span class="f-note">投诉信息仅用于处置与回复，不对外展示。</span>
      </div>
    </form>

    <footer class="formpage__foot">
      <p>也可以直接通过<router-link to="/contact">联系我们</router-link>或页脚邮箱反馈；两者都会进入同一套工单。</p>
      <p>本站不对权利归属作法律判断，必要时会请你提供进一步材料或建议走司法/平台投诉渠道。</p>
    </footer>
  </section>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useComplaintApi } from '@/api/complaints'
import type { ComplaintTypeOption } from '@/api/complaints'
import { useAssetApi } from '@/api/assets'
import { useSeo } from '@/composables/useSeo'

const route = useRoute()
const { getMeta, submit: submitComplaint } = useComplaintApi()
const { getAsset } = useAssetApi()

const assetId = ref(0)
const assetTitle = ref('')
const types = ref<ComplaintTypeOption[]>([
  { code: 'copyright', label: '版权/著作权' },
  { code: 'privacy', label: '隐私/肖像' },
  { code: 'license', label: '许可标注有误' },
  { code: 'other', label: '其他' }
])
const slaHours = ref(48)

const claimType = ref('copyright')
const contact = ref('')
const content = ref('')
const evidenceUrl = ref('')
const submitting = ref(false)
const error = ref('')
const receipt = ref<{ no: string; dueAt: string; msg: string } | null>(null)

useSeo(() => ({
  title: '版权与内容投诉 - 陆筒分享',
  description: '版权、隐私或许可标注问题投诉入口：承诺 48 小时内首次响应，核实侵权将先行下架。',
  path: '/complaint'
}))

async function loadMeta() {
  try {
    const res = await getMeta()
    const data = res.data as { types?: ComplaintTypeOption[]; sla_hours?: number } | null
    if (res.success && data) {
      if (Array.isArray(data.types) && data.types.length) types.value = data.types
      if (typeof data.sla_hours === 'number') slaHours.value = data.sla_hours
    }
  } catch (e) {
    console.error('[ComplaintView] 元信息加载失败', e)
  }
}

async function loadAsset(id: number) {
  try {
    const res = await getAsset(id)
    const data = res.data as { asset?: { title?: string } } | null
    if (res.success && data?.asset?.title) assetTitle.value = data.asset.title
  } catch (e) {
    console.error('[ComplaintView] 素材信息加载失败', e)
  }
}

async function submit() {
  error.value = ''
  if (!contact.value) {
    error.value = '请填写联系方式'
    return
  }
  if (content.value.length < 10) {
    error.value = '说明至少 10 个字'
    return
  }

  submitting.value = true
  try {
    const res = await submitComplaint({
      asset_id: assetId.value || undefined,
      claim_type: claimType.value,
      contact: contact.value,
      content: content.value,
      evidence_url: evidenceUrl.value
    })
    const data = res.data as { complaint_no?: string; due_at?: string; msg?: string } | null
    if (res.success && data?.complaint_no) {
      receipt.value = {
        no: data.complaint_no,
        dueAt: data.due_at || '',
        msg: data.msg || ''
      }
      window.scrollTo({ top: 0 })
    } else {
      error.value = res.message || '提交失败，请稍后重试'
    }
  } catch {
    error.value = '提交失败，请稍后重试'
  } finally {
    submitting.value = false
  }
}

function resetForm() {
  receipt.value = null
  content.value = ''
  evidenceUrl.value = ''
  error.value = ''
}

onMounted(() => {
  const raw = route.query.asset_id
  const id = Number(Array.isArray(raw) ? raw[0] : raw)
  if (Number.isFinite(id) && id > 0) {
    assetId.value = id
    loadAsset(id)
  }
  loadMeta()
})
</script>

<style scoped>
/* ---------- 表单页骨架（居中单列 + 玻璃卡，对齐投稿页结构） ---------- */
.formpage {
  display: flex;
  flex-direction: column;
  gap: 18px;
  max-width: 640px;
  margin: 0 auto;
  padding: 8px 0 64px;
  color: var(--text);
}

.formpage__head h1 {
  margin: 0 0 6px;
  font-size: clamp(28px, 3vw, 40px);
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.formpage__sub {
  margin: 0;
  color: var(--text-3);
  font-size: 14px;
  line-height: 1.75;
}

.formpage__sub b {
  color: var(--accent);
  font-weight: 800;
}

.formpage__foot {
  color: var(--text-3);
  font-size: 12.5px;
  line-height: 1.8;
}

.formpage__foot p {
  margin: 0;
}

.formpage__foot a {
  color: var(--accent);
  text-decoration: none;
}

.formpage__foot a:hover {
  text-decoration: underline;
}

.formcard {
  display: grid;
  gap: 18px;
  padding: 24px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

/* ---------- 字段 ---------- */
.f-row {
  display: grid;
  gap: 8px;
}

.f-label {
  color: var(--text-dim);
  font-size: 13px;
  font-weight: 700;
}

.f-req {
  color: var(--state-error);
  font-style: normal;
}

.f-input {
  width: 100%;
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

.f-input:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 62%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent);
}

.f-textarea {
  min-height: 140px;
  padding: 12px 14px;
  line-height: 1.7;
  resize: vertical;
}

.f-count {
  justify-self: end;
  color: var(--text-3);
  font-size: 12px;
  font-variant-numeric: tabular-nums;
}

.f-error {
  margin: 0;
  color: var(--state-error);
  font-size: 13px;
  line-height: 1.6;
}

.f-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.f-note {
  color: var(--text-3);
  font-size: 12px;
  line-height: 1.6;
}

.f-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  padding: 0 26px;
  border-radius: var(--radius-pill);
  font-family: inherit;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  transition:
    transform var(--dur-fast, 160ms) var(--ease-out, ease),
    box-shadow var(--dur-fast, 160ms) var(--ease-out, ease),
    border-color var(--dur-fast, 160ms) var(--ease-out, ease);
}

.f-btn--primary {
  border: 0;
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 120%);
  color: var(--accent-ink);
  box-shadow: 0 18px 40px -22px color-mix(in srgb, var(--accent) 95%, transparent);
}

.f-btn--primary:hover:not(:disabled) {
  transform: translateY(-1px);
}

.f-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.f-btn:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* ---------- 关联素材 ---------- */
.asset-ref {
  padding: 14px 16px;
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-md);
  background: var(--glass-bg-soft);
}

.asset-ref__title {
  margin: 6px 0 0;
  font-size: 14px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.asset-ref__title--muted {
  color: var(--text-dim);
  font-weight: 500;
}

/* ---------- 回执 ---------- */
.receipt {
  justify-items: center;
  text-align: center;
}

.receipt__icon {
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 22px;
  font-weight: 800;
  box-shadow: 0 16px 34px -20px color-mix(in srgb, var(--accent) 95%, transparent);
}

.receipt__title {
  margin: 0;
  font-size: 20px;
  font-weight: 800;
}

.receipt__line {
  margin: 0;
  font-size: 14px;
  line-height: 1.6;
}

.receipt__line code {
  padding: 2px 10px;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-pill);
  background: var(--glass-bg-soft);
  font-family: var(--font-mono);
  font-size: 13px;
}

.receipt__hint {
  margin: 0;
  color: var(--text-dim);
  font-size: 13px;
  line-height: 1.7;
}

.receipt .f-actions {
  justify-content: center;
}

@media (max-width: 640px) {
  .formpage {
    gap: 14px;
    padding: 4px 0 48px;
  }

  .formcard {
    gap: 16px;
    padding: 18px 16px;
  }

  .f-actions {
    flex-direction: column;
    align-items: stretch;
  }

  .f-btn {
    width: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .f-input,
  .f-btn {
    transition: none;
  }

  .f-btn--primary:hover:not(:disabled) {
    transform: none;
  }
}
</style>
