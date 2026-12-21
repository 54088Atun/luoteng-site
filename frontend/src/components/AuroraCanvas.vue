<!--
  实时极光幕（WebGL fragment shader）
  ----------------------------------------------------------------
  为什么不用视频：一段 1080p 背景视频 2–6MB，还要处理自动播放/静音/循环/省流；
  这里用一段 fbm 噪声在 GPU 上现算极光，几十行 shader 就能得到无限时长、
  可以随主题色换色的流动光幕，代价只是一帧几次纹理级运算。

  设计约束：
  1) 只做「加法光」——输出 premultiplied alpha + CSS screen 混合，
     暗部透明，所以叠在任何底色上都不会压脏背景；
  2) 左侧天然更暗（side 遮罩），与 hero 文字区让位配合；
  3) 低分辨率渲染（0.65 倍）后由 CSS 放大——极光本身是模糊的，看不出损失；
  4) 30fps 上限、不可见时暂停、reduced-motion 下只画一帧静态；
  5) 拿不到 WebGL 就什么都不做，由 HomeView 里的静态底图兜底。
-->
<template>
  <canvas ref="canvasEl" class="aurora-canvas" aria-hidden="true"></canvas>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'

const canvasEl = ref(null)

let gl = null
let program = null
let uniforms = {}
let rafId = 0
let observer = null
let intersection = null
let ro = null
let visible = true
let running = false
let prefersReduced = false
let startTime = 0
let lastDraw = 0
let colors = { a: [0.486, 0.361, 1], b: [0.204, 0.847, 1], c: [1, 0.373, 0.635] }

const VERT = `
attribute vec2 aPos;
void main() {
  gl_Position = vec4(aPos, 0.0, 1.0);
}
`

/* 极光形成思路：
   - 三步噪声：低频 warp 负责整体摆动，中频造主丝带，高频打碎边缘；
   - 竖直包络 env 让光幕只在中上部出现，底部沉进雾里；
   - side 让画面左侧保持暗，给标题让位；
   - 颜色在 aurora-a → aurora-b 之间随噪声过渡，aurora-c 只在最亮处点缀。 */
const FRAG = `
precision highp float;

uniform vec2  uRes;
uniform float uTime;
uniform vec3  uA;
uniform vec3  uB;
uniform vec3  uC;

/* 哈希不用 sin(大数)：部分 GPU 上 sin 的大参数会丢精度、退化成常数，
   整片噪声直接拉平成雾。这里只用 fract 乘法，精度安全。 */
float hash(vec2 p) {
  p = fract(p * vec2(123.34, 456.21));
  p += dot(p, p + 45.32);
  return fract(p.x * p.y);
}

float noise(vec2 p) {
  vec2 i = floor(p);
  vec2 f = fract(p);
  vec2 u = f * f * (3.0 - 2.0 * f);
  float a = hash(i);
  float b = hash(i + vec2(1.0, 0.0));
  float c = hash(i + vec2(0.0, 1.0));
  float d = hash(i + vec2(1.0, 1.0));
  return mix(mix(a, b, u.x), mix(c, d, u.x), u.y);
}

float fbm(vec2 p) {
  float v = 0.0;
  float amp = 0.5;
  for (int i = 0; i < 4; i++) {
    v += amp * noise(p);
    p = p * 2.03 + 11.3;
    amp *= 0.52;
  }
  return v;
}

void main() {
  float aspect = uRes.x / uRes.y;
  vec2 uv = gl_FragCoord.xy / uRes;
  vec2 p = vec2(uv.x * aspect, uv.y);

  float t = uTime * 0.12;

  // 两条极光帘的中线：低频噪声让整条帘子像被风吹一样上下起伏
  float waveA = (fbm(vec2(p.x * 1.7 + t * 0.30, 2.1)) - 0.5) * 0.55;
  float waveB = (fbm(vec2(p.x * 1.15 - t * 0.22, 7.4)) - 0.5) * 0.42;

  // 帘身：到中线的距离决定亮度，形成一条有厚度的横向光带
  float bandA = 1.0 - smoothstep(0.0, 0.44, abs(p.y - (0.62 + waveA)));
  float bandB = 1.0 - smoothstep(0.0, 0.22, abs(p.y - (0.30 + waveB)));

  // 竖直光丝：smoothstep 卡出两端明确的光线，这是"极光"而不是"发光云"的关键
  float rayA = smoothstep(0.42, 0.86, noise(vec2(p.x * 13.0 + waveA * 4.0 + t * 0.60, p.y * 0.85)));
  float rayB = smoothstep(0.50, 0.90, noise(vec2(p.x * 25.0 - t * 0.90, p.y * 1.25 + 3.3)));
  // 再叠一层细丝，让帘幕有纤维感（太细会像下雨，所以压到 60 左右）
  float fibers = 0.62 + 0.38 * noise(vec2(p.x * 58.0 + t * 1.2, p.y * 2.0));
  rayA *= fibers;
  rayB *= fibers;

  // 右侧亮、左侧暗：给首屏文字留出干净的暗部
  float side = smoothstep(0.0, 0.72, uv.x);

  float glow = (bandA * (0.06 + 1.15 * rayA) + bandB * (0.04 + 0.85 * rayB)) * (0.08 + 1.0 * side);
  // 帘幕上下都要收边，否则光丝会一路顶到导航栏
  glow *= smoothstep(0.0, 0.22, uv.y) * (1.0 - smoothstep(0.76, 1.0, uv.y));
  // 缓慢呼吸，避免"一张静止图被平移"的假动感
  glow *= 0.85 + 0.25 * sin(uTime * 0.25 + waveA * 5.0);

  vec3 col = mix(uA, uB, smoothstep(0.25, 0.95, uv.y));
  col = mix(col, uC, pow(rayB, 2.0) * 0.6);
  // 帘底补一点青，避免下半截只剩紫
  col += uB * bandB * 0.1;

  float alpha = clamp(glow * 1.25, 0.0, 1.0);
  gl_FragColor = vec4(col * alpha, alpha);
}
`

function hexToRgb(hex) {
  const h = hex.replace('#', '').trim()
  if (h.length !== 6) return null
  return [
    parseInt(h.slice(0, 2), 16) / 255,
    parseInt(h.slice(2, 4), 16) / 255,
    parseInt(h.slice(4, 6), 16) / 255
  ]
}

function readColors() {
  const cs = getComputedStyle(document.documentElement)
  const a = hexToRgb(cs.getPropertyValue('--aurora-a').trim())
  const b = hexToRgb(cs.getPropertyValue('--aurora-b').trim())
  const c = hexToRgb(cs.getPropertyValue('--aurora-c').trim())
  if (a && b && c) colors = { a, b, c }
}

function compile(type, src) {
  const shader = gl.createShader(type)
  gl.shaderSource(shader, src)
  gl.compileShader(shader)
  if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
    console.error('[aurora] shader compile failed:', gl.getShaderInfoLog(shader))
    gl.deleteShader(shader)
    return null
  }
  return shader
}

function initGL() {
  const canvas = canvasEl.value
  if (!canvas) return false

  gl = canvas.getContext('webgl', {
    alpha: true,
    premultipliedAlpha: true,
    antialias: false,
    depth: false,
    stencil: false,
    powerPreference: 'low-power'
  })
  if (!gl) return false

  const vs = compile(gl.VERTEX_SHADER, VERT)
  const fs = compile(gl.FRAGMENT_SHADER, FRAG)
  if (!vs || !fs) return false

  program = gl.createProgram()
  gl.attachShader(program, vs)
  gl.attachShader(program, fs)
  gl.linkProgram(program)
  if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
    console.error('[aurora] program link failed:', gl.getProgramInfoLog(program))
    return false
  }
  gl.useProgram(program)

  const buffer = gl.createBuffer()
  gl.bindBuffer(gl.ARRAY_BUFFER, buffer)
  gl.bufferData(
    gl.ARRAY_BUFFER,
    new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]),
    gl.STATIC_DRAW
  )
  const aPos = gl.getAttribLocation(program, 'aPos')
  gl.enableVertexAttribArray(aPos)
  gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 0, 0)

  uniforms.res = gl.getUniformLocation(program, 'uRes')
  uniforms.time = gl.getUniformLocation(program, 'uTime')
  uniforms.a = gl.getUniformLocation(program, 'uA')
  uniforms.b = gl.getUniformLocation(program, 'uB')
  uniforms.c = gl.getUniformLocation(program, 'uC')

  gl.enable(gl.BLEND)
  gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA)
  gl.clearColor(0, 0, 0, 0)
  return true
}

function resize() {
  const canvas = canvasEl.value
  if (!canvas || !gl) return
  const rect = canvas.getBoundingClientRect()
  if (!rect.width || !rect.height) return
  // 极光是低频画面，但光丝需要一点清晰度，渲染分辨率取 0.9 倍再放大
  const scale = Math.min(window.devicePixelRatio || 1, 1.5) * 0.9
  const w = Math.max(1, Math.round(rect.width * scale))
  const h = Math.max(1, Math.round(rect.height * scale))
  if (canvas.width !== w || canvas.height !== h) {
    canvas.width = w
    canvas.height = h
  }
  gl.viewport(0, 0, w, h)
}

function draw(now) {
  if (!gl || !program) return
  const t = (now - startTime) / 1000
  gl.uniform2f(uniforms.res, canvasEl.value.width, canvasEl.value.height)
  gl.uniform1f(uniforms.time, t)
  gl.uniform3f(uniforms.a, colors.a[0], colors.a[1], colors.a[2])
  gl.uniform3f(uniforms.b, colors.b[0], colors.b[1], colors.b[2])
  gl.uniform3f(uniforms.c, colors.c[0], colors.c[1], colors.c[2])
  gl.clear(gl.COLOR_BUFFER_BIT)
  gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4)
}

function tick(now) {
  rafId = requestAnimationFrame(tick)
  // 30fps 上限：极光是慢画面，60fps 只是白烧电
  if (now - lastDraw < 32) return
  lastDraw = now
  draw(now)
}

function start() {
  if (running || !gl || prefersReduced) return
  running = true
  startTime = performance.now() - 6000
  rafId = requestAnimationFrame(tick)
}

function stop() {
  running = false
  cancelAnimationFrame(rafId)
  rafId = 0
}

onMounted(() => {
  const canvas = canvasEl.value
  if (!canvas) return
  if (!initGL()) {
    // 没有 WebGL：保持透明，由 CSS 里的静态图当背景
    canvas.style.display = 'none'
    return
  }

  readColors()
  resize()

  // 主题/强调色变化后重取一次颜色，极光跟着整站换色
  observer = new MutationObserver(readColors)
  observer.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['data-theme', 'data-accent', 'class', 'style']
  })

  ro = new ResizeObserver(resize)
  ro.observe(canvas)

  // 滚出首屏就停，别让看不见的地方还在跑 GPU
  intersection = new IntersectionObserver(
    (entries) => {
      visible = entries[0]?.isIntersecting ?? true
      if (!visible || document.hidden) {
        stop()
        return
      }
      if (prefersReduced) {
        draw(startTime)
        return
      }
      start()
    },
    { threshold: 0.01 }
  )
  intersection.observe(canvas)

  prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (prefersReduced) {
    // 不动，但保留一帧静态极光，视觉上仍是"有内容的背景"
    startTime = performance.now() - 6000
    draw(startTime)
  } else {
    start()
  }
})

onBeforeUnmount(() => {
  stop()
  observer?.disconnect()
  intersection?.disconnect()
  ro?.disconnect()
  if (gl) {
    gl.getExtension('WEBGL_lose_context')?.loseContext()
    gl = null
  }
})
</script>

<style scoped>
.aurora-canvas {
  position: absolute;
  inset: 0;
  display: block;
  width: 100%;
  height: 100%;
  pointer-events: none;
}
</style>
