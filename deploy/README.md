# Webhook 自动部署说明

实现「本地提交 → Gitee → 服务器自动更新」的完整链路。

## 架构

```
本地开发机                    Gitee                       服务器（宝塔）
┌──────────────┐   push   ┌──────────────┐   Webhook   ┌────────────────────────────┐
│ git commit   │ ───────▶ │ luoteng-site │ ───────────▶ │ webhook.php（校验 Token）   │
│ git push     │          │ 私有仓库      │  POST JSON   │   └─▶ deploy.sh             │
└──────────────┘          └──────────────┘              │        └─▶ 测试环境 git pull │
                                                        └────────────────────────────┘
```

## 一、服务器端准备（一次性）

以下操作在服务器上执行，按顺序完成：

### 1. 创建测试环境站点目录并克隆仓库

```bash
# 用 SSH 方式克隆（推荐，使用部署公钥，无需输密码）
cd /www/wwwroot
git clone git@gitee.com:Atun54088/luoteng-site.git luoteng.top.test
cd luoteng.top.test

# 创建运行所需目录与文件
mkdir -p uploads
```

> 若不想配置 SSH 部署公钥，也可用 HTTPS 克隆，但每次 pull 需要凭据。
> 推荐在 Gitee → 仓库 → 管理 → 部署公钥管理 中添加服务器公钥（`cat ~/.ssh/id_ed25519.pub`），只读权限即可。

### 2. 放置敏感配置（仓库已忽略，必须手动创建）

```bash
# 从生产环境复制（生产环境需先解压/还原），或手动编辑：
#   config/db_config.php   —— 数据库连接（测试库建议用独立的测试数据库）
#   api/ai-keys.local.php  —— AI 密钥（测试环境可留空占位）
#   redis_config.php       —— Redis 配置（可选）
```

### 3. 创建 Webhook 配置（含密钥，不入库）

```bash
cd /www/wwwroot/luoteng.top.test
cp deploy/deploy.config.example.php deploy/deploy.config.php
# 修改 secret 为强随机串（生成命令：php -r "echo bin2hex(random_bytes(32));"）
# 确认 target_dir = /www/wwwroot/luoteng.top.test
vim deploy/deploy.config.php
```

### 4. 安装 Composer 依赖

```bash
# vendor/ 不在仓库中，首次需手动安装
cd /www/wwwroot/luoteng.top.test
php /www/server/php/82/bin/php composer.phar install --no-dev   # 或：composer install --no-dev
```

### 5. 初始化测试数据库

```bash
# 创建独立测试库，按顺序执行 sql/ 下的迁移脚本
mysql -u<用户名> -p <测试库名> < sql/add_legacy_6digit.sql
mysql -u<用户名> -p <测试库名> < sql/add_invite_table.sql
mysql -u<用户名> -p <测试库名> < sql/add_last_active.sql
mysql -u<用户名> -p <测试库名> < sql/optimize_indexes_final.sql
```

### 6. 配置 Nginx（宝塔）

在宝塔中添加测试站点，根目录指向 `/www/wwwroot/luoteng.top.test`：

- **域名**：建议用独立域名或子域名（如 `test.luoteng.top`），不要把测试环境绑到生产域名。
- **PHP 版本**：8.2（与生产一致）。
- **伪静态**：无需额外配置（原生 PHP 页面）。
- **Webhook 入口**：`https://test.luoteng.top/deploy/webhook.php` 必须可访问。若担心暴露，可添加 Nginx 规则限制仅允许 POST：

```nginx
location = /deploy/webhook.php {
    if ($request_method != POST) { return 405; }
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/tmp/php-cgi-82.sock;   # 以宝塔实际 socket 为准
}
```

### 7. 测试部署脚本可执行权限

```bash
chmod +x /www/wwwroot/luoteng.top.test/deploy/deploy.sh
bash /www/wwwroot/luoteng.top.test/deploy/deploy.sh /www/wwwroot/luoteng.top.test master
```

## 二、Gitee 端配置（一次性）

1. 打开 Gitee → 仓库 `luoteng-site` → **管理** → **WebHooks** → **添加 WebHook**
2. 填写：
   - **URL**：`https://test.luoteng.top/deploy/webhook.php`
   - **密码**：与 `deploy/deploy.config.php` 中的 `secret` 完全一致
   - **勾选事件**：Push
3. 保存后点击 **测试**，应返回 `{"ok":true,...}` 或至少 HTTP 200。
4. 测试 Webhook 时若返回 403，请检查密码是否一致；若返回 405，请确认 Gitee 发送的是 POST。

## 三、日常使用

```bash
# 本地开发 → 提交 → 推送（服务器会自动更新测试环境）
git add .
git commit -m "更新说明"
git push
```

验证自动部署是否生效：

```bash
# 在服务器查看部署日志
tail -n 30 /www/wwwroot/deploy-logs/webhook.log
```

## 四、安全注意事项

| 事项 | 说明 |
| --- | --- |
| Webhook 密钥 | 使用强随机串（32 字节 hex），切勿使用默认占位值 |
| 日志目录 | `/www/wwwroot/deploy-logs/` 需 `www` 用户可写 |
| 测试环境权限 | `deploy.sh` 会强制 `git reset --hard`，**切勿在生产目录执行** |
| 生产环境隔离 | 生产站点不部署 `deploy/webhook.php`，或部署后立即删除入口 |
| 敏感文件 | `deploy/deploy.config.php`、`config/db_config.php` 等已被 `.gitignore` 忽略，不会入库 |
| WebSocket | 若 `ws/` 代码有变更，将 `deploy.config.php` 中 `restart_ws` 设为 `true`，部署后自动重启麻将服务（会中断进行中的牌局） |

## 五、故障排查

| 现象 | 可能原因 | 处理 |
| --- | --- | --- |
| Webhook 测试返回 403 | 密码不一致 | 对比 Gitee 密码与 `deploy.config.php` 的 `secret` |
| 返回 500「缺少 deploy.config.php」 | 未执行第 3 步 | 复制 example 并填写 |
| 返回 429 | 上一次部署未完成 | 等待完成或手动检查进程 |
| git pull 失败（权限） | 目录属主不是 www | `chown -R www:www /www/wwwroot/luoteng.top.test` |
| composer 失败 | 网络或 vendor 缓存 | 手动在测试目录执行 `composer install --no-dev` |
| 部署后页面 500 | 敏感配置缺失 | 检查 `config/db_config.php` 等是否就位 |
