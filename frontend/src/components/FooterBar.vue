<template>
  <footer class="footer">
    <p>© 2026 陆筒工作室 | Luto Studio · 六圆点构筑的私人创作隔间</p>
    <p>
      <a href="https://beian.miit.gov.cn/" rel="noreferrer" target="_blank">黔ICP备2025046386号-2</a>
    </p>
    <p>
      <a class="beian-link" href="https://beian.mps.gov.cn/#/query/webSearch?code=52012102005239" rel="noreferrer" target="_blank">
        <img src="/images/beian.png" alt="备案图标" loading="lazy" />
        贵公网安备52012102005239号
      </a>
    </p>
  </footer>
</template>

<style scoped>
.footer {
  text-align: center;
  padding: 2rem 1rem;
  color: var(--text-dim);
  font-size: 0.85rem;
  line-height: 1.8;
  border-top: 1px solid var(--border);
}

.footer a {
  color: var(--text-dim);
  text-decoration: none;
}

.footer a:hover {
  color: var(--accent);
}

.beian-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
}

.footer img {
  width: 16px;
  height: 16px;
  border: 0;
}
</style>
