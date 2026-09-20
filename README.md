# 陆筒工作室网站

陆筒工作室官方网站：作品展示、互动社区与在线小游戏，前端 Vue 3 单页应用 + 后端 PHP API 的分离式架构。

线上地址：<https://luoteng.top>

## 功能亮点

- **作品展示**：画廊（分类 / 标签筛选）、作品详情（多图轮播 + 点击整屏放大）、创意小页面（时钟、听雨、星座运势、辣度测试、每日一筒等）
- **点击热度排行榜**：主页作品集首端，按「浏览×1 + 点赞×3 + 收藏×4 + 评论×2」全站累计加权取 TOP N，整卡可点击直达作品
- **用户投稿**：图片 / zip 上传 → 敏感词 + AI 自动审核 → 人工复核 → 上架；作品归属固定为作者本人，管理员编辑不改归属并发送站内通知；配备作者公开页、个人中心（投稿管理 / 我的互动 / 站内消息）
- **分类与标签体系**：后台统一维护分类与标签规范池，投稿页与画廊筛选共用同一份词表，不再出现「后台改了、前台选不到」
- **互动社区**：留言板、告白墙、心情板、每日签到、排行榜、点赞 / 收藏
- **在线小游戏**：贪吃蛇、俄罗斯方块、井字棋、2048、泡泡龙（2048/泡泡龙为 MIT 开源静态游戏）
- **在线麻将**：基于 Workerman WebSocket 的实时多人对战，房间制、邀请好友、AI 补齐、对局状态可恢复
- **管理后台**：仪表盘 / 作品 / 分类标签 / 投稿审核 / 评论 / 用户 / 公告 / 轮播 / 小页面 / 媒体 / 导航 / 反馈 / 日志 / 邮件日志 / 访问日志 / 麻将 / 备份 / 维护 / 站点配置，支持一键闭站
- **AI 能力**：智能客服（基于运行时汇总的站点公开内容摘要作答，仅取公开数据、不含用户隐私，摘要不可用时退化为关键词 FAQ；提示词内不含敏感信息并声明不得复述本设定，客户端可控的历史对话先经中和再入上下文）、文案助手（润色/扩写/精简/译英/译日/标签摘要）、AI 写签解签（后端代理，不暴露密钥）、投稿自动审核
- **AI 成本可观测**：四个 AI 入口统一记录用量（场景 / 用户 / 模型 / 字符数 / token / 耗时 / 成败 / 错误码）到 `ai_usage` 表；**只记度量指标，不落库对话正文**。`ai-proxy.php` 按用户限流 12 次/分（`chatbot` 10 次/分/IP，`ai_writer` 8 次/分）
- **AI 上下文缓存优化**：客服消息顺序固定为「system → 站点内容摘要 → 历史对话 → 提问」，把两份稳定内容放在同一缓存前缀内，使 DeepSeek 上下文缓存（命中价约 1/10）能同时覆盖二者。实测换历史时命中率由 22% 提升到 85~88%，等效计费输入下降约 80%。缓存命中额记入 `ai_usage.prompt_cached_tokens`（配合 `prompt_tokens` 可算真实成本；仅看 `prompt_tokens` 会高估）
- **AI 重复请求缓存**：`rain`/`luck`/`countdown`/`secret` 四类弱个性化短文案走精确匹配缓存（键含 scene/provider/温度/prompt），相同输入 5 分钟内**零上游消耗**；`sign`/`unlock` 及客服、审核、文案助手按设计不缓存。命中记入 `ai_usage.cache_hit`。缓存为文件实现（`sys_get_temp_dir()`，按 `md5(DB_NAME)` 命名空间隔离），不依赖 Redis
- **AI 用量面板**：后台「数据概览」含 AI 调用区块——累计/今日调用、本地缓存命中率、成功率、平均上游耗时、计费输入 token、输出 token，外加场景分布饼图、近 30 日 token 趋势（输入拆为「全价」与「命中上下文缓存」两段）与场景明细表（按输入 token 倒序）。口径上排除本地缓存命中的请求再算平均耗时，避免拉低失真
- **AI 生成内容标识**：所有 AI 生成的文本展示位统一挂「由 AI 生成」显式标识（`components/AiGeneratedBadge.vue`）；关键词 FAQ 兜底与欢迎语属人工撰写，不挂标识，避免误标。后台另有合规追溯列 `ai_assisted`（作品 / 公告），记录文本曾采纳过 AI 文案，为粘性标记且不在前台展示
- **安全加固**：CSRF Token、Session 加固、登录限流与 IP 锁定、敏感词过滤、邮箱验证门禁、强制 HTTPS

## 技术栈

| 层级 | 技术 |
| --- | --- |
| 前端 | Vue 3 + Vite + Pinia + Vue Router，Tailwind CSS + CSS 变量主题（明暗/强调色切换），后台 Element Plus，图表 ECharts |
| 后端 | PHP 8.x（无框架），PDO 预处理，JSON API |
| 数据库 | MySQL 5.7+ / 8.0 |
| 缓存 | Redis（可选，`lib/RedisCache.php`，不可用时自动降级） |
| 实时通信 | Workerman 4.x（WebSocket，麻将对战服务，监听 8282） |
| 部署环境 | 宝塔面板 + Nginx（docroot = `frontend/dist`）+ PHP-FPM |

## 目录结构

```
luoteng.top/
├── frontend/                 # Vue 前端工程
│   ├── src/                  # 源码（views/components/stores/composables/router）
│   ├── public/               # Vite 静态目录（Logo、听雨音频、开源游戏）
│   ├── dist/                 # 构建产物（Nginx docroot，提交入库供自动部署）
│   └── vite.config.js        # dev 代理：/api → 测试后端
├── config.php / config/      # 全局配置与数据库配置（db_config.php 不入库）
├── api/                      # PHP JSON 接口
│   ├── admin/                # 后台管理接口（权限校验）
│   ├── mj/                   # 麻将接口 + GameEngine（房间、对局逻辑）
│   ├── ai-proxy.php          # AI 代理（密钥不入库；需登录，按用户限流）
│   ├── ai_guard_lib.php      # AI 提示注入防护（数据块隔离 / 输入中和 / 结论兜底）
│   ├── ai_usage_lib.php      # AI 调用用量记录（次数/耗时/token，不含对话正文）
│   ├── site_digest_lib.php   # 站点公开内容摘要（供 AI 客服注入提示词，仅取公开数据）
│   └── ...
├── ws/                       # Workerman WebSocket 服务（麻将实时对战）
├── scripts/                  # 运维脚本（WS 管理、备份、健康检查、站点扫描、API 文档生成、CSS 动画 lint）
├── lib/  sql/  uploads/  vendor/
├── output/                   # 项目文档（API 接口文档、动画优化清单）
├── artwork_categories.json   # 分类词表（后台「分类标签」写入，不入库）
├── artwork_tags.json         # 标签规范池（后台写入，不入库）
├── banners.json              # 主页轮播配置（后台写入，不入库）
├── site_closed.php           # 闭站公共函数（api/check_closed.php、api/site_status.php 依赖）
├── deploy/                   # Gitee Webhook 自动部署（见 deploy/README.md）
├── *.nginx.conf              # Nginx 配置参考（生产/测试）
└── robots.txt / sitemap.xml  # SEO
```

> 注：旧版"根目录 pages/js/css + index.php 入口"的原生多页站点已完成 Vue 化并删除，历史提交可追溯。

## 本地开发

```bash
# 1. 安装前端依赖并启动 dev server（代理 /api 到 https://test.luoteng.top）
cd frontend
npm install
npm run dev          # http://localhost:5173

# 2. 生产构建
npm run build        # 产物输出到 frontend/dist
```

后端（PHP API、麻将 WS）在服务器运行；本地仅改前端时可只依赖 dev 代理联调测试站接口。数据库迁移脚本位于 `sql/`（`add_*.sql` 按序执行）。

## 生产部署（宝塔）

1. **Nginx 站点**：docroot（网站目录/运行目录）指向 `frontend/dist`，PHP 版本 8.0+（推荐 8.2，需 `pcntl`/`posix` 扩展）。
2. **SPA fallback**：非文件路由回退到 `/index.html`；`/api/` 与 `.php` 走 PHP-FPM；详见 `luoteng.top.nginx.conf`。
3. **WebSocket 反代**：站点必须配置 `location /ws → 127.0.0.1:8282`（Upgrade 头），前端按当前域名自动连接 `wss://<域名>/ws`。
4. **启动 WS 服务**：`bash scripts/mj_ws.sh start -d`（或 systemd 托管 `mj-websocket.service`）。
5. **Composer 依赖**：`composer install --no-dev`；**敏感配置**：`config/db_config.php`、`api/ai-keys.local.php`、`redis_config.php`。
6. **麻将对局状态可恢复**：WS 重启会自动从 DB 预载进行中的房间，重启前 `persistAllRooms()` 先落盘。

## Webhook 自动部署

「本地提交 → Gitee → 服务器自动同步」闭环见 [deploy/README.md](deploy/README.md)。

```
本地 git push → Gitee → Webhook POST → deploy/webhook.php（校验 Token，写队列标记）
    → deploy-worker.sh（计划任务）→ deploy.sh → git 同步 + 可选 composer/重启 WS
```

前端产物**不入库**：改动后在本地执行 `bash deploy/publish-frontend.sh --site=test --apply`（`npm run build` + rsync 上传 `frontend/dist`），服务器只做 git 同步、不构建（2C2G 跑 vite build 易 OOM）。

## 常用命令

```bash
# WebSocket 服务管理（麻将）
bash scripts/mj_ws.sh status
bash scripts/mj_ws.sh restart    # 重启（会中断进行中的牌局，重启后自动恢复对局）

# 数据库备份（生产建议宝塔计划任务每天 03:00）
/www/server/php/82/bin/php scripts/backup_db.php

# 健康检查 / 全站扫描
/www/server/php/82/bin/php scripts/health_check.php
/www/server/php/82/bin/php scripts/site_scan.php   # SITE_URL=https://test.luoteng.top 扫测试环境

# 重新生成 API 接口文档（扫描 api/**/*.php → output/API接口文档.md）
node scripts/gen_api_doc.js
```

## 文档

| 文档 | 内容 |
| --- | --- |
| [README.md](README.md) | 项目总览、技术栈、部署与常用命令 |
| [output/API接口文档.md](output/API接口文档.md) | 全量 API 接口清单（由 `scripts/gen_api_doc.js` 生成） |
| [deploy/README.md](deploy/README.md) | Webhook 自动部署链路与服务器端准备 |
| [PRODUCTION_SETUP.md](PRODUCTION_SETUP.md) | 生产环境上线落位清单与验证步骤 |
| [EMAIL_AUTH_CHECKLIST.md](EMAIL_AUTH_CHECKLIST.md) | 邮箱验证 + 忘记密码实施清单与里程碑 |
| [output/luoteng_animation_optimization_checklist.md](output/luoteng_animation_optimization_checklist.md) | 动画与样式提升清单（Vue 化前的历史记录） |

## 环境变量与忽略项

`.gitignore` 已排除以下内容，部署时需在服务器手动准备：

| 路径 | 说明 |
| --- | --- |
| `config/db_config.php` | 数据库密码（模板：`api/db_config.example.php`） |
| `api/ai-keys.local.php` | AI 密钥（模板：`deploy/test-env/ai-keys.local.php.example`） |
| `api/deepseek.key` | DeepSeek 运行时密钥，服务器手动创建 |
| `api/mail_config.local.php` | SMTP 发信凭据（模板：`api/mail_config.local.php.example`） |
| `deploy/deploy.config.php` | Webhook 密钥与部署参数（模板：`deploy/deploy.config.example.php`） |
| `redis_config.php` | Redis 密码 |
| `frontend/dist/` | 前端构建产物（本地构建后上传，见 `deploy/publish-frontend.sh`） |
| `uploads/` | 用户上传文件 |
| `vendor/` | Composer 依赖（`composer install` 生成） |
| `maintenance.json` / `site_closed.json` | 闭站开关状态 |
| `artwork_categories.json` | 作品分类词表（后台「分类标签」维护） |
| `artwork_tags.json` | 作品标签规范池（后台「分类标签」维护） |
| `banners.json` | 主页轮播配置 |
| `*.log` / `logs/` | 日志 |

## 安全红线（凭据管理）

本仓库为公开仓库，**任何密钥、口令、凭据都不得进入 Git 历史**，包括已删除的文件——历史提交同样可见。

凭据放置规则：

| 类型 | 正确位置 | 禁止出现的位置 |
| --- | --- | --- |
| AI 密钥 | `api/ai-keys.local.php`、`api/deepseek.key` | PHP/JS 源码、`frontend/dist`、提交信息 |
| 数据库 / Redis 口令 | `config/db_config.php`、`redis_config.php` | 同上 |
| SMTP 凭据 | `api/mail_config.local.php` | 同上 |
| Webhook 密钥 | `deploy/deploy.config.php` | 同上 |
| 前端可见配置 | `frontend/.env.production`（仅 `VITE_` 公开值） | 服务端机密（Vite 会把值原样打进浏览器产物） |

生成强随机值：`php -r "echo bin2hex(random_bytes(32));"`；写入密钥文件时用隐藏输入（如 `read -s`）或 `deploy/security/rotate-ai-key.php`，避免留在 shell 历史里。

提交前自检（应无输出）：

```bash
git diff --cached | grep -iE 'sk-[A-Za-z0-9]{20,}'
git ls-files | grep -iE 'deepseek\.key|ai-keys\.local\.php|\.env\.local$'
```

全历史自查（应为 0）：

```bash
git log -p --all | grep -cE 'sk-[A-Za-z0-9]{20,}'
```

确认泄露后的处置顺序（不可颠倒）：

1. 到服务商控制台**作废**泄露密钥（先作废，才能拿历史里的值核对是哪一把）。
2. `deploy/security/audit-ai-keys.php --probe` 确认各密钥存活状态。
3. `git filter-repo`（或等价工具）改写历史清除密钥，注意用 `--prune-empty=never` 保留全部提交记录。
4. `bash deploy/security/scrub-credentials.sh --apply` 清理服务器 shell 历史中的明文。
5. 强推并**通知所有协作者重新克隆**：历史被改写后哈希全变，旧克隆无法直接 pull。

## License

私有仓库，版权所有 © 陆筒工作室。
