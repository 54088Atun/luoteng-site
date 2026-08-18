# 陆筒工作室网站

陆筒工作室官方网站：一个集作品展示、互动社区与在线游戏于一体的 PHP 站点。

线上地址：<https://luoteng.top>

## 功能亮点

- **作品展示**：画廊、作品集、创意页面（时钟、雨景、星座、运势、辣度测试、五行取月等）
- **互动社区**：留言板、心情墙、告白墙、许愿、签到、排行榜
- **在线游戏区**：20+ 经典小游戏（贪吃蛇、俄罗斯方块、2048、打砖块、吃豆人、节奏大师、迷宫、扫雷等）
- **在线麻将**：基于 Workerman WebSocket 的实时多人对战，支持房间制、邀请好友、机器人陪玩
- **管理后台**：作品 / 评论 / 用户 / 公告 / 反馈 / 日志 / 数据库管理，支持一键闭站维护
- **安全加固**：CSRF Token、Session 加固（HttpOnly + SameSite + Secure）、登录失败限流与 IP 锁定、敏感词过滤、强制 HTTPS + 安全响应头

## 技术栈

| 层级 | 技术 |
| --- | --- |
| 后端 | PHP 8.x（原生，无框架），PDO 预处理 |
| 前端 | 原生 HTML / CSS / JavaScript，ECharts（后台图表） |
| 数据库 | MySQL 5.7+ / 8.0 |
| 缓存 | Redis（可选，`lib/RedisCache.php`，不可用时自动降级） |
| 实时通信 | Workerman 4.x（WebSocket，麻将对战服务） |
| 部署环境 | 宝塔面板 + Nginx + PHP-FPM |

## 目录结构

```
luoteng.top/
├── index.php / index.html     # 站点入口
├── config.php                 # 全局配置与公共函数（DB、分页、CSRF、限流、敏感词）
├── config/
│   └── db_config.php          # 数据库配置（不入库，部署时手动放置）
├── api/                       # 前台 JSON 接口
│   ├── admin/                 # 后台管理接口（权限校验）
│   ├── mj/                    # 麻将相关接口（房间、机器人、邀请、对局）
│   ├── ai-proxy.php           # AI 代理（密钥文件不入库）
│   └── ...                    # 留言、心情、作品、反馈、登录注册等
├── pages/                     # 前台页面
│   ├── games/                 # 游戏区（20+ 小游戏 + 麻将页面）
│   ├── admin.php              # 管理后台入口
│   └── ...                    # 画廊、留言板、心情墙、个人中心等
├── ws/                        # Workerman WebSocket 服务（麻将对局）
│   └── server.php             # 服务入口，由 scripts/mj_ws.sh 管理
├── scripts/                   # 运维脚本（WS 服务管理、日志轮转、图片优化、数据库备份）
├── lib/                       # 公共库（RedisCache、图片处理）
├── sql/                       # 数据库迁移脚本（add_*.sql，按序执行）
├── css/ js/                   # 静态资源
├── uploads/                   # 用户上传（不入库，部署时创建空目录）
├── vendor/                    # Composer 依赖（不入库，部署时 composer install）
├── logs/                      # 运行时日志（不入库，需创建且 www 可写）
└── deploy/                    # Gitee Webhook 自动部署脚本（见下方说明）
```

## 快速开始（本地开发）

1. **克隆仓库**

   ```bash
   git clone git@gitee.com:Atun54088/luoteng-site.git
   cd luoteng-site
   ```

2. **安装依赖**

   ```bash
   composer install
   ```

3. **放置敏感配置**（仓库已忽略，需手动创建）

   - `config/db_config.php`：数据库连接（`DB_HOST / DB_NAME / DB_USER / DB_PASS / DB_CHARSET`）
   - `api/ai-keys.local.php`：AI 接口密钥
   - `redis_config.php`：Redis 配置（可选）

4. **初始化数据库**

   按顺序执行 `sql/` 目录下的迁移脚本：

   ```bash
   mysql -u<用户名> -p <数据库名> < sql/add_legacy_6digit.sql
   mysql -u<用户名> -p <数据库名> < sql/add_invite_table.sql
   mysql -u<用户名> -p <数据库名> < sql/add_last_active.sql
   mysql -u<用户名> -p <数据库名> < sql/optimize_indexes_final.sql
   ```

5. **启动 WebSocket 服务**（麻将功能）

   ```bash
   bash scripts/mj_ws.sh start -d    # 后台守护启动
   bash scripts/mj_ws.sh status      # 查看状态
   ```

6. **配置 Web 服务器**：将站点根目录指向项目目录，PHP 版本要求 8.0+（推荐 8.2）。

## 部署（生产环境 · 宝塔）

1. **环境要求**：Nginx + PHP 8.0+（推荐 8.2，需 `pcntl`/`posix` 扩展用于 Workerman）+ MySQL + 可选 Redis。
2. **创建站点**：宝塔 → 网站 → 添加站点，根目录设为项目目录，运行目录指向项目根。
3. **拉取代码**：在站点目录执行 `git clone` 或直接上传代码。
4. **安装依赖**：`composer install --no-dev --optimize-autoloader`。
5. **放置敏感配置**：同「快速开始」第 3 步（`config/db_config.php` 等）。
6. **执行 SQL 迁移**：同「快速开始」第 4 步。
7. **启动 WebSocket 服务**：

   ```bash
   bash scripts/mj_ws.sh start -d
   ```

8. **安全建议**：
   - Nginx 已拦截 `/\.git` 目录访问，请保持。
   - 管理后台 `pages/admin.php` 建议额外限制 IP 或加访问密码。
   - 保持 `uploads/` 目录为 PHP 不可执行（宝塔默认已配置）。

## Webhook 自动部署

实现「本地提交 → Gitee → 服务器自动更新测试环境」的闭环，详见 [deploy/README.md](deploy/README.md)。

核心流程：

```
本地 git push → Gitee 仓库 → Webhook POST → deploy/webhook.php 校验 Token
    → deploy/deploy.sh → 测试目录 git pull → composer install（如需要）
```

## 常用命令

```bash
# 日常提交推送
cd /www/wwwroot/luoteng.top
git add . && git commit -m "更新说明"
git push

# WebSocket 服务管理
bash scripts/mj_ws.sh status     # 查看状态
bash scripts/mj_ws.sh restart    # 重启（会中断进行中的牌局，谨慎）

# 数据库备份（手动执行；生产建议配置宝塔计划任务每天 03:00）
/www/server/php/82/bin/php scripts/backup_db.php
# 宝塔计划任务 → Shell 脚本（每天 03:00）：
#   /www/server/php/82/bin/php /www/wwwroot/luoteng.top/scripts/backup_db.php >> /www/wwwroot/luoteng.top/logs/backup_db.log 2>&1
# 备份输出：/www/backup/db/db_YYYYmmdd_HHMMSS.sql.gz（保留最近 7 天）

# 健康检查（磁盘/WebSocket/站点/SSL，每 10 分钟）
/www/server/php/82/bin/php scripts/health_check.php >> /www/wwwroot/luoteng.top/logs/health_check.log 2>&1
# 可选微信告警：宝塔计划任务环境变量 SERVERCHAN_KEY=sctpxxx（Server酱 SendKey）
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
| `maintenance.json` / `site_closed.json` | 运行时状态（闭站开关） |
| `*.log` / `logs/` | 日志 |

## License

私有仓库，版权所有 © 陆筒工作室。
- 自动部署验收: Webhook 链路 2026-08-18
