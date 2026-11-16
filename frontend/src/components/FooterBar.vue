<template>
  <footer class="footer" :class="{ 'footer--wide': isWideLayout }">
    <div class="footer__inner">
      <!-- 上排：品牌字标 + 一句定位 -->
      <div class="footer__brand">
        <span class="footer__name">{{ studioName }}</span>
        <span class="footer__sub">LUTO SHARE</span>
        <p class="footer__note">{{ tagline }}</p>
      </div>

      <!-- 底条：版权与备案（备案信息为法规要求展示，全部保留） -->
      <div class="footer__bar">
        <span class="footer__copy">© {{ year }} {{ studioName }}</span>
        <span class="footer__meta">
          <router-link to="/privacy">内容与隐私说明</router-link>
          <router-link to="/complaint">版权投诉</router-link>
          <a v-if="icp" href="https://beian.miit.gov.cn/" rel="noreferrer" target="_blank">{{ icp }}</a>
          <a
            v-if="beianText"
            class="beian-link"
            href="https://beian.mps.gov.cn/#/query/webSearch?code=52012102005239"
            rel="noreferrer"
            target="_blank"
          >
            <img v-if="beianIcon" :src="beianIcon" alt="备案图标" loading="lazy" decoding="async" @error="onIconError" />
            {{ beianText }}
          </a>
        </span>
      </div>
    </div>
  </footer>
</template>

<script setup lang="ts">
import { computed, ref, watch, type Ref } from 'vue'
import { useRoute } from 'vue-router'
import { useSiteStatus } from '@/composables/useSiteStatus'

// 备案信息法规要求展示，故本地兜底：后台配置未返回/留空时仍显示默认值
const DEFAULT_ICP = '黔ICP备2025046386号-2'
const DEFAULT_BEIAN_TEXT = '贵公网安备52012102005239号'
const DEFAULT_BEIAN_ICON = '/images/beian.png'

// useSiteStatus 尚未 TS 化（config 推断为 ref(null)）；此处按其实际消费字段收窄
interface SiteConfig {
  sub_title?: string
  footer_tagline?: string
  icp?: string
  beian_text?: string
  beian_icon?: string
}
const { config } = useSiteStatus() as { config: Ref<SiteConfig | null> }
const route = useRoute()

// 主页为编辑式全宽版式（1440 版心），页脚与之对齐；其余页面沿用原有内边距
const isWideLayout = computed(() => route.path === '/')

const year = new Date().getFullYear()

const studioName = computed(() => config.value?.sub_title || '陆筒分享')
const tagline = computed(() => config.value?.footer_tagline || 'AI 策展 × 独立创作，六圆点构筑的创作隔间')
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
  position: relative;
  border-top: 0;
  padding: clamp(48px, 6vw, 80px) 1rem clamp(28px, 3.5vw, 48px);
  color: var(--text-3);
  font-size: 0.8rem;
  line-height: 1.8;
}

/* 页脚的分界线不是一根灰线，而是整页极光在地面上的投影 */
.footer::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 1px;
  background: linear-gradient(
    90deg,
    transparent 0%,
    color-mix(in srgb, var(--accent) 55%, transparent) 32%,
    color-mix(in srgb, var(--accent2) 45%, transparent) 68%,
    transparent 100%
  );
  opacity: 0.65;
}

/* 主页：页脚与顶部栅格共用同一条左右基线 */
.footer--wide {
  padding-inline: clamp(20px, 5vw, 84px);
}

.footer__inner {
  max-width: 1440px;
  margin-inline: auto;
}

.footer__brand {
  display: grid;
  justify-items: start;
  gap: 3px;
}

.footer__name {
  font-size: 1.05rem;
  font-weight: 700;
  color: var(--text);
  line-height: 1.2;
  letter-spacing: 0.02em;
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

/* 品牌字标前的一颗冷光点：页脚唯一的高光 */
.footer__name::before {
  content: '';
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 0 12px color-mix(in srgb, var(--accent) 70%, transparent);
}

/* 与顶栏同款的等宽英文小字 */
.footer__sub {
  font-family: var(--font-mono);
  font-size: 0.62rem;
  letter-spacing: 0.14em;
  color: var(--text-3);
  line-height: 1.2;
}

.footer__note {
  margin-top: 14px;
  max-width: 28em;
  color: var(--text-3);
}

/* 底条：版权与备案两端对齐 */
.footer__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 20px;
  margin-top: clamp(36px, 4.5vw, 64px);
  padding-top: 18px;
  border-top: 1px solid color-mix(in srgb, var(--accent) 16%, var(--line));
  font-family: var(--font-mono);
  font-size: 0.72rem;
  color: var(--text-3);
}

.footer__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 18px;
}

.footer a {
  color: var(--text-3);
  text-decoration: none;
  transition: color var(--dur-fast) var(--ease-out);
}

.footer a:hover {
  color: var(--text);
}

.beian-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.footer img {
  width: 16px;
  height: 16px;
  border: 0;
}

/* 移动端根字号被全局降到 15px，0.62rem/0.72rem 会缩到 9.3px/10.8px，
   低于可读下限；此处按 rem 补偿回 12px 左右。
   底条含备案号（法规要求可读），必须保证字号 */
@media (max-width: 768px) {
  .footer__sub {
    font-size: 0.8rem;
  }

  .footer__bar {
    font-size: 0.8rem;
    line-height: 1.7;
  }

  .footer__note {
    font-size: 0.85rem;
  }
}
</style>
