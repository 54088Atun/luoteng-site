/**
 * 端侧图片预检（P0-15 端云协同 · 端侧侧）
 *
 * 定位：在浏览器本地对用户选中的图片做质量预判（尺寸 / 长宽比 / 清晰度），
 *       图片不经过网络即可给出反馈，属于「隐私敏感 + 高频低价」任务，
 *       按端云分工留在端侧；真正需要生成 / 规划的部分才交给云端。
 *
 * 为何不用 Transformers.js / 端侧模型：
 *   模型（嵌入 / 分类）动辄十几到几十 MB，且默认从境外 CDN 拉取，会拖慢首屏并存在可达性风险。
 *   本预检只需 Canvas 像素运算即可完成，零依赖、零下载、零首屏影响；
 *   端侧模型推理按方案 P1-3（端侧嵌入）/ P1-4（端侧分类）单独立项推进。
 *
 * 判定口径（全部为提示性，不阻断提交）：
 *   - 尺寸：最小边 < minEdge 视为偏小（展示会被放大而变糊）；
 *   - 长宽比：> 3:1 或 < 1:3 视为极端（列表裁切风险）；
 *   - 清晰度：3×3 拉普拉斯算子的方差（在固定 320px 宽下评估，保证可比）。
 *     方差越低越糊；阈值偏保守，宁可漏报也不误伤。
 */

export interface ImageCheckOptions {
  /** 最小边下限（px） */
  minEdge?: number
  /** 长宽比绝对值上限 */
  extremeRatio?: number
  /** 拉普拉斯方差下限（320px 宽下） */
  blurThreshold?: number
  /** 清晰度评估的固定采样宽度 */
  sampleWidth?: number
}

export interface ImageCheckResult {
  width: number
  height: number
  shortestEdge: number
  ratio: number
  sharpness: number | null
  level: 'ok' | 'warn'
  tip: string
}

const DEFAULT_OPTS: Required<ImageCheckOptions> = {
  minEdge: 600,
  extremeRatio: 3,
  blurThreshold: 45,
  sampleWidth: 320
}

function loadImage(url: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.onload = () => resolve(img)
    img.onerror = () => reject(new Error('图片解码失败'))
    img.src = url
  })
}

/**
 * 分析单个图片文件（纯端侧）。
 */
export async function analyzeImageFile(
  file: File,
  opts: ImageCheckOptions = {}
): Promise<ImageCheckResult> {
  const cfg: Required<ImageCheckOptions> = { ...DEFAULT_OPTS, ...opts }
  const url = URL.createObjectURL(file)
  try {
    const img = await loadImage(url)
    const width = img.naturalWidth || 0
    const height = img.naturalHeight || 0
    if (!width || !height) {
      return { width, height, shortestEdge: 0, ratio: 0, sharpness: null, level: 'warn', tip: '无法读取图片尺寸' }
    }

    // 缩到固定宽度做清晰度评估：拉普拉斯方差对尺度敏感，固定尺度才可比
    const W = cfg.sampleWidth
    const H = Math.max(1, Math.round((height * W) / width))
    const canvas = document.createElement('canvas')
    canvas.width = W
    canvas.height = H
    const ctx = canvas.getContext('2d', { willReadFrequently: true })
    if (!ctx) {
      return { width, height, shortestEdge: Math.min(width, height), ratio: width / height, sharpness: null, level: 'ok', tip: '' }
    }
    ctx.drawImage(img, 0, 0, W, H)

    let sharpness: number | null = null
    try {
      const { data } = ctx.getImageData(0, 0, W, H)
      const gray = new Float32Array(W * H)
      for (let i = 0; i < W * H; i++) {
        const p = i * 4
        gray[i] = 0.299 * data[p] + 0.587 * data[p + 1] + 0.114 * data[p + 2]
      }
      let sum = 0
      let sum2 = 0
      let n = 0
      for (let y = 1; y < H - 1; y++) {
        for (let x = 1; x < W - 1; x++) {
          const i = y * W + x
          const v = 4 * gray[i] - gray[i - 1] - gray[i + 1] - gray[i - W] - gray[i + W]
          sum += v
          sum2 += v * v
          n++
        }
      }
      if (n > 0) {
        const mean = sum / n
        sharpness = Math.max(0, sum2 / n - mean * mean)
      }
    } catch {
      // 跨域或画布被污染：跳过清晰度评估，不影响其它判定
      sharpness = null
    }

    const shortestEdge = Math.min(width, height)
    const ratio = height > 0 ? width / height : 0
    const tips: string[] = []
    if (shortestEdge < cfg.minEdge) tips.push(`尺寸偏小（最小边 ${shortestEdge}px）`)
    if (ratio > cfg.extremeRatio || (ratio > 0 && ratio < 1 / cfg.extremeRatio)) tips.push('长宽比极端，列表可能被裁切')
    if (sharpness !== null && sharpness < cfg.blurThreshold) tips.push('清晰度偏低，可能偏糊')

    return {
      width,
      height,
      shortestEdge,
      ratio: Number(ratio.toFixed(2)),
      sharpness: sharpness === null ? null : Math.round(sharpness),
      level: tips.length ? 'warn' : 'ok',
      tip: tips.join('；')
    }
  } catch {
    return { width: 0, height: 0, shortestEdge: 0, ratio: 0, sharpness: null, level: 'warn', tip: '本地预检失败（不影响上传）' }
  } finally {
    URL.revokeObjectURL(url)
  }
}
