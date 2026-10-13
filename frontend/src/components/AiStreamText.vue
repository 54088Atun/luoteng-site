<script setup lang="ts">
/**
 * 流式正文片段（P0-17 前端侧）
 *
 * 只负责「已收到的正文 + 生成中的光标」，不做节流、不做打字机重放：
 * 文本是按上游节奏逐块到达的，再人为延时反而让首字变慢。
 *
 * 无障碍：这里刻意**不挂** aria-live。逐 token 更新 live region 会让读屏
 * 把每个字都念一遍（几乎不可用）。对读屏的播报由 ChatBot 在粗粒度里程碑上
 * 用独立的 role="status" 区域完成。
 */
defineProps({
  text: { type: String, default: '' },
  streaming: { type: Boolean, default: false }
})
</script>

<template>
  <span class="stream-text" :aria-busy="streaming ? 'true' : 'false'"><span class="stream-text__body">{{ text }}</span><span v-if="streaming" class="stream-caret" aria-hidden="true"></span></span>
</template>

<style scoped>
.stream-text {
  display: inline;
}

/* 换行/空格原样保留，且只承载纯文本节点：
   若把 pre-wrap 提到气泡层，模板缩进会被渲染成可见空白 */
.stream-text__body {
  white-space: pre-wrap;
}

.stream-caret {
  display: inline-block;
  width: 0.42em;
  height: 1em;
  margin-left: 2px;
  vertical-align: -0.14em;
  background: var(--accent);
  border-radius: 1px;
  animation: caret-blink 1s steps(2, start) infinite;
}

@keyframes caret-blink {
  0%, 50% { opacity: 1; }
  50.01%, 100% { opacity: 0.15; }
}

/* 关闭动效时保持「有光标」这一状态提示，只是不再闪烁 */
@media (prefers-reduced-motion: reduce) {
  .stream-caret {
    animation: none;
    opacity: 0.75;
  }
}
</style>
