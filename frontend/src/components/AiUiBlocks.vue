<template>
  <div v-if="blocks.length" class="ai-ui">
    <section v-for="(b, i) in blocks" :key="i" class="ai-ui-block">
      <p v-if="b.title" class="ai-ui-title">{{ b.title }}</p>

      <!-- 作品卡片：标题 + 分类/标签 + 热度，点击进作品详情 -->
      <div v-if="b.type === 'artwork_cards'" class="ai-cards">
        <component
          :is="it.url ? 'router-link' : 'div'"
          v-for="it in b.items"
          :key="it.id || it.title"
          :to="it.url || undefined"
          class="ai-card"
        >
          <p class="ai-card-title">{{ it.title }}</p>
          <p v-if="it.category || (it.tags && it.tags.length)" class="ai-card-meta">
            <span v-if="it.category">{{ it.category }}</span>
            <span v-for="t in (it.tags || [])" :key="t" class="ai-card-tag">#{{ t }}</span>
          </p>
          <p v-if="it.likes" class="ai-card-likes">♥ {{ it.likes }}</p>
        </component>
      </div>

      <!-- 热度榜 -->
      <ol v-else-if="b.type === 'ranking_list'" class="ai-rank">
        <component
          :is="it.url ? 'router-link' : 'li'"
          v-for="it in b.items"
          :key="it.rank"
          :to="it.url || undefined"
          class="ai-rank-item"
        >
          <span class="ai-rank-no">{{ it.rank }}</span>
          <span class="ai-rank-title">{{ it.title }}</span>
          <span v-if="it.likes" class="ai-rank-likes">♥ {{ it.likes }}</span>
        </component>
      </ol>

      <!-- 公告列表 -->
      <ul v-else-if="b.type === 'announcement_list'" class="ai-ann">
        <li v-for="it in b.items" :key="it.title" class="ai-ann-item">
          <span class="ai-ann-title">{{ it.title }}</span>
          <span v-if="it.date" class="ai-ann-date">{{ it.date }}</span>
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
/**
 * P1-11 生成式 UI：把 AI 收尾帧里的结构化块渲染成卡片 / 列表，而不是只显示纯文本。
 *
 * 数据来源：后端 `ai_tool_ui_blocks()`（工具结果 → UI 块），随 `done.ui` 下发。
 * 只渲染**白名单 type**：后端将来新增块类型时，老前端静默忽略，而不是渲染出空白或报错。
 *
 * ⚠️ P1-13 备注：本组件**暂不改为 `lang="ts"`**。原因是本仓 eslint 未接入
 * `@typescript-eslint/parser`（未安装），`.vue` 内的 TS 语法会直接使 `npm run lint` 报解析错误。
 * 待补上 TS 解析器与 eslint 覆盖配置后，再统一迁移组件 props 类型（已在 P1-13 交付文档登记）。
 */
import { computed } from 'vue'
import { AI_UI_BLOCK_TYPES } from '@/types/ai'

const props = defineProps({
  /** 结构化 UI 块数组（done.ui）：形状见 types/ai.ts 的 AiUiBlock */
  blocks: { type: Array, default: () => [] }
})

const KNOWN = AI_UI_BLOCK_TYPES

/** 只渲染白名单类型且 items 非空的块 */
const blocks = computed(() =>
  props.blocks.filter(
    (b) => b && KNOWN.includes(String(b.type)) && Array.isArray(b.items) && b.items.length > 0
  )
)
</script>

<style scoped>
.ai-ui {
  margin-top: 10px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.ai-ui-block {
  border: 1px solid var(--border, rgba(0, 0, 0, 0.08));
  border-radius: 10px;
  padding: 10px;
  background: var(--surface-2, rgba(0, 0, 0, 0.02));
}

.ai-ui-title {
  margin: 0 0 8px;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-dim, #666);
  letter-spacing: 0.02em;
}

/* 作品卡片 */
.ai-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 8px;
}

.ai-card {
  display: block;
  padding: 8px 10px;
  border-radius: 8px;
  border: 1px solid var(--border, rgba(0, 0, 0, 0.08));
  background: var(--surface, #fff);
  text-decoration: none;
  color: inherit;
  transition: border-color 0.15s ease, transform 0.15s ease;
}

.ai-card:hover {
  border-color: var(--accent, #7c6cf0);
  transform: translateY(-1px);
}

.ai-card-title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  line-height: 1.4;
  color: var(--text, #222);
}

.ai-card-meta {
  margin: 4px 0 0;
  font-size: 11px;
  color: var(--text-dim, #777);
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.ai-card-tag {
  color: var(--accent, #7c6cf0);
}

.ai-card-likes {
  margin: 4px 0 0;
  font-size: 11px;
  color: var(--text-dim, #777);
}

/* 热度榜 */
.ai-rank {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.ai-rank-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px 6px;
  border-radius: 6px;
  font-size: 12.5px;
  text-decoration: none;
  color: inherit;
}

.ai-rank-item:hover {
  background: var(--surface, rgba(0, 0, 0, 0.03));
}

.ai-rank-no {
  flex: 0 0 18px;
  text-align: center;
  font-weight: 700;
  color: var(--accent, #7c6cf0);
}

.ai-rank-title {
  flex: 1 1 auto;
  color: var(--text, #222);
}

.ai-rank-likes {
  flex: 0 0 auto;
  font-size: 11px;
  color: var(--text-dim, #777);
}

/* 公告 */
.ai-ann {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.ai-ann-item {
  display: flex;
  justify-content: space-between;
  gap: 8px;
  font-size: 12.5px;
}

.ai-ann-title {
  color: var(--text, #222);
}

.ai-ann-date {
  color: var(--text-dim, #888);
  flex: 0 0 auto;
}
</style>
