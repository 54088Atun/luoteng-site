<script setup lang="ts">
/**
 * 助手页生成式 UI（W8 四帧之一 `ui` 的渲染器）
 *
 * 数据来源：`/api/agent/agent_run.php` 的 `ui` 帧与 `done.ui.blocks`，
 * 由后端 `api/agent/tool_registry.php` 从工具结果转换而来。
 *
 * 约定：
 *   1. 只渲染白名单 type，未知块静默忽略（后端将来新增块类型时老前端不崩）；
 *   2. 只展示后端已裁剪过的标题级字段（标题 / 作者 / 许可 / 尺寸），不回显正文；
 *   3. 标题走文本插值，零 XSS；外链图片加载失败只隐藏图片，不留破图。
 */
import { computed, ref } from 'vue'
import { ASSISTANT_UI_BLOCK_TYPES } from '@/types/ai'
import type { AgentAssetItem, AgentKbItem, AssistantUiBlock } from '@/types/ai'

const props = withDefaults(defineProps<{ blocks?: AssistantUiBlock[] }>(), {
  blocks: () => []
})

const KNOWN = ASSISTANT_UI_BLOCK_TYPES as readonly string[]

/** 只渲染白名单类型且 items 非空的块 */
const blocks = computed<AssistantUiBlock[]>(() =>
  props.blocks.filter((b) => b && KNOWN.includes(String(b.type)) && Array.isArray(b.items) && b.items.length > 0)
)

/** 图片加载失败的素材 id（失败即隐藏图片，不显示破图） */
const brokenThumbs = ref<Record<number, boolean>>({})

function markBroken(id: number): void {
  brokenThumbs.value = { ...brokenThumbs.value, [id]: true }
}

/** 缩略图可能是绝对 URL、以 / 开头的站内路径，或相对路径 */
function thumbSrc(path?: string | null): string {
  if (!path) return ''
  if (/^https?:\/\//i.test(path) || path.startsWith('/')) return path
  return '/' + path
}

function dims(item: AgentAssetItem): string {
  return item.width && item.height ? `${item.width}×${item.height}` : ''
}

function assetHref(item: AgentAssetItem): string {
  return item.href || `/assets/${item.id}`
}

const KB_TYPE_LABELS: Record<string, string> = {
  knowledge: '知识点',
  tutorial: '教程',
  case: '案例',
  faq: '问答'
}

function kbTypeLabel(t: string): string {
  return KB_TYPE_LABELS[t] || '条目'
}

function kbItems(b: AssistantUiBlock): AgentKbItem[] {
  return b.type === 'kb_cards' ? b.items : []
}
</script>

<template>
  <div v-if="blocks.length" class="aui">
    <section v-for="(b, i) in blocks" :key="i" class="aui__block">
      <p v-if="b.title" class="aui__title">{{ b.title }}</p>

      <!-- 素材卡（多张 / 单张共用同一套卡片） -->
      <div
        v-if="b.type === 'asset_cards' || b.type === 'asset_card'"
        class="aui__grid"
        :class="{ 'aui__grid--single': b.type === 'asset_card' }"
      >
        <router-link
          v-for="it in b.items"
          :key="it.id"
          :to="assetHref(it)"
          class="aui-card"
        >
          <div v-if="it.thumb_path && !brokenThumbs[it.id]" class="aui-card__thumb">
            <img
              :src="thumbSrc(it.thumb_path)"
              :alt="it.title"
              loading="lazy"
              decoding="async"
              @error="markBroken(it.id)"
            />
          </div>
          <div class="aui-card__body">
            <p class="aui-card__title">{{ it.title }}</p>
            <p class="aui-card__meta">
              <span v-if="it.license_name" class="aui-card__lic">{{ it.license_name }}</span>
              <span v-if="it.commercial_ok" class="aui-card__flag aui-card__flag--ok">可商用</span>
              <span v-if="it.attribution_required" class="aui-card__flag">需署名</span>
            </p>
            <p class="aui-card__sub">
              <span v-if="it.author">{{ it.author }}</span>
              <span v-if="dims(it)">{{ dims(it) }}</span>
              <span v-if="it.source_name">{{ it.source_name }}</span>
            </p>
          </div>
        </router-link>
      </div>

      <!-- 许可卡：只陈述条款事实 -->
      <div v-else-if="b.type === 'license_card'" class="aui-lic">
        <div v-for="(it, idx) in b.items" :key="idx" class="aui-lic__item">
          <p class="aui-lic__name">{{ it.license_name }}</p>
          <dl class="aui-lic__facts">
            <div>
              <dt>商用</dt>
              <dd :class="it.commercial_ok ? 'is-ok' : 'is-no'">{{ it.commercial_ok ? '可商用' : '不可商用' }}</dd>
            </div>
            <div>
              <dt>署名</dt>
              <dd>{{ it.attribution_required ? '需署名' : '无需署名' }}</dd>
            </div>
            <div>
              <dt>下载</dt>
              <dd>{{ it.download_ok ? '允许' : '不提供' }}</dd>
            </div>
            <div>
              <dt>打包导出</dt>
              <dd>{{ it.export_ok ? '允许' : '不允许' }}</dd>
            </div>
          </dl>
          <p v-if="it.attribution_text" class="aui-lic__credit">署名：{{ it.attribution_text }}</p>
          <ul v-if="it.notes && it.notes.length" class="aui-lic__notes">
            <li v-for="n in it.notes" :key="n">{{ n }}</li>
          </ul>
        </div>
      </div>

      <!-- 知识库条目 -->
      <div v-else-if="b.type === 'kb_cards'" class="aui-kb">
        <router-link
          v-for="it in kbItems(b)"
          :key="it.id"
          :to="it.href || `/kb/${it.id}`"
          class="aui-kb__item"
        >
          <p class="aui-kb__head">
            <span class="aui-kb__type">{{ kbTypeLabel(it.type) }}</span>
            <span v-if="it.license_name" class="aui-kb__lic">{{ it.license_name }}</span>
          </p>
          <p class="aui-kb__title">{{ it.title }}</p>
          <p v-if="it.summary" class="aui-kb__sum">{{ it.summary }}</p>
        </router-link>
      </div>
    </section>
  </div>
</template>

<style scoped>
.aui {
  margin-top: 10px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.aui__block {
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 10px;
  background: color-mix(in srgb, var(--surface) 92%, transparent);
}

.aui__title {
  margin: 0 0 8px;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-dim);
  letter-spacing: 0.02em;
}

/* ---------------- 素材卡 ---------------- */
.aui__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 8px;
}

.aui__grid--single {
  grid-template-columns: minmax(0, 240px);
}

.aui-card {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface);
  text-decoration: none;
  color: inherit;
  transition: border-color 0.15s ease, transform 0.15s ease;
}

.aui-card:hover {
  border-color: var(--accent);
  transform: translateY(-1px);
}

.aui-card__thumb {
  aspect-ratio: 16 / 10;
  overflow: hidden;
  background: var(--surface-2, rgba(0, 0, 0, 0.04));
}

.aui-card__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.aui-card__body {
  padding: 8px 10px 10px;
}

.aui-card__title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  line-height: 1.4;
  color: var(--text);
  overflow: hidden;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

.aui-card__meta {
  margin: 5px 0 0;
  display: flex;
  flex-wrap: wrap;
  gap: 4px 6px;
  font-size: 11px;
  color: var(--text-dim);
}

.aui-card__lic {
  color: var(--text-dim);
}

.aui-card__flag {
  padding: 0 6px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: color-mix(in srgb, var(--surface) 70%, transparent);
}

.aui-card__flag--ok {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 45%, var(--border));
}

.aui-card__sub {
  margin: 4px 0 0;
  display: flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  font-size: 11px;
  color: var(--text-dim);
  opacity: 0.9;
}

/* ---------------- 许可卡 ---------------- */
.aui-lic__item + .aui-lic__item {
  margin-top: 10px;
  padding-top: 10px;
  border-top: 1px dashed var(--border);
}

.aui-lic__name {
  margin: 0 0 8px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
}

.aui-lic__facts {
  margin: 0;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(96px, 1fr));
  gap: 6px;
}

.aui-lic__facts div {
  padding: 6px 8px;
  border-radius: 8px;
  background: var(--surface-2, rgba(0, 0, 0, 0.03));
}

.aui-lic__facts dt {
  font-size: 11px;
  color: var(--text-dim);
}

.aui-lic__facts dd {
  margin: 2px 0 0;
  font-size: 12.5px;
  color: var(--text);
}

.aui-lic__facts dd.is-ok {
  color: var(--accent);
  font-weight: 600;
}

.aui-lic__facts dd.is-no {
  color: var(--text);
}

.aui-lic__credit {
  margin: 8px 0 0;
  font-size: 11.5px;
  line-height: 1.6;
  color: var(--text-dim);
  word-break: break-all;
}

.aui-lic__notes {
  margin: 6px 0 0;
  padding-left: 18px;
  font-size: 11.5px;
  line-height: 1.6;
  color: var(--text-dim);
}

/* ---------------- 知识库卡 ---------------- */
.aui-kb {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.aui-kb__item {
  display: block;
  padding: 8px 10px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface);
  text-decoration: none;
  color: inherit;
  transition: border-color 0.15s ease;
}

.aui-kb__item:hover {
  border-color: var(--accent);
}

.aui-kb__head {
  margin: 0 0 4px;
  display: flex;
  gap: 8px;
  font-size: 11px;
  color: var(--text-dim);
}

.aui-kb__type {
  color: var(--accent);
}

.aui-kb__title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  line-height: 1.4;
  color: var(--text);
}

.aui-kb__sum {
  margin: 4px 0 0;
  font-size: 12px;
  line-height: 1.55;
  color: var(--text-dim);
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
