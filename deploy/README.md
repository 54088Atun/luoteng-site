# Webhook 自动部署说明

实现「本地提交 → Gitee → 服务器自动更新」的完整链路。

当前架构：**前端构建产物不入库，由本地构建后上传**（`frontend/dist` 已加入 `.gitignore`）；服务器 Nginx docroot 指向 `frontend/dist`（由 `deploy/publish-frontend.sh` 或手动 rsync 补齐），PHP API / 麻将 WS 由仓库代码提供。部署流程为「git 同步 + 可选 composer/重启」，**服务器不做前端构建**（2C2G 跑 vite build 易 OOM）。

## 架构

```
本地开发机                    Gitee                       服务器（宝塔）
┌──────────────┐   push   ┌──────────────┐   Webhook   ┌────────────────────────────┐
│ git commit   │ ──────▶ │ luoteng-site │ ───────────▶ │ webhook.php（校验 Token）   │
│ git push     │          │ 公开仓库      │  POST JSON   │   └─▶ deploy-worker.sh      │
└──────────────┘          └──────────────┘              │        └─▶ deploy.sh        │
        │                                                │            git 同步          │
        │ npm run build                                  │    （不构建前端）            │
        └── rsync dist/ ───────────────────────────────▶ │  <站点>/frontend/dist       │
             （publish-frontend.sh）                      └────────────────────────────┘
```

工作方式：
1. 前端改动 → 本地 `bash deploy/publish-frontend.sh --site=test --apply`（内部 `npm run build` + rsync 上传 `frontend/dist`）；代码本体（`frontend/src`）照常 commit / push。
2. 后端（`api/ ws/` 等）改动 → 直接提交，走 Webhook 自动同步。
3. **不要在服务器上构建前端**：`deploy.config.php` 的 `run_frontend_build` 保持 `false`。2C2G 机器上 `npm install + vite build` 峰值内存 1.5G+，会 OOM 并拖垮 PHP / MySQL / 麻将 WS。
4. WebSocket 代码变更时配置 `restart_ws=true`，部署后自动重启麻将服务（会短暂中断对局，重启后自动恢复）。

## 一、服务器端准备（一次性）

### 1. 创建站点目录并克隆仓库

```bash
cd /www/wwwroot
git clone git@gitee.com:Atun54088/luoteng-site.git luoteng.top.test
cd luoteng.top.test
mkdir -p uploads logs
```

> 推荐 Gitee → 仓库 → 管理 → 部署公钥管理中配置服务器公钥（`cat ~/.ssh/id_ed25519.pub`），只读权限即可。

### 2. 放置敏感配置（仓库已忽略，必须手动创建）

```bash
#   config/db_config.php   —— 数据库连接（测试库建议用独立的测试数据库）
#   api/ai-keys.local.php  —— AI 密钥
#   redis_config.php       —— Redis 配置（可选）
```

### 3. 创建 Webhook 配置

```bash
cp deploy/deploy.config.example.php deploy/deploy.config.php
# secret 改为强随机串（php -r "echo bin2hex(random_bytes(32));"）
# target_dir = /www/wwwroot/luoteng.top.test
# 可选：run_composer / run_frontend_build / restart_ws / serverchan_key
vim deploy/deploy.config.php
```

### 4. 安装依赖并补齐前端产物（首次）

```bash
# PHP 依赖
/www/server/php/82/bin/php /www/server/php/82/bin/composer install --no-dev   # 或 composer install --no-dev

# 前端产物：在【本地开发机】构建后上传，服务器不装 Node、不构建
# （在仓库根目录，本地执行）
bash deploy/publish-frontend.sh --site=test --apply
```

> 首次克隆后 `frontend/dist` 是空的（已不入库），**必须**先跑一次上面的发布脚本，否则 Nginx docroot 没有 `index.html`，站点直接 404。
> 服务器上不需要 `frontend/node_modules`；`deploy.sh` 的 `git clean` 已 `--exclude=frontend/dist`，上传的产物不会被后续部署清掉。

### 5. 初始化测试数据库

```bash
# 创建独立测试库，按顺序执行 sql/ 下的迁移脚本
mysql -u<用户名> -p <测试库名> < sql/add_legacy_6digit.sql
mysql -u<用户名> -p <测试库名> < sql/add_invite_table.sql
mysql -u<用户名> -p <测试库名> < sql/add_last_active.sql
mysql -u<用户名> -p <测试库名> < sql/optimize_indexes_final.sql
```

### 6. 配置 Nginx（宝塔）

在宝塔中添加测试站点，**网站目录/运行目录指向 `/www/wwwroot/luoteng.top.test/frontend/dist`**：

- **域名**：建议独立子域名（如 `test.luoteng.top`），不与生产混绑。
- **PHP 版本**：8.2（与生产一致；`/api/` 与 `.php` 走 PHP-FPM）。
- **SPA fallback**：非文件路由回退 `frontend/dist/index.html`（Vue history 路由必需）。
- **WebSocket 反代**：`location /ws → 127.0.0.1:8282`（麻将对局必需，附 Upgrade 头）。
- 完整参考见仓库内 `luoteng.top.nginx.conf`（测试站按同一结构复制，替换域名与绝对路径；仓库内无独立的测试站 conf 文件）。
- 配置里必须包含**敏感文件后缀拦截**与 **ACME 放行**两段（见「六、安全基线检查清单」），否则会分别导致密钥可被下载、证书自动续期失败。
- **Webhook 入口**：`https://test.luoteng.top/deploy/webhook.php` 必须可访问。若担心暴露，可限制仅 POST：

```nginx
location = /deploy/webhook.php {
    if ($request_method != POST) { return 405; }
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/tmp/php-cgi-82.sock;   # 以宝塔实际 socket 为准
}
```

### 7. 安装部署脚本与 WebSocket 服务

```bash
chmod +x /www/wwwroot/luoteng.top.test/deploy/deploy.sh
bash /www/wwwroot/luoteng.top.test/deploy/deploy.sh /www/wwwroot/luoteng.top.test master

# 麻将 WebSocket（systemd 托管，或 scripts/mj_ws.sh）
bash /www/wwwroot/luoteng.top.test/scripts/mj_ws.sh start -d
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
# 前端改动：本地构建 + 上传产物（产物不入库，不参与 git）
bash deploy/publish-frontend.sh --site=test --apply

# 代码改动（含 frontend/src）：正常提交推送，走 Webhook 自动同步
git add .
git commit -m "更新说明"
git push
```

> 顺序提示：先推送代码再发布前端，或反之都可，但**两端都要做**才完整 —— 只推代码会出现「源码已更新、线上页面还是旧构建」；只发前端会出现「页面是新的、后端行为还是旧的」。

验证自动部署是否生效：

```bash
tail -n 30 /www/wwwroot/deploy-logs/webhook.log
```

## 四、安全注意事项

| 事项 | 说明 |
| --- | --- |
| Webhook 密钥 | 使用强随机串（32 字节 hex），切勿使用默认占位值 |
| 日志目录 | `/www/wwwroot/deploy-logs/` 需 `www` 用户可写 |
| 测试环境权限 | `deploy.sh` 强同步模式会 `git reset --hard`，**切勿在生产目录执行** |
| 生产环境隔离 | 生产站点不部署 `deploy/webhook.php`，或部署后立即删除入口 |
| 敏感文件 | `deploy/deploy.config.php`、`config/db_config.php` 等已被 `.gitignore` 忽略，且 `deploy.sh` 的 `git clean` 用 `--exclude` 保护 |
| 运行态文件 | `artwork_categories.json`（分类词表）、`artwork_tags.json`（标签规范池）、`banners.json`（轮播）、`nav_items.json`（导航）、`site_settings.json` 等由后台写入、不入库；`deploy.sh` 的 `git clean` 已 `--exclude` 保护，新增此类文件时必须同步补 `--exclude`，否则部署会被清掉 |
| 构建产物 | `frontend/dist` **不入库**（本地构建后上传）。不要改回「提交 dist」：既污染评审印象，也让历史里混入构建后的密钥副本（本项目已发生并被清理）。`frontend/dist-deploy.zip` 为历史遗留，已废弃并出库 |
| 敏感信息入库 | 任何真实密钥都不得提交（赛道明文要求）。`.gitignore` 已覆盖 `api/ai-keys.local.php`、`api/deepseek.key`、`api/mail_config.local.php`、`config/db_config.php`、`redis_config.php`。**新增凭据类文件必须同步补 ignore 规则**；提交前可跑 `git diff --cached \| grep -iE 'sk-[A-Za-z0-9]{20,}'` 自检 |
| WebSocket | `ws/` 代码变更后把 `restart_ws` 设为 `true`，部署结束自动重启（对局自动恢复） |

## 五、故障排查

| 现象 | 可能原因 | 处理 |
| --- | --- | --- |
| Webhook 测试返回 403 | 密码不一致 | 对比 Gitee 密码与 `deploy.config.php` 的 `secret` |
| 返回 500「缺少 deploy.config.php」 | 未执行第 3 步 | 复制 example 并填写 |
| 返回 429 | 上一次部署未完成 | 等待完成或检查 worker 计划任务 |
| git pull 失败（权限） | 目录属主不是 www | `chown -R www:www /www/wwwroot/luoteng.top.test` |
| 前端改动线上没生效 | 只推了代码、没上传构建产物（`dist` 已不入库） | 本地执行 `bash deploy/publish-frontend.sh --site=test --apply`；用 `cat <站点>/frontend/dist/.build-info` 核对线上构建对应的提交 |
| 站点打开 404 / 空白页 | 新克隆或重建目录后 `frontend/dist` 为空（该目录已不入库） | 跑一次 `bash deploy/publish-frontend.sh --site=test --apply` |
| 后台改了分类/标签，前台看不到 | 根目录 `artwork_categories.json` / `artwork_tags.json` 不存在或不可写 | 确认站点根目录该文件存在且属主可写（`chown www:www`）；接口写入失败会返回「写入标签文件失败，请检查权限」 |
| 麻将 WS 连不上 / 房间不存在 | 站点缺 `/ws` 反代，或 WS 服务连的库与 API 不一致 | 按第 6 步补 `location /ws`；确认 WS 与 API 同库同服 |
| 部署后页面 500 | 敏感配置缺失 | 检查 `config/db_config.php` 等是否就位 |

## 六、安全基线检查清单（部署后必查）

> 背景：2026-09-19 发现测试站 `api/deepseek.key` 可被公网直接下载（纯文本文件，Nginx 原样输出）。
> 以下各项属「配置一漂移就失守」的点，建议每次新建站点或改动 Nginx 后逐条核验。

### 一键执行

```bash
# 1) Nginx 层加固（敏感后缀拦截 + ACME 放行）
bash deploy/security/harden-nginx.sh --dry-run   # 先看将要写入什么
bash deploy/security/harden-nginx.sh             # 执行（备份 → 写入 → nginx -t → reload → 校验）
bash deploy/security/harden-nginx.sh --verify    # 只校验，不改动
bash deploy/security/harden-nginx.sh --check-acme-dir  # 实测 ACME 落盘目录与 location root 是否一致

# 2) 密钥内联（强烈建议）：把 deepseek.key 内容内联进 ai-keys.local.php
php deploy/security/inline-ai-key.php /www/wwwroot/<站点>/api/ai-keys.local.php           # 预检（不写盘）
php deploy/security/inline-ai-key.php /www/wwwroot/<站点>/api/ai-keys.local.php --apply   # 执行
# 确认 AI 仍可用后再删：rm -f /www/wwwroot/<站点>/api/deepseek.key

# 3) 密钥轮换（两站已隔离 → 单站即为常规做法）
php deploy/security/rotate-ai-key.php /www/wwwroot/<站点>/api/ai-keys.local.php          # 预览
php deploy/security/rotate-ai-key.php /www/wwwroot/<站点>/api/ai-keys.local.php --apply  # 交互式粘贴新密钥
# 仅当两站确实共用同一把密钥、或想让两站同时换新时，才用成套模式：
# php deploy/security/rotate-ai-key.php --both --apply

# 4) 密钥审计（找出孤儿密钥 —— 轮换工具管不到的那一类）
php deploy/security/audit-ai-keys.php            # 本地扫描（配置 / shell 历史 / 归档 / 游离文件）
php deploy/security/audit-ai-keys.php --probe    # 加存活检查（GET /models，零 token）
# 退出码 1 = 存在「无人使用但仍有效」的密钥，需到控制台作废

# 5) 清理 shell 历史中的密钥明文（务必在控制台作废之后执行）
bash deploy/security/scrub-credentials.sh                              # 预览
bash deploy/security/scrub-credentials.sh --apply                     # 执行（先备份再原子替换）
bash deploy/security/scrub-credentials.sh --apply --only=<指纹>        # 只清理指定密钥

# 6) 巡检（已含 .key 与 ACME 探针）
SITE_URL=https://<站点> php scripts/site_scan.php
```

#### 必须先满足的前置条件：站点主配置要 include 自己的 extension 目录

`harden-nginx.sh` 把规则写进 `/www/server/panel/vhost/nginx/extension/<域名>/`，但 nginx 只会加载被 `include` 的文件。站点主配置里必须有这一行（宝塔通常在创建站点时自动写入，但并非所有站点都有）：

```nginx
include /www/server/panel/vhost/nginx/extension/test.luoteng.top/*.conf;
```

放在该站点 **HTTPS（`listen 443 ssl`）那个 `server {}`** 块内。加完执行 `nginx -t && nginx -s reload`，再跑 `harden-nginx.sh --verify` 复核。

三个注意点：

1. **绝不写成 `extension/*/*.conf`**。那会把另一个站点的规则也拉进本 server 块，其中 ACME location 的 `root` 指向另一个站点，轻则校验目录取错，重则同块内出现重复 `location` 使 `nginx -t` 直接失败。
2. **`include` 缺失时，HTTP 状态码无法暴露问题**。测试站的 `/api/deepseek.key` 在 include 缺失时仍返回 403，那是因为它主配置里另有一条旧规则在起作用 —— 看起来「通过」，实际新规则完全没生效。所以脚本把 include 检查列为「校验 0/3」，`--verify` 会显式报这一项。
3. **规则生效 ≠ ACME 就能续期**。还要确认 `location root` 与宝塔实际写入校验文件的目录一致，用 `--check-acme-dir` 实测（会在 `.well-known/acme-challenge/` 放一个临时探针文件并立即删除，回读到探针内容才算通过）。

三个脚本的安全设计：`harden-nginx.sh` 只写 extension 目录、不碰站点主配置，改动前备份到 `/root/nginx-hardening-backup-<时间戳>/`，`nginx -t` 不通过则自动撤销本次新增文件且不 reload；`inline-ai-key.php` 默认只预检不写盘，`--apply` 时先备份（`/root/ai-keys-backup-<时间戳>/`，目录 0700、文件 0600）再写，写后回读比对密钥指纹，不一致自动还原，全程只输出指纹不输出明文；`rotate-ai-key.php` 同理，且额外做三重防呆（新旧密钥相同则拒绝、长度不足则拒绝、含非预期字符则拒绝），并支持隐藏输入使密钥不进入 shell 历史与进程参数。

关于 `rotate-ai-key.php`：**两站已于 2026-09-19 完成密钥隔离（生产与测试指纹不同），因此单站轮换是常规做法**，不会影响另一站。`--both` 成套模式保留给两种情形：两站确实共用同一把密钥，或想让两站同时换用同一把新密钥。

若两站共用密钥却只换了一站，不会立刻报错，而脚本随后会提示作废旧密钥 —— 未轮换的那一站会静默降级到 FAQ 兜底（`configured` 仍为 `true`），表现为「客服还能答但答得不准」，极难察觉。为此脚本会**实际读取另一站配置**判断是否共用：共用则主动警告，并在收尾时明确输出「不要作废旧密钥」并列出仍在使用的站点；仅当无人使用该指纹时才提示可以作废。判定基于真实读取而非「轮换了几个文件」的推测。

成套模式采用「全部先备份 → 逐个写盘 → 逐个回读比对」，任一步失败即回滚已改文件，不会留下「生产已换、测试还是旧密钥」的半完成状态。

交互模式下运行后会提示粘贴新密钥，输入不回显。若走 `--from-file` 方式，脚本结束时会提醒删除该文件。轮换完成后**必须立即验证各站 AI 可用**（脚本会打印对应的 curl 命令），再去服务商控制台作废旧密钥 —— 顺序反了会导致线上 AI 中断。站点对可通过 `AI_KEYS_SITE_PAIR` 环境变量覆盖（冒号分隔），默认已内置本项目两站路径。

**轮换时容易漏掉的三处（血泪教训，务必一并处理）**

1. **孤儿密钥要单独回收**。曾经出现在 shell 历史里的密钥不属于任何站点配置，`rotate-ai-key.php` 管不到它。轮换后应确认服务商控制台里**没有不再使用却仍有效的密钥**。判定办法：用指纹逐一做 `GET /models` 纯认证检查（零 token），401/403 即已失效、200 说明仍可被盗用。
2. **`/root/.bash_history` 会留下明文密钥**。`rotate-ai-key.php` 的隐藏输入能避免这一幕，但**手动 `echo -n 'sk-...' > deepseek.key` 一定会被记录**（且受 `HISTFILESIZE` 限制会长期留存）。处理顺序很重要：**必须先到控制台作废、再清理历史** —— 反了会失去核对作废对象的依据。
3. **`--from-file` 的源文件与归档副本**。脚本会把旧配置备份到 `/root/ai-keys-backup-<时间戳>/`（权限 0600，仅 root 可读）。旧密钥作废后其中的明文即为死数据，可保留作回滚；但若该密钥**尚未作废**，这些副本就是活的明文凭据，需一并纳入处理范围。

写盘前会执行**密钥有效性预检**（默认开启，`--skip-preflight` 可关）：用 `GET /models` 做纯认证检查，**零 token 消耗**（已实测有效密钥返回 200、无效返回 401）。这一步针对的是轮换最隐蔽的风险 —— 换上一把无效密钥后，接口不会报错，而是静默降级到 FAQ 兜底（`configured` 仍为 `true`），表现为「客服还能答但答得不准」，很难第一时间发现。预检被拒（401/403）时脚本直接中止且不写盘。注意该检查需要 curl 扩展：系统自带 PHP 可能没有，请用站点同款解释器（宝塔通常为 `/www/server/php/82/bin/php`）；若确实无 curl，脚本会提示并跳过预检继续执行（不阻断）。

为什么「密钥内联」是关键：`location /api/` 的 `try_files` 会把该目录下的非 `.php` 文件当静态文件原样输出，所以 `api/deepseek.key` 能否被下载**完全取决于 Nginx 规则是否完好**（连 include 那一行都不能少）。内联后密钥只存在于 `.php` 内（由 PHP-FPM 执行，源码永不输出），即使拦截规则全部失效也不泄露。

| # | 检查项 | 合格标准 | 核验命令 |
| --- | --- | --- | --- |
| 1 | 凭据文件不可达 | `/api/deepseek.key`、`/api/ai-keys.local.php` 均返回 403，且响应与「不存在的路径」不同 | `curl -sI https://站点/api/deepseek.key \| head -1` |
| 2 | 拦截规则位置 | 规则写在宝塔 `extension/<域名>/` 目录，而非站点主配置（主配置会被面板重存覆盖） | `ls /www/server/panel/vhost/nginx/extension/<域名>/` |
| 3 | 密钥不在 web 目录 | 优先「密钥内联进 `api/ai-keys.local.php`」；`api/` 下无 `*.key` 纯文本文件 | `find /www/wwwroot/<站点>/api -name '*.key'` |
| 4 | 密钥文件权限 | 若确需保留独立密钥文件：属主 `www:www`、权限 `640` | `ls -l /www/wwwroot/<站点>/api/*.key` |
| 5 | `sslVerify` 不存在 | `ai-keys.local.php` 中**无** `sslVerify` 键（不设置即严格校验） | `cd /www/wwwroot/<站点> && php -r '$c=require "api/ai-keys.local.php"; var_dump(isset($c["sslVerify"]),isset($c["deepseek"]["sslVerify"]));'` |
| 6 | `endpoint` 为官方域名 | `deepseek.endpoint` 的域名是 `api.deepseek.com` | `cd /www/wwwroot/<站点> && php -r '$c=require "api/ai-keys.local.php"; echo parse_url($c["deepseek"]["endpoint"],PHP_URL_HOST);'` |
| 7 | 两站密钥隔离 | 测试站与生产站密钥哈希不同 | `md5sum /www/wwwroot/luoteng.top/api/deepseek.key /www/wwwroot/luoteng.top.test/api/deepseek.key` |
| 8 | ACME 续期可达 | 校验地址返回 404 或校验文件内容，**不得**返回 SPA 的 200 HTML | `curl -sI https://站点/.well-known/acme-challenge/probe \| head -1` |
| 9 | 子域经 CDN（ESA）接入 | 三项同时满足：子域在 ESA 站点域名列表且代理加速、边缘证书 SAN 覆盖该主机名、回源 Host = 该子域。`curl -sI`（**不带** `-k`）返回 200 且 `Server: ESA`；边缘证书 subject 为 `CN=该子域` | `echo \| openssl s_client -connect 子域:443 -servername 子域 2>/dev/null \| openssl x509 -noout -subject` |

补充说明：

- 第 5、6 项命令只打印布尔值与域名，**不输出密钥内容**；第 7 项用哈希对比即可判断是否共用密钥，同样不泄露内容。
- 测试站 `api/ai-keys.local.php` 若采用 `file_get_contents('deepseek.key')` 形式读取，该文件属主必须是 PHP-FPM 运行用户（宝塔为 `www`）且不可被 web 直接访问，否则会分别导致「读不到密钥」与「密钥可下载」。
- `deploy.sh` 结尾的 `chmod -R u+rwX,go+rX` 会把敏感文件从 640 放宽回 644，脚本已在同一处对 `api/deepseek.key`、`api/ai-keys.local.php`、`config/db_config.php` 单独收紧回 640。但**不要依赖权限位阻挡下载**：Nginx worker 以 `www` 运行，属主可读即可被读出，真正的边界是拦截规则与密钥内联。
- 拦截规则务必放在宝塔 `extension/<域名>/` 目录而非站点主配置：面板重存站点配置会覆盖手改内容，extension 目录不受影响。
- **ACME 续期有两个独立故障点，排查时别混淆**：
  1. **规则未被 include**：`extension` 目录未被主配置 include 时，放行规则不生效，`/.well-known/acme-challenge/<任意名>` 返回 200 HTML（SPA 回退页）而非 404。
  2. **宝塔 Lua 的 root 依赖**：宝塔的 ACME 校验走 `well-known/<域名>.conf` 里的 Lua，它读取 `ngx.var.document_root`。若站点 server 级 `root` 指向 `frontend/dist`（本项目的常见做法），而 ACME 校验文件落在**项目根**，Lua 就找不到文件 —— 此时即使 include 齐全，续期仍会失败。生产站 server 级 root 就是项目根，所以一直正常；测试站不是，这是两站差异的根源。
  判断依据：在项目根 `.well-known/acme-challenge/` 放一个探针文件并回读，**能读到内容**才算 `location` 的 root 指对了。可执行 `bash deploy/security/harden-nginx.sh --check-acme-dir` 自动完成该检查。
  本项目的可靠做法是 `extension` 里那条 `location ^~ /.well-known/acme-challenge/ { root <项目根>; try_files $uri =404; }`：root 显式指回项目根，不依赖 server 级 root 与 Lua 的组合，行为确定。
- **两站主配置的 include 必须按域名分别写**：`include /www/server/panel/vhost/nginx/extension/<本站域名>/*.conf;`。写成 `extension/*/*.conf` 会把另一站点的规则（含指向另一站点的 ACME location root）拉进本 server 块，导致 duplicate location 或校验目录取错。
- **子域接入 CDN（阿里云 ESA）必须「三件套」齐全，缺一即失守**：
  1. **域名在站点列表**：该子域已加入 ESA 站点域名列表并开启「代理加速」；否则边缘无该主机名的路由，回落到主域站点或直接 530。
  2. **边缘证书覆盖主机名**：ESA 边缘证书的 SAN 必须包含该子域（用源站 fullchain/privkey 上传，或申请覆盖该主域的免费证书）。**源站证书正确 ≠ 边缘证书正确**——本项目实测过源站 SAN 正常但公网经 CDN 回落到主域 `CN=www.luoteng.top`、浏览器报 `ERR_CERT_COMMON_NAME_INVALID`。此时**根因在边缘，不在源站**，改服务器 nginx/证书无用。
  3. **回源 Host 正确**：回源 Host 必须是该子域、协议 HTTPS、端口 443；写成主域会导致源站 SNI 不匹配、握手失败。
  典型症状对照：证书回落到主域 → 第 2 项没配；边缘直接 **HTTP 530**（`Server: ESA`）→ 第 1/3 项没配。核验务必用 `curl -sI https://子域`（**不带** `-k`，带 `-k` 会掩盖证书错误）。
- **reload 后勿立即校验**：`nginx -s reload` 是平滑重启，存量连接仍由旧 worker 处理。改完配置立刻发起探测可能拿到旧结果（本项目实测出现过「首次 200、重测 404」）。判断配置是否生效需用新连接复测。

