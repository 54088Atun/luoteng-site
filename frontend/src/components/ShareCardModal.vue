<template>
  <Teleport to="body">
      <div
        class="share-modal"
        role="dialog"
        aria-modal="true"
        aria-label="分享卡片"
        @click.self="close"
      >
        <div class="share-modal__panel">
          <button type="button" class="share-modal__close" aria-label="关闭" @click="close">✕</button>
          <h3 class="share-modal__title">分享卡片</h3>
          <p class="share-modal__tip">本地生成，不上传任何数据 · 1080×1440</p>

          <div class="share-modal__preview">
            <div v-if="generating" class="share-modal__loading">卡片生成中…</div>
            <img
              v-else-if="cardUrl"
              :src="cardUrl"
              alt="作品分享卡片预览"
              class="share-modal__img"
            />
            <div v-else-if="genError" class="share-modal__error">{{ genError }}</div>
          </div>

          <div class="share-modal__actions">
            <button
              type="button"
              class="share-modal__btn share-modal__btn--primary"
              :disabled="generating || !cardUrl"
              @click="download"
            >
              下载图片
            </button>
            <button type="button" class="share-modal__btn" @click="close">关闭</button>
          </div>
        </div>
      </div>
  </Teleport>
</template>

<script setup lang="ts">
import { ref, onMounted, onUnmounted, nextTick } from 'vue'
import QRCode from 'qrcode'

interface Props {
  artworkId: number | string
  title: string
  author?: string
  avatar?: string
  cover?: string
}

const props = withDefaults(defineProps<Props>(), {
  author: '作者',
  avatar: '',
  cover: ''
})
const emit = defineEmits<{ close: [] }>()

const generating = ref(true)
const cardUrl = ref('')
const genError = ref('')

/* ---------- 画布常量 ---------- */
const W = 1080
const H = 1440
const COVER_H = 620
const FONT = (size: number, weight: number = 400): string =>
  `${weight} ${size}px "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", system-ui, sans-serif`

function close(): void {
  emit('close')
}

function onKeydown(e: KeyboardEvent): void {
  if (e.key === 'Escape') close()
}
onMounted(() => {
  document.addEventListener('keydown', onKeydown)
  nextTick(generate)
})
onUnmounted(() => {
  document.removeEventListener('keydown', onKeydown)
  if (cardUrl.value.startsWith('blob:')) URL.revokeObjectURL(cardUrl.value)
})

/* ---------- 图片加载（同域 /uploads/，不污染画布） ---------- */
function loadImage(src?: string): Promise<HTMLImageElement | null> {
  return new Promise((resolve) => {
    if (!src) return resolve(null)
    const img = new Image()
    img.onload = () => resolve(img)
    img.onerror = () => resolve(null)
    img.src = src
  })
}

/* cover 模式绘制（等比裁剪居中） */
function drawCover(
  ctx: CanvasRenderingContext2D,
  img: HTMLImageElement,
  x: number,
  y: number,
  w: number,
  h: number
): void {
  const scale = Math.max(w / img.width, h / img.height)
  const sw = w / scale
  const sh = h / scale
  ctx.drawImage(img, (img.width - sw) / 2, (img.height - sh) / 2, sw, sh, x, y, w, h)
}

/* 标题逐字换行，超行截断加省略号 */
function wrapText(
  ctx: CanvasRenderingContext2D,
  text: string,
  maxWidth: number,
  maxLines: number
): string[] {
  const lines: string[] = []
  let cur = ''
  for (const ch of String(text)) {
    if (ctx.measureText(cur + ch).width > maxWidth && cur) {
      lines.push(cur)
      cur = ch
      if (lines.length === maxLines) {
        cur = ''
        break
      }
    } else {
      cur += ch
    }
  }
  if (cur && lines.length < maxLines) lines.push(cur)
  if (lines.length === maxLines && (cur || lines.join('').length < String(text).length)) {
    let last = lines[maxLines - 1]
    while (last && ctx.measureText(last + '…').width > maxWidth) {
      last = last.slice(0, -1)
    }
    lines[maxLines - 1] = last + '…'
  }
  return lines
}

function roundRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number
): void {
  ctx.beginPath()
  ctx.moveTo(x + r, y)
  ctx.arcTo(x + w, y, x + w, y + h, r)
  ctx.arcTo(x + w, y + h, x, y + h, r)
  ctx.arcTo(x, y + h, x, y, r)
  ctx.arcTo(x, y, x + w, y, r)
  ctx.closePath()
}

async function generate(): Promise<void> {
  generating.value = true
  genError.value = ''
  try {
    const [coverImg, avatarImg, qrUrl] = await Promise.all([
      loadImage(props.cover),
      loadImage(props.avatar),
      // 二维码 = 站点作品详情页链接，本地生成，无任何网络请求
      QRCode.toDataURL(`${location.origin}/artwork/${props.artworkId}`, {
        width: 460,
        margin: 1,
        color: { dark: '#10161f', light: '#ffffff' }
      })
    ])

    const canvas = document.createElement('canvas')
    canvas.width = W
    canvas.height = H
    const ctx = canvas.getContext('2d')
    if (!ctx) throw new Error('canvas 2d context unavailable')

    /* 背景：深色渐变 + 装饰光晕 */
    const bg = ctx.createLinearGradient(0, 0, 0, H)
    bg.addColorStop(0, '#1b2330')
    bg.addColorStop(1, '#10161f')
    ctx.fillStyle = bg
    ctx.fillRect(0, 0, W, H)
    const glow = ctx.createRadialGradient(W - 120, 820, 0, W - 120, 820, 420)
    glow.addColorStop(0, 'rgba(108, 156, 208, 0.18)')
    glow.addColorStop(1, 'rgba(108, 156, 208, 0)')
    ctx.fillStyle = glow
    ctx.fillRect(0, 560, W, 560)

    /* 封面（无图时画占位渐变） */
    if (coverImg) {
      drawCover(ctx, coverImg, 0, 0, W, COVER_H)
      const fade = ctx.createLinearGradient(0, COVER_H - 160, 0, COVER_H)
      fade.addColorStop(0, 'rgba(16, 22, 31, 0)')
      fade.addColorStop(1, 'rgba(16, 22, 31, 0.85)')
      ctx.fillStyle = fade
      ctx.fillRect(0, COVER_H - 160, W, 160)
    } else {
      const ph = ctx.createLinearGradient(0, 0, W, COVER_H)
      ph.addColorStop(0, '#26405c')
      ph.addColorStop(1, '#17222f')
      ctx.fillStyle = ph
      ctx.fillRect(0, 0, W, COVER_H)
      ctx.fillStyle = 'rgba(255, 255, 255, 0.35)'
      ctx.font = FONT(30)
      ctx.textAlign = 'center'
      ctx.fillText('ARTWORK', W / 2, COVER_H / 2)
      ctx.textAlign = 'left'
    }

    /* 标题（最多两行） */
    ctx.fillStyle = '#f4f7fb'
    ctx.font = FONT(54, 700)
    const titleLines = wrapText(ctx, props.title || '未命名作品', W - 128, 2)
    let ty = COVER_H + 96
    for (const line of titleLines) {
      ctx.fillText(line, 64, ty)
      ty += 72
    }

    /* 作者行 */
    const ay = ty + 26
    ctx.save()
    ctx.beginPath()
    ctx.arc(64 + 36, ay, 36, 0, Math.PI * 2)
    ctx.clip()
    if (avatarImg) {
      drawCover(ctx, avatarImg, 64, ay - 36, 72, 72)
    } else {
      ctx.fillStyle = '#6C9CD0'
      ctx.fillRect(64, ay - 36, 72, 72)
    }
    ctx.restore()
    ctx.fillStyle = 'rgba(244, 247, 251, 0.85)'
    ctx.font = FONT(34, 600)
    ctx.textBaseline = 'middle'
    ctx.fillText(props.author || '作者', 156, ay)
    ctx.textBaseline = 'alphabetic'

    /* 分隔线 */
    ctx.fillStyle = 'rgba(255, 255, 255, 0.12)'
    ctx.fillRect(64, 1030, W - 128, 2)

    /* 左下：站点信息 */
    ctx.fillStyle = '#f4f7fb'
    ctx.font = FONT(44, 700)
    ctx.fillText('陆筒工作室', 64, 1140)
    ctx.fillStyle = 'rgba(244, 247, 251, 0.55)'
    ctx.font = FONT(27)
    ctx.fillText('Luto Studio · AI 驱动的创意作品集', 64, 1196)
    ctx.fillStyle = '#8CB4C5'
    ctx.font = FONT(30, 600)
    ctx.fillText('扫码查看作品 →', 64, 1264)

    /* 右下：二维码卡片 */
    const qrCard = { x: 736, y: 1076, w: 280, h: 280 }
    roundRect(ctx, qrCard.x, qrCard.y, qrCard.w, qrCard.h, 24)
    ctx.fillStyle = '#ffffff'
    ctx.fill()
    const qrImg = await loadImage(qrUrl)
    if (qrImg) {
      ctx.drawImage(qrImg, qrCard.x + 25, qrCard.y + 25, 230, 230)
    }

    cardUrl.value = canvas.toDataURL('image/png')
  } catch {
    genError.value = '卡片生成失败，请重试'
  } finally {
    generating.value = false
  }
}

function download(): void {
  if (!cardUrl.value) return
  const safeTitle = String(props.title || '作品').replace(/[\\/:*?"<>|\s]+/g, '-').slice(0, 40)
  const a = document.createElement('a')
  a.href = cardUrl.value
  a.download = `分享卡片-${safeTitle}.png`
  a.click()
}
</script>

<style scoped>
.share-modal {
  position: fixed;
  inset: 0;
  z-index: 2000;
  background: rgba(8, 12, 18, 0.72);
  backdrop-filter: blur(4px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}

.share-modal__panel {
  position: relative;
  background: var(--surface, #171e28);
  border: 1px solid var(--border, rgba(255, 255, 255, 0.1));
  border-radius: 14px;
  padding: 22px;
  max-width: min(430px, 92vw);
  max-height: 92vh;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.share-modal__close {
  position: absolute;
  top: 12px;
  right: 12px;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--text-dim, #94a3b8);
  font-size: 1rem;
  cursor: pointer;
}

.share-modal__close:hover {
  background: var(--surface-hover, rgba(255, 255, 255, 0.06));
}

.share-modal__title {
  margin: 0;
  font-size: 1.15rem;
  color: var(--text, #f4f7fb);
}

.share-modal__tip {
  margin: 0;
  font-size: 0.8rem;
  color: var(--text-dim, #94a3b8);
}

.share-modal__preview {
  flex: 1;
  min-height: 200px;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: auto;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.03);
}

.share-modal__img {
  max-width: 100%;
  max-height: 58vh;
  border-radius: 10px;
  display: block;
}

.share-modal__loading,
.share-modal__error {
  padding: 48px 24px;
  font-size: 0.9rem;
  color: var(--text-dim, #94a3b8);
}

.share-modal__error {
  color: #e07b6a;
}

.share-modal__actions {
  display: flex;
  gap: 10px;
}

.share-modal__btn {
  flex: 1;
  padding: 10px 0;
  border-radius: 10px;
  border: 1px solid var(--border, rgba(255, 255, 255, 0.12));
  background: transparent;
  color: var(--text, #f4f7fb);
  font-size: 0.92rem;
  cursor: pointer;
  transition: opacity 0.15s;
}

.share-modal__btn:hover {
  opacity: 0.85;
}

.share-modal__btn--primary {
  background: var(--accent, #6C9CD0);
  border-color: var(--accent, #6C9CD0);
  color: #fff;
  font-weight: 600;
}

.share-modal__btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
