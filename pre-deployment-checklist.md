# luoteng.top 重构部署前最终检查清单

> 适用版本：Vue 3 + Vite 前端 / PHP JSON API 后端 / Nginx 静态托管（C 方案）

---

## 一、代码与构建验证

- [ ] 拉取最新代码并切换到待发布分支
- [ ] 执行 `npm ci` 安装依赖（避免 lock 文件变更）
- [ ] 执行 `npm run lint`：0 error，warning 已确认可接受
- [ ] 执行 `npm run build`：成功生成 `frontend/dist/`
- [ ] 确认 `dist/` 包含 `index.html` 及所需静态资源
- [ ] 确认 `dist/assets/` 中的 JS/CSS 文件名包含 hash 且可被缓存
- [ ] 检查 `.env.production`（如有）：`VITE_API_BASE`、`VITE_WS_URL` 指向生产域名
- [ ] 确认未将测试环境配置、mock 数据、调试日志提交到生产构建

---

## 二、前端功能核对

- [ ] 首页 `/` 正常加载，无白屏、404
- [ ] 路由切换正常（`/works`、`/games`、`/changelog`、`/about` 等）
- [ ] 直接刷新非根路由（如 `/games/mahjong`）返回 `index.html`（SPA fallback）
- [ ] 管理后台 `/admin/login` 可登录，`/admin/*` 路由受鉴权保护
- [ ] 游戏中心 `/games` 各游戏入口可点击
- [ ] 麻将大厅 `/games/mahjong` 正常加载地区选择、战绩榜单
- [ ] 麻将房间 `/games/mahjong/room/:id` 可进入、WebSocket 连接成功
- [ ] 麻将对局 `/games/mahjong/game/:id` Canvas 渲染与点击出牌正常
- [ ] 签到、好友、邀请等弹窗交互无报错

---

## 三、后端 API 与 PHP 环境

- [ ] 服务器 PHP 版本与本地开发一致
- [ ] 已启用 `pdo_mysql`、`mysqli`、`json`、`mbstring`、`curl`、`openssl`
- [ ] `php.ini` 时区设置为 `Asia/Shanghai`
- [ ] 数据库连接配置正确（`config.php` 或环境变量）
- [ ] `api/` 目录可访问，URL rewrite 正确指向 `index.php`
- [ ] 登录/登出 Session + Cookie 鉴权在生产域名下生效
- [ ] 关键接口抽样测试：`/api/auth/check.php`、`/api/mj/getBeans.php`、`/api/mj/syncRoom.php`
- [ ] 错误日志目录可写，且未暴露敏感信息到前端

---

## 四、WebSocket 服务

- [ ] WebSocket 服务已启动并监听正确端口（如 `wss://luoteng.top/ws`）
- [ ] Nginx 已配置 WebSocket 反向代理（`proxy_http_version 1.1`、`Upgrade`、`Connection`）
- [ ] TLS/SSL 证书对 WebSocket 域名有效
- [ ] JWT 认证流程正常：连接 → auth → join_room → 状态同步
- [ ] 心跳保活、断线重连在弱网场景下可恢复
- [ ] 多人同时进入同一房间无冲突

---

## 五、Nginx 与静态托管配置

- [ ] 站点根目录指向 `frontend/dist/`
- [ ] `try_files $uri $uri/ /index.html;` 已启用 SPA fallback
- [ ] 旧 `pages/*.html` 已配置 301 重定向到对应 SPA 路由
- [ ] 静态资源缓存头设置：`/assets/*` 长期缓存，`index.html` 不缓存
- [ ] Gzip/Brotli 压缩已开启
- [ ] HTTPS 强制跳转（HTTP 301 → HTTPS）
- [ ] HSTS、安全响应头（X-Frame-Options、X-Content-Type-Options）按需配置
- [ ] 错误页面：`/50x.html`、`/404.html` 存在且样式正常

---

## 六、数据库与数据

- [ ] 生产数据库已创建，表结构与本地一致
- [ ] 迁移脚本（如有）已执行
- [ ] 管理员账号、初始配置已导入
- [ ] 旧站点用户数据、作品数据、游戏记录已迁移或保留
- [ ] 数据库账号权限最小化（仅必要库）
- [ ] 已配置定时备份策略

---

## 七、域名、SSL、CDN

- [ ] 域名解析指向新服务器 IP
- [ ] SSL 证书有效且未过期
- [ ] 证书链完整，移动端/旧浏览器可正常访问
- [ ] CDN（如使用）缓存规则已刷新，静态资源版本号生效
- [ ] DNS TTL 已提前调低，便于回滚切换

---

## 八、错误监控与日志

- [ ] 前端错误监控脚本已在生产环境加载
- [ ] `reportError` 可正常上报 JS 异常、接口失败、WS 错误
- [ ] 后端错误日志可收集并告警
- [ ] 关键链路（登录、支付相关、游戏房间）已添加日志埋点
- [ ] 告警阈值与通知渠道已配置

---

## 九、性能与可访问性

- [ ] Lighthouse 评分达到预期（Performance ≥ 90，Accessibility ≥ 90）
- [ ] 首屏关键资源已压缩，图片使用 WebP/懒加载
- [ ] 字体、第三方脚本按需加载
- [ ] 移动端 ≤768px 页面无横向滚动、按钮可点击
- [ ] ARIA 标签、alt 文本、焦点管理已检查

---

## 十、SEO 与元信息

- [ ] 各路由 `title`、`meta description` 正确
- [ ] 旧页面 301 权重已传递
- [ ] `robots.txt`、`sitemap.xml` 已更新并提交搜索引擎
- [ ] Open Graph / Twitter Card 元标签完整

---

## 十一、备份与回滚

- [ ] 旧站点文件与数据库已完整备份
- [ ] 已记录旧 Nginx 配置路径与内容
- [ ] 回滚方案已确认：停止新服务 → 恢复旧文件/数据库 → 切回旧 Nginx 配置
- [ ] 回滚联系人、预计耗时、验证方式已同步

---

## 十二、上线后验证

- [ ] 访问 `https://luoteng.top/` 首页正常
- [ ] 访问旧 URL 自动 301 跳转
- [ ] 登录后进入管理后台无异常
- [ ] 创建/加入麻将房间并完成对局流程
- [ ] 移动端浏览器访问核心页面正常
- [ ] 监控面板无新增异常上报
- [ ] 持续观察 30 分钟，确认稳定后关闭旧备份

---

## 十三、文档与交接

- [ ] API 文档已更新到最新版本
- [ ] 部署步骤、配置说明已记录
- [ ] 环境变量、密钥、证书位置已交接
- [ ] 值班人员已知悉回滚方案

---

**检查人：** _______________  
**检查日期：** _______________  
**是否允许上线：** [ ] 是  [ ] 否（待修复项见下方备注）

**备注：**
