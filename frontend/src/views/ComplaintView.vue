<template>
  <section class="complaint">
    <header class="complaint__head">
      <h1>版权与内容投诉</h1>
      <p class="complaint__sub">
        如果站内素材侵犯了你的著作权、肖像权或隐私，或者许可标注有误，请在这里提交。
        我们承诺 <b>{{ slaHours }} 小时</b>内首次响应；核实侵权会先下架、再处理后续。
      </p>
    </header>

    <div v-if="receipt" class="receipt">
      <h2>已收到你的投诉</h2>
      <p>回执编号：<code>{{ receipt.no }}</code></p>
      <p>首次响应截止：{{ receipt.dueAt }}</p>
      <p class="receipt__hint">{{ receipt.msg }}</p>
      <button class="btn" @click="resetForm">再提交一条</button>
    </div>

    <form v-else class="form" @submit.prevent="submit">
      <div v-if="assetId" class="form__asset">
        <span class="form__label">关联素材</span>
        <p v-if="assetTitle" class="form__asset-title">{{ assetTitle }}</p>
        <p v-else class="form__asset-title form__asset-title--muted">素材 #{{ assetId }}（加载中或不可见）</p>
      </div>
      <div v-else class="form__asset">
        <span class="form__label">关联素材</span>
        <p class="form__asset-title form__asset-title--muted">未指定具体素材（可描述页面或链接）</p>
      </div>

      <label class="form__row">
        <span class="form__label">投诉类型</span>
        <select v-model="claimType" class="form__input">
          <option v-for="t in types" :key="t.code" :value="t.code">{{ t.label }}</option>
        </select>
      </label>

      <label class="form__row">
        <span class="form__label">联系方式 <em>*</em></span>
        <input v-model.trim="contact" class="form__input" maxlength="100" placeholder="邮箱或电话，用于回复处理结果" />
      </label>

      <label class="form__row">
        <span class="form__label">说明 <em>*</em></span>
        <textarea
          v-model.trim="content"
          class="form__input form__textarea"
          rows="6"
          maxlength="2000"
          placeholder="请说明涉及的作品、权利归属，以及希望的处理方式（至少 10 个字）"
        ></textarea>
        <span class="form__count">{{ content.length }} / 2000</span>
      </label>

      <label class="form__row">
        <span class="form__label">证据链接</span>
        <input v-model.trim="evidenceUrl" class="form__input" maxlength="255" placeholder="选填，原创发布页 / 权属证明的 http(s) 链接" />
      </label>

      <p v-if="error" class="form__error">{{ error }}</p>

      <div class="form__actions">
        <button class="btn btn--primary" type="submit" :disabled="submitting">
          {{ submitting ? '提交中…' : '提交投诉' }}
        </button>
        <span class="form__note">投诉信息仅用于处置与回复，不对外展示。</span>
      </div>
    </form>

    <footer class="complaint__foot">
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
.complaint {
  max-width: 760px;
  margin: 0 auto;
  padding: 32px 20px 64px;
}
.complaint__head h1 {
  margin: 0 0 8px;
  font-size: 2rem;
  letter-spacing: 0.02em;
}
.complaint__sub {
  margin: 0 0 24px;
  color: var(--text-dim);
  font-size: 0.95rem;
  line-height: 1.75;
}
.receipt {
  padding: 20px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--surface);
}
.receipt h2 {
  margin: 0 0 10px;
  font-size: 1.1rem;
}
.receipt p {
  margin: 0 0 8px;
  font-size: 0.9rem;
}
.receipt code {
  padding: 2px 8px;
  border-radius: 4px;
  background: var(--bg);
  font-family: var(--font-mono);
}
.receipt__hint {
  color: var(--text-dim);
  font-size: 0.85rem !important;
}
.form {
  display: grid;
  gap: 16px;
}
.form__asset {
  padding: 14px 16px;
  border: 1px dashed var(--line);
  border-radius: 10px;
}
.form__asset-title {
  margin: 6px 0 0;
  font-size: 0.9rem;
}
.form__asset-title--muted {
  color: var(--text-dim);
}
.form__row {
  display: grid;
  gap: 6px;
}
.form__label {
  color: var(--text-dim);
  font-size: 0.82rem;
}
.form__label em {
  color: #d9534f;
  font-style: normal;
}
.form__input {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.9rem;
  font-family: inherit;
}
.form__textarea {
  resize: vertical;
  min-height: 140px;
  line-height: 1.7;
}
.form__count {
  justify-self: end;
  color: var(--text-dim);
  font-size: 0.75rem;
}
.form__error {
  margin: 0;
  color: #d9534f;
  font-size: 0.85rem;
}
.form__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 14px;
}
.btn {
  height: 40px;
  padding: 0 20px;
  border: 1px solid var(--line);
  border-radius: 9px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.9rem;
  cursor: pointer;
}
.btn--primary {
  border: none;
  background: var(--text);
  color: var(--bg);
}
.btn:disabled {
  opacity: 0.6;
  cursor: default;
}
.form__note {
  color: var(--text-dim);
  font-size: 0.8rem;
}
.complaint__foot {
  margin-top: 32px;
  color: var(--text-dim);
  font-size: 0.82rem;
  line-height: 1.8;
}
.complaint__foot p {
  margin: 0;
}
.complaint__foot a {
  color: var(--text);
}
</style>
