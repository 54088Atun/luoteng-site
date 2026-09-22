# W5-P0-2 HTTP/3 与 CDN 方案评估

评估对象：`luoteng.top` 生产站（`/www/wwwroot/luoteng.top`）
评估时间：2026-09-22（Redis 部分当日更新）
结论摘要：HTTP/3 自建可行但需重编 nginx + 改防火墙；当前更推荐走 CDN。Redis 已修复并接入缓存，session 存储仍待决策（见第六节）。

---

## 一、生产实况（实测，只读）

| 项目 | 实测值 | 判定 |
| --- | --- | --- |
| nginx 版本 | `nginx/1.28.3` | 版本足够（1.25+ 才支持 h3） |
| QUIC 模块 | 编译参数含 `--with-http_v3_module` | 模块在 |
| nginx 链接的 TLS 库 | `built with OpenSSL 1.1.1w` | 不含 QUIC API |
| 系统 openssl | `OpenSSL 3.0.13 30 Jan 2024` | 不含 QUIC API |
| nginx 源码目录 | `/www/server/nginx/src` 不存在 | 原编译源码已清理 |
| 宝塔编译脚本 | `/www/server/panel/install/nginx.sh` 在位 | 可用宝塔重编 |
| UFW 443 | 仅 `443/tcp`，无 `443/udp` | QUIC 被拦 |
| UFW 8080 | `8080`（udp+tcp）放行 | 与 h3 无关 |
| UDP 443 / 6363 监听 | 无 | QUIC 未启用 |

关键结论：`--with-http_v3_module` 只是"能编译 h3 的模块"，真正跑 QUIC 还需要 TLS 库提供 QUIC 接口（`SSL_set_quic_method` 等）。`1.1.1w` 与 `3.0.13` 都没有，所以 `listen ... quic;` 能通过 `nginx -t` 语法检查，但起不了服务。

---

## 二、自建 HTTP/3 需要同时满足三个条件

1. TLS 库换成支持 QUIC 的版本：quictls（OpenSSL 的 QUIC 分支）或 OpenSSL 3.5+（官方原生 QUIC）。
2. 用该库重新编译 nginx（不是升级二进制，是重跑 configure/make）。
3. UFW 放行 `443/udp`，并确认云侧安全组同样放行 UDP 443。

代价与风险：

- 编译期间 nginx 需停机，分钟级不可用。
- 服务器内存 1613MB、可用 462MB，`make` 必须用 `-j1`，否则有 OOM 风险。
- 宝塔面板日后升级 nginx 会覆盖自编译结果，需写入手册。
- 服务器在国内，`github.com` 拉取 openssl 源码可能超时，需走镜像或代理。

---

## 三、推荐路线：CDN 优先

理由（按重要性排序）：

1. 对症。上一轮性能排查的结论是"客户端接入网丢包"，CDN 的就近接入 + 边缘传输优化正好治这个，这是自建 HTTP/3 拿不到的。
2. 源站零改动。不用重编 nginx、不碰防火墙、不承担停机风险。
3. 副产品。边缘 HTTPS 证书托管、边缘缓存、静态资源就近分发，一并拿到。

前置条件：

- 域名需 CNAME 接入；国内厂商要求域名已备案。
- CDN 回源需要放行厂商回源 IP，并确认 `443` 回源正常。

必须对齐的两处配置（否则会放大问题）：

- 缓存策略要与源站已上线的头部一致：HTML 为 `no-cache, must-revalidate` + etag，图片/字体 `immutable` 1 年，CSS/JS `immutable` 30 天，音视频 30 天。CDN 侧应"遵循源站"，不要对 HTML 做长缓存。
- `/api/ai-proxy.php` 的 SSE 流式必须关闭 CDN 缓冲与响应超时限制，否则流式输出会被整体缓冲后一次性吐出，AI 写作体验会明显变差。

---

## 四、执行清单 A：自建 HTTP/3（待授权后执行）

### A1. 备份（先做，可回滚的前提）

```bash
mkdir -p /root/luoteng-h3-backup
cp -a /www/server/nginx/sbin/nginx /root/luoteng-h3-backup/nginx.bin
cp -a /www/server/nginx/conf/nginx.conf /root/luoteng-h3-backup/nginx.conf
cp -a /www/server/panel/vhost/nginx/luoteng.top.conf /root/luoteng-h3-backup/
```

### A2. 取得 QUIC 版 TLS 库

首选 quictls（对 nginx 兼容性最好）：

```bash
mkdir -p /www/server/nginx/src && cd /www/server/nginx/src
git clone --depth 1 -b openssl-3.1.4+quic https://github.com/quictls/openssl.git openssl-quic
```

官方 OpenSSL 3.5 亦可，但 nginx 1.28 对 quictls 的适配更成熟。

### A3. 重编 nginx

宝塔的重编脚本需要在 configure 参数里把 `--with-openssl=` 指向新源码目录，再执行安装。要点：

- 保留原有全部 `--with-*` 参数，只改 `--with-openssl` 的路径。
- `make` 加 `-j1`，规避内存压力。
- 编译完成后 `nginx -V` 应显示 `built with OpenSSL 3.1.4...`（含 quic）。

### A4. 放行 UDP 443

```bash
ufw allow 443/udp
ufw status | grep 443
```

同时在云控制台安全组放行 UDP 443。

### A5. 站点配置

在 `luoteng.top.conf` 的 443 server 段内增加：

```nginx
listen 443 quic reuseport;
add_header Alt-Svc 'h3=":443"; ma=86400' always;
```

`Alt-Svc` 是让浏览器知道"本域名也支持 h3"的唯一途径，必须带 `always` 以便错误响应也返回。

### A6. 验证

```bash
nginx -t && nginx -s reload
ss -lunp | grep 443
curl --http3 -I https://luoteng.top/
```

浏览器侧以 DevTools 协议列显示 `h3` 为准（Alt-Svc 生效后需重新发起连接）。

### A7. 回滚

```bash
cp -a /root/luoteng-h3-backup/nginx.bin /www/server/nginx/sbin/nginx
cp -a /root/luoteng-h3-backup/luoteng.top.conf /www/server/panel/vhost/nginx/
nginx -t && nginx -s reload
```

---

## 五、执行清单 B：CDN（待你选定厂商与账号）

1. 选定厂商与套餐，确认域名备案状态。
2. 源站配置：放行回源 IP、确认 443 回源可用。
3. 缓存规则：HTML 遵循源站；`/images/`、`/fonts/`、`/assets/` 等 immutable 路径长缓存；`/api/` 全路径不缓存。
4. 特殊规则：`/api/ai-proxy.php` 关闭缓冲、放宽响应超时（保障 SSE）。
5. 切换：改 DNS 为 CNAME，观察 24 小时后确认 Alt-Svc 与 h3 生效。
6. 回滚：CNAME 改回源站 IP，TTL 建议先设 300 秒。

---

## 六、Redis：不是"没装"，而是启动失败（已修复）

### 6.1 结论更正

先前判断"生产未安装 Redis"是**误判**。误判来源是只查了宝塔的安装路径 `/www/server/redis`（该路径确实不存在）。

实际上 Redis 早已安装：apt 包 `redis-server 7.0.15`，systemd 单元 `redis-server.service` 为 `enabled`。但服务自 2026-09-15 起反复启动失败（restart counter 已到 5），从应用侧看与"没装"完全一样 —— 每个请求都连不上，缓存收益为零，还额外产生一条 `error_log`。

### 6.2 两个根因

根因一：systemd 单元的可执行路径白名单漏了 jemalloc 所在目录。

- 现象：`/usr/bin/redis-server: error while loading shared libraries: libjemalloc.so.2: failed to map segment from shared object`
- `ldd /usr/bin/redis-server` 显示 `libjemalloc.so.2 => /usr/local/lib/libjemalloc.so.2` —— 这是 nginx 自编译 jemalloc 的产物，不在发行版路径 `/usr/lib/x86_64-linux-gnu/`
- `redis-server.service` 里带 `NoExecPaths=/` + `ExecPaths=` 白名单，白名单只列了 `/usr/bin/redis-server`、`/usr/lib`、`/lib`，不含 `/usr/local/lib`，于是动态库 mmap 被拒
- 直接执行 `/usr/bin/redis-server --version` 却**正常**（Redis 7.0.15 / jemalloc-5.3.0）—— 正是"命令行能跑、systemd 跑不了"这个差异暴露了根因

根因二：日志与 dump 文件属主错误。

- 补上白名单后，错误变成 `Can't open the log file: Permission denied`
- `/var/log/redis/redis-server.log` 为 `root:adm 0644`（logrotate 以 root 重建，配置里缺 `create` 指令）
- `/var/lib/redis/dump.rdb` 为 `root:root`

### 6.3 修复动作（生产侧）

| 文件 | 变更 |
| --- | --- |
| `/etc/systemd/system/redis-server.service.d/10-jemalloc-path.conf` | 新增 override：`ExecPaths=` 后补 `/usr/bin/redis-server`、`/usr/lib`、`/lib`、`/usr/local/lib` |
| `/etc/logrotate.d/redis-server` | 在 `delaycompress` 后补 `create 0640 redis adm` |
| `/etc/redis/redis.conf` | 追加 `maxmemory 128mb` 与 `maxmemory-policy volatile-lru` |
| 文件属主 | 日志改 `redis:adm 0640`；`dump.rdb` 改 `redis:redis` |

明确未动的部分：`/usr/local/lib/libjemalloc.so.2` 原样保留（nginx 依赖它且工作正常），nginx 配置零改动。

备份位置 `/root/luoteng-redis-backup/`：`redis.conf.bak`、`unit.txt`（原单元全文）、`logrotate.bak`。

### 6.4 验证（实测）

- `systemctl is-active redis-server` = `active`，`is-enabled` = `enabled`，启动时间 2026-09-22 10:21:29
- `redis-cli ping` = `PONG`；`maxmemory` = `134217728`；`maxmemory-policy` = `volatile-lru`；`rejected_connections` = 0
- PHP 侧：`RedisCache::instance()->isAvailable()` = `true`；`set` / `get` / `remember` 往返全部成功
- 站点 error log 中 `[RedisCache] 连接失败` 从修复前每请求一条，变为 **09:00 起 0 条**；同时段触发 `announcement.php`、`get_artworks.php`、首页均为 200
- 缓存已实际吃上量：`keyspace_hits` 出现增长，`dbsize` 随真实请求产生键

一个未处理的非阻塞告警：Redis 日志中有 `vm.overcommit_memory = 0` 提示 2 次，属内核参数建议项，不影响运行。

### 6.5 仍未生效的一项：Session 依旧落在文件

`config.php` 的实际加载顺序是：

- 第 58 行 `session_set_cookie_params()`
- 第 66 行 `session_start()` ← session 在这里就已经启动
- 第 97-113 行 会话空闲超时处理
- 第 115-122 行 才 `require redis_config.php` + `redis_init()`

而 PHP 要求 `ini_set('session.save_handler', ...)` 必须在 session 启动**之前**调用，session 已 active 后再设会被静默忽略。所以 `redis_init()` 里那句 `ini_set('session.save_handler','redis')` 是空操作，session 一直保存在文件里。

实测佐证（同一环境，只改顺序）：

| 场景 | `save_handler` | 结果 |
| --- | --- | --- |
| 先 `require config.php`（线上真实顺序） | `files` | Redis 中无 session 键 |
| 先 `redis_init()` 再 `session_start()` | `redis`（`save_path=tcp://127.0.0.1:6379`） | Redis 中出现 `PHPREDIS_SESSION:<sid>`，`gc_maxlifetime=86400` 生效 |

即 Redis 的 session 处理器本身完全可用，只差把初始化挪到 `session_start()` 之前。

修复方式很小：把第 115-122 行整体上移到第 58 行之前即可，但有两个必须提前知道的副作用：

- 切换后**现有登录态一次性失效**，在线用户需要重新登录一次。
- Redis 从此成为登录态依赖。

好在这段代码是 fail-safe 的：Redis 不可用时 `initSession()` 直接 return，`save_handler` 保持 `files`，站点自动退回文件 session，不会因为 Redis 挂掉而无法登录。

是否切换需你确认。

---

## 七、遗留阻塞项

- 本机 `MySQL80` 服务为 `Stopped`，离线端到端自测与断网演练阻塞，需管理员启动后继续。
- 生产仅配置 `deepseek` 一家供应商，P0-1 的备选链在生产实际不生效；单供应商场景依赖已上线的 fail-open 兜底。如需真实降级能力，需补 `zhipu`/`qwen` 的 key。
- 可选清理：`/root/luoteng-perf-backup-20260921/`、`/root/luoteng-dist-backup-20260921-212049.tar.gz`、`frontend/dist_bak_20260921-212049`。`/tmp/h3test*.log` 与本次 Redis 探针脚本均已清理。
