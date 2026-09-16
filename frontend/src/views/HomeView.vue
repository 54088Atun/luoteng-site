<template>
  <div class="home-page">
    <!-- 1) Hero：左品牌字标 + 右站点元信息（底对齐） -->
    <section id="hero" class="hero">
      <div class="wrap">
        <div class="hero__inner">
          <div class="hero__lead">
            <h1 class="lockup">
              <span class="lockup__display">陆筒</span>
              <span class="lockup__sub">工作室</span>
            </h1>
            <div class="hero__baseline" aria-hidden="true"></div>
            <p class="hero__lead-text">
              一处收纳设计、网页实验与零碎灵感的数字自留地。接纳半成品，缓慢创作，永久在建。
            </p>
            <div class="hero__cta">
              <router-link
                v-magnet="{ max: 9 }"
                to="/gallery"
                class="btn btn--primary"
                data-mnt-key="gallery-page"
              >浏览作品集</router-link>
              <router-link
                v-magnet="{ max: 9 }"
                to="/extras"
                class="btn btn--ghost"
                data-mnt-key="extras"
              >看看小页面</router-link>
            </div>
          </div>

          <aside class="hero__meta" aria-label="站点状态">
            <div class="hero__meta-rule" aria-hidden="true"></div>
            <div class="hero__meta-body">
              <span>永久在建 · v0.3</span>
              <span>最后更新 2026.09.15</span>
              <span>本地时间 {{ localTime }}</span>
            </div>
          </aside>
        </div>
      </div>
    </section>

    <!-- 2) 图版区：左宽幅轮播 + 右错位简介（简介随当前图片切换） -->
    <section id="plate" class="section">
      <div class="wrap">
        <div class="head">
          <h2 class="head__title">在建图版</h2>
          <span class="head__meta">{{ plateMeta }}</span>
        </div>

        <div class="plate__grid">
          <div class="plate__wide">
            <BannerCarousel @change="onBannerChange" />
          </div>
          <div class="plate__tall">
            <span class="tag">生长中</span>
            <!-- 离场元素脱离文档流，切换时不会因高度塌陷带动版面跳动 -->
            <div class="plate__copy">
              <Transition name="plate-copy">
                <p :key="plateDescKey" class="plate__desc">{{ plateDesc }}</p>
              </Transition>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- 3) 作品集目录：表格式目录行，数据来自接口 -->
    <section id="works" ref="worksRef" class="section">
      <div class="wrap">
        <div class="head">
          <h2 class="head__title">作品集</h2>
          <span class="head__meta">共 {{ works.length }} 件 · 按时间倒序</span>
        </div>

        <!-- 点击热度排行：作品集首端。口径为全站累计（浏览×1 赞×3 藏×4 评×2），
             数据来自 /api/artwork_hot.php。无热度数据或接口异常时整块隐藏，
             不影响下方作品目录。 -->
        <section v-if="hotWorks.length" class="hot" aria-labelledby="hot-title">
          <div class="hot__head">
            <h3 id="hot-title" class="hot__label">点击热度</h3>
            <span class="hot__note">浏览×1 · 赞×3 · 藏×4 · 评×2</span>
            <span class="hot__unit">累计 TOP {{ hotWorks.length }}</span>
          </div>

          <ol class="hot__list">
            <li v-for="item in hotWorks" :key="item.id" class="hot__item">
              <router-link class="hot__link" :to="'/artwork/' + item.id" data-mnt-key="artwork">
                <span class="hot__top">
                  <span class="hot__rank">{{ padNo(item.rank - 1) }}</span>
                  <span class="hot__score">
                    <span class="hot__score-num">{{ item.score }}</span>
                    <span class="hot__score-unit">热度</span>
                  </span>
                </span>

                <span class="hot__thumb">
                  <img v-if="item.image" :src="item.image" :alt="item.title" loading="lazy" />
                </span>

                <span class="hot__body">
                  <span class="hot__title">{{ item.title }}</span>
                  <span class="hot__bar" aria-hidden="true">
                    <span class="hot__bar-fill" :style="{ width: hotBarWidth(item.score) }"></span>
                  </span>
                  <span class="hot__meta">
                    <!-- 热度值在桌面端由顶部呈现，此处仅窄屏显示，避免重复 -->
                    <span class="hot__stat hot__stat--inline">热度 {{ item.score }}</span>
                    <span class="hot__stat">浏览 {{ item.views }}</span>
                    <span v-if="item.likes" class="hot__stat">赞 {{ item.likes }}</span>
                    <span v-if="item.favorites" class="hot__stat">藏 {{ item.favorites }}</span>
                    <span v-if="item.comments" class="hot__stat">评 {{ item.comments }}</span>
                  </span>
                </span>
              </router-link>
            </li>
          </ol>
        </section>

        <div class="works__cols" aria-hidden="true">
          <span>编号</span>
          <span>作品</span>
          <span>分类</span>
          <span>时间</span>
        </div>

        <!-- id="gallery" 供全局维护拦截判定「作品集区块整体关闭」时生效 -->
        <div id="gallery">
          <p v-if="worksLoading" class="section-loading">正在加载作品…</p>
          <p v-else-if="!works.length" class="section-empty">暂无作品，稍后再来看看</p>
          <ul v-else class="works">
            <li v-for="(work, i) in works" :key="work.id">
              <router-link
                class="work"
                :to="'/artwork/' + work.id"
                data-mnt-key="artwork"
              >
                <span class="work__thumb">
                  <img
                    v-if="firstImage(work)"
                    :src="firstImage(work)"
                    :alt="work.title"
                    loading="lazy"
                  />
                </span>
                <span class="work__main">
                  <span class="work__title">{{ work.title }}</span>
                  <span v-if="work.description" class="work__desc">{{ work.description }}</span>
                </span>
                <span class="work__meta">
                  <span class="work__no">{{ padNo(i) }}</span>
                  <span class="work__cat">{{ work.category }}</span>
                  <span class="work__date">{{ formatMonth(work.created_at) }}</span>
                </span>
                <span class="work__arrow" aria-hidden="true"><ArrowRight :size="16" /></span>
              </router-link>
            </li>
            <!-- 末尾入口：首页只列最近 6 件，由此进入完整作品集 -->
            <li>
              <router-link
                class="work work--more"
                to="/gallery"
                data-mnt-key="gallery-page"
              >
                <span class="work__thumb work__thumb--more" aria-hidden="true">
                  <Plus :size="18" />
                </span>
                <span class="work__main">
                  <span class="work__title">更多作品</span>
                  <span class="work__desc">浏览全部作品与实验记录</span>
                </span>
                <span class="work__arrow" aria-hidden="true"><ArrowRight :size="16" /></span>
              </router-link>
            </li>
          </ul>
        </div>
      </div>
    </section>

    <!-- 4) 小页面入口 -->
    <section id="mini-pages" ref="miniRef" class="section">
      <div class="wrap">
        <div class="head">
          <h2 class="head__title">小小众小页面</h2>
          <span class="head__meta">6 个入口</span>
        </div>

        <div class="mini-grid">
          <router-link
            v-for="(item, i) in miniPages"
            :key="item.to"
            class="mini"
            :to="item.to"
            :data-mnt-key="item.key"
          >
            <span class="mini__top">
              <span class="mini__no">{{ padNo(i) }}</span>
              <span class="mini__arrow" aria-hidden="true"><ArrowUpRight :size="16" /></span>
            </span>
            <h3 class="mini__name">{{ item.name }}</h3>
            <p class="mini__desc">{{ item.desc }}</p>
          </router-link>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { ArrowRight, ArrowUpRight, Plus } from 'lucide-vue-next'
import { useArtworkApi } from '@/api/artworks.js'
import { useScrollRevealGroup } from '@/composables/useScrollReveal.js'
import { useMaintenance } from '@/composables/useMaintenance.js'
import BannerCarousel from '@/components/BannerCarousel.vue'

const { getArtworks, getHotArtworks } = useArtworkApi()

/* ---------------- 维护管理联动（作品 / 小页面入口由全局点击拦截弹提示） ---------------- */
const mnt = useMaintenance()
mnt.load()

/* ---------------- 作品集目录：接口数据，首页只取前 6 件 ---------------- */
const WORKS_LIMIT = 6
const works = ref([])
const worksLoading = ref(true)

async function loadWorks() {
  worksLoading.value = true
  const res = await getArtworks()
  worksLoading.value = false
  if (res.ok && res.artworks) {
    works.value = res.artworks.slice(0, WORKS_LIMIT)
  }
}

function firstImage(work) {
  if (work.images && work.images.length > 0) {
    return work.images[0].image_url
  }
  return work.image_url || ''
}

/* ---------------- 点击热度排行：作品集首端 ----------------
   后端已按热度倒序返回并带 rank。接口异常或无热度数据时返回空数组，
   模板据此隐藏整块，不影响作品目录。 */
const HOT_LIMIT = 3
const hotWorks = ref([])

// 热度条基准取榜首热度，其余按比例；用于横向对比各作品的热度差异
const hotMax = computed(() =>
  hotWorks.value.reduce((max, item) => Math.max(max, Number(item.score) || 0), 0)
)

async function loadHotWorks() {
  const res = await getHotArtworks(HOT_LIMIT)
  const list = res?.list || res?.data?.list || []
  hotWorks.value = Array.isArray(list) ? list : []
}

// 热度条宽度：设 10% 下限，避免末位细到看不见而显得像没数据
function hotBarWidth(score) {
  if (!hotMax.value) return '0%'
  const pct = Math.round((Number(score) / hotMax.value) * 100)
  return `${Math.max(10, Math.min(100, pct))}%`
}

// 目录序号：01 … 06
function padNo(i) {
  return String(i + 1).padStart(2, '0')
}

// created_at 形如「2026-07-28 12:20:45」，目录里只显示到月份
function formatMonth(value) {
  const m = /^(\d{4})-(\d{2})/.exec(String(value || ''))
  return m ? `${m[1]}.${m[2]}` : ''
}

/* ---------------- hero 元信息：本地时间每秒刷新 ---------------- */
const localTime = ref(new Date().toLocaleTimeString('zh-CN', { hour12: false }))
let timeTimer = 0

function tickTime() {
  localTime.value = new Date().toLocaleTimeString('zh-CN', { hour12: false })
}

onMounted(() => {
  tickTime()
  timeTimer = window.setInterval(tickTime, 1000)
  loadWorks()
  loadHotWorks()
})

onBeforeUnmount(() => {
  if (timeTimer) window.clearInterval(timeTimer)
  timeTimer = 0
})

/* ---------------- 滚动显现：作品目录行 / 小页面入口 ---------------- */
const worksRef = ref(null)
const miniRef = ref(null)
useScrollRevealGroup(worksRef, { selector: '.work', once: false })
useScrollRevealGroup(miniRef, { selector: '.mini', once: false })

/* ---------------- 图版区：右侧简介跟随轮播当前图片 ----------------
   简介由后台「轮播 Banner 管理 → 详细简介」维护；未填写时回退到默认文案，
   保证右侧栏位始终有内容、版式不塌。 */
const PLATE_FALLBACK_DESC = '图版不按季更新，攒够一批才换。这里同时放着做完的与只做了一半的，留下的空白占位就是还没长齐的部分。'

const activeBanner = ref(null)
const bannerIndex = ref(0)
const bannerTotal = ref(0)

// 以文案本身作为过渡 key：文案相同则不播放动画，避免首屏异步加载时无谓闪烁
const plateDesc = computed(() => String(activeBanner.value?.description || '').trim() || PLATE_FALLBACK_DESC)
const plateDescKey = computed(() => plateDesc.value)

const plateMeta = computed(() => {
  if (!bannerTotal.value) return ''
  return `图版 ${padNo(bannerIndex.value)} / ${String(bannerTotal.value).padStart(2, '0')}`
})

function onBannerChange(payload) {
  activeBanner.value = payload?.banner || null
  bannerIndex.value = Number(payload?.index) || 0
  bannerTotal.value = Number(payload?.total) || 0
}

/* ---------------- 小页面入口配置（跳转与文案，维护 key 与后台分组一致） ---------------- */
const miniPages = [
  { name: '每日一筒', desc: '抽一张今日麻将签', to: '/extras/fortune', key: 'fortune' },
  { name: '牌运测试', desc: '测测你的今日牌运', to: '/extras/luck-meter', key: 'spicy-meter' },
  { name: '告白墙', desc: '匿名说点什么', to: '/extras/confession', key: 'confession' },
  { name: '小游戏合集', desc: '精选 H5 小游戏随心玩', to: '/games', key: 'games' },
  { name: '联系我们', desc: '有问题就发邮件', to: '/contact', key: 'contact' },
  { name: '更多小页面', desc: '发掘更多有趣工具', to: '/extras', key: 'extras' }
]
</script>

<style scoped>
/* ============================================================
   主页私有版式（编辑式排版）
   12 列不对称栅格 + 1px 细结构线 + 表格式目录行
   颜色 / 圆角 / 动效全部走全局语义 token，不写死色值
   ============================================================ */

.home-page {
  /* 本页版式尺度（全局 token 未覆盖的排版度量） */
  --page-max: 1440px;
  --gutter: clamp(20px, 5vw, 84px);
  --grid-gap: clamp(16px, 1.4vw, 28px);
  --space-section: clamp(88px, 12vw, 188px);
  --display: clamp(56px, 8.6vw, 128px);
  --h2: clamp(24px, 2.6vw, 34px);
  --body-l: clamp(16px, 1.15vw, 19px);
  --mono: 12px;

  /* 结构线颜色：用 color-mix 从文字色派生，明暗主题自动反向，不写死色值。
     三档层级从严到淡：区块表头线(--line-strong) > 页边竖线(7%) > 分栏线(4%)。
     分栏线取 4% 而非更淡：叠在 #faf7f1 上约产生 9/255 的明度差，
     低于 3.5% 时在低端屏上会直接看不见。 */
  --rule-edge: color-mix(in srgb, var(--text) 7%, transparent);
  --rule-col: color-mix(in srgb, var(--text) 4%, transparent);
}

/* 基础重置用 :where() 包裹：:where() 不贡献特异性，重置权重降到与单类选择器同级，
   靠源顺序让下方各区块自己的 margin 生效。否则 .home-page p（0,1,1）会盖过
   .plate__desc / .hero__lead-text / .mini__desc 等（0,1,0），把它们的间距清零。 */
.home-page :where(h1, h2, h3, h4, p, ul, li, figure, figcaption) {
  margin: 0;
  padding: 0;
}

.home-page ul {
  list-style: none;
}

.home-page img {
  display: block;
  max-width: 100%;
}

.wrap {
  position: relative;
  z-index: 1;
  max-width: var(--page-max);
  margin-inline: auto;
  padding-inline: var(--gutter);
}

/* ---------- 1) Hero ---------- */
.hero {
  /* 不用不透明底色：否则会遮住 body 上的纸纹层，首屏成为唯一没有颗粒感的一块 */
  background-color: transparent;
  background-image: radial-gradient(
    120% 80% at 12% 0%,
    color-mix(in srgb, var(--accent) 5%, transparent),
    transparent 62%
  );
  padding-block-end: clamp(40px, 5vw, 72px);
}

.hero__inner {
  display: grid;
  grid-template-columns: repeat(12, minmax(0, 1fr));
  gap: var(--grid-gap);
  align-content: end;
  /* 站点有全局顶栏，用 70svh 避免顶出首屏；70vh 作旧浏览器回退 */
  min-height: 70vh;
  min-height: 70svh;
  padding-top: clamp(28px, 3.6vw, 52px);
}

.hero__lead {
  grid-column: 1 / 9;
}

.lockup {
  display: block;
}

.lockup__display {
  display: block;
  font-size: var(--display);
  font-weight: 700;
  line-height: .96;
  letter-spacing: -.02em;
  color: var(--text);
  word-break: keep-all;
}

.lockup__sub {
  display: block;
  font-size: clamp(20px, 2vw, 28px);
  font-weight: 700;
  letter-spacing: .18em;
  color: var(--text-3);
  margin-top: 6px;
  padding-left: 4px;
  word-break: keep-all;
}

.hero__baseline {
  border-top: 1px solid var(--line);
  margin-top: clamp(14px, 1.6vw, 22px);
}

.hero__lead-text {
  font-size: var(--body-l);
  line-height: 1.75;
  color: var(--text-dim);
  max-width: 32em;
  margin-top: clamp(20px, 2.4vw, 32px);
}

.hero__cta {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: clamp(28px, 3.2vw, 44px);
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 48px;
  padding: 0 26px;
  border: 1px solid transparent;
  border-radius: 4px;
  font-size: 15px;
  font-weight: 700;
  white-space: nowrap;
  transition:
    background-color var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out);
}

.btn--primary {
  background-color: var(--text);
  color: var(--bg);
}

.btn--ghost {
  background-color: transparent;
  border-color: var(--line);
  color: var(--text);
}

.btn:active {
  transform: translateY(1px);
}

.btn:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.hero__meta {
  grid-column: 10 / 13;
  align-self: end;
  text-align: right;
}

.hero__meta-rule {
  border-top: 1px solid var(--line);
}

.hero__meta-body {
  display: grid;
  gap: 2px;
  margin-top: 12px;
  font-family: var(--font-mono);
  font-size: var(--mono);
  line-height: 1.9;
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
}

/* ---------- 通用区块头（标题与元信息同一行） ---------- */
.section {
  padding-block: var(--space-section);
  /* 满宽细横线：把 188px 的留白重新定义为「版面的空」，
     而非一块什么都没有的同色区域（.section 满宽，故线条自然出血到视口边缘） */
  border-top: 1px solid var(--line);
}

/* ---------- 印刷品结构层：页边竖线 + 12 列分栏线 ----------
   衬在正文之下，把不可见的栅格画出来。
   对齐方式：整体宽度复制 .wrap（max-width + padding-inline），
   再用 background-origin/clip: content-box 让线条精确落在 .wrap 的内容盒上。 */
.hero,
.section {
  position: relative;
}

.hero::before,
.section::before {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  left: 50%;
  z-index: 0;
  width: 100%;
  max-width: var(--page-max);
  transform: translateX(-50%);
  padding-inline: var(--gutter);
  box-sizing: border-box;
  pointer-events: none;
  background-image:
    /* 左页边竖线 */
    linear-gradient(to right, var(--rule-edge) 0 1px, transparent 1px),
    /* 右页边竖线 */
    linear-gradient(to left, var(--rule-edge) 0 1px, transparent 1px),
    /* 内部 12 列分栏线：步长 = 列宽 + 列间距 = (容器宽 + gap) / 12 */
    linear-gradient(to right, var(--rule-col) 0 1px, transparent 1px);
  background-size:
    100% 100%,
    100% 100%,
    calc((100% + var(--grid-gap)) / 12) 100%;
  background-repeat: no-repeat, no-repeat, repeat-x;
  background-origin: content-box;
  background-clip: content-box;
}

.head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px 16px;
  padding-bottom: 14px;
  border-bottom: 1px solid var(--line-strong);
  margin-bottom: clamp(28px, 3vw, 48px);
}

.head__title {
  font-size: var(--h2);
  font-weight: 700;
  color: var(--text);
  line-height: 1.25;
  word-break: keep-all;
  text-wrap: balance;
}

.head__meta {
  font-family: var(--font-mono);
  font-size: var(--mono);
  color: var(--text-3);
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

/* ---------- 2) 图版区 ---------- */
.plate__grid {
  display: grid;
  grid-template-columns: repeat(12, minmax(0, 1fr));
  gap: var(--grid-gap);
  align-items: start;
}

.plate__wide {
  grid-column: 1 / 8;
}

.plate__tall {
  grid-column: 9 / 13;
  margin-top: clamp(40px, 6vw, 96px);
}

/* 真实轮播组件：去掉自带的居中留白与阴影，服从本页栅格与细线体系 */
.plate__wide :deep(.banner-carousel) {
  margin: 0;
  max-width: none;
  border-radius: 2px;
  box-shadow: none;
}

.tag {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  height: 24px;
  padding: 0 10px;
  background-color: color-mix(in srgb, var(--accent) 12%, var(--surface));
  color: var(--accent);
  border: 1px dashed var(--line-strong);
  border-radius: 4px;
  font-size: 12px;
  line-height: 1;
  white-space: nowrap;
}

.plate__copy {
  position: relative;
  margin-top: 14px;
}

.plate__desc {
  font-size: 15px;
  line-height: 1.8;
  color: var(--text-dim);
}

/* 简介随轮播图片切换：离场元素绝对定位脱离文档流，
   避免切换瞬间高度塌陷带动整段版面跳动 */
.plate-copy-enter-active,
.plate-copy-leave-active {
  transition:
    opacity var(--dur-base) var(--ease-soft),
    transform var(--dur-base) var(--ease-soft);
}

.plate-copy-leave-active {
  position: absolute;
  inset: 0;
}

.plate-copy-enter-from {
  opacity: 0;
  transform: translateY(6px);
}

.plate-copy-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

/* ---------- 作品集首端：点击热度排行 ----------
   三列并置，列间用 1px 分栏线（--rule-col）分隔，沿用整页结构线体系。
   每列内含一条横向热度条做长度对比，让「谁更热」一眼可比，
   而不仅是靠数字大小判断。 */
.hot {
  /* 列内左右留白。用变量是因为它同时决定列表的负外边距，
     两者必须严格相等，内容才能精确回到版心边界上。 */
  --hot-pad: clamp(14px, 1.6vw, 22px);
  margin-bottom: clamp(24px, 2.6vw, 36px);
  padding-bottom: clamp(20px, 2.2vw, 28px);
  border-bottom: 1px solid var(--line);
  /* 数据异步到达后淡入，避免整块硬插入 */
  animation: hotIn var(--dur-slow) var(--ease-soft) both;
}

@keyframes hotIn {
  from { opacity: 0; transform: translateY(8px); }
  to   { opacity: 1; transform: none; }
}

/* 尊重系统「减少动态效果」偏好 */
@media (prefers-reduced-motion: reduce) {
  .hot { animation: none; }
}

.hot__head {
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: baseline;
  gap: 4px 16px;
  padding-bottom: 12px;
}

.hot__label {
  font-size: 15px;
  font-weight: 700;
  letter-spacing: .04em;
  color: var(--text);
}

/* 口径说明：让读者知道「热度」怎么算出来的，避免数字来路不明 */
.hot__note {
  justify-self: start;
  font-family: var(--font-mono);
  font-size: var(--mono);
  letter-spacing: .04em;
  color: var(--text-3);
}

.hot__unit {
  justify-self: end;
  font-family: var(--font-mono);
  font-size: var(--mono);
  letter-spacing: .06em;
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
}

.hot__list {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  /* 负外边距把列表扩到版心两侧，再由各列等量的内边距把内容推回版心：
     这样三列的内容宽度完全相等，16:10 的缩略图高度也一致，热度条才能对齐。
     若改用「首末列 padding 归零」的写法，首末列内容各宽 22px，
     缩略图高度随之相差约 14px，三列的热度条就会错开（实测过）。 */
  margin-inline: calc(var(--hot-pad) * -1);
  margin-block: 0;
  list-style: none;
  padding: 0;
}

/* 列间竖线：只在列与列之间画，首列左侧不画 */
.hot__item + .hot__item {
  border-left: 1px solid var(--rule-col);
}

.hot__link {
  display: block;
  height: 100%;
  padding: 8px var(--hot-pad);
  border-radius: 2px;
  transition: background-color var(--dur-base) var(--ease-out);
}

.hot__link:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: -2px;
}

.hot__top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
}

.hot__rank {
  font-family: var(--font-mono);
  font-size: clamp(20px, 2vw, 28px);
  line-height: 1;
  font-weight: 700;
  letter-spacing: -.02em;
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
}

/* 榜首用全站唯一强调色做重音，其余保持灰阶，避免整块花掉 */
.hot__item:first-child .hot__rank { color: var(--accent); }

.hot__score {
  display: inline-flex;
  align-items: baseline;
  gap: 4px;
  font-family: var(--font-mono);
  font-variant-numeric: tabular-nums;
}

.hot__score-num {
  font-size: 16px;
  font-weight: 700;
  color: var(--text);
}

.hot__score-unit {
  font-size: var(--mono);
  color: var(--text-3);
}

.hot__thumb {
  display: block;
  aspect-ratio: 16 / 10;
  overflow: hidden;
  background-color: var(--surface-hover);
  border-radius: 2px;
}

.hot__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform var(--dur-slow) var(--ease-soft);
}

.hot__body {
  display: block;
  margin-top: 12px;
}

/* 固定两行高度：标题长短不一时，三列的热度条仍处于同一水平线 */
.hot__title {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  min-height: 2.8em;
  font-size: 16px;
  font-weight: 700;
  line-height: 1.4;
  color: var(--text);
}

.hot__bar {
  display: block;
  height: 2px;
  margin-top: 12px;
  background-color: var(--line);
  overflow: hidden;
}

.hot__bar-fill {
  display: block;
  height: 100%;
  background-color: var(--accent);
  transition: width var(--dur-slow) var(--ease-soft);
}

.hot__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  margin-top: 10px;
  font-family: var(--font-mono);
  font-size: var(--mono);
  letter-spacing: .02em;
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
}

/* 热度值在桌面端已由顶部呈现，这里仅窄屏补位，避免重复 */
.hot__stat--inline { display: none; }

@media (hover: hover) {
  .hot__link:hover { background-color: var(--surface-hover); }
  .hot__link:hover .hot__thumb img { transform: scale(1.04); }
}

/* 窄屏转纵向紧凑行：此时三列会把缩略图压得极小且标题必然换行，
   纵向行式能同时保住可读性与纵向高度。 */
@media (max-width: 900px) {
  .hot__list {
    grid-template-columns: minmax(0, 1fr);
    /* 单列时不需要负外边距：栏宽本就等于版心宽，
       保留负值会让排行行的左沿溢出版心 */
    margin-inline: 0;
  }

  .hot__item + .hot__item {
    border-left: none;
    border-top: 1px solid var(--line);
  }

  /* 排名 / 缩略图 / 正文 同一行 */
  .hot__link {
    display: grid;
    grid-template-columns: 28px 56px minmax(0, 1fr);
    gap: 12px;
    align-items: center;
    height: auto;
    padding: 12px 0;
  }

  /* 让排名与热度值直接参与父网格布局，省掉一层盒子 */
  .hot__top { display: contents; }

  .hot__rank { font-size: 18px; }

  /* 顶部横向空间有限，热度值改由下方明细行呈现，避免挤压标题 */
  .hot__score { display: none; }

  .hot__thumb {
    width: 56px;
    aspect-ratio: 1;
  }

  .hot__body { margin-top: 0; }

  /* 窄屏标题限一行，保证每行等高 */
  .hot__title {
    min-height: 0;
    font-size: 15px;
    -webkit-line-clamp: 1;
  }

  .hot__bar { margin-top: 8px; }

  .hot__meta {
    margin-top: 6px;
    gap: 4px 10px;
  }

  .hot__stat--inline { display: inline; }

  .hot__head {
    grid-template-columns: auto 1fr;
  }

  /* 口径说明在窄屏整行落到第二行，不挤压标题与计数 */
  .hot__note {
    grid-column: 1 / -1;
    order: 3;
  }
}

/* ---------- 3) 作品集目录 ---------- */
.works__cols {
  display: grid;
  grid-template-columns: 88px 112px minmax(0, 1fr) 132px 120px 32px;
  gap: 24px;
  align-items: center;
  margin-inline: -16px;
  padding-inline: 16px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--line);
  font-family: var(--font-mono);
  font-size: var(--mono);
  letter-spacing: .06em;
  color: var(--text-3);
}

.works__cols > span:nth-child(1) { grid-column: 1; }
.works__cols > span:nth-child(2) { grid-column: 2 / 4; }
.works__cols > span:nth-child(3) { grid-column: 4; }
.works__cols > span:nth-child(4) { grid-column: 5; }

.works li {
  border-bottom: 1px solid var(--line);
}

.work {
  display: grid;
  grid-template-columns: 88px 112px minmax(0, 1fr) 132px 120px 32px;
  gap: 24px;
  align-items: center;
  min-height: 104px;
  padding-block: 14px;
  margin-inline: -16px;
  padding-inline: 16px;
  border-radius: 2px;
  /* 除设计稿的底色过渡外，补上滚动显现所需的位移/透明度过渡 */
  transition:
    background-color var(--dur-base) var(--ease-out),
    opacity var(--dur-slow) var(--ease-soft),
    transform var(--dur-slow) var(--ease-soft);
}

.work:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: -2px;
}

.work__meta {
  display: contents;
}

.work__no {
  order: 1;
  grid-column: 1;
  font-family: var(--font-mono);
  font-size: 13px;
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
}

.work__thumb {
  order: 2;
  grid-column: 2;
  display: block;
  width: 112px;
  height: 84px;
  overflow: hidden;
  background-color: var(--surface-hover);
  border-radius: 2px;
}

.work__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform var(--dur-slow) var(--ease-soft);
}

.work__main {
  order: 3;
  grid-column: 3;
  display: block;
  min-width: 0;
}

.work__title {
  display: block;
  font-size: 19px;
  font-weight: 700;
  color: var(--text);
  line-height: 1.4;
  word-break: keep-all;
  /* 长标题兜底：仅在单行放不下时才允许断行，避免与右侧分类列重叠 */
  overflow-wrap: anywhere;
}

.work__desc {
  display: block;
  margin-top: 8px;
  font-size: 13px;
  color: var(--text-3);
  line-height: 1.6;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.work__cat {
  order: 4;
  grid-column: 4;
  font-size: 13px;
  color: var(--text-dim);
}

.work__date {
  order: 5;
  grid-column: 5;
  font-family: var(--font-mono);
  font-size: 13px;
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
}

.work__arrow {
  order: 6;
  grid-column: 6;
  justify-self: end;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 16px;
  height: 16px;
  color: color-mix(in srgb, var(--text-3) 62%, transparent);
  transition:
    transform var(--dur-base) var(--ease-out),
    color var(--dur-base) var(--ease-out);
}

.work__arrow svg {
  width: 16px;
  height: 16px;
  display: block;
}

/* 「更多作品」末行：复用作品行的同一套栅格，
   使缩略图位、标题左沿、右侧箭头与上方各行保持同一条对齐轴。
   缩略图位换成虚线占位框，作为「此处还有更多」的视觉提示。 */
.work__thumb--more {
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: transparent;
  border: 1px dashed var(--line-strong);
  color: var(--text-3);
  transition:
    border-color var(--dur-base) var(--ease-out),
    color var(--dur-base) var(--ease-out);
}

.work__thumb--more svg {
  display: block;
}

.work--more .work__title {
  color: var(--text);
}

/* 加载 / 空数据：保持目录行的表格语气 */
.section-loading,
.section-empty {
  padding-block: 28px;
  border-bottom: 1px solid var(--line);
  font-family: var(--font-mono);
  font-size: var(--mono);
  color: var(--text-3);
}

/* ---------- 4) 小页面入口 ---------- */
.mini-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  column-gap: clamp(24px, 4vw, 56px);
  row-gap: 0;
}

.mini {
  display: block;
  padding-block: clamp(24px, 2.6vw, 36px);
  border-bottom: 1px solid var(--line);
}

.mini:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: -2px;
}

.mini__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.mini__no {
  font-family: var(--font-mono);
  font-size: var(--mono);
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
  transition: color var(--dur-base) var(--ease-out);
}

.mini__arrow {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 16px;
  height: 16px;
  color: color-mix(in srgb, var(--text-3) 62%, transparent);
  transition:
    transform var(--dur-base) var(--ease-out),
    color var(--dur-base) var(--ease-out);
}

.mini__arrow svg {
  width: 16px;
  height: 16px;
  display: block;
}

.mini__name {
  width: fit-content;
  max-width: 100%;
  margin-top: 18px;
  font-size: 20px;
  font-weight: 700;
  color: var(--text);
  line-height: 1.35;
  word-break: keep-all;
  background-image: linear-gradient(var(--text), var(--text));
  background-repeat: no-repeat;
  background-position: 0 100%;
  background-size: 0% 1px;
  transition: background-size var(--dur-base) var(--ease-out);
}

.mini__desc {
  margin-top: 8px;
  font-size: 13px;
  color: var(--text-3);
  line-height: 1.6;
}

/* ---------- 交互态（仅指针设备） ---------- */
@media (hover: hover) {
  .btn--primary:hover {
    background-color: var(--accent);
    color: var(--accent-ink);
  }
  .btn--ghost:hover {
    border-color: var(--text);
  }
  .work:hover {
    background-color: var(--surface-hover);
  }
  .work:hover .work__thumb img {
    transform: scale(1.03);
  }
  .work:hover .work__arrow {
    color: var(--accent);
    transform: translateX(4px);
  }
  .work--more:hover .work__thumb--more {
    border-color: var(--accent);
    color: var(--accent);
  }
  .mini:hover .mini__name {
    background-size: 100% 1px;
  }
  .mini:hover .mini__arrow {
    color: var(--accent);
    transform: translate(3px, -3px);
  }
  .mini:hover .mini__no {
    color: var(--accent);
  }
}

/* ---------- 中窄屏：目录行压缩列间距 ---------- */
@media (max-width: 1080px) and (min-width: 901px) {
  .work,
  .works__cols {
    gap: 16px;
  }
}

/* ---------- ≤900px ---------- */
@media (max-width: 900px) {
  /* 窄屏只保留两条页边竖线：12 列分栏线在 390px 下间距仅约 30px，
     会密成一层网点布纹而不是结构，反而干扰阅读 */
  .hero::before,
  .section::before {
    background-image:
      linear-gradient(to right, var(--rule-edge) 0 1px, transparent 1px),
      linear-gradient(to left, var(--rule-edge) 0 1px, transparent 1px);
    background-size: 100% 100%, 100% 100%;
    background-repeat: no-repeat, no-repeat;
  }

  /* 手机端收紧区块节奏：88px 的桌面级留白在 844px 高的屏幕上过于松散 */
  .home-page {
    --space-section: clamp(64px, 12vw, 88px);
  }

  .hero__inner {
    grid-template-columns: minmax(0, 1fr);
  }
  .hero__lead,
  .hero__meta {
    grid-column: 1 / -1;
  }
  .hero__meta {
    text-align: left;
    margin-top: clamp(32px, 5vw, 56px);
  }
  .hero__meta-body {
    justify-items: start;
  }

  .plate__grid {
    grid-template-columns: minmax(0, 1fr);
    gap: clamp(36px, 6vw, 56px) 0;
  }
  .plate__wide,
  .plate__tall {
    grid-column: 1 / -1;
  }
  .plate__tall {
    margin-top: 0;
  }

  .works__cols {
    display: none;
  }
  .work {
    grid-template-columns: 72px minmax(0, 1fr) auto;
    grid-template-rows: auto auto;
    gap: 8px 14px;
    align-items: start;
    min-height: 0;
    padding-block: 18px;
    margin-inline: -12px;
    padding-inline: 12px;
  }
  .work__thumb {
    grid-column: 1;
    grid-row: 1 / 3;
    width: 72px;
    height: 54px;
  }
  .work__main {
    grid-column: 2;
    grid-row: 1;
  }
  /* 窄屏文字列更窄：允许正常断行，保证 375px 不横向溢出、不压到箭头 */
  .work__title {
    word-break: normal;
    overflow-wrap: break-word;
  }
  .work__arrow {
    grid-column: 3;
    grid-row: 1;
    justify-self: end;
  }
  .work__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 14px;
    grid-column: 2 / 4;
    grid-row: 2;
    font-family: var(--font-mono);
    font-size: var(--mono);
    color: var(--text-3);
    font-variant-numeric: tabular-nums;
  }
  .work__meta .work__no,
  .work__meta .work__cat,
  .work__meta .work__date {
    font-family: inherit;
    font-size: inherit;
    color: inherit;
  }

  .mini-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

/* ---------- ≤768px：品牌字号下调，保证 375px 不横向溢出 ---------- */
@media (max-width: 768px) {
  .lockup__display {
    font-size: clamp(44px, 13vw, 64px);
  }
  .lockup__sub {
    font-size: clamp(16px, 4.6vw, 22px);
    letter-spacing: .14em;
  }
  .hero__lead-text {
    max-width: 100%;
  }
}

/* ---------- ≤560px ---------- */
@media (max-width: 560px) {
  .work {
    grid-template-columns: 56px minmax(0, 1fr) auto;
  }
  .work__thumb {
    width: 56px;
    height: 42px;
  }
  .work__title {
    font-size: 16px;
  }
  .work__desc {
    display: none;
  }
  /* 手机竖屏维持 2 列：6 个入口若单列堆叠会高达约 1100px，
     而 2 列时每格约 163px，仍容纳得下 4–5 字标题与一行描述 */
  .mini-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 20px;
  }
  .mini {
    padding-block: 20px;
  }
  .mini__name {
    margin-top: 14px;
  }
}

/* ---------- 动效归零 ---------- */
@media (prefers-reduced-motion: reduce) {
  .btn,
  .work,
  .work__thumb img,
  .work__arrow,
  .mini__name,
  .mini__no,
  .mini__arrow,
  .plate-copy-enter-active,
  .plate-copy-leave-active {
    transition-duration: .01ms;
  }
  .btn:active {
    transform: none;
  }
  .work:hover .work__thumb img,
  .work:hover .work__arrow,
  .mini:hover .mini__arrow {
    transform: none;
  }
}
</style>
