# luoteng.top API 接口文档

> 自动生成于 2026/11/14 18:29:24，共 109 个接口、23 个内部工具库。
> 基础路径：`/api`，响应格式逐步统一为 `{ success, data, message }`，旧格式保留 `ok/msg`。

## 目录

- [公共接口](#公共接口)
- [需登录](#需登录)
- [管理后台](#管理后台)
- [麻将子系统](#麻将子系统)
- [内部工具库（非 HTTP 接口）](#内部工具库非-http-接口)
- [AI 流式接口契约（W2 冻结）](#ai-流式接口契约w2-冻结)

## 公共接口

| 接口 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| `/api/ai-keys.example` | GET | - | AI 供应商配置示例（可入库） |
| `/api/ai-keys.local` | GET | - | ai-keys.local.php |
| `/api/artwork_hot` | GET | `limit` | 主页作品集 - 点击热度排行榜 API |
| `/api/artwork_stats` | GET | - | 画廊 - 热度榜 + 历史对比 API（创新模块2） |
| `/api/artwork_taxonomy` | GET | - | 作品分类/标签公开接口（A-03） |
| `/api/assets` | GET | `id`, `action`, `page`, `limit`, `q`, `kind`, `license`, `source`, `commercial`, `sort` | api/assets.php —— 素材库公开只读接口 |
| `/api/banners` | GET | - | 首页轮播公开接口（A-04） |
| `/api/captcha` | GET | - | 图形验证码接口（防垃圾提交） |
| `/api/change_password` | POST | `old_password`, `new_password`, `confirm_password` | change_password.php |
| `/api/check_closed` | GET | `format` | check_closed.php |
| `/api/check_session` | GET | - | check_session.php |
| `/api/config/site` | GET | - | 站点全局配置接口（阶段 B + A-01） |
| `/api/delete_confession` | POST | `id` | delete_confession.php |
| `/api/delete_mood` | POST | `id` | delete_mood.php |
| `/api/extra_pages` | GET | - | api/extra_pages.php - 前台小页面卡片列表（公开） |
| `/api/get_artwork` | GET | `id` | get_artwork.php |
| `/api/get_artworks` | GET | `search`, `status`, `category`, `tag` | get_artworks.php |
| `/api/get_confessions` | GET | `offset`, `limit` | get_confessions.php |
| `/api/get_history` | GET | - | get_history.php |
| `/api/get_moods` | GET | `offset`, `limit` | get_moods.php |
| `/api/get_profile` | GET | - | get_profile.php |
| `/api/kb` | GET | `action`, `id`, `page`, `limit`, `q`, `type` | api/kb.php —— 知识库公开只读接口 + 写翻译保存 |
| `/api/leaderboard` | GET | `game`, `month` | leaderboard.php |
| `/api/logout` | GET | - | logout.php |
| `/api/mail_config.local` | GET | - | SMTP 发信配置 —— 测试环境实际值 |
| `/api/mailer` | GET | - | api/mailer.php —— 统一邮件发送封装 |
| `/api/maintenance` | GET | - | maintenance.php |
| `/api/mj/addBot` | GET | - | 添加人机队友 |
| `/api/mj/auth_jwt` | GET | - | JWT 签发端点 |
| `/api/mj/check_invite` | GET | - | 轮询检查邀请通知 |
| `/api/mj/createRoom` | GET | - | 创建房间 |
| `/api/mj/friends` | GET | - | 好友系统 API |
| `/api/mj/gameAction` | GET | - | 游戏操作（摸牌/出牌/碰/杠/胡/过/报听） |
| `/api/mj/GameEngine` | GET | - | GameEngine - 麻将游戏引擎（纯逻辑，无DB操作） |
| `/api/mj/getBeans` | GET | - | 获取/重置每日麻将豆 |
| `/api/mj/invite` | GET | - | 好友邀请 API |
| `/api/mj/joinRoom` | GET | - | 加入房间 |
| `/api/mj/leaveRoom` | GET | - | 离开房间 / 强退 |
| `/api/mj/signin` | GET | `y`, `m` | 签到系统 API |
| `/api/mj/startGame` | GET | - | 开始游戏（洗牌发牌） |
| `/api/mj/stats` | GET | `days` | 麻将 - 战绩统计 API（创新模块1：战绩周榜 + 变化趋势） |
| `/api/mj/stats2` | GET | `days` | 麻将 - 牌谱数据分析 API（创新模块4） |
| `/api/mj/syncRoom` | GET | `room_id` | 房间轮询同步 |
| `/api/my_collections` | GET | - | api/my_collections.php - 个人中心「我的互动」聚合 |
| `/api/nav` | GET | - | 前台导航接口（阶段 B + A-02） |
| `/api/save_history` | POST | `page_name`, `page_url` | save_history.php |
| `/api/site_closed` | GET | `closed` | site_closed.php |
| `/api/site_status` | GET | - | 站点状态接口（阶段 B） 返回闭站状态、公告、当前会话管理员是否可 Bypass。 |
| `/api/tools` | GET | - | P1-6 / P1-9 双形态工具层的 HTTP 执行面：公开只读工具执行端点 |
| `/api/update_profile` | POST | `nickname`, `phone`, `email`, `bio` | update_profile.php |
| `/api/upload_avatar` | GET | - | upload_avatar.php |
| `/api/user_public` | GET | `id` | api/user_public.php - 作者公开页（浏览用户投稿的作者信息与其公开发布内容） |
| `/api/verify_email` | GET, POST | `selector`, `token` | api/verify_email.php —— 校验邮箱验证令牌并置为已验证 |

## 需登录

| 接口 | 方法 | 权限 | 参数 | 说明 |
| --- | --- | --- | --- | --- |
| `/api/admin/artwork_images` | GET, POST, DELETE | CSRF | `id`, `artwork_id`, `image_url` | admin/artwork_images.php |
| `/api/ai-proxy` | GET | login / RateLimit | - | AI 代理接口（SSE 流式） 前端不再直接调用上游模型（DeepSeek），统一由后端代理 |
| `/api/agent/agent_run` | POST | RateLimit / CSRF(登录) | `goal` | 前台导览 Agent「小筒」：规划 + 只读工具 + 四道刹车（W8，SSE 流式） |
| `/api/agent/admin_run` | POST | admin(agent 模块) / CSRF / RateLimit | `goal` | 后台运营 Agent「筒长」：只读统计/初筛/周报（W8，SSE 流式） |
| `/api/admin/agent_console` | GET | backend(observer+) | `days`, `action`, `id` | Agent 控制台：概览指标 / Top 工具 / 最近运行 / 单次回放（W8） |
| `/api/asset_interactions` | GET, POST | CSRF / RateLimit | `action`, `asset_id`, `type`, `content` | api/asset_interactions.php —— 素材互动（点赞 / 收藏 / 评论） |
| `/api/asset_submissions` | GET, POST | CSRF / RateLimit | `page`, `title`, `description`, `kind`, `license_code`, `author`, `source_url`, `declaration` | api/asset_submissions.php —— 素材投稿（用户侧） |
| `/api/chatbot` | GET | RateLimit | `choices` | AI 智能客服（AI-01） |
| `/api/chatbot_stream` | GET | RateLimit | - | AI 智能客服 · 流式版（P0-17 / P0-18 / P0-12） |
| `/api/comments` | GET | CSRF / RateLimit | `artwork_id`, `id`, `content`, `parent_id` | comments.php |
| `/api/email_token_peek` | GET | RateLimit | `selector`, `token`, `purpose` | api/email_token_peek.php —— 邮件链接「只校验不消费」探针 + 点击埋点 |
| `/api/export_pack` | GET | CSRF | - | api/export_pack.php —— 素材打包导出（ZIP + 授权清单）（W6） |
| `/api/forgot_password` | GET | CSRF | `email`, `captcha` | api/forgot_password.php —— 忘记密码：发送重置邮件 |
| `/api/log_error` | GET | RateLimit | - | 前端错误日志接收接口 接收 JS 运行时错误、未处理 Promise 异常、Vue 渲染错误，并落盘到 logs/client_errors/ |
| `/api/login` | POST | RateLimit | `account`, `password` | login.php |
| `/api/notifications` | GET, POST | CSRF | `action`, `kind`, `page`, `per_page`, `id` | api/notifications.php - 用户站内消息 GET ?action=list&page&per_page 我的消息（kind announcement/submission） GET ?action=unread 未读数  |
| `/api/open/leaderboard` | GET | RateLimit | `key`, `days`, `type` | 陆筒工作室开放 API - 麻将战绩排行榜（创新模块5） |
| `/api/post_confession` | POST | RateLimit | `content`, `nickname` | post_confession.php |
| `/api/post_mood` | POST | RateLimit | `content`, `mood_type` | post_mood.php |
| `/api/register` | POST | RateLimit | `username`, `password`, `confirm_password`, `phone`, `email` | register.php |
| `/api/reset_password` | GET | RateLimit | `selector`, `token`, `new_password`, `confirm_password` | api/reset_password.php —— 通过邮件链接重置密码 |
| `/api/send_verify_email` | GET | CSRF / RateLimit | - | api/send_verify_email.php —— 发送邮箱验证邮件 |
| `/api/submission_upload` | POST | CSRF / RateLimit | `kind` | api/submission_upload.php - 用户投稿文件上传（登录用户） 用途：作品投稿图 / 作品附件 zip / 小页面图标。 - 图片：存 uploads/images/，sub_ 前缀待审；通过后去前缀 u_ 上架 -  |
| `/api/submissions` | GET, POST, DELETE | CSRF / RateLimit | `id`, `type`, `status`, `page`, `per_page`, `action`, `title`, `description`, `content`, `category`, `tags`, `image_urls`, `reuse_urls`, `file_url`, `name`, `url`, `icon` | api/submissions.php - 用户投稿（作品 / 外链小页面） |
| `/api/toggle_like` | POST | RateLimit | `target_type`, `target_id` | api/toggle_like.php - 告白墙 / 心情板 点赞/取消点赞（toggle） |
| `/api/user_interactions` | GET, POST | CSRF / RateLimit | `target_type`, `target_id`, `action` | api/user_interactions.php - 作品/小页面 点赞 & 收藏（统一入口） |
| `/api/visit_log` | GET | RateLimit | `page_url`, `page_name`, `referer`, `visitor_key` | 访问日志埋点接口（前台调用，登录与未登录均可） |

## 管理后台

| 接口 | 方法 | 权限 | 参数 | 说明 |
| --- | --- | --- | --- | --- |
| `/api/admin/ai_agent` | GET | backend(observer+) / CSRF / RateLimit | - | AI Agent（P0-3 投稿审核 / P0-4 AI 策展）—— SSE 流式 |
| `/api/admin/ai_writer` | GET | admin / CSRF / RateLimit | - | AI 文案助手（AI-02）—— SSE 流式 |
| `/api/admin/artworks` | GET, POST, PUT, DELETE | admin / CSRF | `id`, `page`, `search`, `status`, `action`, `direction`, `title`, `sort_order`, `tags`, `ai_assisted`, `description`, `content`, `image_url`, `file_url`, `category` | 将前端传入的 tags（数组或逗号分隔字符串）规范化为 JSON 数组字符串 |
| `/api/admin/asset_comments` | GET, DELETE | admin / CSRF | `page`, `search`, `asset_id`, `status`, `id` | api/admin/asset_comments.php —— 后台「素材评论」审核 |
| `/api/admin/asset_submissions` | GET, DELETE | admin / CSRF | `id`, `status`, `q`, `page`, `verdict`, `reason` | api/admin/asset_submissions.php —— 后台「素材投稿」审核 |
| `/api/admin/assets` | GET | admin / CSRF | `q`, `kind`, `license`, `source`, `status`, `page`, `id` | api/admin/assets.php —— 后台「素材管理」 |
| `/api/admin/backup` | GET | admin | `type`, `tables` | 数据备份 / 导出（A-08） |
| `/api/admin/banners` | GET, POST | admin / CSRF | - | 首页轮播管理（A-04） |
| `/api/admin/changelog` | GET, POST, PUT, DELETE | admin / CSRF | `id`, `page`, `q`, `status`, `version`, `title`, `content`, `is_active`, `created_at` | api/admin/changelog.php - 后台日志管理接口（changelog 表 CRUD） |
| `/api/admin/check` | GET | backend(observer+) | - | admin/check.php |
| `/api/admin/comments` | GET, DELETE | admin / CSRF | `page`, `search`, `artwork_id`, `status`, `id` | admin/comments.php |
| `/api/admin/dashboard` | GET | backend(observer+) | - | 近 $days 天日期轴（含今天），基准取 MySQL CURDATE()，避免与 PHP 时区不一致 |
| `/api/admin/export_grants` | GET | admin / CSRF | `status` | api/admin/export_grants.php —— 素材导出「限免」授权（后台） |
| `/api/admin/extra_pages` | GET, POST, PUT, DELETE | admin / CSRF | `action`, `id`, `page`, `q`, `status`, `key`, `name`, `icon`, `description`, `url`, `link_type`, `is_active`, `sort_order` | api/admin/extra_pages.php - 小小众小页面卡片管理接口 |
| `/api/admin/kb` | GET | admin / CSRF | `action`, `id`, `page`, `limit`, `status`, `type`, `q`, `title`, `summary`, `content`, `license_code`, `tags`, `asset_ids`, `author` | api/admin/kb.php —— 知识库条目管理（后台） |
| `/api/admin/logs` | POST | super_admin / CSRF | `list_actions`, `admin_name`, `action`, `keyword`, `date_from`, `date_to`, `page`, `export`, `keep_days` | 操作日志查询 / 导出 / 清理 API（A-05） |
| `/api/admin/mahjong` | GET, POST | admin / CSRF | `action`, `page`, `status`, `type`, `room_id` | 麻将管理后台 API |
| `/api/admin/mail_logs` | GET, POST | super_admin / CSRF | `purpose`, `status`, `clicked`, `keyword`, `date_from`, `date_to`, `page`, `per_page`, `export`, `stats`, `list_purposes`, `action`, `id`, `keep_days` | 邮件去向追踪后台 API（邮件管理） |
| `/api/admin/maintenance` | GET, POST | super_admin / CSRF | `closed`, `closed_at`, `announcement`, `resume_at`, `pages`, `gallery` | admin/maintenance.php |
| `/api/admin/media` | GET, DELETE | admin / CSRF | `type`, `url`, `urls` | 文件 / 媒体库（A-07） |
| `/api/admin/mysql` | GET, POST | super_admin / CSRF | `action`, `table` | admin/mysql.php |
| `/api/admin/nav_config` | GET, POST | admin / CSRF | - | 前台导航菜单管理（A-02） |
| `/api/admin/site_config` | GET, POST | admin / CSRF | - | 站点全局配置管理（A-01） |
| `/api/admin/site_status` | GET, POST | super_admin / CSRF | `closed`, `closed_at` | admin/site_status.php |
| `/api/admin/submissions` | GET, POST, DELETE | admin / CSRF | `id`, `type`, `status`, `q`, `page`, `per_page`, `action`, `description`, `tags`, `verdict`, `reason` | api/admin/submissions.php - 后台投稿审核管理（作品 + 外链小页面） |
| `/api/admin/taxonomy` | GET, POST | admin / CSRF | `type` | 作品分类管理（A-03） |
| `/api/admin/upload` | POST | admin / CSRF | `artwork_id` | 统一上传响应（阶段 B） 同时返回 {success,data,message} 新格式与 {ok,msg,code} 旧格式，兼容老后台 JS。 |
| `/api/admin/users` | GET, POST | super_admin / CSRF | `search`, `role`, `email_status`, `page`, `action`, `user_id`, `username`, `nickname`, `phone`, `email`, `perms` | admin/users.php |
| `/api/admin/visit_logs` | GET, POST | super_admin / CSRF | `visitor_type`, `keyword`, `page_url`, `ip`, `date_from`, `date_to`, `page`, `per_page`, `export`, `stats`, `list_pages`, `action`, `keep_days` | 访问日志后台 API（访问日志管理） |
| `/api/announcement` | GET, POST, PUT, DELETE | admin / CSRF / RateLimit | `action`, `id`, `type` | 将公告广播为所有注册用户的站内消息（幂等：msg_sent 已置 1 则跳过） |
| `/api/changelog` | GET, POST, DELETE | admin / CSRF | `action` | changelog.php |
| `/api/feedback` | GET, POST | admin / CSRF / RateLimit | `action` | feedback.php |

## 麻将子系统

| 接口 | 方法 | 权限 | 参数 | 说明 |
| --- | --- | --- | --- | --- |
| `/api/mj/addBot` | GET | public | - | 添加人机队友 |
| `/api/mj/auth_jwt` | GET | public | - | JWT 签发端点 |
| `/api/mj/check_invite` | GET | public | - | 轮询检查邀请通知 |
| `/api/mj/createRoom` | GET | public | - | 创建房间 |
| `/api/mj/friends` | GET | public | - | 好友系统 API |
| `/api/mj/gameAction` | GET | public | - | 游戏操作（摸牌/出牌/碰/杠/胡/过/报听） |
| `/api/mj/GameEngine` | GET | public | - | GameEngine - 麻将游戏引擎（纯逻辑，无DB操作） |
| `/api/mj/getBeans` | GET | public | - | 获取/重置每日麻将豆 |
| `/api/mj/invite` | GET | public | - | 好友邀请 API |
| `/api/mj/joinRoom` | GET | public | - | 加入房间 |
| `/api/mj/leaveRoom` | GET | public | - | 离开房间 / 强退 |
| `/api/mj/signin` | GET | public | `y`, `m` | 签到系统 API |
| `/api/mj/startGame` | GET | public | - | 开始游戏（洗牌发牌） |
| `/api/mj/stats` | GET | public | `days` | 麻将 - 战绩统计 API（创新模块1：战绩周榜 + 变化趋势） |
| `/api/mj/stats2` | GET | public | `days` | 麻将 - 牌谱数据分析 API（创新模块4） |
| `/api/mj/syncRoom` | GET | public | `room_id` | 房间轮询同步 |

## 内部工具库（非 HTTP 接口）

以下文件只定义函数供接口 `require`，不直接对外提供 HTTP 响应，故不列入上方接口表。

| 文件 | 说明 |
| --- | --- |
| `/api/ai_agent_lib.php` | api/ai_agent_lib.php - Agent 循环公共库（P0-3 / P0-4 / P1-2 / P0-11） |
| `/api/ai_cache_lib.php` | api/ai_cache_lib.php - L1 短文案的精确匹配响应缓存（P2-4） |
| `/api/ai_guard_lib.php` | api/ai_guard_lib.php - AI 提示注入防护公共库（对应 OWASP LLM01: Prompt Injection） |
| `/api/ai_provider_lib.php` | AI 供应商路由与降级（P0-1） |
| `/api/ai_tools_lib.php` | api/ai_tools_lib.php - 站点数据工具层（Function Calling，供 AI 客服「小筒」按需调用） |
| `/api/ai_usage_lib.php` | api/ai_usage_lib.php - AI 调用用量记录库（P0-2） |
| `/api/chatbot_prompt_lib.php` | 客服提示词与 FAQ 兜底（api/chatbot.php 与 api/chatbot_stream.php 共用） |
| `/api/config.php` | 脚本名 → 模块映射（供 require_admin 自动做模块级写门禁；null = 不限制）。 注意：读操作走 require_backend，不受此处影响。 |
| `/api/db_config.example.php` | db_config.example.php |
| `/api/email_flow_lib.php` | api/email_flow_lib.php —— 邮件业务流程（邮箱验证 / 重置密码 公共发送逻辑） |
| `/api/email_token_lib.php` | api/email_token_lib.php —— 邮箱令牌库（邮箱验证 / 重置密码 共用） |
| `/api/export_lib.php` | api/export_lib.php —— 素材打包导出的额度、许可判定与授权清单（W6） |
| `/api/helpers.php` | api/helpers.php - API 层统一入口与通用函数 |
| `/api/image_prescreen_lib.php` | api/image_prescreen_lib.php - 投稿图片预筛（AI 优化清单 P2-2） |
| `/api/image_vision_lib.php` | P0-8（2026-10-15 升级）：站内图片 → 多模态 image_url 部件。 |
| `/api/license_lib.php` | api/license_lib.php —— 许可判定唯一实现（L0–L4） |
| `/api/mail_log_lib.php` | api/mail_log_lib.php —— 邮件去向追踪库（发送结果 + 链接点击埋点） |
| `/api/mj/config.php` | 麻将游戏 - 数据库配置与公共函数 /api/mj/ |
| `/api/moderation_lib.php` | api/moderation_lib.php - 用户投稿内容安全审核公共库 |
| `/api/rag_lib.php` | RAG 一期 · 关键词检索库（BM25） |
| `/api/site_digest_lib.php` | api/site_digest_lib.php - 站点公开内容摘要库（供 AI 客服「小筒」等消费） |
| `/api/sse_stream_lib.php` | api/sse_stream_lib.php - 共享 SSE 流式基建（P0-17） |
| `/api/visit_log_lib.php` | api/visit_log_lib.php —— 访问日志库（页面浏览埋点） |

## 通用约定

- 所有写接口需携带 `Content-Type: application/json`。
- 管理员操作需同时满足登录态 + `X-CSRF-Token` Header（文件上传除外）。
- 麻将子系统额外使用 `Authorization: Bearer <mj_jwt>`。
- 文件上传使用 `multipart/form-data`，字段中携带 `csrf_token`。

## AI 流式接口契约（W2 冻结）

> 本段为手工维护的契约冻结段，不随接口扫描结果变化。
> 冻结基线：`4c6a5cc`。改动 SSE 帧结构、done 帧字段或工具清单的提交，
> 必须同步修改本段、`api/chatbot_stream.php` 顶部契约注释、`api/ai_tools_lib.php` 的工具定义，三者保持一致。

### 1. 端点

`POST /api/chatbot_stream.php` —— AI 智能客服流式版（与非流式 `POST /api/chatbot.php` 共用同一份系统提示词与 FAQ 兜底）。

| 项 | 值 |
| --- | --- |
| 方法 | `POST`；其他方法返回 `method_not_allowed` |
| 鉴权 | 公开，无需登录（密钥不暴露给前端） |
| 限流 | 每 60 秒 10 次；命中返回 `Retry-After` 响应头与 `rate_limited` 帧 |
| 请求体 | JSON：`message`（必填，1~500 字）、`history`（可选数组，取最近 12 条 = 6 轮） |
| 响应头 | `Content-Type: text/event-stream; charset=utf-8`、`Cache-Control: no-cache, no-store, must-revalidate`、`Connection: keep-alive`、`X-Accel-Buffering: no` |

### 2. 帧格式

所有帧统一为 `event: <名>` + 换行 + `data: <JSON>` + 空行。
JSON 以 UTF-8 原样编码（不转义中文、不转义斜杠），故 `data` 行内不含裸换行。

### 3. 事件类型

| event | 时机 | 字段 |
| --- | --- | --- |
| `meta` | 连接建立后的首帧，有且仅一帧 | `stream:true`；`configured:bool`（上游密钥是否就绪） |
| `thinking` | 思考态，可 0~多次 | `phase`：`analyze` \| `tool` \| `answer`；`text:string`（给访客看的一句话） |
| `tool_call` | 每次工具执行后 | `name:string`、`label:string`（已本地化的说明，如「搜索作品：治愈」）、`ok:bool`、`ms:int` |
| `delta` | 正文增量，可多次 | `text:string`（增量片段，前端按序累加，不可当作完整句） |
| `error` | 出错时，可选 | `code:string`、`msg:string`、`retry_after?:int`（仅 `rate_limited`） |
| `done` | **必定是最后一帧** | 见第 4 节 |

保活帧：长时间无内容时服务端发送 SSE 注释帧 `: ping`，前端解析器应直接忽略。

### 4. 收尾序列与 done 的三种形态

统一收尾序列（成功、降级、失败均适用）：`...业务帧...` → `[error（可选）]` → `done`（必有，最后一帧）。
前端只需一套解析逻辑，不必区分「限流 / 未配置密钥 / 上游故障」。

| 场景 | 是否发 error | done 字段 |
| --- | --- | --- |
| 正常回答 | 否 | `ok:true`、`fallback:false`、`model`、`rounds`、`tool_calls`、`reply_chars`、`prompt_tokens`、`reply_tokens`、`cached_tokens`、`sources`、`ui` |
| 未配置上游密钥（FAQ 兜底） | 否 | `ok:true`、`fallback:true`、`configured:false`、`tool_calls:0` |
| 上游未产出正文（FAQ 兜底） | 否 | `ok:true`、`fallback:true`、`model`、`rounds`、`tool_calls` 等 |
| 参数 / 限流 / 服务异常 | 是 | `ok:false`、`fallback:true`（`rate_limited` 额外带 `retry_after`） |

字段口径：

- `fallback`：本次回答是否走了 FAQ 兜底；前端据此决定不挂「AI 生成」标记。
- `model`：实际服务模型；取不到时为空串。
- `rounds`：上游往返轮数（含工具轮），上限 `CHAT_STREAM_MAX_ROUNDS = 3`。
- `tool_calls`：本次实际执行的工具次数。
- `reply_chars`：正文总字符数（UTF-8）。
- `prompt_tokens` / `reply_tokens` / `cached_tokens`：仅取上游 usage，**取不到为 `null`，不做估算**。
- `sources`：本次回答的**依据**（工具命中的作品 / 公告），数组；无依据时为 `[]`。前端据此渲染检索溯源（P0-7），只含标题级字段，不回显工具正文。
- `ui`：**生成式 UI 块**（P1-11），数组；无内容时为 `[]`。元素形如 `{ type, title, items }`，`type` 白名单为 `artwork_cards` / `ranking_list` / `announcement_list`，由后端 `api/ai_tools_lib.php` 的 `ai_tool_ui_blocks()` 从**工具结果**转换而来。前端**只按白名单 type 渲染**（组件 `AiUiBlocks.vue`），未知 type 一律忽略；只含已公开的标题级字段（标题 / 分类 / 标签 / 热度 / 站内链接），不含正文与用户隐私。

### 5. 错误码

| code | 触发条件 | 可重试 |
| --- | --- | --- |
| `method_not_allowed` | 非 POST 请求 | 否 |
| `rate_limited` | 命中限流（带 `retry_after`，单位秒） | 是，等 `retry_after` 秒 |
| `empty_message` | `message` 为空 | 否 |
| `message_too_long` | `message` 超过 500 字 | 否 |
| `server_error` | 服务端异常或致命错误（shutdown 守卫补发） | 是 |
| 其余 | `ai_usage_err_code()` 归一后的上游 / 网络类错误码 | 是 |

约定：只返回稳定错误码与一句话文案，绝不透传上游原始报错（OWASP LLM07）。
已经流出去的正文无法收回，前端应保留已显示内容并追加兜底提示。

### 6. 工具调用契约

工具定义见 `api/ai_tools_lib.php` 的 `ai_tools_definitions()`，与上游请求的 `tools` 字段同构（OpenAI 兼容 function calling）。

| 工具名 | 用途 | 入参 | 必填 |
| --- | --- | --- | --- |
| `search_artworks` | 按关键词 / 分类 / 标签检索已发布作品 | `keyword`、`category`、`tag`、`limit`（默认 6，上限 20） | 无 |
| `get_artwork_detail` | 取单件作品详情 | `id`（正整数） | `id` |
| `list_rankings` | 取榜单：`type=game` 当月分数榜（需 `key`）/ `type=artwork` 热度榜 | `type`（`game` \| `artwork`）、`key`、`month`（YYYY-MM）、`limit` | `type` |
| `get_announcements` | 取站点生效公告 | `limit`（默认 5，上限 20） | 无 |
| `check_mahjong_room_status` | 查麻将房间状态（仅登录用户，仅返回聚合信息） | `room_id` | `room_id` |

调度入口 `ai_tools_dispatch(string $name, array $args, array $ctx = [])` 返回结构固定如下：

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `ok` | bool | 工具是否成功；失败不抛异常 |
| `name` | string | 工具名（回显） |
| `args` | array | 实际生效参数（已钳制后的值） |
| `ms` | int | 执行耗时（毫秒） |
| `count` | int | 返回条目数 |
| `payload` | array | 结构化结果 |
| `error` | string | 失败原因（成功为空串） |
| `truncated` | bool | 结果是否因超限被截断 |

硬约束：

- 本函数绝不抛异常：任何失败都以 `ok=false` + `error` 返回，对话照常继续。
- 模型给出的参数视为不可信：逐项白名单取值 + 类型钳制；工具名走 `ai_tools_names()` 白名单。
- 单次结果文本上限 `AI_TOOL_MAX_CHARS = 2200` 字符，超出即截断并置 `truncated=true`。
- 工具返回文本按「不可信数据」经 `ai_guard_wrap()` 包裹后才进入上下文（OWASP LLM01）。
- 数据边界：只读「访客不登录即可见」的公开内容；禁止读取 users 隐私字段、投稿与评论正文、用户级明细、各类日志与凭据。
- 相关上限：`AI_TOOL_DEFAULT_ITEMS = 6`、`AI_TOOL_MAX_ITEMS = 20`、`AI_TOOL_TEXT_LIMIT = 180`。

### 7. 前端消费要点

- 使用独立 `fetch` + `ReadableStream` 读取，不用 `EventSource`（需 POST 且携带 `history`）。
- `done.fallback === true` 时不挂 AI 生成标记（该文案来自 FAQ 兜底，并非模型生成）。
- 收到 `error` 帧先展示 `msg`（`rate_limited` 可用 `retry_after` 做倒计时），收到 `done` 后关闭流。

### 8. 契约自测

```bash
curl -N -X POST https://<host>/api/chatbot_stream.php \
  -H "Content-Type: application/json" \
  -d '{"message":"最近有什么作品"}'
```

期望帧序：`meta` →（`thinking` / `tool_call` / `delta` 任意若干）→ `done`，且 `done` 为最后一帧。

---

## W8 Agent 运行时契约（`/api/agent/agent_run.php`）

> 本节为 W8 新增，**向后兼容**：老前端按「未知事件一律忽略」处理即可不崩。
> 基础六帧（`meta` / `thinking` / `tool_call` / `delta` / `error` / `done`）语义不变；
> 新增四帧：`plan` / `observation` / `artifact` / `ui`。改动需同步本段与
> `api/sse_stream_lib.php` 的 `SSE_STREAM_EVENTS`、`api/agent/tool_registry.php` 的工具定义。

### 1. 端点

`POST /api/agent/agent_run.php` —— 前台导览 Agent「小筒」。

| 项 | 值 |
| --- | --- |
| 方法 | `POST`；其他方法返回 `method_not_allowed` |
| 鉴权 | 公开；已登录请求额外校验 CSRF（匿名请求与客服端点同口径） |
| 限流 | 每 60 秒 8 次（`agent_run`），命中返回 `Retry-After` 与 `rate_limited` 帧 |
| 额度 | 免费档 20 次/日（登录按 `user_id`、匿名按真实 IP+UA 哈希统计），超限 `quota_exceeded` + `retry_after` |
| 请求体 | JSON：`goal`（必填，2–300 字） |
| 响应头 | 与客服流式端点相同（`text/event-stream` + `X-Accel-Buffering: no`） |

### 2. 新增帧

| event | 时机 | 字段 |
| --- | --- | --- |
| `plan` | 规划完成后一帧 | `steps:[{id:int,tool:string,label:string}]`（最多 4 步） |
| `observation` | 每个工具执行后 | `step_id:int`、`tool:string`、`ok:bool`、`summary:string`、`refs:[{kind,id,title,href,snippet}]` |
| `ui` | 工具产出可渲染块时 | `blocks:[{type,title,items}]`；`type` 白名单 `asset_cards` / `asset_card` / `license_card` / `kb_cards` |
| `artifact` | v1 未产出（预留） | `{type,id,title}` |

### 3. 收尾帧

`done` 新增字段：`run_id`（回放用）、`cost`（本次估算成本，元）、`steps`（执行步数）、`ai_generated`（是否模型生成）。
原有 `ok` / `fallback` / `tool_calls` / `sources` / `ui` 语义不变；`ui` 为 `{blocks:[...]}`。

### 4. 四道刹车

| 刹车 | 阈值 | 行为 |
| --- | --- | --- |
| 步数 | ≤ 4 步 | 超出部分不执行，直接进入回答 |
| 额度 | 免费 20 次/日 | 第 21 次返回 `quota_exceeded`，不静默失败 |
| 超时 | 单步 ≤ 30s、整轮 ≤ 90s | 中断，用已完成结果回答，`done.fallback=true` |
| 成本 | 单轮 ≤ ¥0.05（DeepSeek 估价：输入 ¥1/M、输出 ¥2/M） | 停止调用模型，降级为工具结果摘要 |

### 5. 工具白名单（全部只读）

| 工具 | 入参 | 说明 |
| --- | --- | --- |
| `search_assets` | `q`、`kind`、`license`、`commercial`、`ratio`、`limit` | 素材检索，走 W5 排序（关键词 ≥2 字优先相关度，否则质量分） |
| `get_asset` | `id` | 素材详情 + 许可卡 + 标签 + 来源 |
| `check_license` | `asset_id` 或 `license_code` | 只给条款事实（可商用/需署名/署名文本/能否下载导出），不给法律结论 |
| `search_kb` | `q`、`topic`、`limit` | 知识库检索，返回摘要与站内链接 |

硬约束：前台不可调用任何写权限工具；工具内部再校验一次白名单；工具返回文本经
`ai_guard_wrap()` 作为独立消息回灌（OWASP LLM01）；失败只返回 `ok=false`，不中断整轮。

### 6. 观测

每次运行写 `agent_runs`（一次一行）与 `agent_steps`（一步一行），字段见
`sql/2026_11_15_agent_runs.sql`。`done.run_id` 可用于后台回放。

### 7. 后台「筒长」Agent（`/api/agent/admin_run.php`）

与前台共用帧集合与四道刹车，差异如下：

| 项 | 值 |
| --- | --- |
| 鉴权 | `require_admin` + 模块权限 `agent`（观察者不放行）；CSRF 必校验 |
| 限流 / 额度 | 每管理员每分钟 4 次；100 次/日（按 `agent='admin'` 统计） |
| 工具 | `asset_stats` / `audit_batch` / `weekly_report` / `search_assets_admin`，全部只读 |
| UI 块 | `stat_cards` / `audit_list` / `asset_rows` / `report_card` |
| 写操作 | v1 不提供采集 / 批量打标；建议动作仅文字提示，不自动执行 |

控制台 `GET /api/admin/agent_console.php` 返回 `window / totals / today / top_tools / trend / recent`；
`?action=run&id=` 返回运行详情与逐步回放。读接口走 `require_backend()`，观察者可查看。


## W10 会员与订单契约（`/api/pricing.php`、`/api/billing.php`、`/api/admin/billing.php`）

> 本轮不接在线支付：下单只落 `pending` 订单；开通走后台手动或兑换码；支付回调按幂等实现但需配置 `BILLING_NOTIFY_SECRET` 才启用。
> 套餐额度唯一真值是 `plans.limits_json`，导出（`export_lib`）与助手（`budget_lib`）都从这里取。

### 1. 公共

| 接口 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| `/api/pricing` | GET | - | 公开套餐列表：`{ok,currency,plans[],payment:{mode,msg}}`；表未迁移时回落 `billing_lib` 的兜底定义 |

### 2. 需登录

| 接口 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| `/api/billing?action=me` | GET | `action=me` | 当前档位、订阅、额度、今日用量、最近 5 笔订单；未登录 401 |
| `/api/billing` | POST | `action=create_order`、`plan`、`cycle=month|year` | 创建 `pending` 订单（10 次/分）。`is_public=0` 的套餐返回 422 `contact_us`，免费档返回 422 `free_plan` |
| `/api/billing` | POST | `action=redeem`、`code` | 兑换码核销（登录 + 邮箱已验证 + CSRF + 5 次/5 分钟）。返回 `plan_code`、`expires_at`；失败码 `not_found` / `expired` / `used_up` / `bad_plan` |
| `/api/billing` | POST | `action=notify`、`order_no`、`channel`、`pay_no`、`secret` | 支付回调占位：未配置密钥 503；签名错 403；重复回调返回 `already_paid`（幂等，只入账一次） |

### 3. 管理后台（模块权限键 `billing`）

| 接口 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| `/api/admin/billing?action=overview` | GET | - | 统计（近 30 天已付笔数/流水、生效订阅、待支付）+ 套餐 + 最近订单/订阅/兑换码 |
| `/api/admin/billing?action=orders` | GET | `status`、`plan`、`q`、`page` | 订单分页（20/页） |
| `/api/admin/billing?action=codes` | GET | - | 最近 100 个兑换码 |
| `/api/admin/billing` | POST | `action=save_plan`、`code`、`name`、`tagline`、`price_month`、`price_year`、`is_public`、`enabled`、`limits{packs_per_day,items_per_pack,max_bytes,min_interval,agent_runs_per_day}` | 修改套餐价格与额度 |
| `/api/admin/billing` | POST | `action=open`、`user_id`、`plan_code`、`months=1..36`、`note` | 手动开通/顺延：写一笔 `paid` 订单（`source=manual`）并顺延订阅 |
| `/api/admin/billing` | POST | `action=cancel`、`user_id` | 立即退订，恢复免费额度 |
| `/api/admin/billing` | POST | `action=refund`、`order_id`、`reason` | 订单退款；若该订单是订阅的最后一笔，一并退订 |
| `/api/admin/billing` | POST | `action=create_codes`、`plan_code`、`months`、`count=1..50`、`max_uses`、`expires_at`、`note` | 批量生成兑换码（易混字符已剔除） |

### 4. 额度规则

- 导出档位优先级：管理员 `admin` → 限免授权 `granted` → 生效订阅套餐 → `free`。
- 助手每日额度：登录按订阅 `agent_runs_per_day`（管理员 1000 封顶），匿名仍 20 次/日。
- 订阅顺延：从 `max(现在, 原到期时间)` 起算；换档不吞掉剩余时长；同一用户一行（`subscriptions.uk_user`）。

## W11 投诉与许可合规契约（`/api/complaints.php`、`/api/admin/complaints.php`）

> 对应设计方案 §5.2 硬规则 5：投诉入口前置、48 小时首次响应、下架留痕并可恢复。
> SLA 按 Asia/Shanghai 实时计算，不落库；所有处置写后台操作日志。

### 1. 公开

| 接口 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| `/api/complaints?action=meta` | GET | - | `{ok,sla_hours:48,types:[{code,label}]}`，供前台表单渲染 |
| `/api/complaints` | POST | `asset_id?`、`claim_type`、`contact`、`content`、`evidence_url?` | 提交投诉。每 IP 每小时 5 次；联系方式须为邮箱或 5–20 位电话；说明 10–2000 字；证据只接受 http(s)。成功返回 `complaint_no` / `due_at`；表未迁移时返回 503 并提示备用渠道 |

### 2. 管理后台（模块权限键 `complaints`）

| 接口 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| `/api/admin/complaints?action=summary` | GET | - | `pending` / `processing` / `overdue` / `resolved_30d` 四项计数 |
| `/api/admin/complaints?action=list` | GET | `status=pending|processing|overdue|resolved|rejected`、`type`、`q`、`page` | 20/页，未结案优先；返回 SLA 截止、是否超时、剩余小时 |
| `/api/admin/complaints` | POST | `action=handle`、`id`、`status=processing|resolved|rejected`、`disposition=none|takedown|restored`、`note` | 处置工单。首次处置写 `first_response_at`；结案须 ≥4 字说明；`takedown` 记录 `asset_prev_status` 并把素材置 `taken_down`，`restored` 按原状态回滚 |

### 3. 状态与 SLA

- 状态机：`pending → processing → resolved / rejected`；已结案或已响应不再计入超时。
- 超时判定：未结案、未响应且 `created_at + 48h < 现在`。
- 恢复口径：下架前是什么状态就恢复成什么状态（通常是 `license_checked`），不直接强推 `published`。
