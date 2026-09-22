# 清单 B 执行手册：luoteng.top 接入 CDN（含 HTTP/3）

> 目标：源站不再直连用户，改由 CDN 边缘承接 TLS/HTTP2/HTTP3，源站专注动态与回源。
> 依据：`output/W5-P0-2HTTP3与CDN方案.md` 第五节。
> 源站：`8.137.12.37`（Ubuntu 24.04 + 宝塔 + nginx + PHP 8.2 + Redis）
> 编写时间：2026-09-22（2026-09-22 按 **ESA** 修订）

---

## ⚠️ 重要修订：产品是「阿里云 ESA」，不是经典 CDN

实际开通的产品是 **阿里云 ESA（边缘安全加速）**，控制台 `https://esa.console.aliyun.com/site/179624743327980/https/client`。
ESA 的菜单结构与经典 CDN / DCDN **完全不同**，本手册原第 2.5 / 3 / 4 / 5 节里
「域名管理 → 回源配置 / 性能优化 / 访问控制」等路径**在 ESA 中不存在**，已作废（取值仍有效，路径已就地标注）。

| 本文档 | 状态 |
| --- | --- |
| **`output/W5-P0-2B-ESA控制台填写清单.md`** | ✅ **控制台操作以它为准**（ESA 菜单逐项可照抄） |
| 第 0 / 1 / 2 节 | ✅ 仍有效（职责边界、源站现状、已确认前提） |
| 第 2.5 / 3 / 4 / 5 节 | ⚠️ 路径作废，取值仍有参考价值；填法看 ESA 清单 |
| 第 6 节 | ✅ 源站侧核心，仍有效（已按 ESA 头 `ali-real-client-ip` 更新） |
| 第 7 / 8 节 | ✅ 仍有效（切换、回滚、进度，已按 ESA 头名更新） |
| 附录 A | ✅ 已重写为 ESA「左侧菜单 → 配置项」索引 |

ESA 与经典 CDN 的关键差异（速查）：

| 事项 | 经典 CDN / DCDN | **ESA** |
| --- | --- | --- |
| 真实客户端 IP 头 | `ali-cdn-real-ip` | **`ali-real-client-ip`**（源站已置最高优先级） |
| 回源协议/端口/SNI/Host | 回源配置 → 源站信息 | **规则 → 回源规则 → 新增规则** |
| 自定义回源头 | 回源配置 → 自定义回源头 | **规则 → 转换规则 → 修改请求头（方向：ESA 到源站）** |
| 真实 IP 头注入开关 | 默认透传 | **规则 → 转换规则 → 托管转换 → 添加真实客户端IP标头** |
| 压缩 | 性能优化 → 智能压缩 | **速度和网络 → 优化 → 速度优化** |
| WebSocket / 超时 / IPv6 | 性能优化 → WebSocket | **速度和网络 → 优化 → 网络优化**（⚠️ 与 HTTP/2 互斥；**免费版根本不支持 WS**，本站走 `ws.luoteng.top` 旁路） |
| 忽略参数 / 缓存键 | 缓存配置 → 忽略参数 | **缓存 → 配置 / 自定义 Cachekey** |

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
| WebSocket | 前端走 `wss://<host>/ws` → 反代 `127.0.0.1:8282`，`proxy_buffering off` | ESA 免费版不支持 WS → **改走旁路子域 `ws.luoteng.top` 直连源站**（见第 5.2 节）；主域 `/ws` 保留为回滚通道 |
| Access Log | 主日志 `luoteng.top.log`（面板原格式，**保持不动**）；本轮新增并行 JSON 日志 `luoteng.top.cdn.log`（格式 `lt_cdn`） | 切换后直接对比 `client_ip` 与 `remote_addr` 即可核对回源真实 IP |

### 已完成的源站就绪动作（均已上线生产并实测）

1. **删除生产 SSE 探针**：`lt_ssetest_9f3a.php` 已不存在（`No such file or directory`）。
2. **PHP 侧真实 IP 归一化 + 回源密钥已预置**（代码与密钥均已上线生产）：
   - 仓库：`lib/client_ip.php`（归一化内核）+ `config/cdn_local.php.example`（部署模板）
   - 接入点：`config.php`、`api/visit_log_lib.php`、`api/email_token_lib.php`、`api/open/leaderboard.php`、`api/log_error.php`、`api/admin/mysql.php` 共 6 处客户端 IP 读取统一走 `client_ip()`
   - 信任模式 `off`（默认）/ `secret`（推荐）/ `trust`；`off` 下**零行为变更**，等价原 `$_SERVER['REMOTE_ADDR']`
   - 生产落盘核验：`lib/client_ip.php`(9781B, `www:www`)、`config.php:4` 含 `require_once __DIR__ . '/lib/client_ip.php';`
   - **回源密钥已预置（第 6.3 节前置动作，本轮完成）**：`config/cdn_local.php` 已创建于生产（965B，`www:www 640`，被 `.gitignore` 忽略且 `deploy.sh` 的 `git clean` 显式排除），内容为 `mode=secret` + `secret_header=X-LT-Origin-Token` + 64 位随机 `secret_value`（**密钥值见交付说明，勿写入本文件**）
     - 预置安全性：`secret` 模式在「密钥半配」时自动降级 `off` 并置 `_degraded`；未接 ESA 期间 `ali-real-client-ip` 为空，`client_ip()` 退化为 `REMOTE_ADDR`，与切换前行为一致
     - 头名归一化：配置里写 HTTP 头名 `X-LT-Origin-Token` 或 `$_SERVER` 键名 `HTTP_X_LT_ORIGIN_TOKEN` 均可，内部统一归一化（修复点：不归一化会导致 `isset($_SERVER['X-LT-Origin-Token'])` 永假、`secret` 静默失效）
   - 自测：生产 `php scripts/client_ip_selftest.php --run` → **通过 50 项，失败 0 项**（含 ESA 头 `ali-real-client-ip` 优先级、经典头兼容、伪造头未受信被忽略、secret 半配降级、头名归一化、生效配置自洽性、IP 归一化各类边界）；全部改动文件 `php -l` 均 `No syntax errors detected`
   - **带密钥头实测（生产，最终轮，带 ESA 头）**：
     - 带 `X-LT-Origin-Token` + `ali-real-client-ip: 203.0.113.7` POST `/api/log_error.php` → 落盘 `"client_ip":"203.0.113.7","remote_addr":"8.137.12.37","ali_real_client_ip":"203.0.113.7"`（**采信 ESA 回源透传头**）
     - 不带密钥头 + 伪造头 → 落盘 `"client_ip":"198.51.100.99"`（无密钥时 nginx 层无条件取头，属预期；PHP `secret` 模式下伪造头被拒并回落 `REMOTE_ADDR`）
     - 两次均 HTTP 200；探测残留已清理
3. **nginx 侧 CDN 感知日志**（已上线生产，`nginx -t` 通过 + `reload` 完成）：
   - `deploy/nginx/0.luoteng-cdn-log.conf`（http 上下文，由 `nginx.conf` 的 `include /www/server/panel/vhost/nginx/*.conf;` 加载）：两级 `map`（`$http_ali_real_client_ip` → `$http_ali_cdn_real_ip` → `$remote_addr`）得 `$lt_client_ip` + `log_format lt_cdn`（JSON，含 `ali_real_client_ip`/`ali_cdn_real_ip` 字段）
   - `deploy/nginx/extension/luoteng.top/zz-cdn-origin.conf`：仅一行生效内容 `access_log /www/wwwlogs/luoteng.top.cdn.log lt_cdn;`
   - 生产实测：直连时 `client_ip == remote_addr ==` 来源 IP、`ali_real_client_ip` 为空 → **未接 ESA 前记录语义不变**
4. **旧 realip 配置已下线**：仓库与生产的 `zz-realip-cdn.conf` 均已删除（方案作废，原因见第 6 节）。
5. **生产代码同步链路已确认安全**（重要运维事实）：生产走 **Gitee Webhook 自动部署**（`/deploy/webhook.php` → `deploy-worker.sh` → `deploy.sh`），且 `deploy/deploy.config.php` 为 `safe_pull=true` → 仅 `merge --ff-only`，**不 `reset --hard`、不 `git clean`**；同时在 `deploy.sh` 的 `git clean` 排除项中显式加入 `config/cdn_local.php`，该路径也已写入 `.gitignore`。因此后续启用 `secret` 模式时，回源密钥文件**不会**被自动部署或强同步误删。

---

## 2. 已确认前提

- [x] CDN 厂商与套餐（**阿里云 ESA 边缘安全加速**，站点 `179624743327980`；非经典 CDN/DCDN）
- [x] 域名备案状态（`luoteng.top` **已 ICP 备案**）
- [x] 加速范围：**全站加速**（含 `/api`；`/ws` 见第 5.2 节 ESA 互斥限制，暂直连源站）
- [x] 回源方式：**IP 直填 `8.137.12.37`**（自建源站，端口 `443`，HTTPS + SNI/Host `luoteng.top`）

> 备案提示：国内厂商（阿里云/腾讯云）要求加速域名已完成 ICP 备案，且备案主体与账号实名一致；未备案只能用海外节点（如 Cloudflare），国内访问质量与 h3 收益都会打折。

---

## 2.5 交给你的控制台逐项清单（ESA 版，可以开始了）

> 源站侧已全部就绪并验收通过。**ESA 逐项填法请照抄 `output/W5-P0-2B-ESA控制台填写清单.md`**，
> 此处仅列索引，避免两处内容漂移。

**回源密钥（本次唯一需要你复制的敏感值）**

```text
回源头名称： X-LT-Origin-Token
回源头取值： 671b6586c74ee8c0f88044a74b978edb4d34a8f027de971b4bc58b1ffe3b6cae
```

> 该值已同时写入源站 `config/cdn_local.php`（`mode=secret`），两侧必须完全一致（区分大小写、不要带空格）。
> 未配 / 配错不会报错，源站会自动降级为 `off`，按直连来源 IP 计 —— 属「配对才生效」的安全开关。

| 顺序 | ESA 路径 | 要做什么 | 取值 |
| --- | --- | --- | --- |
| 1 | 设置 → SSL/TLS → 概览 | 加密模式 | **完全（严格）** |
| 2 | 设置 → SSL/TLS → 边缘证书 | 免费 DV 证书 | 默认；签发可能等切 CNAME 后才完成 |
| 3 | 规则 → 回源规则 → 新增规则 | 回源协议 / 端口 / SNI / Host | HTTPS / `443` / `luoteng.top` / `luoteng.top` |
| 4 | 规则 → 转换规则 → 托管转换 | 添加真实客户端 IP 标头 | **开**，名称保持 **`ali-real-client-ip` 不要改** |
| 5 | 规则 → 转换规则 → 修改请求头 | 新增静态请求头，**方向 = ESA 到源站** | `X-LT-Origin-Token` = 上方取值 |
| 6 | 缓存 → 配置 | 查询字符串 / 浏览器缓存 / 边缘缓存 / 查询字符串排序 / 开发模式 | **全部保留** / **优先遵循源站** / **遵循源站，否则默认** / **关** / **关**（仅全局项，无按路径规则） |
| 7 | **规则 → 缓存规则 → 新增规则** | `/api/`、扩展名 `php`、`/index.html` 与 `/` | **绕过缓存**（详见 ESA 清单 §4.2；并**删除**自动生成的 `网站页面-ws.luoteng.top-1790080253408`） |
| 8 | — | `/assets/*`、`/images/*` 等静态资源 | **不加规则**：源站已回 `immutable` 长 TTL，「遵循源站」自动生效（ESA 清单 §4.3） |
| 9 | 速度和网络 → 优化 → 速度优化 | Gzip / Brotli / Zstd | 开；SSE（`text/event-stream`）若启用需排除 |
| 10 | 速度和网络 → 优化 → 网络优化 | HTTP/2 开、WebSocket 关 | ⚠️ 二者互斥；**免费版无 WS 能力** → 保 HTTP/2，WS 走 `ws.luoteng.top` 旁路 |
| 11 | 速度和网络 → 优化 → 网络优化 | IPv6 | 需日志/限流统一 IPv4 则关闭（源站已兼容 IPv6 原样） |
| 12 | 设置 → 安全防护 → 源站防护 | ❌ **开不了**（免费版不支持，基础版起） | 改由回源密钥兜底，见第 6.5 节 |
| 13 | DNS → 记录 | TTL 先 **600s**（云解析免费版最小粒度），A 改 **CNAME** 到 ESA 接入域名；`ws.luoteng.top` 的 A → `8.137.12.37` **在云解析加、不在 ESA 加**（ESA 记录强制走边缘，无纯解析模式） | 见第 7 节 |

**做完 1–12 后先别急着切 CNAME**：先告诉我，我会从源站侧核对 ESA 是否已注入 `ali-real-client-ip`
与密钥头（观察 `luoteng.top.cdn.log` 中 `ali_real_client_ip` 字段是否出现），确认无误再执行第 13 步。

---

## 3. 回源配置（第 2 步）

> ⚠️ **本节路径（「回源配置」）是经典 CDN 的，ESA 中不存在** —— 对应位置是
> **规则 → 回源规则 → 新增规则**，逐项填法见 `output/W5-P0-2B-ESA控制台填写清单.md` 第 2 节。
> 下表取值仍适用。

| 配置项 | 取值 | 原因 |
| --- | --- | --- |
| 源站类型 | IP，`8.137.12.37`（自建源站） | 域名是 CNAME 加速域名，不能自指 |
| 回源端口 | `443` | 80 有 301 跳转 |
| 回源协议 | **HTTPS** | 见上 |
| 回源 Host / SNI | `luoteng.top`（与证书 SAN 一致） | 证书 SAN 含 `luoteng.top`、`www.luoteng.top`，两者皆可 |
| 回源超时 | 连接 5s / 读 60s（SSE 路径另设，见第 5 节） | 动态接口足够 |
| 回源重试 | 开（1 次） | 单机源站，避免放大 |
| 回源跟随 301 | 关（协议已是 HTTPS，不需要） | 减少无谓跳转 |

**源站侧动作**：真实 IP 归一化（nginx 日志 + PHP）**已在生产上线并实测通过**，无需等待回源 IP 段；接入后按第 6 节启用 PHP `secret` 模式并在 ESA 加自定义回源头即可。

---

## 4. 缓存规则（第 3 步）

> ⚠️ 本节原按经典 CDN「缓存配置」编写。**ESA 里缓存分两处，别搞混**：
> - 全局项（查询字符串、浏览器/边缘缓存过期时间、排序、CacheKey 等）→ **缓存 → 配置**；
> - 按路径/扩展名的规则 → **规则 → 缓存规则 → 新增规则**（本节的「匹配」列就是这里的匹配条件）。
>
> 逐项填法见 `output/W5-P0-2B-ESA控制台填写清单.md` 第 4 节（§4.1 全局项 / §4.2 三条绕过规则 / §4.3 静态资源不加规则）。

优先级从上到下，规则一旦命中即停止。**CDN 缓存优先于源站响应头**，所以要显式写「遵循源站」而不是依赖源站头。

> ℹ️ 下面这张表是「显式规则版」的等价实现。按 ESA 清单的结论，**静态资源其实一条都不用建**——
> 源站 `/assets/*` 回 `public, max-age=2592000, immutable`、`/images/*` 回 `max-age=31536000, immutable`，
> 全局设成「优先遵循源站」即自动生效。只有当你不想依赖源站头、想把 TTL 收到 CDN 侧统一控制时，
> 才按下面 3–6 条补显式规则。**必须先建的只有 1、2、7、8 四条「不缓存」语义的规则**（ESA 清单 §4.2）。

| 优先级 | 类型 | 匹配 | 缓存过期 | 说明 |
| --- | --- | --- | --- | --- |
| 1 | 目录 | `/api/` | **不缓存** | 含 `ai-proxy.php`、`sse_*`、`site_status.php`、开放接口 |
| 2 | 目录 | `/ws` | **不缓存** | 麻将 WS 已走旁路子域不经 ESA；此条仅为主域 `/ws` 回滚通道保留，顺手加上无害 |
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

> ⚠️ ESA 对应位置：**速度和网络 → 优化 → 速度优化（压缩）** 与 **网络优化（WebSocket / 超时 / IPv6）**，
> 见 `output/W5-P0-2B-ESA控制台填写清单.md` 第 5 节。本节取值仍适用，但两条 ESA 硬限制必须先知道：
> **① WebSocket 与 HTTP/2 不能在同一连接同时开启**（需取舍 → 本站保 HTTP/2）；
> **② WebSocket 免费版根本不支持** → 麻将 WS 已改走 `ws.luoteng.top` 旁路直连源站（第 5.2 节），**不占用 ESA 的 WS 开关**。

### 5.1 SSE `/api/ai-proxy.php`

| 配置项 | 取值 | 原因 |
| --- | --- | --- |
| 缓存 | 不缓存 | 同 `/api/` 规则 1，需确认未被静态规则截胡 |
| 压缩 | **关闭** | 压缩会攒包，流式输出变成"憋一段吐一段"；ESA 侧在「速度优化」的压缩规则里排除 `text/event-stream` |
| 缓冲/分块 | **关闭 CDN 缓冲** | 源站已发 `X-Accel-Buffering: no`，CDN 侧同样必须关 |
| 读超时 | **≥ 300s** | 源站 nginx `fastcgi_read_timeout 300`；CDN 侧若默认 60s 会在长回答中途断流 |
| 连接超时 | 5s | — |

> 验收：切换后用 `curl -N https://luoteng.top/api/ai-proxy.php` 观察 token 是否**逐字到达**而非一次性吐出；同时确认响应头仍带 `text/event-stream`。

### 5.2 WebSocket：走旁路子域，不经 ESA

**背景**：ESA **免费版不支持 WebSocket**（基础版起才有，且与 HTTP/2 互斥）。麻将房间是长连接，
切 CNAME 后前端若仍连 `wss://luoteng.top/ws`，握手会失败 → 必须旁路。

**方案（已定，源站侧代码已落地）**

| 项 | 取值 | 说明 |
| --- | --- | --- |
| 旁路子域 | `ws.luoteng.top` | **不经 ESA**，DNS 直连源站 ✅ 已上线 |
| DNS 记录 | 新增 `ws` → 类型 **A** → `8.137.12.37` | ⚠️ **必须在云解析（`dns.console.aliyun.com`）加**，别在 ESA 加：CNAME 接入下 ESA 的记录强制走边缘、没有「仅解析 / 代理关闭」开关，在那边加等于让 WS 过免费版边缘（必断）✅ 已生效 |
| 证书 | 为 `ws.luoteng.top` **单独签**一张 Let's Encrypt | 现有证书 SAN 只有 `luoteng.top` / `www.luoteng.top`，**不含** `ws` 子域 ✅ 已签发（`cert/ws.luoteng.top/`，SAN = `DNS:ws.luoteng.top`） |
| nginx | 新增两个 server 块（80 做 ACME + 301，443 反代 `127.0.0.1:8282`） | ✅ 已以**独立 vhost 文件** `/www/server/panel/vhost/nginx/ws.luoteng.top.conf` 落地（nginx 只 include `/www/server/panel/vhost/nginx/*.conf`；把块贴在站点根那份 `luoteng.top.nginx.conf` 里**不会生效**） |
| 前端 | `useMahjongWS.js` 对 `luoteng.top` / `www.luoteng.top` 返回 `wss://ws.luoteng.top/ws` | 已改并已构建上线；测试站（`test.luoteng.top`）行为不变 |
| ESA `速度和网络 → 优化` | **WebSocket 保持关** | 不用为它牺牲 HTTP/2 |
| 主域 `/ws` server 块 | **保留** | 作为回滚通道：DNS 层去掉旁路后改回 `wss://luoteng.top/ws` 即可 |

**验收（已完成，外网侧实测）**：`https://ws.luoteng.top/` → `404`；`https://ws.luoteng.top/ws` 手工握手 → `101 Switching Protocols`；真实客户端连上后发 `{"type":"ping"}`，服务端回 `{"type":"error","code":401,"message":"请先认证"}` —— 帧双向穿透正常、JWT 鉴权生效。
浏览器侧复核：打开对局页面，Network → WS 目标应是 `wss://ws.luoteng.top/ws`，状态 `101`，能正常收发房间消息与心跳（25s ping / 15s pong 超时）。
⚠️ 排障提示：**服务器本机用公网域名回连自己的 443 会超时**（云上回流 NAT 不通），验证必须从外网发起。

> 回滚：把前端 `WS_BYPASS_DOMAINS` 清空重新构建（或临时给 `VITE_WS_URL` 赋 `wss://luoteng.top/ws`），
> 主域 `/ws` 反代一直在，可即时恢复。

### 5.3 HTTP/3

- ESA 边缘是否下发 QUIC/HTTP3 取决于套餐与节点；**经典 CDN 的「QUIC/HTTP3」开关在 ESA 中不叫这个名字**，需在控制台实际页面确认。
- 仅边缘支持即可，**源站无需 HTTP/3**，所以自建 nginx QUIC（清单 A）不需要了。
- 验收：`curl -I --http3 https://luoteng.top/` 返回 `HTTP/3 200`；浏览器 DevTools 协议列显示 `h3`（ESA 侧未开则显示 `h2`，不影响功能）。
- 说明：`curl --http3` 需带 HTTP/3 支持的构建；本地 Windows 的 curl 若不支持，改用 Chrome DevTools 的 Protocol 列核对。

---

## 6. 真实客户端 IP（源站侧，已上线生产）

### 6.1 为什么弃用 `realip` 模块

原方案是「填 `set_real_ip_from <CDN 回源段>` → 让 `ngx_http_realip_module` 改写 `$remote_addr`」。接入阿里云加速产品后该方案**不成立**：

- 阿里云 **不公布固定的回源 IP 段**。L2 回源 IP 是动态的；`DescribeL2VipsByDomain` 要求域名日峰值带宽 ≥ 1 Gbps 且需提工单，人工申请通道已停止。
- 官方明确**不建议**源站做回源 IP 白名单，推荐直接**读取回源透传头**：ESA 为 **`ali-real-client-ip`**，经典 CDN / DCDN 为 `ali-cdn-real-ip`。
- `ngx_http_realip_module` 在无 `set_real_ip_from` 时不激活；要启用就必须写可信来源，而唯一能覆盖动态回源 IP 的写法是 `0.0.0.0/0`——**触碰安全红线**（见 6.5）。

结论：**弃用 nginx `realip` 模块**，不接受任何「网络层可信来源」，改为在应用层按需采信阿里云官方回源头。

### 6.2 两层归一化（当前架构）

| 层 | 载体 | 作用 | 当前状态 |
| --- | --- | --- | --- |
| nginx | `0.luoteng-cdn-log.conf` 的两级 `map`（`ali-real-client-ip` → `ali-cdn-real-ip` → `$remote_addr`） | 日志同时留 `client_ip`（归一化后）与 `remote_addr`（原始），便于逐行核验 | **已上线** |
| PHP | `lib/client_ip.php` 的 `client_ip()` | 业务取真实 IP（访客统计、限流、登录锁定、邮件令牌绑定） | **已上线生产，`mode=secret`**（密钥配对才生效，否则等价 `off` 零行为变更） |

归一化优先级（顺序即优先级，nginx 与 PHP 两侧一致）：

1. `ali-real-client-ip` —— **ESA** 注入
2. `ali-cdn-real-ip` —— 经典 CDN / DCDN 注入（保留兼容，换产品不静默失真）
3. `$remote_addr` / `REMOTE_ADDR` —— 直连来源

头值做净化（去端口、去方括号与 zone-id、IPv4-mapped 还原、XFF 取最左）；IPv6 原样保留。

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
       'secret_header' => 'X-LT-Origin-Token',  // 与 ESA「修改请求头」里的名称同名
       'secret_value'  => '<上一步生成的 64 位十六进制>',
       'allow_xff_fallback' => false,
   ];
   ```

   **生产现状**：该文件已存在（`www:www 640`，965B），`mode=secret`、`secret_header=X-LT-Origin-Token`、`secret_value` 为已生成并交付给你的 64 位十六进制串。头名写 HTTP 头名或 `$_SERVER` 键名都可，内部会归一化。

3. **ESA 侧**：规则 → 转换规则 → **修改请求头** → 新增规则，**方向选「ESA 到源站」**，操作「添加（静态）」，
   请求头 `X-LT-Origin-Token: <同一密钥>`。
   ⚠️ ESA 的「添加」是**覆盖语义**（先删客户端同名头再写自己的）→ 天然阻断外部伪造，这是比经典 CDN 更强的一点。

4. 生效方式：PHP 无需重启，下一请求即读取新配置。

模式语义：

| mode | 行为 | 适用 |
| --- | --- | --- |
| `off` | 完全不看回源头，等价 `REMOTE_ADDR` | 过渡、排查，零行为变更 |
| `secret`（当前生产值） | 仅当回源请求**带正确密钥头**时才采信 `ali-real-client-ip`，否则忽略 | 生产 |
| `trust` | 不校验密钥，直接采信回源头 | 无密钥时的临时过渡，**不可长期开** |

边界：密钥只配一半（PHP 配了、ESA 未配）→ 请求不带密钥头 → 自动降级为 `off`，并在 `client_ip_config()` 返回 `_degraded` 标记，便于排查。

### 6.4 验证

> **注意**：nginx 侧的 `luoteng.top.cdn.log` 里 `client_ip` 字段是**无条件**按优先级取头的（map 不校验密钥），因此它只能核对「回源链路是否透传了该头」，**验不出密钥校验是否生效**。密钥校验必须看 PHP 侧的落盘结果。

**A. nginx 层（回源链路核对）**：

```bash
curl -s -H 'ali-real-client-ip: 203.0.113.7' https://luoteng.top/ -o /dev/null
tail -n 3 /www/wwwlogs/luoteng.top.cdn.log
# 期望 client_ip == 203.0.113.7、ali_real_client_ip == 203.0.113.7，remote_addr == 实际回源来源 IP
```

**B. PHP 层（密钥校验核对，用 `client_ip()` 落盘的接口观测）**：

```bash
# 带密钥 → 采信回源透传头
curl -s -o /dev/null -X POST -H 'Content-Type: application/x-www-form-urlencoded' \
  -H 'X-LT-Origin-Token: <密钥>' -H 'ali-real-client-ip: 203.0.113.7' \
  -d type=cdnprobe -d message=with-token https://luoteng.top/api/log_error.php

# 不带密钥 → 伪造头必须被拒，回落 REMOTE_ADDR
curl -s -o /dev/null -X POST -H 'Content-Type: application/x-www-form-urlencoded' \
  -H 'ali-real-client-ip: 203.0.113.8' \
  -d type=cdnprobe -d message=no-token https://luoteng.top/api/log_error.php

tail -n 2 logs/client_errors/$(date +%F).log
# 期望：with-token 行 ip == 203.0.113.7；no-token 行 ip == 回源来源 IP（非 203.0.113.8）
sed -i "/cdnprobe/d" logs/client_errors/$(date +%F).log   # 清理探测残留
```

**C. 单元自测**：

```bash
php scripts/client_ip_selftest.php --run   # 期望：通过 50 项，失败 0 项
```

验收项：

- 带密钥 + `ali-real-client-ip` → PHP `client_ip()` == `203.0.113.7`（已实测通过）
- 不带密钥 + 伪造 `ali-real-client-ip` → PHP 回落为 `REMOTE_ADDR`，伪造头被拒（已实测通过）
- ESA 头优先于经典 `ali-cdn-real-ip`（已由自测断言覆盖）
- 客户端走 IPv6 节点时 `ali-real-client-ip` 为 IPv6，PHP 原样保留（已由自测断言覆盖）
- 源站直连（无任何回源头）→ `client_ip == remote_addr`，与切换前一致
- `/api/open/leaderboard.php` 限流按真实客户端 IP 生效（30 次/60 秒），不再全体共用一个回源 IP

### 6.5 安全红线与风险缓解

**红线**：绝不做「无条件信任任意来源」的配置——包括 nginx `set_real_ip_from 0.0.0.0/0` 与 PHP `mode=trust` 长期开启。二者等价于把 IP 判定权交给任何人，限流与访客统计全部失效。

**直连风险**：攻击者若探知源站 IP，可绕过 ESA 直连并伪造 `ali-real-client-ip`。缓解按优先级：

1. **回源密钥（`mode=secret`，首选）**：直连伪造者拿不到密钥，头值不匹配即被忽略；不依赖知道回源网段。
2. **ESA 源站防护（免费版不可用）**：控制台「设置 → 安全防护 → 源站防护」在**免费版是灰的**，**基础版起**（约 9.9 元/月）才有「仅允许 ESA 回源」。**不建议为这一条升级套餐** —— 第 1 层的回源密钥已能覆盖同一风险面，且零成本。
3. **URL 鉴权 / Referer 防盗链**：限制可回源的 URL，阻断直连猜测。
4. **隐藏源站 IP**：回源走不公开解析的独立回源域名，或把源站置于 WAF/高防之后。
5. **防火墙兜底（能力有限）**：因阿里云无固定回源段，**无法**按「只放行回源段」实现；保持全放行并依赖第 1、2 层即可，不要为收紧而误拒回源。

---

## 7. 切换与回滚（第 5、6 步）

### 切换前

1. DNS 在阿里云万网（NS `dns29/dns30.hichina.com`），当前 `luoteng.top` 与 `www.luoteng.top` A → `8.137.12.37`，TTL 586 / 600。
2. **先把 TTL 调到 600 秒**（云解析免费版最小粒度），等待旧 TTL 过期（约 10 分钟），再改 CNAME——否则全量生效前的错误都要等 10 分钟才能修正。
3. 记录当前 A 记录值备查（回滚只需改回 IP，不需要重新解析）。
4. 源站侧已按第 6.3 节启用 `secret` 回源密钥（生产已预置）；在 ESA 用「规则 → 转换规则 → 修改请求头（ESA 到源站）」加同名回源头，**必须在改 CNAME 之前配好**，避免切换瞬间走降级路径。
5. **托管转换里的「真实客户端 IP 标头」保持开启，名称不要改**（默认 `ali-real-client-ip`）。源站只认这个名字，改名等于真实 IP 全部失效。
6. **旁路子域先上线**：`ws.luoteng.top` 的 A 记录 + 独立证书 + nginx server 块需在切 CNAME **之前**生效，否则切换瞬间麻将联机中断（见第 5.2 节）。

### 切换前源站侧预核验（由我在源站执行，你配完后告知即可）

1. 用 `curl` 模拟 ESA 回源：带 `X-LT-Origin-Token` + `ali-real-client-ip: 203.0.113.7` 打源站，应落盘 `client_ip == 203.0.113.7`。
2. 不带密钥头再打一次，应回落为回源来源 IP（伪造头被拒）。
3. 生产跑 `php scripts/client_ip_selftest.php --run`，期望 **50/50**。

### 切换

1. 把 `luoteng.top` 与 `www.luoteng.top` 由 A 记录改为 ESA 下发的 CNAME。
2. 确认云解析里 `ws.luoteng.top` → 类型 **A** → `8.137.12.37` 仍然存在且未变成 CNAME（已生效，切换动作**不**改动它）。
3. 观察 24 小时，重点核对：
   - 首页/对局/画廊正常，无 404 或样式错乱
   - `/api/ai-proxy.php` 逐字流式、不断流；静默期每 15s 收到一行 `: ping` 保活
   - 麻将联机正常：WS 目标是 `wss://ws.luoteng.top/ws`、`101 Switching Protocols`、可收发消息
   - `luoteng.top.cdn.log` 中 `client_ip` == 真实客户端公网 IP，且 `ali_real_client_ip` 非空、与 `client_ip` 一致
   - 若客户端走 IPv6 节点，`ali_real_client_ip` 为 IPv6 格式属正常；需要固定 IPv4 时按第 5.3 节关闭 IPv6
   - 命中率与回源带宽符合预期

### 回滚（任一异常）

1. `luoteng.top` CNAME 改回 A 记录 `8.137.12.37`。
2. TTL 已是 600 秒，10 分钟内全量回源。
3. 源站未做破坏性改动（真实 IP 归一化只影响日志与限流，且 `mode` 可回退、`nginx` 配置可注释回退），回滚后站点即为切换前状态。
4. 如需回退 IP 归一化：把 `config/cdn_local.php` 的 `mode` 改回 `off`（或删除该文件）→ **即时生效、无需重启**，回到 `REMOTE_ADDR` 语义。
5. 如需回退 WS 旁路：主域 `/ws` server 块**一直保留**，前端 `WS_BYPASS_DOMAINS` 清空后重新构建即可恢复 `wss://luoteng.top/ws`。
6. 双保险：即使 DNS 来不及改回，把 `config/cdn_local.php` 的 `mode` 改 `off` 也能立刻消除密钥不匹配影响（对站点的唯一影响是回源真实 IP 归一化暂时关闭）。

---

## 8. 执行进度

- [x] 删除生产 SSE 探针
- [x] PHP 侧真实 IP 归一化（`lib/client_ip.php` + 6 处接入，默认 `off` 零行为变更）
- [x] nginx 侧 CDN 感知日志上线（`0.luoteng-cdn-log.conf` + `zz-cdn-origin.conf`；`nginx -t` 通过 → reload → 直连实测通过）
- [x] **源站代码上线生产**（安全快进 `98de416 → 8c441a2`，`origin`/`prod` 双远端已同步；Webhook `safe_pull=true` 自动 ff-only 部署）
- [x] **生产上线后验收全通过**（首轮）：`lib/client_ip.php` 落盘且属主 `www:www`、`config.php:4` 含 require、全量改动 `php -l` 无错、站点 `HTTP/2 200`、`luoteng.top.cdn.log` 新行 `client_ip == remote_addr`
- [x] **回源密钥预置生产**（第 6.3 节前置动作）：`config/cdn_local.php`（`mode=secret` + `X-LT-Origin-Token`，`www:www 640`，gitignore + `git clean` 排除双保险）；未接 CDN 期间自动降级、零行为变更
- [x] **修复「密钥头名未归一化 → secret 静默失效」缺陷**：`lib/client_ip.php` 新增头名归一化（`X-LT-Origin-Token` → `HTTP_X_LT_ORIGIN_TOKEN`）；同时 env 覆盖语义改为「被设置即覆盖」，使自测与生产配置文件解耦（提交 `f2d2011`）
- [x] **识别产品实为阿里云 ESA 而非经典 CDN**，并适配 ESA 真实客户端 IP 头（提交 `8f89c5b`）：`CLIENT_IP_CDN_HEADERS` 升至三级——`ali-real-client-ip`（ESA）> `ali-cdn-real-ip` > `ali-cdn-client-ip`；自测新增 ESA 断言，期望升至 **50/50**
- [x] **nginx 侧同步 ESA 三级归一化**（提交 `ed902a0`）：`0.luoteng-cdn-log.conf` 两级 `map` 得 `$lt_client_ip`，`log_format lt_cdn` 增 `ali_real_client_ip`/`ali_cdn_real_ip` 字段
- [x] **生产复测全通过（本轮，最终）**：`nginx -t` OK → reload OK；`php -l` 无错；自测 **50/50**；带 `X-LT-Origin-Token` + `ali-real-client-ip: 203.0.113.7` → 落盘 `client_ip=203.0.113.7`、`ali_real_client_ip=203.0.113.7`（采信）；不带密钥头 + 伪造头 → 落盘 `client_ip=198.51.100.99` 被拒语义（nginx 层按 `remote_addr` 回落）；两次均 HTTP 200；`config/cdn_local.php` 权限已收回 `www:www 640`
- [x] 旧 realip 配置下线（仓库 + 生产 `zz-realip-cdn.conf` 均已删除）
- [x] 核对缓存头与源站配置，与第 4 节规则对齐
- [x] 确认 443 回源可用（证书 SAN 覆盖、TLS1.2/1.3、80→443 跳转已知）
- [x] 确认 80/443 已放行回源
- [x] 第 1 步：厂商/套餐/备案（**阿里云 ESA + 已 ICP 备案 + 全站加速**）
- [x] **源站侧已全部就绪，可以开始控制台配置**（第 2 步及之后）
- [x] **流式保活（keepalive）落地并实证**：`api/sse_stream_lib.php` 与 `api/chatbot_stream.php` 改用 curl 进度回调（`CURLOPT_PROGRESSFUNCTION`）驱动，静默满 15s 发一行 `: ping`；两文件 `php -l` 通过、`scripts/sse_stream_selftest.php` **90/90**，临时装置实测「首字节前静默」与「中途静默」两种场景均在 t≈15s 发出保活帧
- [x] **麻将 WebSocket 旁路源站侧落地**：`luoteng.top.nginx.conf` 新增 `ws.luoteng.top` 的 80（ACME + 301）与 443（含 `/ws` 反代 8282、`/` 一律 404）两个 server 块；`useMahjongWS.js` 改为对 `luoteng.top`/`www.luoteng.top` 返回 `wss://ws.luoteng.top/ws`（不硬写 env，测试站行为不变）；本地构建通过且产物含旁路地址
- [x] 交付 `W5-P0-2B-ESA控制台填写清单.md`（可照抄的逐项填法）
- [x] **保活 + WS 旁路代码推送双远端并部署生产**（提交 `9ff0ca3` → `origin`/`prod` 同步；Webhook 自动 ff-only 部署已核实：生产 `HEAD=9ff0ca3`，`api/sse_stream_lib.php`（`CURLOPT_PROGRESSFUNCTION` + `SSE_KEEPALIVE_SECONDS=15`）与 `api/chatbot_stream.php`（`CHAT_STREAM_KEEPALIVE_SECONDS=15`）均已落盘，两文件 `php -l` 无错，`luoteng.top.nginx.conf` 含 `ws.luoteng.top` 两个 server 块）
- [x] **前端产物已发布生产**（`frontend/dist` 不入库，走本地构建 → 打包上传）：本地 `npm run build` 成功，产物含 `ws.luoteng.top`（`assets/index-CW7NDMnd.js`）；服务器原子切换 `dist`（旧产物留档 `dist_bak_20260922-201700`）、属主恢复 `www:www`；线上 `https://luoteng.top/` **200**、首页引用新 bundle、该 bundle **200**、`/api/ai-proxy.php` **200**；`config/cdn_local.php` 权限收回 `www:www 640`
- [x] **`ws.luoteng.top` 旁路三件套全部上线并验收通过**：① 云解析新增 A 记录 `ws.luoteng.top → 8.137.12.37`（纯解析、不经 ESA；**注意 ESA 控制台无法加纯解析记录**——CNAME 接入下其记录强制走边缘，此记录必须建在云解析，NS = `dns29/dns30.hichina.com`）；② 宝塔面板以独立站点签发 Let's Encrypt 证书，落盘 `/www/server/panel/vhost/cert/ws.luoteng.top/`（SAN = `DNS:ws.luoteng.top`，2026-09-22 → 2026-12-21，**主域证书不含该子域、不可复用**）；③ 旁路 server 块以独立 vhost 文件 `/www/server/panel/vhost/nginx/ws.luoteng.top.conf` 落地（nginx 只 include `/www/server/panel/vhost/nginx/*.conf`，**贴在站点根的 `luoteng.top.nginx.conf` 不生效**），随后 `nginx -t` 通过并 reload，`nginx -T` 已能检索到 9 处 `ws.luoteng.top`
- [x] **旁路验收实证**（外网侧，非服务器本机）：`https://ws.luoteng.top/` → **404**（只暴露 `/ws` 的边界成立）；`https://ws.luoteng.top/ws` 手工握手 → **HTTP/1.1 101 Switching Protocols**，`Server: nginx`，`Sec-WebSocket-Accept` 正确，证书 `ssl_verify_result=0`；真实客户端帧往返 → `OPEN` 后发送 `{"type":"ping"}`，服务端返回 `{"type":"error","code":401,"message":"请先认证"}`，证明**数据帧双向穿透 nginx → workerman 正常**且 JWT 鉴权生效（未带令牌被拒，符合预期）。补充：**服务器本机经公网域名回连 443 会超时**（云上回流 NAT 不通），排障须从外网发起
- [ ] 第 2 步：ESA 控制台回源配置 + 转换规则/托管转换 + 缓存 + 速度优化（**待你操作**，值见 ESA 清单与本手册第 3–5 节）
- [ ] 建议补 ESA 缓存绕过规则（**规则 → 缓存规则 → 新增规则**：`/api/`、扩展名 `php`、`/index.html` 与 `/`）与用量封顶（**切换前必做**，默认 TTL 30 天会钉死首页）；同时**删除**自动生成的 `网站页面-ws.luoteng.top-1790080253408`
- [ ] 切换前源站侧预核验（**待你配完后告知**，见第 7 节）
- [ ] 第 5 步：裸域 + `www` 改 CNAME 接入 ESA（TTL 先设 **600s**，云解析免费版最小粒度，非 300s）→ 观察 24h
- [ ] 第 6 步：回滚预案（已备好，未触发）
- [ ] 本机离线端到端自测（**阻塞**：需管理员 `Start-Service MySQL80`）

---

## 附录 A：ESA 控制台配置清单（按左侧菜单逐项对应）

> 前提：`luoteng.top` 已 ICP 备案、账号实名与备案主体一致。
> 路径均为 **ESA 控制台 → 站点 `179624743327980` → 左侧菜单**。
> 取值与截图级细节见 `W5-P0-2B-ESA控制台填写清单.md`；本表只做「菜单 → 要改什么」的索引。

| # | 左侧菜单 | 配置项 | 取值 |
| --- | --- | --- | --- |
| A1 | 设置 → SSL/TLS → 概览 | 加密模式 | **完全（严格）**：ESA 到源站走 HTTPS 且校验证书，源站证书 SAN 覆盖 `luoteng.top` 为硬前提 |
| A2 | 规则 → 回源规则 | 协议 / 端口 / SNI / Host | HTTPS / `443` / `luoteng.top` / `luoteng.top`（源站 80 为 301，选 HTTP 会多一跳） |
| A3 | 规则 → 转换规则 → 托管转换 | 真实客户端 IP 标头 | **开**；名称保持默认 `ali-real-client-ip`，**不要改**（源站只认这个键） |
| A4 | 规则 → 转换规则 → 修改请求头 | 方向：ESA 到源站 → 添加 | `X-LT-Origin-Token: <密钥>`（值见 ESA 清单 / 第 6.3 节）；ESA 为**覆盖语义**，天然阻断客户端伪造同名头 |
| A5 | 缓存 → 配置 | 查询字符串 / 浏览器缓存 / 边缘缓存 | **保留全部**（不可选「忽略全部」）/ **优先遵循源站** / **遵循源站，否则默认**；此页**只有全局项** |
| A6 | **规则 → 缓存规则 → 新增规则** | 缓存资格 | `/api/`、扩展名 `php`、`/index.html` 与 `/` → **绕过缓存**；静态资源**不加规则**（源站已 `immutable`）；并**删除**自动生成的 `网站页面-ws.luoteng.top-1790080253408` |
| A7 | 缓存 → 配置 | 自定义 CacheKey | 本站直接用默认 CacheKey；静态资源可忽略无关参数；HTML/`/api/` **不可**忽略 |
| A8 | 速度和网络 → 优化 | 压缩 | Gzip / Brotli / Zstd 开；`text/event-stream`（`/api/ai-proxy.php`）**必关压缩** |
| A9 | 速度和网络 → 优化 | HTTP/2 | **开**（本站取舍：保 HTTP/2；WS 已走旁路子域，不受互斥影响 —— 见第 5.2 节） |
| A10 | 速度和网络 → 优化 | WebSocket | **关**（免费版不支持；麻将 WS 走 `wss://ws.luoteng.top/ws` 直连源站） |
| A11 | 速度和网络 → 优化 | IPv6 | 关掉可让 `ali-real-client-ip` 稳定为 IPv4；开着则为 IPv6 格式（第 5.3 节） |
| A12 | 设置 → 安全防护 → 源站防护 | 仅允许 ESA 回源 | ❌ **免费版灰置不可用**（基础版起）；改由 `X-LT-Origin-Token` 回源密钥覆盖同一风险面（第 6.5 节第 1 层） |
| A13 | DNS → 记录 | TTL / CNAME / WS 旁路 | 先把 TTL 调到 **600s**，再按第 7 节改 CNAME；`ws` A → `8.137.12.37` **在云解析（dns.console.aliyun.com）加**，ESA 控制台加不了纯解析记录 |
| A14 | 设置 → 缓存 → 刷新缓存 | — | 每次前端发布后刷新 `index.html` 与 `sw.js`（本站有 Service Worker） |

> **SSE 专项复核**：`/api/ai-proxy.php` 需同时满足「不缓存 + 关压缩 + 关 CDN 缓冲 + 读超时 ≥ 300s」。若压缩是全局开关，则另加一条针对该路径的「不压缩」规则。
>
> **经典 CDN 路径不再适用**：本手册早期版本按「CDN 控制台 → 域名管理 → 回源配置/性能优化」编写，ESA 无这些菜单；对应关系见顶部「⚠️ 重要修订」速查表。仅当我们误购经典 CDN 时才回看旧表。
>
> 面板位置随控制台版本略有差异；以你控制台实际菜单名为准，语义一一对应即可。
