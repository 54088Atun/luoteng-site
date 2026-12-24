<template>
  <div class="home-page">
    <!-- 1) Hero：价值主张 + 双库搜索 + 许可入口 + 右侧素材卡堆叠 -->
    <section id="hero" class="hero home-hero">
      <!-- 首屏实拍底：极光夜空实拍，缓慢漂移；上面压一层底色渐变保证左栏文字可读 -->
      <div class="hero__bg" aria-hidden="true">
        <img
          class="hero__photo"
          src="/images/hero-aurora.jpg"
          alt=""
          fetchpriority="high"
          decoding="async"
        />
        <AuroraCanvas class="hero__aurora" />
        <span class="hero__veil"></span>
      </div>
      <!-- 首屏背后的一枚极光弧：唯一的大面积光源，锁住视线 -->
      <div class="hero__halo" aria-hidden="true"></div>
      <div class="wrap">
        <div class="hero__inner home-hero__inner">
          <div class="home-hero__grid">
            <div class="hero__lead home-hero__lead">
              <p class="hero__kicker">
                <i aria-hidden="true"></i>
                开放许可素材库 · LUTO SHARE
              </p>
              <h1 class="home-hero__title">
                <span class="home-hero__title-line">查这张图</span>
                <span class="home-hero__title-line">能不能<span class="aurora-text">商用</span></span>
              </h1>
              <p class="hero__lead-text home-hero__lead-text">
                这张图能不能商用？每张图都标好了许可类型、商用范围与署名要求，点开就能看到引用格式并一键复制；拿不准的，直接问「小筒」。
              </p>

              <!-- 双库搜索整体上提至 Hero：素材 / 知识同框，输入即出候选 -->
              <div id="search" class="home-hero__search">
                <GlobalSearchBox />
              </div>

              <p class="home-hero__trust">
                <span class="home-hero__trust-item"><strong>{{ trustAssetCount }}</strong> 件素材</span>
                <span class="home-hero__trust-sep" aria-hidden="true">·</span>
                <span class="home-hero__trust-item"><strong>{{ trustKbCount }}</strong> 条知识</span>
                <span class="home-hero__trust-sep" aria-hidden="true">·</span>
                <span class="home-hero__trust-item">每日更新</span>
              </p>

              <div class="home-hero__licenses">
                <router-link class="license-chip license-chip--free" to="/assets?license=cc0">
                  <i class="license-chip__dot" aria-hidden="true"></i>CC0 免署名
                </router-link>
                <router-link class="license-chip license-chip--attribution" to="/assets?license=by">
                  <i class="license-chip__dot" aria-hidden="true"></i>CC BY 需署名
                </router-link>
              </div>
            </div>

            <!-- PC 右侧：3 张素材卡错落堆叠；窄屏隐藏，由下方今日推荐条承担素材露出 -->
            <div class="home-hero__cards" aria-hidden="false">
              <div
                v-for="(card, i) in heroCards"
                :key="card.id"
                class="home-hero__card-slot"
                :class="`home-hero__card-slot--${(i % 3) + 1}`"
              >
                <AssetCard
                  :id="card.id"
                  :title="card.title"
                  :thumb="cardThumb(card)"
                  :licenses="mapLicenseTypes(card)"
                  :source="card.source_name || ''"
                  :date="formatMonth(card.created_at)"
                />
              </div>
              <template v-if="heroCardsLoading">
                <div class="home-hero__card-slot home-hero__card-slot--1" aria-hidden="true">
                  <div class="home-hero__card-skeleton"></div>
                </div>
                <div class="home-hero__card-slot home-hero__card-slot--2" aria-hidden="true">
                  <div class="home-hero__card-skeleton"></div>
                </div>
                <div class="home-hero__card-slot home-hero__card-slot--3" aria-hidden="true">
                  <div class="home-hero__card-skeleton"></div>
                </div>
              </template>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- 2) 今日推荐：卡片条上提至首屏底部，露出第一行；数据按本地自然日确定性轮换 -->
    <section id="daily" class="section home-daily">
      <div class="wrap">
        <div class="home-daily__panel">
          <div class="head home-daily__head">
            <h2 class="head__title">今日可商用推荐</h2>
            <div class="home-daily__head-right">
              <span class="head__meta">每日 6 件 · 本地自然日轮换</span>
              <router-link class="home-daily__more" to="/assets">查看更多 <ArrowRight :size="15" /></router-link>
            </div>
          </div>

          <p v-if="dailyLoading" class="section-loading">正在挑选今日推荐…</p>
          <p v-else-if="dailyError" class="section-empty" role="alert">{{ dailyError }}</p>
          <p v-else-if="!dailyAssets.length" class="section-empty">暂无可商用推荐，稍后再来看看</p>
          <ul v-else class="daily-strip">
            <li v-for="item in dailyAssets" :key="item.id" class="daily-strip__item">
              <AssetCard
                :id="item.id"
                :title="item.title"
                :thumb="cardThumb(item)"
                :licenses="mapLicenseTypes(item)"
                :source="item.source_name || ''"
                :date="formatMonth(item.created_at)"
              />
            </li>
          </ul>
        </div>
      </div>
    </section>

    <!-- 3) 图版区：左宽幅轮播 + 右错位简介（简介随当前图片切换） -->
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

    <!-- 4) 素材库：保留最近入库目录行，数据来自接口 -->
    <section id="works" ref="worksRef" class="section">
      <div class="section__ambient section__ambient--right" aria-hidden="true"></div>
      <div class="wrap">
        <div class="head">
          <h2 class="head__title">素材库</h2>
          <span class="head__meta">共 {{ assetTotal }} 件 · 按入库时间倒序</span>
        </div>

        <div class="works__cols" aria-hidden="true">
          <span>编号</span>
          <span>素材</span>
          <span>来源</span>
          <span>时间</span>
        </div>

        <div id="gallery">
          <p v-if="assetsLoading" class="section-loading">正在加载素材…</p>
          <p v-else-if="assetsError" class="section-empty" role="alert">{{ assetsError }}</p>
          <p v-else-if="!assets.length" class="section-empty">暂无素材，稍后再来看看</p>
          <ul v-else class="works">
            <li v-for="(item, i) in assets" :key="item.id">
              <router-link
                class="work"
                :to="'/assets/' + item.id"
              >
                <span class="work__thumb">
                  <img
                    v-if="assetPreview(item)"
                    :src="assetPreview(item)"
                    :srcset="thumbSrcset(assetPreview(item)) || undefined"
                    sizes="112px"
                    :alt="item.title"
                    loading="lazy"
                    decoding="async"
                  />
                </span>
                <span class="work__main">
                  <span class="work__title">{{ item.title }}</span>
                  <span v-if="licenseBadge(item)" class="work__desc">{{ licenseBadge(item) }}</span>
                </span>
                <span class="work__meta">
                  <span class="work__no">{{ padNo(i) }}</span>
                  <span class="work__cat">{{ item.source_name || '—' }}</span>
                  <span class="work__date">{{ formatMonth(item.created_at) }}</span>
                </span>
                <span class="work__arrow" aria-hidden="true"><ArrowRight :size="16" /></span>
              </router-link>
            </li>
            <!-- 末尾入口：首页只列最近 6 件，由此进入完整素材库 -->
            <li>
              <router-link
                class="work work--more"
                to="/assets"
              >
                <span class="work__thumb work__thumb--more" aria-hidden="true">
                  <Plus :size="18" />
                </span>
                <span class="work__main">
                  <span class="work__title">更多素材</span>
                  <span class="work__desc">浏览全部可商用素材与许可信息</span>
                </span>
                <span class="work__arrow" aria-hidden="true"><ArrowRight :size="16" /></span>
              </router-link>
            </li>
          </ul>
        </div>
      </div>
    </section>

    <!-- 6) 知识库：固定入口与许可卡不受最新条目接口结果影响 -->
    <section id="knowledge" class="section">
      <div class="wrap">
        <div class="head">
          <h2 class="head__title">知识库与许可</h2>
          <span class="head__meta">来源、许可与使用方式</span>
        </div>

        <div class="mini-grid">
          <router-link class="mini" to="/kb">
            <span class="mini__top">
              <span class="mini__no">{{ kbPortalMeta }}</span>
              <span class="mini__arrow" aria-hidden="true"><ArrowUpRight :size="16" /></span>
            </span>
            <h3 class="mini__name">进入知识库</h3>
            <p class="mini__desc">许可、教程与开放知识，逐条标注来源。</p>
          </router-link>

          <div v-if="kbLoading" class="mini">
            <h3 class="mini__name">最新条目</h3>
            <p class="mini__desc">正在加载…</p>
          </div>
          <div v-else-if="kbError" class="mini" role="alert">
            <h3 class="mini__name">最新条目</h3>
            <p class="mini__desc">{{ kbError }}</p>
          </div>
          <template v-else>
            <router-link
              v-for="item in kbEntries"
              :key="item.id"
              class="mini"
              :to="'/kb/' + item.id"
            >
              <span class="mini__top">
                <span class="mini__no">{{ kbTypeLabel(item.type) }}</span>
                <span class="mini__arrow" aria-hidden="true"><ArrowUpRight :size="16" /></span>
              </span>
              <h3 class="mini__name">{{ item.title }}</h3>
              <p class="mini__desc">查看条目、来源与引用信息</p>
            </router-link>
            <div v-if="!kbEntries.length" class="mini">
              <h3 class="mini__name">最新条目</h3>
              <p class="mini__desc">暂无公开条目</p>
            </div>
          </template>

          <router-link class="mini" to="/kb?q=许可">
            <span class="mini__top">
              <span class="mini__no">许可说明</span>
              <span class="mini__arrow" aria-hidden="true"><ArrowUpRight :size="16" /></span>
            </span>
            <h3 class="mini__name">可商用不等于无条件</h3>
            <p class="mini__desc">
              使用前请查看素材详情与原始许可。需要署名的素材应保留作者、来源与许可信息；修改、再分发、商用范围和相同方式共享等要求，以原许可条款为准。
            </p>
          </router-link>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { ArrowRight, ArrowUpRight, Plus } from 'lucide-vue-next'
import { useAssetApi, assetPreview, licenseBadge } from '@/api/assets'
import type { AssetLike } from '@/api/assets'
import { useKbApi, kbTypeLabel } from '@/api/kb'
import { useScrollRevealGroup } from '@/composables/useScrollReveal'
import { useSeo } from '@/composables/useSeo'
import { thumbSrcset } from '@/utils/imageUrl'
import BannerCarousel from '@/components/BannerCarousel.vue'
import AuroraCanvas from '@/components/AuroraCanvas.vue'
import GlobalSearchBox from '@/components/GlobalSearchBox.vue'
import AssetCard from '@/components/AssetCard.vue'
import type { LicenseType } from '@/components/LicenseBadge.vue'

/** 首页目录行用到的素材字段 */
interface HomeAsset extends AssetLike {
  id: number
  title: string
  source_name?: string | null
  created_at?: string | null
}

/** 首页最新知识条目 */
interface HomeKbEntry {
  id: number
  title: string
  type: string
}

/** 轮播切换载荷（BannerCarousel 的 change 事件） */
interface BannerPayload {
  index: number
  total: number
  banner: unknown
}

const { getAssets } = useAssetApi()
const { getEntries } = useKbApi()

/* ---------------- 素材库目录：首页主视觉只取最近 6 件风景照片，避免图标占位 ---------------- */
const ASSETS_LIMIT = 6
const assets = ref<HomeAsset[]>([])
const assetTotal = ref(0)
const assetsLoading = ref(true)
const assetsError = ref('')

async function loadAssets(): Promise<void> {
  assetsLoading.value = true
  assetsError.value = ''
  try {
    const [res, totalRes] = await Promise.all([
      getAssets({ page: 1, limit: ASSETS_LIMIT, kind: 'photo', topic: 'landscape' }),
      getAssets({ page: 1, limit: 1 }),
    ])
    if (!res || res.success === false || !totalRes || totalRes.success === false) throw new Error('素材列表加载失败')
    const list = res.list || res.data?.list || []
    assets.value = Array.isArray(list) ? list.slice(0, ASSETS_LIMIT) : []
    assetTotal.value = Number(totalRes.total ?? totalRes.data?.total ?? 0) || 0
  } catch {
    assets.value = []
    assetTotal.value = 0
    assetsError.value = '素材加载失败，请稍后刷新重试'
  } finally {
    assetsLoading.value = false
  }
}

/* ---------------- 今日推荐：可商用风景照片按质量排序，随本地自然日轮换 ---------------- */
const DAILY_LIMIT = 6
const dailyAssets = ref<HomeAsset[]>([])
const dailyLoading = ref(true)
const dailyError = ref('')

function dailyPageNumber(total: number): number {
  const pageCount = Math.ceil(total / DAILY_LIMIT)
  if (pageCount <= 1) return 1
  const now = new Date()
  // 取本地年月日再转日序号，避免按 UTC 换日导致本地早上 8 点才换批
  const daySerial = Math.floor(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()) / 86400000)
  return (daySerial % pageCount) + 1
}

async function loadDailyAssets(): Promise<void> {
  dailyLoading.value = true
  dailyError.value = ''
  try {
    const query = { limit: DAILY_LIMIT, kind: 'photo', topic: 'landscape', commercial: 1, sort: 'quality' }
    const firstRes = await getAssets({ ...query, page: 1 })
    if (!firstRes || firstRes.success === false) throw new Error('今日推荐加载失败')

    const firstList = firstRes.list || firstRes.data?.list || []
    const firstPage: HomeAsset[] = Array.isArray(firstList) ? firstList.slice(0, DAILY_LIMIT) : []
    const total = Math.max(0, Number(firstRes.total ?? firstRes.data?.total ?? firstPage.length) || 0)
    const targetPage = dailyPageNumber(total)
    let daily = firstPage

    if (targetPage > 1) {
      const res = await getAssets({ ...query, page: targetPage })
      if (!res || res.success === false) throw new Error('今日推荐分页加载失败')
      const list = res.list || res.data?.list || []
      daily = Array.isArray(list) ? list.slice(0, DAILY_LIMIT) : []
    }

    // 最后一页不足 6 件时用第一页从头补齐，并按 id 去重
    if (daily.length < DAILY_LIMIT && total >= DAILY_LIMIT) {
      const seen = new Set(daily.map((item) => item.id))
      for (const item of firstPage) {
        if (daily.length >= DAILY_LIMIT) break
        if (!seen.has(item.id)) {
          daily.push(item)
          seen.add(item.id)
        }
      }
    }
    dailyAssets.value = daily
  } catch {
    dailyAssets.value = []
    dailyError.value = '今日推荐加载失败，请稍后刷新重试'
  } finally {
    dailyLoading.value = false
  }
}

/* ---------------- 知识库：一次请求同时取得公开总数与最新 3 条 ---------------- */
const kbEntries = ref<HomeKbEntry[]>([])
const kbTotal = ref(0)
const kbLoading = ref(true)
const kbError = ref('')

const kbPortalMeta = computed<string>(() => {
  if (kbLoading.value) return '正在统计公开条目'
  if (kbError.value) return '公开条目数暂不可用'
  return `${kbTotal.value} 条公开条目`
})

async function loadKbEntries(): Promise<void> {
  kbLoading.value = true
  kbError.value = ''
  try {
    const res = await getEntries({ page: 1, limit: 3 })
    if (!res || res.success === false) throw new Error('知识条目加载失败')
    const data = res.data || {}
    const list = Array.isArray(data.list) ? data.list : []
    kbEntries.value = list.slice(0, 3)
    kbTotal.value = Math.max(0, Number(data.total) || 0)
  } catch {
    kbEntries.value = []
    kbTotal.value = 0
    kbError.value = '最新条目加载失败，请稍后刷新重试'
  } finally {
    kbLoading.value = false
  }
}

// 目录序号：01 … 06
function padNo(i: number): string {
  return String(i + 1).padStart(2, '0')
}

// created_at 形如「2026-07-28 12:20:45」，目录里只显示到月份
function formatMonth(value?: string | null): string {
  const m = /^(\d{4})-(\d{2})/.exec(String(value || ''))
  return m ? `${m[1]}.${m[2]}` : ''
}

/* ---------------- 批次 5：Hero 素材卡 / 信任数字 / 许可映射 ---------------- */

/** 接口取不到封面时的内联占位，避免空 src 触发对当前页的请求 */
const CARD_THUMB_FALLBACK =
  'data:image/svg+xml,' +
  encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" width="640" height="480" viewBox="0 0 640 480">
      <defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" stop-color="#1b1f3a"/><stop offset="1" stop-color="#0b0d1c"/>
      </linearGradient></defs>
      <rect width="640" height="480" fill="url(#g)"/>
      <text x="50%" y="50%" fill="#8b6bff" font-family="sans-serif" font-size="28"
        text-anchor="middle" dominant-baseline="middle">LUTO</text>
    </svg>`
  )

function cardThumb(item: HomeAsset): string {
  return assetPreview(item) || CARD_THUMB_FALLBACK
}

/**
 * 列表接口只给 license_code / license_name，前端按开放许可族归并到四态徽章。
 * 顺序很重要：先判非商用的 by-nc/by-nd，再判 CC0 / 公共领域 / 需署名。
 */
function mapLicenseTypes(item: HomeAsset): LicenseType[] {
  const code = String(item.license_code || '').trim().toLowerCase()
  const name = String(item.license_name || '')
  const hay = `${code} ${name}`.toLowerCase()

  if (code === 'cc0' || /(^|[^a-z])cc0([^a-z]|$)/.test(hay)) return ['free']
  if (code === 'pd' || /public\s*domain|公有领域|公共领域/.test(hay)) return ['public']
  if (['by', 'by-sa', 'apache-2'].includes(code) || /(^|[^a-z])by(-sa)?([^a-z]|$)|署名|attribution/.test(hay)) {
    return ['attribution']
  }
  if (['by-nc', 'by-nd'].includes(code) || /非商用|仅个人|non[\s-]?commercial|personal/.test(hay)) {
    return ['personal']
  }
  return []
}

/** Hero 右侧三张卡：优先今日推荐（可商用 + 质量排序），未到位时用最近入库兜底 */
const heroCards = computed<HomeAsset[]>(() => {
  if (dailyAssets.value.length) return dailyAssets.value.slice(0, 3)
  return assets.value.slice(0, 3)
})

const heroCardsLoading = computed<boolean>(
  () => heroCards.value.length === 0 && (dailyLoading.value || assetsLoading.value)
)

/** 信任行数字：接口总数优先，加载中/失败时使用设计稿静态文案兜底 */
const trustAssetCount = computed<number>(() => (assetTotal.value > 0 ? assetTotal.value : 3231))
const trustKbCount = computed<number>(() => (kbTotal.value > 0 ? kbTotal.value : 242))

onMounted(() => {
  void loadAssets()
  void loadDailyAssets()
  void loadKbEntries()
})

/* ---------------- 首页 SEO：补 canonical（主域已切到 www，这里跟随当前 origin） ---------------- */
useSeo(() => ({
  description:
    '陆筒分享（Luto Share）——开放许可素材库：搜索素材即可看到许可类型、是否可商用、要不要署名、引用格式怎么写，一键复制；不确定的直接问 AI 助手「小筒」。',
  path: '/'
}))

/* ---------------- 滚动显现：作品目录行 ---------------- */
const worksRef = ref<HTMLElement | null>(null)
useScrollRevealGroup(worksRef, { selector: '.work', once: false })

/* ---------------- 图版区：右侧简介跟随轮播当前图片 ----------------
   简介由后台「轮播 Banner 管理 → 详细简介」维护；未填写时回退到默认文案，
   保证右侧栏位始终有内容、版式不塌。 */
const PLATE_FALLBACK_DESC = '图版不按季更新，攒够一批才换。这里同时放着做完的与只做了一半的，留下的空白占位就是还没长齐的部分。'

const activeBanner = ref<{ description?: string | null } | null>(null)
const bannerIndex = ref(0)
const bannerTotal = ref(0)

// 以文案本身作为过渡 key：文案相同则不播放动画，避免首屏异步加载时无谓闪烁
const plateDesc = computed<string>(() => String(activeBanner.value?.description || '').trim() || PLATE_FALLBACK_DESC)
const plateDescKey = computed<string>(() => plateDesc.value)

const plateMeta = computed<string>(() => {
  if (!bannerTotal.value) return ''
  return `图版 ${padNo(bannerIndex.value)} / ${String(bannerTotal.value).padStart(2, '0')}`
})

function onBannerChange(payload: BannerPayload): void {
  activeBanner.value = (payload?.banner as { description?: string | null } | null) || null
  bannerIndex.value = Number(payload?.index) || 0
  bannerTotal.value = Number(payload?.total) || 0
}
</script>

<style scoped>
/* ============================================================
   主页私有版式（编辑式排版）
   12 列不对称栅格 + 1px 细结构线 + 表格式目录行
   颜色 / 圆角 / 动效全部走全局语义 token，不写死色值
   ============================================================ */

/* 首屏外区块延迟渲染：跳过屏外内容的样式/布局计算，降低主线程占用（TBT）。
   contain-intrinsic-size 的 auto 关键字会记住上次渲染高度，避免滚动条跳动与 CLS。
   仅用于首屏以下区块；hero / 图版区（含 LCP）不使用，避免延迟首屏渲染。 */
#works {
  content-visibility: auto;
  contain-intrinsic-size: auto 1100px;
}

.home-page {
  /* 本页版式尺度（全局 token 未覆盖的排版度量） */
  --page-max: 1440px;
  --gutter: clamp(20px, 5vw, 84px);
  --grid-gap: clamp(16px, 1.4vw, 28px);
  --space-section: clamp(76px, 9vw, 156px);
  --display: clamp(56px, 8.6vw, 128px);
  --h2: clamp(24px, 2.6vw, 34px);
  --body-l: clamp(16px, 1.15vw, 19px);
  --mono: 12px;

  /* 结构线颜色：从强调色派生，明暗主题自动反向，不写死色值。
     三档层级从严到淡：区块表头线(--line-strong) > 页边竖线 > 分栏线。
     极光体系下这些线不再承担「印刷网格」的质感，而是一层很淡的冷光结构，
     因此改用 accent 混合，透明度压到 16% / 7% 两档。 */
  --rule-edge: color-mix(in srgb, var(--accent) 12%, transparent);
  --rule-col: color-mix(in srgb, var(--accent) 5%, transparent);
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
  /* 不用不透明底色：否则会遮住 body 上的极光层，首屏成为唯一没有光的一块 */
  background-color: transparent;
  background-image:
    radial-gradient(56% 72% at 12% 6%, color-mix(in srgb, var(--accent) 16%, transparent), transparent 62%),
    radial-gradient(42% 54% at 82% -4%, color-mix(in srgb, var(--accent2) 11%, transparent), transparent 66%);
  padding-block-end: clamp(24px, 5vw, 72px);
  /* 极光弧按 74vmax 铺开，窄屏下会溢出到视口外造成横向滚动条，故此处裁掉 */
  overflow: hidden;
}

/* 极光弧：一枚缓慢自转的锥形光环，压在字标背后。
   只在首屏出现，且 opacity 压得很低——它的作用是给大字一个"发光环境"，
   而不是自己成为主角。 */
.hero__halo {
  position: absolute;
  top: -16vmax;
  left: -12vmax;
  z-index: 0;
  width: 74vmax;
  height: 74vmax;
  border-radius: 50%;
  pointer-events: none;
  background: conic-gradient(
    from 200deg at 50% 50%,
    transparent 0deg,
    color-mix(in srgb, var(--accent) 42%, transparent) 58deg,
    color-mix(in srgb, var(--accent2) 30%, transparent) 132deg,
    color-mix(in srgb, var(--aurora-c) 18%, transparent) 208deg,
    transparent 286deg
  );
  filter: blur(64px) saturate(140%);
  opacity: 0.34;
  animation: haloSpin 46s linear infinite;
  will-change: transform;
}

[data-theme='light'] .hero__halo {
  opacity: 0.2;
}

@keyframes haloSpin {
  from { transform: rotate(0deg) scale(1); }
  to   { transform: rotate(360deg) scale(1); }
}

/* 首屏导语标签：一颗发光点 + 等宽大写，替代原先一上来就是巨字的单调 */
.hero__kicker {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  margin-bottom: clamp(18px, 2vw, 26px);
  font-family: var(--font-mono);
  font-size: 11px;
  letter-spacing: 0.22em;
  text-transform: uppercase;
  color: color-mix(in srgb, var(--accent) 62%, var(--text-3));
}

.hero__kicker i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 0 12px color-mix(in srgb, var(--accent) 80%, transparent);
  animation: kickerPulse 2.8s var(--ease-soft) infinite;
}

@keyframes kickerPulse {
  0%, 100% { opacity: 1; transform: scale(1); }
  50%      { opacity: 0.55; transform: scale(0.82); }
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
  position: relative;
  width: fit-content;
}

/* 字标的重影：同样的字再复制一层、模糊成大团光，垫在渐变大字背后。
   用重影而不是 text-shadow，是因为渐变字用 background-clip 填充后，
   text-shadow 会被透明文字一起吃掉，完全看不见。 */
.lockup__glow {
  position: absolute;
  top: 0;
  left: 0;
  z-index: 0;
  font-size: var(--display);
  font-weight: 700;
  line-height: 0.96;
  letter-spacing: -0.02em;
  white-space: nowrap;
  color: var(--accent);
  filter: blur(38px);
  opacity: 0.55;
  pointer-events: none;
  user-select: none;
}

[data-theme='light'] .lockup__glow {
  opacity: 0.32;
  filter: blur(46px);
}

.lockup__display {
  position: relative;
  z-index: 1;
  display: block;
  font-size: var(--display);
  font-weight: 700;
  line-height: 0.96;
  letter-spacing: -0.035em;
  color: var(--text);
  word-break: keep-all;
}

.lockup__sub {
  position: relative;
  z-index: 1;
  display: block;
  font-size: clamp(20px, 2vw, 28px);
  font-weight: 700;
  letter-spacing: 0.26em;
  color: color-mix(in srgb, var(--text-3) 70%, var(--accent));
  margin-top: 10px;
  padding-left: 4px;
  word-break: keep-all;
}

/* 字标与正文之间的分界：从极光渐变到透明，右边自然消失 */
.hero__baseline {
  height: 1px;
  border-top: 0;
  margin-top: clamp(14px, 1.6vw, 22px);
  background: linear-gradient(
    90deg,
    color-mix(in srgb, var(--accent) 62%, transparent) 0%,
    color-mix(in srgb, var(--accent2) 34%, transparent) 46%,
    transparent 88%
  );
}

.hero__lead-text {
  font-size: var(--body-l);
  line-height: 1.78;
  color: var(--text-dim);
  max-width: 33em;
  margin-top: clamp(20px, 2.4vw, 32px);
  letter-spacing: 0.01em;
}

.hero__cta {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: clamp(28px, 3.2vw, 44px);
}

/* 按钮：胶囊形。主按钮是整页唯一的实色渐变块，副按钮是玻璃片 */
.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 50px;
  padding: 0 28px;
  border: 1px solid transparent;
  border-radius: 999px;
  font-size: 15px;
  font-weight: 700;
  white-space: nowrap;
  transition:
    background-color var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    color var(--dur-fast) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out),
    transform var(--dur-base) var(--ease-spring);
}

.btn--primary {
  background-color: var(--accent);
  background-image: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 128%);
  color: var(--accent-ink);
  box-shadow:
    0 18px 40px -18px color-mix(in srgb, var(--accent) 90%, transparent),
    inset 0 1px 0 rgba(255, 255, 255, 0.24);
}

.btn--ghost {
  background-color: var(--glass-bg-soft);
  border-color: var(--glass-line);
  color: var(--text);
  -webkit-backdrop-filter: blur(14px) saturate(150%);
  backdrop-filter: blur(14px) saturate(150%);
}

.btn:active {
  transform: translateY(1px);
}

.btn:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 3px;
}

/* ---------- 通用区块 ---------- */
.section {
  padding-block: var(--space-section);
  /* 区块之间的分隔不再是一根灰线，而是一道从左到右衰减的极光边 */
  border-top: 0;
}

.section::after {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 1px;
  pointer-events: none;
  background: linear-gradient(
    90deg,
    transparent 0%,
    color-mix(in srgb, var(--accent) 34%, transparent) 26%,
    color-mix(in srgb, var(--accent2) 24%, transparent) 62%,
    transparent 100%
  );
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
  position: relative;
  padding-bottom: 16px;
  border-bottom: 0;
  margin-bottom: clamp(28px, 3vw, 48px);
}

.head::after {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 1px;
  background: linear-gradient(
    90deg,
    color-mix(in srgb, var(--accent) 52%, transparent) 0%,
    color-mix(in srgb, var(--accent2) 26%, transparent) 44%,
    transparent 92%
  );
}

.head__title {
  font-size: var(--h2);
  font-weight: 700;
  color: var(--text);
  line-height: 1.25;
  letter-spacing: -0.015em;
  word-break: keep-all;
  text-wrap: balance;
}

/* 区块标题前的发光点：全站统一的"章节标记"，比编号更轻 */
.head__title::before {
  content: '';
  display: inline-block;
  width: 0.34em;
  height: 0.34em;
  margin-right: 0.55em;
  vertical-align: 0.14em;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), var(--accent2));
  box-shadow: 0 0 16px color-mix(in srgb, var(--accent) 75%, transparent);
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

/* 真实轮播组件：去掉自带的居中留白与阴影，服从本页栅格；
   圆角与极光描边由页面统一给，让它看起来是一块"嵌进版面里的玻璃板" */
.plate__wide :deep(.banner-carousel) {
  margin: 0;
  max-width: none;
  border-radius: 20px;
  overflow: hidden;
  border: 1px solid var(--glass-line);
  box-shadow:
    0 34px 80px -46px color-mix(in srgb, var(--accent) 80%, transparent),
    inset 0 1px 0 var(--glass-highlight);
}

.tag {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  height: 26px;
  padding: 0 12px;
  background-color: color-mix(in srgb, var(--accent) 16%, var(--surface));
  color: color-mix(in srgb, var(--accent) 86%, var(--text));
  border: 1px solid color-mix(in srgb, var(--accent) 48%, transparent);
  border-radius: 999px;
  font-size: 12px;
  line-height: 1;
  white-space: nowrap;
  box-shadow: 0 0 20px -6px color-mix(in srgb, var(--accent) 80%, transparent);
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
   三张等宽作品卡片并置，整卡即链接，点击直达作品详情。
   卡片沿用整页的 1px 结构线与暖纸/墨色语义 token，不做重投影：
   浮起靠位移 + 边框加深 + 一层极淡投影，保持编辑式的克制。
   排名与热度两个角标压在封面上，正文里用热度条做长度对比，
   让「谁更热」一眼可比，而不只是靠数字大小判断。 */
.hot {
  /* 卡片浮起：深色投影压体积 + 一层强调色冷光，玻璃才有"被点亮"的感觉 */
  --hot-lift:
    0 30px 60px -32px rgba(0, 0, 0, 0.72),
    0 0 46px -14px color-mix(in srgb, var(--accent) 55%, transparent);
  margin-bottom: clamp(24px, 2.6vw, 36px);
  padding-bottom: clamp(20px, 2.2vw, 28px);
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 14%, var(--line));
  /* 数据异步到达后淡入，避免整块硬插入 */
  animation: hotIn var(--dur-slow) var(--ease-soft) both;
}

/* 浅色底上墨色投影会脏，换成更轻的冷灰 + 更弱的冷光 */
html[data-theme='light'] .hot {
  --hot-lift:
    0 26px 46px -30px rgba(18, 24, 60, 0.28),
    0 0 40px -18px color-mix(in srgb, var(--accent) 35%, transparent);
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
  /* 卡片之间留缝，分组交给卡片自身的边框，不再画分栏线 */
  align-items: stretch;
  gap: clamp(14px, 1.5vw, 20px);
  list-style: none;
  padding: 0;
}

/* li 撑满行高，卡片才能等高 */
.hot__item { display: flex; }

/* 卡片本体：整卡即链接，封面 / 正文 / 页脚三段纵向排布 */
.hot__link {
  display: flex;
  flex-direction: column;
  width: 100%;
  background-color: var(--glass-bg-soft);
  border: 1px solid var(--glass-line);
  border-radius: 18px;
  overflow: hidden;
  -webkit-backdrop-filter: blur(16px) saturate(150%);
  backdrop-filter: blur(16px) saturate(150%);
  box-shadow: inset 0 1px 0 var(--glass-highlight);
  transition:
    transform var(--dur-base) var(--ease-spring),
    border-color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out);
}

.hot__link:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

/* 封面：两个角标的定位参照，等比裁切 */
.hot__cover {
  position: relative;
  display: block;
  aspect-ratio: 16 / 10;
  overflow: hidden;
  background-color: var(--surface-hover);
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 16%, var(--line));
}

.hot__cover img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform var(--dur-slow) var(--ease-soft);
}

/* 排名与热度角标共用同一套外观：底色从页面底色派生，明暗主题自动反向，
   压在任意封面图上都能读清；不用纯色是为了避免亮图糊成一块。 */
.hot__rank,
.hot__score {
  position: absolute;
  top: 10px;
  display: inline-flex;
  align-items: center;
  height: 26px;
  padding-inline: 9px;
  border-radius: 999px;
  background-color: color-mix(in srgb, var(--bg) 58%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 22%, transparent);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  font-family: var(--font-mono);
  line-height: 1;
  font-variant-numeric: tabular-nums;
}

.hot__rank {
  left: 10px;
  justify-content: center;
  min-width: 32px;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.02em;
  color: var(--text);
}

/* 榜首角标：极光渐变 + 自身发光，是全组唯一的彩色块 */
.hot__item:first-child .hot__rank {
  background-image: linear-gradient(135deg, var(--accent), var(--accent2));
  background-color: var(--accent);
  border-color: transparent;
  color: var(--accent-ink);
  box-shadow: 0 8px 22px -10px color-mix(in srgb, var(--accent) 90%, transparent);
}

.hot__score {
  right: 10px;
  gap: 3px;
  font-size: 13px;
}

.hot__score-num {
  font-weight: 700;
  color: var(--text);
}

.hot__score-unit {
  font-size: 11px;
  color: var(--text-3);
}

.hot__body {
  display: flex;
  flex-direction: column;
  flex: 1;
  padding: clamp(12px, 1.2vw, 16px);
}

/* 固定两行高度：标题长短不一时，三张卡的热度条仍处于同一水平线 */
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
  height: 4px;
  margin-top: 14px;
  border-radius: 999px;
  background-color: color-mix(in srgb, var(--accent) 10%, var(--line));
  overflow: hidden;
}

.hot__bar-fill {
  display: block;
  height: 100%;
  border-radius: 999px;
  background-image: linear-gradient(90deg, var(--accent), var(--accent2));
  background-color: var(--accent);
  box-shadow: 0 0 14px color-mix(in srgb, var(--accent) 70%, transparent);
  transition: width var(--dur-slow) var(--ease-soft);
}

.hot__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  margin-top: 10px;
  /* 给页脚留出最小间距，页脚再用 margin-top:auto 吃掉剩余空间 */
  margin-bottom: 12px;
  font-family: var(--font-mono);
  font-size: var(--mono);
  letter-spacing: .02em;
  color: var(--text-3);
  font-variant-numeric: tabular-nums;
}

/* 热度值在桌面端已由封面角标呈现，这里仅窄屏补位，避免重复 */
.hot__stat--inline { display: none; }

/* 页脚：明确的点击落点提示（整卡可点，页脚给出「会跳转」的确定感）。
   margin-top:auto 把它压到卡片底部，卡片高度有差时页脚仍对齐。 */
.hot__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-top: auto;
  padding-top: 12px;
  border-top: 1px solid color-mix(in srgb, var(--accent) 14%, var(--line));
  font-family: var(--font-mono);
  font-size: var(--mono);
  letter-spacing: .08em;
  color: var(--text-3);
  transition: color var(--dur-base) var(--ease-out);
}

.hot__foot-arrow {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: color-mix(in srgb, var(--text-3) 62%, transparent);
  transition:
    transform var(--dur-base) var(--ease-out),
    color var(--dur-base) var(--ease-out);
}

.hot__foot-arrow svg { display: block; }

@media (hover: hover) {
  .hot__link:hover {
    transform: translateY(-6px);
    border-color: color-mix(in srgb, var(--accent) 48%, transparent);
    box-shadow: var(--hot-lift);
  }
  .hot__link:hover .hot__cover img { transform: scale(1.06); }
  .hot__link:hover .hot__foot { color: var(--accent); }
  .hot__link:hover .hot__foot-arrow {
    color: var(--accent);
    transform: translateX(4px);
  }
}

/* 窄屏转横向卡片：三列会把封面压得极小且标题必然换行，
   改成「封面在左、正文在右」的单列卡片，纵向更省、可读性更好。 */
@media (max-width: 900px) {
  .hot__list {
    grid-template-columns: minmax(0, 1fr);
    gap: 10px;
  }

  /* 卡片由纵向改横向：封面固定宽度贴左，正文占满剩余宽度 */
  .hot__link { flex-direction: row; }

  .hot__cover {
    flex: 0 0 104px;
    width: 104px;
    aspect-ratio: 1;
    border-bottom: none;
    border-right: 1px solid var(--line);
  }

  /* 封面缩小，角标同步收一档 */
  .hot__rank {
    top: 8px;
    left: 8px;
    min-width: 26px;
    height: 20px;
    padding-inline: 6px;
    font-size: 12px;
  }

  /* 104px 宽的封面上放不下热度角标，热度改由下方明细行补位 */
  .hot__score { display: none; }

  .hot__body {
    padding: 12px;
    /* 正文比封面矮时垂直居中，卡片不留出悬空的空白 */
    justify-content: center;
  }

  /* 窄屏标题限一行，保证每张卡等高 */
  .hot__title {
    min-height: 0;
    font-size: 15px;
    -webkit-line-clamp: 1;
  }

  .hot__bar { margin-top: 8px; }

  .hot__meta {
    margin-top: 6px;
    margin-bottom: 0;
    /* 字号与列间距各收一档：这一行最多要放下「热度/浏览/赞/藏/评」5 项，
       用桌面端的 12px + 10px 间距在 390px 屏上差 10px 放不下而折行；
       一旦折行，该卡就比同伴高出一行，封面被跟着拉高，三张卡不再等高。 */
    font-size: 11px;
    gap: 4px 8px;
  }

  .hot__stat--inline { display: inline; }

  /* 横向卡片里页脚不再需要上边框与顶距，跟着明细行贴底 */
  .hot__foot {
    margin-top: 8px;
    padding-top: 0;
    border-top: none;
  }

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
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 22%, var(--line));
  font-family: var(--font-mono);
  font-size: var(--mono);
  letter-spacing: 0.08em;
  color: var(--text-3);
}

.works__cols > span:nth-child(1) { grid-column: 1; }
.works__cols > span:nth-child(2) { grid-column: 2 / 4; }
.works__cols > span:nth-child(3) { grid-column: 4; }
.works__cols > span:nth-child(4) { grid-column: 5; }

.works li {
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 8%, var(--line));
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
  border-radius: 16px;
  /* 除设计稿的底色过渡外，补上滚动显现所需的位移/透明度过渡 */
  transition:
    background-color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out),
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
  color: color-mix(in srgb, var(--accent) 55%, var(--text-3));
  font-variant-numeric: tabular-nums;
  transition: color var(--dur-base) var(--ease-out);
}

.work__thumb {
  order: 2;
  grid-column: 2;
  display: block;
  width: 112px;
  height: 84px;
  overflow: hidden;
  background-color: var(--surface-hover);
  border-radius: 12px;
  box-shadow: 0 0 0 1px color-mix(in srgb, var(--accent) 14%, transparent);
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
  border: 1px dashed color-mix(in srgb, var(--accent) 34%, var(--line-strong));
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
  gap: clamp(14px, 1.6vw, 22px);
}

/* 小页面入口：从"目录行"升级成一组玻璃砖，第 3 列留白由 gap 统一负责 */
.mini {
  display: block;
  position: relative;
  padding: clamp(20px, 2vw, 28px);
  border: 1px solid var(--glass-line);
  border-radius: 18px;
  background: var(--glass-bg-soft);
  -webkit-backdrop-filter: blur(16px) saturate(150%);
  backdrop-filter: blur(16px) saturate(150%);
  box-shadow: inset 0 1px 0 var(--glass-highlight);
  transition:
    border-color var(--dur-base) var(--ease-out),
    box-shadow var(--dur-base) var(--ease-out),
    transform var(--dur-base) var(--ease-spring),
    background-color var(--dur-base) var(--ease-out);
}

/* 玻璃砖上沿的一道极光：每块砖自己带一点光，成组后形成一条断续的亮带 */
.mini::after {
  content: '';
  position: absolute;
  top: -1px;
  left: 20px;
  right: 20px;
  height: 1px;
  pointer-events: none;
  background: linear-gradient(
    90deg,
    transparent,
    color-mix(in srgb, var(--accent) 52%, transparent) 38%,
    color-mix(in srgb, var(--accent2) 38%, transparent) 68%,
    transparent
  );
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
  color: color-mix(in srgb, var(--accent) 48%, var(--text-3));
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
  letter-spacing: -0.01em;
  word-break: keep-all;
  background-image: linear-gradient(90deg, var(--accent), var(--accent2));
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
    filter: brightness(1.08);
    transform: translateY(-2px);
    box-shadow:
      0 24px 48px -18px color-mix(in srgb, var(--accent) 95%, transparent),
      inset 0 1px 0 rgba(255, 255, 255, 0.28);
  }
  .btn--ghost:hover {
    border-color: color-mix(in srgb, var(--accent) 55%, transparent);
    color: var(--accent);
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--accent) 9%, transparent);
  }
  /* 目录行悬停：整行变成一条薄玻璃，缩略图浮起 */
  .work:hover {
    background-color: var(--glass-bg-soft);
    box-shadow: inset 0 0 0 1px var(--glass-line);
  }
  .work:hover .work__no {
    color: var(--accent);
  }
  .work:hover .work__thumb {
    box-shadow:
      0 0 0 1px color-mix(in srgb, var(--accent) 42%, transparent),
      0 12px 24px -14px color-mix(in srgb, var(--accent) 70%, transparent);
  }
  .work:hover .work__thumb img {
    transform: scale(1.04);
  }
  .work:hover .work__arrow {
    color: var(--accent);
    transform: translateX(4px);
  }
  .work--more:hover .work__thumb--more {
    border-color: color-mix(in srgb, var(--accent) 60%, transparent);
    color: var(--accent);
  }
  .mini:hover {
    border-color: color-mix(in srgb, var(--accent) 42%, transparent);
    transform: translateY(-4px);
    box-shadow:
      0 26px 50px -30px rgba(0, 0, 0, 0.6),
      0 0 36px -16px color-mix(in srgb, var(--accent) 55%, transparent);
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
  .hero__lead {
    grid-column: 1 / -1;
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

/* ============================================================
   首屏实拍底 + 区块氛围底
   首屏用一张极光夜空实拍压住整块 hero，靠左侧遮罩压深给标题让位；
   区块用同一族的丝绸底纹做局部晕染，避免整页只有纯渐变。
   ============================================================ */

.hero__bg {
  position: absolute;
  inset: 0;
  z-index: 0;
  overflow: hidden;
  pointer-events: none;
}

.hero__photo {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  max-width: none;
  object-fit: cover;
  object-position: 60% 44%;
  filter: saturate(128%) brightness(.9) contrast(1.06);
  transform: scale(1.06);
  /* 只留光：screen 混合让实拍的暗部彻底消失，只剩极光本身发亮 */
  mix-blend-mode: screen;
  opacity: .58;
  /* 底部提前淡出，避免图片下边缘在区块交界处露出一条硬边 */
  -webkit-mask-image: linear-gradient(180deg, #000 0%, #000 52%, transparent 88%);
  mask-image: linear-gradient(180deg, #000 0%, #000 52%, transparent 88%);
  animation: heroDrift 46s var(--ease-soft) infinite alternate;
  will-change: transform;
}

/* 极慢的推轨：图片自己在呼吸，但不会晃到影响阅读 */
@keyframes heroDrift {
  from { transform: scale(1.06) translate3d(0, 0, 0); }
  to   { transform: scale(1.12) translate3d(-1.8%, -1.2%, 0); }
}

/* 实时极光幕：WebGL 每帧现算，screen 叠加只加光不压暗。
   与静态图共用一套底部淡出，两层光融在同一层里，看不出哪层是代码画的。 */
.hero__aurora {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  mix-blend-mode: screen;
  opacity: .92;
  -webkit-mask-image: linear-gradient(180deg, #000 0%, #000 54%, transparent 90%);
  mask-image: linear-gradient(180deg, #000 0%, #000 54%, transparent 90%);
}

/* 浅色主题：screen 叠在白底上等于不可见，直接交给静态图与光池 */
[data-theme='light'] .hero__aurora {
  display: none;
}

/* 遮罩全部由 var(--bg) 派生，明暗主题自动跟着换，不用各写一套 */
.hero__veil {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(
      100deg,
      color-mix(in srgb, var(--bg) 96%, transparent) 0%,
      color-mix(in srgb, var(--bg) 86%, transparent) 32%,
      color-mix(in srgb, var(--bg) 46%, transparent) 60%,
      color-mix(in srgb, var(--bg) 12%, transparent) 88%
    ),
    linear-gradient(
      180deg,
      color-mix(in srgb, var(--bg) 46%, transparent) 0%,
      transparent 34%
    ),
    /* 底部不再压死成纯底色：留一点透明，让 body 的极光从首屏底下透上来，
       与下一个区块自然接上，不出现一条横向接缝 */
    linear-gradient(0deg, color-mix(in srgb, var(--bg) 26%, transparent) 0%, transparent 44%);
}

/* 实拍图已经带来亮度，光环要退到辅助位 */
.hero__halo {
  opacity: .2;
}

/* 浅色主题：不再叠加 screen（白底上 screen 等于把图糊掉），
   改成低透明度的普通叠加，只当作一层冷暖纹理 */
[data-theme='light'] .hero__photo {
  mix-blend-mode: normal;
  opacity: .42;
  filter: saturate(118%) brightness(.98) contrast(1.02);
}

[data-theme='light'] .hero__halo {
  opacity: .12;
}

/* ---------- 区块氛围底 ---------- */
.section__ambient {
  position: absolute;
  inset: 0;
  z-index: 0;
  pointer-events: none;
  background-image: url('/images/aurora-texture.jpg');
  background-repeat: no-repeat;
  background-size: cover;
  background-position: 82% 52%;
  opacity: .24;
  -webkit-mask-image: radial-gradient(ellipse 62% 54% at 78% 48%, #000 0%, transparent 72%);
  mask-image: radial-gradient(ellipse 62% 54% at 78% 48%, #000 0%, transparent 72%);
}

.section__ambient--left {
  background-position: 12% 52%;
  opacity: .22;
  -webkit-mask-image: radial-gradient(ellipse 60% 52% at 20% 50%, #000 0%, transparent 70%);
  mask-image: radial-gradient(ellipse 60% 52% at 20% 50%, #000 0%, transparent 70%);
}

[data-theme='light'] .section__ambient {
  /* 浅色底上压深色实拍会变成一团脏灰，改用同位置的主色光池替代，
     观感与暗色版一致，但不会把白底弄脏 */
  background-image:
    radial-gradient(52% 46% at 78% 40%, color-mix(in srgb, var(--accent) 12%, transparent), transparent 72%),
    radial-gradient(44% 40% at 62% 62%, color-mix(in srgb, var(--accent2) 9%, transparent), transparent 74%);
  background-position: center;
  opacity: 1;
}

[data-theme='light'] .section__ambient--left {
  background-image:
    radial-gradient(52% 46% at 20% 44%, color-mix(in srgb, var(--accent2) 11%, transparent), transparent 72%),
    radial-gradient(44% 40% at 40% 62%, color-mix(in srgb, var(--accent) 9%, transparent), transparent 74%);
}

@media (max-width: 900px) {
  .hero__photo {
    object-position: 52% 38%;
  }
  .section__ambient {
    opacity: .2;
  }
}

@media (prefers-reduced-motion: reduce) {
  .hero__photo {
    animation: none;
    transform: scale(1.02);
  }
}

/* ============================================================
   批次 5：首页价值主张 Hero + 双栏素材卡 + 信任行 + 许可胶囊 + 推荐条
   ============================================================ */
.home-hero {
  padding-block-end: clamp(12px, 2.4vw, 28px);
}

.home-hero .hero__inner {
  display: block;
  min-height: 68vh;
  min-height: 68svh;
  align-content: initial;
  padding-top: clamp(24px, 3.4vw, 48px);
  padding-bottom: clamp(20px, 2.6vw, 40px);
}

.home-hero__lead {
  grid-column: auto;
  min-width: 0;
}

.home-hero__grid {
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
  width: 100%;
}

@media (min-width: 901px) {
  .home-hero__grid {
    display: grid;
    grid-template-columns: 55fr 45fr;
    align-items: center;
    gap: clamp(24px, 3.6vw, 60px);
  }
}

.home-hero__title {
  margin: 0;
  font-size: clamp(42px, 12.5vw, 64px);
  font-weight: 800;
  line-height: 1.06;
  letter-spacing: -0.03em;
  text-wrap: balance;
}

.home-hero__title-line {
  display: block;
  white-space: nowrap;
}

.home-hero__lead-text {
  max-width: 34em;
  margin-top: clamp(14px, 1.7vw, 22px);
  font-size: clamp(14px, 1.1vw, 17px);
  line-height: 1.7;
}

/* 双库搜索上提后的承载层：保证结果面板浮于素材卡与装饰之上 */
.home-hero__search {
  position: relative;
  z-index: 30;
  margin-top: clamp(18px, 2.2vw, 28px);
}

.home-hero__search :deep(.gsearch) {
  max-width: 660px;
}

.home-hero__search :deep(.gsearch__panel) {
  max-height: min(52vh, 440px);
  overflow-y: auto;
}

/* 信任行 */
.home-hero__trust {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
  margin: var(--space-4) 0 0;
  color: var(--text-3);
  font-size: 14px;
  line-height: 1.5;
}

.home-hero__trust-item strong {
  color: var(--text);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.home-hero__trust-sep {
  opacity: 0.55;
}

/* 许可胶囊入口（视觉与 LicenseBadge 同源 Token，但作为可点筛选入口） */
.home-hero__licenses {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  margin-top: var(--space-5);
}

.license-chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding: 8px 18px;
  border: 1px solid transparent;
  border-radius: var(--radius-pill);
  font-size: 14px;
  font-weight: 600;
  line-height: 1;
  text-decoration: none;
  transition:
    transform var(--dur-fast) var(--ease-out),
    border-color var(--dur-fast) var(--ease-out),
    background-color var(--dur-fast) var(--ease-out);
}

.license-chip__dot {
  width: 8px;
  height: 8px;
  flex: 0 0 auto;
  border-radius: 50%;
  background: currentColor;
}

.license-chip--free {
  color: var(--lic-free);
  background: var(--lic-free-bg);
  border-color: color-mix(in srgb, var(--lic-free) 42%, transparent);
}

.license-chip--attribution {
  color: var(--lic-attribution);
  background: var(--lic-attribution-bg);
  border-color: color-mix(in srgb, var(--lic-attribution) 42%, transparent);
}

.license-chip:hover {
  transform: translateY(-1px);
}

.license-chip:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

:root:not([data-theme='dark']) .license-chip--free {
  color: color-mix(in srgb, var(--lic-free) 72%, var(--text));
}

:root:not([data-theme='dark']) .license-chip--attribution {
  color: color-mix(in srgb, var(--lic-attribution) 80%, var(--text));
}

/* PC 右侧：三张 AssetCard 错落堆叠 */
.home-hero__cards {
  position: relative;
  height: clamp(420px, 56vh, 560px);
  min-width: 0;
}

.home-hero__card-slot {
  position: absolute;
  width: clamp(190px, 18.5vw, 264px);
}

.home-hero__card-slot .asset-card {
  box-shadow: 0 26px 60px -28px rgba(0, 0, 0, 0.72);
}

.home-hero__card-slot--1 {
  bottom: 4%;
  left: 0;
  z-index: 1;
  transform: rotate(-7deg);
}

.home-hero__card-slot--2 {
  top: 50%;
  left: 50%;
  z-index: 3;
  width: clamp(220px, 21vw, 300px);
  transform: translate(-50%, -50%) rotate(1.5deg);
}

.home-hero__card-slot--3 {
  top: 0;
  right: -2%;
  z-index: 2;
  transform: rotate(6deg);
}

.home-hero__card-skeleton {
  height: clamp(280px, 38vh, 340px);
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: linear-gradient(
    100deg,
    var(--glass-bg) 30%,
    var(--surface-hover) 50%,
    var(--glass-bg) 70%
  );
  background-size: 200% 100%;
  animation: homeCardShimmer 1.5s linear infinite;
}

@keyframes homeCardShimmer {
  to {
    background-position: -200% 0;
  }
}

/* 今日推荐：首屏底部玻璃面板 + 横向卡片条 */
.home-daily {
  position: relative;
  z-index: 2;
  padding-top: clamp(8px, 1.8vw, 22px);
}

.home-daily__panel {
  padding: clamp(16px, 2.2vw, 28px);
  border: 1px solid var(--glass-line);
  border-radius: var(--radius-lg);
  background: var(--glass-bg);
  box-shadow: 0 30px 80px -42px rgba(0, 0, 0, 0.75);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  backdrop-filter: blur(18px) saturate(150%);
}

.home-daily__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
}

.home-daily__head-right {
  display: flex;
  align-items: center;
  gap: var(--space-4);
}

.home-daily__more {
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  gap: 4px;
  color: var(--text-dim);
  font-size: 14px;
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
}

.home-daily__more:hover {
  color: var(--accent);
}

.daily-strip {
  display: flex;
  gap: var(--space-4);
  margin: 0;
  padding: 4px 4px 14px;
  list-style: none;
  overflow-x: auto;
  scroll-snap-type: x proximity;
  -webkit-overflow-scrolling: touch;
}

.daily-strip__item {
  flex: 0 0 clamp(208px, 21vw, 252px);
  scroll-snap-align: start;
}

.daily-strip::-webkit-scrollbar {
  height: 6px;
}

.daily-strip::-webkit-scrollbar-track {
  background: transparent;
}

.daily-strip::-webkit-scrollbar-thumb {
  border-radius: var(--radius-pill);
  background: var(--line-strong);
}

/* ---------------- 平板 / 手机：单列，隐藏右侧堆叠卡 ---------------- */
@media (max-width: 900px) {
  .home-hero .hero__inner {
    min-height: 0;
    padding-top: clamp(18px, 5vw, 34px);
    padding-bottom: clamp(16px, 4vw, 28px);
  }

  .home-hero__grid {
    display: flex;
    flex-direction: column;
    gap: var(--space-5);
  }

  .home-hero__cards {
    display: none;
  }

  .home-hero__title {
    font-size: clamp(44px, 12.5vw, 64px);
  }

  .home-hero__search :deep(.gsearch) {
    max-width: none;
  }

  .home-daily__head {
    flex-wrap: wrap;
    row-gap: var(--space-2);
  }

  .home-daily__head-right {
    width: 100%;
    justify-content: space-between;
    gap: var(--space-3);
  }

  .daily-strip__item {
    flex-basis: min(72vw, 300px);
  }
}

@media (max-width: 560px) {
  .home-hero__title {
    font-size: clamp(40px, 13.2vw, 52px);
  }

  .home-hero__licenses {
    gap: var(--space-2);
  }

  .license-chip {
    min-height: 38px;
    padding: 8px 14px;
    font-size: 13px;
  }

  .home-daily__panel {
    padding: var(--space-4);
  }

  .home-daily__head {
    margin-bottom: var(--space-3);
  }

  .home-daily__head-right {
    gap: var(--space-2);
  }

  .home-daily__more {
    display: none;
  }
  .daily-strip {
    gap: var(--space-3);
  }

  .daily-strip__item {
    flex: 0 0 84vw;
    width: 84vw;
    max-width: 84vw;
    min-width: 0;
  }

  .daily-strip__item :deep(.asset-card) {
    flex-direction: row;
  }

  .daily-strip__item :deep(.asset-card__thumb) {
    flex: 0 0 124px;
  }

  .daily-strip__item :deep(.asset-card__thumb img) {
    height: 100%;
    aspect-ratio: auto;
  }

  .daily-strip__item :deep(.asset-card__body) {
    justify-content: center;
    gap: 6px;
    padding: var(--space-3);
  }

  .daily-strip__item :deep(.asset-card__title) {
    font-size: 15px;
    white-space: normal;
  }

  .daily-strip__item :deep(.asset-card__meta) {
    margin-top: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .home-hero__card-slot--1,
  .home-hero__card-slot--2,
  .home-hero__card-slot--3 {
    transform: none;
  }

  .home-hero__card-skeleton {
    animation: none;
  }

  .license-chip {
    transition: none;
  }
}
</style>
