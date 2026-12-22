<template>
  <section class="nf-wrap">
    <div class="nf-shell">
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
        你摸到的是一张「白板」——页面不存在、已被移除，或者地址打错了。
        <br class="br" />
        回到大厅再摸一张吧，筒门常开。
      </p>

      <div class="nf-actions">
        <router-link v-magnet to="/" class="btn nf-primary">回到首页</router-link>
        <router-link v-magnet to="/assets" class="btn nf-ghost">去素材库</router-link>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
// F-10：趣味 404，无需脚本，纯展示
</script>

<style scoped>
.nf-wrap {
  min-height: calc(100vh - 140px);
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: clamp(24px, 5vw, 48px) 16px;
  text-align: center;
}

.nf-shell {
  width: min(100%, 580px);
  padding: clamp(28px, 5vw, 48px) clamp(20px, 5vw, 48px) clamp(24px, 4vw, 36px);
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: var(--shadow);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

/* 麻将牌保留为单卡内的品牌插画 */
.nf-card {
  position: relative;
  width: 150px;
  height: 210px;
  margin: 0 auto 2rem;
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: linear-gradient(
    150deg,
    color-mix(in srgb, var(--surface) 96%, var(--accent) 4%),
    color-mix(in srgb, var(--bg) 88%, var(--accent) 12%)
  );
  box-shadow:
    var(--shadow),
    0 18px 40px -8px color-mix(in srgb, var(--text) 18%, transparent),
    inset 0 0 0 6px color-mix(in srgb, var(--surface) 55%, transparent);
  transform: rotate(-2.5deg);
  transition: transform var(--dur-base) var(--ease-spring);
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
  color: var(--accent);
  font-size: 11px;
  line-height: 1.15;
  font-weight: 700;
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
  color: var(--accent);
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 58px;
  font-weight: 700;
  text-shadow: 0 2px 0 color-mix(in srgb, var(--surface) 80%, transparent);
}

.nf-card-bottom {
  position: absolute;
  right: 12px;
  bottom: 12px;
  display: flex;
  gap: 4px;
}

.nf-card-bottom i {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--accent2);
}

.nf-card-shine {
  position: absolute;
  top: 12px;
  right: 14px;
  left: 14px;
  height: 46px;
  border-radius: var(--radius-sm);
  background: linear-gradient(180deg, color-mix(in srgb, var(--surface) 60%, transparent), transparent);
  pointer-events: none;
}

.nf-title {
  margin: 0 0 0.7rem;
  color: var(--text);
  font-size: clamp(1.5rem, 4vw, 2rem);
  font-weight: 800;
}

.nf-desc {
  max-width: 460px;
  margin: 0 auto 1.8rem;
  color: var(--text-dim);
  font-size: 0.98rem;
  line-height: 1.9;
}

.nf-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 12px;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 46px;
  padding: 0 1.8rem;
  border: 1px solid transparent;
  border-radius: var(--radius-pill);
  font-size: 0.95rem;
  font-weight: 700;
  text-decoration: none;
  cursor: pointer;
  transition:
    transform var(--dur-base) var(--ease-soft),
    border-color var(--dur-base) var(--ease-soft),
    box-shadow var(--dur-base) var(--ease-soft);
}

.nf-primary {
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  color: var(--accent-ink);
  box-shadow: 0 12px 28px -14px var(--accent-glow);
}

.nf-primary:hover {
  transform: translateY(-2px);
  box-shadow: 0 16px 32px -14px var(--accent-glow);
}

.nf-ghost {
  border-color: var(--glass-line);
  background: transparent;
  color: var(--text);
}

.nf-ghost:hover {
  border-color: var(--accent);
  color: var(--accent);
  transform: translateY(-2px);
}

.nf-primary:focus-visible,
.nf-ghost:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 3px;
}

@media (max-width: 480px) {
  .nf-shell {
    padding: 28px 20px 24px;
  }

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

@media (prefers-reduced-motion: reduce) {
  .nf-card,
  .btn {
    transition: none;
  }

  .nf-card:hover,
  .nf-primary:hover,
  .nf-ghost:hover {
    transform: none;
  }
}
</style>
