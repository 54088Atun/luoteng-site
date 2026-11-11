# RULES.md — 编码规范与禁止项

> 前一半是陆筒工作室的实际约定，后一半是通用铁律。AI 违反后一半 = 返工。

## 一、项目规范

### 命名

- 前端页面 / 组件：`PascalCase.vue`，后台页放 `views/admin/`，组件放 `components/`（含 `admin/`、`games/` 子域）
- 组合式逻辑：`useXxx.js`（已有 TS 的写 `useXxx.ts`），状态放 `stores/xxx.ts`
- PHP 接口：`蛇形_下划线.php`（`chatbot_stream.php`）；共享库 `xxx_lib.php`（`ai_usage_lib.php`）
- JS 变量 / 函数 camelCase；类型与组件 PascalCase；常量 UPPER_SNAKE
- 布尔值用 `is / has / should / can` 开头
- 扩展名按仓库实际文件写，不要凭记忆：`stores/auth` 是 `.ts` 不是 `.js`（文档曾写错）

### 代码风格

- 注释写"为什么"，不写"是什么"；中文，陈述式，不用设问式小标题
- 注释里不要 Markdown 加粗、横幅分隔符 `=====`、AI 腔套话（仓库有专门提交清理过这类残留）
- 单文件 ≤ 300 行；超了先拆。长驻服务 / 游戏引擎这类天然聚合的文件，在文件头说明理由
- 前端统一 `<script setup>`；新增 AI 相关代码写 `.ts`，不为了"统一"把存量 `.js` 全量重写
- 不写 `any`，不用 `@ts-ignore` / 类型断言骗过 `vue-tsc`
- 前台样式优先设计令牌（CSS 变量）与 Tailwind；禁止在前台页面里 import Element Plus
- 动效改动要跑 `node scripts/css-animation-lint.js`

### 错误处理

- PHP 对外失败统一 `json_out(['ok'=>false,'msg'=>...], code)` 或 `json_response(false, null, msg, code)`
- 内部异常走 `safe_error($logMsg, $userMsg)`：日志留因，对外只给"服务器内部错误"，不吐堆栈与路径
- 新接口优先 `{success, data, message}`；存量 `{ok, msg}` 不动——前端 `useApi` 两种都兼容，别为了统一去批量改旧接口
- **SSE 已发出 `text/event-stream` 之后，禁止 `json_out()` 或直接 echo 普通文本**；错误用 `chat_stream_send('error', ...)` 或收尾 `done` 帧
- 前端错误必须走 `stores/toast` + `ToastHost`，禁止原生 `alert`
- 禁止空 catch：至少 `console.error` + 用户可见提示

### 测试与自测

- 改 AI 链路：`php scripts/ai_contract_selftest.php`、`sse_stream_selftest.php` 必跑
- 改推理节点路由 / 熔断：`php scripts/ai_provider_selftest.php`
- 改客户端 IP / 限流：`php scripts/client_ip_selftest.php`
- 改识图：`php scripts/vision_probe.php`，至少一家 PASS（HTTP 200 不算证据）
- 改 OCR 预筛：`image_prescreen_selftest.php` + `ocr_prescreen_worker.php --apply` 干跑
- 每个 bug 修复补一条可复跑的回归断言（自测脚本或验收步骤），别只靠"我手点了一下"

### 安全红线（违反即阻断）

1. 密钥 / 密码不入 Git：只写 `*.local.php` / `.env`，提交前 `git status` 确认
2. 前端 `.env` 不放服务端机密：`VITE_` 前缀的变量全部进浏览器
3. 取客户端 IP 只用 `client_ip()`（`lib/client_ip.php`），**禁止直读 `REMOTE_ADDR`**：接 CDN 后它是回源 IP，限流会全员误伤
4. 所有写接口校验 CSRF；后台接口必须过 `require_admin()` / `require_backend()` / `require_super_admin()`
5. 权限判断放后端，前端隐藏按钮不算权限
6. AI 生成的文案必须挂「由 AI 生成」标识（`AiGeneratedBadge.vue`），后台记录 `ai_assisted` 以便追溯
7. `ai_usage` 只记指标（tokens / 耗时 / 命中），**不落对话正文**
8. 推理 `endpoint` 必须是厂商原生域名，不接中转；不关闭 `sslVerify`

### 数据库

- 表结构变更只能**新增** `sql/` 脚本（命名带主题，如 `add_visit_logs.sql`）；不改历史脚本，不手改线上表
- 一律 PDO 预处理，禁止字符串拼接 SQL
- 长驻进程（`ws/`）不要自己 `new PDO` 绕过 `config.php` 的 `db()`：它已做探活重连，绕过去就会踩 `2006 gone away`

### 跨端契约（最容易炸的地方）

- SSE 六帧冻结：`meta` / `thinking` / `tool_call` / `delta` / `error` / `done`
- `done` 帧字段（`ok`、`fallback`、`sources`、`ui`）任一处改动，后端 `chatbot_stream.php` 与前端 `useAi.js` + `stores/aiSession.ts` 必须同一次改动里同步
- 前端对未知事件一律忽略（老前端遇新事件不能崩），解析集中在 `useAi.js`，不在各页面各写一份
- 工具定义只有一份，两处暴露（`api/tools.php` + `mcp/`），改完跑漂移校验

---

## 二、通用铁律

### 必须做

1. **一次只改一个模块**，给 diff，不整文件重写
2. 每步改完附**验证命令**（前端 `type-check` + `lint`，后端对应 selftest），等结果再继续
3. 拿不准的标 `[需确认]`，不自行假设业务口径
4. 新增接口 / 字段顺手补文档：`output/API接口文档.md` 由 `node scripts/gen_api_doc.js` 生成
5. 改动前先说清"为什么这么改"，一句就够

### 禁止做

1. 不升级依赖、不新增库（前端没 axios / lodash，请求走原生 `fetch`；后端只 Workerman 一个依赖）
2. 不顺手重构无关代码
3. 不删看不懂的代码，先问
4. 不写 `// TODO` 糊弄完就声称完成
5. 测试 / 自测没跑就说"已完成"
6. 不生成超长单文件（>300 行先拆）
7. 不把密钥、token、真实用户数据写进代码、日志、截图
8. 不在服务器上构建前端，不提交 `dist/`、`vendor/`、`node_modules/`
9. 不为"看起来更现代"引入框架 / ORM / 状态库
10. 不擅自改 `/privacy` 承诺的保存期限文案——它和计划任务一一对应

### 提交规范

```
<type>(<scope>): <做了什么>

为什么这么改：<一句话原因>
影响范围：<模块 / 接口 / 是否动契约>
```

- type：`feat` / `fix` / `refactor` / `docs` / `chore` / `test`
- scope 用真实目录或子系统：`api` / `frontend` / `ai` / `mj-ws` / `admin` / `sql` / `deploy` / `docs`
- 参考仓库既有风格：`fix(mj-ws): 修复 join_room 因数据库连接失效报 500（长驻进程 PDO 探活重连）`
