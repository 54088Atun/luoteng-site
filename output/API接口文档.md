# luoteng.top API 接口文档

> 自动生成于 2026/9/2 10:12:32，共 74 个接口。
> 基础路径：`/api`，响应格式逐步统一为 `{ success, data, message }`，旧格式保留 `ok/msg`。

## 目录

- [公共接口](#公共接口)
- [需登录](#需登录)
- [管理后台](#管理后台)
- [麻将子系统](#麻将子系统)

## 公共接口

| 接口 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| `/api/ai-keys.local` | GET | - | 测试环境 AI 密钥配置 —— 占位模板 使用方法： cp deploy/test-env/ai-keys.local.php.example api/ai-keys.local.php 测试环境 key 留空即可，接口不可用时前端会自动降级提示。 注意：api/ai-keys.local.php 已被 .gitignore 忽略，不会提交到仓库。 |
| `/api/ai-proxy` | POST | `choices`, `candidates` | AI 代理接口 前端不再直接调用 DeepSeek / Gemini，统一由后端代理 POST /api/ai-proxy.php 参数: prompt, provider(可选), temperature(可选) |
| `/api/artwork_stats` | GET | - | 画廊 - 热度榜 + 历史对比 API（创新模块2） GET /api/artwork_stats.php 返回： hotList 本周热度榜（浏览+点赞加权，含与上周对比 trend/diff） dailyViews 近7天全站作品浏览趋势（个人浏览趋势小图数据） week 统计区间 |
| `/api/artwork_styles` | GET | - | 画廊 - AI 风格图谱聚合 API（创新模块3） GET /api/artwork_styles.php 返回： styles 风格分组列表（含作品数与代表性作品） aiCount AI 辅助/生成作品数 total 已发布作品总数 |
| `/api/captcha` | GET | - | 图形验证码接口（防垃圾提交） 双模式： - GD 扩展可用：输出 PNG 图片（4 字符 + 干扰线 + 噪点），答案存 session - GD 不可用：返回 JSON 数学题（如 3 + 5 = ?），答案存 session 前端用法： const r = await api('/captcha.php'); if (r.type === 'image') <img src="/api/cap |
| `/api/change_password` | POST | `old_password`, `new_password`, `confirm_password` | change_password.php |
| `/api/check_closed` | GET | `format` | check_closed.php |
| `/api/check_session` | GET | - | check_session.php |
| `/api/config/site` | GET | - | 站点全局配置接口（阶段 B） GET /api/config/site |
| `/api/db_config.example` | GET | - | db_config.example.php |
| `/api/delete_confession` | POST | `id` | delete_confession.php |
| `/api/delete_mood` | POST | `id` | delete_mood.php |
| `/api/delete_records` | POST | `type` | delete_records.php |
| `/api/deploy` | GET | - | Gitee Webhook 自动部署脚本 触发条件：Push 事件 执行内容：git pull + 解压 frontend/dist-deploy.zip 覆盖 dist 安全：验证 Gitee Webhook 签名（HMAC-SHA256） |
| `/api/get_artwork` | GET | `id` | get_artwork.php |
| `/api/get_artworks` | GET | `search`, `status` | get_artworks.php |
| `/api/get_confessions` | GET | `offset`, `limit` | get_confessions.php |
| `/api/get_history` | GET | - | get_history.php |
| `/api/get_moods` | GET | `offset`, `limit` | get_moods.php |
| `/api/get_profile` | GET | - | get_profile.php |
| `/api/leaderboard` | GET | `game`, `month` | leaderboard.php |
| `/api/logout` | GET | - | logout.php |
| `/api/maintenance` | GET | - | maintenance.php |
| `/api/mj/addBot` | GET | - | 添加人机队友 POST /api/mj/addBot.php 参数: room_id, position(可选，默认自动找空位) |
| `/api/mj/auth_jwt` | GET | - | JWT 签发端点 GET /api/mj/auth_jwt.php 要求：已通过 Session 登录 返回：{ok: true, token: "xxx.xxx.xxx", uid: 123} |
| `/api/mj/botPlay` | GET | - | AI自动出牌 POST /api/mj/botPlay.php 参数: room_id 当轮到AI时，后端自动摸牌+出牌 |
| `/api/mj/check_invite` | GET | - | 轮询检查邀请通知 GET /api/mj/check_invite.php 返回当前用户的 pending 邀请 + 已发送邀请的状态变化 |
| `/api/mj/config` | GET | `uid`, `exp` | 麻将游戏 - 数据库配置与公共函数 /api/mj/ 复用全局 config.php 的 db()、json_out() 等基础函数， 仅保留麻将子系统独有的 auth()、json()、post()、randStr() 和 TABLE_* 常量。 |
| `/api/mj/createRoom` | GET | - | 创建房间 POST /api/mj/createRoom.php 参数: game_type, room_type(默认private), settings(JSON) |
| `/api/mj/friends` | GET | - | 好友系统 API GET /api/mj/friends.php — 好友列表 + 待处理请求 POST /api/mj/friends.php action=search&nickname=xxx — 搜索用户 POST /api/mj/friends.php action=request&target_uid=N — 发送好友申请 POST /api/mj/friends.php action |
| `/api/mj/gameAction` | GET | - | 游戏操作（摸牌/出牌/碰/杠/胡/过/报听） POST /api/mj/gameAction.php 参数: room_id, action(draw/discard/peng/gang/hu/pass/ting), tile(可选), gang_type(可选) 后端计算所有牌面状态并写入 state_json |
| `/api/mj/GameEngine` | GET | - | GameEngine - 麻将游戏引擎（纯逻辑，无DB操作） 包含牌型判定、动作检测、结算计算等所有游戏状态逻辑。 构造函数接受 state 引用，所有方法通过引用直接操作游戏状态。 |
| `/api/mj/getBeans` | GET | - | 获取/重置每日麻将豆 GET /api/mj/getBeans.php |
| `/api/mj/invite` | GET | - | 好友邀请 API POST /api/mj/invite.php action=send&invitee_uid=N&room_id=XXXXXX — 发送邀请（60秒过期） POST /api/mj/invite.php action=respond&invite_id=N&response=accept|reject&reason=... — 接受或拒绝邀请 |
| `/api/mj/joinRoom` | GET | - | 加入房间 POST /api/mj/joinRoom.php 参数: room_id |
| `/api/mj/leaveRoom` | GET | - | 离开房间 / 强退 POST /api/mj/leaveRoom.php 参数: room_id |
| `/api/mj/signin` | GET | `y`, `m` | 签到系统 API GET /api/mj/signin.php — 返回当月签到记录 + 里程碑状态 POST /api/mj/signin.php action=sign — 执行今日签到（50豆） POST /api/mj/signin.php action=claim_bonus&milestone=5 — 领取里程碑奖励 |
| `/api/mj/startGame` | GET | - | 开始游戏（洗牌发牌） POST /api/mj/startGame.php 参数: room_id 后端生成牌墙、发牌、确定翻鸡牌，写入 state_json。 支持首局开局与已结束房间的续局重开，庄家按上一局 settlement.nextDealer 继承。 |
| `/api/mj/stats` | GET | `days` | 麻将 - 战绩统计 API（创新模块1：战绩周榜 + 变化趋势） GET /api/mj/stats.php?days=7 返回： ok 成功标记 week 统计区间 [start, end] topWinners 近7天胡牌次数榜（含周环比趋势 up/down/equal） streaks 连庄纪录（同一房间连续胡牌 TOP5） hottest 最热牌局（番数/特色牌 TOP5） daily 近 |
| `/api/mj/stats2` | GET | `days` | 麻将 - 牌谱数据分析 API（创新模块4） GET /api/mj/stats2.php?days=30 返回： winTypes 和牌类型分布（自摸/点炮/荒庄等） fanTypeDist 番型分布 TOP selfDrawRate 自摸率 goldenRate 金鸡率 fullHouseRate 满堂红率 dailyWin 每日胡牌数（近 N 天） summary 汇总统计（总牌局数/胡牌数 |
| `/api/mj/syncRoom` | GET | `room_id` | 房间轮询同步 GET /api/mj/syncRoom.php?room_id=XXXXXX 前端每 1.5s 轮询 |
| `/api/nav` | GET | - | 导航菜单接口（阶段 B） GET /api/nav |
| `/api/reset_leaderboard` | GET | - | reset_leaderboard.php |
| `/api/save_history` | POST | `page_name`, `page_url` | save_history.php |
| `/api/site_closed` | GET | `closed` | site_closed.php |
| `/api/site_status` | GET | - | 站点状态接口（阶段 B） 返回闭站状态、公告、当前会话管理员是否可 Bypass。 GET /api/site_status |
| `/api/update_profile` | POST | `nickname`, `phone`, `email` | update_profile.php |
| `/api/upload_avatar` | GET | - | upload_avatar.php |

## 需登录

| 接口 | 方法 | 权限 | 参数 | 说明 |
| --- | --- | --- | --- | --- |
| `/api/admin/artwork_images` | GET, POST, DELETE | CSRF | `id`, `artwork_id`, `image_url` | admin/artwork_images.php |
| `/api/comments` | GET | CSRF / RateLimit | `artwork_id`, `id`, `content`, `parent_id` | comments.php |
| `/api/log_error` | GET | RateLimit | - | 前端错误日志接收接口 接收 JS 运行时错误、未处理 Promise 异常、Vue 渲染错误，并落盘到 logs/client_errors/ |
| `/api/login` | POST | RateLimit | `account`, `password` | login.php |
| `/api/open/leaderboard` | GET | RateLimit | `key`, `days`, `type` | 陆筒工作室开放 API - 麻将战绩排行榜（创新模块5） GET /api/open/leaderboard.php 公开只读接口，无需登录即可调用；可选 API Key 提升配额与字段完整度。 参数： days 统计天数（1~90，默认 7） key 可选 API Key（通过管理后台申请；不传则走匿名低配额） type 榜单类型：winners(胡牌榜,默认) | hottest(最热牌局)  |
| `/api/post_confession` | POST | RateLimit | `content`, `nickname` | post_confession.php |
| `/api/post_mood` | POST | RateLimit | `content`, `mood_type` | post_mood.php |
| `/api/register` | POST | RateLimit | `username`, `nickname`, `password`, `confirm_password`, `phone`, `email` | register.php |
| `/api/toggle_like` | POST | RateLimit | `target_type`, `target_id` | api/toggle_like.php - 告白墙 / 心情板 点赞/取消点赞（toggle） 依赖 likes 表（多态点赞）： id, target_type('confession'|'mood'), target_id, user_id, created_at UNIQUE KEY (target_type, target_id, user_id) 保证同一用户对同一内容只赞一次 请求：P |

## 管理后台

| 接口 | 方法 | 权限 | 参数 | 说明 |
| --- | --- | --- | --- | --- |
| `/api/admin/artworks` | GET, POST, PUT, DELETE | admin / CSRF | `id`, `page`, `search`, `status`, `action`, `direction`, `title`, `sort_order`, `description`, `content`, `image_url`, `file_url`, `category` | admin/artworks.php |
| `/api/admin/changelog` | GET, POST, PUT, DELETE | admin / CSRF | `id`, `page`, `q`, `status`, `version`, `title`, `content`, `is_active`, `created_at` | api/admin/changelog.php - 后台日志管理接口（changelog 表 CRUD） 权限： GET → require_backend() （超级管理员 / 管理员 / 观察者均可查看） POST → require_admin() + verify_csrf()（新增） PUT → require_admin() + verify_csrf()（修改） DELETE → r |
| `/api/admin/check` | GET | backend(observer+) | - | admin/check.php |
| `/api/admin/comments` | GET, DELETE | admin / CSRF | `page`, `search`, `artwork_id`, `status`, `id` | admin/comments.php |
| `/api/admin/dashboard` | GET | backend(observer+) | - | admin/dashboard.php |
| `/api/admin/logs` | GET | backend(observer+) | `action`, `page` | 操作日志查询 API 登录后台用户均可查 |
| `/api/admin/mahjong` | GET, POST | admin / CSRF | `action`, `page`, `status`, `type`, `room_id` | 麻将管理后台 API |
| `/api/admin/maintenance` | GET, POST | super_admin / CSRF | `closed`, `closed_at`, `pages`, `gallery` | admin/maintenance.php |
| `/api/admin/mysql` | GET, POST | super_admin / CSRF | `action`, `table` | admin/mysql.php |
| `/api/admin/site_status` | GET, POST | super_admin / CSRF | `closed`, `closed_at` | admin/site_status.php |
| `/api/admin/upload` | POST | admin / CSRF | `artwork_id` | 统一上传响应（阶段 B） 同时返回 {success,data,message} 新格式与 {ok,msg,code} 旧格式，兼容老后台 JS。 |
| `/api/admin/users` | GET, POST | super_admin / CSRF | `search`, `role`, `page`, `action`, `user_id`, `username`, `nickname`, `phone`, `email` | admin/users.php |
| `/api/announcement` | GET, POST, PUT, DELETE | admin / CSRF | `action` | announcement.php |
| `/api/changelog` | GET, POST, DELETE | admin / CSRF | `action` | changelog.php |
| `/api/config` | GET | super_admin | - | config.php |
| `/api/feedback` | GET, POST | admin / CSRF / RateLimit | `action` | feedback.php |
| `/api/helpers` | POST | super_admin | - | api/helpers.php - API 层统一入口与通用函数 统一加载链（所有 API 入口只需 require 本文件或 api/config.php）： api/helpers.php ├─ require 根 config.php（提供 db()/json_out()/get_post()/h()/safe_error()/csrf 等） └─ 定义权限校验函数 require_admi |

## 麻将子系统

| 接口 | 方法 | 权限 | 参数 | 说明 |
| --- | --- | --- | --- | --- |
| `/api/mj/addBot` | GET | public | - | 添加人机队友 POST /api/mj/addBot.php 参数: room_id, position(可选，默认自动找空位) |
| `/api/mj/auth_jwt` | GET | public | - | JWT 签发端点 GET /api/mj/auth_jwt.php 要求：已通过 Session 登录 返回：{ok: true, token: "xxx.xxx.xxx", uid: 123} |
| `/api/mj/botPlay` | GET | public | - | AI自动出牌 POST /api/mj/botPlay.php 参数: room_id 当轮到AI时，后端自动摸牌+出牌 |
| `/api/mj/check_invite` | GET | public | - | 轮询检查邀请通知 GET /api/mj/check_invite.php 返回当前用户的 pending 邀请 + 已发送邀请的状态变化 |
| `/api/mj/config` | GET | public | `uid`, `exp` | 麻将游戏 - 数据库配置与公共函数 /api/mj/ 复用全局 config.php 的 db()、json_out() 等基础函数， 仅保留麻将子系统独有的 auth()、json()、post()、randStr() 和 TABLE_* 常量。 |
| `/api/mj/createRoom` | GET | public | - | 创建房间 POST /api/mj/createRoom.php 参数: game_type, room_type(默认private), settings(JSON) |
| `/api/mj/friends` | GET | public | - | 好友系统 API GET /api/mj/friends.php — 好友列表 + 待处理请求 POST /api/mj/friends.php action=search&nickname=xxx — 搜索用户 POST /api/mj/friends.php action=request&target_uid=N — 发送好友申请 POST /api/mj/friends.php action |
| `/api/mj/gameAction` | GET | public | - | 游戏操作（摸牌/出牌/碰/杠/胡/过/报听） POST /api/mj/gameAction.php 参数: room_id, action(draw/discard/peng/gang/hu/pass/ting), tile(可选), gang_type(可选) 后端计算所有牌面状态并写入 state_json |
| `/api/mj/GameEngine` | GET | public | - | GameEngine - 麻将游戏引擎（纯逻辑，无DB操作） 包含牌型判定、动作检测、结算计算等所有游戏状态逻辑。 构造函数接受 state 引用，所有方法通过引用直接操作游戏状态。 |
| `/api/mj/getBeans` | GET | public | - | 获取/重置每日麻将豆 GET /api/mj/getBeans.php |
| `/api/mj/invite` | GET | public | - | 好友邀请 API POST /api/mj/invite.php action=send&invitee_uid=N&room_id=XXXXXX — 发送邀请（60秒过期） POST /api/mj/invite.php action=respond&invite_id=N&response=accept|reject&reason=... — 接受或拒绝邀请 |
| `/api/mj/joinRoom` | GET | public | - | 加入房间 POST /api/mj/joinRoom.php 参数: room_id |
| `/api/mj/leaveRoom` | GET | public | - | 离开房间 / 强退 POST /api/mj/leaveRoom.php 参数: room_id |
| `/api/mj/signin` | GET | public | `y`, `m` | 签到系统 API GET /api/mj/signin.php — 返回当月签到记录 + 里程碑状态 POST /api/mj/signin.php action=sign — 执行今日签到（50豆） POST /api/mj/signin.php action=claim_bonus&milestone=5 — 领取里程碑奖励 |
| `/api/mj/startGame` | GET | public | - | 开始游戏（洗牌发牌） POST /api/mj/startGame.php 参数: room_id 后端生成牌墙、发牌、确定翻鸡牌，写入 state_json。 支持首局开局与已结束房间的续局重开，庄家按上一局 settlement.nextDealer 继承。 |
| `/api/mj/stats` | GET | public | `days` | 麻将 - 战绩统计 API（创新模块1：战绩周榜 + 变化趋势） GET /api/mj/stats.php?days=7 返回： ok 成功标记 week 统计区间 [start, end] topWinners 近7天胡牌次数榜（含周环比趋势 up/down/equal） streaks 连庄纪录（同一房间连续胡牌 TOP5） hottest 最热牌局（番数/特色牌 TOP5） daily 近 |
| `/api/mj/stats2` | GET | public | `days` | 麻将 - 牌谱数据分析 API（创新模块4） GET /api/mj/stats2.php?days=30 返回： winTypes 和牌类型分布（自摸/点炮/荒庄等） fanTypeDist 番型分布 TOP selfDrawRate 自摸率 goldenRate 金鸡率 fullHouseRate 满堂红率 dailyWin 每日胡牌数（近 N 天） summary 汇总统计（总牌局数/胡牌数 |
| `/api/mj/syncRoom` | GET | public | `room_id` | 房间轮询同步 GET /api/mj/syncRoom.php?room_id=XXXXXX 前端每 1.5s 轮询 |

## 通用约定

- 所有写接口需携带 `Content-Type: application/json`。
- 管理员操作需同时满足登录态 + `X-CSRF-Token` Header（文件上传除外）。
- 麻将子系统额外使用 `Authorization: Bearer <mj_jwt>`。
- 文件上传使用 `multipart/form-data`，字段中携带 `csrf_token`。
