# P1-6/9 MCP Server 暴露 + 双形态工具层

> 对应主方案 P1-6（MCP Server 暴露，权重 3）/ P1-9（双形态工具层）｜交付时间：2026-10-13
> 一句话结论：站点公开只读工具已能通过 **MCP 协议**被任意 MCP 客户端调用，且与站内 Function Calling
> **共用同一份定义与同一套实现** —— 已用真实协议握手跑通。

---

## 一、双形态是什么（P1-9 的核心）

```
        ┌────────────────────────── 唯一定义源 ──────────────────────────┐
        │  api/ai_tools_lib.php : ai_tools_definitions()（OpenAI 兼容 schema）│
        │  api/ai_tools_lib.php : ai_tools_dispatch()（唯一实现）            │
        └───────────────┬──────────────────────────────┬─────────────────┘
                        │                              │
       形态 A：站内 Function Calling          形态 B：站外 MCP Server
       chatbot_stream.php 读定义 → 上游模型    scripts/export_tool_defs.php 导出快照
       → ai_tools_dispatch() 执行              → mcp/server.mjs 暴露 tools/list
                                               → tools/call → POST /api/tools.php → ai_tools_dispatch()
```

**为什么这是重点**：很多作品会出现"站内一套工具、对外又抄一套"的重复实现，行为逐渐分叉。
本方案让**定义与实现都只有一处**，两个形态只是**两个暴露面**；并提供漂移校验命令，改了一处忘另一处会被立刻发现。

---

## 二、新增/改动

| 文件 | 作用 |
|---|---|
| `api/tools.php` | **新增**：公开只读工具执行端点（MCP 形态的执行面） |
| `mcp/server.mjs` | **新增**：MCP Server（stdio，JSON-RPC 2.0），零依赖 |
| `mcp/tools.generated.json` | **新增**：由 PHP 侧导出的工具定义快照（单一来源） |
| `mcp/README.md` | **新增**：接入说明与安全边界 |
| `scripts/export_tool_defs.php` | **新增**：导出 + `--check` 漂移校验 |

---

## 三、验证证据（真实运行，非示意）

**① 执行端点（HTTP）**

```
POST https://test.luoteng.top/api/tools.php
{"tool":"search_artworks","args":{"limit":2}}
→ HTTP 200
{"ok":true,"tool":"search_artworks","count":1,
 "blocks":[{"type":"artwork_cards","title":"相关作品","items":[
   {"id":1,"title":"六个圆点，一个符号的起点","category":"插画",
    "tags":["人物速写","气质描绘","清雅温柔"],"likes":0,"url":"/artwork/1"}]}],
 "sources":[{"kind":"artwork","title":"六个圆点，一个符号的起点","href":"/artwork/1",...}]}
```

**② MCP 协议握手（stdio，逐条真实响应）**

| 请求 | 响应（节选） |
|---|---|
| `initialize` | `{"protocolVersion":"2024-11-05","capabilities":{"tools":{}},"serverInfo":{"name":"luoteng-site-tools","version":"1.0.0"}}` |
| `tools/list` | 5 个工具，含完整 `inputSchema`（**来自 PHP 侧导出的同一份定义**） |
| `tools/call` `search_artworks` | `{"content":[{"type":"text","text":"{...真实作品数据...}"}],"isError":false}` |
| `tools/call` 未知工具 | `{"error":{"code":-32602,"message":"未知工具：不存在的工具"}}` |

**③ 漂移校验**

```
php scripts/export_tool_defs.php --check
→ OK: mcp/tools.generated.json 与 ai_tools_definitions() 一致
```

---

## 四、安全边界（对外端点，刻意收窄）

1. **只读**：白名单来自 `ai_tools_definitions()`，**没有**任何写入/删除/用户隐私工具；
2. **只回标题级投影**：`ai_tool_ui_blocks()` + `ai_tool_sources()`，与站内客服**同一边界**，
   不回传工具内部原始 payload、不含正文与用户隐私；
3. **限流**：`api/tools.php` 轻量 IP 限流 60 次/分；
4. **参数不可信**：服务端逐项钳制（复用 `ai_tool_arg_str/int`）。

---

## 五、诚实说明（引用时请一并说明）

1. **MCP Server 为手写最小子集（零依赖）**，只实现 `initialize` / `notifications/initialized` /
   `ping` / `tools/list` / `tools/call`；**未**实现 `resources` / `prompts` / 采样 / 进度通知。
   选择理由：`node mcp/server.mjs` 开箱即用，不需要 `npm install`（离线/演示环境更稳）。
   需要完整能力时替换为官方 `@modelcontextprotocol/sdk`，**工具定义与执行端点无需改动**。
2. 协议版本声明为 `2024-11-05`；未做多版本协商（客户端若要求其他版本，会按该版本字段返回）。
3. 未做 MCP 侧的鉴权（端点只暴露公开数据，故不设 token）；**若将来加入非公开工具，必须先补鉴权**。
4. `check_mahjong_room_status` 在服务端要求登录，因此通过公开端点调用时会返回"需登录"类结果；
   这是**既有工具语义**的如实透传，不是缺陷。

---

## 六、评审现场演示（约 60 秒）

1. 打开任意 MCP 客户端配置，把 `mcp/server.mjs` 加入（见 `mcp/README.md` 的 JSON 片段）；
2. 客户端里执行一次工具列表 → 展示 **5 个工具**；
3. 调用 `search_artworks` → 返回**站内真实作品**；
4. 收口：「这些工具**不是为 MCP 另写的一套** —— 它们就是站内客服在用的同一份定义、
   同一套实现；改一处，两种形态同时生效（有 `--check` 兜底防漂移）。」
