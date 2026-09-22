# 清单 B 执行手册：luoteng.top 接入 CDN（含 HTTP/3）

> 目标：源站不再直连用户，改由 CDN 边缘承接 TLS/HTTP2/HTTP3，源站专注动态与回源。
> 依据：`output/W5-P0-2HTTP3与CDN方案.md` 第五节。
> 源站：`8.137.12.37`（Ubuntu 24.04 + 宝塔 + nginx + PHP 8.2 + Redis）
> 编写时间：2026-09-22

---

## 0. 职责边界

| 步骤 | 内容 | 执行方 |
| --- | --- | --- |
| 1 | 选厂商/套餐、确认备案 | **你**（需账号与主体信息） |
| 2 | 放行回源 IP、确认 443 回源可用 | 我（源站侧）+ 你（控制台填回源） |
| 3 | 缓存规则 | 你（控制台）；配置值见本手册第 4 节 |
| 4 | SSE/WebSocket 特殊规则 | 你（控制台）；配置值见第 5 节 |
| 5 | 改 CNAME 切换 | **你**（DNS 在阿里云万网） |
| 6 | 回滚 | **你**；命令见第 7 节 |

---

## 1. 源站现状（已实测，无需重复核查）

| 项 | 现状 | 对接 CDN 的影响 |
| --- | --- | --- |
| 监听 | `0.0.0.0:80` + `0.0.0.0:443`（nginx） | 正常，可直接作回源 |
| 回源证书 | `CN=www.luoteng.top`，SAN 含 `luoteng.top`，Let's Encrypt，2026-11-10 到期 | 回源走 HTTPS 可被 CDN 校验通过；**到期前需续签** |
| TLS 版本 | `TLSv1.2 TLSv1.3` | 满足主流 CDN 回源要求 |
| 80 端口 | 301 跳 443 | 回源协议**必须选 HTTPS**，否则 CDN 拿到 301 会多一跳甚至失败 |
| 防火墙 | UFW active，`80/tcp`、`443/tcp` 对所有来源 ALLOW | 回源天然放行；因 CDN 无固定回源段，**不按「仅放行回源段」收紧**，改用第 6 节回源密钥防护 |
| 已加载模块 | `http_realip_module` / `http_v2_module` / `http_ssl_module` | v2/ssl 满足回源；**realip 已弃用**（阿里云 CDN 无固定回源段，见第 6 节） |
| 强缓存头 | `/assets/*` `max-age=2592000, immutable`；`/images/*` `max-age=31536000, immutable`；音视频 `max-age=2592000` | 与第 4 节缓存规则一一对齐 |
| 弱缓存头 | HTML/PHP `no-cache, must-revalidate`；`/api/*` `no-store` | 与第 4 节"不缓存/遵循源站"对齐 |
| SSE | `/api/ai-proxy.php` 返回 `text/event-stream` + `X-Accel-Buffering: no` | CDN 侧仍需关缓冲，见第 5 节 |
| WebSocket | 前端走 `wss://<host>/ws` → 反代 `127.0.0.1:8282`，`proxy_buffering off` | CDN 须开启 WebSocket 透传 |
| Access Log | 主日志 `luoteng.top.log`（面板原格式，**保持不动**）；本轮新增并行 JSON 日志 `luoteng.top.cdn.log`（格式 `lt_cdn`） | 切换后直接对比 `client_ip` 与 `remote_addr` 即可核对回源真实 IP |

### 已完成的源站就绪动作（均已上线生产并实测）

1. **删除生产 SSE 探针**：`lt_ssetest_9f3a.php` 已不存在（`No such file or directory`）。
2. **PHP 侧真实 IP 归一化 + 回源密钥已预置**（代码与密钥均已上线生产）：
   - 仓库：`lib/client_ip.php`（归一化内核）+ `config/cdn_local.php.example`（部署模板）
   - 接入点：`config.php`、`api/visit_log_lib.php`、`api/email_token_lib.php`、`api/open/leaderboard.php`、`api/log_error.php`、`api/admin/mysql.php` 共 6 处客户端 IP 读取统一走 `client_ip()`
   - 信任模式 `off`（默认）/ `secret`（推荐）/ `trust`；`off` 下**零行为变更**，等价原 `$_SERVER['REMOTE_ADDR']`
   - 生产落盘核验：`lib/client_ip.php`(9781B, `www:www`)、`config.php:4` 含 `require_once __DIR__ . '/lib/client_ip.php';`
   - **回源密钥已预置（第 6.3 节前置动作，本轮完成）**：`config/cdn_local.php` 已创建于生产（965B，`www:www 640`，被 `.gitignore` 忽略且 `deploy.sh` 的 `git clean` 显式排除），内容为 `mode=secret` + `secret_header=X-LT-Origin-Token` + 64 位随机 `secret_value`（**密钥值见交付说明，勿写入本文件**）
     - 预置安全性：`secret` 模式在「密钥半配」时自动降级 `off` 并置 `_degraded`；未接 CDN 期间 `ali-cdn-real-ip` 为空，`client_ip()` 退化为 `REMOTE_ADDR`，与切换前行为一致
     - 头名归一化：配置里写 HTTP 头名 `X-LT-Origin-Token` 或 `$_SERVER` 键名 `HTTP_X_LT_ORIGIN_TOKEN` 均可，内部统一归一化（修复点：不归一化会导致 `isset($_SERVER['X-LT-Origin-Token'])` 永假、`secret` 静默失效）
   - 自测：生产 `php scripts/client_ip_selftest.php --run` → **通过 42 项，失败 0 项**（含伪造头未受信被忽略、secret 半配降级、头名归一化、生效配置自洽性、IP 归一化各类边界）；全部改动文件 `php -l` 均 `No syntax errors detected`
   - **带密钥头实测（生产，2026-09-22）**：
     - 带 `X-LT-Origin-Token` + `ali-cdn-real-ip: 203.0.113.7` POST `/api/log_error.php` → 落盘 `"ip":"203.0.113.7"`（**采信回源透传头**）
     - 不带密钥头 + `ali-cdn-real-ip: 203.0.113.8` → 落盘 `"ip":"8.137.12.37"`（**回退 `REMOTE_ADDR`，伪造头被拒**）
     - 探测残留已清理；`/` 200（24ms）、`/api/open/leaderboard.php` 200
3. **nginx 侧 CDN 感知日志**（已上线生产，`nginx -t` 通过 + `reload` 完成）：
   - `deploy/nginx/0.luoteng-cdn-log.conf`（http 上下文，由 `nginx.conf` 的 `include /www/server/panel/vhost/nginx/*.conf;` 加载）：`map $http_ali_cdn_real_ip $lt_client_ip` 归一化 + `log_format lt_cdn`（JSON）
   - `deploy/nginx/extension/luoteng.top/zz-cdn-origin.conf`：仅一行生效内容 `access_log /www/wwwlogs/luoteng.top.cdn.log lt_cdn;`
   - 生产实测：直连时 `client_ip == remote_addr ==` 来源 IP、`ali_cdn_real_ip` 为空 → **未接 CDN 前记录语义不变**
4. **旧 realip 配置已下线**：仓库与生产的 `zz-realip-cdn.conf` 均已删除（方案作废，原因见第 6 节）。
5. **生产代码同步链路已确认安全**（重要运维事实）：生产走 **Gitee Webhook 自动部署**（`/deploy/webhook.php` → `deploy-worker.sh` → `deploy.sh`），且 `deploy/deploy.config.php` 为 `safe_pull=true` → 仅 `merge --ff-only`，**不 `reset --hard`、不 `git clean`**；同时在 `deploy.sh` 的 `git clean` 排除项中显式加入 `config/cdn_local.php`，该路径也已写入 `.gitignore`。因此后续启用 `secret` 模式时，回源密钥文件**不会**被自动部署或强同步误删。

---

## 2. 已确认前提

- [x] CDN 厂商与套餐（**阿里云 CDN**）
- [x] 域名备案状态（`luoteng.top` **已 ICP 备案**）
- [x] 加速范围：**全站加速**（含 `/api`、`/ws`）
- [x] 回源方式：**IP 直填 `8.137.12.37`**（自建源站，端口 `443`）

> 备案提示：国内厂商（阿里云/腾讯云）要求加速域名已完成 ICP 备案，且备案主体与账号实名一致；未备案只能用海外节点（如 Cloudflare），国内访问质量与 h3 收益都会打折。

---

## 2.5 交给你的控制台逐项清单（可以开始了）

> 源站侧已全部就绪并验收通过，以下全部在**阿里云 CDN 控制台**完成。逐项照抄即可；完整版见文末**附录 A**。

**回源密钥（本次唯一需要你复制的敏感值）**

```text
回源头名称： X-LT-Origin-Token
回源头取值： 671b6586c74ee8c0f88044a74b978edb4d34a8f027de971b4bc58b1ffe3b6cae
```

> 该值已同时写入源站 `config/cdn_local.php`，两侧必须完全一致（区分大小写、不要带空格）。

| 顺序 | 位置（CDN 控制台 → 域名管理 → `luoteng.top`） | 要做什么 | 取值 |
| --- | --- | --- | --- |
| 1 | 回源配置 → 源站信息 | 源站类型 / 地址 / 端口 | IP 自建源站 / `8.137.12.37` / `443` |
| 2 | 回源配置 → 回源协议 | 协议 | **HTTPS** |
| 3 | 回源配置 → 回源 Host（SNI） | 回源 Host | `luoteng.top` |
| 4 | 回源配置 → 自定义回源头 | **新增请求头** | 名称 `X-LT-Origin-Token`，取值见上方，作用域「全部文件」 |
| 5 | 回源配置 → 回源超时 | 连接 / 读 | 5s / 60s |
| 6 | 缓存配置 | 规则 1–8 | 照抄第 4 节表格 |
| 7 | 缓存配置 → 忽略参数 | 缓存键不带 query | 仅静态后缀开；`/api/`、HTML **不开** |
| 8 | 缓存配置 → Range 回源 | 开启 | 音视频拖动依赖 |
| 9 | 性能优化 → 智能压缩 | 压缩开关 | HTML/CSS/JS/JSON 开；**`text/event-stream` 必关** |
| 10 | 性能优化 → WebSocket | 开关 + 超时 | 开；`/ws` 超时 ≥ 300s |
| 11 | 性能优化 → QUIC/HTTP3 | 开关 | 开 |
| 12 | 访问控制 → Referer 防盗链 / URL 鉴权 | 建议开启 | 见第 6.5 节 |
| 13 | 域名管理 → CNAME | 先用 **300s** TTL 解析 | 见第 7 节切换流程 |

**做完 1–12 后先别急着切 CNAME**：先告诉我，我会从源站侧核对回源头与密钥是否已正确透传（观察日志中 `ali_cdn_real_ip` 是否出现），确认无误再执行第 13 步切换，把风险窗口压到最小。

---

## 3. 回源配置（第 2 步）

| 配置项 | 取值 | 原因 |
| --- | --- | --- |
| 源站类型 | IP，`8.137.12.37`（自建源站） | 域名是 CNAME 加速域名，不能自指 |
| 回源端口 | `443` | 80 有 301 跳转 |
| 回源协议 | **HTTPS** | 见上 |
| 回源 Host / SNI | `luoteng.top`（与证书 SAN 一致） | 证书 SAN 含 `luoteng.top`、`www.luoteng.top`，两者皆可 |
| 回源超时 | 连接 5s / 读 60s（SSE 路径另设，见第 5 节） | 动态接口足够 |
| 回源重试 | 开（1 次） | 单机源站，避免放大 |
| 回源跟随 301 | 关（协议已是 HTTPS，不需要） | 减少无谓跳转 |

**源站侧动作**：真实 IP 归一化（nginx 日志 + PHP）**已在生产上线并实测通过**，无需等待回源 IP 段；接入后按第 6 节启用 PHP `secret` 模式并在 CDN 加自定义回源头即可。

---

## 4. 缓存规则（第 3 步）

优先级从上到下，规则一旦命中即停止。**CDN 缓存优先于源站响应头**，所以要显式写「遵循源站」而不是依赖源站头。

| 优先级 | 类型 | 匹配 | 缓存过期 | 说明 |
| --- | --- | --- | --- | --- |
| 1 | 目录 | `/api/` | **不缓存** | 含 `ai-proxy.php`、`sse_*`、`site_status.php`、开放接口 |
| 2 | 目录 | `/ws` | **不缓存** | WebSocket 握手，走第 5 节透传 |
| 3 | 后缀 | `js,css` | 30 天（2592000s） | 与源站 `immutable` 对齐；文件名带 hash，可长缓存 |
| 4 | 后缀 | `png,jpg,jpeg,gif,webp,svg,ico,avif` | 365 天（31536000s） | 与源站 `/images/` 头对齐 |
| 5 | 后缀 | `woff,woff2,ttf,eot,otf` | 365 天 | 字体 |
| 6 | 后缀 | `mp3,mp4,webm,ogg,m4a` | 30 天 | 音视频；**保留 Range 透传**，否则拖动进度条失效 |
| 7 | 后缀 | `html,htm` | 遵循源站 | 源站为 `no-cache, must-revalidate` |
| 8 | 默认 | `*` | 遵循源站 | SPA 回退路由（`/gallery` 等无后缀路径返回 HTML）必须落到这条 |

**必须同时打开**

- 忽略 URL 参数（缓存键不带 query）：仅对第 3–6 条静态后缀开启；`/api/` 与 HTML 不开启。
- Range 回源：音视频拖动依赖它，需与源站 `Accept-Ranges: bytes` 配合。
- 智能压缩：对 `text/html`、`css`、`js`、`json` 开；**对 `text/event-stream` 必关**（见第 5 节）。

---

## 5. 特殊规则：SSE 与 WebSocket（第 4 步）

### 5.1 SSE `/api/ai-proxy.php`

| 配置项 | 取值 | 原因 |
| --- | --- | --- |
| 缓存 | 不缓存 | 同 `/api/` 规则 1，需确认未被静态规则截胡 |
| 压缩 | **关闭** | 压缩会攒包，流式输出变成"憋一段吐一段" |
| 缓冲/分块 | **关闭 CDN 缓冲**（阿里云为关闭"分片回源/智能压缩"、腾讯云为"不缓存+关闭压缩"） | 源站已发 `X-Accel-Buffering: no`，CDN 侧同样必须关 |
| 读超时 | **≥ 300s** | 源站 nginx `fastcgi_read_timeout 300`；CDN 侧若默认 60s 会在长回答中途断流 |
| 连接超时 | 5s | — |

> 验收：切换后用 `curl -N https://luoteng.top/api/ai-proxy.php` 观察 token 是否**逐字到达**而非一次性吐出；同时确认响应头仍带 `text/event-stream`。

### 5.2 WebSocket `/ws`

- 开启 CDN 的 **WebSocket 支持**（阿里云 CDN 域名配置 → 性能优化中有该开关；腾讯云默认支持）。
- `/ws` 规则设为**不缓存**、**超时 ≥ 300s**（麻将房间长连接空闲时不能被动断开）。
- 前端无需改动：仍是 `wss://<host>/ws`。
- 验收：打开对局页面，控制台 Network → WS 看到 `101 Switching Protocols`，且能正常收发房间消息。

### 5.3 HTTP/3

- 在 CDN 控制台开启 **QUIC/HTTP3**（开启后边缘自动下发 `Alt-Svc`）。
- 仅边缘支持即可，**源站无需 HTTP/3**，所以自建 nginx QUIC（清单 A）不需要了。
- 验收：`curl -I --http3 https://luoteng.top/` 返回 `HTTP/3 200`；浏览器 DevTools 协议列显示 `h3`。
- 说明：`curl --http3` 需带 HTTP/3 支持的构建；本地 Windows 的 curl 若不支持，改用 Chrome DevTools 的 Protocol 列核对。

---

## 6. 真实客户端 IP（源站侧，已上线生产）

### 6.1 为什么弃用 `realip` 模块

原方案是「填 `set_real_ip_from <CDN 回源段>` → 让 `ngx_http_realip_module` 改写 `$remote_addr`」。接入阿里云 CDN 后该方案**不成立**：

- 阿里云 CDN **不公布固定的回源 IP 段**。L2 回源 IP 是动态的；`DescribeL2VipsByDomain` 要求域名日峰值带宽 ≥ 1 Gbps 且需提工单，人工申请通道已停止。
- 官方明确**不建议**源站做回源 IP 白名单，推荐直接**读取 `ali-cdn-real-ip` 请求头**（官方示例即 `log_format` 加 `$http_ali_cdn_real_ip`，或 `location` 内 `set $real_ip $http_ali_cdn_real_ip`）。
- `ngx_http_realip_module` 在无 `set_real_ip_from` 时不激活；要启用就必须写可信来源，而唯一能覆盖动态回源 IP 的写法是 `0.0.0.0/0`——**触碰安全红线**（见 6.5）。

结论：**弃用 nginx `realip` 模块**，不接受任何「网络层可信来源」，改为在应用层按需采信阿里云官方回源头。

### 6.2 两层归一化（当前架构）

| 层 | 载体 | 作用 | 当前状态 |
| --- | --- | --- | --- |
| nginx | `0.luoteng-cdn-log.conf` 的 `map $http_ali_cdn_real_ip $lt_client_ip` | 日志同时留 `client_ip`（归一化后）与 `remote_addr`（原始），便于逐行核验 | **已上线** |
| PHP | `lib/client_ip.php` 的 `client_ip()` | 业务取真实 IP（访客统计、限流、登录锁定、邮件令牌绑定） | **已上线生产，默认 `off`**（零行为变更） |

归一化规则：`ali-cdn-real-ip` 有值则采用，为空回落 `$remote_addr` / `REMOTE_ADDR`；头值做净化（去端口、去方括号与 zone-id、IPv4-mapped 还原、XFF 取最左）。

### 6.3 启用 PHP `secret` 模式（推荐）

> **状态：源站侧已完成预置（2026-09-22）**。第 1–2 步已在生产执行完毕，你只需做第 3 步（控制台加回源头），切换 CNAME 后密钥校验立即生效。

1. 生成回源密钥：

   ```bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

2. 创建 `config/cdn_local.php`（该文件已在 `.gitignore` 中，不入库）：

   ```bash
   cp config/cdn_local.php.example config/cdn_local.php
   ```

   ```php
   <?php
   return [
       'mode'          => 'secret',             // off | secret | trust
       'secret_header' => 'X-LT-Origin-Token',  // 与 CDN 自定义回源头同名
       'secret_value'  => '<上一步生成的 64 位十六进制>',
       'allow_xff_fallback' => false,
   ];
   ```

   **生产现状**：该文件已存在（`www:www 640`，965B），`mode=secret`、`secret_header=X-LT-Origin-Token`、`secret_value` 为已生成并交付给你的 64 位十六进制串。头名写 HTTP 头名或 `$_SERVER` 键名都可，内部会归一化。

3. CDN 侧：域名管理 → 目标域名 → **回源配置 → 自定义回源头**，新增请求头 `X-LT-Origin-Token: <同一密钥>`，作用域「全部文件」。

4. 生效方式：PHP 无需重启，下一请求即读取新配置。

模式语义：

| mode | 行为 | 适用 |
| --- | --- | --- |
| `off`（默认） | 完全不看 CDN 头，等价 `REMOTE_ADDR` | 过渡、排查，零行为变更 |
| `secret`（推荐） | 仅当回源请求**带正确密钥头**时才采信 `ali-cdn-real-ip`，否则忽略 | 生产 |
| `trust` | 不校验密钥，直接采信 CDN 头 | 无密钥时的临时过渡 |

边界：密钥只配一半（PHP 配了、CDN 未配）→ 请求不带密钥头 → 自动降级为 `off`，并在 `client_ip_config()` 返回 `_degraded` 标记，便于排查。

### 6.4 验证

> **注意**：nginx 侧的 `luoteng.top.cdn.log` 里 `client_ip` 字段是**无条件**读 `ali-cdn-real-ip` 的（map 不校验密钥），因此它只能核对「回源链路是否透传了该头」，**验不出密钥校验是否生效**。密钥校验必须看 PHP 侧的落盘结果。

**A. nginx 层（回源链路核对）**：

```bash
curl -s -H 'ali-cdn-real-ip: 203.0.113.7' https://luoteng.top/ -o /dev/null
tail -n 3 /www/wwwlogs/luoteng.top.cdn.log
# 期望 client_ip == 203.0.113.7，remote_addr == 实际回源来源 IP
```

**B. PHP 层（密钥校验核对，用 `client_ip()` 落盘的接口观测）**：

```bash
# 带密钥 → 采信回源透传头
curl -s -o /dev/null -X POST -H 'Content-Type: application/x-www-form-urlencoded' \
  -H 'X-LT-Origin-Token: <密钥>' -H 'ali-cdn-real-ip: 203.0.113.7' \
  -d type=cdnprobe -d message=with-token https://luoteng.top/api/log_error.php

# 不带密钥 → 伪造头必须被拒，回落 REMOTE_ADDR
curl -s -o /dev/null -X POST -H 'Content-Type: application/x-www-form-urlencoded' \
  -H 'ali-cdn-real-ip: 203.0.113.8' \
  -d type=cdnprobe -d message=no-token https://luoteng.top/api/log_error.php

tail -n 2 logs/client_errors/$(date +%F).log
# 期望：with-token 行 ip == 203.0.113.7；no-token 行 ip == 回源来源 IP（非 203.0.113.8）
sed -i "/cdnprobe/d" logs/client_errors/$(date +%F).log   # 清理探测残留
```

**C. 单元自测**：

```bash
php scripts/client_ip_selftest.php --run   # 期望：通过 42 项，失败 0 项
```

验收项：

- 带密钥 + `ali-cdn-real-ip` → PHP `client_ip()` == `203.0.113.7`（已实测通过）
- 不带密钥 + 伪造 `ali-cdn-real-ip` → PHP 回落为 `REMOTE_ADDR`，伪造头被拒（已实测通过）
- 源站直连（无任何 CDN 头）→ `client_ip == remote_addr`，与切换前一致
- `/api/open/leaderboard.php` 限流按真实客户端 IP 生效（30 次/60 秒），不再全体共用一个回源 IP

### 6.5 安全红线与风险缓解

**红线**：绝不做「无条件信任任意来源」的配置——包括 nginx `set_real_ip_from 0.0.0.0/0` 与 PHP `mode=trust` 长期开启。二者等价于把 IP 判定权交给任何人，限流与访客统计全部失效。

**直连风险**：攻击者若探知源站 IP，可绕过 CDN 直连并伪造 `ali-cdn-real-ip`。缓解按优先级：

1. **回源密钥（`mode=secret`，首选）**：直连伪造者拿不到密钥，头值不匹配即被忽略；不依赖知道回源网段。
2. **URL 鉴权 / Referer 防盗链**：CDN 控制台开启，源站只接受带签名或合法 Referer 的回源请求。
3. **隐藏源站 IP**：回源可走不公开解析的独立回源域名，或把源站置于 WAF/高防之后，降低源站 IP 暴露概率。
4. **防火墙兜底（能力有限）**：因阿里云无固定回源段，**无法**按「只放行回源段」实现；保持全放行并依赖第 1、2 层即可，不要为收紧而误拒回源。

---

## 7. 切换与回滚（第 5、6 步）

### 切换前

1. DNS 在阿里云万网（NS `dns29/dns30.hichina.com`），当前 `luoteng.top` 与 `www.luoteng.top` A → `8.137.12.37`，TTL 586 / 600。
2. **先把 TTL 调到 300 秒**，等待旧 TTL 过期（约 10 分钟），再改 CNAME——否则全量生效前的错误都要等 10 分钟才能修正。
3. 记录当前 A 记录值备查（回滚只需改回 IP，不需要重新解析）。
4. 源站侧按第 6.3 节启用 `secret` 回源密钥，并在 CDN 加同名自定义回源头（切 CNAME 前配好，避免切换瞬间走降级路径）。

### 切换

1. 把 `luoteng.top`（必要时含 `www`）由 A 记录改为厂商下发的 CNAME。
2. 观察 24 小时，重点核对：
   - 首页/对局/画廊正常，无 404 或样式错乱
   - `/api/ai-proxy.php` 逐字流式、不断流
   - `/ws` 长连接可建立、可收发
   - `Alt-Svc` 出现、Chrome 协议列为 `h3`
   - `luoteng.top.cdn.log` 中 `client_ip` == 真实客户端公网 IP，且 `ali_cdn_real_ip` 非空、与 `client_ip` 一致
   - 命中率与回源带宽符合预期

### 回滚（任一异常）

1. `luoteng.top` CNAME 改回 A 记录 `8.137.12.37`。
2. TTL 已是 300 秒，5 分钟内全量回源。
3. 源站未做破坏性改动（真实 IP 归一化只影响日志与限流，且 `mode` 可回退、`nginx` 配置可注释回退），回滚后站点即为切换前状态。
4. 如需回退 IP 归一化：把 `config/cdn_local.php` 的 `mode` 改回 `off`（或删除该文件）→ **即时生效、无需重启**，回到 `REMOTE_ADDR` 语义。

---

## 8. 执行进度

- [x] 删除生产 SSE 探针
- [x] PHP 侧真实 IP 归一化（`lib/client_ip.php` + 6 处接入，默认 `off` 零行为变更；自测 42/42 通过）
- [x] nginx 侧 CDN 感知日志上线（`0.luoteng-cdn-log.conf` + `zz-cdn-origin.conf`；`nginx -t` 通过 → reload → 直连实测通过）
- [x] **源站代码上线生产**（安全快进 `98de416 → 8c441a2`，`origin`/`prod` 双远端已同步；Webhook `safe_pull=true` 自动 ff-only 部署）
- [x] **生产上线后验收全通过**（首轮）：`lib/client_ip.php` 落盘且属主 `www:www`、`config.php:4` 含 require、全量改动 `php -l` 无错、站点 `HTTP/2 200`、`luoteng.top.cdn.log` 新行 `client_ip == remote_addr`
- [x] **回源密钥预置生产**（第 6.3 节前置动作）：`config/cdn_local.php`（`mode=secret` + `X-LT-Origin-Token`，`www:www 640`，gitignore + `git clean` 排除双保险）；未接 CDN 期间自动降级、零行为变更
- [x] **修复「密钥头名未归一化 → secret 静默失效」缺陷**：`lib/client_ip.php` 新增头名归一化（`X-LT-Origin-Token` → `HTTP_X_LT_ORIGIN_TOKEN`）；同时 env 覆盖语义改为「被设置即覆盖」，使自测与生产配置文件解耦（提交 `f2d2011`）
- [x] **生产复测全通过（第二轮）**：`php -l` 无错；自测 **42/42**；带 `X-LT-Origin-Token` + `ali-cdn-real-ip: 203.0.113.7` → 落盘 `ip=203.0.113.7`（采信）；不带密钥头 + `ali-cdn-real-ip: 203.0.113.8` → 落盘 `ip=8.137.12.37`（回退 `REMOTE_ADDR`，伪造头被拒）；`/` 200（24ms）、`/api/open/leaderboard.php` 200
- [x] 旧 realip 配置下线（仓库 + 生产 `zz-realip-cdn.conf` 均已删除）
- [x] 核对缓存头与源站配置，与第 4 节规则对齐
- [x] 确认 443 回源可用（证书 SAN 覆盖、TLS1.2/1.3、80→443 跳转已知）
- [x] 确认 80/443 已放行回源
- [x] 第 1 步：厂商/套餐/备案（**阿里云 CDN + 已 ICP 备案 + 全站加速**）
- [x] **源站侧已全部就绪，可以开始控制台配置**（第 2 步及之后）
- [ ] 第 2 步：控制台填回源 `8.137.12.37:443`（HTTPS）+ 自定义回源头（**待你操作**，值见第 3 节与第 6.3 节）
- [ ] 第 3–4 步：控制台缓存与 SSE/WS 规则（**待你操作**，值见第 4、5 节与附录 A）
- [ ] 第 5 步：TTL 300s → 改 CNAME → 观察 24h
- [ ] 第 6 步：回滚预案（已备好，未触发）

---

## 附录 A：阿里云 CDN 控制台配置清单（按点击路径）

> 前提：`luoteng.top` 已 ICP 备案、账号实名与备案主体一致、加速范围选**全站加速**（含 `/api`、`/ws`）。
> 路径均为 **CDN 控制台 → 域名管理 → 点开 `luoteng.top`** 后的左侧菜单。

| # | 位置 | 配置项 | 取值 |
| --- | --- | --- | --- |
| A1 | 回源配置 → 源站信息 | 源站类型 / 地址 / 端口 | IP 自建源站 / `8.137.12.37` / `443` |
| A2 | 回源配置 → 回源协议 | 协议 | **HTTPS**（源站 80 为 301，选 HTTP 会多一跳） |
| A3 | 回源配置 → 回源 Host | SNI | `luoteng.top`（证书 SAN 已覆盖） |
| A4 | 回源配置 → 自定义回源头 | 新增请求头 | `X-LT-Origin-Token: <密钥>`，作用域「全部文件」（配合第 6.3 节） |
| A5 | 回源配置 → 回源超时 | 连接 / 读 | 5s / 60s；SSE 路径另见 A9 |
| A6 | 缓存配置 | 规则 1–8 | 完全照抄第 4 节表格 |
| A7 | 缓存配置 → 忽略参数 | 缓存键不带 query | 仅静态后缀（js/css/图片/字体/音视频）开；`/api/`、HTML **不开** |
| A8 | 缓存配置 → Range 回源 | 开启 | 音视频拖动依赖，源站已发 `Accept-Ranges: bytes` |
| A9 | 性能优化 → 智能压缩 | 压缩开关 | HTML/CSS/JS/JSON 开；**`text/event-stream` 必关** |
| A10 | 性能优化 → WebSocket | 开关 + 超时 | 开；`/ws` 连接超时 ≥ 300s（房间长连接空闲不断） |
| A11 | 性能优化 → QUIC/HTTP3 | 开关 | 开（边缘自动下发 `Alt-Svc`；源站无需 H3） |
| A12 | 访问控制 → Referer 防盗链 / URL 鉴权 | — | 建议开，配合第 6.5 节直连缓解 |
| A13 | 域名管理 → CNAME | 按面板下发值解析 | 见第 7 节切换流程 |

> **SSE 专项复核**：`/api/ai-proxy.php` 需同时满足「不缓存 + 关压缩 + 关 CDN 缓冲 + 读超时 ≥ 300s」。智能压缩通常是全局开关，若不能按路径精细关闭，则给 `/api/ai-proxy.php` 单加一条「不压缩」规则。
>
> 面板位置随控制台版本略有差异：QUIC/HTTP3 常为左侧独立项「QUIC 协议」，WebSocket 在 DCDN「WebSocket」项下（含回源协议选项）。
