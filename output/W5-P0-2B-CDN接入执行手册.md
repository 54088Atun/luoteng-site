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
| 防火墙 | UFW active，`80/tcp`、`443/tcp` 对所有来源 ALLOW | 回源天然放行；可选收紧为仅回源段（见第 6 节） |
| 已加载模块 | `http_realip_module` / `http_v2_module` / `http_ssl_module` | realip 可直接用 |
| 强缓存头 | `/assets/*` `max-age=2592000, immutable`；`/images/*` `max-age=31536000, immutable`；音视频 `max-age=2592000` | 与第 4 节缓存规则一一对齐 |
| 弱缓存头 | HTML/PHP `no-cache, must-revalidate`；`/api/*` `no-store` | 与第 4 节"不缓存/遵循源站"对齐 |
| SSE | `/api/ai-proxy.php` 返回 `text/event-stream` + `X-Accel-Buffering: no` | CDN 侧仍需关缓冲，见第 5 节 |
| WebSocket | 前端走 `wss://<host>/ws` → 反代 `127.0.0.1:8282`，`proxy_buffering off` | CDN 须开启 WebSocket 透传 |
| Access Log | JSON 格式（`0.site_total_log_format.conf`），已含 `x_real_ip` / `ali_cdn_real_ip` / `cdn_real_ip` 字段 | 切换后可凭日志字段直接核对回源真实 IP |

### 已完成的源站就绪动作

1. **删除生产 SSE 探针**：`lt_ssetest_9f3a.php` 已不存在（`No such file or directory`）。
2. **新增 realip 配置**（提交 `5b88505`）：
   - 仓库：`deploy/nginx/extension/luoteng.top/zz-realip-cdn.conf`
   - 生产：`/www/server/panel/vhost/nginx/extension/luoteng.top/zz-realip-cdn.conf`（600 root）
   - 由主配置第 22 行 `include .../extension/luoteng.top/*.conf;` 自动加载
   - 状态：**已就绪、未启用**——`set_real_ip_from` 全为占位注释，可信来源为空，模块直接 return，`$remote_addr` 保持原值
3. **零行为变更已验证**：伪造 `X-Forwarded-For: 203.0.113.7` / `X-Real-IP: 198.51.100.9` 请求仍返回 200，访问日志首字段仍为 `8.137.12.37`，未采信伪造头；`nginx -t` 通过，reload 正常。

---

## 2. 待你提供（第 1 步）

- [ ] CDN 厂商与套餐（阿里云 CDN / 腾讯云 CDN / 其他）
- [ ] 域名备案状态（`luoteng.top` 是否已 ICP 备案）
- [ ] 加速范围：全站加速（含 `/api`、`/ws`）还是仅静态资源
- [ ] 回源方式：CDN 控制台用「源站域名」还是「IP 直填 `8.137.12.37`」

> 备案提示：国内厂商（阿里云/腾讯云）要求加速域名已完成 ICP 备案，且备案主体与账号实名一致；未备案只能用海外节点（如 Cloudflare），国内访问质量与 h3 收益都会打折。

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

**源站侧动作（拿到回源 IP 段后执行，见第 6 节）**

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

## 6. realip 启用（拿到回源 IP 段后，源站侧）

1. 编辑 `/www/server/panel/vhost/nginx/extension/luoteng.top/zz-realip-cdn.conf`，把占位注释逐行替换为厂商公布的回源 IP 段并放开：

   ```nginx
   set_real_ip_from  1.2.3.0/24;      # 示例，替换为真实网段
   set_real_ip_from  2.3.4.0/24;
   ```

   当前占位写作 `A.B.C.D/NN`（非法 CIDR），若只放开注释不替换，`nginx -t` 会**直接报错**，防止误信错网段。

2. `nginx -t && nginx -s reload`
3. 复验：
   - 带 `X-Forwarded-For` 经 CDN 访问 → 访问日志首字段 = 真实客户端 IP
   - 源站直连（不带 XFF）→ 日志首字段仍为真实 IP，未被置空
   - `/api/open/leaderboard.php` 按真实 IP 限流（30 次/60 秒），不再全体误伤

**安全红线**：绝不出现 `set_real_ip_from 0.0.0.0/0`（或 `::/0`）。全网可信 = 任何人可用 XFF 伪造 IP，限流与访客统计全部失效。

**为什么改 nginx 不改 PHP**：`/www/server/nginx/conf/fastcgi.conf:19` 为 `fastcgi_param REMOTE_ADDR $remote_addr;`，PHP 的 `REMOTE_ADDR` 直接取自 nginx 变量，realip 生效后 4 处依赖客户端 IP 的代码（访问日志、`visit_log_lib.php` 访客统计、`leaderboard.php` 限流、`email_token_lib.php` 邮件令牌绑定）**零改动**即拿到真实 IP。

**可选收紧**：`ufw delete allow 80/tcp` + `ufw delete allow 443/tcp`，改为仅放行回源段；需先确认回源段全量覆盖，且 80/443 不再需要直连（切换后建议保留 443 直连一段时间，便于回滚验证）。

---

## 7. 切换与回滚（第 5、6 步）

### 切换前

1. DNS 在阿里云万网（NS `dns29/dns30.hichina.com`），当前 `luoteng.top` 与 `www.luoteng.top` A → `8.137.12.37`，TTL 586 / 600。
2. **先把 TTL 调到 300 秒**，等待旧 TTL 过期（约 10 分钟），再改 CNAME——否则全量生效前的错误都要等 10 分钟才能修正。
3. 记录当前 A 记录值备查（回滚只需改回 IP，不需要重新解析）。

### 切换

1. 把 `luoteng.top`（必要时含 `www`）由 A 记录改为厂商下发的 CNAME。
2. 观察 24 小时，重点核对：
   - 首页/对局/画廊正常，无 404 或样式错乱
   - `/api/ai-proxy.php` 逐字流式、不断流
   - `/ws` 长连接可建立、可收发
   - `Alt-Svc` 出现、Chrome 协议列为 `h3`
   - 访问日志首字段为真实客户端 IP（需已启 realip）
   - 命中率与回源带宽符合预期

### 回滚（任一异常）

1. `luoteng.top` CNAME 改回 A 记录 `8.137.12.37`。
2. TTL 已是 300 秒，5 分钟内全量回源。
3. 源站未做破坏性改动（realip 只影响日志与限流，且可注释回退并 reload），回滚后站点即为切换前状态。
4. 如需临时回退 realip：把 `set_real_ip_from` 注回注释 → `nginx -t && nginx -s reload`。

---

## 8. 执行进度

- [x] 删除生产 SSE 探针
- [x] 新增并上线 realip 配置（已就绪未启用，零行为变更已验证）
- [x] 核对缓存头与源站配置，与第 4 节规则对齐
- [x] 确认 443 回源可用（证书 SAN 覆盖、TLS1.2/1.3、80→443 跳转已知）
- [x] 确认 80/443 已放行回源
- [ ] 第 1 步：厂商/套餐/备案（**待你提供**）
- [ ] 第 2 步：填入回源 IP 段并启用 realip
- [ ] 第 3–4 步：控制台缓存与 SSE/WS 规则
- [ ] 第 5 步：TTL 300s → 改 CNAME → 观察 24h
- [ ] 第 6 步：回滚预案（已备好，未触发）
