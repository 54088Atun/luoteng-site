# W5 · P0-3 审核 Agent 与 P0-4 AI 策展进展

> 对应《传智杯AIWeb赛道优化方案》P0-3（投稿审核 Agent）、P0-4（AI 策展 Agent）。
> 赛道 id=10037「AI WEB 网页开发挑战赛」第九届传智杯，校赛作品提交截止 2026-11-18。
> 排期：W5（10-18 ~ 10-24），对应大模型集成 8% 权重中的 Agent 化能力。
> 本文结论均标注证据来源与复现命令；后端与前端均已落地，自测/构建/静态检查全绿（见 §8）。
> 后端 Agent 改动**尚未提交**；前端同批次改动**尚未提交**。

---

## 1. 进度总览

| 编号 | 事项 | 状态 | 产出 |
| --- | --- | --- | --- |
| P0-3 | 投稿审核 Agent（后端循环 + 工具集 + 解析） | 已完成 | `api/ai_agent_lib.php`（§4、§5） |
| P0-3 | 审核 Agent 前端接线（SSE 时间线 + 建议结论面板） | 已完成 | `AdminReviewView.vue`（§7） |
| P0-4 | AI 策展 Agent（后端循环 + 工具集 + 解析） | 已完成 | `api/ai_agent_lib.php`（§4、§5） |
| P0-4 | 策展 Agent 前端入口（勾选 + 只读方案卡片 + 移动端可达） | 已完成 | `AdminReviewView.vue`、`api/admin.js`（§7） |
| — | 传输层端点（守卫 + 入参 + 分发） | 已完成 | `api/admin/ai_agent.php`（§6） |
| — | 模块权限映射（`ai_agent.php → review`） | 已完成 | `api/config.php`（§6.1） |
| — | 专项自测 | **已完成（绿）** | `scripts/ai_agent_selftest.php` 73 项（§8.1） |
| P1-2 | 工具调用可视化 | 待做 | —（复用本库 `tool_call` 帧即可） |
| P0-11 | 可解释性 | 待做 | —（`reasons[]` / `notes` / 时间线已就绪） |

---

## 2. 架构与职责边界

### 2.1 分层

```
api/admin/ai_agent.php        传输层：SSE 头 + 守卫(鉴权/CSRF/限流) + 入参校验 + 分发 + admin_log
        │                     只做这三件事，业务逻辑零下沉
        ▼
api/ai_agent_lib.php          Agent 循环库：上游轮次 · 工具集/调度 · 结果解析 · 提示词 · 流式入口
        │                     （只读 SELECT；写库动作一律只产出"建议"）
        ▼
api/sse_stream_lib.php        SSE 帧编码 + 上游调用（W2 冻结，未改动）
api/ai_provider_lib.php       候选链 / 熔断（P0-1，复用，未改动）
api/ai_usage_lib.php          用量记账（P0-2，复用，未改动）
```

### 2.2 为什么复用冻结的 W2 SSE 契约

Agent 的流式输出**不新增事件名**，恒为 W2 冻结的六个：`meta / thinking / tool_call / delta / error / done`。
`ai_agent_lib.php` 的全部发射都经 `ai_agent_emit()`，事件名为字面常量（自测 [9.1] 扫描源码白名单校验）。
这样前端 `useAi.js::streamAiRequest()` 无需为 Agent 新增解析分支 —— 与 `chatbot_stream.php` / `ai_writer.php` 完全同构。

### 2.3 为什么单独开一个端点（而非并入 ai_writer.php）

审核 / 策展 Agent 的执行过程（多轮工具调用 + 解析）逻辑全部收敛在 `ai_agent_lib.php`，
端点文件只负责传输层，**守卫顺序与 `ai_writer.php` 逐字对齐**，避免出现「一个端点记得关缓冲、
另一个忘了」这类只在生产暴露的差异。

> `ai_agent.php` 的守卫顺序在自测 [10.3] 中按 `strpos` 断点**精确校验**：
> `sse_boot < sse_require_admin < sse_verify_csrf < session_write_close`。

---

## 3. Agent 循环

### 3.1 常量契约

| 常量 | 值 | 含义 |
| --- | --- | --- |
| `AI_AGENT_MAX_ROUNDS` | `3` | 单次 Agent 最多 3 轮上游（含最终仅文本轮），限制成本 |
| `AI_AGENT_TOOL_MAX_CHARS` | `2400` | 单条工具结果回灌模型的字符上限（`mb_strimwidth`） |

### 3.2 循环骨架（`ai_agent_loop`，`:759`）

1. 每轮调 `ai_agent_upstream_round($messages, $tools, $forceText, $keys, $timeout)` 取上游一轮；
2. 若模型返回工具调用 → `ai_agent_tool_dispatch()` 逐条执行，`ai_guard_wrap()` 包裹工具结果
   （标记为"工具返回数据"，`OWASP LLM01` 提示注入防护），回灌 `messages`；
3. 每轮上游记 `scene=agent_step`；每次工具记 `scene=tool_call`（P0-2 用量口径）；
4. 轮次耗尽或模型直接给出文本 → 解析为最终结构化结果，发 `done`。

### 3.3 `done` 帧结构（`:895`）

```json
{
  "ok": true, "agent": "moderation|curation",
  "rounds": 2, "tool_calls": 4,
  "model": "deepseek-chat", "provider": "deepseek",
  "prompt_tokens": 1234, "reply_tokens": 456, "cached_tokens": 0,
  "result": { "…见 §5 解析结果…" }
}
```

前端只需 `done.result`（业务结论）与 `rounds/tool_calls/model`（统计脚注）。

---

## 4. 工具集（各 6 个，均为只读 / 免写库）

| 审核 Agent（P0-3） | 摘要标签 | 策展 Agent（P0-4） | 摘要标签 |
| --- | --- | --- | --- |
| `fetch_url` | 抓取外链 | `read_artwork_meta` | 读取作品元数据 |
| `ocr_image` | 图片 OCR 预筛 | `suggest_tags` | 标签建议 |
| `hash_blacklist` | 图片黑名单比对 | `score_recommendation` | 推荐评分 |
| `text_moderation` | 文本风险检测 | `generate_curation_copy` | 生成展陈文案 |
| `site_digest_lookup` | 站点内容检索 | `site_digest_lookup` | 站点内容检索 |
| `notify_admin` | 生成通知 | `notify_admin` | 生成通知 |

- 两套工具集**交集恰为** `notify_admin` + `site_digest_lookup`（自测 [2] 精确断言），
  即审核专属取证工具与策展专属编排工具**互不越界**。
- 每个工具结构均为 `type=function` 且含 `name/description/parameters`（自测 [2] 校验）。
- `notify_admin` **只生成待采纳文案，不实际发送**；`hash_blacklist` 只比对待采纳标记。
- 未知工具安全兜底：返回 `{ok:false, error:'未知工具', name:…, ms:…}`（自测 [3]）。

---

## 5. 结果解析（可解释性底座）

### 5.1 审核（`ai_agent_parse_moderation_final`，`:923`）

```
{ "verdict": "approved|rejected|manual", "confidence": 0..1, "reasons": ["…"], "notes": "…" }
```

兜底与归一（自测 [5] 全覆盖）：无法解析 → `manual`/`confidence=0` 且附兜底理由；
`verdict` 大小写归一；非法值 → `manual`；`confidence` 上下溢钳制到 `[0,1]`；
`reasons` 上限 5 条；`reason` 单数自动回落到数组。

### 5.2 策展（`ai_agent_parse_curation_final`，`:973`）

```
{ "theme": "本期主题",
  "plan": [ { "submission_id": 1, "title": "…", "suggested_tags": ["…"],
              "copy": "展陈文案", "score": 85, "slot": 1 } ],
  "notes": "编排思路" }
```

兜底（自测 [6]）：无法解析 → `theme` 为非空字符串「策展方案解析失败」、`plan=[]`（**绝不抛异常**）；
`theme` 缺省回落「本期推荐」。

---

## 6. 端点、鉴权与合规

### 6.1 端点（`api/admin/ai_agent.php`，99 行）

| 环节 | 实现 | 证据 |
| --- | --- | --- |
| 模块权限 | `api/config.php:51` `'ai_agent.php' => 'review'` | `git diff api/config.php` |
| 守卫顺序 | `sse_boot → sse_require_admin → sse_verify_csrf → session_write_close → sse_ratelimit_guard('ai_agent',6,60)` | 自测 [10.3] |
| 参数 | `{action:'moderation', id}` / `{action:'curation', ids:number[]}` | 自测 [10] 契约扫描 |
| 入参清洗 | `ids` 兼容数组 / 逗号串 / JSON 串，去重后 `array_slice(…,0,12)` | `ai_agent.php:73-92` |
| 审计 | 每次调用 `admin_log('ai_agent', …)` | `ai_agent.php:69 / :94` |
| 错误语义 | 一律走 `sse_fail()`（**`json_error()` 禁用**，否则 JSON 会拼进 SSE 流尾被当坏帧 → 一直转圈） | 文件头注释 |

限流 6 次/分钟/管理员：Agent 一轮最多 3 次上游 + N 次工具，成本高于单次文案生成。

### 6.2 安全与合规

| 风险 | 措施 | 证据 |
| --- | --- | --- |
| LLM06 过度代理 | 库内**只读**：源码无 `INSERT/UPDATE/DELETE/REPLACE/TRUNCATE`；所有写库动作仅产出"建议"，须人工在后台采纳 | 自测 [9.2] |
| LLM01 提示注入 | 工具返回经 `ai_guard_wrap(…, '工具返回数据')` 包裹；外链/图片内容按不可信数据处理；提示词要求"无法确认安全一律 manual" | `ai_agent_lib.php:882`、`:1006` |
| LLM07 信息泄露 | 异常经 `ai_usage_err_code()` 归类，不给管理员看原始报错 | `ai_agent.php` 头注 |
| 越权 | `admin_gate()` 仅放行 `admin/super_admin`；**观察者(observer) 访问即 403**，故前端策展入口须对 observer 隐藏 | `api/config.php:100-122`、`:305-307` |
| 工具越界 | Agent 工具库**不 require** chatbot 的 `ai_tools_lib.php`，两套工具隔离 | 自测 [9.3]、[10.1] |

---

## 7. 前端接线

### 7.1 端点辅助（`frontend/src/api/admin.js`，+18 行）

只导出「路径 + 请求体构造」，**不**封装为 Promise 方法：

```js
aiAgentPath: '/admin/ai_agent.php',
buildModerationBody(id) { return { action: 'moderation', id: Number(id) || 0 } },
buildCurationBody(ids)  { const list =…; return { action: 'curation', ids: list } }
```

> **关键约束**：该端点是 SSE 流式，必须由视图层用 `streamAiRequest(path, body, opts)` 消费。
> 切勿用 `post()/request()` —— 它们内部 `await res.json()` 会把整个事件流当 JSON 一次性吞掉。

### 7.2 视图（`AdminReviewView.vue`）

| 能力 | 落点 |
| --- | --- |
| 消费 SSE | `streamAiRequest(adminApi.aiAgentPath, …)`，回调 `onThinking/onToolCall/onDone`（`:933` 审核、`:1053` 策展） |
| 时间线 | `<AiThinkingTrace :steps="…" :active="…" />`（审核 `:360`、策展 `:479`） |
| 审核建议面板 | dialog 渲染 `verdict/confidence/reasons/notes`，**仅建议不改库**（`:323-353`） |
| 策展方案卡片 | dialog 渲染 `theme` / `plan` 按 `slot` 升序 / `notes` / 统计脚注 / 免责声明（`:473-521`） |
| 选择上限 12 | `onSelectionChange` 过滤可策展行，超 `CURATION_MAX` 时 `ElMessage.warning` + 受控反选（`:987-1003`） |
| 桌面入口 | ID 列前 `type="selection"` 列 + 工具栏「AI 策展」按钮（`:48-53`、`:71-75`） |
| 移动端入口 | 卡片 `.mob-pick` 按钮，与表格勾选双向同步（`:165-170`、`toggleCurationPick`） |
| observer 隐藏 | 以上三处入口均 `v-if="!auth.isObserver"` |
| 失败判定 | 仅当 `!res.ok && !curationResult.value`（模型解析兜底不算失败） |
| 卸载清理 | `onBeforeUnmount` 同时 `cancel()` 审核流与策展流 |

策展状态块：`selectedIds/curationRunning/curationSteps/curationResult/curationStats/activeCurationStream/curationDialogVisible/reviewTableRef/curationStepSeq`（`:611-619`）。

### 7.3 设计决策

- **策展"采纳"本期仅只读建议**：不新增后端写库端点；方案须管理员在列表中人工通过上架
  （与后端 LLM06 口径一致，前后端互补）。
- **工具调用可视化（P1-2）零成本增量**：`AiToolCallChip` 仅渲染后端人话 `label`，**
  不回显工具原始输出**（OWASP LLM01）；后续 P1-2 可直接复用现成的 `tool_call` 帧与 `steps` 结构。

---

## 8. 验证与证据

### 8.1 专项自测（CLI-only：不连库、不发网络、不起服务）

```powershell
D:\php82\php.exe scripts\ai_agent_selftest.php
```

**通过 73 项，失败 0 项**，`EXIT=0`。

| 组 | 覆盖 | 关键断言 |
| --- | --- | --- |
| [1] 常量契约 | `AI_AGENT_MAX_ROUNDS` / `AI_AGENT_TOOL_MAX_CHARS` | 值为 3 / 2400 |
| [2] 工具集定义 | 两套各 6 个、结构完整、交集精确、无重名 | 交集 = `notify_admin`+`site_digest_lookup` |
| [3] 工具调度兜底 | 未知工具 | `{ok:false,error:'未知工具',name,ms}` |
| [4] 工具结果文本与摘要行 | 序列化 / 超长截断 / 10 个工具标签 / 回落话术 | `mb_strlen ≤ TOOL_MAX_CHARS+1` |
| [5] 审核结果解析 | 合法/兜底/大小写/非法值/钳制/上限/单数回落 | verdict、confidence 边界 |
| [6] 策展结果解析 | 合法/兜底/缺省 | 兜底 `plan=[]` 且不抛异常 |
| [7] SSE 发射器 | null 静默、闭包/字符串 emitter 捕获 | 事件名与数据体 |
| [8] 系统提示词契约 | 两套提示词关键词与"禁止自动执行" | verdict/confidence/reasons/theme/plan |
| [9] 源码契约扫描 | 事件白名单、无写库 SQL、工具库隔离 | 无非法事件、无写库、未 require `ai_tools_lib.php` |
| [10] 管理端点契约扫描 | 依赖 / 守卫齐全 / 守卫顺序 | `strpos` 断点顺序校验 |

> 首行 `SQLSTATE[HY000] [2002] … 目标计算机积极拒绝` 为 `MODERATION_SCHEMA` 探测阶段的
> 已知告警（本机 `MySQL80` 未启动），**不影响纯函数与源码扫描的判定结果**，退出码仍为 0。

### 8.2 前端静态检查与构建

```powershell
# 静态检查（cwd: frontend）
npx eslint src/views/admin/AdminReviewView.vue src/api/admin.js      # → exit 0，无输出

# 生产构建（cwd: frontend）
npx vite build                                                       # → exit 0
#   dist/assets/AdminReviewView-*.js   27.86 kB │ gzip 9.55 kB
#   dist/assets/AdminReviewView-*.css  11.77 kB │ gzip 2.40 kB
#   ✓ built in 29.89s
```

### 8.3 回归影响面

| 文件 | 结论 |
| --- | --- |
| `api/sse_stream_lib.php` | **未改动**（W2 冻结契约零漂移） |
| `api/chatbot_stream.php` | **未改动** |
| `api/ai_tools_lib.php` | **未改动**（工具库隔离） |
| `api/ai_provider_lib.php` / `api/ai_usage_lib.php` | **未改动**（仅被复用） |
| `api/chatbot.php` | 既有未提交改动（RAG / 多供应商相关，**与本轮 Agent 无关**，见 §10） |

---

## 9. 验收口径对照

| 方案验收要求 | 落地证据 |
| --- | --- |
| 审核 Agent 给出可解释建议（结论 + 理由） | `verdict/confidence/reasons[]/notes` 结构化输出（§5.1）；前端建议面板（§7.2） |
| 策展 Agent 生成可采纳方案 | `{theme, plan[{slot,title,copy,score,suggested_tags}], notes}`（§5.2）；方案卡片（§7.2） |
| Agent 具备工具调用能力 | 两套各 6 个工具 + `tool_call` 流式帧 + `AiThinkingTrace` 时间线（§4、§7.2） |
| 不越权、不代管理员改库 | 库内零写库 SQL + 建议需人工采纳 + observer 403（§6.2） |
| 契约不漂移 | 恒 6 事件、复用 `streamAiRequest`、`sse_stream_lib` 未改（§2.2、§8.3） |
| 有自测守护 | `scripts/ai_agent_selftest.php` 73 项全绿（§8.1） |

---

## 10. 交付物与回滚

### 10.1 交付物

| 文件 | 说明 |
| --- | --- |
| `api/ai_agent_lib.php` | **新增**（1195 行）：Agent 循环 / 工具集 / 解析 / 提示词 / 流式入口 |
| `api/admin/ai_agent.php` | **新增**（99 行）：传输层端点（守卫 + 入参 + 分发 + 审计） |
| `api/config.php` | 修改（+1 行）：`ai_agent.php → review` 模块映射 |
| `scripts/ai_agent_selftest.php` | **新增**：73 项断言 |
| `frontend/src/api/admin.js` | 修改（+18 行）：端点路径 + 请求体构造 |
| `frontend/src/views/admin/AdminReviewView.vue` | 修改（+547 行）：审核 Agent 接线 + 策展 Agent 入口与卡片 |
| `output/W5-P0-3-P0-4Agent审核与策展进展.md` | 本文 |

> 本轮前端改动规模：`git diff --stat` = `frontend/src/api/admin.js | 18 +`、`AdminReviewView.vue | 547 ++`。
> 后端 3 个文件（2 新增 + 1 修改）中，两个新增文件尚未 `git add`。

### 10.2 回滚

| 层次 | 操作 | 影响面 |
| --- | --- | --- |
| 前端（最小） | 回滚 `AdminReviewView.vue` / `admin.js` | 后台恢复为纯人工审核，无 Agent 入口（后端端点仍在但不被调用） |
| 后端单点 | `git checkout -- api/config.php` 并删除 `api/admin/ai_agent.php` | 端点不可达（模块映射移除后守卫直接 403） |
| 代码级 | `git checkout -- api/config.php` 并删除两个新文件 | 完全退回改动前行为 |
| 配置级 | 不配 AI 密钥 → 端点发 `error not_configured` + `done ok:false`，前端提示"AI 未配置" | 无副作用 |

> 生产同步顺序沿用既定约定：**先 PHP 后前端**；同步前保留回滚点（上一轮回滚点：Git 旧 HEAD `d3a16e1`）。

---

## 11. 未决与后续

| 项 | 说明 |
| --- | --- |
| P1-2 工具调用可视化 | 复用现成 `tool_call` 帧与 `steps` 结构，零后端改动即可增强 |
| P0-11 可解释性 | `reasons[]` / `notes` / 时间线已就绪，可补"证据来源"折叠展示 |
| 端到端联调 | 需本机 `MySQL80` 启动后，登录后台对真实投稿跑一次审核 / 策展，核对 `ai_usage` 中 `scene=agent_step/tool_call` 记录（与 P0-1 断网演练同一阻塞点） |
| 提交 | 后端 Agent 与前端改动均待提交（`git status`：` M api/config.php`、`?? api/ai_agent_lib.php`、`?? api/admin/ai_agent.php`、`?? scripts/ai_agent_selftest.php`、` M frontend/src/api/admin.js`、` M frontend/src/views/admin/AdminReviewView.vue`） |
