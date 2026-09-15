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

const { getArtworks } = useArtworkApi()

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
