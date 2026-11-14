# 陆筒工作室 —— 面向独立创作者的 AI 策展与社区平台

> 第九届传智杯全国大学生计算机应用能力大赛 · AI WEB 网页开发挑战赛参赛作品

**线上地址**：<https://luoteng.top>  
**测试环境**：<https://test.luoteng.top>  
**代码仓库**：<https://gitee.com/Atun54088/luoteng-site>（已公开，可直接克隆）

陆筒工作室网站是一个面向独立创作者的**AI 策展 + 互动社区 + 在线小游戏**一体化平台。创作者投稿后，**AI 策展人**读懂作品、补齐标签、生成展陈文案并给出推荐位建议；访客侧由**导览智能体**「小筒」沿站点**知识库**提供个性化推荐与解读，并对每条回答标注依据（作品 / 公告）。平台同时覆盖投稿审核、社区互动、实时对战与后台运营治理等完整链路，并通过 AI 上下文缓存、重复请求缓存、限流熔断等手段实现低成本、可观测的智能服务。

> 术语口径与实测数据来源见 [`output/技术文档-源.html`](output/技术文档-源.html)（同目录 `技术文档.pdf` 为其 A4 打印版）。

## 功能亮点

- **AI 策展人（投稿侧）**：投稿 → 敏感词 + AI 自动审核 → 读懂作品、补齐标签、生成展陈文案与推荐位建议 → 人工一键采纳后上架；作品归属固定为作者本人，管理员编辑不改归属并发送站内通知。
- **导览智能体「小筒」（访客侧）**：基于站点**知识库**作答与推荐；每条回答附**检索溯源**（标注依据的作品 / 公告，可点击跳转）；支持语音输入（Web Speech）；知识库不可用时退化为关键词 FAQ。
- **端云协同**：高频低价且涉及隐私的任务留在**端侧**——投稿图在浏览器本地完成尺寸 / 长宽比 / 清晰度预检（图片不出网即可给反馈）；生成与规划交给**云端推理层**（智能体「小筒」的推理底座）。端侧**模型**推理（Transformers.js 嵌入 / 分类）为后续 P1-3 / P1-4：2026-11-14 已完成可行性评估，结论是本期不立项，理由与重估条件见 [`docs/audits/2026-11-14-ondevice-inference.md`](docs/audits/2026-11-14-ondevice-inference.md)。
- **AI 成本与合规**：上下文缓存（消息前缀顺序稳定）把客服 prompt 命中率由约 22% 提升到**全量实测 54%~65%**（2026-10-12 两站；单会话稳定前缀下更高），命中部分按约 1/10 计价，**输入成本降约 49%~59%**；L1 响应缓存覆盖弱个性化短文案（同输入 5 分钟内零推理消耗）；全程用量写入 `ai_usage`（只记指标、不落正文）；所有 AI 生成文本挂「由 AI 生成」标识，后台记录 `ai_assisted` 合规追溯。口径与数据见 [技术文档](output/技术文档-源.html) §4.4 与 §6.4。
- **AI 文案助手**：润色 / 扩写 / 精简 / 译英 / 译日 / 标签摘要；另含 AI 写签解签。
- **作品展示**：画廊支持分类 / 标签筛选、热度排行榜；作品详情支持多图轮播、整屏放大；另有创意小页面（时钟、听雨、星座运势、辣度测试、每日一筒等）。
- **互动社区**：留言板、告白墙、心情板、每日签到、点赞 / 收藏 / 评论、排行榜。
- **在线小游戏**：贪吃蛇、俄罗斯方块、井字棋、2048、泡泡龙（2048 / 泡泡龙为 MIT 开源静态游戏）。
- **在线麻将**：基于 Workerman WebSocket 的实时多人对战，支持房间制、邀请好友、AI 补齐、对局状态可恢复。
- **管理后台**：仪表盘、作品 / 分类标签 / 投稿审核 / 评论 / 用户 / 公告 / 轮播 / 小页面 / 媒体 / 导航 / 反馈 / 日志 / 邮件日志 / 访问日志 / 麻将 / 备份 / 维护 / 站点配置，支持一键闭站。
- **安全加固**：CSRF Token、Session 加固、登录限流与 IP 锁定、敏感词过滤、邮箱验证门禁、强制 HTTPS、密钥不入库。

## 技术架构

| 层级 | 技术 |
|------|------|
| 前端 | Vue 3 + Vite + Pinia + Vue Router，Tailwind CSS + CSS 变量主题（明暗 / 强调色切换），后台 Element Plus，图表 ECharts |
| 后端 | PHP 8.x（无框架），PDO 预处理，JSON API |
| 数据库 | MySQL 5.7+ / 8.0 |
| 缓存 | Redis（可选，`lib/RedisCache.php`，不可用时自动降级文件缓存） |
| 实时通信 | Workerman 4.x（WebSocket，麻将对战服务，监听 8282） |
| 部署环境 | 宝塔面板 + Nginx（docroot = `frontend/dist`）+ PHP-FPM |

## 目录结构

```
luoteng.top/
├── frontend/                 # Vue 前端工程
│   ├── src/                  # 源码（views / components / stores / composables / router）
│   ├── public/               # Vite 静态目录（Logo、听雨音频、开源游戏）
│   ├── dist/                 # 构建产物（Nginx docroot，本地构建后上传，不入库）
│   └── vite.config.js        # dev 代理：/api → 测试后端
├── config.php / config/      # 全局配置与数据库配置（db_config.php 不入库）
├── api/                      # PHP JSON 接口
│   ├── admin/                # 后台管理接口（权限校验）
│   ├── mj/                   # 麻将接口 + GameEngine（房间、对局逻辑）
│   ├── ai-proxy.php          # AI 代理（密钥不入库；需登录，按用户限流）
│   ├── ai_guard_lib.php      # AI 提示注入防护
│   ├── ai_usage_lib.php      # AI 调用用量记录
│   └── site_digest_lib.php   # 站点公开内容摘要（供 AI 客服注入提示词）
├── ws/                       # Workerman WebSocket 服务（麻将实时对战）
├── scripts/                  # 运维脚本（WS 管理、备份、健康检查、站点扫描、API 文档生成）
├── lib/  sql/  uploads/  vendor/
├── output/                   # 项目文档（API 接口文档、优化方案）
├── docs/                     # 环境配置与使用说明
├── deploy/                   # Gitee Webhook 自动部署
├── *.nginx.conf              # Nginx 配置参考（生产 / 测试）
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
cp deploy/test-env/db_config.php.example      config/db_config.php
cp deploy/test-env/ai-keys.local.php.example  api/ai-keys.local.php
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

dev server 已将 `/api` 代理到 `https://test.luoteng.top`，本地仅改前端时无需起后端。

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

# 健康检查 / 全站扫描
/www/server/php/82/bin/php scripts/health_check.php
SITE_URL=https://test.luoteng.top /www/server/php/82/bin/php scripts/site_scan.php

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
| [output/技术文档.pdf](output/技术文档.pdf)（[HTML 源文件](output/技术文档-源.html)） | 传智杯省赛技术文档：架构、AI 方案、实测数据 |

## 团队信息

- **作品名称**：陆筒工作室 —— 面向独立创作者的 AI 策展与社区平台
- **参赛赛道**：第九届传智杯全国大学生计算机应用能力大赛 · AI WEB 网页开发挑战赛（赛道 ID：10037）
- **团队名称 / 编号**：LUTO / 39941（团队赛，2 人）
- **所属院校 / 参赛组别**：重庆城市科技学院 · B 组
- **团队成员与分工**（2 人，按前后端切分，接口契约先行）：
  - **罗藤 —— 前端设计、数据库设计**
    - 前端工程与页面：Vue 3 + Vite + Pinia + Vue Router 工程搭建与路由组织，`frontend/src/views/` 下 28 个页面（首页、画廊、作品详情、投稿、社区、游戏中心、个人中心等）。
    - 组件与视觉：`frontend/src/components/` 下 AI 流式渲染组件（`AiStreamText` / `AiSourceList` / `AiToolCallChip` / `AiUiBlocks`）、`ChatBot`、`SmartImage` 等；明暗主题与强调色切换、Element Plus 管理后台界面、ECharts 图表。
    - 端侧能力：`frontend/src/composables/` 下 SSE 流式消费（`useAi`）、Web Speech 语音输入、麻将 WebSocket 客户端与 Canvas 渲染、滚动动效、投稿图片本地预检。
    - 体验与性能：移动端 Lighthouse 性能 74 → 87、FCP 降 55%、CLS 恒为 0，桌面端四项满分；同时负责无障碍与暗色主题一致性。
    - 数据库设计：MySQL 表结构与 `sql/` 下 16 个迁移脚本（`ai_usage`、`submissions`、`visit_logs`、`mail_logs`、`extra_pages`、点赞表、社区回收站、索引优化等），并由 `scripts/collect_metrics.php` 统一运营指标口径。
  - **左建豪 —— 后端设计**
    - 接口层：PHP 8（无框架）+ PDO 预处理，`api/` 下 76 个接口与共享库、`api/admin/` 下 25 个后台接口；会话加固、CSRF、登录限流与 IP 锁定、邮箱验证门禁、后台权限校验。
    - AI 链路：`ai_provider_lib.php` 多推理节点路由与熔断、`chatbot_stream.php` 的 SSE 六帧契约、`ai_tools_lib.php` 工具层（与 MCP Server 共用定义）、提示注入隔离 `ai_guard_lib.php`、用量记账 `ai_usage_lib.php`、检索增强与站点摘要注入 `site_digest_lib.php`。
    - 实时对战：Workerman WebSocket 服务（`ws/server.php`、`RoomManager.php`、`MessageHandler.php`）与 `api/mj/` 下的房间 / 对局接口及 `GameEngine`。
    - 部署与运维：宝塔面板 + Nginx + PHP-FPM、Gitee Webhook 自动部署（`deploy/`）、备份与健康检查、CDN 与证书；并维护 `scripts/` 自测脚本（契约 85 项、流式 136 项、推理节点路由 47 项）。
- **协作机制**：契约先行（SSE 六个事件名与 `done` 帧字段先冻结，任一端改动须双端同步）、库表变更只走 `sql/` 迁移脚本、测试站与生产站双远端分轨发布。
- **指导教师**：左亚玲
- **联系方式**：3232762850@qq.com

## License

本仓库已公开（<https://gitee.com/Atun54088/luoteng-site>），可自由查阅、克隆与学习参考；版权归陆筒工作室所有，未经授权不得用于商业用途。仓库中不包含任何密钥：数据库、AI 推理密钥与邮件配置一律由本地配置文件 / 环境变量注入，模板见 `deploy/test-env/*.example.php` 与 `api/ai-keys.example.php`。
