<template>
  <footer class="footer">
    <p>© {{ year }} {{ studioName }} | Luto Studio · {{ tagline }}</p>
    <p v-if="icp">
      <a href="https://beian.miit.gov.cn/" rel="noreferrer" target="_blank">{{ icp }}</a>
    </p>
    <p v-if="beianText">
      <a class="beian-link" href="https://beian.mps.gov.cn/#/query/webSearch?code=52012102005239" rel="noreferrer" target="_blank">
        <img src="/images/beian.png" alt="备案图标" loading="lazy" />
        {{ beianText }}
      </a>
    </p>
  </footer>
</template>

<script setup>
import { computed } from 'vue'
import { useSiteStatus } from '@/composables/useSiteStatus.js'

const { config } = useSiteStatus()

const year = new Date().getFullYear()

const studioName = computed(() => config.value?.sub_title || '陆筒工作室')
const tagline = computed(() => config.value?.footer_tagline || '六圆点构筑的私人创作隔间')
const icp = computed(() => config.value?.icp || '')
const beianText = computed(() => config.value?.beian_text || '')
</script>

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
