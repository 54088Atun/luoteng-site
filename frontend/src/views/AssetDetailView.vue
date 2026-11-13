<template>
  <section class="detail">
    <router-link to="/assets" class="detail__back">← 返回素材库</router-link>

    <div v-if="loading" class="detail__state">加载中…</div>
    <div v-else-if="error" class="detail__state">{{ error }}</div>

    <div v-else-if="asset" class="detail__grid">
      <div class="detail__media">
        <img v-if="preview" :src="preview" :alt="asset.title" />
        <span v-else class="detail__ph">{{ kindLabel(asset.kind) }} · 无预览图</span>
      </div>

      <div class="detail__info">
        <div class="detail__title-row">
          <h1 class="detail__title">{{ asset.title }}</h1>
          <button
            class="detail__trans"
            :disabled="translating || !canAiTranslate"
            :title="canAiTranslate ? '' : '需登录才能使用 AI 翻译'"
            @click="toggleTranslate"
          >
            <span v-if="translating">翻译中…</span>
            <span v-else-if="translated">{{ showTranslated ? '收起译文' : '查看译文' }}</span>
            <span v-else>译文（AI）</span>
          </button>
        </div>
        <p v-if="translated && showTranslated" class="detail__title-trans">{{ translated }}</p>
        <p v-if="transError" class="detail__trans-err">{{ transError }}</p>
        <p class="detail__author">{{ asset.author || '未知作者' }}</p>

        <dl class="specs">
          <div class="specs__row">
            <dt>来源</dt>
            <dd>
              <a v-if="asset.source_url" :href="asset.source_url" target="_blank" rel="noopener noreferrer">
                {{ sourceName }}
              </a>
              <span v-else>{{ sourceName }}</span>
            </dd>
          </div>
          <div class="specs__row">
            <dt>类型</dt>
            <dd>{{ kindLabel(asset.kind) }}</dd>
          </div>
          <div v-if="asset.width && asset.height" class="specs__row">
            <dt>尺寸</dt>
            <dd>{{ asset.width }} × {{ asset.height }}</dd>
          </div>
          <div v-if="asset.bytes" class="specs__row">
            <dt>大小</dt>
            <dd>{{ formatBytes(asset.bytes) }}</dd>
          </div>
        </dl>

        <div class="license">
          <div class="license__head">
            <span class="license__name">{{ license.name || license.code }}</span>
            <span class="pill" :class="license.commercial ? 'pill--ok' : 'pill--no'">
              {{ license.commercial ? '可商用' : '不可商用' }}
            </span>
            <span v-if="license.attribution" class="pill">需署名</span>
          </div>

          <p v-if="license.attribution_text" class="license__text">
            {{ license.attribution_text }}
            <button class="license__copy" @click="copyText">复制</button>
          </p>
          <p v-else class="license__text license__text--muted">该许可无需署名。</p>

          <a
            v-if="license.license_url"
            class="license__link"
            :href="license.license_url"
            target="_blank"
            rel="noopener noreferrer"
          >查看许可原文 →</a>
        </div>

        <div v-if="tags.length" class="detail__tags">
          <span v-for="t in tags" :key="t.slug" class="tag">{{ t.name }}</span>
        </div>

        <a
          v-if="canDownload && asset.original_url"
          class="detail__download"
          :href="asset.original_url"
          target="_blank"
          rel="noopener noreferrer"
        >下载原文件</a>
        <p v-else-if="!canDownload" class="detail__note">该许可不提供站内下载，请通过来源页获取。</p>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useAssetApi, assetPreview, formatBytes } from '@/api/assets'
import type { AssetLike } from '@/api/assets'
import { streamAiRequest } from '@/composables/useAi'
import { useAuthStore } from '@/stores/auth'

/** 详情页用到的素材字段 */
interface AssetDetail extends AssetLike {
  title: string
  kind: string
  author?: string | null
  source_url?: string | null
  source_name?: string | null
  width?: number | null
  height?: number | null
  bytes?: number | null
}

/** 许可信息（api/license_lib.php 返回的子集） */
interface LicenseInfo {
  code?: string
  name?: string
  commercial?: boolean
  attribution?: boolean
  attribution_text?: string | null
  license_url?: string | null
  download?: boolean
}

interface AssetTag {
  slug: string
  name: string
}

const route = useRoute()
const { getAsset } = useAssetApi()
const auth = useAuthStore()

const asset = ref<AssetDetail | null>(null)
const license = ref<LicenseInfo>({})
const tags = ref<AssetTag[]>([])
const sourceName = ref('')
const loading = ref(true)
const error = ref('')

// 标题 AI 翻译（英→中 / 中→英 自动判断方向）
const translated = ref('')
const showTranslated = ref(false)
const translating = ref(false)
const transError = ref('')

const canAiTranslate = computed(() => auth.isLoggedIn)
const titleHasCjk = computed(() => /[\u4e00-\u9fa5]/.test(asset.value?.title || ''))

const preview = computed(() => assetPreview(asset.value))
const canDownload = computed(() => !!license.value.download)

function kindLabel(k: string): string {
  const map: Record<string, string> = { photo: '图片', icon: '图标', texture: '纹理', model: '模型', audio: '音频', video: '视频' }
  return map[k] || '素材'
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await getAsset(String(route.params.id))
    if (!res || res.success === false) {
      error.value = (res && res.message) || '素材不存在'
      return
    }
    const data = res.data || {}
    asset.value = data.asset || null
    license.value = data.license || {}
    tags.value = data.tags || []
    sourceName.value = data.source?.name || data.asset?.source_name || '来源'
  } catch {
    error.value = '加载失败，请稍后重试'
  } finally {
    loading.value = false
  }
}

async function copyText() {
  try {
    await navigator.clipboard.writeText(license.value.attribution_text || '')
  } catch {
    // 剪贴板不可用时静默失败，用户仍可手动选中文本
  }
}

/** 已翻译 → 切换显示；未翻译 → 流式生成 */
async function toggleTranslate() {
  if (translated.value && !translating.value) {
    showTranslated.value = !showTranslated.value
    return
  }
  if (!canAiTranslate.value || !asset.value || translating.value) return

  translating.value = true
  translated.value = ''
  transError.value = ''

  const target = titleHasCjk.value ? 'English' : '简体中文'
  const prompt = `把下面这个素材标题翻译成${target}，只输出译文本身，不要引号、不要解释：\n\n${asset.value.title}`

  try {
    const result = await streamAiRequest(
      '/ai-proxy.php',
      { scene: 'asset_translate', prompt },
      {
        timeoutMs: 60_000,
        onDelta({ text }: { text: string }) {
          // 逐帧增量：直接赋值会被下一帧覆盖，只剩最后一两个字
          translated.value += text
        }
      }
    )

    if (result.needLogin) {
      transError.value = '登录已过期，请重新登录后再试'
      translated.value = ''
      return
    }
    if (!result.ok) {
      transError.value = result.message || '翻译失败，请稍后再试'
      translated.value = ''
      return
    }
    // 以累积正文收口：即使某一帧回调被跳过，也保证展示完整译文
    if (result.text) translated.value = result.text
    showTranslated.value = true
  } catch (e) {
    transError.value = '翻译失败：' + ((e as { message?: string } | null)?.message || '未知错误')
    translated.value = ''
  } finally {
    translating.value = false
  }
}

onMounted(async () => {
  if (!auth.user) await auth.checkSession()
  await load()
})
</script>

<style scoped>
.detail {
  max-width: 1100px;
  margin: 0 auto;
  padding: 28px 20px 64px;
}
.detail__back {
  display: inline-block;
  margin-bottom: 20px;
  color: var(--text-dim);
  font-size: 0.9rem;
  text-decoration: none;
}
.detail__back:hover {
  color: var(--text);
}
.detail__state {
  padding: 60px 0;
  text-align: center;
  color: var(--text-dim);
}
.detail__grid {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  gap: 32px;
}
.detail__media {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 320px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface-hover);
  overflow: hidden;
}
.detail__media img {
  max-width: 100%;
  max-height: 70vh;
  object-fit: contain;
}
.detail__ph {
  color: var(--text-3);
  font-size: 0.9rem;
}
.detail__title-row {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 10px;
  margin-bottom: 6px;
}
.detail__title {
  margin: 0;
  font-size: 1.6rem;
  line-height: 1.3;
}
.detail__trans {
  flex: 0 0 auto;
  padding: 3px 10px;
  border: 1px solid var(--line);
  border-radius: 999px;
  background: var(--surface);
  color: var(--text-dim);
  font-size: 0.74rem;
  cursor: pointer;
  transition: color 0.15s ease, border-color 0.15s ease;
}
.detail__trans:hover:not(:disabled) {
  color: var(--text);
  border-color: var(--text-dim);
}
.detail__trans:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.detail__title-trans {
  margin: 0 0 8px;
  color: var(--text-dim);
  font-size: 1.02rem;
  line-height: 1.5;
}
.detail__trans-err {
  margin: 0 0 8px;
  color: #b91c1c;
  font-size: 0.8rem;
}
.detail__author {
  margin: 0 0 20px;
  color: var(--text-dim);
  font-size: 0.95rem;
}
.specs {
  margin: 0 0 20px;
  padding: 0;
  border-top: 1px solid var(--line);
}
.specs__row {
  display: flex;
  gap: 12px;
  padding: 8px 0;
  border-bottom: 1px solid var(--line);
  font-size: 0.9rem;
}
.specs__row dt {
  flex: 0 0 56px;
  color: var(--text-3);
}
.specs__row dd {
  margin: 0;
  color: var(--text);
  word-break: break-all;
}
.specs__row a {
  color: var(--accent);
  text-decoration: none;
}
.license {
  padding: 16px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--surface);
}
.license__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 10px;
}
.license__name {
  color: var(--text);
  font-weight: 600;
  font-size: 0.95rem;
}
.pill {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.72rem;
}
.pill--ok {
  background: #ecfdf5;
  color: #047857;
}
.pill--no {
  background: #fef2f2;
  color: #b91c1c;
}
.license__text {
  margin: 0 0 8px;
  font-size: 0.86rem;
  line-height: 1.6;
  color: var(--text);
  word-break: break-word;
}
.license__text--muted {
  color: var(--text-3);
}
.license__copy {
  margin-left: 8px;
  padding: 1px 8px;
  border: 1px solid var(--line);
  border-radius: 6px;
  background: var(--surface);
  font-size: 0.75rem;
  cursor: pointer;
}
.license__link {
  font-size: 0.82rem;
  color: var(--accent);
  text-decoration: none;
}
.detail__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 18px 0;
}
.tag {
  padding: 3px 10px;
  border-radius: 999px;
  background: var(--surface-hover);
  color: var(--text-dim);
  font-size: 0.76rem;
}
.detail__download {
  display: inline-block;
  margin-top: 4px;
  padding: 10px 20px;
  border-radius: 8px;
  background: var(--text);
  color: var(--bg);
  font-size: 0.9rem;
  text-decoration: none;
}
.detail__note {
  margin: 0;
  color: var(--text-3);
  font-size: 0.84rem;
}
@media (max-width: 760px) {
  .detail__grid {
    grid-template-columns: 1fr;
    gap: 20px;
  }
  .detail__media {
    min-height: 220px;
  }
}
</style>
