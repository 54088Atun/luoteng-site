#!/usr/bin/env node
/**
 * P1-6 陆筒工作室站点工具 · MCP Server（stdio）
 *
 * 让**任何 MCP 客户端**（Claude Desktop / Cursor / Trae 等）都能查询本站公开数据，
 * 与站内客服共用**同一份工具定义**（由 scripts/export_tool_defs.php 从 PHP 导出）与
 * **同一个执行端点**（POST /api/tools.php）—— 这就是 P1-9 的"双形态工具层"。
 *
 * 实现说明（刻意零依赖）：
 *   本文件手写最小 MCP 子集（JSON-RPC 2.0 over stdio：initialize / tools/list / tools/call / ping），
 *   不引入 @modelcontextprotocol/sdk —— 好处是 `node mcp/server.mjs` **开箱即用**，无需 npm install。
 *   代价是只实现必要子集（无 resources / prompts / 采样 / 进度通知）。
 *   若后续需要完整能力，替换为官方 SDK 即可，工具定义无需改动。
 *
 * 环境变量：
 *   LT_SITE_BASE  站点根地址（默认 https://test.luoteng.top）
 *
 * 接入示例（MCP 客户端配置）：
 *   { "mcpServers": { "luoteng-site": { "command": "node",
 *       "args": ["<repo>/mcp/server.mjs"], "env": { "LT_SITE_BASE": "https://luoteng.top" } } } }
 */
import { createInterface } from 'node:readline'
import { readFileSync } from 'node:fs'
import { join, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const SITE_BASE = (process.env.LT_SITE_BASE || 'https://test.luoteng.top').replace(/\/+$/, '')
const PROTOCOL_VERSION = '2024-11-05'

/** 工具定义：来自 PHP 侧导出的快照（单一来源，见 scripts/export_tool_defs.php） */
let tools = []
try {
  tools = JSON.parse(readFileSync(join(__dirname, 'tools.generated.json'), 'utf8'))
} catch (e) {
  process.stderr.write(
    '[mcp] 读取 tools.generated.json 失败：' +
      (e?.message || e) +
      '\n      请先在仓库根执行：php scripts/export_tool_defs.php --write\n'
  )
}

function send(msg) {
  process.stdout.write(JSON.stringify(msg) + '\n')
}

function ok(id, result) {
  send({ jsonrpc: '2.0', id, result })
}

function fail(id, code, message) {
  send({ jsonrpc: '2.0', id, error: { code, message } })
}

/** tools/call → 调用站点公开只读工具端点 */
async function callTool(name, args) {
  const res = await fetch(SITE_BASE + '/api/tools.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ tool: name, args: args || {} })
  })
  const text = await res.text()
  let data = null
  try {
    data = JSON.parse(text)
  } catch (e) {
    /* 非 JSON：保留原文供排查 */
  }
  if (!res.ok) {
    return { isError: true, text: `HTTP ${res.status}：${data ? data.msg || JSON.stringify(data) : text.slice(0, 200)}` }
  }
  return { isError: false, text: JSON.stringify(data, null, 2) }
}

async function handle(req) {
  const { id, method, params } = req

  switch (method) {
    case 'initialize':
      return ok(id, {
        protocolVersion: PROTOCOL_VERSION,
        capabilities: { tools: {} },
        serverInfo: { name: 'luoteng-site-tools', version: '1.0.0' }
      })

    case 'notifications/initialized':
    case 'notifications/cancelled':
      return // 通知无需应答

    case 'ping':
      return ok(id, {})

    case 'tools/list':
      return ok(id, { tools })

    case 'tools/call': {
      const name = params?.name
      if (!tools.some((t) => t.name === name)) {
        return fail(id, -32602, `未知工具：${name}`)
      }
      try {
        const r = await callTool(name, params?.arguments)
        return ok(id, {
          content: [{ type: 'text', text: r.text }],
          isError: r.isError
        })
      } catch (e) {
        return ok(id, {
          content: [{ type: 'text', text: `调用失败：${e?.message || e}` }],
          isError: true
        })
      }
    }

    default:
      // 未知方法：按 JSON-RPC 规范回错误（-32601 Method not found）
      if (id !== undefined) return fail(id, -32601, `未实现的方法：${method}`)
  }
}

const rl = createInterface({ input: process.stdin, crlfDelay: Infinity })
rl.on('line', (line) => {
  const s = line.trim()
  if (!s) return
  let req
  try {
    req = JSON.parse(s)
  } catch (e) {
    return fail(null, -32700, 'Parse error')
  }
  handle(req).catch((e) => {
    if (req && req.id !== undefined) fail(req.id, -32603, String(e?.message || e))
  })
})
