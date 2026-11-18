# 陆筒分享 —— 开放许可的素材库、知识库与双端 AI Agent

> 第十七届全国大学生计算机应用能力与数字素养大赛暨第九届传智杯全国大学生数智创新与 AI 应用大赛 · AI WEB 网页开发挑战赛参赛作品

**线上地址**：<https://www.luoteng.top>（apex 域名 301 到 www）  
**代码仓库**：<https://gitee.com/Atun54088/luoteng-site>（已公开，可直接克隆）

陆筒分享是一个面向创作者与小团队的**开放素材库 + 知识库 + 双端 AI Agent** 平台。站内收录公开许可的图片、插画、图标、3D、纹理与可引用的知识条目，逐条核对**许可四要素**（可商用 / 可再分发 / 需署名 / 署名模板）；访客侧由导览智能体**「小筒」**找素材、查许可、问知识，每条回答带可点击的检索溯源；管理员侧由运营智能体**「筒长」**看采集、看成本、看运行轨迹，工具层只读、不直接改库。平台同时覆盖采集、审核、打包导出（附授权清单）、订阅额度、投诉闭环与后台治理，并通过多节点路由熔断、两级缓存与预算刹车实现低成本、可观测、可回退的智能服务。

> 术语口径与实测数据来源见 [`output/技术文档-源.html`](output/技术文档-源.html)（同目录 `技术文档.pdf` 为其 A4 打印版）；面向评审的完整介绍见 [`output/作品介绍文档-源.html`](output/作品介绍文档-源.html)。

## 功能亮点

- **素材库（`/assets`）**：生产库 **3,232 条**已公开素材；8 种形式（图片 / 插画 / 图标 / 3D / 纹理 / 音频 / 视频等）、20 类题材，支持许可 / 来源 / 画面比例 / 仅可商用筛选与最新 / 质量分 / 相关度排序；无限滚动，详情页含许可四要素卡、署名复制、原文下载、点赞 / 收藏 / 评论（先审后显）与 AI 标题翻译。
- **知识库（`/kb`）**：**242 条**公开条目 / **565 个切片**；条目页提供正文、来源与许可、GB/T 7714 与 APA 引用格式、相关条目与 AI 全字段翻译；切片 500–800 字、15% 重叠、ngram 全文索引，未命中回退 LIKE。
- **双库聚合搜索**：一次请求同时返回素材与知识条目；前端 260ms 防抖，`Ctrl / ⌘ + K` 快捷面板直达详情。
- **许可治理**：10 种许可分 L0–L4，判定只有一处（`api/license_lib.php`）；「可再分发」必须同时可商用，「可商用」只允许 L0 / L1；只读审计脚本 47 项断言，检查四要素、状态异常与疑似重复。
- **打包导出（附授权清单）**：只放行 CC0 / 公有领域；ZIP 内含 `assets/` 图片与 `licenses.html` / `licenses.txt`；额度 / 张数 / 体积 / 间隔按套餐从 `plans.limits_json` 读取，不在代码里写死。
- **导览智能体「小筒」（`/assistant`）**：SSE 六帧（`meta / thinking / tool_call / delta / error / done`）、工具最多 3 轮、回答里的【n】可点击回源；登录用户保存历史会话并可删除（保留 90 天），匿名不入库；每 IP 日额度 + 成本双刹车，降级原因写入运行记录。
- **运营智能体「筒长」（`/admin/agent`）**：工具只含检索与统计，不提供写操作；控制台展示今日运行、成功率、平均步数、单轮成本、Top 工具、IP 用量、降级原因与最近运行。
- **订阅与额度（`/pricing`）**：免费 / 创作者 / 专业 / 团队四档；已实现完整下单 → 收银台 → **模拟支付** → 订单入账 → 订阅生效链路（不产生真实扣款，真实支付接口预留），另有兑换码。
- **互动与娱乐**：告白墙、心情板、每日一筒、牌运、倒计时、听雨、隐藏页等 7 个小玩意；5 款 H5 小游戏与 Workerman WebSocket 一键麻将（房间制、AI 补齐、状态可恢复）。
- **管理后台**：数据概览（PV / UV 取自 `visit_logs`、访客来源、访客轨迹、内容增长、AI 耗时分桶、角色分布、邮件与验证、token 明细）、素材、分类、素材评论、素材投稿、采集源、采集任务、许可字典、知识库、筒长 Agent、会员、投诉、导出额度、用户、公告、轮播、小玩意、导航、反馈、日志、邮件日志、访问日志、麻将、备份、维护、站点配置。
- **安全与合规**：CSRF、Session 加固、登录限流与 IP 锁定、邮箱验证门禁、强制 HTTPS、密钥不入库；AI 不直接写库，生成内容带「由 AI 生成」标识，`ai_usage` 只记指标不落正文。

## 技术架构

| 层级 | 技术 |
|------|------|
| 前端 | Vue 3.4 + Vite 5 + Pinia + Vue Router，Tailwind CSS + CSS 变量主题（明暗 / 强调色切换），后台 Element Plus，图表 ECharts |
| 后端 | PHP 8.2（无框架），PDO 预处理，JSON API；124 个 HTTP 接口 + 30 个内部工具库 |
| 数据库 | MySQL 8.0（utf8mb4 / InnoDB），56 张表，库表变更只走 `sql/` 迁移脚本 |
| 缓存 | 文件缓存（响应缓存、检索索引缓存、20 秒匿名 GET 列表缓存）；Redis 为可选组件，未运行时自动降级 |
| 实时通信 | Workerman 4.1（WebSocket，麻将对战服务，监听 8282） |
| 采集 | `crawler/run.php --queued`（每 10 分钟，`www` 身份），源适配器按 `sources.rate_per_sec` 限速 |
| 部署环境 | 宝塔面板 + Nginx（docroot = `frontend/dist`）+ PHP-FPM（dynamic）+ 阿里云 CDN |

## 目录结构

```
luoteng.top/
├── frontend/                 # Vue 前端工程
│   ├── src/                  # 源码（views / components / stores / composables / router，全部 TS）
│   ├── public/               # Vite 静态目录（Logo、听雨音频、开源游戏、llms.txt）
│   ├── dist/                 # 构建产物（Nginx docroot，本地构建后上传，不入库）
│   └── vite.config.ts        # dev 代理：/api → VITE_API_PROXY_TARGET
├── config.php / config/      # 全局配置与数据库配置（db_config.php 不入库）
├── api/                      # PHP JSON 接口（124 个）
│   ├── admin/                # 后台管理接口（权限校验 + 审计）
│   ├── agent/                # 小筒 / 筒长 Agent 运行时与工具注册
│   ├── mj/                   # 麻将接口 + GameEngine（房间、对局逻辑）
│   ├── assets.php            # 素材库（筛选 / 排序 / 详情）
│   ├── kb.php                # 知识库（列表 / 详情 / 翻译保存）
│   ├── search.php            # 双库聚合搜索
│   ├── export_pack.php       # 打包导出（附授权清单）
│   ├── billing_lib.php       # 套餐、订单、订阅、兑换码
│   ├── license_lib.php       # 许可四要素与导出判定（唯一入口）
│   ├── ai_provider_lib.php   # 多推理节点路由与熔断
│   ├── ai_guard_lib.php      # AI 提示注入防护
│   └── ai_usage_lib.php      # AI 调用用量记录（只记指标）
├── crawler/                  # 采集器（源适配器、归一化、限速、入库）
│   ├── sources/              # met / iconpark / polyhaven / nasa / cleveland 等
│   └── run.php               # 手动或 --queued 队列消费
├── ws/                       # Workerman WebSocket 服务（麻将实时对战）
├── scripts/                  # 运维脚本（采集、备份、健康检查、sitemap、自测）
├── lib/  sql/  uploads/  vendor/
├── output/                   # 交付文档（技术文档、作品介绍、API 接口文档）
├── docs/                     # 环境配置、许可快照与审计说明
├── deploy/                   # Gitee Webhook 自动部署
├── *.nginx.conf              # Nginx 配置参考（生产）
└── robots.txt / sitemap.xml  # SEO
```

## 安装与运行

### 环境要求

- Node.js 18+
- PHP 8.0+（推荐 8.2，需 `pcntl` / `posix` 扩展）
- MySQL 5.7+ / 8.0
- Composer
- Nginx（推荐宝塔面板）

### 1. 克隆仓库

```bash
git clone https://gitee.com/Atun54088/luoteng-site.git luoteng.top
cd luoteng.top
```

### 2. 配置环境

```bash
# 复制配置模板
cp deploy/*/db_config.php.example      config/db_config.php
cp deploy/*/ai-keys.local.php.example  api/ai-keys.local.php
cp frontend/.env.example frontend/.env.development
cp frontend/.env.example frontend/.env.production

# 编辑以下文件填入真实值（详见 docs/环境配置说明.md）
# config/db_config.php
# api/ai-keys.local.php
# api/mail_config.local.php        # 如启用邮件功能
# redis_config.php                 # 如启用 Redis
```

### 3. 安装依赖

```bash
# PHP 依赖
composer install --no-dev --optimize-autoloader

# 前端依赖
cd frontend
npm install
```

### 4. 本地开发

```bash
cd frontend
npm run dev          # http://localhost:5173
```

dev server 已将 `/api` 代理到 `VITE_API_PROXY_TARGET` 指定的后端，本地仅改前端时无需起后端。

### 5. 生产构建与部署

```bash
cd frontend
npm run build        # 产物输出到 frontend/dist/
```

将 `frontend/dist/` 上传到服务器站点目录；后端代码通过 `git pull` 或 Webhook 自动同步。服务器 **2C2G 不参与构建**，详见 `deploy/README.md`。

### 6. 启动 WebSocket 麻将服务

```bash
bash scripts/mj_ws.sh start -d
```

Nginx 需配置 `location /ws → 127.0.0.1:8282` 反代，详见 `luoteng.top.nginx.conf`。

## 常用命令

```bash
# WebSocket 服务管理（麻将）
bash scripts/mj_ws.sh status
bash scripts/mj_ws.sh restart

# 数据库备份（建议宝塔计划任务每天 03:00）
/www/server/php/82/bin/php scripts/backup_db.php

# 采集（手动 5 条 / 消费后台队列）
/www/server/php/82/bin/php crawler/run.php --source=met --limit=5
/www/server/php/82/bin/php crawler/run.php --queued

# 知识库切片重建（全部 / 单篇）
/www/server/php/82/bin/php scripts/kb_chunk.php --all

# 健康检查 / 全站扫描
/www/server/php/82/bin/php scripts/health_check.php
SITE_URL=https://www.luoteng.top /www/server/php/82/bin/php scripts/site_scan.php

# 关键自测（均可离线复跑）
/www/server/php/82/bin/php scripts/license_selftest.php
/www/server/php/82/bin/php scripts/search_selftest.php
/www/server/php/82/bin/php scripts/kb_chunk_selftest.php
/www/server/php/82/bin/php scripts/export_quota_selftest.php
/www/server/php/82/bin/php scripts/agent_tools_selftest.php
/www/server/php/82/bin/php scripts/agent_run_smoke.php
/www/server/php/82/bin/php scripts/api_routes_selftest.php

# 重新生成 API 接口文档
node scripts/gen_api_doc.js
```

### 计划任务（站点行为依赖，重建时勿漏配）

站内「内容与隐私说明」（`/privacy`）承诺的保存期限与自动清理**依赖下列计划任务**；
换机或重建时必须一并配置，否则那些承诺会静默失效：

| 频次 | 命令 | 作用 |
|------|------|------|
| `0 0 * * *` | `php scripts/purge_trash.php` | 投稿回收站超过 30 天彻底删除（含服务器物理文件） |
| `0 5 * * *` | `php scripts/purge_email_tokens.php` | 邮箱验证 / 找回令牌过期 7 天后清理 |
| `0 3 * * *` | `bash scripts/rotate_logs.sh` | 服务端日志按体积轮转（保留 5 份备份） |
| `0 3 * * *` | `php scripts/backup_db.php` | 数据库定期备份 |
| `*/10 * * * *` | `php scripts/health_check.php` | 站点健康检查 |
| `*/10 * * * *` | `php scripts/ocr_prescreen_worker.php --apply` | 投稿图片 OCR 回填 |
| `0 5 * * *` | `php scripts/gen_sitemap.php` | 重建 `frontend/dist/sitemap.xml`（素材 / 知识条目） |
| `0 4 * * *` | `php scripts/recompute_quality.php --yes` | 重算素材质量分（新增源或口径变更后也会用到） |
| `*/10 * * * *` | `runuser -u www -- php crawler/run.php --queued` | 消费后台采集队列（`www` 身份，避免 root 落盘） |
| `0 6 * * *` | `php scripts/purge_agent_runs.php --apply` | 清理 90 天前的小筒运行轨迹与历史会话 |

> 访问日志 / 后台操作日志 / 邮件发送日志的清理是**后台手动触发**（默认保留 90 天），
> 目前**没有**计划任务——`/privacy` 里就是这么写的。若日后加了自动任务，请同步改那句话。

## 文档索引

| 文档 | 内容 |
|------|------|
| [README.md](README.md) | 项目总览、技术栈、部署与常用命令 |
| [docs/环境配置说明.md](docs/环境配置说明.md) | 环境变量、配置文件模板、安全红线 |
| [output/API接口文档.md](output/API接口文档.md) | 全量 API 接口清单 |
| [deploy/README.md](deploy/README.md) | Webhook 自动部署链路 |
| [PRODUCTION_SETUP.md](PRODUCTION_SETUP.md) | 生产环境上线落位清单 |
| [EMAIL_AUTH_CHECKLIST.md](EMAIL_AUTH_CHECKLIST.md) | 邮箱验证 + 忘记密码实施清单 |
| [output/技术文档.pdf](output/技术文档.pdf)（[HTML 源文件](output/技术文档-源.html)） | 省赛技术文档：架构、AI 方案、实测数据 |
| [output/作品介绍文档.pdf](output/作品介绍文档.pdf)（[HTML 源文件](output/作品介绍文档-源.html)） | 评审导向的作品介绍：亮点、功能、动线、证据索引 |
| [output/陆筒分享-作品介绍.pptx](output/陆筒分享-作品介绍.pptx) | 作品介绍演示文稿（22 页） |

## 团队信息

- **作品名称**：陆筒分享 —— 开放许可的素材库、知识库与双端 AI Agent
- **参赛赛道**：第十七届全国大学生计算机应用能力与数字素养大赛暨第九届传智杯全国大学生数智创新与 AI 应用大赛 · AI WEB 网页开发挑战赛（赛道 ID：10037）
- **团队名称 / 编号**：LUTO / 39941（团队赛，2 人）
- **所属院校 / 参赛组别**：重庆城市科技学院 · B 组
- **团队成员与分工**（2 人，按前后端切分，接口契约先行）：
  - **罗藤 —— 前端设计、数据库设计**
    - 前端工程与页面：Vue 3 + Vite + Pinia + Vue Router 工程搭建与路由组织，`frontend/src/views/` 下首页、素材库、素材详情、知识库、小筒助手、订阅、个人中心与后台等页面。
    - 组件与视觉：`frontend/src/components/` 下 AI 流式渲染组件（`AiStreamText` / `AiSourceList` / `AiToolCallChip` / `AiUiBlocks`）、双库搜索、`SmartImage` 等；极光视觉与明暗主题、Element Plus 管理后台界面、ECharts 图表。
    - 端侧能力：`frontend/src/composables/` 下 SSE 流式消费（`useAi`）、Web Speech 语音输入、麻将 WebSocket 客户端与 Canvas 渲染、投稿图片本地预检、查询防抖与过期响应丢弃。
    - 体验与性能：移动端 Lighthouse 性能 74 → 87、FCP 降 55%、CLS 恒为 0，桌面端四项满分；同时负责无障碍与深色主题一致性。
    - 数据库设计：MySQL 56 张表与 `sql/` 下 30 个迁移脚本（素材库八表、点赞 / 收藏 / 评论、投稿、导出额度、会员与订单、Agent 运行与会话、知识切片等），并由 `scripts/collect_metrics.php` 统一运营指标口径。
  - **左建豪 —— 后端设计**
    - 接口层：PHP 8.2（无框架）+ PDO 预处理，`api/` 下 124 个接口与 30 个共享库；会话加固、CSRF、登录限流与 IP 锁定、邮箱验证门禁、后台权限校验与审计。
    - AI 链路：`ai_provider_lib.php` 多推理节点路由与熔断、`sse_stream_lib.php` 的 SSE 六帧契约、`ai_tools_lib.php` / `api/agent/` 工具层（与 MCP Server 共用定义）、提示注入隔离 `ai_guard_lib.php`、用量记账 `ai_usage_lib.php`、检索增强与切片召回。
    - 素材与许可：`crawler/` 采集器与源适配器、`license_lib.php` 许可四要素判定、`export_lib.php` / `export_pack.php` 打包导出与授权清单、`billing_lib.php` 套餐与订单。
    - 实时对战：Workerman WebSocket 服务（`ws/server.php`、`RoomManager.php`、`MessageHandler.php`）与 `api/mj/` 下的房间 / 对局接口及 `GameEngine`。
    - 部署与运维：宝塔面板 + Nginx + PHP-FPM、Gitee Webhook 自动部署（`deploy/`）、备份与恢复演练、CDN 与证书；并维护 `scripts/` 自测脚本（许可 20、搜索 13、切片 27、导出额度 31、Agent 工具 103、契约 85 等）。
- **协作机制**：契约先行（SSE 六个事件名与 `done` 帧字段先冻结，任一端改动须双端同步）、库表变更只走 `sql/` 迁移脚本、生产环境通过 Gitee Webhook 自动部署、前端本地构建后上传（服务器不构建）。
- **指导教师**：左亚玲
- **联系方式**：3232762850@qq.com

## License

本仓库已公开（<https://gitee.com/Atun54088/luoteng-site>），可自由查阅、克隆与学习参考；版权归陆筒分享（出品方：陆筒工作室）所有，未经授权不得用于商业用途。仓库中不包含任何密钥：数据库、AI 推理密钥与邮件配置一律由本地配置文件 / 环境变量注入，模板见 `deploy/` 下的示例配置与 `api/ai-keys.example.php`。
