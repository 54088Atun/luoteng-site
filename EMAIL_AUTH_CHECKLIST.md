# 邮箱验证 + 忘记密码 实施清单

> 目标：上线邮箱验证体系，并为用户提供自助找回密码能力。
> 发信渠道：**阿里云邮件推送 DirectMail**（SMTP 接入）
> 创建日期：2026-09-10
> 状态：**M1–M6 全部完成；M7 生产已上线（2026-09-13 18:44 迁移执行完毕，7 步全绿 + 备份 231KB）；7.8/7.9/7.11/7.12/7.13/7.19 已于 2026-11-15 人工复验通过；唯一剩余 7.16 的 DMARC / DKIM 记录（需在 DNS 控制台添加）**

---

## 0. 决策基线（已锁定，实现时不得偏离）

| # | 决策项 | 结论 | 备注 |
|---|---|---|---|
| D1 | 验证范围 | **全部用户强制验证** | 仅豁免 `super_admin` / `admin` |
| D2 | 观察者 | **必须验证**，但走引导式拦截 | `observer` 不豁免；用引导页而非 403，避免锁死 |
| D3 | 存量无邮箱用户 | 登录后**引导绑定邮箱** | 验证前可浏览，限制投稿/评论等写操作 |
| D4 | 发送策略 | **懒验证**（登录时才发） | 不做群发，规避 200 封/天限额 |
| D5 | 注册邮箱 | **必填** + 格式校验 + 唯一性校验 | 与 D4 配合，新用户注册即发一封 |
| D6 | 注册手机号 | **选填**，填了才校验格式 | 从「二选一」改为可选 |
| D7 | 注册昵称 | **移除输入框**，一律随机生成 | `users.nickname` 列保留，个人中心可改 |
| D8 | 发信渠道 | 阿里云 DirectMail（SMTP） | M1 可用 QQ 邮箱过渡打通链路 |
| D9 | 邮件模板策略 | **不使用控制台模板**，代码内联渲染 HTML | 走 SMTP 直发可绕过 1-3 工作日审核；文案改动即时生效 |

### 决策配套的风险处置

- **D2 的锁死风险**：观察者未验证时，后台不可返回 403，必须跳转「绑定/验证邮箱」页并携带原路径参数，验证通过后回跳。否则观察者无法自助恢复。
- **D3 的兼容风险**：存量手机注册用户 `email` 存的是空字符串 `''`，MySQL 唯一索引下 `''` 只能存在一行。迁移时必须**先批量转为 `NULL`**，否则第二个手机用户写入即失败。
- **D4 的用户体验**：懒验证意味着存量用户在被"引导"时才感知到验证要求，需要在引导页文案中说明原因。
- **D9 的依据**：控制台模板需 1-3 个工作日审核、要求带退订链接（与事务性邮件语义冲突）、且审核通过后重新编辑会重置为草稿需重提。本项目走 SMTP 直发原始 HTML，可完全规避。模板管理仅保留给后续可能的营销群发场景。

---

## 1. M1 · 发信层打通（先决条件）✅ 已完成

> 验收标准：能用测试脚本真发一封邮件，并在 QQ 邮箱成功收到。
> 状态：**2026-09-10 完整验收通过**（本地 + 服务器双端实发成功，邮件渲染正常）

- [x] 1.0 验收证据
  - 本地：`250 Data Ok: queued as freedom ###envid=600000356435885376`
  - 服务器：`250 Data Ok: queued as freedom ###envid=600000356493817543`
  - 收件端确认：邮件标题、发件人「陆筒工作室」、中文正文、验证按钮、
    备用链接、页脚反馈邮箱（`3232762850@qq.com`）全部渲染正常，无乱码

- [x] 1.1 引入 PHPMailer：**内联至 `lib/PHPMailer/`（v6.9.3）**
  - 偏离原计划（`composer require`），原因见下方说明
  - 取 `PHPMailer.php` / `SMTP.php` / `Exception.php` / `LICENSE` 四个文件
- [x] 1.2 新建 `api/mailer.php`，封装统一发信函数
  - `send_mail(string $to, string $subject, string $html): bool`
  - 辅助函数：`mail_config()` / `mail_is_configured()` / `mail_site_url()` / `mail_verify_url()` / `mail_reset_url()`
  - 配置读取：`api/mail_config.local.php` → 常量缺失则返回 `false` 静默降级
  - 发信失败只写 `error_log`，**不回显 SMTP 原始报错**（防信息泄露）
  - `CharSet = 'UTF-8'` + `Encoding = base64`，解决中文主题/正文乱码
  - `SMTPDebug` 仅 CLI 下生效，Web 请求强制关闭（调试输出会 echo，污染 JSON 响应）
  - 显式 `addReplyTo()` —— SMTP 接口无法自动读取控制台回信地址
  - `msgHTML()` 自动生成纯文本备选，提升反垃圾评分
- [x] 1.3 新建 `api/mail_config.local.php.example`
  - 字段：`MAIL_HOST` / `MAIL_PORT` / `MAIL_SECURE` / `MAIL_USER` / `MAIL_PASS` / `MAIL_FROM` / `MAIL_FROM_NAME` / `MAIL_REPLY_TO` / `MAIL_SITE_URL` / `MAIL_DEBUG`
  - 新增 `MAIL_REPLY_TO`（原计划遗漏，SMTP 发信必需）
  - 新增 `MAIL_SITE_URL`（原计划遗漏，邮件链接必须区分测试/生产环境）
- [x] 1.4 新建 `api/mail_config.local.php` 并加入 `.gitignore`
  - 测试环境 `MAIL_SITE_URL = https://test.luoteng.top`
  - 生产环境需另建一份，`MAIL_SITE_URL = https://luoteng.top`
  - 已验证：`git status` 中不出现该文件
- [x] 1.5 编写两套邮件模板（内联样式 + table 布局，兼容老版邮箱客户端）
  - 渲染在 `api/mailer.php` 内完成（`render_verify_email()` / `render_reset_email()`）
  - 共用外壳 `mail_layout()` + 按钮块 `mail_button_block()`
  - 页脚反馈邮箱取 `MAIL_REPLY_TO` 的值，非硬编码
- [x] 1.6 编写一次性测试脚本 `scripts/test_mail.php`
  - 用法：`php scripts/test_mail.php <收件邮箱>`
  - 输出配置检查 + 链接预览 + SMTP 调试日志 + 失败原因排查清单
  - 仅 CLI 可执行，避免被 Web 直接访问
- [x] 1.7 出站 465 端口 —— **已验证通过**
  - 服务器 ufw 默认策略为 `allow (outgoing)`，实测 TCP 连通 `smtpdm.aliyun.com:465` OK
  - 无需额外防火墙规则
- [x] 1.9 服务器端配置部署与验证 —— **已完成**
  - `/www/wwwroot/luoteng.top.test/api/mail_config.local.php`，属主 `www:www 644`
  - SHA256 与来源一致，`php -l` 通过
  - 应用层加载：`mail_is_configured()` → YES，`mail_site_url()` → `https://test.luoteng.top`
- [x] 1.8 阿里云 DirectMail 控制台配置（已完成）
  - [x] 1.8.1 新建发信域名 `mail.luoteng.top`
  - [x] 1.8.2 添加 DNS 记录并验证
  - [x] 1.8.3 域名状态「验证通过」
  - [x] 1.8.4 创建发信地址 `no-reply@mail.luoteng.top`
  - [x] 1.8.5 ~~创建邮件模板~~ **不需要**（见 D9）
  - [x] 1.8.6 回信地址 `3232762850@qq.com`（已通过验证）
  - [x] 1.8.7 **发信地址类型必须为「触发邮件」**（曾误选批量邮件，已修正）
  - [x] 1.8.8 设置 SMTP 密码
  - 另：已创建的两个发信配置（`reset_password` / `verify_email`）关联发信地址数为 0，处于未启用状态，无副作用

**M1 交付物**：
| 文件 | 说明 |
|---|---|
| `api/mailer.php` | 发信封装 + 模板渲染 |
| `api/mail_config.local.php.example` | 配置模板（可入库） |
| `api/mail_config.local.php` | 实际配置（已 gitignore） |
| `scripts/test_mail.php` | 连通性测试脚本 |
| `lib/PHPMailer/` | PHPMailer v6.9.3（4 个文件） |

### 偏离说明：为何内联 PHPMailer 而非 composer

原计划用 `composer require phpmailer/phpmailer`，实际改为内联至 `lib/PHPMailer/`，原因：

1. `vendor/` 被 `.gitignore` 忽略，依赖无法随 git 部署
2. `deploy/deploy.sh` 的 `--composer` 需服务器预装 composer 或 `composer.phar`
3. 本机 composer 不在 PATH（本次为临时下载 `composer.phar` 使用后已删除）
4. 内联后可零服务器工具依赖，随现有 git 部署流程直接生效

代价：升级 PHPMailer 需手动替换文件（当前版本已在文件头部标注）。

---

## 2. M2 · 数据库迁移

> 验收标准：`users` 表结构含验证字段，`email_tokens` 表可正常读写，存量数据无冲突。
> 状态：**✅ 迁移已完成（2026-09-11 12:42 服务器执行，含备份）**

### 服务器前置核验结果（2026-09-10 15:16）

| 检查项 | 结果 | 判断 |
|---|---|---|
| PHP 版本 | 8.3.6 | ✅ |
| 实际库名 | `luoteng_test`，与配置一致 | ✅ |
| `users` 表 | 存在于 `luoteng_test`，约 6 行 | ✅ |
| 邮箱数据 | 总数 6 / 空字符串 1 / NULL 0 / 有效 5 | ✅ 1 行需转 NULL |
| `email` 列 | `varchar(100) NULL=YES DEFAULT=''` | ⚠️ 可空但默认值是空串，需改 NULL |
| **重复邮箱** | **`3232762850@qq.com` × 3** | ❌ **阻塞项** |
| `uk_email` 索引 | 不存在（现有 `idx_email` 为普通索引） | 待补 |
| 角色分布 | `super_admin` 1 / `admin` 1 / `observer` 1 / `user` 3 | 2 豁免，4 需验证 |
| `email_tokens` 表 | 不存在 | 待创建 |

**关键发现**：`3232762850@qq.com` 被 3 个账号共用，会导致：
1. `uk_email` 唯一索引创建失败（迁移第 5 步会跳过）
2. 该邮箱的「忘记密码」会命中 3 条记录，无法确定重置哪个账号

**必须先处理重复邮箱，再执行迁移。**

### 处理步骤

```bash
cd /www/wwwroot/luoteng.top.test

# 1. 查看重复分组与全部账号（只读）
php scripts/m2_fix_dup_email.php

# 2. 选定要保留邮箱的账号 ID 后，先预览方案
php scripts/m2_fix_dup_email.php --fix-keep=<ID>

# 3. 确认无误后执行（其余账号邮箱置为 NULL）
php scripts/m2_fix_dup_email.php --fix-keep=<ID> --yes

# 4. 复查无重复后，执行 sql/add_email_auth.sql
```

> **最新状态（2026-09-11）**
> `php scripts/m2_fix_dup_email.php` 已确认「无重复邮箱」，可以执行迁移。
>
> ⚠️ **phpMyAdmin 导入两个 SQL 均失败的根因**
> `sql/m2_precheck.sql` 与 `sql/add_email_auth.sql` 都使用 `information_schema` + `DATABASE()` + `FROM users`。
> phpMyAdmin 若未在左侧栏**先点中 `luoteng_test` 库**，`DATABASE()` 会返回 `information_schema`，
> 于是 `FROM users` 被解析到系统库 → 报 `#1109 Unknown table 'USERS'`。
> **两个文件会同时失败**，与用户报告的现象一致。
>
> ✅ **处置：改走 PHP 直连（新增 `scripts/m2_migrate.php`）**
> 经 `config/db_config.php` 直连业务库，无选库歧义，且自带幂等判断与核验报告：
> ```bash
> cd /www/wwwroot/luoteng.top.test
> php scripts/m2_migrate.php                  # ① 预览：只列出将要执行的变更，不改数据
> php scripts/m2_migrate.php --yes --backup   # ② 确认后执行（先自动 mysqldump 备份）
> php scripts/m2_migrate.php --check          # ③ 随时复查迁移结果
> ```

被置为 NULL 的账号会走「登录后引导绑定邮箱」流程重新绑定（D3）。

> **⚠️ 服务器 CLI PHP 缺少 mbstring 扩展**
> 执行 `php scripts/...` 报 `Call to undefined function mb_substr()`。
> 站点 Web 环境（php-fpm）的 mbstring 正常 —— 项目 20 个文件、42 处在用 `mb_*`，
> 说明缺的只是 CLI 所用的 php.ini。
> 处置：脚本内的 `u_cut()` / `u_pad()` 已改为**不依赖 mbstring**
> （优先 `mb_substr`，缺失时回退 PCRE），两种环境输出已验证一致。
> 后续 M3 新代码同样避免依赖 mbstring。

- [x] 2.1 前置核验脚本 → `scripts/m2_precheck.php`（PHP 直连，规避 phpMyAdmin 选库问题）
  - [x] 已在服务器执行完毕，结果见上表
- [x] 2.1b 重复邮箱处理脚本 → `scripts/m2_fix_dup_email.php`
  - 三段式：只读查看 / 预览方案 / 确认执行，防误操作
- [x] 2.0 重复邮箱已处理：`php scripts/m2_fix_dup_email.php` 输出「无重复邮箱」
- [x] 2.2 迁移脚本已编写 → `sql/add_email_auth.sql`（8 步，全部幂等）
- [x] 2.2b **新增 `scripts/m2_migrate.php`（推荐执行入口）**
  - PHP 直连业务库，彻底规避 phpMyAdmin 选库导致的 `#1109`
  - 四段式：预览（默认，零改动）/ `--yes` 执行 / `--check` 只核验 / `--backup` 先备份
  - 全部步骤幂等；逐步打印 ✅/⏭/❌，末尾输出核验报告与统计
  - 所有 SQL 字符串字面量使用单引号，规避服务器开启 `ANSI_QUOTES` 时的解析差异
  - 已 `php -l` 通过；本地无 MySQL，连接失败分支已验证输出清晰
- [x] 2.3 `users` 新增 `email_verified TINYINT(1) NOT NULL DEFAULT 0`
- [x] 2.4 空邮箱批量转 `NULL`（**置于加索引之前，顺序不可颠倒**）
- [x] 2.5 补 `uk_email` 唯一索引（三重防护：索引不存在 + 无重复 + 已转 NULL）
- [x] 2.6 全量标记未验证并**豁免管理员**
  ```sql
  UPDATE users SET email_verified = 1, email_verified_at = NOW()
  WHERE role IN ('super_admin', 'admin');
  ```
  （`observer` 不在豁免列表，D2 要求其必须验证）
- [x] 2.7 `email_tokens` 建表语句（含 `uk_selector` / `idx_user_purpose` / `idx_expires`）
- [x] 2.8 过期令牌清理脚本 → `scripts/purge_email_tokens.php`（支持 `--dry` 试运行与自定义保留天数）
- [x] 2.9 **迁移已执行完成（2026-09-11 12:42 服务器）**
  - 命令：`php scripts/m2_migrate.php --yes --backup`
  - 备份：`storage/backups/db_luoteng_test_20260911_124217.sql`（67.3 KB）
  - 结果：7 项变更全部 ✅
  ```
  ✅ 新增 email_verified 字段
  ✅ 新增 email_verified_at 字段
  ✅ 规范化 email 列
  ✅ 空字符串邮箱转为 NULL（1 行）
  ✅ 加 uk_email 唯一索引
  ✅ 豁免管理员邮箱验证（2 行）
  ✅ 创建 email_tokens 表
  ```
  - 核验：`已验证=2, 未验证=4, 无邮箱=1, 总数=6`；`email_tokens` 索引
    `idx_expires / idx_user_purpose / PRIMARY / uk_selector` 齐全
  - 遗留：`idx_email` 已被 `uk_email` 覆盖（冗余，可选清理，不影响功能）

### M2 采用的技术手段

迁移脚本全程使用 `information_schema` 判断 + `PREPARE/EXECUTE` 动态执行，
使每条语句**幂等**——重复执行不会因「列/索引/表已存在」而中断，可安全重跑。

核验与修复走 PHP 脚本直连业务库，而非 phpMyAdmin ——
后者的「当前库」上下文可能停留在 `information_schema`，
导致 `FROM users` 被解析到系统库并报 `#1109 Unknown table 'USERS'`。

`email` 列规范化同时处理两件事：放开可空性、把默认值从 `''` 改为 `NULL`。
后者不可省略——默认值为空串时，未指定邮箱的新用户会写入 `''`，
在唯一索引下只能存在一行，第二个即冲突。

**M2 交付物**：`scripts/m2_precheck.php`、`scripts/m2_fix_dup_email.php`、`sql/add_email_auth.sql`

---

## 3. M3 · 邮箱验证闭环

> 验收标准：注册后可收到验证邮件，点击链接后 `email_verified` 置 1。
> 状态：**✅ 已完成**

- [x] 3.1 新建 `api/send_verify_email.php`
  - [x] 需登录态；生成令牌 → 入库 → 发信
  - [x] 限流：`ratelimit('send_verify_mail', 5, 3600)`（每 IP 每小时 5 次）
  - [x] 同一用户重复请求时：作废旧令牌，只保留最新一封
  - [x] 60 秒内重复请求直接返回「已发送」，避免连点
- [x] 3.2 新建 `api/verify_email.php`
  - [x] 入参：`selector` + `token`（GET/POST 均可）
  - [x] 流程：按 selector 查库 → 校验 `purpose='verify'`、未使用、未过期 → 比对 SHA-256 → 更新 `users.email_verified=1` → 标记 `used_at`
  - [x] 校验通过后：清掉该用户所有 `purpose='verify'` 令牌
  - [x] 核对 `email_tokens.email` 与 `users.email` 一致，防止改邮箱后旧链接仍可用
- [x] 3.3 改造 `api/register.php`
  - [x] 邮箱改为**必填**
  - [x] 邮箱唯一性校验
  - [x] 手机号改为**选填**
  - [x] 移除 `nickname` 入参，随机生成
  - [x] 注册成功后自动发验证邮件
  - [x] 注册响应体带上 `email_verified: 0`
- [x] 3.4 改造 `api/update_profile.php`
  - [x] 邮箱变更时强制重置验证态并重发验证邮件
  - [x] 邮箱唯一性校验
- [x] 3.5 改造 `api/login.php`
  - [x] 登录响应体增加 `email_verified` 字段
  - [x] 懒验证触发：登录成功且未验证 → 补发验证邮件
  - [x] **不拦截登录**：验证状态交由前端守卫处理
- [x] 3.6 改造 `api/config.php`
  - [x] 新增 `require_verified_email()` 与 `email_verify_state()`
  - [x] 响应区分 `need_email_bind` / `need_email_verify`
  - [x] **灰度安全开关**：`users.email_verified` 列不存在（迁移未执行）时门禁自动跳过，
        避免上线前误伤全部写操作
  - [x] 已挂载到写操作接口：`submissions.php`（非 GET）、`comments.php`(POST)、
        `toggle_like.php`、`user_interactions.php`（非 GET）、`post_confession.php`、
        `post_mood.php`、`submission_upload.php`
- [x] 3.7 改造 `api/admin/users.php`
  - [x] 用户列表 SELECT 增加 `email_verified` 字段（列不存在时自动降级）
  - [x] 沿用 `mask_privacy()` 对 observer 视角脱敏（邮箱、手机号）
- [x] 3.8 改造 `api/get_profile.php` / `api/check_session.php`
  - [x] 均返回 `email_verified` / `email_verify_exempt` / `email`（供徽标与路由守卫判断）

**M3 交付物**：`api/send_verify_email.php`、`api/verify_email.php`，改造 `register.php` / `update_profile.php` / `login.php` / `config.php` / `admin/users.php` / `get_profile.php` / `check_session.php`

---

## 4. M4 · 忘记密码闭环

> 验收标准：未登录状态可自助重置密码，旧令牌与过期令牌均被拒绝。
> 状态：**✅ 已完成**

- [x] 4.1 新建 `api/forgot_password.php`
  - [x] 4.1.1 入参：`email` + 图形验证码
  - [x] 4.1.2 校验 `captcha.php` 验证码（大小写不敏感，校验后立即销毁）
  - [x] 4.1.3 限流：`ratelimit('forgot_password', 3, 3600)`（每 IP 每小时 3 次）
  - [x] 4.1.4 **防用户枚举**：邮箱存在与否，均返回同一句「如果该邮箱已注册，我们已发送重置邮件」
  - [x] 4.1.5 邮箱存在时：生成令牌 → 入库 → 发重置邮件
  - [x] 4.1.6 同一用户重复请求时作废旧令牌，只保留最新一封
- [x] 4.2 新建 `api/reset_password.php`
  - [x] 4.2.1 入参：`selector` + `token` + `new_password` + `confirm_password`
  - [x] 4.2.2 密码规则沿用 `/^\S{8,20}$/`（与注册、改密保持一致）
  - [x] 4.2.3 令牌校验：purpose 必须是 `reset`、未使用、未过期、哈希匹配
  - [x] 4.2.4 更新密码：`password_hash($pwd, PASSWORD_BCRYPT)`
  - [x] 4.2.5 **清除 `legacy_6digit` 标记**
  - [x] 4.2.6 单次使用：改密成功后删除该用户全部 `purpose='reset'` 令牌
  - [x] 4.2.7 重置成功后 `session_regenerate_id(true)` 并自动登录
  - [x] 4.2.8 重置成功后写一条 `notifications` 站内信

**M4 交付物**：`api/forgot_password.php`、`api/reset_password.php`

---

## 5. M5 · 前端页面与路由守卫

> 验收标准：全流程可在手机端完成，未验证用户被正确引导且能自助恢复。
> 状态：**✅ 已完成（`npm run build` 通过）**

- [x] 5.1 改造 `frontend/src/api/auth.js`，新增 5 个方法
  - `forgotPassword(email, captcha)` → `/forgot_password.php`
  - `resetPassword({selector, token, new_password, confirm_password})` → `/reset_password.php`
  - `verifyEmail(selector, token)` → `/verify_email.php`
  - `sendVerifyEmail()` → `/send_verify_email.php`
  - `bindEmail(email)` → `/update_profile.php`（只传 email，复用唯一性校验 + 重置验证态 + 重发验证信）
- [x] 5.2 改造 `frontend/src/components/AuthModal.vue`
  - [x] 5.2.1 登录表单增加「忘记密码？」入口
    - **实现偏离**：不跳 `?action=forgot`，而是直接切到独立页面 `/forgot-password`
      （忘记密码需要图形验证码，弹层空间不足；独立页对手机端更友好）
  - [x] 5.2.2 ~~扩展 `visible` 支持 `forgot` 模式~~ —— 由 5.2.1 的独立页方案取代
  - [x] 5.2.3 注册表单**删除昵称输入框**（对应 D7），并加一行说明「昵称将由系统自动生成」
  - [x] 5.2.4 注册表单邮箱改为**必填**，placeholder 明确「用于接收验证邮件（必填）」
  - [x] 5.2.5 注册表单手机号标注「手机号（选填）」
  - [x] 5.2.6 登录/注册成功后若未验证 → 自动引导到 `/bind-email`（携带 `redirect`）
- [x] 5.3 新增 `frontend/src/views/ForgotPasswordView.vue`
  - 邮箱 + 图形验证码（图片/数学题双模式自适应）→ 提交 → 统一成功提示
  - 失败自动刷新验证码；成功页含「返回登录 / 再试一次」
- [x] 5.4 新增 `frontend/src/views/ResetPasswordView.vue`
  - 读取 `selector` + `token` → 新密码 + 确认密码（含「显示密码」）→ 提交
  - 成功后自动登录并刷新会话；`used/expired/not_found/mismatch` 分流为「链接失效」页
- [x] 5.5 新增 `frontend/src/views/VerifyEmailView.vue`
  - 进入即自动提交 → 三态展示：校验中 / 成功（区分「此前已验证」）/ 失败（含过期与已使用文案）
- [x] 5.6 新增 `frontend/src/views/BindEmailView.vue`（**D2/D3 的核心承载页**）
  - 四态：未登录 / 已完成验证 / 已绑未验证（重发 + 更换邮箱）/ 未绑定（输入邮箱绑定）
  - 支持 `?redirect=`，验证通过后回跳原页面（观察者回跳后台）
  - 提供「稍后再说」，避免把用户锁死（D2）
- [x] 5.7 改造 `frontend/src/router/index.js`
  - [x] 5.7.1 注册 4 条新路由：`/forgot-password`、`/reset-password`、`/verify-email`、`/bind-email`
  - [x] 5.7.2 前置守卫：已登录且未验证（非豁免）→ 跳 `/bind-email?redirect=<原路径>`
  - [x] 5.7.3 `EMAIL_VERIFY_OPEN_PATHS` 白名单放行，避免死循环
  - [x] 5.7.4 后台路由命中未验证时同样引导（引导式拦截，不做 403）
  - [x] **与 5.7.2 的偏离（重要）**：不做「全站强制跳转」——仅拦截
        `requiresVerifiedEmail` 标记的路由（当前为 `/upload`）与后台路由；
        普通浏览（首页/画廊/作品详情等）不阻断，符合 D3「验证前可浏览」。
        `AdminLoginView` 登录后亦做同样引导。
- [x] 5.8 改造 `frontend/src/stores/auth.ts`
  - 新增 `hasEmail` / `emailVerified` / `needsEmailVerify` 三个计算属性供守卫使用
  - 依赖 `check_session.php` 返回的 `email_verified` / `email_verify_exempt`（见 3.8）
- [x] 5.9 改造 `frontend/src/views/ProfileView.vue`
  - [x] 5.9.1 邮箱旁增加徽标：未绑定 / 未验证 / 已验证（三色）
  - [x] 5.9.2 未验证时显示「重新发送验证邮件」+「去验证」按钮
  - [x] 5.9.3 昵称字段保留可编辑（对应 D7 的后续修改入口）
  - [x] 5.9.4 改邮箱保存成功后自动刷新资料，徽标同步回「未验证」
- [x] 5.10 手机端适配
  - 4 个新增页面全部采用 `768px` + `480px` 双断点，小屏按钮满宽、验证码框收窄

**M5 交付物**：4 个新页面，改造 `api/auth.js` / `AuthModal.vue` / `router/index.js` / `stores/auth.ts` / `ProfileView.vue` / `AdminLoginView.vue`

---

## 6. M6 · 安全加固（贯穿 M3/M4）

- [x] 6.1 令牌安全四要素
  - 明文不落库：仅存 `hash('sha256', $token)`
  - CSPRNG 生成：`random_bytes(32)` / `bin2hex`
  - 单次使用：成功后立即失效全部同类令牌
  - 有效期 1 小时：`expires_at = NOW() + INTERVAL 1 HOUR`
- [x] 6.2 防用户枚举：`forgot_password` 与 `register` 的响应文案不得泄露账号是否存在
  - `forgot_password`：邮箱不存在 / 格式非法 / 存在但发信失败，均返回同一句
  - 恒时比对：`hash_equals()` 避免时序侧信道（`email_token_lib.php`）
- [x] 6.3 限流全覆盖
  - 发送验证邮件：5 次/小时/IP（`send_verify_email.php`，另有 60 秒去重）
  - 忘记密码：3 次/小时/IP（`forgot_password.php`）
  - 重置密码提交：10 次/小时/IP（`reset_password.php`）
- [x] 6.4 CSRF：`forgot_password` / `send_verify_email` 挂 `verify_csrf()`
  - `reset_password` / `verify_email` 为邮件链接入口（无会话），改由一次性令牌 + 限流保护
- [x] 6.5 会话安全：重置密码后 `session_regenerate_id(true)`
- [x] 6.6 邮箱变更即失效：改邮箱后旧验证链接立即作废
  - 双层保障：`update_profile.php` 换邮箱时删除旧 verify 令牌；
    校验时再比对 `email_tokens.email` 与 `users.email` 是否一致（不一致即作废）
- [x] 6.7 邮件正文禁止含明文密码（两套模板均不含任何密码字段）
- [x] 6.8 错误信息脱敏：SMTP 报错只进 `error_log`，不回显给用户
- [x] 6.9 **备份安全（M7 复查时补）**
  - nginx 已有 `\.(local\.php|sql|md|log|bak|old|swp)$` 规则，`*.sql` 访问返回 403，
    备份文件不会被公网下载（实测规则存在于 `test.luoteng.top.nginx.conf`）
  - **但原实现把备份写到了站点内的 `storage/backups/`，存在两个问题**：
    1. 依赖单条 nginx 规则兜底，安全不该押在扩展名匹配上
    2. 站点目录内文件易被 `git add -A` 误提交（备份含全部用户数据）
  - **已修复**：`m2_migrate.php --backup` 备份目录改为
    `M2_BACKUP_DIR > BACKUP_DIR > /www/backup/db`，**默认落在 web 根之外**，
    与既有 `scripts/backup_db.php` 同一惯例；目录不可写则中止迁移
  - **已修复**：`.gitignore` 增加 `/storage/` 规则，防运行时数据入库
  - 遗留：服务器上首次迁移产生的 `storage/backups/db_luoteng_test_20260911_124217.sql`
    仍在站点目录内，建议移走或删除（见下方清理命令）

---

## 7. M7 · 验证与上线

### 静态检查
- [x] 7.1 所有新增/改动的 PHP 文件执行 `php -l` 语法检查
  - 14 个文件全部 `No syntax errors detected`
- [x] 7.2 前端执行 `npm run build` 确认构建通过
  - `✓ built in 17.70s`（仅有既有的 chunk >500kB 提示，非错误）

### 功能测试（逐项确认）

**前置：确认发信链路仍可用**

```bash
cd /www/wwwroot/luoteng.top.test
/www/server/php/82/bin/php scripts/test_mail.php <你的邮箱>   # 应打印 250 Data Ok
```

**测试账号对照（存量数据，迁移后状态）**

| ID | 用户名 | 角色 | 邮箱 | 预期行为 |
|---|---|---|---|---|
| 2 | test2 | admin | 323276@qq.com | **豁免**，登录直进 |
| 3 | test3 | super_admin | 3232762850@qq.com | **豁免**，登录直进 |
| 1 | test1 | observer | 3232@qq.com | 未验证 → 引导到绑定页（**D2 核心用例**） |
| 6 | test4 | user | test4@qq.com | 未验证 → 可重发验证邮件 |
| 4 | traetest_10730 | user | NULL | 未验证 + 无邮箱 → 需先绑定 |
| 5 | traetest_20483 | user | test20483@example.com | 邮箱为保留域名，**收不到信**，仅验证拦截逻辑 |

- [x] 7.3 新用户注册：邮箱必填校验生效；手机号留空可注册；昵称自动生成
  - ✅ 2026-09-11 服务器实测通过（用户总数 6 → 7，新号 `test5`）
- [x] 7.4 注册后收到验证邮件，点击链接后 `email_verified` 置 1
  - ✅ 2026-09-11 服务器实测通过
  - 证据：`--users` 显示 ID 7 `test5` / `lt3232762850@163.com` / ✅ 已验证 2026-09-11 21:05
  - **额外收益**：收件方是 163 邮箱，说明腾讯系之外的邮箱也能正常送达
- [x] 7.5 忘记密码全流程：登录框「忘记密码？」→ 邮箱 + 验证码 → 收信 → 重置 → 新密码登录
  - ✅ 2026-09-11 服务器实测通过

### 时区问题：一次判断失误与订正（2026-09-11）

**现象**：`--users` 输出 `email_verified_at = 21:05`，而同一命令里 PHP 的 `date()` 是 `13:16`，
相差 8 小时且"验证时间晚于执行时间"。

**我最初的结论（错误）**：判定为「服务器 php.ini 未设时区 → PHP 回退 UTC」，
并推断「1 小时有效的令牌实际寿命变成约 9 小时」，还波及邀请码、在线判定、回收站清理。

**订正**：该结论**高估了影响面**。关键区分是——

- 跑脚本的是 **CLI 的 PHP（8.3.6）**，其 ini 里 `date.timezone` 为 UTC
- 站点 Web 请求走 **php-fpm 的 PHP 8.2**（`php-cgi-82.sock`），其 ini 为 `PRC`（+08:00）

**两者不是同一个 PHP**。因此 Web 运行时一直是 +8，与 MySQL 的 CST 一致，
**令牌逻辑本来就没有失效**；那个 8 小时差是「CLI 的 PHP」对「MySQL」，
只影响命令行脚本的显示，不影响站点行为。

**修正后的处置（均已落地，仍建议保留）**
1. `config.php` 顶部 `date_default_timezone_set('Asia/Shanghai')`
   —— 让 CLI 与 Web 行为一致，脚本输出不再产生误导
2. `email_token_lib.php` 的过期判断改为 SQL 侧 `(expires_at <= NOW())`
   —— 使令牌校验**不依赖 PHP 与 MySQL 时区是否一致**，属纯健壮性提升
3. `diag_timezone.php` 增强：打印 `PHP_SAPI` / PHP 版本 / 已加载 php.ini 路径 /
   额外扫描的 ini / **加载 config.php 前后的时区对比**
   —— 用它能直接看出 CLI 与站点是否同一个 PHP，避免同类误判

**教训**：诊断脚本运行在 CLI 下时，其结论不能直接套用到 Web 运行时；
排查环境问题要先确认"被观测的进程是否就是出问题的进程"。

- [x] 7.6 旧令牌重放被拒绝
  - ✅ 接口层已验证：**C2 / D2**（成功消费后原链接再点 → `not_found`）+ **A5**（`used` 行被拒）
  - 手工测同样结论，无需邮件与浏览器
- [x] 7.7 过期令牌被拒绝
  - ✅ 接口层已验证：**A3**（`expires_at` 回填到过去 → `expired`）
  - ✅ **A4** 额外锁住判定顺序：过期行配错误 token 仍返回 `expired`，
    证明 `email_token_check()` 严格按 used → expired → 比对 hash 执行
  - 注：**手工测此条有坑**——`email_token_issue()` 每次签发会 DELETE 同用途旧令牌，
    所以"重发过之后点旧邮件"得到的是 `not_found` 而非 `expired`；
    只有"期间未重发"的旧链接才会命中 `expired`。脚本用回填 `expires_at` 规避了这一点。
- [x] 7.8 防枚举：不存在邮箱与存在邮箱的响应文案完全一致
  - ✅ **2026-11-15 实测通过（test.luoteng.top）**
  - 场景 A（已注册邮箱 `test4@qq.com`）→ HTTP 200 `{"ok":true,"msg":"如果该邮箱已注册，我们已发送重置邮件"}`
  - 场景 B（不存在邮箱 `no-such-user-1115@example.com`）→ HTTP 200，**逐字相同**的同一句 `msg`
  - 触发路径：真实调用 `api/forgot_password.php`（服务器预置 session 注入图形验证码 + CSRF），
    `curl -sk --resolve test.luoteng.top:443:127.0.0.1`
- [x] 7.9 重复邮箱注册被拒绝（用 `test4@qq.com` 注册，应提示「该邮箱已被注册」）
  - ✅ **2026-11-15 实测通过**：`api/register.php` 返回 **HTTP 409**
    `{"ok":false,"msg":"该邮箱已被注册，请直接登录或找回密码"}`
- [x] 7.10 改邮箱后 `email_verified` 重置为 0，且**旧验证链接失效**
  - ✅ 接口层已验证：**B1**（令牌邮箱 ≠ 账号当前邮箱 → `email_changed`）
  - ✅ 代码复核：`update_profile.php` 改邮箱即置 `email_verified=0`、`email_verified_at=NULL`，
    并 `email_token_invalidate()` 删除旧 verify 令牌后重发新验证信
  - **预期偏差（已确认，非缺陷）**：因旧 verify 令牌被**删除**，点旧验证链接得到的是
    `not_found` → 通用文案「链接无效或已失效，请重新获取」，
    **不会**出现专门的「账号邮箱已变更…」文案。
    该 `email_changed` 文案只在令牌行仍存在时触发（如 `reset` 用途，换邮箱不删 reset 令牌）。
- [x] 7.11 **存量空邮箱用户**（ID 4 `traetest_10730`）：登录 → 绑定页 → 绑定 → 验证 → 回跳
  - ✅ **2026-11-15 浏览器实测通过（375px 移动视口）**
  - 登录（`email = NULL`）→ 直接访问 `/assets/submit` → 守卫改写到
    `/bind-email?redirect=/assets/submit`（**200 引导页，非 403 / 非白屏**）
  - 页面形态 `bind`：输入 `probe4-1115@example.com` → 「绑定并发送验证邮件」→
    返回「资料更新成功，验证邮件已发送至新邮箱」；DB 侧 `users.email` 已落库、
    `email_verified=0`，`email_tokens` 新增 1 条 `purpose=verify`
  - 打开验证链接 → 「邮箱验证成功 / 当前账号邮箱：probe4-1115@example.com」，
    `email_verified=1`、`email_verified_at=2026-11-15 11:29:08`
  - 再访问 `/assets/submit` → 直接进入「投稿素材」页（表单正常渲染），**不再被拦截**
  - 收尾：账号已恢复到原始状态（`email=NULL` / `email_verified=0` / 原密码 hash），令牌清空
- [x] 7.12 **观察者**（ID 1 `test1` / `3232@qq.com`）：被引导到绑定页（非 403），验证后回跳后台
  - ✅ **2026-11-15 浏览器实测通过**
  - `/admin` → `/admin/login?redirect=/admin/dashboard` → 用观察者登录 →
    落到 `/bind-email?redirect=/admin/dashboard`（**观察者未被 403 锁死**）
  - 因该账号已有邮箱，页面自动进入 `resend` 形态：「你的邮箱 3232@qq.com 尚未完成验证」+
    「重新发送验证邮件 / 更换邮箱」；点重发返回「验证邮件已发送，请稍后查收（含垃圾箱）」
  - 打开验证链接 → 验证成功 → 直接访问 `/admin/dashboard` 正常进入「数据概览」，
    证明验证后回跳后台的通路成立
  - 收尾：账号恢复到原始状态（`email_verified=0` / 原密码 hash），令牌清空
- [x] 7.13 手机端（375px / 414px）实测 4 个新页面，无横向溢出、按钮可点
  - ✅ **2026-11-15 实测通过（CDP 移动视口 375x812 / 414x896，DPR=3，touch）**
  - 判定口径：`document.documentElement.scrollWidth === window.innerWidth`（差值 0 即无横向溢出）；
    输入框与主按钮 `getBoundingClientRect().height ≥ 44px`
  - 结果（两档视口均通过）

    | 页面 | 375px | 414px | 输入框高 | 主按钮高 |
    |---|---|---|---|---|
    | `/forgot-password` | over=0 | over=0 | 46px | 46px |
    | `/reset-password`（含有效令牌表单态） | over=0 | over=0 | 46px | 46px |
    | `/verify-email` | over=0 | over=0 | — | 46–47px |
    | `/bind-email`（bind 形态） | over=0 | over=0 | 46px | 46px（「稍后再说」44px） |

> 浏览器务必**硬刷新（Ctrl+F5）**，否则可能命中旧版 `dist` 缓存。

> **控制台的 `content_main.js ... isTriggerKey` 报错与本站无关**
> 那是浏览器扩展注入的 content script（`fR.isTriggerKey` 对其快捷键配置调 `toLowerCase()`），
> 本项目不存在该文件。`App.vue` 的键盘监听已对合成/异常事件做防御（`typeof e.key !== 'string'` 直接 return），
> 因此不受影响。用无痕窗口可复现性排除。

### 可选清理（不影响功能）

**1) 移走首次迁移落在站点内的备份** ✅ 已完成（2026-09-11 运维核验）

首次 `--backup` 写到了站点目录内，现已清理，核验结果：

- `storage/`、`storage/backups/` 目录已不存在；web 根下无任何 `*.sql` 备份
- `/www/backup/db/` 仅含 8 个每日 `*.sql.gz`（9/4–9/11），无 `.sql` 残留
- `scripts/backup_db.php` 与 `scripts/m2_migrate.php` 的备份目录均指向 `/www/backup/db`
- `storage/` 未被 git 跟踪且在 `.gitignore` 内，`git pull` 不会重建

**2) 删除冗余索引**（暂不执行，见下方"无需执行的动作"）

实测 `users` 上有三组冗余索引，均为「唯一索引 + 普通索引」并存：

| 保留 | 冗余（可删） |
|---|---|
| `uk_email` | `idx_email` |
| `uk_username` | `idx_username` |
| `uk_nickname` | `idx_nickname` |

生产迁移验证通过后如需清理：

```sql
ALTER TABLE users DROP INDEX idx_email, DROP INDEX idx_username, DROP INDEX idx_nickname;
```

执行前先 `SHOW INDEX FROM users;` 确认三个 `uk_*` 唯一索引确实存在——
唯一性约束必须由唯一索引承担，普通索引删掉不影响。

### 环境层面（已澄清，无需动作）

曾怀疑 `php.ini` 的 `date.timezone` 缺失导致 PHP 回退 UTC。**已澄清**：
CLI 的 PHP（8.3.6）ini 为 UTC，而站点 php-fpm 的 PHP 8.2 ini 为 `PRC`（+08:00），
两者是不同的 PHP 安装；站点运行时与 MySQL 的 CST 一致，**不存在 8 小时偏移**。

因此**不建议**再去改 php.ini：
- 站点的 `PRC` 与 `Asia/Shanghai` 完全等价（同为 +08:00、无夏令时），改了无功能差别
- `config.php` 已显式统一时区，行为确定
- `diag_timezone.php` 已能打印 SAPI / php.ini 路径 / 加载前后对比，
  以后若再有分歧可直接定位，不需要靠推测

### 无需执行的动作（已决策）

| 事项 | 结论 | 理由 |
|---|---|---|
| `DROP INDEX idx_email` / 清 `idx_username`、`idx_nickname` | **暂不执行** | 收益仅是给 7 行表省一点写放大；代价是 DDL 不可逆且与本次上线无关。待生产迁移验证通过后，作为独立维护动作单独做 |
| 修改 php.ini 的 `date.timezone` | **不执行** | 见上方"环境层面" |
| `scripts/m2_selftest.php` 自动化补测 | **已交付**（脚本已入库，dry-run 默认） | 见下方用法；不含邮件投递与浏览器环节 |

### 手动补测（`scripts/m2_selftest.php`）✅ 已执行通过 10/10（2026-09-11 21:35）

令牌是双段式设计（明文仅存在于邮件），数据库里拿不到可用链接，
人工测「过期」还要等满 1 小时。本脚本直接签发已知令牌再打真实接口断言。

**⚠️ 必须指定站点同版本的 PHP（否则断言全部假红）**

本机存在**两个 PHP 安装**，能力不同：

| PHP | 路径 | curl | 时区 | 用途 |
|---|---|---|---|---|
| 8.3.6 CLI | `/usr/bin/php`（默认） | ❌ 无 | UTC | 系统默认，**不能用来跑本脚本** |
| 8.2.31 CLI | `/www/server/php/82/bin/php` | ✅ 有 | PRC | 与站点 php-fpm 同版本，**用这个** |

用默认 `php` 执行时，`curl_init()` 不存在 → 10 条断言全判红，属环境问题而非代码问题。
脚本已内置防护：启动打印 `SAPI / PHP 版本 / php.ini 路径 / 时区 / HTTP 传输方式`，
并在 `--run` 时先做 HTTP 能力自检（curl 缺失自动回退 stream，两者都不可用则**直接中止**）。

```bash
cd /www/wwwroot/luoteng.top.test

# ① 预览（不发请求、不建账号，任意 PHP 可跑）
/www/server/php/82/bin/php scripts/m2_selftest.php

# ② 执行
/www/server/php/82/bin/php scripts/m2_selftest.php --run
```

**执行结果（PHP 8.2.31 / `https://test.luoteng.top`）**

| 断言 | 结果 |
|---|---|
| A1 `not_found` 伪造 selector | ✅ HTTP 400 / code=not_found |
| A2 `mismatch` 真实 selector + 错误 token | ✅ code=mismatch |
| A3 `expired` expires_at 回填到过去 | ✅ code=expired |
| A4 **expired 优先级**（过期行 + 错误 token） | ✅ code=expired（证明先判过期再比哈希） |
| A5 `used` used_at 已置位 | ✅ code=used |
| B1 `email_changed` 令牌邮箱 ≠ 当前邮箱 | ✅ code=email_changed |
| C1 verify 正常闭环 | ✅ HTTP 200 / ok=true / email_verified=1 |
| C2 verify 重放 | ✅ code=not_found |
| D1 reset 正常闭环 | ✅ HTTP 200 / ok=true / 新密码校验通过 / 旧密码失效 / legacy_6digit=0 |
| D2 reset 重放 | ✅ code=not_found |

**通过 10 / 10，失败 0。**

**跑后核验（无残留）**

| 检查 | 结果 |
|---|---|
| 残留 `__m2_selftest%` 账号 | 0 |
| `users` 表 | 仍为原 7 行（id1–7），数据未变 |
| `email_tokens` | 仍为 id3(test4/22:09)、id4(test1/22:11)，未受影响 |
| 孤儿令牌（无对应用户） | 0 |
| `users` AUTO_INCREMENT | 前进到 9（临时号 id=8 已删），仅序号空洞，无影响 |

**安全设计**：仅 CLI；默认 dry-run；自动建独立临时账号（`__m2_selftest_*`）并在
`register_shutdown_function` 中**无论成败一律清理**（清理步骤各自独立，
`notifications` 表缺失也不会中断删号）；命中生产站域名时直接拒绝执行（已实测拦截）。

> 它**不覆盖**邮件投递（已由 `test_mail.php` + test5→163 真机收信验证）
> 和浏览器路由跳转（7.12 仍需人工）。

### 上线顺序：先发代码，后迁移 DB（已验证安全）

**为什么是这个顺序**：生产当前是旧代码，`register.php` 直接把 `$email` 写入库，
只填手机号时写的是空字符串 `''`。若**先迁移**加上 `uk_email` 唯一索引，
则第二个「仅手机注册」的用户会因 `''` 重复而**注册失败**。
先发代码则没有这个问题（新代码邮箱必填，不再产生 `''`）。

**为什么反过来也安全**：新代码在「迁移未执行」时具备完整灰度放行——
1. `require_verified_email()` → 列不存在直接放行，全部写操作正常
2. `email_verify_flags_for_client()` → 列不存在时统一返回 `email_verified=1` +
   `email_verify_exempt=1`，前端守卫**不会**把用户导向 `/bind-email`
3. `login.php` 的懒验证、`send_verify_email.php` / `verify_email.php` /
   `reset_password.php` 均以 `email_auth_ready()`（列 + 令牌表都在）为前提，
   未就绪时跳过或返回 503，不会 500
4. `register.php` / `update_profile.php` 的发信调用都在 try/catch 内

**迁移后无需重新部署代码**，字段自动恢复真实状态。

**部署后的短暂状态（代码已发、DB 未迁移）**

| 行为 | 表现 |
|---|---|
| 登录 / 浏览 / 投稿 / 评论 / 点赞 | ✅ 完全正常（灰度放行） |
| 个人中心邮箱徽标 | 显示「已验证」（临时，迁移后恢复真实值） |
| 新用户注册 | 成功，但**收不到验证邮件**（`email_tokens` 表未建，失败已记日志） |
| 忘记密码 | 返回统一成功文案，但实际不发信（同上） |

因此**迁移应尽快执行**，但不再有"必须卡在几分钟内"的压力。

### 上线动作

> **⚠️ 环境注意（已实测澄清，勿凭猜测）**
>
> **1. PHP 一律显式指定 82 版本**
> `/usr/bin/php` 是 8.3 CLI（**无 curl**、tz=UTC），`/www/server/php/82/bin/php` 是 8.2（含 curl、tz=PRC），
> 站点 php-fpm 用后者。用错会产生"结论与站点行为不符"的假象。
>
> **2. `disable_functions` 要看 CLI 的 ini，不是 FPM 的**
> 曾误判「宝塔生产默认禁用 exec/shell_exec」——那个 `disable_functions = passthru,exec,...`
> 位于 `/www/server/php/82/etc/php.ini:323`，是 **FPM（Web）** 用的 ini。
> 实测 `/www/server/php/82/etc/php-cli.ini` 的 `disable_functions` 为空、
> `function_exists('exec') === true`、`/www/server/mysql/bin/mysqldump` 可执行，
> 且本脚本有 CLI-only 守卫（非 CLI 直接 403）根本走不到 FPM 那条路。
> **结论：`--backup` 走 mysqldump 分支，纯 PHP 导出是兜底而非常规路径。**
>
> **备份覆盖范围（两条路径都不含 routines / events）**
> | 路径 | 含 | 不含 |
> |---|---|---|
> | mysqldump（常规） | 表结构 + 数据 + 视图 + 触发器（默认） | routines / events（需 `--routines --events`） |
> | 纯 PHP 导出（兜底） | 表结构 + 数据 + 视图 | routines / events |
> 本库实测：无视图、无触发器、无 routines、无 events，故两条路径产物等价。
> 兜底路径在 V1 中曾**静默丢弃视图**，已修复为显式导出视图（并剥离 DEFINER 以便跨库回放）。

**第 0 步：一键前置自检（只读，强烈建议先跑）**

```bash
cd /www/wwwroot/luoteng.top
/www/server/php/82/bin/php scripts/preflight_prod.php
```

会一次性核对：运行时环境（PHP/curl/fsockopen/openssl/shell_exec/exec）、
代码版本与关键文件齐备性、数据库连接与库名、**迁移状态**、
**重复邮箱**（迁移硬阻塞）、角色分布、**`MAIL_SITE_URL` 是否误指向测试站**、
备份目录可写性与备份方案，最后给出「下一步该做什么」。

退出码 0 = 无阻塞，可继续；非 0 = 有阻塞项，先解决再重跑。

- [x] 7.14 生产库执行迁移（**已完成** 2026-09-13 18:44）
  ```bash
  cd /www/wwwroot/luoteng.top
  PHP=/www/server/php/82/bin/php

  $PHP scripts/m2_precheck.php            # 复核（也可用 preflight_prod.php 一次看全）
  $PHP scripts/m2_migrate.php             # 预览，零改动
  $PHP scripts/m2_migrate.php --yes --backup   # 执行（自动备份）
  $PHP scripts/m2_migrate.php --check     # 核验
  $PHP scripts/m2_migrate.php --users     # 逐账号查看验证状态
  ```
  生产库若有重复邮箱，先按 M2 处理步骤清掉再迁移（`preflight_prod.php` 会直接报出分组）。

  **可选：先验证兜底备份真的可用**
  ```bash
  $PHP scripts/m2_migrate.php --backup-test
  ```
  常规路径走 mysqldump，纯 PHP 导出只在异常时才触发——属于"平时不执行"的兜底代码，
  不主动验证就等于没验证过。该开关会：导出一份测试备份 → 检查文件存在/大小/完成标记/
  无残留 `.part` → **逐表与库中 `COUNT(*)` 比对** → 通过则自动删除测试文件。
  全程不改动任何库数据。
- [x] 7.15 部署 `api/mail_config.local.php`（**无需操作**：生产站已存在，`MAIL_SITE_URL=https://luoteng.top` 正确）
- [ ] 7.16 确认 DNS 的 SPF / DKIM / MX 记录生效，降低进垃圾箱概率
  - **2026-11-15 DNS 实查结果（`mail.luoteng.top`）**

    | 记录 | 现状 | 实测值 / 说明 |
    |---|---|---|
    | SPF | ✅ 已生效 | `mail.luoteng.top TXT "v=spf1 include:spf1.dm.aliyun.com -all"` |
    | MX | ✅ 已生效 | `mail.luoteng.top MX 1 mx01.dm.aliyun.com` |
    | DMARC | ❌ **缺失** | `_dmarc.luoteng.top` 无任何 TXT（NXDOMAIN） |
    | DKIM | ❌ **缺失** | `aliyun-cn-hangzhou / default / s1 / s2 / dkim / aliyun ._domainkey.mail.luoteng.top` 均 NXDOMAIN |

  - 待办（需在**阿里云 DNS 控制台**操作，本机无 API 凭据）：
    1. DMARC：新增 TXT，主机记录 `_dmarc`（作用于 `luoteng.top`），
       值建议 `v=DMARC1; p=none; rua=mailto:3232762850@qq.com`
       （先用 `p=none` 收报告，观察 1–2 周再考虑 `quarantine`）
    2. DKIM：阿里云邮件推送控制台 → 发信域名 `mail.luoteng.top` → 配置 → **DKIM**，
       按控制台给出的主机记录/记录值原样添加（通常为 CNAME），
       完成后回控制台点「验证」，状态变为「已验证」即生效
  - 影响评估：SPF/MX 已就绪，事务性邮件量极小；DKIM 未开只会略增进垃圾箱概率，
    不影响发信链路（已验证 7.17 真发到达）

- [x] 7.17 发真实测试信确认链路（**已发** 2026-09-13 18:44 → `250 Data Ok: queued as freedom`）
  ```bash
  /www/server/php/82/bin/php scripts/test_mail.php <你的邮箱>
  ```
- [x] 7.18 提交推送两个仓库（**已完成**：均为 `17883c2`，快进推送不改写历史）
- [x] 7.19 观察 48 小时发信日志，确认无异常退信
  - ✅ **2026-11-15 核查通过（应用层 `mail_logs` + 站点 error log）**
  - 生产库 `luoteng.mail_logs`：近 48 小时 **0 条**发信；历史累计 14 条，状态全为 `sent`，
    `error` 全空、`smtp_response` 全为 `250 Data Ok: queued as freedom`
  - 测试库 `luoteng_test.mail_logs`：近 48 小时 3 条（2 条本次验收 + 1 条 7.8 打点），
    状态全 `sent`，`clicked_at` / `last_click_result=ok`
  - `/www/wwwlogs/luoteng.top.error.log` 与 `test.luoteng.top.error.log`：
    无任何 `MAIL` / `SMTP` / `PHPMailer` 级错误
  - 说明：DirectMail 的实际投递/退信明细（bounce）只在其控制台可见，
    本项目 `mail_logs` 只记录到 SMTP 受理（`250`）为止；当前量级下无异常迹象

### 生产上线执行记录（2026-09-13）

| 项 | 结果 |
|---|---|
| 生产站点 | `/www/wwwroot/luoteng.top`，库 `luoteng` |
| 代码版本 | `17883c2`（与测试站同一 commit） |
| 前置自检 | ✅ 零阻塞（PHP 8.2.31 / curl / fsockopen / openssl / exec 均可用；时区 Asia/Shanghai） |
| 重复邮箱 | ✅ 无（迁移第 5 步唯一索引顺利建立） |
| 兜底备份实测 | ✅ `--backup-test` 通过：27 表 / 1058 行逐表一致、无残留 `.part`、有完成标记 |
| 迁移备份 | `/www/backup/db/db_luoteng_20260913_184401.sql`（231 KB，mysqldump） |
| 迁移结果 | ✅ 7 步全绿；核验 6 项全绿 |
| 数据变化 | 用户 20 人；空字符串邮箱 12 行 → NULL；豁免管理员 2 人；未验证 18 人 |
| 表结构一致性 | ✅ 与测试库逐字段完全一致（`email_verified` / `email_verified_at` / `email` / `uk_selector` / 10 列） |
| 接口冒烟 | ✅ `check_session` 200、`verify_email` 400 `not_found`、`reset_password` 400 `not_found`、`send_verify_email` 401、`forgot_password` 403（缺 CSRF，符合预期） |
| 防枚举验证 | ✅ 存在与不存在的邮箱在验证码层返回**完全相同**文案 |
| 页面可达性 | ✅ `/`、`/forgot-password`、`/reset-password`、`/verify-email`、`/bind-email` 全部 200 |
| 错误日志 | ✅ 无 email/token 相关 PHP 错误（仅有无关的爬虫 404） |

**说明**：`m2_selftest.php` 有意内置生产保护（无绕过开关），未在生产执行。
其价值已在测试环境验证 10/10，且生产为同一 commit + 表结构逐字段一致，
另以 `verify_email` 返回 `not_found`（而非 503）证明生产端就绪判断成立。

### 上线后修复：CSRF 令牌失效导致「忘记密码没反应」（2026-09-13）

**现象**：忘记密码页填入正确验证码后点击发送毫无反应，验证码自动刷新；
控制台报 `api/forgot_password.php 403`。现象极易被误判为「验证码坏了」。

**根因**：与验证码无关 —— 是 CSRF 令牌失效后前端无法自愈。

后端有三条路径会清空会话，会话中的 `csrf_token` 随之消失：

| 路径 | 位置 |
|---|---|
| 主动退出登录 | `api/logout.php` |
| 登录后空闲超 30 分钟 | `config.php` 会话超时块 |
| 会话中的 user_id 已失效 | `api/check_session.php`、`api/get_profile.php` |

而 `verify_csrf()` 只返回笼统的 403（无机器可读标记），前端也不重试 ——
客户端于是永久持有一个已作废的令牌，**怎么点都失败，直到整页刷新**。

另有两处放大问题的顺序错误：`check_session.php` 与 `get_profile.php`
先取 `$csrf` 再 `session_destroy()`，等于把「已销毁会话的令牌」下发给客户端，
后续写操作必然 403。

**修复**

后端：
- `verify_csrf()` 失败返回 `code: 'csrf'`；比较改用 `hash_equals`
- 新增 `session_fresh_start()`：清空会话 + 更换会话 ID + 返回**新会话的**令牌
- `check_session.php` / `get_profile.php` 改为在清空**之后**取令牌
- `logout.php` 退出时下发新令牌

前端：
- `useApi.js` 新增 CSRF 自愈：遇 403 + `code=csrf` 自动重取令牌并重试一次（并发去重）
- `stores/auth.ts` 新增 `syncCsrfToken()`；`logout()` 同步新令牌，缺失时回退 `checkSession`

**验证（生产环境实测）**

| 步骤 | 结果 |
|---|---|
| 取初始令牌 → 退出登录 | 退出响应携带新令牌 ✅ |
| 用**旧**令牌提交 | `403` + `{"code":"csrf"}` ✅（修复前无 `code`，前端无法识别） |
| 用**新**令牌提交 | 越过 CSRF，进入验证码校验 ✅ |
| 前端产物 | 已含自愈分支 `status===403 && code==="csrf" && !retried` ✅ |
| 回归 | 令牌自测 10/10 ✅ |
| 两站版本 | 均为 `2512127` ✅ |

**用户处置**：硬刷新（Ctrl+F5）即恢复；修复后无需再手动刷新。

### 新增：邮件去向管理（邮件追踪后台，2026-09-13）

> 状态：**测试站与生产站均已上线**（`0ba0f20`）。
> 测试站 `mail_logs` 迁移于 19:32、生产站于 19:37 执行；两站自测均通过。

**起因**：重置密码邮件「收件端没收到」，但服务端无从判断邮件到底发出去没有、有没有被点开。

**数据表 `mail_logs`**（15 列 / 7 索引，`scripts/mail_logs_migrate.php` 幂等迁移）

| 字段 | 含义 |
|---|---|
| `purpose` | 邮件种类：`verify` 邮箱验证 / `reset` 重置密码 / `test` 连通性测试 / `notify` 系统通知 / `other` |
| `status` | 发送状态：`pending` 待发送 / `sent` 已发出 / `failed` 发送失败 |
| `error` | 失败原因（仅失败时写入，不回显给用户） |
| `smtp_response` | SMTP 应答摘要，含 **`250 Data Ok: queued as ... ###envid=...`** |
| `selector` | 关联 `email_tokens.selector`，形成「发出 → 点击」闭环 |
| `clicked_at` / `click_count` / `last_click_result` | 首次点击时间 / 链接访问次数 / 最近一次点击结果 |
| `ip` | 触发发送的客户端 IP |

**埋点位置**

| 环节 | 位置 |
|---|---|
| 发送（pending → sent/failed） | `api/email_flow_lib.php` 的 `email_send_verification()` / `email_send_reset()` |
| 点击（含失败结果） | `api/verify_email.php`、`api/reset_password.php`、`api/email_token_peek.php` |

**新增接口**

- `api/admin/mail_logs.php`：GET 列表（种类/状态/点击/关键词/日期筛选 + 分页 + `stats=1` 统计 + `list_purposes=1` 分布）、`export=1` CSV（升级为 admin）、POST `resend`（重发）/ `purge`（清理，仅超管）
- `api/email_token_peek.php`：公开探针，**只校验不消费**令牌，用于重置页提前提示「链接已过期/已使用」，同时记录点击

**后台页面**

- 新增「邮件去向管理」（`/admin/mail-logs`，位于「系统设置」分组，权限键 `mail`）：统计卡片 + 五维筛选 + 列表 + 移动端卡片 + CSV 导出 + 重发
- 用户管理新增「邮箱验证」列与筛选（已验证 / 未验证 / 未绑定），豁免角色显示「已豁免」

**修掉的两个真实缺陷**

1. **`smtp_response` 一直是「221 Bye」**：`getLastReply()` 返回的是**最后一次**应答，而发信成功后 PHPMailer 会发 `QUIT`，服务端回 `221 Bye` —— 真正有价值的 `250 Data Ok: queued as ...` 被覆盖掉了。改为开启 `SMTP_DEBUG` 并用 `Debugoutput` 回调**只截留服务端 250 应答**（CLIENT 行一律丢弃，从源头避免凭据进入邮件日志）。
2. **点击率可超过 100%**：`clicked / sent` 在「发送中途进程被杀留下 pending 行且该行被点击」时会溢出，自测中真实复现为 200%，已夹取到 `[0, 100]`。

顺带修复：`moderation_notify()` 使用了未定义变量 `$kind`（导致 `notifications.kind` 为 NULL 触发 `1048` 报错，生产日志中可见），已补齐参数与白名单，并给投稿类通知显式传 `'submission'`。

**验证**：`scripts/mail_logs_selftest.php` 自测 **49/49 通过**（A 表结构 / B 发送埋点 / C 失败埋点 / D 点击累加与首次时间 / E 白名单兜底 / F 公开探针 / G 后台鉴权与统计 / H 用户管理字段与筛选 / I 真实发信）。临时数据零残留。
真实发信实测：`status=sent`、`smtp_response=250 Data Ok: queued as freedom ###envid=600000356681183592`。

**⚠️ 能追踪到什么、追踪不到什么**

- ✅ 能：邮件是否成功交给 DirectMail（`sent` + `envid`）、用户是否点开过链接、点了多少次、链接为何失效（过期/已用/不存在）
- ❌ 不能：是否真正投进收件箱。这需要接阿里云 DirectMail 的**投递回执 / Webhook**，当前未接入。因此「状态=已发出但从未点击」的邮件，需要拿 `envid` 去 DirectMail 控制台查投递明细，或让收件人查垃圾箱。
- 说明：`click_count` 统计的是**链接被访问的次数**。重置密码流程中「打开页面（探针）」与「提交新密码」各记一次，故成功重置会显示 2 次。

---

## 8. 文件变更总览

### 新增（后端）
| 文件 | 阶段 | 状态 |
|---|---|---|
| `api/mailer.php` | M1 | ✅ 已完成 |
| `api/mail_config.local.php.example` | M1 | ✅ 已完成 |
| `api/mail_config.local.php` | M1 | ✅ 已完成（已 gitignore） |
| `lib/PHPMailer/`（4 个文件，v6.9.3） | M1 | ✅ 已完成 |
| `scripts/test_mail.php` | M1 | ✅ 已完成 |
| `api/send_verify_email.php` | M3 | ✅ 已完成 |
| `api/verify_email.php` | M3 | ✅ 已完成 |
| `api/email_token_lib.php` | M3 | ✅ 已完成（令牌签发/校验/清理） |
| `api/email_flow_lib.php` | M3 | ✅ 已完成（验证信 / 重置信发送） |
| `api/forgot_password.php` | M4 | ✅ 已完成 |
| `api/reset_password.php` | M4 | ✅ 已完成 |
| `sql/m2_precheck.sql` | M2 | ✅ 已完成（PHP 版为首选路径） |
| `scripts/m2_precheck.php` | M2 | ✅ 已完成（服务器已执行） |
| `scripts/m2_fix_dup_email.php` | M2 | ✅ 已完成（服务器已执行，无重复邮箱） |
| `sql/add_email_auth.sql` | M2 | ✅ 已完成（phpMyAdmin 路径，备用） |
| `scripts/m2_migrate.php` | M2 | ✅ 已完成（推荐执行入口，服务器已执行迁移） |
| `scripts/purge_email_tokens.php` | M2 | ✅ 已完成（可挂每日计划任务） |
| `scripts/diag_timezone.php` | M7 | ✅ 已完成（PHP/MySQL 时区诊断；含 SAPI / ini 路径 / 前后对比，可区分 CLI 与 Web） |
| `scripts/m2_selftest.php` | M7 | ✅ 已完成（接口层令牌生命周期自测，10 项断言，dry-run 默认） |
| `scripts/preflight_prod.php` | M7 | ✅ 已完成（生产上线一键前置自检，只读；含迁移状态/重复邮箱/MAIL_SITE_URL 误配检测） |

### 改造（根目录）
| 文件 | 改动要点 | 状态 |
|---|---|---|
| `.gitignore` | 新增 `/api/mail_config.local.php` 忽略规则 | ✅ 已完成 |

### 改造（后端）
| 文件 | 改动要点 | 状态 |
|---|---|---|
| `api/register.php` | 邮箱必填+唯一、手机选填、移除昵称入参、注册后发验证信 | ✅ 已完成 |
| `api/update_profile.php` | 改邮箱强制重置验证态并重发、唯一性校验 | ✅ 已完成 |
| `api/login.php` | 响应带 `email_verified`、懒验证发信、不拦截登录 | ✅ 已完成 |
| `api/config.php` | 新增 `require_verified_email()` / `email_verify_state()` / 灰度开关 | ✅ 已完成 |
| `api/admin/users.php` | 验证状态字段 + 观察者脱敏 | ✅ 已完成 |
| `api/get_profile.php` | 返回 `email_verified` / `email_verify_exempt` | ✅ 已完成 |
| `api/check_session.php` | 返回 `email_verified` / `email_verify_exempt` | ✅ 已完成 |
| `api/submissions.php` | 非 GET 挂邮箱验证门禁 | ✅ 已完成 |
| `api/comments.php` | POST 挂邮箱验证门禁 | ✅ 已完成 |
| `api/toggle_like.php` | 挂邮箱验证门禁 | ✅ 已完成 |
| `api/user_interactions.php` | 非 GET 挂邮箱验证门禁 | ✅ 已完成 |
| `api/post_confession.php` | 挂邮箱验证门禁 | ✅ 已完成 |
| `api/post_mood.php` | 挂邮箱验证门禁 | ✅ 已完成 |
| `api/submission_upload.php` | 挂邮箱验证门禁 | ✅ 已完成 |

### 新增（前端）
| 文件 | 说明 | 状态 |
|---|---|---|
| `frontend/src/views/ForgotPasswordView.vue` | 忘记密码 | ✅ 已完成 |
| `frontend/src/views/ResetPasswordView.vue` | 重置密码 | ✅ 已完成 |
| `frontend/src/views/VerifyEmailView.vue` | 验证邮箱 | ✅ 已完成 |
| `frontend/src/views/BindEmailView.vue` | 绑定/补验邮箱（引导页） | ✅ 已完成 |

### 改造（前端）
| 文件 | 改动要点 | 状态 |
|---|---|---|
| `frontend/src/api/auth.js` | 新增 5 个方法（含 `bindEmail`） | ✅ 已完成 |
| `frontend/src/components/AuthModal.vue` | 忘记密码入口、注册删昵称、邮箱必填、手机选填、登录后引导 | ✅ 已完成 |
| `frontend/src/router/index.js` | 4 条新路由 + 邮箱验证守卫（写操作/后台） | ✅ 已完成 |
| `frontend/src/stores/auth.ts` | `hasEmail` / `emailVerified` / `needsEmailVerify` | ✅ 已完成 |
| `frontend/src/views/ProfileView.vue` | 验证徽标 + 重发按钮 + 改邮箱后刷新 | ✅ 已完成 |
| `frontend/src/views/admin/AdminLoginView.vue` | 观察者登录后引导到绑定页 | ✅ 已完成 |

---

## 9. 风险登记

| 风险 | 影响 | 处置 |
|---|---|---|
| `uk_email` 索引状态不明 | 迁移可能直接失败 | M2 步骤 2.1 必须先核验 |
| 空字符串邮箱未转 NULL | 唯一索引冲突，注册失败 | M2 步骤 2.4 顺序不可颠倒 |
| 阿里云日限额 200 封 | 群发会打爆额度 | 采用懒验证（D4）规避 |
| 域名未备案/未验证 | 无法发信 | M1 步骤 1.9 提前确认 |
| SMTP 出站端口被封 | 发信静默失败 | M1 步骤 1.7 放行 465；发信失败不阻断业务 |
| 观察者被拦在后台外 | 无法自助恢复 | 引导式拦截 + `redirect` 回跳（D2） |
| 存量用户无邮箱 | 无法接收验证邮件 | 登录后引导绑定（D3） |
| 邮件进垃圾箱 | 用户收不到 | 配齐 SPF/DKIM/MX；真机实测 |
| **PHP 与 MySQL 时区错位** | 一度误判为影响令牌寿命 | ⚠️ **订正**：实为 CLI 的 PHP(8.3.6, UTC) 与站点 php-fpm 的 PHP(8.2, PRC) 是**两个 PHP**；Web 运行时一直是 +8，令牌逻辑未失效。已做两项健壮性改进（config 统一时区 + 过期改 SQL 侧判定），并增强 `diag_timezone.php` 以区分 CLI/Web |
| **备份落在 web 根内且未 gitignore** | 备份含全站用户数据，有泄漏/误提交风险 | ✅ 2026-09-11 已修复：备份默认改到 `/www/backup/db`（web 根外）；`.gitignore` 加 `/storage/`。服务器侧遗留备份已由运维清理并核验 |
| **同一台机存在两个 PHP 安装** | 脚本/命令的结论可能整体失准 | ⚠️ 实测：`/usr/bin/php` 为 8.3 CLI（**无 curl**、tz=UTC），`/www/server/php/82/bin/php` 为 8.2（含 curl、tz=PRC），站点 php-fpm 用后者。**凡涉及站点行为的脚本，一律显式指定 82 版本**；`m2_selftest.php` 已内置传输能力自检，不可用则直接中止而非给假红 |
| **`disable_functions` 误读（曾判错）** | 一度误以为 `--backup` 永远走不到 mysqldump，回退成了死代码 | ✅ 已澄清：`disable_functions` 在 **FPM ini**（`/www/server/php/82/etc/php.ini:323`），CLI ini 为空、`exec` 可用、mysqldump 可执行 → **常规走 mysqldump**。纯 PHP 导出是兜底路径。`preflight_prod.php` 现在明确区分「CLI ini」并如实报告实际方案 |
| **纯 PHP 回退的四个缺陷（V1）** | 备份可能不完整 / 不一致 / 半成品被误用 | ✅ 已修：① 加 `REPEATABLE READ + WITH CONSISTENT SNAPSHOT`（等价 `--single-transaction`）；② 切 unbuffered query 逐行流式读取，不再整表进内存；③ 统计跳过对象，>0 即整体判失败；④ 先写 `.part` 成功后 rename，fatal 不会留半成品。另：补齐视图导出（原为静默丢弃） |
| **生产 `MAIL_SITE_URL` 误填测试域名** | 生产发出的邮件链接跳转到测试站，用户无法完成验证 | ✅ `preflight_prod.php` 主动检测并**列为阻塞项**（含修复用 sed 命令）；同机拷贝配置的流程也在清单中强调了这一步 |
| **迁移未执行时误伤全部写操作** | 正常用户无法投稿/评论 | `require_verified_email()` 在 `email_verified` 列不存在时直接放行（灰度开关），迁移后自动生效 |
| **存量用户（含观察者）批量变为「未验证」** | 首次登录即被引导 | 属预期行为（D1/D2）；引导页提供「稍后再说」，不阻断浏览 |

---

## 10. 里程碑

| 里程碑 | 内容 | 验收 | 状态 |
|---|---|---|---|
| M1 | 发信层打通 | 真发一封测试信成功送达 | ✅ 2026-09-10 完整验收 |
| M2 | 数据库迁移 | 表结构与索引就绪，存量数据无冲突 | ✅ 2026-09-11 12:42 已执行（含备份） |
| M3 | 邮箱验证闭环 | 注册 → 收信 → 验证 → 状态置 1 | ✅ 已完成 |
| M4 | 忘记密码闭环 | 未登录可自助重置，旧/过期令牌被拒 | ✅ 已完成 |
| M5 | 前端页面与守卫 | 全流程手机端可完成 | ✅ 已完成（构建通过） |
| M6 | 安全加固 | 令牌四要素 + 限流 + 防枚举全达标 | ✅ 已完成（功能测试待执行） |
| M7 | 验证与上线 | 13 项功能测试通过 + 双仓库推送 | ✅ **生产已上线**（2026-09-13）：迁移 7 步全绿 + 备份 231KB；测试站令牌自测 10/10；生产接口冒烟 5/5 符合预期；双仓库均 `17883c2`。剩余 7.16 DNS 记录、7.19 48 小时发信观察 |

---

## 11. M1 遗留事项（部署时必须执行）

| # | 事项 | 位置 | 说明 |
|---|---|---|---|
| 1 | 放行**出站** 465 端口 | 服务器/宝塔 | 未放行会静默发信失败 |
| 2 | 创建生产版 `api/mail_config.local.php` | 生产服务器 | `MAIL_SITE_URL` 改为 `https://luoteng.top` |
| 3 | 生产版该文件需手动上传 | 生产服务器 | 已 gitignore，不会随部署同步 |
| 4 | 部署后跑一次连通性测试 | 服务器 | `php scripts/test_mail.php <邮箱>` |
| 5 | 测试环境同样需上传配置文件 | 测试服务器 | 本次仅在本地创建 |

> 生产与测试的配置文件差异仅在 `MAIL_SITE_URL` 一项，其余相同。
