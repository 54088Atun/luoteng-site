const fs = require('fs');
const path = require('path');

// 基于脚本所在目录定位仓库路径，仓库克隆到任意目录均可直接运行
const REPO_ROOT = path.resolve(__dirname, '..');
const API_DIR = path.join(REPO_ROOT, 'api');
const OUTPUT = path.join(REPO_ROOT, 'output', 'API接口文档.md');

function walk(dir, prefix = '') {
  const items = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      items.push(...walk(full, path.posix.join(prefix, entry.name)));
    } else if (entry.name.endsWith('.php')) {
      items.push({ full, route: path.posix.join(prefix, entry.name) });
    }
  }
  return items;
}

function inferMethods(content) {
  const methods = new Set();
  if (/\$_SERVER\['REQUEST_METHOD'\]/.test(content)) {
    if (/===\s*['"]GET['"]/.test(content)) methods.add('GET');
    if (/===\s*['"]POST['"]/.test(content)) methods.add('POST');
    if (/===\s*['"]PUT['"]/.test(content)) methods.add('PUT');
    if (/===\s*['"]DELETE['"]/.test(content)) methods.add('DELETE');
  } else {
    if (/\$_GET/.test(content)) methods.add('GET');
    if (/\$_POST|get_post\(\)/.test(content)) methods.add('POST');
  }
  if (methods.size === 0) methods.add('GET');
  return Array.from(methods);
}

function inferAuth(content) {
  const auth = [];
  if (/require_super_admin\(\)/.test(content)) auth.push('super_admin');
  else if (/require_admin\(\)/.test(content)) auth.push('admin');
  else if (/require_backend\(\)/.test(content)) auth.push('backend(observer+)');
  // SSE 端点无法用 json_out 收尾，鉴权/CSRF/限流都改走 sse_* 包装（见 sse_stream_lib.php）。
  // sse_require_admin(true) 显式放行观察者只读；不传参仍从 admin 起；sse_require_login 仅要求登录。
  else if (/sse_require_admin\(\s*true\s*\)|admin_gate\(\s*true\s*\)/.test(content)) auth.push('backend(observer+)');
  else if (/sse_require_admin\(|admin_gate\(/.test(content)) auth.push('admin');
  else if (/sse_require_login\(/.test(content)) auth.push('login');
  if (/verify_csrf\(\)|sse_verify_csrf\(\)/.test(content)) auth.push('CSRF');
  if (/ratelimit\(|sse_ratelimit_guard\(/.test(content)) auth.push('RateLimit');
  return auth.length ? auth.join(' / ') : 'public';
}

function extractTopComment(content) {
  const m = content.match(/\/\*\*([\s\S]*?)\*\//);
  if (!m) return '';
  const lines = m[1].split('\n').map(l => l.replace(/^\s*\*\s?/, '').trim());
  // 只取第一段（首个空行或首个「请求元信息」行之前），
  // 避免把整段设计论证拼成一行塞进接口表的单元格
  const meta = /^((POST|GET|PUT|PATCH|DELETE)\s+\/api\/|参数[:：]|响应[:：]|公开接口|需要登录|仅管理员|权限[:：])/;
  const para = [];
  for (const line of lines) {
    if (!line) {
      if (para.length) break;
      continue;
    }
    if (line.startsWith('@')) break;
    if (para.length && meta.test(line)) break;
    para.push(line);
  }
  return para.join(' ').replace(/\s+/g, ' ').slice(0, 120);
}

function extractParams(content) {
  const params = new Set();
  const getters = [
    /\$_GET\['([^']+)'\]/g,
    /\$_POST\['([^']+)'\]/g,
    /\$data\['([^']+)'\]/g,
    /\$data\["([^"]+)"\]/g,
  ];
  for (const re of getters) {
    let mm;
    while ((mm = re.exec(content)) !== null) {
      params.add(mm[1]);
    }
  }
  return Array.from(params).slice(0, 20);
}

/**
 * 判断是否为「内部工具库」（非 HTTP 接口）。
 *
 * 这类文件只定义函数供其他接口 require，直接访问不会返回业务响应；
 * 早期版本把它们一并列入接口表，导致文档出现 `GET /api/moderation_lib`
 * 这类并不存在的接口（方法、参数均是从函数体里误提取的）。
 * 命名约定：*_lib.php、helpers.php、config.php、db_config*.php。
 */
function isLibrary(route) {
  const base = path.posix.basename(route);
  return /_lib\.php$/.test(base)
    || base === 'helpers.php'
    || base === 'config.php'
    || /^db_config.*\.php$/.test(base);
}

const allFiles = walk(API_DIR);
const libFiles = allFiles.filter(f => isLibrary(f.route));
const endpointFiles = allFiles.filter(f => !isLibrary(f.route));

const rows = endpointFiles.map(({ full, route }) => {
  const content = fs.readFileSync(full, 'utf-8');
  return {
    route: '/api/' + route.replace(/\.php$/, ''),
    methods: inferMethods(content),
    auth: inferAuth(content),
    desc: extractTopComment(content) || route,
    params: extractParams(content),
    file: route
  };
}).sort((a, b) => a.route.localeCompare(b.route));

const lines = [
  '# luoteng.top API 接口文档',
  '',
  '> 自动生成于 ' + new Date().toLocaleString('zh-CN') + '，共 ' + rows.length + ' 个接口'
    + (libFiles.length ? '、' + libFiles.length + ' 个内部工具库' : '') + '。',
  '> 基础路径：`/api`，响应格式逐步统一为 `{ success, data, message }`，旧格式保留 `ok/msg`。',
  '',
  '## 目录',
  '',
  '- [公共接口](#公共接口)',
  '- [需登录](#需登录)',
  '- [管理后台](#管理后台)',
  '- [麻将子系统](#麻将子系统)',
  '- [内部工具库（非 HTTP 接口）](#内部工具库非-http-接口)',
  '- [AI 流式接口契约（W2 冻结）](#ai-流式接口契约w2-冻结)',
  '',
  '## 公共接口',
  '',
  '| 接口 | 方法 | 参数 | 说明 |',
  '| --- | --- | --- | --- |',
];

function pushTable(rows, authFilter) {
  const filtered = rows.filter(r => authFilter(r.auth));
  for (const r of filtered) {
    const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
    lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${params} | ${r.desc} |`);
  }
  if (filtered.length === 0) lines.push('| - | - | - | 暂无 |');
}

pushTable(rows, auth => auth === 'public');
lines.push('');
lines.push('## 需登录');
lines.push('');
lines.push('| 接口 | 方法 | 权限 | 参数 | 说明 |');
lines.push('| --- | --- | --- | --- | --- |');
const loggedIn = rows.filter(r => r.auth !== 'public' && !r.auth.includes('admin') && !r.auth.includes('backend'));
for (const r of loggedIn) {
  const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
  lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${r.auth} | ${params} | ${r.desc} |`);
}
if (loggedIn.length === 0) lines.push('| - | - | - | - | 暂无 |');

lines.push('');
lines.push('## 管理后台');
lines.push('');
lines.push('| 接口 | 方法 | 权限 | 参数 | 说明 |');
lines.push('| --- | --- | --- | --- | --- |');
const admin = rows.filter(r => r.auth.includes('admin') || r.auth.includes('backend'));
for (const r of admin) {
  const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
  lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${r.auth} | ${params} | ${r.desc} |`);
}
if (admin.length === 0) lines.push('| - | - | - | - | 暂无 |');

lines.push('');
lines.push('## 麻将子系统');
lines.push('');
lines.push('| 接口 | 方法 | 权限 | 参数 | 说明 |');
lines.push('| --- | --- | --- | --- | --- |');
const mj = rows.filter(r => r.route.startsWith('/api/mj/'));
for (const r of mj) {
  const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
  lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${r.auth} | ${params} | ${r.desc} |`);
}
if (mj.length === 0) lines.push('| - | - | - | - | 暂无 |');

lines.push('');
lines.push('## 内部工具库（非 HTTP 接口）');
lines.push('');
lines.push('以下文件只定义函数供接口 `require`，不直接对外提供 HTTP 响应，故不列入上方接口表。');
lines.push('');
lines.push('| 文件 | 说明 |');
lines.push('| --- | --- |');
for (const lf of libFiles) {
  const content = fs.readFileSync(lf.full, 'utf-8');
  const desc = extractTopComment(content) || lf.route;
  lines.push(`| \`/api/${lf.route}\` | ${desc} |`);
}
if (libFiles.length === 0) lines.push('| - | 暂无 |');

lines.push('');
lines.push('## 通用约定');
lines.push('');
lines.push('- 所有写接口需携带 `Content-Type: application/json`。');
lines.push('- 管理员操作需同时满足登录态 + `X-CSRF-Token` Header（文件上传除外）。');
lines.push('- 麻将子系统额外使用 `Authorization: Bearer <mj_jwt>`。');
lines.push('- 文件上传使用 `multipart/form-data`，字段中携带 `csrf_token`。');
lines.push('');

/* ------------------------------------------------------------------ */
/* 冻结章节：AI 流式接口契约（W2）                                       */
/* ------------------------------------------------------------------ */
/**
 * 本段是**手工维护的契约冻结段**，内容不来自接口扫描，重跑生成器也不会丢失。
 *
 * 为什么必须冻结：前端（useAi 的 SSE 读取、AiStreamText / AiThinkingTrace /
 * AiToolCallChip 组件）与后端（api/chatbot_stream.php、api/ai_tools_lib.php）
 * 是靠这份帧结构对话的，一旦某侧单方面改名/加字段，线上表现为「一直转圈」或
 * 静默丢内容，排查成本极高。
 *
 * 修改规则（三者必须同时改，保持一致）：
 *   1. 本段；
 *   2. api/chatbot_stream.php 顶部「SSE 事件契约」注释；
 *   3. api/ai_tools_lib.php 的 ai_tools_definitions()。
 * 同时更新下面的 FROZEN_VERSION 为本次提交短 hash。
 */
const FROZEN_VERSION = '4c6a5cc';

const frozen = [
  '## AI 流式接口契约（W2 冻结）',
  '',
  '> 本段为手工维护的契约冻结段，不随接口扫描结果变化。',
  '> 冻结基线：`' + FROZEN_VERSION + '`。改动 SSE 帧结构、done 帧字段或工具清单的提交，',
  '> 必须同步修改本段、`api/chatbot_stream.php` 顶部契约注释、`api/ai_tools_lib.php` 的工具定义，三者保持一致。',
  '',
  '### 1. 端点',
  '',
  '`POST /api/chatbot_stream.php` —— AI 智能客服流式版（与非流式 `POST /api/chatbot.php` 共用同一份系统提示词与 FAQ 兜底）。',
  '',
  '| 项 | 值 |',
  '| --- | --- |',
  '| 方法 | `POST`；其他方法返回 `method_not_allowed` |',
  '| 鉴权 | 公开，无需登录（密钥不暴露给前端） |',
  '| 限流 | 每 60 秒 10 次；命中返回 `Retry-After` 响应头与 `rate_limited` 帧 |',
  '| 请求体 | JSON：`message`（必填，1~500 字）、`history`（可选数组，取最近 12 条 = 6 轮） |',
  '| 响应头 | `Content-Type: text/event-stream; charset=utf-8`、`Cache-Control: no-cache, no-store, must-revalidate`、`Connection: keep-alive`、`X-Accel-Buffering: no` |',
  '',
  '### 2. 帧格式',
  '',
  '所有帧统一为 `event: <名>` + 换行 + `data: <JSON>` + 空行。',
  'JSON 以 UTF-8 原样编码（不转义中文、不转义斜杠），故 `data` 行内不含裸换行。',
  '',
  '### 3. 事件类型',
  '',
  '| event | 时机 | 字段 |',
  '| --- | --- | --- |',
  '| `meta` | 连接建立后的首帧，有且仅一帧 | `stream:true`；`configured:bool`（上游密钥是否就绪） |',
  '| `thinking` | 思考态，可 0~多次 | `phase`：`analyze` \\| `tool` \\| `answer`；`text:string`（给访客看的一句话） |',
  '| `tool_call` | 每次工具执行后 | `name:string`、`label:string`（已本地化的说明，如「搜索作品：治愈」）、`ok:bool`、`ms:int` |',
  '| `delta` | 正文增量，可多次 | `text:string`（增量片段，前端按序累加，不可当作完整句） |',
  '| `error` | 出错时，可选 | `code:string`、`msg:string`、`retry_after?:int`（仅 `rate_limited`） |',
  '| `done` | **必定是最后一帧** | 见第 4 节 |',
  '',
  '保活帧：长时间无内容时服务端发送 SSE 注释帧 `: ping`，前端解析器应直接忽略。',
  '',
  '### 4. 收尾序列与 done 的三种形态',
  '',
  '统一收尾序列（成功、降级、失败均适用）：`...业务帧...` → `[error（可选）]` → `done`（必有，最后一帧）。',
  '前端只需一套解析逻辑，不必区分「限流 / 未配置密钥 / 上游故障」。',
  '',
  '| 场景 | 是否发 error | done 字段 |',
  '| --- | --- | --- |',
  '| 正常回答 | 否 | `ok:true`、`fallback:false`、`model`、`rounds`、`tool_calls`、`reply_chars`、`prompt_tokens`、`reply_tokens`、`cached_tokens`、`sources`、`ui` |',
  '| 未配置上游密钥（FAQ 兜底） | 否 | `ok:true`、`fallback:true`、`configured:false`、`tool_calls:0` |',
  '| 上游未产出正文（FAQ 兜底） | 否 | `ok:true`、`fallback:true`、`model`、`rounds`、`tool_calls` 等 |',
  '| 参数 / 限流 / 服务异常 | 是 | `ok:false`、`fallback:true`（`rate_limited` 额外带 `retry_after`） |',
  '',
  '字段口径：',
  '',
  '- `fallback`：本次回答是否走了 FAQ 兜底；前端据此决定不挂「AI 生成」标记。',
  '- `model`：实际服务模型；取不到时为空串。',
  '- `rounds`：上游往返轮数（含工具轮），上限 `CHAT_STREAM_MAX_ROUNDS = 3`。',
  '- `tool_calls`：本次实际执行的工具次数。',
  '- `reply_chars`：正文总字符数（UTF-8）。',
  '- `prompt_tokens` / `reply_tokens` / `cached_tokens`：仅取上游 usage，**取不到为 `null`，不做估算**。',
  '- `sources`：本次回答的**依据**（工具命中的作品 / 公告），数组；无依据时为 `[]`。前端据此渲染检索溯源（P0-7），只含标题级字段，不回显工具正文。',
  '- `ui`：**生成式 UI 块**（P1-11），数组；无内容时为 `[]`。元素形如 `{ type, title, items }`，`type` 白名单为 `artwork_cards` / `ranking_list` / `announcement_list`，由后端 `api/ai_tools_lib.php` 的 `ai_tool_ui_blocks()` 从**工具结果**转换而来。前端**只按白名单 type 渲染**（组件 `AiUiBlocks.vue`），未知 type 一律忽略；只含已公开的标题级字段（标题 / 分类 / 标签 / 热度 / 站内链接），不含正文与用户隐私。',
  '',
  '### 5. 错误码',
  '',
  '| code | 触发条件 | 可重试 |',
  '| --- | --- | --- |',
  '| `method_not_allowed` | 非 POST 请求 | 否 |',
  '| `rate_limited` | 命中限流（带 `retry_after`，单位秒） | 是，等 `retry_after` 秒 |',
  '| `empty_message` | `message` 为空 | 否 |',
  '| `message_too_long` | `message` 超过 500 字 | 否 |',
  '| `server_error` | 服务端异常或致命错误（shutdown 守卫补发） | 是 |',
  '| 其余 | `ai_usage_err_code()` 归一后的上游 / 网络类错误码 | 是 |',
  '',
  '约定：只返回稳定错误码与一句话文案，绝不透传上游原始报错（OWASP LLM07）。',
  '已经流出去的正文无法收回，前端应保留已显示内容并追加兜底提示。',
  '',
  '### 6. 工具调用契约',
  '',
  '工具定义见 `api/ai_tools_lib.php` 的 `ai_tools_definitions()`，与上游请求的 `tools` 字段同构（OpenAI 兼容 function calling）。',
  '',
  '| 工具名 | 用途 | 入参 | 必填 |',
  '| --- | --- | --- | --- |',
  '| `search_artworks` | 按关键词 / 分类 / 标签检索已发布作品 | `keyword`、`category`、`tag`、`limit`（默认 6，上限 20） | 无 |',
  '| `get_artwork_detail` | 取单件作品详情 | `id`（正整数） | `id` |',
  '| `list_rankings` | 取榜单：`type=game` 当月分数榜（需 `key`）/ `type=artwork` 热度榜 | `type`（`game` \\| `artwork`）、`key`、`month`（YYYY-MM）、`limit` | `type` |',
  '| `get_announcements` | 取站点生效公告 | `limit`（默认 5，上限 20） | 无 |',
  '| `check_mahjong_room_status` | 查麻将房间状态（仅登录用户，仅返回聚合信息） | `room_id` | `room_id` |',
  '',
  '调度入口 `ai_tools_dispatch(string $name, array $args, array $ctx = [])` 返回结构固定如下：',
  '',
  '| 字段 | 类型 | 说明 |',
  '| --- | --- | --- |',
  '| `ok` | bool | 工具是否成功；失败不抛异常 |',
  '| `name` | string | 工具名（回显） |',
  '| `args` | array | 实际生效参数（已钳制后的值） |',
  '| `ms` | int | 执行耗时（毫秒） |',
  '| `count` | int | 返回条目数 |',
  '| `payload` | array | 结构化结果 |',
  '| `error` | string | 失败原因（成功为空串） |',
  '| `truncated` | bool | 结果是否因超限被截断 |',
  '',
  '硬约束：',
  '',
  '- 本函数绝不抛异常：任何失败都以 `ok=false` + `error` 返回，对话照常继续。',
  '- 模型给出的参数视为不可信：逐项白名单取值 + 类型钳制；工具名走 `ai_tools_names()` 白名单。',
  '- 单次结果文本上限 `AI_TOOL_MAX_CHARS = 2200` 字符，超出即截断并置 `truncated=true`。',
  '- 工具返回文本按「不可信数据」经 `ai_guard_wrap()` 包裹后才进入上下文（OWASP LLM01）。',
  '- 数据边界：只读「访客不登录即可见」的公开内容；禁止读取 users 隐私字段、投稿与评论正文、用户级明细、各类日志与凭据。',
  '- 相关上限：`AI_TOOL_DEFAULT_ITEMS = 6`、`AI_TOOL_MAX_ITEMS = 20`、`AI_TOOL_TEXT_LIMIT = 180`。',
  '',
  '### 7. 前端消费要点',
  '',
  '- 使用独立 `fetch` + `ReadableStream` 读取，不用 `EventSource`（需 POST 且携带 `history`）。',
  '- `done.fallback === true` 时不挂 AI 生成标记（该文案来自 FAQ 兜底，并非模型生成）。',
  '- 收到 `error` 帧先展示 `msg`（`rate_limited` 可用 `retry_after` 做倒计时），收到 `done` 后关闭流。',
  '',
  '### 8. 契约自测',
  '',
  '```bash',
  'curl -N -X POST https://<host>/api/chatbot_stream.php \\',
  '  -H "Content-Type: application/json" \\',
  '  -d \'{"message":"最近有什么作品"}\'',
  '```',
  '',
  '期望帧序：`meta` →（`thinking` / `tool_call` / `delta` 任意若干）→ `done`，且 `done` 为最后一帧。',
  '',
];

for (const line of frozen) lines.push(line);

fs.writeFileSync(OUTPUT, lines.join('\n'), 'utf-8');
console.log('API docs written to', OUTPUT);
