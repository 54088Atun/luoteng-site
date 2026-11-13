<template>
  <section class="nf-wrap">
    <!-- 麻将牌插画：白板牌面手写风 404 -->
    <div class="nf-card" aria-hidden="true">
      <div class="nf-card-top">
        <span>陆</span>
        <span>筒</span>
      </div>
      <div class="nf-card-face">
        <span class="nf-zero">4</span>
        <span class="nf-zero">0</span>
        <span class="nf-zero">4</span>
      </div>
      <div class="nf-card-bottom">
        <i></i><i></i><i></i>
      </div>
      <div class="nf-card-shine"></div>
    </div>

    <h1 class="nf-title">这张牌不在牌谱里</h1>
    <p class="nf-desc">
      你摸到的是一张「白板」——页面不存在、已被移除,或者地址打错了。
      <br class="br" />
      回到大厅再摸一张吧,筒门常开。
    </p>

    <div class="nf-actions">
      <router-link v-magnet to="/" class="btn nf-primary">回到首页</router-link>
      <router-link v-magnet to="/games" class="btn nf-ghost">去游戏中心</router-link>
    </div>

    <router-link to="/" class="nf-back">← 返回陆筒工作室</router-link>
  </section>
</template>

<script setup lang="ts">
// F-10：趣味 404，无需脚本，纯展示
</script>

<style scoped>
.nf-wrap {
  min-height: calc(100vh - 140px);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 2rem 1rem 3rem;
}

/* ==== 麻将牌 ==== */
.nf-card {
  position: relative;
  width: 150px;
  height: 210px;
  border-radius: 16px;
  background: linear-gradient(150deg, #fdfcf9, #efece3);
  border: 1px solid rgba(0, 0, 0, 0.08);
  box-shadow:
    0 2px 4px rgba(0, 0, 0, 0.06),
    0 18px 40px -8px rgba(0, 0, 0, 0.18),
    inset 0 0 0 6px rgba(255, 255, 255, 0.55);
  margin-bottom: 2rem;
  transform: rotate(-2.5deg);
  transition: transform 0.3s ease;
}

.nf-card:hover {
  transform: rotate(0deg) translateY(-4px);
}

.nf-card-top {
  position: absolute;
  top: 10px;
  left: 12px;
  display: flex;
  flex-direction: column;
  font-size: 11px;
  line-height: 1.15;
  font-weight: 700;
  color: #2e8b8b;
}

.nf-card-face {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 2px;
}

.nf-zero {
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 58px;
  font-weight: 700;
  color: #2e8b8b;
  text-shadow: 0 2px 0 rgba(255, 255, 255, 0.8);
}

.nf-card-bottom {
  position: absolute;
  bottom: 12px;
  right: 12px;
  display: flex;
  gap: 4px;
}

.nf-card-bottom i {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: #2e8b8b;
}

.nf-card-shine {
  position: absolute;
  top: 12px;
  left: 14px;
  right: 14px;
  height: 46px;
  border-radius: 10px;
  background: linear-gradient(180deg, rgba(255, 255, 255, 0.6), transparent);
  pointer-events: none;
}

.nf-title {
  font-size: 1.7rem;
  font-weight: 700;
  color: var(--text);
  margin: 0 0 0.7rem;
}

.nf-desc {
  max-width: 460px;
  font-size: 0.98rem;
  color: var(--text-dim);
  line-height: 1.9;
  margin: 0 0 1.8rem;
}

.nf-actions {
  display: flex;
  gap: 14px;
  flex-wrap: wrap;
  justify-content: center;
  margin-bottom: 2.2rem;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0.7rem 1.8rem;
  border-radius: 999px;
  font-size: 0.95rem;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.25s ease;
  cursor: pointer;
}

.nf-primary {
  background: var(--accent);
  color: var(--accent-ink);
  box-shadow: 0 6px 18px -4px var(--accent-glow);
}

.nf-primary:hover {
  background: var(--accent2);
  color: var(--accent-ink);
  transform: translateY(-2px);
}

.nf-ghost {
  background: transparent;
  color: var(--text);
  border: 1px solid var(--border);
}

.nf-ghost:hover {
  border-color: var(--accent);
  color: var(--accent);
  transform: translateY(-2px);
}

.nf-back {
  font-size: 0.85rem;
  color: var(--text-dim);
  text-decoration: none;
  transition: color 0.2s;
}

.nf-back:hover {
  color: var(--accent);
}

/* 暗色主题下牌面换为深色描边风格 */
[data-theme='dark'] .nf-card {
  background: linear-gradient(150deg, #232935, #191e28);
  border-color: rgba(255, 255, 255, 0.1);
  box-shadow:
    0 2px 4px rgba(0, 0, 0, 0.3),
    0 18px 40px -8px rgba(0, 0, 0, 0.5),
    inset 0 0 0 6px rgba(255, 255, 255, 0.04);
}

[data-theme='dark'] .nf-zero {
  color: #5fc3c3;
  text-shadow: 0 2px 0 rgba(0, 0, 0, 0.35);
}

[data-theme='dark'] .nf-card-top {
  color: #5fc3c3;
}

[data-theme='dark'] .nf-card-bottom i {
  background: #5fc3c3;
}

[data-theme='dark'] .nf-card-shine {
  background: linear-gradient(180deg, rgba(255, 255, 255, 0.08), transparent);
}

@media (max-width: 480px) {
  .nf-card {
    width: 126px;
    height: 176px;
  }
  .nf-zero {
    font-size: 46px;
  }
  .nf-title {
    font-size: 1.4rem;
  }
  .nf-desc .br {
    display: none;
  }
}
</style>
