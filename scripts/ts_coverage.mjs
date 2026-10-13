#!/usr/bin/env node
/**
 * TS 覆盖率度量（P1-13）
 *
 * 目的：把「TS 化进度」变成**可量化、可复现**的数字，而不是靠感觉宣称"已 TS 化"。
 * 口径（以类型化收益为导向，不追求 100%）：
 *   可类型化文件 = 所有 .js + .ts + .vue（不含 .css / 资源）
 *   已类型化     = .ts 文件 + <script setup lang="ts"> 的 .vue
 *   覆盖率       = 已类型化 / 可类型化
 *
 * 用法：node scripts/ts_coverage.mjs [--json]
 */
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join, extname } from 'node:path'

const ROOT = new URL('..', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')
const SRC = join(ROOT, 'frontend', 'src')

function walk(dir, out = []) {
  for (const name of readdirSync(dir)) {
    const p = join(dir, name)
    const st = statSync(p)
    if (st.isDirectory()) walk(p, out)
    else out.push(p)
  }
  return out
}

const files = walk(SRC)
const js = files.filter((f) => extname(f) === '.js')
const ts = files.filter((f) => extname(f) === '.ts')
const vue = files.filter((f) => extname(f) === '.vue')

// .vue 是否已类型化：脚本块标注了 lang="ts"
const vueTyped = vue.filter((f) => /<script[^>]*\blang=["']ts["']/.test(readFileSync(f, 'utf8')))

const total = js.length + ts.length + vue.length
const typed = ts.length + vueTyped.length
const pct = total ? ((typed / total) * 100).toFixed(1) : '0.0'

if (process.argv.includes('--json')) {
  console.log(JSON.stringify({ total, typed, pct: Number(pct), js: js.length, ts: ts.length, vue: vue.length, vueTyped: vueTyped.length }, null, 2))
} else {
  console.log('== 前端 TS 覆盖率（P1-13）==')
  console.log(`扫描目录：frontend/src`)
  console.log(`  可类型化文件：${total}（.js ${js.length} / .ts ${ts.length} / .vue ${vue.length}）`)
  console.log(`  已类型化    ：${typed}（.ts ${ts.length} + lang="ts" 的 .vue ${vueTyped.length}）`)
  console.log(`  **覆盖率    ：${pct}%**`)
  console.log('')
  console.log('已类型化文件：')
  ;[...ts, ...vueTyped].forEach((f) => console.log('  - ' + f.slice(ROOT.length).replace(/\\/g, '/')))
}
