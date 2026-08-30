<template>
  <div class="extras-view">
    <section class="hero">
      <h1>小小众小页面</h1>
      <p>更多有趣小页面正在迁移中，敬请期待</p>
      <router-link to="/" class="btn-home">返回首页</router-link>
    </section>

    <section class="pages-grid">
      <router-link to="/extras/fortune" class="page-card">
        <div class="page-icon">🀄</div>
        <h3>每日一筒</h3>
        <p>抽一张今日麻将签</p>
      </router-link>
      <router-link to="/extras/spicy-meter" class="page-card">
        <div class="page-icon">🌶️</div>
        <h3>牌运测试</h3>
        <p>测测你的今日牌运</p>
      </router-link>
      <router-link to="/extras/confession" class="page-card">
        <div class="page-icon">💌</div>
        <h3>告白墙</h3>
        <p>匿名说点什么</p>
      </router-link>
      <router-link to="/extras/moodboard" class="page-card">
        <div class="page-icon">📝</div>
        <h3>心情板</h3>
        <p>记录此刻心情</p>
      </router-link>
      <router-link to="/games" class="page-card">
        <div class="page-icon">🎮</div>
        <h3>经典小游戏合集</h3>
        <p>20 款 H5 小游戏随心玩</p>
      </router-link>
    </section>
  </div>
</template>

<script setup>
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
  color: #fff;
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
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.5rem;
  text-align: center;
  color: var(--text);
  text-decoration: none;
  transition: all 0.3s;
}

.page-card:hover {
  border-color: var(--accent);
  box-shadow: 0 0 24px var(--accent-glow);
  transform: translateY(-2px);
}

.page-icon {
  font-size: 2rem;
  margin-bottom: 0.75rem;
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
    padding-top: 2rem;
  }

  .hero h1 {
    font-size: 2rem;
  }
}
</style>
