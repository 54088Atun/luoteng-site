<template>
  <footer class="footer">
    <p>© {{ year }} {{ studioName }} | Luto Studio · {{ tagline }}</p>
    <p v-if="icp">
      <a href="https://beian.miit.gov.cn/" rel="noreferrer" target="_blank">{{ icp }}</a>
    </p>
    <p v-if="beianText">
      <a class="beian-link" href="https://beian.mps.gov.cn/#/query/webSearch?code=52012102005239" rel="noreferrer" target="_blank">
        <img v-if="beianIcon" :src="beianIcon" alt="备案图标" loading="lazy" @error="onIconError" />
        {{ beianText }}
      </a>
    </p>
  </footer>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useSiteStatus } from '@/composables/useSiteStatus.js'

const { config } = useSiteStatus()

const year = new Date().getFullYear()

const studioName = computed(() => config.value?.sub_title || '陆筒工作室')
const tagline = computed(() => config.value?.footer_tagline || '六圆点构筑的私人创作隔间')
const icp = computed(() => config.value?.icp || '')
const beianText = computed(() => config.value?.beian_text || '')
const beianIcon = ref('/images/beian.png')

// 配置异步加载完成后同步图标路径；图标文件不存在时隐藏，不影响备案文字展示
watch(
  () => config.value?.beian_icon,
  (val) => {
    if (val) beianIcon.value = val
  },
  { immediate: true }
)

function onIconError() {
  beianIcon.value = ''
}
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
