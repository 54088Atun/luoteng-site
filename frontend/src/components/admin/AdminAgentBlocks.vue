<script setup lang="ts">
/**
 * 后台「筒长」生成式 UI（W8）
 *
 * 数据来源：`/api/admin/agent_run.php` 的 `ui` 帧与 `done.ui.blocks`。
 * 只渲染白名单：stat_cards / audit_list / asset_rows / report_card；
 * 未知类型静默忽略，字段全部走文本插值。
 */
import { computed } from 'vue'
import { ADMIN_AGENT_UI_BLOCK_TYPES } from '@/types/ai'
import type { AdminAgentUiBlock } from '@/types/ai'

const props = withDefaults(defineProps<{ blocks?: AdminAgentUiBlock[] }>(), {
  blocks: () => []
})

const KNOWN = ADMIN_AGENT_UI_BLOCK_TYPES as readonly string[]

const blocks = computed<AdminAgentUiBlock[]>(() =>
  props.blocks.filter((b) => b && KNOWN.includes(String(b.type)) && Array.isArray(b.items) && b.items.length > 0)
)

const STATUS_TONE: Record<string, string> = {
  published: 'ok',
  license_checked: 'ok',
  needs_review: 'warn',
  blocked: 'bad',
  taken_down: 'muted'
}

function statusTone(status: string): string {
  return STATUS_TONE[status] || 'muted'
}
</script>

<template>
  <div v-if="blocks.length" class="aab">
    <section v-for="(b, i) in blocks" :key="i" class="aab__block">
      <p v-if="b.title" class="aab__title">{{ b.title }}</p>

      <!-- 指标卡 / 周报数据 -->
      <div v-if="b.type === 'stat_cards' || b.type === 'report_card'" class="aab__stats">
        <div v-for="it in b.items" :key="it.label" class="aab-stat">
          <p class="aab-stat__label">{{ it.label }}</p>
          <p class="aab-stat__value">{{ it.value }}</p>
          <p v-if="it.hint" class="aab-stat__hint">{{ it.hint }}</p>
        </div>
      </div>

      <!-- 初筛清单 -->
      <ul v-else-if="b.type === 'audit_list'" class="aab__list">
        <li v-for="it in b.items" :key="it.id" class="aab-row">
          <div class="aab-row__main">
            <router-link :to="it.href" class="aab-row__title">#{{ it.id }} {{ it.title }}</router-link>
            <p class="aab-row__meta">
              <span class="aab-chip" :class="'is-' + statusTone(it.status)">{{ it.status_label }}</span>
              <span>{{ it.license_name }}</span>
              <span v-for="issue in it.issues" :key="issue" class="aab-issue">{{ issue }}</span>
            </p>
          </div>
          <router-link :to="it.href" class="aab-row__link">查看</router-link>
        </li>
      </ul>

      <!-- 素材检索行 -->
      <ul v-else-if="b.type === 'asset_rows'" class="aab__list">
        <li v-for="it in b.items" :key="it.id" class="aab-row">
          <div class="aab-row__main">
            <router-link :to="it.href" class="aab-row__title">#{{ it.id }} {{ it.title }}</router-link>
            <p class="aab-row__meta">
              <span class="aab-chip" :class="'is-' + statusTone(it.status)">{{ it.status_label }}</span>
              <span v-if="it.license_name">{{ it.license_name }}</span>
              <span v-if="it.author">{{ it.author }}</span>
              <span v-if="it.source_name">{{ it.source_name }}</span>
              <span class="aab-row__time">{{ it.created_at }}</span>
            </p>
          </div>
          <router-link :to="it.href" class="aab-row__link">查看</router-link>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.aab {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 10px;
}

.aab__block {
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 10px;
  background: var(--surface);
}

.aab__title {
  margin: 0 0 8px;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-dim);
}

.aab__stats {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
  gap: 8px;
}

.aab-stat {
  padding: 8px 10px;
  border-radius: 8px;
  background: var(--surface-2, rgba(0, 0, 0, 0.03));
}

.aab-stat__label {
  margin: 0;
  font-size: 11px;
  color: var(--text-dim);
}

.aab-stat__value {
  margin: 3px 0 0;
  font-size: 17px;
  font-weight: 700;
  color: var(--text);
  line-height: 1.25;
}

.aab-stat__hint {
  margin: 3px 0 0;
  font-size: 10.5px;
  color: var(--text-dim);
}

.aab__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.aab-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 7px 9px;
  border-radius: 8px;
  border: 1px solid var(--border);
}

.aab-row__main {
  min-width: 0;
  flex: 1 1 auto;
}

.aab-row__title {
  font-size: 12.5px;
  font-weight: 600;
  color: var(--text);
  text-decoration: none;
  word-break: break-word;
}

.aab-row__title:hover {
  color: var(--accent);
}

.aab-row__meta {
  margin: 4px 0 0;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  font-size: 11px;
  color: var(--text-dim);
}

.aab-row__time {
  opacity: 0.75;
}

.aab-row__link {
  flex: 0 0 auto;
  font-size: 11.5px;
  color: var(--accent);
  text-decoration: none;
}

.aab-chip {
  padding: 0 6px;
  border-radius: 999px;
  border: 1px solid var(--border);
  font-size: 10.5px;
  line-height: 1.6;
}

.aab-chip.is-ok {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 45%, var(--border));
}

.aab-chip.is-warn {
  color: #b8860b;
  border-color: color-mix(in srgb, #b8860b 45%, var(--border));
}

.aab-chip.is-bad {
  color: #c0392b;
  border-color: color-mix(in srgb, #c0392b 45%, var(--border));
}

.aab-issue {
  padding: 0 6px;
  border-radius: 999px;
  background: color-mix(in srgb, #c0392b 10%, transparent);
  color: #c0392b;
  font-size: 10.5px;
}
</style>
