# 陆筒工作室网站

陆筒工作室官方网站：作品展示、互动社区与在线小游戏，前端 Vue 3 单页应用 + 后端 PHP API 的分离式架构。

线上地址：<https://luoteng.top>

## 功能亮点

- **作品展示**：画廊、作品详情、创意小页面（时钟、听雨、星座运势、辣度测试、每日一筒等）
- **互动社区**：留言板、告白墙、心情板、每日签到、排行榜
- **在线小游戏**：贪吃蛇、俄罗斯方块、井字棋、2048、泡泡龙（2048/泡泡龙为 MIT 开源静态游戏）
- **在线麻将**：基于 Workerman WebSocket 的实时多人对战，房间制、邀请好友、AI 补齐、对局状态可恢复
- **管理后台**：作品 / 评论 / 用户 / 公告 / 反馈 / 日志 / 麻将 / 维护 / 站点配置，支持一键闭站
- **AI 能力**：智能客服、文案助手（润色/扩写/精简/译英/译日/标签摘要）、AI 写签解签（后端代理，不暴露密钥）
- **安全加固**：CSRF Token、Session 加固、登录限流与 IP 锁定、敏感词过滤、强制 HTTPS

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
│   ├── ai-proxy.php          # AI 代理（密钥不入库）
│   └── ...
├── ws/                       # Workerman WebSocket 服务（麻将实时对战）
├── scripts/                  # 运维脚本（WS 管理、备份、健康检查、站点扫描）
├── lib/  sql/  uploads/  vendor/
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
    → deploy-worker.sh（计划任务）→ deploy.sh → git 同步 + 可选 npm build/重启 WS
```

前端改动需先在本地 `npm run build` 并提交 `frontend/dist` 产物（或配置 `run_frontend_build` 由服务器构建）。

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
```

## 环境变量与忽略项

`.gitignore` 已排除以下内容，部署时需在服务器手动准备：

| 路径 | 说明 |
| --- | --- |
| `config/db_config.php` | 数据库密码 |
| `api/ai-keys.local.php` | AI 密钥 |
| `redis_config.php` | Redis 密码 |
| `uploads/` | 用户上传文件 |
| `vendor/` | Composer 依赖（`composer install` 生成） |
| `maintenance.json` / `site_closed.json` / `*.json` 运行态 | 闭站开关、分类、轮播等后台数据 |
| `*.log` / `logs/` | 日志 |

## License

私有仓库，版权所有 © 陆筒工作室。
