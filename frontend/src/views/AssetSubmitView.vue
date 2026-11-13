<template>
  <section class="submit">
    <header class="submit__head">
      <h1>投稿素材</h1>
      <p>上传你拥有版权或已获授权的素材，审核通过后会出现在素材库，并标注你声明的许可。</p>
    </header>

    <div v-if="!auth.isLoggedIn" class="submit__gate">
      <p>投稿需要先登录。</p>
      <button type="button" class="submit__btn" @click="openLogin">登录后投稿</button>
    </div>

    <div v-else-if="auth.needsEmailVerify" class="submit__gate">
      <p>投稿前请先完成邮箱验证。</p>
      <router-link class="submit__btn" :to="{ path: '/bind-email', query: { redirect: '/assets/submit' } }">
        去验证邮箱
      </router-link>
    </div>

    <template v-else>
      <form class="submit__form" @submit.prevent="onSubmit">
        <div class="submit__row">
          <label class="submit__label" for="sub-title">标题</label>
          <input id="sub-title" v-model.trim="form.title" maxlength="120" placeholder="素材名称，如「山谷清晨」" />
        </div>

        <div class="submit__row submit__row--half">
          <div>
            <label class="submit__label" for="sub-kind">类型</label>
            <select id="sub-kind" v-model="form.kind">
              <option value="photo">图片</option>
              <option value="illustration">插画</option>
              <option value="icon">图标</option>
              <option value="texture">纹理</option>
              <option value="other">其他</option>
            </select>
          </div>
          <div>
            <label class="submit__label" for="sub-author">作者 / 权利人</label>
            <input id="sub-author" v-model.trim="form.author" maxlength="128" placeholder="署名（默认你的昵称）" />
          </div>
        </div>

        <div class="submit__row">
          <label class="submit__label" for="sub-license">许可</label>
          <select id="sub-license" v-model="form.license_code">
            <option v-for="l in LICENSES" :key="l.value" :value="l.value">{{ l.label }}</option>
          </select>
          <p class="submit__hint">{{ licenseHint }}</p>
        </div>

        <div class="submit__row">
          <label class="submit__label" for="sub-source">原始来源（可选）</label>
          <input id="sub-source" v-model.trim="form.source_url" maxlength="255" placeholder="https://…" />
        </div>

        <div class="submit__row">
          <label class="submit__label" for="sub-desc">补充说明（可选）</label>
          <textarea id="sub-desc" v-model.trim="form.description" rows="3" maxlength="500"></textarea>
          <span class="submit__count">{{ form.description.length }} / 500</span>
        </div>

        <div class="submit__row">
          <label class="submit__label" for="sub-file">文件</label>
          <input id="sub-file" type="file" accept="image/jpeg,image/png,image/gif,image/webp" @change="onFileChange" />
          <p class="submit__hint">支持 JPG / PNG / GIF / WebP，单文件不超过 10MB。</p>

          <div v-if="previewUrl" class="submit__preview">
            <img :src="previewUrl" alt="待上传预览" />
            <span v-if="fileMeta">{{ fileMeta }}</span>
          </div>
        </div>

        <label class="submit__declare">
          <input v-model="form.declaration" type="checkbox" />
          <span>我确认拥有该素材的版权，或已获得权利人授权，并同意以所选许可在本站展示与分发。</span>
        </label>

        <div class="submit__actions">
          <button type="submit" class="submit__btn" :disabled="busy">
            {{ busy ? '提交中…' : '提交审核' }}
          </button>
          <span v-if="msg" class="submit__msg" :class="msgType">{{ msg }}</span>
        </div>
      </form>

      <section class="mine">
        <h2>我的投稿 <span>{{ items.length }}</span></h2>

        <p v-if="loading" class="mine__state">加载中…</p>
        <p v-else-if="!items.length" class="mine__state">还没有投稿记录</p>

        <ul v-else class="mine__list">
          <li v-for="it in items" :key="it.id" class="mine__item">
            <img class="mine__thumb" :src="it.file_path" :alt="it.title" loading="lazy" />
            <div class="mine__body">
              <div class="mine__head">
                <b>{{ it.title }}</b>
                <span class="mine__status" :class="`is-${it.status}`">{{ statusLabel(it.status) }}</span>
              </div>
              <p class="mine__meta">
                {{ it.license_name || it.license_code }} · {{ it.author }} · {{ it.created_at.slice(0, 16) }}
              </p>
              <p v-if="it.status === 'rejected' && it.review_note" class="mine__note">
                驳回原因：{{ it.review_note }}
              </p>
              <router-link
                v-if="it.status === 'approved' && it.asset_id"
                class="mine__link"
                :to="`/assets/${it.asset_id}`"
              >查看素材 →</router-link>
            </div>
          </li>
        </ul>
      </section>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAssetApi } from '@/api/assets'
import type { AssetSubmission } from '@/api/assets'
import { useAuthStore } from '@/stores/auth'

interface LicenseOption {
  value: string
  label: string
  hint: string
}

const LICENSES: LicenseOption[] = [
  { value: 'cc0', label: 'CC0 1.0 公共领域贡献', hint: '可商用、可修改、无需署名。' },
  { value: 'pd', label: '公有领域（Public Domain）', hint: '已进入公有领域，可商用、无需署名。' },
  { value: 'by', label: 'CC BY 4.0', hint: '可商用，二次使用时需署名。' },
  { value: 'by-sa', label: 'CC BY-SA 4.0', hint: '可商用，需署名，衍生作品需相同许可。' }
]

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { getMyAssetSubmissions, submitAsset } = useAssetApi()

const form = reactive({
  title: '',
  kind: 'photo',
  license_code: 'cc0',
  author: '',
  source_url: '',
  description: '',
  declaration: false
})

const file = ref<File | null>(null)
const previewUrl = ref('')
const fileMeta = ref('')
const busy = ref(false)
const msg = ref('')
const msgType = ref<'ok' | 'err'>('ok')

const items = ref<AssetSubmission[]>([])
const loading = ref(false)

const licenseHint = computed(
  () => LICENSES.find((l) => l.value === form.license_code)?.hint || ''
)

function openLogin(): void {
  router.push({ path: '/', query: { action: 'login', redirect: route.fullPath } })
}

function statusLabel(s: AssetSubmission['status']): string {
  return s === 'approved' ? '已通过' : s === 'rejected' ? '未通过' : '审核中'
}

function onFileChange(e: Event): void {
  const input = e.target as HTMLInputElement
  const f = input.files && input.files[0] ? input.files[0] : null
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  file.value = f
  previewUrl.value = f ? URL.createObjectURL(f) : ''
  fileMeta.value = f ? `${f.name} · ${(f.size / 1024 / 1024).toFixed(2)} MB` : ''
}

function setMsg(text: string, type: 'ok' | 'err' = 'ok'): void {
  msg.value = text
  msgType.value = type
}

async function loadMine(): Promise<void> {
  loading.value = true
  try {
    const res = await getMyAssetSubmissions()
    if (res?.ok && Array.isArray(res.items)) {
      items.value = res.items as AssetSubmission[]
    }
  } catch {
    // 列表失败不阻塞投稿表单
  } finally {
    loading.value = false
  }
}

function resetForm(): void {
  form.title = ''
  form.kind = 'photo'
  form.license_code = 'cc0'
  form.source_url = ''
  form.description = ''
  form.declaration = false
  file.value = null
  fileMeta.value = ''
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = ''
  const input = document.getElementById('sub-file') as HTMLInputElement | null
  if (input) input.value = ''
}

async function onSubmit(): Promise<void> {
  if (busy.value) return
  setMsg('')

  if (!form.title) return setMsg('请填写标题', 'err')
  if (!file.value) return setMsg('请选择要上传的图片', 'err')
  if (!form.declaration) return setMsg('请先确认版权/授权声明', 'err')

  const data = new FormData()
  data.append('file', file.value)
  data.append('title', form.title)
  data.append('kind', form.kind)
  data.append('license_code', form.license_code)
  data.append('author', form.author || String(auth.user?.nickname || auth.user?.username || ''))
  data.append('source_url', form.source_url)
  data.append('description', form.description)
  data.append('declaration', '1')

  busy.value = true
  try {
    const res = await submitAsset(data)
    if (res?.ok) {
      setMsg(res.msg || '已提交，等待审核', 'ok')
      resetForm()
      await loadMine()
    } else {
      setMsg(res?.msg || res?.message || '提交失败，请稍后重试', 'err')
    }
  } catch {
    setMsg('提交失败，请稍后重试', 'err')
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  if (auth.user?.nickname) form.author = String(auth.user.nickname)
  else if (auth.user?.username) form.author = String(auth.user.username)
  if (auth.isLoggedIn) loadMine()
})

onBeforeUnmount(() => {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
})
</script>

<style scoped>
.submit {
  max-width: 880px;
  margin: 0 auto;
  padding: 32px 20px 64px;
  color: var(--text);
}

.submit__head h1 {
  margin: 0 0 8px;
  font-size: 28px;
}

.submit__head p {
  margin: 0 0 24px;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.7;
}

.submit__gate {
  padding: 28px;
  border: 1px solid var(--border);
  border-radius: 12px;
  background: var(--surface);
  text-align: center;
}

.submit__gate p {
  margin: 0 0 14px;
  color: var(--text-dim);
}

.submit__form {
  display: grid;
  gap: 18px;
  padding: 22px;
  border: 1px solid var(--border);
  border-radius: 12px;
  background: var(--surface);
}

.submit__row {
  display: grid;
  gap: 8px;
}

.submit__row--half {
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}

.submit__row--half > div {
  display: grid;
  gap: 8px;
}

.submit__label {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-dim);
}

.submit input[type='text'],
.submit input:not([type]),
.submit input[type='url'],
.submit select,
.submit textarea {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--bg);
  color: var(--text);
  font: inherit;
}

.submit input:focus-visible,
.submit select:focus-visible,
.submit textarea:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 1px;
}

.submit__hint {
  margin: 0;
  font-size: 12px;
  color: var(--text-dim);
}

.submit__count {
  justify-self: end;
  font-size: 12px;
  color: var(--text-dim);
}

.submit__preview {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: 4px;
  font-size: 12px;
  color: var(--text-dim);
}

.submit__preview img {
  width: 120px;
  height: 90px;
  object-fit: cover;
  border-radius: 8px;
  border: 1px solid var(--border);
}

.submit__declare {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  font-size: 13px;
  line-height: 1.6;
  color: var(--text-dim);
}

.submit__declare input {
  margin-top: 3px;
}

.submit__actions {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
}

.submit__btn {
  display: inline-block;
  padding: 10px 20px;
  border: 1px solid var(--accent);
  border-radius: 8px;
  background: var(--accent);
  color: var(--bg);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
}

.submit__btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.submit__msg {
  font-size: 13px;
}

.submit__msg.ok {
  color: var(--accent);
}

.submit__msg.err {
  color: #d9534f;
}

.mine {
  margin-top: 36px;
}

.mine h2 {
  margin: 0 0 14px;
  font-size: 20px;
}

.mine h2 span {
  color: var(--text-dim);
  font-weight: 400;
}

.mine__state {
  color: var(--text-dim);
  font-size: 14px;
}

.mine__list {
  display: grid;
  gap: 12px;
  padding: 0;
  margin: 0;
  list-style: none;
}

.mine__item {
  display: flex;
  gap: 14px;
  padding: 12px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface);
}

.mine__thumb {
  width: 96px;
  height: 72px;
  object-fit: cover;
  border-radius: 8px;
  flex: none;
  border: 1px solid var(--border);
}

.mine__body {
  min-width: 0;
}

.mine__head {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.mine__status {
  padding: 1px 8px;
  border-radius: 999px;
  font-size: 12px;
  border: 1px solid var(--border);
  color: var(--text-dim);
}

.mine__status.is-approved {
  border-color: var(--accent);
  color: var(--accent);
}

.mine__status.is-rejected {
  border-color: #d9534f;
  color: #d9534f;
}

.mine__meta {
  margin: 6px 0 0;
  font-size: 12px;
  color: var(--text-dim);
}

.mine__note {
  margin: 6px 0 0;
  font-size: 13px;
  color: #d9534f;
}

.mine__link {
  display: inline-block;
  margin-top: 6px;
  font-size: 13px;
  color: var(--accent);
}

@media (max-width: 640px) {
  .submit {
    padding: 20px 14px 48px;
  }

  .submit__form {
    padding: 16px;
  }

  .submit__row--half {
    grid-template-columns: 1fr;
  }

  .mine__thumb {
    width: 72px;
    height: 54px;
  }
}
</style>
