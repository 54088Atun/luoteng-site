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

// 备案信息法规要求展示，故本地兜底：后台配置未返回/留空时仍显示默认值
const DEFAULT_ICP = '黔ICP备2025046386号-2'
const DEFAULT_BEIAN_TEXT = '贵公网安备52012102005239号'
const DEFAULT_BEIAN_ICON = '/images/beian.png'

const { config } = useSiteStatus()

const year = new Date().getFullYear()

const studioName = computed(() => config.value?.sub_title || '陆筒工作室')
const tagline = computed(() => config.value?.footer_tagline || '六圆点构筑的私人创作隔间')
const icp = computed(() => config.value?.icp || DEFAULT_ICP)
const beianText = computed(() => config.value?.beian_text || DEFAULT_BEIAN_TEXT)
const beianIcon = ref(DEFAULT_BEIAN_ICON)

// 配置异步加载完成后同步图标路径；未配置或文件不存在时回退默认/隐藏
watch(
  () => config.value?.beian_icon,
  (val) => {
    if (val) beianIcon.value = val
  },
  { immediate: true }
)

function onIconError() {
  // 配置的图标加载失败时回退默认图标，仍失败则隐藏（不影响备案文字）
  if (beianIcon.value !== DEFAULT_BEIAN_ICON) {
    beianIcon.value = DEFAULT_BEIAN_ICON
  } else {
    beianIcon.value = ''
  }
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
