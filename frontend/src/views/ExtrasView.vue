<template>
  <div class="extras-view">
    <section class="hero">
      <h1>小小众小页面</h1>
      <p>更多有趣小页面正在迁移中，敬请期待</p>
      <router-link to="/" class="btn-home">返回首页</router-link>
    </section>

    <section ref="gridRef" class="pages-grid">
      <router-link data-mnt-key="fortune" to="/extras/fortune" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">🀄</div>
        <h3>每日一筒</h3>
        <p>抽一张今日麻将签，AI 帮你解今日签文</p>
      </router-link>
      <router-link data-mnt-key="clock" to="/extras/countdown" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">⏰</div>
        <h3>摸牌倒计时</h3>
        <p>距离牌局开始还有...</p>
      </router-link>
      <router-link data-mnt-key="moodboard" to="/extras/moodboard" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">📌</div>
        <h3>心情板</h3>
        <p>随便贴点什么</p>
      </router-link>
      <router-link data-mnt-key="spicy-meter" to="/extras/luck-meter" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">🌶️</div>
        <h3>牌运测试</h3>
        <p>测测今日牌运，AI 运势点评</p>
      </router-link>
      <router-link data-mnt-key="confession" to="/extras/confession" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">💌</div>
        <h3>告白墙</h3>
        <p>匿名说点什么</p>
      </router-link>
      <router-link data-mnt-key="rain" to="/extras/rain" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">🌧️</div>
        <h3>听雨</h3>
        <p>白噪音放松，AI 陪你安静片刻</p>
      </router-link>
      <router-link data-mnt-key="wuweiqiyue" to="/extras/crosshair" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">🎯</div>
        <h3>无畏契约准星生成器</h3>
        <p>DPI / 反应 / 瞄准测试，智能生成准星</p>
      </router-link>
      <router-link data-mnt-key="games" to="/games" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">🎮</div>
        <h3>小游戏合集</h3>
        <p>精选 H5 小游戏随心玩</p>
      </router-link>
      <router-link data-mnt-key="mahjong" to="/games/mahjong" class="page-card fx-card card-hover-lift" data-reveal>
        <div class="page-icon">🀄</div>
        <h3>麻将游戏</h3>
        <p>贵阳捉鸡·重庆·成都·广东·北方</p>
      </router-link>
    </section>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useMaintenance } from '@/composables/useMaintenance.js'
import { useScrollRevealGroup } from '@/composables/useScrollReveal.js'

const mnt = useMaintenance()
mnt.load()

const gridRef = ref(null)
// 双向滚动显现：卡片进视口渐入、出视口渐出
useScrollRevealGroup(gridRef, { selector: '.page-card', once: false })
</script>

<style scoped>
.extras-view {
  max-width: 800px;
  margin: 0 auto;
}

.hero {
  text-align: center;
  padding: 4rem 1rem 2rem;
}

.hero h1 {
  font-size: 2.5rem;
  margin-bottom: 1rem;
}

.hero p {
  font-size: 1.1rem;
  color: var(--text-dim);
  margin-bottom: 2rem;
}

.btn-home {
  display: inline-block;
  padding: 0.75rem 1.5rem;
  background: var(--accent);
  color: var(--accent-ink);
  text-decoration: none;
  border-radius: var(--radius);
  font-weight: 600;
}

.btn-home:hover {
  filter: brightness(1.1);
}

.pages-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 1rem;
  padding: 0 1rem 4rem;
}

.page-card {
  background: color-mix(in srgb, var(--surface) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border));
  border-radius: var(--radius);
  padding: 1.5rem;
  text-align: center;
  color: var(--text);
  text-decoration: none;
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
}

.page-card:hover {
  border-color: color-mix(in srgb, var(--accent) 45%, var(--border));
  box-shadow: 0 12px 30px -12px var(--accent-glow), var(--shadow);
  background: color-mix(in srgb, var(--surface) 74%, transparent);
}

/* 图标随卡片悬停轻微上浮 */
.page-icon {
  display: inline-block;
  font-size: 2rem;
  margin-bottom: 0.75rem;
  transition: transform var(--dur-slow) var(--ease-spring);
}

@media (hover: hover) {
  .page-card:hover .page-icon {
    transform: translateY(-3px) scale(1.08);
  }
}

.page-card h3 {
  font-size: 1.1rem;
  margin-bottom: 0.35rem;
}

.page-card p {
  font-size: 0.85rem;
  color: var(--text-dim);
}

@media (max-width: 768px) {
  .hero {
    padding-top: 1.5rem;
    padding-bottom: 1rem;
  }

  .hero h1 {
    font-size: 1.6rem;
    margin-bottom: 0.5rem;
  }

  .hero p {
    font-size: 0.85rem;
    margin-bottom: 1.2rem;
  }

  .btn-home {
    padding: 0.6rem 1.25rem;
    font-size: 0.9rem;
  }

  /* 与桌面同列数：3 列高密度小卡 */
  .pages-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    padding: 0 0.5rem 3rem;
  }

  .page-card {
    padding: 0.7rem 0.25rem 0.6rem;
    border-radius: 10px;
  }

  .page-icon {
    font-size: 1.7rem;
    margin-bottom: 0.45rem;
  }

  .page-card h3 {
    font-size: 0.7rem;
    line-height: 1.35;
    margin-bottom: 0.2rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .page-card p {
    font-size: 0.58rem;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
}
</style>

