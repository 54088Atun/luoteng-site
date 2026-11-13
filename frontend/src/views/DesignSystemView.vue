<script setup lang="ts">
/**
 * 设计系统 token 页（P0-27）
 *
 * 把现有 CSS 变量主题（明暗 / 强调色）整理为可访问的 token 清单：
 * 颜色 / 结构线 / 强调色 / 状态色 / 字体 / 圆角 / 间距 / 动效时长与缓动。
 * 所有示例直接消费 var(--token)，切换主题/强调色时实时联动，是「设计系统文档化」的活证据。
 * 无外部依赖、不引入新运行时。
 */
import { computed } from 'vue'

// 颜色 token 清单：name = CSS 变量名，desc = 用途，swatch 用 var() 实时取色
const colorTokens = [
  { name: '--bg', desc: '纸面底（全站背景）' },
  { name: '--surface', desc: '卡片面（浮于纸面之上）' },
  { name: '--surface-hover', desc: 'hover / 选中态' },
  { name: '--text', desc: '主文字（墨色）' },
  { name: '--text-dim', desc: '次级文字' },
  { name: '--text-3', desc: '三级：技术注释 / 元信息' },
  { name: '--line', desc: '常规分隔线（1px）' },
  { name: '--line-strong', desc: '分组强分隔' },
  { name: '--border', desc: '边框' },
  { name: '--accent', desc: '强调色（随 data-accent 切换）' },
  { name: '--accent2', desc: '强调色渐变终点' },
  { name: '--accent-ink', desc: '强调色表面上的前景文字' },
  { name: '--state-error', desc: '状态色：错误 / 危险' }
]

const motionTokens = [
  { name: '--dur-fast', desc: '0.16s · 微交互（hover / 高亮）' },
  { name: '--dur-base', desc: '0.28s · 常规过渡' },
  { name: '--dur-slow', desc: '0.64s · 进入 / 显现' },
  { name: '--ease-out', desc: 'cubic-bezier(0.23,1,0.32,1)' },
  { name: '--ease-soft', desc: '进易出缓（进入/显现）' },
  { name: '--ease-spring', desc: '微回弹（卡片/按钮浮起）' }
]

const radius = 'var(--radius)'
const monoSample = computed(() => '0123 编号 · 2026-10-11')
</script>

<template>
  <main class="ds">
    <header class="ds__head">
      <h1>设计系统 · Design Tokens</h1>
      <p class="ds__sub">
        本站以 CSS 变量承载全部视觉规范，明暗主题（<code>data-theme</code>）与强调色（<code>data-accent</code>）
        叠加切换。本页所有色块与示例均实时消费变量，切换右上角主题即可看到联动。
      </p>
    </header>

    <!-- 颜色 -->
    <section class="ds__sec">
      <h2>颜色 Colors</h2>
      <div class="ds__grid">
        <div v-for="t in colorTokens" :key="t.name" class="ds__swatch">
          <span class="ds__chip" :style="{ background: `var(${t.name})` }"></span>
          <div class="ds__meta">
            <code>{{ t.name }}</code>
            <span>{{ t.desc }}</span>
          </div>
        </div>
      </div>
    </section>

    <!-- 结构线 / 圆角 / 阴影 -->
    <section class="ds__sec">
      <h2>结构 · Structure</h2>
      <div class="ds__row">
        <div class="ds__demo-card">
          <span class="ds__demo-label">圆角 radius</span>
          <div class="ds__demo-box" :style="{ borderRadius: radius }">8px</div>
        </div>
        <div class="ds__demo-card">
          <span class="ds__demo-label">细线分隔 line</span>
          <div class="ds__line-demo"><i></i><i></i></div>
        </div>
        <div class="ds__demo-card">
          <span class="ds__demo-label">卡片阴影 shadow</span>
          <div class="ds__demo-box ds__demo-box--shadow">surface</div>
        </div>
      </div>
    </section>

    <!-- 字体 -->
    <section class="ds__sec">
      <h2>字体 Typography</h2>
      <div class="ds__row">
        <div class="ds__demo-card">
          <span class="ds__demo-label">正文字体</span>
          <p class="ds__font-sample">墨色纸面 · 出版级对比 The quick brown fox.</p>
        </div>
        <div class="ds__demo-card">
          <span class="ds__demo-label">等宽 --font-mono（编号/日期/元信息）</span>
          <p class="ds__mono">{{ monoSample }}</p>
        </div>
      </div>
    </section>

    <!-- 动效 -->
    <section class="ds__sec">
      <h2>动效 Motion</h2>
      <ul class="ds__motion">
        <li v-for="m in motionTokens" :key="m.name">
          <code>{{ m.name }}</code><span>{{ m.desc }}</span>
        </li>
      </ul>
      <div class="ds__spring-demo">悬停查看 spring 浮起（--ease-spring）</div>
    </section>

    <!-- 强调色实时示例 -->
    <section class="ds__sec">
      <h2>强调色 Accent（随主题联动）</h2>
      <button type="button" class="ds__accent-btn">强调色按钮</button>
      <span class="ds__accent-text">强调色文字</span>
    </section>
  </main>
</template>

<style scoped>
.ds {
  max-width: 880px;
  margin: 0 auto;
  padding: 2rem 1.25rem 4rem;
  color: var(--text);
}
.ds__head h1 {
  font-size: 1.8rem;
  margin: 0 0 0.4rem;
}
.ds__sub {
  color: var(--text-dim);
  line-height: 1.7;
  font-size: 0.95rem;
}
.ds__sub code {
  background: var(--surface-hover);
  padding: 0.05em 0.35em;
  border-radius: 4px;
  font-size: 0.85em;
}
.ds__sec {
  margin-top: 2.4rem;
  padding-top: 1.2rem;
  border-top: 1px solid var(--line);
}
.ds__sec h2 {
  font-size: 1.15rem;
  margin: 0 0 1rem;
}
.ds__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 0.75rem;
}
.ds__swatch {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 0.5rem 0.6rem;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface);
}
.ds__chip {
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  border-radius: 6px;
  border: 1px solid var(--line);
}
.ds__meta {
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.ds__meta code {
  font-size: 0.78rem;
  color: var(--accent);
  font-family: var(--font-mono);
}
.ds__meta span {
  font-size: 0.8rem;
  color: var(--text-dim);
}
.ds__row {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
}
.ds__demo-card {
  flex: 1 1 220px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface);
  padding: 0.9rem;
}
.ds__demo-label {
  display: block;
  font-size: 0.8rem;
  color: var(--text-dim);
  margin-bottom: 0.6rem;
}
.ds__demo-box {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 64px;
  border: 1px solid var(--line);
  font-family: var(--font-mono);
  font-size: 0.85rem;
  color: var(--text-dim);
}
.ds__demo-box--shadow {
  box-shadow: var(--shadow);
  border: none;
}
.ds__line-demo {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 6px 0;
}
.ds__line-demo i {
  display: block;
  height: 1px;
  background: var(--line);
}
.ds__line-demo i:last-child {
  height: 2px;
  background: var(--line-strong);
}
.ds__font-sample {
  margin: 0;
  font-size: 1rem;
}
.ds__mono {
  margin: 0;
  font-family: var(--font-mono);
  font-size: 0.95rem;
  color: var(--text-dim);
}
.ds__motion {
  list-style: none;
  margin: 0 0 1rem;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 0.4rem 1rem;
}
.ds__motion li {
  display: flex;
  gap: 0.5rem;
  font-size: 0.85rem;
  color: var(--text-dim);
}
.ds__motion code {
  color: var(--accent);
  font-family: var(--font-mono);
  font-size: 0.8rem;
  white-space: nowrap;
}
.ds__spring-demo {
  display: inline-block;
  padding: 0.5rem 1rem;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface);
  font-size: 0.85rem;
  color: var(--text-dim);
  transition: transform var(--dur-base) var(--ease-spring);
}
.ds__spring-demo:hover {
  transform: translateY(-3px);
}
.ds__accent-btn {
  padding: 0.5rem 1.2rem;
  border: none;
  border-radius: var(--radius);
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  font-size: 0.9rem;
  cursor: pointer;
  margin-right: 1rem;
}
.ds__accent-text {
  color: var(--accent);
  font-weight: 600;
}
</style>
