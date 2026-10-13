# 陆筒工作室站点工具 · MCP Server

把站点**公开只读**数据能力，以 [MCP](https://modelcontextprotocol.io) 协议暴露给**任何 MCP 客户端**
（Claude Desktop / Cursor / Trae 等）。这是「双形态工具层」的站外形态：

| 形态 | 使用方 | 定义来源 | 执行入口 |
|---|---|---|---|
| A · Function Calling | 站内客服（`chatbot_stream.php`） | `api/ai_tools_lib.php` 的 `ai_tools_definitions()` | `ai_tools_dispatch()` |
| B · MCP Server（本目录） | 任意 MCP 客户端 | 同上（经 `scripts/export_tool_defs.php` 导出快照） | `POST /api/tools.php` |

**同一份定义、同一套实现** —— 不存在"两套工具、两份行为"的漂移。

---

## 快速开始

```bash
# 1) 导出工具定义快照（首次或 PHP 侧定义变更后执行）
php scripts/export_tool_defs.php --write

# 2) 起服务（stdio，零依赖，无需 npm install）
LT_SITE_BASE=https://test.luoteng.top node mcp/server.mjs
```

## 客户端接入（示例）

```json
{
  "mcpServers": {
    "luoteng-site": {
      "command": "node",
      "args": ["<仓库绝对路径>/mcp/server.mjs"],
      "env": { "LT_SITE_BASE": "https://luoteng.top" }
    }
  }
}
```

> 生产演示建议指向 `https://luoteng.top`；评审用测试环境可指向 `https://test.luoteng.top`。

## 提供的工具（5 个，全部只读）

`search_artworks` · `get_artwork_detail` · `list_rankings` · `get_announcements` · `check_mahjong_room_status`

工具清单与入参 schema **不在本目录硬编码**，来自 `tools.generated.json`（由 PHP 单一定义源导出）。

## 协议实现范围（如实说明）

本 Server 为**零依赖最小实现**：JSON-RPC 2.0 over stdio，支持
`initialize` / `notifications/initialized` / `ping` / `tools/list` / `tools/call`。

**未实现**：`resources` / `prompts` / 采样（sampling）/ 进度通知 / 参数补全。
需要完整能力时，替换为 `@modelcontextprotocol/sdk` 即可，**工具定义与执行端点无需改动**。

## 安全边界

1. 仅暴露**只读**工具；无任何写入/删除/用户数据工具；
2. 端点只回传**已公开的标题级投影**（作品标题/分类/标签/热度、公告标题与日期、作品站内链接），
   与站内客服**同一数据边界**，不含正文与用户隐私；
3. `api/tools.php` 有轻量 IP 限流（60 次/分），避免被当免费数据接口刷；
4. 参数在服务端逐项钳制，客户端传入的参数一律视为不可信。

## 快照一致性（防止漂移）

```bash
php scripts/export_tool_defs.php --check   # 有漂移则退出码 1
```

建议在提交前或 CI 中执行；它比较 `mcp/tools.generated.json` 与 PHP 侧 `ai_tools_definitions()`。
