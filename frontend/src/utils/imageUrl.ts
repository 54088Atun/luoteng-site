/**
 * 图片 URL 工具：由原图派生缩略图变体，供 srcset 按显示尺寸取小图。
 *
 * 命名约定（与后端 lib/image_utils.php 的 image_generate_thumb 一致）：
 *   /uploads/images/foo.jpg → /uploads/images/foo.640x.jpg
 * 缩略图请求仍走 nginx 的 WebP 内容协商，浏览器无感升级为 webp。
 * 仅对站内本地上传图派生；外链/绝对地址原样返回。
 */

// 原图最大宽度（与后端 IMG_MAX_WIDTH 对应），用于 srcset 的宽度描述符
const FULL_WIDTH = 1600

// 变体档位：卡片用 640，全宽 Banner 用 1280（移动端 DPR≈2.6 对全宽图需 ~1024px）
export const THUMB_WIDTHS: number[] = [640, 1280]

export function thumbUrl(url?: string | null, width = 640): string {
  if (!url || typeof url !== 'string') return url || ''
  if (!url.startsWith('/uploads/') && !url.startsWith('/images/')) return url
  const m = url.match(/^(.+)\.([A-Za-z0-9]+)$/)
  if (!m) return url
  return `${m[1]}.${width}x.${m[2]}`
}

/**
 * 生成响应式 srcset：640w + 1280w + 原图 1600w 三档。
 * 浏览器按 sizes 与 DPR 自动选取；卡片会选 640w，全宽 Banner 会选 1280w。
 * 无法派生（外链/无扩展名）时返回空串，交由 <img> 单 src 处理。
 */
export function thumbSrcset(url?: string | null): string {
  if (!url || typeof url !== 'string') return ''
  // SVG 是矢量图，后端不会生成 640x / 1280x 光栅变体，派生出来只会 404
  if (/\.svg$/i.test(url)) return ''
  const parts: string[] = []
  for (const w of THUMB_WIDTHS) {
    const t = thumbUrl(url, w)
    if (t !== url) parts.push(`${t} ${w}w`)
  }
  if (!parts.length) return ''
  return `${parts.join(', ')}, ${url} ${FULL_WIDTH}w`
}
