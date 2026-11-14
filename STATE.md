# STATE.md — 当前状态

> 会话间的记忆。只写"现在是什么样"，不写流水账（历史看 `git log`）。
> 每次收尾必须更新；连续两次不更新，这套机制就失效了。

_最后更新：2026-11-14　基线：`1c43695`（master）+ 全量 TS 化完成_

## 当前目标

站点已上线并完成省赛材料递交，本阶段转为**稳定运营 + 补齐邮箱验证链路验收**，新功能暂缓。

## 已完成

- [x] 省赛技术文档 v1.3（25 页 A4）+ 作品介绍 PPT 23 页，目录可点击跳转（`bb995d1`）
- [x] 前台文案与文档统一为自研智能体「小筒」口径（2026-10-25）
- [x] 仓库公开：补 LICENSE、README 重写、分工细化到模块（2026-10-23 / 10-24）
- [x] 内容与隐私说明页（13 节）+ 令牌清理计划任务（2026-10-15）
- [x] 投稿图 OCR + LLM 生成简介 / 标签 + 人工一键采纳 `apply_meta`（P0-8）
- [x] 双形态工具层：`api/tools.php` 公开只读端点 + `mcp/` 零依赖 Server，同一份定义含漂移校验
- [x] 响应式图片管线 + 骨架屏 / Toast / 语音输入 + 设计系统页（P1-1x）
- [x] 真实客户端 IP 归一化（弃用 realip 模块，改 nginx map + PHP `client_ip()`）

- [x] Vibe Coding 协作文件落位：`AGENTS.md` + `PROJECT/STACK/RULES/STATE/CHECKLIST` + `.trae/rules/` 四条规则（2026-11-11，纯新增 md，未动业务代码）
- [x] 陆筒分享 W1 §1：`sql/2026_11_16_share_core.sql`（8 表 + 10 条许可 + 5 个源种子），本机库与服务器测试库 `luoteng_test` 均已执行，6 条验收全过（2026-11-11）
- [x] 陆筒分享 W1 §2：`api/license_lib.php`（8 函数 + 6 错误码，进程内静态缓存）+ `scripts/license_selftest.php`（20 条断言全绿，PHP 8.2 语法校验通过）
- [x] 陆筒分享 W2 §3–§5：`crawler/run.php` + `lib/http.php` + `lib/normalize.php` + `sources/met.php` + `sources/iconpark.php` + `README.md`；服务器测试库实测 Met 5 条（cc0 / license_checked）、IconPark 10 条（SVG 落 `uploads/share/iconpark/`），`--dry-run`、幂等、退出码 0/1/2 均验证
- [x] 陆筒分享 W3 新增 NASA 源：`crawler/sources/nasa.php` + `sql/2026_11_12_add_nasa_source.sql` + `docs/licenses/nasa-20261112.md`；测试库 23 条 `photo|pd`，缩略图全部可加载，限速 0.25 req/s 实测约 4s/条；顺带修复限速一直读全局 1 req/s 的偏差
- [x] 陆筒分享 W3 前台：`/assets` 素材库列表与 `/assets/:id` 详情页（搜索/类型/仅可商用/分页 + 许可卡/署名复制/下载），导航入口由「作品集」改为「素材库」；Poly Haven HDRI 补 tonemapped 预览图；两页样式全部改用主题变量，深色主题对比度 14.39:1
- [x] 陆筒分享 W3 起手：`docs/audits/2026-11-20-w1w2.md` 验收报告（3158 条入库、通过率 96.6%、抽样 3/3 一致）；`crawler/sources/polyhaven.php` 适配器（HDRI + 纹理，CC0，不落原始资产），测试库实测 20 条、同批复跑 accepted=0
- [x] 陆筒分享 W1/W2 生产库同步：`luoteng` 已建 8 表 + 种子（连续执行两次无报错、6 条验收全过，原有 32 张业务表未动，总数 32→40）；`docs/licenses/` 5 份快照已齐（met / iconpark / polyhaven 已取证，smithsonian / openverse 标注未取证，W3 接入前补原文）；IconPark 的 Apache LICENSE 已放 `assets/licenses/iconpark/`
- [x] 陆筒分享 W3 知识库骨架（2026-11-12）：`sql/2026_11_23_share_kb.sql`（`kb_entries` 表 + 3 条 seed）+ `sql/2026_11_23_share_kb_fix.sql`（5 步 ALTER 修复：license_code 默认值 `by`、`uk_title`、`idx_status_published`、collate 0900_ai_ci、id BIGINT）；测试库已执行并核验（EXPLAIN 走复合索引、无 filesort）。后端 `api/kb.php`（list / detail 只读 + `?action=save_translation` 写回 `ai_translation` JSON 列）；前端 `api/kb.js` + `KbListView.vue` + `KbDetailView.vue`（marked + DOMPurify 渲染 Markdown，详情页内置 AI 翻译按钮：`/ai-proxy.php` scene=`kb_translate` 流式生成 → done 后 POST 保存）；路由 `/kb`、`/kb/:id`，NavBar 默认导航加「知识库」。`ai_usage_lib.php` 与 `ai-proxy.php` 补 `kb_translate` scene 白名单与 `max_tokens=1600`（默认 500 会截断长文翻译）。前端 type-check 0 error，ESLint 0 error（仅 2 条 v-html 预期警告），PHP 语法全绿。测试站（`luoteng.top.test` 目录）经 webhook 自动部署后实测：列表 / 详情 / `type` 筛选 / `q` 搜索 / 分页越界 / 404 / 未登录 401 全部符合预期；期间修掉一个真 bug——带筛选条件时列表 SQL 用 `query()` 直跑含 `?` 占位符导致 500，已改 `prepare` + `execute`。生产已上线（生产目录 HEAD `b26e280`，产物替换至 `frontend/dist`，旧版备份 `dist.bak.1794480104`；`/tmp/dist_new` 由 root:root 0707 改为 www:www 755/644）：`/kb` 200、列表 / 筛选 / 搜索 / 分页越界 / 详情 / 未登录 401 全部符合预期，生产库 `kb_entries` 3 条 published。译文落库需登录后人工验收（`SELECT ai_translation, ai_assisted FROM kb_entries WHERE id=1;`）

- [x] 生产库账号拆分（2026-11-12）：新建 `luoteng_app`（扩权版：SELECT/INSERT/UPDATE/DELETE/CREATE/ALTER/INDEX/REFERENCES/LOCK TABLES/SHOW VIEW/TRIGGER/CREATE TEMPORARY TABLES，无 DROP/GRANT/FILE/SUPER），`db_config.php` 切到该账号（`www:www 640`），root 凭据彻底离开 www 可读范围；原配置备份 `/root/db_config.php.bak.20261112_185932`，新密码存 `/root/.luoteng_app_pwd`（0600）。`scripts/backup_db.php` 去掉 `--routines`（生产库 routines/events/views/triggers 全为 0；MySQL 8.0.13 无 SHOW_ROUTINE，导出 routines 需全局 SELECT）。实测：`kb/assets/announcement/changelog` 均 200，`?id=999` 404（JSON）、后台未登录 401，`mysqldump` 备份成功 90KB。站点根目录 8 月遗留的游离 `db_config.php`（644、零引用、含 root 明文、未进 git）已删除，删除前后接口均 200；`config/db_config.php` 为 640 未变

- [x] 素材详情页标题 AI 翻译（2026-11-12）：`AssetDetailView.vue` 标题右侧加「译文（AI）」小按钮，按标题是否含中文自动决定英→中 / 中→英；复用 `ai-proxy.php` 流式链路，新增 `asset_translate` 场景（`max_tokens=200`）。素材表只有 `title` 一个自然语言字段（无 description），故只翻标题；结果仅前端展示不落库，避免为短文本做表结构变更。浏览器实测：`/assets/3246` 按钮渲染正常、未登录禁用并提示「需登录才能使用 AI 翻译」，`type-check` / ESLint / PHP 语法全绿

- [x] W3 收尾 lint 清理（2026-11-13）：全仓 ESLint 清零——`ShareCardModal.vue` 删掉从未生效的 `<Transition>` 包装及配套死 CSS（父组件 `v-if="shareOpen"` 整体挂载/卸载组件，内部 transition 从未触发过动画，删除零行为变化）；`AdminDashboardView.vue` 删掉遗留死函数 `fillLastNDays`（实际使用的一直是 `fillLastNDaysMulti`）。改动为 2 文件 25 行纯删除。`npm run type-check` exit=0，`npm run lint` exit=0（仅 KbDetailView 2 条 v-html 预期警告）。属死代码清理，不影响线上行为，随下次发版带上即可，无需紧急部署

- [x] W3 图源接入：Openverse → Cleveland Museum of Art（2026-11-13）。Openverse 实测**不可用**：本机解析 `128.242.250.157`、服务器解析 `2a03:2880:f131:83:face:b00c:0:25de`（均为 Facebook 地址段，DNS 污染），两端 curl 20s 超时 000；同机 `api.github.com` 200，排除服务器外网故障。改接 CMA Open Access（`openaccess-api.clevelandart.org`，200 / 1.5s / 无需 key / 作品图 CC0）：新增 `crawler/sources/cleveland.php` + `sql/2026_11_13_add_cleveland_source.sql`（源 id=12，`default_license=cc0`、`tier=0`、`rate_per_sec=0.50`、`ua_required=1`）+ `docs/licenses/cleveland-20261113.md`（条款页与 API 文档原文摘录，已取证）。测试库实测：dry-run 5 条 5/5 许可通过；真实跑 20 条 accepted=20；复跑 accepted=0（幂等）；第三轮 accepted=19、`last_cursor=skip:38`（条目级游标可前进）。已随 `17860c7` 推送到 `origin/master`，测试站 webhook 部署完成后再跑 100 条（accepted=99，1 条游标重叠被幂等跳过），累计 **138 条**全 `license_checked`、`blocked=0`、无空 `thumb_path`/`original_url`。浏览器实测：`/assets` 列表 24 张卡片、首屏 6+ 缩略图、0 破图、分页 1/135、控制台无报错；`/assets/3250` 详情标题 / 主图（1194×893 正常渲染）/ CC0 许可卡 /「下载原文件」链接全部正常；`/kb` 与 `/api/kb.php` 均 200；`?kind=photo&commercial=1` 与 `page=999` 越界返回符合预期。图片用 print 版原图，不取数十 MB 的 `full` TIF

- [x] 渐进 TS 第 1 批（2026-11-13）：`frontend/src/api/kb.js` → `kb.ts`、`assets.js` → `assets.ts`，补 `KbListParams` / `AssetListParams` / `AssetLike` 类型并把 `URLSearchParams.set` 显式 `String(v)`；4 个视图导入改为无扩展名路径（与既有 `.ts` 模块一致）。`npm run type-check` exit=0，`npm run lint` exit=0（仅 KbDetailView 2 条预期 v-html 警告）。覆盖率 30.6% → **31.9%（46/144）**。已随 `b1b752b` 推送到 `origin/master`；注意当时线上 dist 仍是 11-12 旧构建（dist 不入库、服务器不构建），那次浏览器回归只说明页面可用，真正的新构建回归见第 2 批

- [x] 渐进 TS 第 2 批（2026-11-13）：`api/auth.js` → `auth.ts`、`api/artworks.js` → `artworks.ts`，补 `RegisterPayload` / `ResetPasswordPayload` / `ArtworkFilters` 类型；12 个调用点改为无扩展名导入。`type-check` / `lint` 全绿（仍只有 KbDetailView 2 条 v-html 警告），覆盖率 31.9% → **33.3%（48/144）**，`api/` 只剩 `admin.js`。同时发现并修正测试站发布方式：`frontend/dist` 不入库、服务器不构建，此前测试站一直是 11-12 的旧构建；本次本地 `npm run build`（24.8s）+ 写 `.build-info` + tar 上传、旧 dist 备份为 `dist.bak.<ts>`，线上已切到 `85eec9b` 构建。浏览器回归：`/assets` 24 卡缩略图 24/24、翻页 1/135 ↔ 2/135 双向正常、console 0 报错；`/gallery` 新构建加载正常、接口全 200、console 0，但因测试库 `artworks` published 为 0 条而显示空态（数据侧阻塞，非回归）

- [x] 渐进 TS 第 3 批（2026-11-13）：`api/admin.js` → `admin.ts`，`QueryParams` / `Body` 两个局部类型 + 各方法入参标注；20 个后台视图/组件调用点改为无扩展名导入。`type-check` / `lint` 全绿（仍只有 KbDetailView 2 条 v-html 警告），覆盖率 33.3% → **34.0%（49/144）**，`frontend/src/api/` 已全部为 `.ts`。本地 `npm run build`（27.1s）后按同一流程上传测试站，`.build-info` = `2026-11-13 12:23 / 8a254a4`。浏览器回归 `/admin/login`：登录表单可见、13 个请求全 2xx、console 0；**鉴权后的后台页面未验证**（无测试账号）

- [x] 渐进 TS 第 4 批（2026-11-13）：`utils/` 全部 5 个文件迁移（`errorMonitor` / `visitor` / `imageUrl` / `imageLocalCheck` / `html`），补 `MonitorOptions` / `ErrorDetail` / `ReportPayload` / `ImageCheckOptions` / `ImageCheckResult` / `VisitTrackingOptions` / `VisitPayload` 等类型，`resolvePageName` 用 vue-router 的 `RouteLocationNormalized`；13 个调用点改为无扩展名导入。同时把未使用的 `catch (e)` 改为可选绑定 `catch`（否则 TS 文件会新增 8 条 lint 警告）。`type-check` / `lint` 全绿（仅 KbDetailView 2 条 v-html 警告），覆盖率 34.0% → **37.5%（54/144）**。本地构建 22.6s，测试站 `.build-info` = `2026-11-13 12:28 / 9005c69`。浏览器回归首页：主内容与图片正常、console 0、`/api/visit_log.php` 经 beacon 上报且返回 200；另开 `/assets` 26 张图片 0 破图

- [x] 渐进 TS 第 5 批（2026-11-13）：`plugins/elementPlus` / `plugins/ep-instance` / `directives/magnet` 迁移到 TS（`App` / `Directive` 类型，`MagnetElement` 扩展私有字段；locale 改用带类型声明的 `element-plus/es/locale/lang/zh-cn`，动态导入改为 `import('./ep-instance')`）。3 个调用点改无扩展名。`type-check` / `lint` 全绿，覆盖率 37.5% → **39.6%（57/144）**；构建后确认 EP 仍是独立懒加载 chunk（`ep-instance-*.js` 425 KB，未进首屏）。部署 `.build-info` = `12:34 / 56affb6`，`/admin/login` 实测 EP chunk 200、样式正常、console 0

- [x] 后台登录回归 + 修复数据概览 TDZ（2026-11-13）：用测试账号 `test3` 登录后台，发现 `AdminDashboardView` 稳定报 `ReferenceError: Cannot access '_' before initialization`。根因是既有代码：`sourcesOption` 里先读 `data.sources`，同一作用域后面又声明 `const data = list.map(...)`，变量遮蔽导致前面的 `data` 命中 TDZ（与 TS 迁移无关，之前没有账号无法发现）。改为 `pieData` 并加注释说明。修复后部署 `.build-info` = `12:40 / 1369788`，重新登录实测：跳转 `/admin/dashboard`、console **0 条**、访客来源分布环形图正常绘制，KPI/表格/邮件/AI 区块均渲染

- [x] composables 第 1 批（2026-11-13）：`useMaintenance` / `useGameCanvas` 迁移到 TS（`MaintenanceState` / `SiteStatusData` / `MaintenanceFlagsData` / `GameCanvasOptions` / `FrameHandler` 类型；`fetchJson<T>` 泛型化），7 个调用点改无扩展名。`type-check` / `lint` 全绿。

- [x] router 迁移到 TS（2026-11-13）：`router/index.js` → `index.ts`，`routes: RouteRecordRaw[]`，用 `declare module 'vue-router'` 声明 `title` / `maintenanceKey` / `requiresAuth` / `requiresVerifiedEmail` / `requiresAdmin` / `layout` 六个 meta 字段；`adminPathPerm(path: string): string | null`。覆盖率 39.6% → **41.7%（60/144）**。部署 `.build-info` = `13:03 / 62f0202`，浏览器回归：首页点导航「素材库」真实跳转 `/assets` 且卡片渲染、console 0；后台 `test3` 登录进 `/admin/dashboard`、直连 `/admin/users` 表格 11 行、退出后访问 `/admin/users` 正确 302 到 `/admin/login?redirect=/admin/users` 并可在重登后回跳，console 0。未覆盖「非管理员的模块级权限拒绝」分支（无对应账号）

- [x] constants 迁移到 TS（2026-11-13）：`adminPerms` / `aiUsage` / `mailLogs` / `games` 四个常量表转 TS，补 `TagType` / `MailLogLabelRow` / `GameItem` 类型，`fmtInt` / `fmtTokens` / `fmtPct` 入参统一 `unknown`；6 个调用点改无扩展名。`type-check` / `lint` 全绿，覆盖率 41.7% → **44.4%（64/144）**。部署 `.build-info` = `13:09 / c0eae2e`，浏览器回归：`/games` 列出 5 款游戏 + 一键麻将、console 0；`test3` 登录后 `/admin/mail-logs` 表格 4 行、种类/状态/点击状态均为中文标签、筛选下拉正常、console 0，未执行任何清理操作

- [x] composables 第 2 批：`useApi` 迁移到 TS（2026-11-13）：补 `ApiResponse` / `RequestOptions` 类型（`data` 刻意保持 `any`，避免连带改动大量 JS/TS 调用方），`refreshCsrfToken` / `buildApiUrl` / `buildApiHeaders` 显式返回类型；21 个调用点改无扩展名。覆盖率 44.4% → **45.1%（65/144）**。构建 14.9s，部署 `.build-info` = `13:37 / 3cfdaa8`；浏览器回归：`/assets` 24 图 0 破图、翻页 1/135↔2/135、接口 200、console 0；`test3` 登录 `POST /api/login.php` 200、`X-CSRF-Token` 正常注入、`/admin/dashboard` 与 `/admin/users`（11 行）均正常、console 0

- [x] composables 第 3 批：`useMahjongWS` 迁移到 TS（2026-11-13）：`MahjongWSClientOptions` / `WSMessage` / `WSListener` 类型，类字段与定时器（`ReturnType<typeof setTimeout>`）全部标注；`errorMonitor` 的 `ErrorDetail` 补 `code` / `detail` 字段以接收 WS 上报。唯一调用点 `stores/mahjong.ts` 改无扩展名。覆盖率 45.1% → **45.8%（66/144）**。部署 `.build-info` = `13:45 / e6d0df7`；浏览器实测完整链路：`test3` 登录 → `/games/mahjong` 大厅 → 创建贵阳房间 `5BM5HZ` → 房间页四座位 → 添加人机（AI-南家）→ 离开房间，全程 console 0、无 WS 报错

- [x] composables 第 4 批：`useMahjongCanvas` 迁移到 TS（2026-11-13）：`Ctx` 别名、`canvasRef` / `ctxRef` 显式 `Ref`、所有绘制函数补参数与空 ctx 守卫；`drawDiscardGrid` 补可选第 6 参以兼容既有 6 实参调用。唯一调用点 `MahjongGameView.vue` 改无扩展名。覆盖率 45.8% → **46.5%（67/144）**。部署 `.build-info` = `13:52 / 9f3469d`；浏览器实测：创建房间 `LR935Z` + 3 个人机 → 开始游戏 → 对局页 canvas 918×625、909 种颜色（绿桌面/蓝牌背/手牌均已绘制）、剩余牌数持续递减、console 0，退出后回大厅

- [x] 渐进 TS 收口（2026-11-13）：`useAi` 迁移到 TS（`SSEFrame` / `StreamChatOptions` / `StreamResult` / `Cancellable`，12 个调用点改无扩展名）；`main.js` → `main.ts`（`index.html` 入口同步改）。**`frontend/src` 下 `.js` 归零，覆盖率 46.5% → 47.9%（69/144）**。构建 14.0s，部署 `.build-info` = `14:03 / a33c4ae`；入口回归：首页 `#app` 挂载、产物 `index-m9aI7iom.js`、console 0
- [x] 修复 SSE 译文只保留最后一帧（2026-11-13）：`AssetDetailView` 与 `KbDetailView` 的 `onDelta` 原为 `translated = text`（覆盖而非累加），导致界面只剩最后 1–2 字；KB 场景还会把截断内容存进库。改为 `+=` 累加，并在 `done` 后用 `result.text` 收口。部署 `14:10 / b57f66d`；复验：素材 3250 → `鲨鱼岛的雄鹿`（6 字完整）、`/kb/3` → 926 字符完整英文译文、两页 console 0

- [x] 麻将视图 TS 化（2026-11-13）：`MahjongRoomView.vue` 与 `MahjongGameView.vue` 转 `lang="ts"`，`computed<string>`、定时器句柄、WS 客户端类型（`MahjongWSClient`）、回调参数全部标注；`stores/mahjong.ts` 的 `formatTile` 参数放宽为 `unknown`、`getPlayerByPosition/Name` 支持缺省位置（`getPlayerName(undefined)` 由「玩家NaN」改为「未知玩家」）。覆盖率 47.9% → **49.3%（71/144）**
- [x] 修复对局画布全透明（2026-11-13）：TS 化时 `canvasRef` 被 `vue-tsc` 判为未使用而删出解构，但模板用字符串 ref 绑定，运行时没人回写 `canvasRef` → `init()` 拿不到节点、返回 false，整块画布不绘制且**控制台无报错**。改为函数 ref `:ref="bindCanvas"` 显式回写，并保留解构。部署 `.build-info` = `15:17 / 1998bc2`；复验：房间 `ATEFNR` + 3 人机开局，画布 916×624、采样 186 种颜色（绿桌/蓝牌背/白牌面），console 0

- [x] 视图 TS 第 1 批：知识库与素材库四页（2026-11-13）：`KbListView` / `KbDetailView` / `AssetsView` / `AssetDetailView` 转 `lang="ts"`，补 `KbEntry` / `LicenseInfo` / `AssetRow`（extends `AssetLike`）/ `AssetDetail` / `AssetTag` 类型，`route.params.id` 显式 `String()`，`marked.parse` 与 `DOMPurify.sanitize` 的联合返回收窄为 `string`，未使用的 `catch (e)` 改 `catch`。覆盖率 49.3% → **52.1%（75/144）**。构建 19.6s，部署 `.build-info` = `15:41 / 54d347b`；浏览器回归：`/kb` 3 卡、搜索「NASA」1 卡；`/kb/2` 标题/5 个 Markdown 小标题/CC BY 4.0 许可卡正常、未登录翻译按钮禁用并提示；`/assets` 24 卡 24 图 0 破图、翻页 1/135↔2/135；`/assets/3250` 主图 1194×893、CC0 许可卡、下载链接、5 个标签；四页 console 均无 error（仅 `/kb`、`/assets` 各 1 条表单字段缺 id/name 的既有 a11y issue）

- [x] 视图 TS 第 2 批：布局与三个小页面（2026-11-13）：`DefaultLayout`（spotlight 处理器 `PointerEvent` + `Element` 收窄）、`admin/components/ImageInput`（`defineProps` 改类型声明、`defineEmits` 改元组语法、`handleChange(file: UploadFile)`）、`GamePlayerView`（`gameId` 显式 `String()`、`VUE_GAMES` 标 `Record<string, Component>`）、`AdminLoginView`（`formRef: FormInstance`、`rules: FormRules`、`redirect` 只接受字符串 query）。覆盖率 52.1% → **54.9%（79/144）**。构建 21.7s，部署 `.build-info` = `15:47 / 5d8dfa6`；浏览器回归：首页 `#app` 挂载 + 全宽版式 + console 0；`/games/snake` 异步组件加载、canvas 1602×917、控制按钮齐全、console 0；`test3` 登录 `/admin/login` → 跳 `/admin/dashboard`、18 个 KPI、11 个图表、console 0；`/admin/config` 4 个 `ImageInput` 值/预览/上传按钮均正常、console 0

- [x] 视图/组件 TS 第 3 批：麻将弹窗与全局组件（2026-11-13）：`FriendModal`（`FriendRow` / `FriendRequestRow` / `SearchUserRow`，抽屉 tab 改字面量联合，`FormData.append` 显式 `String()`）、`SigninModal`（`SigninMilestone`，`signedDates: number[]`）、`Fireworks`（`Particle` / `ColorCache`，`cvRef` 标 `HTMLCanvasElement`、`ctx` 标 `CanvasRenderingContext2D | null`、`tick(now)`）、`CommentItem`（`CommentLike` / `CurrentUser`，事件改元组语法，`replies` 必填）。覆盖率 54.9% → **57.6%（83/144）**。构建 18.3s，部署 `.build-info` = `15:52 / 8c478d2`；浏览器回归：首页烟花 canvas 1602×917 持续绘制（9s 内可见非透明像素）、console 0（仅 1 条由回归脚本自身 `getImageData` 触发的 willReadFrequently 提示）；`/games/mahjong` 大厅 -> 每日签到弹窗（2026年11月、30 格、6 档里程碑、按钮可点）、好友弹窗（3 个 tab、空态、搜索「test」返回「未找到匹配用户」）均正常、console 仅 1 条既有 a11y issue。`CommentItem` 因测试库 `artworks` 无已发布作品，无法在页面侧验证（编译与类型通过）

- [x] 视图 TS 第 4 批：App 与两个小页面（2026-11-13）：`App.vue`（`onKeydown(e: KeyboardEvent)`、`onEntryClick(e: MouseEvent)` + `HTMLAnchorElement` 收窄、`mntTimer` 标 `ReturnType<typeof setInterval>`）；`ChangelogView`（`ChangelogItem` 类型、`formatDate(value?)`）；`NotFoundView` 空脚本转 `lang="ts"`。**顺带修掉一处潜在运行时错误**：`App.vue` 的 `<transition>` 上挂了 4 个 `@before-leave/@before-enter/@after-leave/@after-enter="onTl(...)"`，但全仓没有 `onTl` 函数（死钩子，一旦触发就是 `onTl is not defined`），迁移时删除。覆盖率 57.6% → **59.7%（86/144）**。构建 19.1s，部署 `.build-info` = `15:56 / 790bf4b`；浏览器回归：`/changelog` 标题 + 1 条记录（v2.8 / 2026-08-21，日期格式化正常）；未知路径 `/definitely-not-a-page-xyz` 渲染麻将牌 404（标题、`404`、两个按钮、返回链接齐全）；首页点导航「素材库」走 SPA 过渡后 URL `/assets`、24 卡 24 图正常，console 仅有既有 a11y issue、无 `onTl` 报错

- [x] 视图/组件 TS 第 5 批：AI 文案条、公告弹窗与备份页（2026-11-13）：`AiWriterBar`（类型化 props/emits、`activeStream` 标 `ReturnType<typeof streamAiRequest>`、`labels: Record<string,string>`、`run(action: string)`）；`AnnouncementModal`（`Announcement` 类型、`Set<string>`、`track(id, 'view' | 'close')`）；`AdminBackupView`（`TABLE_LABELS: Record<string,string>`、`checkedTables: string[]`，删掉空 `onMounted`）。覆盖率 59.7% → **61.8%（89/144）**。构建 20.2s，部署 `.build-info` = `15:59 / 7cb63bd`；浏览器回归：清掉 `announcement_dismissed` 后首页弹出公告（标题 + 282 字正文），点「我知道了」关闭并回写 localStorage；`/admin/announcement` 编辑弹窗内 `.ai-writer-bar` 显示 5 个动作（正文为空时全部 disabled）；`/admin/backup` 11 个表复选框全选、两个导出按钮可用；三页 console 0

- [x] 视图 TS 第 6 批：反馈、站点配置与设计系统（2026-11-13）：`AdminFeedbackView`（`FeedbackRow` 类型、`preview/content?`、`markRead(row)`）、`AdminConfigView`（`formRef: FormInstance`、`rules: FormRules`、`pathValidator(_rule, value, callback)`、`original: Record<string, unknown>`）、`DesignSystemView` 脚本转 `lang="ts"`。覆盖率 61.8% → **63.9%（92/144）**。构建 18.1s，部署 `.build-info` = `19:53 / 1fcc8fb`；浏览器回归（浏览器重启后重新登录 `test3`）：`/admin/feedback` 标题 + 1 行表格 + 1 张移动端卡片；`/admin/config` 16 个表单项、4 个 `ImageInput` 值/预览正常、保存按钮在；`/design` 标题「设计系统 · Design Tokens」与等宽示例正常；console 0

- [x] 视图 TS 第 7 批：小页面广场、邮箱验证与公告管理（2026-11-13）：`ExtrasView`（`ExtraPage` 类型、`gridRef: HTMLElement`、`isImageIcon(v?)`，`img :src` 补 `|| ''` 以兼容 null）、`VerifyEmailView` 脚本转 `lang="ts"`、`AdminAnnouncementView`（`AnnouncementRow` / `AnnouncementForm`、`PUBLISH_LABELS: Record<string,string>`、`formRef: FormInstance`、触达率分母补 `|| 1`）。覆盖率 63.9% → **66.0%（95/144）**。构建 44.2s，部署 `.build-info` = `19:58 / 450016d`；浏览器回归：`/extras` 9 张卡片（1 个外链标记）、无骨架残留；`/verify-email` 无参数时正确显示「链接不完整或已被截断」；`/admin/announcement` 2 行列表、首行「编辑」弹窗标题/正文/发布位置（仅站内消息）回填正确；console 仅 2 条既有表单 label a11y issue

- [x] 视图 TS 第 8 批：导航与轮播管理（2026-11-13）：`AdminNavView`（`NavItem` 接口 + `NavForm` 类型别名以匹配接口 `Body`、`move(row, 'up' | 'down')`）、`AdminBannersView`（`BannerItem` / `BannerForm`、`enabledCount`、`openEdit` 全字段补默认值）。覆盖率 66.0% → **67.4%（97/144）**。构建 54.1s，部署 `.build-info` = `20:03 / d665a5d`；浏览器回归：`/admin/nav` 4 行表格 + 4 张移动卡片，首行「编辑」弹窗回填「首页 / 站内路由 / 仅精确匹配」；`/admin/banners` 列表为空（测试库无数据），点「新增 Banner」弹窗正常（图片地址提示、3 个跳转类型、默认站内路由）；console 仅 1 条既有 label a11y issue

- [x] 视图 TS 第 9 批：分类与评论管理（2026-11-13）：`AdminCategoriesView`（`CategoryRow`（含 `sort_order`）/ `TagRow`、`openRename(row)`、`tagStyle(count: number)`）、`AdminCommentsView`（`CommentRow`、`TableInstance`、`selectedIds: number[]`、模板 `@change` 回调显式标注 `val: string` / `val: boolean`）。覆盖率 67.4% → **68.8%（99/144）**。构建 52.7s，部署 `.build-info` = `20:08 / 1a53834`；浏览器回归：`/admin/categories` 6 行分类，首行「插画」重命名弹窗回填正确；`/admin/comments` 测试库无评论，空态「暂无评论」+ 分页 1/1 正常；两页 console 0

- [x] 视图 TS 第 10 批：用户与日志管理（2026-11-13）：`AdminUsersView`（`AdminUserRow`、`FormInstance` / `FormRules`、`form.perms: Record<string, boolean>`、`payload: Record<string, unknown>`、查询参数显式结构化类型）、`AdminChangelogView`（`ChangelogRow`、`formatDatetimeLocal(value: string)`、保存 payload 标 `Record<string, unknown>` 以允许后补 `id`）。覆盖率 68.8% → **70.1%（101/144）**。构建 53.2s，部署 `.build-info` = `20:14 / 63099ed`；浏览器回归：`/admin/users` 11 行用户（已验证/已豁免/观察员/管理员标签均正确），首行编辑弹窗用户名回填；`/admin/changelog` 1 行日志，编辑弹窗版本 v2.8、标题、`datetime-local` `2026-08-21T13:35`、正文 64 字回填正确；console 仅 1 条既有 label a11y issue

- [x] 视图 TS 第 11 批：操作日志与维护管理（2026-11-13）：`AdminLogsView`（`LogRow` / `LogActionOption` / `LogFilters`、`ACTION_LABELS: Record<string, string>`、`buildQuery(): Record<string, string | number>`、日期区间 `string[]`）、`AdminMaintenanceView`（`PageToggle` / `PageGroup` / `MaintenanceState`、`el-switch` 回调 `val: string | number | boolean`、`disablePastDate(date: Date)`、`timeShortcuts` 显式标注）。覆盖率 70.1% → **71.5%（103/144）**。构建 54.2s，部署 `.build-info` = `20:21 / b8df72b`；浏览器回归：`/admin/logs` 531 条 18 页、动作中文化（`login`→登录）与 IP 正常、翻页、关键词「media_delete」筛出 42 条且回到第 1 页、「清理日志」弹窗文案/天数/清空确认词齐全（未执行清理）；`/admin/maintenance` 5 张卡片 17 个开关状态正确，「听雨」关→组头出现「1 个已关闭」→再开恢复；「全站闭站」弹窗正常打开且取消后开关回落（站点仍开放）；两页 console 0

- [x] 视图 TS 第 12 批：邮件去向与访问日志（2026-11-13）：`AdminMailLogsView`（`MailLogRow extends MailLogLabelRow`、`MailPurposeOption` / `MailSummary` / `MailFilters`、`resendingId: number | null`）、`AdminVisitLogsView`（`VisitLogRow` / `VisitPageOption` / `VisitSummary` / `VisitFilters`、`migrated: boolean | null`、`shortKey(key?: string)`）。覆盖率 71.5% → **72.9%（105/144）**。构建 42.9s，部署 `.build-info` = `20:28 / 570ad7f`；浏览器回归：`/admin/mail-logs` 5 张统计卡（4 总发送 / 4 已发出 / 0 失败 / 2 已点击 / 50%）、4 行表格、种类下拉「邮箱验证」、筛选「发送失败」得 0 行空态、重置恢复；`/admin/visit-logs` 6 张统计卡（309 总访问 / 163 陌生人）、30 行 + 11 页、翻页到第 2 页正常（首行登录用户 @test3）、筛选「陌生人」163 条且回到第 1 页、重置恢复；两页 console 0

- [x] 组件 TS 第 13 批：清理对话框与媒体库（2026-11-13）：`LogPurgeDialog`（`Props` + `withDefaults`、`defineEmits` 改元组语法 `purge: [keepDays: number]`、`normalizeConfirm(s: unknown)`、`confirmState` 标 `'empty' | 'wrong' | 'ok'`）、`AdminMediaView`（`MediaFile`、`selected: Set<string>`、`UploadRequestOptions`、`formatSize(bytes: number)`）。覆盖率 72.9% → **74.3%（107/144）**。构建 54.3s，部署 `.build-info` = `20:34 / 66757e1`；浏览器回归：`/admin/media` 标题与两个类型单选正常，图片/文件均空态（接口 200 `success:true`、`files` 0 条，属测试站 uploads 为空）；`/admin/logs` 打开清理弹窗：默认保留 90 天、共 533 条、输入「清」提示不匹配（`is-wrong`）、输入「清空」解锁按钮；两页 console 0

- [x] 组件 TS 第 14 批：登录弹窗与分享卡片（2026-11-13）：`AuthModal`（`route.query.action` 先收窄为字符串再判断、`setMode(m: 'login' | 'register')`、`redirect` 判 `typeof === 'string'`、未使用 catch 改可选绑定）、`ShareCardModal`（`Props` + `withDefaults`、`emit<{ close: [] }>`、Canvas 上下文空值显式抛错、`loadImage/drawCover/wrapText/roundRect` 全部标注）。**顺带修掉模板里 `aria-pressed="mode === 'login'"` 写成静态字符串的问题**（改为 `:aria-pressed`，否则无障碍树里按下的永远是字符串真值）；`qrcode` 无类型声明且未装 `@types/qrcode`，在 `env.d.ts` 补最小 ambient module。覆盖率 74.3% → **75.7%（109/144）**。构建 52.0s，部署 `.build-info` = `20:40 / 3484c03`；浏览器回归：`/?action=login` 弹窗渲染、两个 tab 的 `aria-pressed` 正确（true/false）、切「注册」后 URL 变 `?action=register` 且 5 个输入框齐全、切回后点「忘记密码？」跳 `/forgot-password` 且 query 清空；console 0。`ShareCardModal` 仅编译验证（只挂在作品详情页，测试库无已发布作品）

- [x] 组件 TS 第 15 批：轮播与消息铃铛（2026-11-13）：`BannerCarousel`（`Banner` 接口、`emit<{ change: [payload] }>`、`FIT_MAP` / `POS_MAP` 标 `CSSProperties['objectFit'/'objectPosition']`、`loadedIdx: Set<number>`、定时器句柄 `ReturnType<typeof setInterval> | null`）、`MessageBell`（`NotificationItem`、`pickList(res: unknown)` 结构化收窄、`lastUnread: number | null`、`toastTimer` / `pollTimer` 句柄类型）。覆盖率 75.7% → **77.1%（111/144）**。构建 51.8s，部署 `.build-info` = `20:45 / 16d0d40`；浏览器回归：首页消息铃铛存在、面板展开 8 行（公告/投稿 chip、时间、标题、正文齐全）、「查看全部消息 →」跳 `/messages`；轮播未渲染属数据为空（`/api/banners.php` 返回 0 条，与 `AdminBannersView` 空列表一致），组件仅编译验证；console 0

- [x] 组件 TS 第 16 批：快捷导航与井字棋（2026-11-13）：`QuickNavModal`（`NavItem`、`inputEl: HTMLInputElement | null`、`isTypingTarget(el?: Element | null)` 对 `isContentEditable` 做 `HTMLElement` 收窄）、`games/TicTacToeGame`（`Player` / `GameMode` / `Winner` 联合、`board: string[]`、`findBestMove(emptyCells: number[])`、`filter((i): i is number => ...)`、`checkWinner` 用 `Boolean()` 收口返回类型）。覆盖率 77.1% → **78.5%（113/144）**。构建 51.7s，部署 `.build-info` = `20:50 / c827dfa`；浏览器回归：首页 `Ctrl+K` 打开快捷导航、11 个条目、输入框自动聚焦，输入「麻将」筛出 1 条且 `<mark>` 高亮命中，回车跳 `/games/mahjong`；`/games/tictactoe` 点格落 X 且 350ms 后 AI 落 O（中心）、回合切回 X，切「双人对战」后 X/O 交替无 AI，重新开始清空棋盘；console 0

- [x] 组件/布局 TS 第 17 批：后台布局与小页面管理（2026-11-13）：`layouts/AdminLayout`（`visibleMenu(key: string)`、`menuVisible(keys: string[])`、`logout(): Promise<void>`）、`AdminExtraPagesView`（`ExtraPageRow` / `ExtraPageForm`（`link_type` 收窄为 `'external' | 'internal'`）、`FormInstance` / `FormRules` / `UploadRequestOptions`、`isImageIcon(v?: string | null)`、`beforeIconUpload(file: File)`、保存 payload 标 `Record<string, unknown>` 以允许后补 `id`）。覆盖率 78.5% → **79.9%（115/144）**。构建 52.6s，部署 `.build-info` = `20:55 / 09de08a`；浏览器回归：`/admin/extra-pages` 侧栏 23 个菜单项（3 个一级分组全部展开）、页脚「超级管理员」、页头标题「小页面管理 - 管理后台」、9 行表格 + 9 张移动卡片；首行「编辑」弹窗回填 `fortune / 🀄 / 每日一筒 / 简介 / internal / /extras/fortune`；点侧栏「数据概览」跳 `/admin/dashboard` 且高亮与标题同步；console 0

- [x] 视图 TS 第 18 批：重置密码与绑定邮箱（2026-11-13）：`ResetPasswordView`（`peekState: 'checking' | 'ok' | 'invalid'`、`peekLink()` / `submit()` / `goAfter()` 标 `Promise<void>`）、`BindEmailView`（`phase` 标 `'login' | 'ok' | 'resend' | 'bind'`、`setMsg(text: string, type: string)`、`bind()` / `resend()` 标 `Promise<void>`）。覆盖率 79.9% → **81.3%（117/144）**。构建 52.5s，部署 `.build-info` = `21:00 / 28d3367`；浏览器回归：`/reset-password?selector=…&token=…` 表单正常渲染，空密码提交提示「密码需为 8-20 位」、两次不一致提示「两次输入的密码不一致」（预校验接口对假 token 返回 400 属预期，页面按设计静默降级为可填表单，console 仅 1 条该 400 资源错误）；`/bind-email` 已登录且已验证 → 显示「邮箱已完成验证 / 当前邮箱」，「进入个人中心」跳 `/profile`

- [x] 视图 TS 第 19 批：忘记密码与联系（2026-11-13）：`ForgotPasswordView`（`captchaMode: 'image' | 'math' | 'text'`、`waitTimer: ReturnType<typeof setInterval> | null`、`formatWait(s: number)` / `startWait(seconds: number)` / `stopWait(): void`、未使用 catch 改可选绑定）、`ContactView`（`captchaMode` 同款联合、`loadCaptcha()` / `submitFeedback()` 标 `Promise<void>`、`showMessage(text: string, type: string)`）。覆盖率 81.3% → **82.6%（119/144）**。构建 52.2s，部署 `.build-info` = `21:04 / 9c3794f`；浏览器回归：`/forgot-password` 图形验证码加载正常，两个输入框均 `required`（空提交被原生校验拦下，JS 兜底文案不可达），填写未注册邮箱 + 错误验证码提交后返回「验证码…」并自动换图、按钮恢复可点；`/contact` 验证码图片、1 个 textarea、邮箱与验证码输入、「发送反馈」按钮齐全（未提交，避免污染反馈数据）；console 仅 1 条错误验证码提交产生的 400 资源记录

- [x] 视图 TS 第 20 批：维护页与作品集（2026-11-13）：`MaintenanceView`（`parseDT(s?: string | null)` 兼容 `state.resumeAt` 的 null、`pad(n: number)`、两个定时器句柄标 `ReturnType<typeof setInterval> | null`、卸载时判空再 clear）、`GalleryView`（`ArtworkItem` / `TaxonomyTag`、`gridRef: HTMLElement | null`、`goPage(action: 'first' | 'prev' | 'next' | 'last')`、`searchTimer` 句柄类型）。覆盖率 82.6% → **84.0%（121/144）**。构建 49.2s，部署 `.build-info` = `21:10 / b8591dd`；浏览器回归：`/gallery` 骨架消失后显示「暂无作品」（测试库无已发布作品），搜索框输入 `test` 后空态切换为「未找到匹配作品」（防抖路径执行正常）；`/maintenance` 因站点开放按设计 `router.replace('/')` 回首页；console 0

- [x] 组件/视图 TS 第 21 批：导航栏与消息中心（2026-11-13）：`NavBar`（`NavItem`、`EN_HINTS: Record<string, string>`、`enHint(nav: NavItem)` / `isExtrasItem(nav: NavItem)`、`onMenuKeydown(e: KeyboardEvent)`、头像错误 `e.target as HTMLImageElement`；顺带把 `:aria-expanded="String(menuOpen)"` 改回布尔），`MessagesView`（`MessageItem` / `MessageKind` 联合、`pickList(res: unknown)` / `pickTotal(res: unknown)`、`expandedId: number | string | null`、`load(reset: boolean)` / `openMessage(item?: MessageItem)`）。覆盖率 84.0% → **85.4%（123/144）**。构建 52.6s，部署 `.build-info` = `21:16 / 7f93687`；浏览器回归：首页导航按接口渲染 6 个入口（首页/作品集/小小众页面/投稿/联系我们/个人中心），汉堡按钮 `aria-expanded` false→true→Escape 回 false 且 `open` class 同步；`/messages` 3 个 tab、首屏 10 行，切「投稿审核」后 10 行且 chip 为「投稿」，点「加载更多」10→17 行；console 0


## 进行中

- [ ] **素材化改造（P0，仅测试站）**：作品集前台整体下线，「小小众页面」改名「小玩意」，素材库承接后续互动能力
  - [x] 第一阶段（2026-11-13，`d6b5e5e` + `e941ec0`）：删除 `/gallery`、`/artwork/:id`、`/upload` 路由与 `GalleryView` / `ArtworkDetailView` / `UploadView` 三个页面文件；首页作品集区块改为「素材库」最近 6 件（数据来自 `/api/assets.php`，卡片跳 `/assets/:id`），hero CTA 改「浏览素材库 / 看看小玩意」；NavBar 默认项与 `QuickNavMenu`、`AiStreamText` 白名单移除作品相关路径；「小小众页面」全站更名「小玩意」（导航、首页区块、维护管理分组、`ADMIN_MODULES`、快捷导航）；后台菜单文案改为 素材管理 / 素材分类 / 素材评论 / 素材投稿 / 小玩意管理；维护管理移除「作品集」卡片与 `gallery-page`、`artwork` 开关；`useMaintenance` 去掉 `gallery` 字段；`MyCollectionsView` 链接暂指 `/assets`；`ProfileView` 投稿「查看」暂落 `/extras`。测试站 `nav_items.json` 重写为 首页/素材库/知识库/小玩意/联系我们（5 项）。type-check / lint 全绿，覆盖率 **86.5%（122/141）**；浏览器回归：首页素材卡 6 行 + 更多素材、导航 5 项无「作品集/投稿」、`/gallery` 404、`/extras` 标题「小玩意」、后台菜单与维护分组均无作品集；console 0
  - [x] 第二阶段（2026-11-13，`f97782f`）：素材点赞 / 收藏 / 评论。新增 `sql/2026_11_13_asset_interactions.sql` + `scripts/asset_interactions_migrate.php`（幂等、`--yes`/`--check`），测试库三表已建（`asset_likes` / `asset_favorites` / `asset_comments`）；`api/asset_interactions.php`（`state` / `comments` / `my` 查询 + `like` / `favorite` / `comment` 写操作，登录 + 邮箱验证 + CSRF + 限流，评论默认 pending 并做长度/敏感词校验）；`api/admin/asset_comments.php`（列表 / 改状态 / 删除，写操作 `require_admin` + `admin_log`）；`api/assets.ts` / `api/admin.ts` 补接口；`AssetDetailView` 增加点赞/收藏按钮与评论区（500 字、先审后显）；`MyCollectionsView` 整体重写为「我的收藏 / 我的点赞」并转 TS；`AdminCommentsView` 切到素材评论接口、标题改「素材评论」、字段 `asset_*`。`php -l` 3 文件全绿，type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 86.5% → **87.2%（123/141）**；构建 15.1s，部署 `.build-info` = `22:56 / f97782f`。浏览器回归（`test3`）：`/assets/3385` 点赞 0→1、收藏 0→1（刷新后 `is-active` 保持）；发表评论返回「评论已提交，审核通过后展示」且列表不显示；`/profile/collections` 收藏 1 卡、切「点赞」tab 正常；后台 `/admin/comments` 列表显示「素材评论 + 归属素材标题 + 待审核」，改「已通过」后前台评论数 1、内容与昵称正常，删除后回「暂无评论」并提示「删除成功」；相关页 console 0
  - [x] 第三阶段（2026-11-13，`db2733f`）：素材投稿上传。新增 `sql/2026_11_13_asset_submissions.sql` + `scripts/asset_submissions_migrate.php`（`asset_submissions` 表 + `sources.user_submission` 来源行，`enabled=0` 不参与采集），测试库已执行；`api/asset_submissions.php`（`action=list` 我的投稿 + multipart 投稿：登录/邮箱验证/CSRF/每小时 5 次限流/JPG-PNG-GIF-WebP ≤10MB/MIME 魔数/敏感词/版权声明，落盘 `uploads/share/submissions/`）；`api/admin/asset_submissions.php`（列表/详情/通过时事务写入 `assets` + `asset_files` 并置 `published`、驳回填原因、删除时关联素材转 `taken_down`，写操作 `require_admin` + `admin_log`，审核结果发站内通知）；新增 `/assets/submit` 投稿页（`AssetSubmitView`，含许可四选一、版权声明、我的投稿状态与驳回原因），素材库头部加「投稿素材」入口；后台 `/admin/review` 换成 `AdminAssetSubmissionsView`（预览弹窗、通过/驳回/删除、移动端卡片），删除旧作品投稿审核页 `AdminReviewView.vue`。`php -l` 3 文件全绿，type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 87.2% → **88.0%（125/142）**；构建 14.6s，部署 `.build-info` = `23:06 / db2733f`。浏览器回归（`test3`）：投稿页表单与作者预填正常，上传 PNG 后提交成功、我的投稿显示「审核中」；后台列表出现该投稿（缩略图正常），驳回填原因后用户端显示「未通过 + 驳回原因」；再次投稿后「通过」，`/assets` 首卡即新素材（`/assets/3386`，来源「本站用户投稿」、CC0、可下载），详情页标题/作者/许可/图片均正常；后台删除两条测试投稿后素材变 `taken_down`，`/assets/3386` 返回「素材不存在或未公开」，投稿列表归零；相关页 console 0
  - [x] 收尾（2026-11-13，`63d32a0`）：`ProfileView` 的「我的投稿」改读素材投稿接口（全部/审核中/已通过/未通过客户端筛选、驳回原因、通过后「查看素材」跳 `/assets/:id`），统计卡与列表封面同步；新增 `api/admin/assets.php`（素材列表/搜索/类型/状态筛选 + 状态统计 + 上架/下架，写操作 `require_admin` + `admin_log`）与 `AdminAssetsView`，`/admin/artworks` 由旧作品管理改为「素材管理」；删除已无引用的 `AdminArtworksView.vue`、`api/artworks.ts`、`api/submissions.ts`；后台删除投稿时，未入库记录的物理文件一并清理（已入库素材只下架、保留文件）。`php -l` 全绿，type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 88.0% → **88.6%（124/140）**；构建 14.0s，部署 `.build-info` = `23:16 / 63d32a0`。浏览器回归（`test3`）：`/profile?tab=submissions` 空态与统计 0 正常；投稿后个人中心显示「1 审核中」+ 封面；后台通过后变「已通过」且「查看素材」指向 `/assets/:id`；`/admin/artworks` 显示共 3339 件、20 行、缩略图正常，对测试素材「下架」后前台 404、「上架」后恢复；删除已入库投稿后素材下架且文件保留；再投一稿并驳回后删除，投稿文件已从 `uploads/share/submissions/` 移除；测试素材与残留文件已清理（库内 3341 → 3339，投稿目录为空），相关页 console 0
  - [x] TS 收口（2026-11-14，`bbd9215`）：`HomeView` 转 `lang="ts"`（`HomeAsset` / `BannerPayload` / `MiniPage` 类型，轮播回调 `banner: unknown` 收窄后再取 `description`，`padNo` / `formatMonth` / `tickTime` 参数与返回值标注）；`ProfileView` 转 `lang="ts"`（`ProfileInfo` / `HistoryItem` / `SubRow` / `MsgType`，投稿列表 `AssetSubmission` 映射、筛选与统计强类型，`uploadAvatar` 空值守卫，`route.query` 先收窄为 string）；删除已无引用的 `CommentItem.vue`、`ShareCardModal.vue`。type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 88.6% → **89.9%（124/138）**；构建 24.0s，部署 `.build-info` = `12:34 / bbd9215`。浏览器回归：首页 hero / 本地时间 / 图版文案 / 最近 6 件素材（共 3232 件）/ 6 个小玩意入口正常、缩略图 480px 加载；个人中心登录后「我的投稿」空态与统计 0、「基本资料」邮箱回填、「浏览记录」tab 正常；两页 console 0
  - [x] 公开页面 TS 化（2026-11-14，`095d1da`）：`ConfessionView` / `MoodboardView` 用 `unknown` + 类型守卫解析接口数据；`FortuneView` / `LuckMeterView` 补抽签历史、题目与结果类型及 SSE delta 收窄；`RainView` 补场景联合类型与 `HTMLAudioElement`；`SecretView` 保留旧 localStorage 卡片仅有 `text` 的兼容行为；`UserPublicView` 用解析函数收窄作者、作品与小页面数据。type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 89.9% → **94.9%（131/138）**；本地构建成功，部署 `.build-info` = `14:04 / 095d1da`。浏览器回归：告白墙与心情板数据可见；每日一筒抽签及历史落盘、牌运五题结算、听雨切换与播放/暂停、隐藏页封存纪念卡均正常，相关请求 200、console 无应用错误；`/user/999999` 正确显示「用户不存在」且接口按预期 404。作者公开页成功分支因测试库无公开作者 / 已发布作品而未覆盖
  - [x] 游戏 / 麻将 / 后台页面 TS 化（2026-11-14，`1c43695`）：`games/SnakeGame`（`GameState` / `Direction` / `SnakeGameSnapshot`、`HTMLAudioElement`、帧回调参数标注）、`games/TetrisGame`（`PieceKey` / `Piece` / `BoardCell`、7-bag 取块空值守卫、`HTMLAudioElement`）、`GameCenterView`（服务端月度榜数据用 `unknown` + 解析函数收窄，`ServerBoard` 缓存结构）、`MahjongCountdownView`（预设时长与谐音梗轮换的类型、定时器 `number | null`）、`mahjong/MahjongLobbyView`（地区 / 房间类型 / 番型联合类型，stats / stats2 全部走解析函数，`MahjongInvite` 解析）、`admin/AdminDashboardView`（`DashboardData` 各区块接口、`StatKey` 约束 KPI 动画索引、ECharts formatter 参数标注）、`admin/AdminMahjongView`（房间 / 对局 / 玩家行类型、`FormInstance` / `FormRules`、错误文案统一提取）。type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），**TS 覆盖率 94.9% → 100%（138/138 = 91 个 `.vue` + 47 个 `.ts`，`.js` 为 0）**；构建 18.6s，部署 `.build-info` = `2026-11-14 15:12 / 1c43695`。浏览器回归：`/games` 5 款游戏 + 麻将卡、排行榜 6 个榜单（`leaderboard.php` 全 200，空数据态正常）、设置弹窗两个音量滑杆与清空按钮；`/games/snake` 画布 1117×1117 持续重绘、HUD 得分 / 长度 / 速度正常；`/games/tetris` 棋盘 381×763 逐帧变化、得分 0→10、下一个预览有图形；`/games/mahjong` 地区 5 卡、7 天周榜、30 天趋势与牌谱统计均渲染（非「暂不可用」）；`/extras/countdown` 预设 30 分钟 → `00:29:59`、写入 `stomach_clock_target`、谐音梗轮播；`/admin/dashboard` 6 项 KPI + 11 张图表全部绘制、邮件与 AI 区块含场景明细表、无 TDZ 报错；`/admin/mahjong` 概览 17/13/1/5/140、三个 tab 切换加载、重置豆子弹窗回填「测试用户3 (UID: 3)」后取消。以上页面 console 均无错误
  - [x] 端侧推理可行性评估（2026-11-14）：产出 `docs/audits/2026-11-14-ondevice-inference.md`，比对第三方端点 / 浏览器实时 / 构建期离线 / 服务端 ONNX / 现有 BM25 五种方案，结论是本期不立项（首访下载与移动端性能、需求侧无强诉求、前端判定不可信三条理由），二期只考虑构建期离线向量化，并给出 4 条可断言的重估条件与最小验证方案。本次为只读评估，未动 `package.json`、Vite 配置、`dist` 与任何 PHP 文件

- [ ] 邮箱验证 / 忘记密码链路的人工验收（`EMAIL_AUTH_CHECKLIST.md` 第 7 章，7.8 → 7.19）
  - 卡点：7.16 要等 SPF / DKIM / MX 生效，7.19 要观察 48 小时发信日志，属外部依赖 + 时间窗

## 下一步

1. 陆筒分享 W3 收尾：**测试站已全部跑通**（`/assets` 列表与详情、`/kb`、CMA 138 条、许可卡与下载链接均实测通过），按用户指示**生产暂缓**；后续动生产时再执行 `sql/2026_11_13_add_cleveland_source.sql`、发布 `crawler/sources/cleveland.php` 并跑一轮。`/kb` 译文落库仍需登录后人工验收（`SELECT ai_translation, ai_assisted FROM kb_entries WHERE id=1;`）；Openverse 已因 DNS 污染放弃、Smithsonian 因无媒体直链不接入，两份快照已写明结论（`docs/licenses/` 图源侧收口）
2. **CDN 证书收尾（时效项）**：生产站新证书（2027-01-17 到期）2026-11-12 已在阿里云控制台上传，待网络恢复后 SSH 探测边缘节点确认全覆盖 + 浏览器干净上下文复验 `https://luoteng.top/kb/1`；**test.luoteng.top 的 CDN 证书 2026-11-16 到期，需在阿里云控制台对 test 域名同样上传新证书**（证书文件在 `C:\Users\32327\Downloads\luoteng_cdn_cert\`，用完记得删 privkey.pem）；期间本机到阿里云系 IP（CDN 节点 / SSH 8.137.12.37:54088）曾全部超时，属本机链路故障非证书问题
3. 按 `EMAIL_AUTH_CHECKLIST.md` 逐条过 7.8–7.19：防枚举文案一致、重复邮箱拒绝、存量空邮箱用户绑定、观察者引导、375/414px 实测、DNS 三记录、48h 退信观察
4. 端侧推理（P1-3 嵌入 / P1-4 分类）：**评估已完成，结论是本期不立项**（`docs/audits/2026-11-14-ondevice-inference.md`）。线上实时端侧模型会带来数十 MB 级首访下载，与移动端 87 分目标冲突；P1-4 由「敏感词 + 云端 LLM 审核 + 人工」覆盖，端侧分类不提升可信度。二期若启动只走「构建期离线向量化」，重估条件见文档 §7
5. 渐进 TS：**2026-11-14 完成 100%（138/138）**，`frontend/src` 下 91 个 `.vue` 全部为 `lang="ts"`、47 个 `.ts`，`.js` 已清零；后续按 TS 规范维护，不再有批量迁移任务

## 已知坑

| 现象 | 原因 | 绕过方式 |
|---|---|---|
| 本地代理下 POST 全变 GET，接口莫名 401 | `VITE_API_PROXY_TARGET` 写成 `http://`，301 到 https 后浏览器把 POST 降级为 GET | 代理目标必须写 `https://` |
| `127.0.0.1:5173` 打不开，`localhost` 能开 | Windows 上 Node 把 localhost 解析成 `::1`，只绑 IPv6 | `vite.config.js` 已设 `server.host: true` |
| 本地登录后立刻掉登录态 | 代理透传了带 `Secure` 的 Set-Cookie，http 下浏览器丢弃 | dev 代理里剥掉 `Secure`（仅开发环境） |
| 麻将 `join_room` 500，连接一直"未在任何房间" | 长驻 WS 进程复用 `static $pdo`，MySQL `wait_timeout` 回收后 2006 gone away | `config.php` 的 `db()` 已探活重连；别自己 `new PDO` |
| 限流把所有人当同一个 IP，互相误伤 | 接 CDN 后 `REMOTE_ADDR` 是回源 IP | 一律 `client_ip()`（`lib/client_ip.php`），文件缺失时保持 off 模式 |
| 组件里拿 store 字段不更新，或 `undefined.push` | Pinia setup store 取属性是快照不是 ref | 用 `storeToRefs(store)` 再 `.value` |
| 本地 AI 流式接口卡死、整个后端排队 | Windows PHP 内置服务器不 fork，单进程被 SSE 长连接占满 | 必须走 `scripts/dev_api_pool.js`（`dev-up.ps1`），不要直接 `php -S` |
| AI 接口报"未配置密钥"但文件明明在 | `*.local.php` 属主是 root 或权限不对，PHP-FPM 读不到 | `www:www` + `640` |
| OCR worker 报"识别失败"但图片正常 | 用进程退出码当唯一判据，取值方式错了 | 已修为读真实失败原因；排查时先看日志正文，别看 exit code |
| SSE 接口返回 JSON 或直接 500 断流 | 已发出 `text/event-stream` 后仍有 `json_out()` / 输出缓冲 | 发送前 `ob_end_flush` 类处理，错误只走 `error` / `done` 帧 |
| `asset_files` 同档位文件可重复插入、唯一键不生效 | `uk_asset_variant` 含 `width`，MySQL 唯一索引对 NULL 不作比较 | 写文件时强制 `width` 非零；W2 若确认 SVG 无宽度，补 `MODIFY width INT NOT NULL DEFAULT 0` |
| 服务器 `/usr/bin/php` 跑 HTTP 自测全红 | 它是 PHP 8.3 且未启用 curl，与站点 php-fpm 不是同一安装 | 走 HTTP 的自测显式用 `/www/server/php/82/bin/php`；纯 PDO 脚本两者皆可 |
| Met 采集返回 404 / 空结果 | `/public/collection/v1/search` 已于 2026-10-01 下线 | 改用 `/public/collection/v1.1/search`，且 `offset + limit ≤ 10000` |
| 采集插库报 1064，错误指向 `cursor` 附近 | `cursor` 是 MySQL 8.0 保留字，SQL 里列名未加反引号 | `ingest_jobs` 相关 SQL 的列名一律用反引号包裹 |
| 采集报 `Call to undefined function mb_strtolower()` | 服务器 `/usr/bin/php` 8.3 未启用 mbstring，站点 php-fpm 8.2 才有 | 采集用 `/www/server/php/82/bin/php`；代码已加 `function_exists` 降级 |
| IconPark 落盘 SVG 是半截、含 `' + '` 或 `props.xxx` | npm 包 ES 模块里 SVG 是字符串拼接，带 `props.size` 等占位 | 抽 `<svg>` 后先替换 props 默认值，再删 `' + '` 连接符 |
| IconPark 的 SVG 写到 `/tmp/uploads` 而非站点目录 | 适配器在 `crawler/sources/`，到项目根是 2 层却写了 3 层 | 用 `dirname(__DIR__, 2)` |
| Poly Haven 取文件时键名对不上 | `files` 树里纹理是 `Diffuse`（大写），HDRI 是 `hdri`（小写）；分辨率分 1k/2k/4k/8k | 按类型分别取路径并逐级回退，不要用统一键名 |
| Poly Haven 的 `type` 含义不明 | 0 = HDRI、1 = 纹理、2 = 模型（实测） | 模型暂不接，遇 type=2 记 `unsupported_type` |
| 新页面在深色主题下浅底浅字 | 样式写死 `#fff`/`#fafafa` 背景，文字继承暗色主题的浅色 `--text`，对比度低至 1.17:1 | 素材相关页面一律用 `var(--surface)/var(--text)/var(--text-dim)/var(--text-3)/var(--line)`，禁止写死浅色 |
| 发版后访客仍看到旧样式 | `index.html` 响应只有 `ETag`/`Last-Modified`，没有 `Cache-Control`，浏览器缓存旧 HTML 引用旧 CSS | 发版后需硬刷新；后续给 HTML 加 `Cache-Control: no-cache` |
| `/assets` 路由打不开（301 到目录） | 构建产物目录默认叫 `dist/assets`，nginx `try_files $uri $uri/` 先把 `/assets` 301 到物理目录 | `vite.config.js` 的 `assetsDir` 已改为 `static`，勿改回 |
| Smithsonian Open Access 取不到图 | API 的 search / content 都不返回 `online_media`；记录页 403；`/media/{id}` 404；只有 `online_media_type` 标记与 `guid` | 素材库不接 Smithsonian；若以后拿到 `idsId` 再评估 IIIF |
| Wikimedia Commons 在服务器完全不通 | DNS 解析到 IPv6，IPv6 超时、强制 IPv4 也超时 | 需要图源时改用 NASA / Poly Haven / Met；Commons 相关方案作废 |
| 采集限速一直是 1 req/s | `http_get()` 内部无参调用 `crawler_throttle()`，只读全局 `req_per_sec`，没读 `sources.rate_per_sec` | 已加 `crawler_set_rate()`，`run.php` 在加载源后按其 `rate_per_sec` 设置 |
| NASA 部分直链含空格 | 少数 `nasa_id` 自带空格（如 `Moon to Mars ...`），直链原样带空格 | 适配器统一替换为 `%20`，历史数据已回填 |
| 新表 `license_code` 默认值查不到许可 | 凭印象写成 `'cc-by-4.0'`，而 `licenses.code` 实际是 `cc0` / `pd` / `by` / `by-sa` / `by-nc` / `by-nd` / `apache-2` / `custom` / `mixed` / `unknown` | 写任何 `license_code` 前先查 `licenses` 表；CC BY 4.0 对应 `by` |
| 调 `json_error()` 报参数过多 / 文案错位 | 该函数签名是 `json_error($message, $data, $code)`，不是 `($code, $message, ...)` | 只传 3 个参数，第一个就是给人看的文案 |
| AI 长文翻译被截断在半句话 | `ai-proxy.php` 的 `ai_proxy_max_tokens()` 未登记新场景 → 落 `generic` 默认 500 tokens | 新增长文本场景必须同时改 `ai_usage_scenes()` 白名单与 `ai_proxy_max_tokens()` 额度 |
| `sql/` 脚本用 mysql CLI 执行报 errno 1064 | seed 的 content 正文里有未转义 ASCII 单引号（如 `str_replace(' ', ...)`），提前闭合字符串；参数绑定写入不触发，所以测试库看不出问题 | 正文里的单引号一律写 `\'`；执行前可用"去转义后引号数是否为偶数"快速自检 |
| 重跑 seed 脚本把列表顺序打乱 | `ON DUPLICATE KEY UPDATE` 里带 `published_at=VALUES(...)` + `NOW()`，行数不变但发布时间被推后 | seed 的更新列不要包含 `published_at`（`status=VALUES(...)` 同理会覆盖人工下架，按需保留） |
| 生产 404 时 JSON 被换成 nginx 的 404 页 | 站点级 `error_page 404 /404.html` + 全局 `fastcgi_intercept_errors on`，PHP 的 404 响应体被拦截替换，而 dist 无 404.html | 已注释该行并 reload（`nginx -t` 通过）。**属面板管理的配置，面板重写站点配置可能覆盖，改完要复查** |
| 写接口把 `action` 放进 body 后静默失效 | `api/kb.php` 读 `$_GET['action']`（与 feedback/changelog 等既有接口一致），body 里的 action 会被忽略，请求退化成普通列表 GET 语义 | 调用时 action 必须挂在 URL query：`POST /api/kb.php?action=save_translation` |
| 以为 push 到 gitee 就会上生产 | 双远端：`origin` = `luoteng-site-test`（测试站 webhook），`prod` = `luoteng-site`（生产站）；README/PRODUCTION_SETUP 里写的是 prod | 上线必须显式 `git push prod master`，或从生产目录 `git push origin`（该目录 origin 指向 luoteng-site）；部署产物路径是 `frontend/dist`，不是站点根 `dist` |
| 给应用账号只授 DML 后 AI 接口 / 后台报 500 | 运行时有 4 处惰性 DDL：`ai_usage_lib.php` 建 `ai_usage`、`admin/extra_pages.php` 建表+改列、`admin/taxonomy.php` 与 `admin/artworks.php` 给 artworks 加列、`ws/MessageHandler.php` 建表；`CREATE TABLE IF NOT EXISTS` 即使表已存在也要 CREATE 权限 | app 账号必须含 CREATE/ALTER；彻底解法是把这些 DDL 移进 `sql/` 脚本后再收回权限 |
| Openverse 本站完全不通 | DNS 被污染到 Facebook 地址段（本机 `128.242.250.157`、服务器 `2a03:2880:f131:83:face:b00c:0:25de`），`openverse.org` / `api.openverse.org` 一律 20s 超时 | 不要当源站故障排查；图源改用 CMA / NASA / Poly Haven / Met |
| 采集在 `limit` 小于页大小时原地打转 | 游标只记页起点（`skip:0`），下一轮又拉同一页，且全部被幂等预检跳过，`last_cursor` 永不前进 | CMA 用条目级游标 `skip:{页起点+页内序号}`；恢复时重读最后一条，靠幂等跳过，避免崩溃漏条 |
| CMA 不传 `limit` 会一次返回 1000 条 | 官方默认返回最大值 1000（不是常见默认 25） | 适配器固定 `limit=100` 显式分页 |
| 误以为 CMA 整库图片都是 CC0 | 数据集整库 CC0，但只有 `share_license_status=CC0` 的作品图是 CC0，另有 `Copyrighted` / `Other` | 列表用 `cc0=1&has_image=1`，`normalize` 里再按 `share_license_status` 二次判定 |
| `mysqldump --routines` 用普通账号报权限不足 | MySQL 8.0.13 没有 `SHOW_ROUTINE`（8.0.20 才有），导出 routines 需**全局** SELECT（可读 `mysql.user` 密码哈希） | 库内 routines/events 为 0 时直接去掉 `--routines`；否则只能保留 root 或给全局 SELECT |
| 换 `db_config.php` 后 Web 立刻报错 | 中间状态「配置已改、账号未建好」会让全站 500；opcache 还有约 2 秒重校验延迟 | 顺序必须是「先建账号并用新凭据实测 → 再改配置 → 改完立即复验」，并保留 `/root/db_config.php.bak.*` 一键回滚 |
| WS（麻将）进程仍按旧凭据连库 | 长驻进程在启动时加载配置，改 `db_config.php` 不会热更新已建立的连接 | 改动后需重启 WS 进程才会用新账号；本次已验证 app 有 CREATE 权限，重启不会因惰性建表失败 |
| 误判 `config/db_config.php` 的 640 被重置 | 站点根目录另有一个 8 月遗留的游离 `db_config.php`（644、零引用、未进 git、含 root 明文），`ls` 时容易看错对象 | 游离件已删除；`config/db_config.php` 实际一直是 640；`deploy-worker.sh` 无 chmod/chown，不存在定时重置 |
| 知识库列表「看不到分页 / 条数」 | `KbListView` 的分页是 `v-if="totalPages > 1"`，条目不足 12 条时本就隐藏，且组件不展示总数文案 | 验收分页要用超过一页的数据，或直接看接口 `total`；不要据此判「分页坏了」 |
| `.js` 改名 `.ts` 后构建报模块找不到 | 引用处写了显式后缀（如 `@/api/kb.js`），改名后文件已不存在 | 与既有 `.ts` 模块一致改成无扩展名导入；改名先 `grep` 全部引用，别只改文件本身 |
| 推了代码、测试站页面却没变 | `frontend/dist` 不入库，服务器也**不构建**前端；webhook 只同步源码，旧 dist 会一直留着 | 本地 `npm run build` 后上传 dist（`deploy/publish-frontend.sh --site=test --apply`，或 tar + scp）；用线上 `frontend/dist/.build-info` 核对实际构建的提交，别只看 git HEAD |
| TS 迁移后突然多出 `'e' is defined but never used` 警告 | JS 文件里 `catch (e)` 不触发该规则，转成 `.ts` 后 `@typescript-eslint/no-unused-vars` 会逐条报 | 改成可选 catch 绑定 `catch {`；确实要用错误对象时才保留 `(e)` 并读取它 |
| 后台报 `Cannot access '_' before initialization` | 同一作用域内先引用外层同名 reactive，后面又 `const data = ...` 遮蔽，前面的引用命中 TDZ；压缩后变量名会变成 `_`，很难认 | 局部变量不要与外层 `data` / `props` 同名；按报错 chunk 的字节偏移回源码定位（`head -c N \| tail -c M`） |
| TS 里写 `const o: RequestInit = ...` 被 lint 报 `'RequestInit' is not defined` | `no-undef` 不识别 TS 的 DOM 类型名（`vue-tsc` 本身是通过的） | 用内联结构化类型代替（如显式列出 `method/credentials/headers/body`），不要为此关闭 `no-undef` |
| 流式译文只剩最后 1–2 个字 | `onDelta` 把分片直接赋值（`x = text`）而不是累加，每帧覆盖前文；KB 场景还会把截断文本存进库 | 一律 `x += text`，并在 `done` 后用 `result.text` 收口；流式消费方都要按这个模式写 |
| 画布整块空白但控制台无报错 | `<script setup lang="ts">` 下模板的字符串 `ref="canvasRef"` 不被 `vue-tsc` 计入使用，`canvasRef` 会被判 unused；一旦从解构里删掉，就再没人回写 composable 的 Ref，`init()` 直接返回 false | 画布用函数 ref（`:ref="bindCanvas"`）显式 `canvasRef.value = el`；遇到「渲染无输出但零报错」先查 ref 绑定，别只看 console |
| 测试站 `/gallery` 显示「暂无作品」 | 测试库 `artworks` 中 `status='published'` 为 0 条（接口 200 且 `ok:true`），属数据为空而非接口故障 | 要验证作品列表需先导入已发布作品；不要把空态当成前端回归 |
| 公网 HTTPS 打不开、浏览器报证书错误 | CDN 节点证书与源站证书是两套：源站 LE 证书有效期到 2027-01-17，但 **CDN 上那张 `CN=www.luoteng.top` 于 2026-11-10 过期** | 需在 CDN 控制台重新签发/上传证书；排查时分别用 `openssl s_client -connect 127.0.0.1:443` 与 CDN IP 对比 `-dates` |
| 改了 `NavBar.vue` 默认导航却看不到新入口 | 前台导航以 `nav_items.json` 为准（`api/nav.php` 读取，后台「导航管理」写它），默认数组只在接口失败时兜底 | 新增入口要改 `nav_items.json`（或在后台导航管理里加），不是只改前端默认值 |
| 页面已更新但访客仍看到旧路由/404 页 | SPA 的 `index.html` 与实际 chunk 都可能被浏览器缓存，旧 JS 里没有新路由 → 渲染 NotFound | 先硬刷新；用干净浏览器上下文复验（无缓存）再判断是代码问题还是缓存问题 |
| TS 化后模板报 `aria-pressed` 类型不对 | 写成静态属性 `aria-pressed="mode === 'x'"` 时整串是字符串常量，`lang="ts"` 下按字面量类型校验，且无障碍树里值恒为真 | 布尔型 aria 属性一律用 `:aria-pressed="..."` 绑定 |
| TS 化后 `import QRCode from 'qrcode'` 报「找不到声明文件」 | `qrcode` 不带 d.ts，也未装 `@types/qrcode` | 在 `env.d.ts`（全局脚本文件）里 `declare module 'qrcode'` 补最小声明；勿在 `export {}` 的模块文件里写，否则会被当成模块增强 |
| 类型签名里的参数名被 lint 判「未使用」 | `fn: (x: number, y: number) => void` 的参数名只是类型占位，但 `no-unused-vars` 仍按变量统计 | 类型位置的占位参数一律写 `_x` / `_y`；TS 文件里 `catch (e)` 不使用时同理改可选绑定 |
| ssh 远程脚本里的 `$(date +%s)` 被本机展开 | 双引号包 ssh 命令时 PowerShell 先解析 `$()`，远程收到空值，`mv dist dist.bak.` 失败并可能半途中断 | 远程脚本整体用单引号包裹；失败后先 `ls -ld dist` 确认产物未被破坏再重跑 |

## 决策记录

- 不用 PHP 框架 / ORM：2C2G + 2 人团队，框架带来的运维成本大于收益
- 表变更只走 `sql/` 脚本：双站 + 无迁移工具，手改线上必冲突
- 前台不引 Element Plus：控首屏体积（移动端 Lighthouse 74 → 87）
- `dist` 本地构建后上传：线上构建会 OOM
- AI 用量只记指标不落正文：合规成本最低，也避免隐私风险
- 双远端（test / prod）分轨发布：测试站故障不污染生产
- 数据库账号拆分：Web 用 `luoteng_app`（扩权版，含 CREATE/ALTER 以支撑运行时惰性 DDL），root 只留在 `/root` 下；备份脚本继续用同一份 app 配置（已去掉 `--routines`）。后续若把运行时 DDL 全挪进 `sql/` 脚本，可收回 CREATE/ALTER 回到纯 DML

## 暂缓事项

- 端侧模型推理（P1-3 / P1-4）：已评估，本期不立项，重估条件见 `docs/audits/2026-11-14-ondevice-inference.md`
- 访问 / 操作 / 邮件日志的自动清理：`/privacy` 明确写"无计划任务，后台手动触发"，加任务就得同步改文案
- 任何移动端 App / 小程序形态
