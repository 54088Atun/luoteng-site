<template>
  <div class="extras-view">
    <section class="hero">
      <h1>小小众小页面</h1>
      <p>更多有趣小页面正在迁移中，敬请期待</p>
      <router-link to="/" class="btn-home">返回首页</router-link>
    </section>
  </div>
</template>

<script setup>
</script>

<style scoped>
.extras-view {
  padding: 4rem 1rem;
  max-width: 800px;
  margin: 0 auto;
  text-align: center;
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
</style>
