# STACK.md — 技术栈与命令

> 让 AI 不猜版本、不瞎引依赖、不用错命令。版本号取 `frontend/package.json` 与 `composer.json` 实际值。

## 语言与运行时

- 前端语言：JavaScript + TypeScript 渐进（AI 域已 TS 化：`frontend/src/types/ai.ts`，其余逐步迁移）
- 前端框架：Vue 3.4（`<script setup>` 组合式 API）
- 后端语言：PHP 8.x（线上 `/www/server/php/82` = 8.2；本地 `D:\php82\php.exe`），需 `pcntl` / `posix`
- 运行时：Node.js 18+（Vite 5 要求）、MySQL 8.0（兼容 5.7）、Workerman 4.1（PHP WebSocket）
- 包管理：前端 `npm`（有 `package-lock.json`，不要用 pnpm / yarn）；后端 `composer`

## 框架与核心库

| 用途 | 选型 | 版本 |
|---|---|---|
| 前端框架 | Vue | ^3.4.0 |
| 构建 | Vite（+ `@vitejs/plugin-vue` 5） | ^5.3.0 |
| 状态 | Pinia | ^2.2.0 |
| 路由 | Vue Router | ^4.4.0 |
| 样式 | Tailwind CSS + 设计令牌（CSS 变量） + Sass | ^3.4.10 / ^1.77.0 |
| 后台 UI | Element Plus（**仅 `/admin`**） | ^2.14.5 |
| 图标 | lucide-vue-next（前台经 `AppIcon` 分发） | ^0.436.0 |
| 图表 | ECharts + vue-echarts（仅后台数据概览，独立 chunk） | ^6.1.0 / ^8.2.0 |
| 二维码 | qrcode（作品分享卡片） | ^1.5.4 |
| 类型检查 | TypeScript + vue-tsc | ^5.8.3 / ^3.3.11 |
| 规范 | ESLint 8 + Prettier 3（`lint` 带 `--fix`） | ^8.57.0 / ^3.3.0 |
| 后端 | PHP 8.2 无框架 + PDO 预处理 + JSON API | — |
| 数据库 | MySQL（建表脚本见 `sql/`） | 8.0 |
| 缓存 | Redis（可选，`lib/RedisCache.php`，不可用时降级文件缓存） | — |
| 实时 | Workerman WebSocket（麻将，默认 8282，可用 `MJ_WS_PORT` 覆盖） | ^4.1 |
| 测试 | 无单测框架：`scripts/*_selftest.php` 契约 / 流式 / 节点路由自测 + 手工验收 | — |

## 目录结构

```
luoteng.top/
├── frontend/            # Vue 工程：src/ 源码、public/ 静态、dist/ 构建产物（不入库）
├── api/                 # PHP JSON 接口（admin/ 后台 25 个、mj/ 麻将、*_lib.php 共享库）
├── config.php           # 根函数库：db() / json_out() / json_response() / csrf / 限流
├── config/              # 数据库配置（db_config.php 不入库）
├── lib/                 # client_ip.php / RedisCache.php / image_utils.php
├── ws/                  # Workerman 麻将服务（server / RoomManager / MessageHandler）
├── scripts/             # 运维与自测：dev-*.ps1、*_selftest.php、mj_ws.sh、gen_api_doc.js
├── sql/                 # 库表迁移脚本（唯一合法的表变更入口）
├── mcp/                 # 零依赖 MCP Server（与 api/tools.php 共用工具定义，含漂移校验）
├── deploy/              # Gitee Webhook 自动部署
├── docs/                # 环境配置说明 / 前端架构说明
├── output/              # 对外交付物（API 文档、技术文档、介绍 PPT）
└── *.nginx.conf         # 生产 / 测试 Nginx 参考配置
```

## 目录约定（不是建议，是现状）

- 前端单向依赖：`views → components → composables / stores / api / utils`；`utils` 纯函数，不反向引上层
- `frontend/src/api/*` 只做「拼路径 + 发请求 + 归一响应」，不持状态
- 前台页面不引组件库，Element Plus 只出现在 `views/admin` 与 `components/admin`
- 所有 API 入口 `require api/helpers.php` 或 `api/config.php`；`api/mj/` 与 `ws/` 直接 `require 根 config.php`
- 新增业务库文件命名 `xxx_lib.php`，接口文件用 `蛇形_下划线.php`

## 常用命令（AI 只能用它）

```powershell
# 前端
cd frontend
npm install
npm run dev            # http://localhost:5173（已把 /api 代理到 VITE_API_PROXY_TARGET）
npm run build          # vue-tsc --noEmit && vite build → frontend/dist
npm run type-check     # vue-tsc --noEmit
npm run lint           # eslint --fix
npm run format         # prettier --write

# 本地一键（Windows，推荐顺序：体检 → 启动 → 自检）
pwsh -File scripts\dev-check.ps1        # PHP/扩展/Node/MySQL/端口体检，只读
pwsh -File scripts\dev-up.ps1           # PHP API 池（8080，多 worker） + Vite（5173）
pwsh -File scripts\dev-up.ps1 -Stop
pwsh -File scripts\dev-smoke.ps1        # 直连推理池 + 经 Vite 代理各走一遍

# PHP 自测（改对应模块必须跑）
php scripts\ai_contract_selftest.php
php scripts\sse_stream_selftest.php
php scripts\ai_provider_selftest.php
php scripts\client_ip_selftest.php
php scripts\vision_probe.php            # 识图自证，至少一家 PASS

# 运维
bash scripts/mj_ws.sh status | start -d | restart
php scripts/health_check.php
php scripts/backup_db.php
node scripts/gen_api_doc.js             # 改接口后重生成 output/API接口文档.md
```

## 环境变量（只需知道名字，值永不写进仓库）

```
# 前端 frontend/.env.development | .env.production
VITE_APP_TITLE=
VITE_API_BASE_URL=/api
VITE_API_PROXY_TARGET=https://test.luoteng.top   # 必须 https，否则 POST 被 301 降级成 GET

# 服务端（*.local.php，全部被 .gitignore 保护）
DB_HOST / DB_NAME / DB_USER / DB_PASS          → config/db_config.php
DEEPSEEK_API_KEY / DEEPSEEK_ENDPOINT / DEEPSEEK_MODEL → api/ai-keys.local.php
MAIL_HOST / MAIL_PORT / MAIL_USER / MAIL_PASS  → api/mail_config.local.php
REDIS_HOST / REDIS_PORT / REDIS_AUTH           → redis_config.php（可选）
WEBHOOK_SECRET / TARGET_DIR / BRANCH           → deploy/deploy.config.php
```

## 部署

- 宝塔面板 + Nginx（docroot = `frontend/dist`）+ PHP-FPM
- 前端：本地 `npm run build`，上传 `dist`；**服务器不构建**
- 后端：`git pull` 或 Gitee Webhook（`deploy/`，生产必须 `safe_pull=true`）
- 双站分轨：先 test（`luoteng.top.test`，双远端），验证通过再推 prod
