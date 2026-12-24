# STATE.md — 当前状态

> 会话间的记忆。只写"现在是什么样"，不写流水账（历史看 `git log`）。
> 每次收尾必须更新；连续两次不更新，这套机制就失效了。
> 本文只记状态与决策，不含服务器地址、凭据、面板路径。

_最后更新：2026-12-24　全站当前功能文案与素材入口 `7ae673e` 已同步 origin / prod / GitHub 并发布生产；生产导航、图版、站点配置、小筒 Prompt / FAQ 与新前端均已生效，首页及后台登录页浏览器验收通过_

## 当前目标

站点已上线并完成省赛材料递交，W1–W11 已发布到生产（`df52490` / 文档 `84d3bba`），生产素材库已从测试库同步 3232 条；主域已于 2026-11-17 切换为 `www.luoteng.top`（apex 301 到 www）。邮箱验证链路 7.8–7.19 已全部验收（含 SPF / DKIM / DMARC / MX）。2026-11-16 已把极光视觉、全字段 AI 翻译、KB 扩容、素材题材标签、双库聚合搜索、首页「今日可商用推荐 / 知识库与许可」、素材库「比例筛选 + 无限滚动」、后台「采集源管理 / 采集任务 / 许可字典」与「我的收藏」极光布局发布到生产（`24bb15e`）。

## 已完成

- [x] **2026-12-24 前台、后台与小筒当前功能文案统一（已提交 `7ae673e`，已发布生产）**
  - 前台首页、素材库、助手、悬浮小筒、页脚、隐私页称呼与 SEO 统一为「开放素材 / 许可知识 / 小筒素材与许可助手」；后台统一为「陆筒运营后台、筒长助手、首页图版、导出额度授权、邮件发送记录」，公告状态改为「启用 / 停用」，统计口径改标「关闭率」。权限键、路由、工具名、FAQ 下标、SSE 与数据库契约均未改。
  - 小筒 Prompt / FAQ、站点摘要与 RAG 当前语料移除「AI 导览 / 作品集 / `/gallery`」旧口径；RAG 素材详情使用 `/assets/:id`，兼容重定向、内部历史名称、测试夹具与历史更新日志保留。
  - 生产仅更新当前有效动态配置：素材库导航 `/gallery` → `/assets`，4 张启用图版旧详情路径统一为 `/assets`，修正上海夜景副标题，并更新 SEO 关键词、描述和页脚标语；三份 JSON 均已备份并经公开接口读取复核。生产当前无启用公告，未新增或修改公告及历史记录。
  - 远程与生产发布：28 个任务文件单独提交为 `7ae673e`，其他工作区改动与当时未完成的 STATE 均未混入；三个远程 `master` 均普通推送成功。生产仓库仅快进，相关 PHP 语法通过，小筒 FAQ 与 `/assets` 映射经 CLI 验证，站点摘要及 RAG 缓存已刷新。
  - 前端从 `7ae673e` 独立干净工作树执行 `npm ci` 与构建，压缩包 SHA-256 校验一致后切换，旧 dist 回滚版本保留。公网根路径已加载新入口 `index-DPDl3UR4.js`；浏览器验收首页新主标题与 `/assets` 导航、后台登录页「运营后台登录」均通过，两页控制台无错误。公告接口仍为空，动态配置未被覆盖。
  - `npm run type-check`、`npm run lint`、`npm run build` 通过（仅既有混合导入与 chunk 告警）；相关 PHP 语法通过；`ai_contract_selftest` 83 项、`rag_inject_selftest` 41 项、`rag_selftest` 165 项全部通过。`sse_stream_selftest` 通过 126 项、失败 9 项，均为既有 ChatBot 样式 / 动效类名断言；本批 ChatBot diff 仅文案，未改样式结构。仓库全量 `git diff --check` 另受既有 `api/mj/gameAction.php` 行尾空格影响，本批文件单独 `git diff --check` 通过。

- [x] **2026-12-24 小筒 Agent 主动求解 Prompt（已发布生产）**
  - 仅调整 `api/agent/agent_run.php` 的规划与答案 Prompt；文件内原有的 Origin 校验改动保持不动，未改工具、SSE 契约或数据库。
  - 规划器补齐素材类型枚举；用户问素材类型 / 分类 / 格式时至少规划一次 `search_assets(q='')`，宽泛问题使用互补检索，不再把「素材类型说明」作为唯一知识库查询。
  - 答案器删除「工具结果没有就直接说无覆盖」的旧规则，要求先综合所有结果给出最大程度可确认答案；允许对结果计数、去重、归纳、比较与直接计算，样本不得冒充全站总量，未提供的数值、分类与许可结论仍不得编造。
  - 信息不全时采用「已确认 / 尚未确认」的部分答案结构，下一步建议不得成为正文主体；正文不再机械要求固定 3–6 条要点。
  - `php -l api/agent/agent_run.php` 通过；主动求解与许可边界静态断言全部通过。`php scripts/agent_run_smoke.php` 在临时 PHP 配置与合法 Origin 下 13/13 通过，全程禁用上游密钥、零付费；额外子进程测试记录已清理。
  - 生产服务器已安全快进至 `576af92`，文件语法通过。真实生产问题「本站目前有哪些素材类型？」返回 HTTP 200，执行 3 次 `search_assets` 与 1 次 `search_kb`，`fallback=false`、`plan_cache_hit=false`，成本 ¥0.0032。
  - 答案先给出已确认的全景 / 场景图片与图标两类及许可示例，再说明插画检索为 0 不能代表全站没有；知识库无覆盖不再导致整段停答。完整分类清单仍需要专用聚合查询才能无样本限制地列出。

- [x] **2026-12-24 批次 13–17 生产发布（前端 `85d9046`）**
  - 独立发布 `c55b949`（图片自适应）、`81fd19e`（来源短名）、`82f9e0a`（无需署名徽章）、`a31ce79`（移动搜索与浮球）、`4a6c35b`（知识条目许可权重）；生产验收补充 `85d9046`，仅给知识标题增加 `overflow-wrap: anywhere`。
  - 首次生产 375px 验收发现根节点 `scrollWidth=436`：新中文标题受既有 `word-break: keep-all` 影响不能断行；修复后 `innerWidth/clientWidth/scrollWidth` 均为 375，所有知识标题 `scrollWidth=clientWidth`。830 与 1440 的内容宽度亦均与滚动宽度一致。
  - 五个批次生产验收通过：轮播与详情图保持自然比例；素材库前 9 张显示 Cleveland 短名并保留全称；可商用为 free、无需署名为 noattr；375px 短占位与 60×60 浮球生效；首页展示署名格式、合理使用、CC BY 且公开总数为 242。
  - 两次发布均从指定提交干净构建，入口文件与源站哈希一致，上传包 SHA-256 校验一致，生产远端与服务器安全快进；前端原子切换并保留回滚版本，首页、详情和入口 JS 均返回 200，控制台 error/warn 为 0。
  - ESA `https://www.luoteng.top/` 目录刷新分别于 17:03:25 与 17:11:06 完成，进度均为 100%。

- [x] **2026-12-24 首页知识条目按许可权重排序（批次 17，已发布生产）**
  - 仅改 `HomeView.vue`，未改接口契约或既有 API 工作区改动：并发获取全量 1 条用于公开总数、`q=许可` 的 12 条候选用于首页展示；非论文 tutorial / faq / case 优先，普通许可知识其次，论文最后，同组按 `published_at` 与 id 倒序。
  - 数据核对：公开列表接口仅支持 `published_at` 排序，最近 24 条为同批入库且全部带「论文」标签，直接重排最新 3 条无法修复；`q=许可` 能召回合理使用、CC BY、署名格式等业务条目。
  - 修改后首页依次露出「署名怎么写才合格：四种常见格式」「合理使用不是免费通行证：和开放许可的区别」「CC BY 是什么：署名到底要写到什么程度」，公开总数仍为 242；进入 `/kb/12` 后正文包含署名、引用与许可说明且无论文标签，控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`、仓库根目录 `node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有构建告警）；`HomeView.vue` 的 `git diff --check` 干净，提交前评审未发现问题。

- [x] **2026-12-24 窄屏搜索占位与浮球拖动边界（批次 16，已发布生产）**
  - 仅改 `GlobalSearchBox.vue` 与 `ChatBot.vue`：搜索框在 ≤480px 使用「搜素材或知识…」，通过 `matchMedia.change` 响应视口变化并在卸载时移除监听；≤639px 的实际按钮 `.chat-pet` 缩为 60×60、默认透明度 0.92，按压为 1。
  - `clampFab` 改为读取按钮实际渲染尺寸与容器 right / bottom，兼容窄屏底部 tab 和安全区，不再假设桌面 20px 锚点；拖动、位置记忆及聊天逻辑未改。
  - 修改前 375px 输入框可用文字宽度 207px、占位文本约 264px，浮球仍为 76×74，旧上边界可拖出视口；修改后短占位完整可读，浮球及容器均为 60×60。
  - 真实组件指针处理器依次拖至左上、右上、左下、右下：左 / 上最小间距均为 20px，右下保持实际 14 / 76px 锚点，四角均未越界且未误开面板；375px 面板完整落在视口内，扩至 1440px 后长占位与 76×74 浮球即时恢复，控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`、仓库根目录 `node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有构建告警）；两个目标文件 `git diff --check` 干净，提交前评审未发现问题。

- [x] **2026-12-24 无需署名徽章中性态（批次 15，已发布生产）**
  - 仅改 `main.css`、`LicenseBadge.vue` 与 `AssetDetailView.vue`：新增明暗主题 `--lic-noattr` / `--lic-noattr-bg`，`LicenseType` 增加 `noattr` 及默认文案、样式；详情页「无需署名」由 `public` 改用 `noattr`。
  - `public` 仍只用于「公共领域」，其变量、浅色对比度覆盖及素材卡 `pd → public` 映射均未改。
  - 修改前暗色详情「无需署名」与公共领域同为 `rgb(96, 165, 250)` 蓝色；修改后可商用保持绿色，无需署名在暗色为 `rgb(154, 166, 192)`、浅色为 `rgb(86, 96, 115)`，与公共领域明确区分。
  - 以徽章前景色和主题 `--surface` 上的合成背景计算，暗色对比度 6.21:1、浅色 5.51:1，均高于 4.5:1；控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`、仓库根目录 `node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有构建告警）；三个目标文件 `git diff --check` 干净，`git grep noattr` 确认类型、样式、变量和调用闭环，提交前评审未发现问题。

- [x] **2026-12-24 素材卡来源短名映射（批次 14，已发布生产）**
  - 仅改 `AssetCard.vue`：新增 `sourceShort`，Cleveland / The Met / IconPark 使用短名，其余来源超过 14 字时截断并加省略号；`metaText` 改用短名，完整 `props.source` 保留在 meta 的 `title`。
  - 修改前素材库连续卡片重复显示 `Cleveland Museum of Art Open Access · 2026.11`，可见宽度约 154px、文字实际宽度 272px 且无悬停全称；修改后前 9 张均为 `Cleveland · 2026.11`，`title` 均为完整来源，文字全部在卡片内完整显示。
  - 首页 6 张复用卡正确显示 Cleveland / Poly Haven，1440px 与 375px 均无横向溢出，控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`、仓库根目录 `node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有动态导入/chunk 告警）；`AssetCard.vue` 的 `git diff --check` 干净，提交前评审未发现问题。

- [x] **2026-12-24 图版与详情页图片按比例自适应（批次 13，已发布生产）**
  - 仅改 `BannerCarousel.vue` 与 `AssetDetailView.vue` 的 CSS：规格旧类名映射到实际 `.banner-slide` / `.detail__media`；图版柔性居中并以 `--glass-bg-soft` 承接画框，图片按自然比例限制宽高，详情媒体框不再被网格同行拉伸，桌面图片最大高度改为 72vh。
  - 未改模板、脚本、懒加载、`srcset` 或后台 `fit` 数据；保留窄屏详情现有响应式高度约束。
  - 修改前固定图版内荷花原图 675×1191、富士山 720×900，图片元素均为 740×416，深色背景留下大块空区；详情图片约 541px 高而容器被拉伸至 946px。修改后三档图片元素比例与原图一致且完整落在容器内，1440px 竖图详情为 346×648，媒体框垂直空余仅双边框约 1.3px。
  - 荷花、上海夜景、富士山逐张验收通过，左右箭头 0→1→0 与 4.5 秒自动切换 0→1 正常；1440 / 830 / 375px 均无横向溢出，控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`、仓库根目录 `node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有动态导入/chunk 告警）；两个目标文件 `git diff --check` 干净，提交前评审未发现问题。

- [x] **2026-12-24 助手页空状态撑满视口与输入框贴底（批次 12，已发布生产）**
  - 仅改 `AssistantView.vue` 的 9 行 CSS：根容器按现有 `--nav-h` 设置 `100dvh` 最小高度，移动端再减底部 tab 高度；中间列与正文包裹层承接剩余高度，主列拉伸，composer 增加 `margin-top: auto`，保留原 `sticky` 与安全区规则。
  - 修改前 1440×900、830×1400 的输入区下方分别空出约 244 / 758px，375×812 距底部 tab 约 101px；修改后桌面仅保留原有约 27 / 35px 页面内边距，移动端距 tab 约 24px，三档均无横向溢出。
  - 浏览器临时消息节点验证：375px 下 1 至 8 轮对话及 1440px 下 1 至 12 条消息增长后，正文进入内部滚动，输入区保持贴底且不上移；控制台 error/warn 为 0，未调用助手接口或写入会话。
  - 最终 `npm run type-check`、`npm run lint`、仓库根目录 `node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有动态导入/chunk 告警）；`AssistantView.vue` 的 `git diff --check` 干净，提交前评审未发现问题。
  - 生产发布：`prod/master` 与生产服务器均安全快进至 `e1dd92c`；从该提交的临时干净工作树构建，发布包 SHA-256 校验一致后完成前端备份切换，ESA 全站缓存刷新返回 `successResponse=true`。
  - 生产验收：公网加载新入口 `index-D4wVz9jO.js` 与助手 chunk；首页 1440 / 830 / 375px 分别为 5 / 3 / 1 列，旧结构为 0，知识库对齐生效；助手页三档贴底、无横向溢出，375px 控制台 error/warn 为 0。

- [x] **2026-12-24 首页知识库卡片按内容高度对齐（批次 11，已发布生产）**
  - 仅改 `HomeView.vue` 一行：`.mini-grid` 新增 `align-items: start`，采用施工首选方案，不截断标题，不新增 `title` 属性，不改卡片模板、数据或其他页面。
  - 修改前同一浏览器断言失败：1440px 下 `alignItems=normal`，短卡尾部被同行撑出最多 81px 空白；修改后 1440 / 830 / 375px 的 `maxTrailingSpace` 均为 0，当前 5 张卡完整显示标题，无页面横向溢出。
  - 830px 实际悬停长标题卡后 `background-size` 从 `0% 1px` 过渡为 `100% 1px`，`:hover` 命中且标题未截断；375px 控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`、`node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有动态导入/chunk 告警）；`HomeView.vue` 的 `git diff --check` 干净，提交前评审未发现问题。

- [x] **2026-12-24 首页素材库块换卡片网格（批次 10，已发布生产）**
  - 仅改 `HomeView.vue`：首页「素材库」最近 6 件复用 `AssetCard`，沿用 `cardThumb` 图片兜底、`mapLicenseTypes` 许可徽章及来源/日期元信息，与主视觉和今日推荐保持同构；末尾保留「更多素材」入口。
  - 删除旧 `.works__cols`、`.work` / `.work__*` 模板及桌面、响应式、hover、reduced-motion 残留，`useScrollRevealGroup` 选择器改为 `.asset-card`；未改 API、数据库、依赖或其他页面。
  - 最终 `npm run type-check`、`npm run lint`、`node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有动态导入/chunk 告警）；`HomeView.vue` 的 `git diff --check` 干净。
  - Chrome DevTools 实测：1440px 为 5 列、830px 为 3 列、真实设备模拟 375×812 为单列；三档均保留 6 张素材卡与 6 个许可徽章，旧结构为 0，图片全部加载，「更多素材」指向 `/assets`，无页面横向溢出；375px 控制台 error/warn 为 0。

- [x] **2026-12-24 首页主视觉与今日推荐改用风景照片（已提交 `0c8924e`，已发布生产）**
  - 仅改 `HomeView.vue`：主视觉由全类型最新素材改为 `kind=photo&topic=landscape` 最近 6 件；今日推荐在同一风景照片范围内保留 `commercial=1&sort=quality` 与本地自然日分页轮换，不写死图片，不改 API 或数据库。
  - 主视觉额外并行请求一次全站 `limit=1` 列表，只取公开素材总数，避免筛选后的 54 件覆盖首页全站统计；素材详情链接、许可徽标与来源信息均保留。
  - 生产只读数据：照片 590 件，风景照片 54 件；当日推荐第 4/9 页为 `Landscape with great pine / Birds / Pavilions and Cranes / Streams and Mountains Without End / Spring Festival on the River / Dragon and Landscape`，均为 Met 真实图片。
  - Chrome DevTools 桌面实测主视觉与推荐已替换为山水画，无船/盾牌/眼睛/链接图标或面具，控制台无错误；真实设备模拟 `375×812` 下 `innerWidth/clientWidth/scrollWidth=375`，6 张推荐图完整，横向列表滚到末项后懒加载图 `naturalWidth=600`，首页全站计数 3231。
  - 最终 `npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build` 均退出 0（仅既有动态导入/chunk 告警）；文件 `git diff --check` 干净。

- [x] **2026-12-24 小筒原五官恢复与动画保留（已提交 `8d9f39a`，已发布生产）**
  - 仅改 `XiaotongMascot.vue`：恢复两个纯白椭圆眼（rx 3.8 / ry 4.8）与原来的单条弧线微笑，彻底移除瞳孔、眼睛高光、新增腮红和舌头，身体、侧角、头顶小叶和光环造型不变。
  - 保留并调整为不改变五官设计的 5 项动画：整体 4.2 秒轻浮动、6 秒眨眼、3.6 秒小叶轻摆、4.2 秒光环呼吸、3.2 秒亮点闪烁；`prefers-reduced-motion: reduce` 下全部停止。
  - 浏览器实测：悬浮球 pupil/glint/blush/tongue 均为 0，白眼 2 个、原弧线嘴 1 个，5 项动画均为 running；聊天面板头像使用同一组件，实际打开与关闭正常，无残留 UI。
  - 最终 `npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（23.96s，仅既有动态导入/chunk 告警）均退出 0；组件 `git diff --check` 干净。

- [x] **2026-12-24 小筒灵动表情（已提交 `f4fd2e4`，已发布生产）**
  - 仅改 `XiaotongMascot.vue`，保留紫色团子外形与三处组件复用：眼睛加入瞳孔和高光，两侧增加淡腮红，嘴部改为带小舌头的张嘴笑。
  - 新增 6 秒眨眼、8 秒视线轻移和 6 秒微笑回弹；`prefers-reduced-motion: reduce` 下全部停止，不动聊天交互、拖动、API 或依赖。
  - 浏览器实测悬浮球动画运行，点击可打开聊天且头像结构一致，关闭后页面与悬浮球正常；助手页头像包含瞳孔、高光、腮红和张嘴笑，布局结构未改。
  - 最终 `npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（25.71s，仅既有动态导入/chunk 告警）均退出 0；组件 `git diff --check` 干净。

- [x] **2026-12-23 紫色发光小筒重绘（已提交 `4a7e536`，已发布生产）**
  - 按用户参考图将 `XiaotongMascot.vue` 重绘为紫色渐变团子：四片侧角、三片头顶小叶、白色圆眼与微笑、柔光及外圈细光环；颜色全部由 accent/accent2 与白色混色派生，不写死十六进制或 rgba。
  - 助手页页头、右下角悬浮球、聊天面板头像统一复用该组件；`ChatBot.vue` 移除重复的徽章 SVG 与筒字跟随逻辑，保留整体探头、拖动、位置记忆、状态动画和聊天交互，`AssistantView.vue` 仅调整头像容器，空状态仍不显示大型形象。
  - Chrome DevTools MCP（dev `127.0.0.1:5197`，reduced-motion）：375×812 悬浮球 76×74px，身体/侧角/小叶/双眼/光环分别为 1/4/3/2/1 个，聊天头像 34px 且结构一致；助手页头像 56px、旧筒字 0 个、大形象 0 个，快捷提问与输入区无重叠。768×1024 与 1440×900 均无横向溢出，聊天面板实际打开和关闭正常，控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（20.68s，仅既有动态导入/chunk 告警）均退出 0；三文件 `git diff --check` 干净。

- [x] **2026-12-23 全站悬浮小筒与聊天头像徽章修正（已提交 `6f02014`，已发布生产）**
  - 仅改 `ChatBot.vue`：右下角悬浮球与聊天面板头像统一为圆角方形、accent 描边的「筒」字徽章，删除原黑煤球的眼睛、嘴巴、腮红和符号样式；不改拖动、位置记忆、点击开关、聊天 API 或依赖。
  - Chrome DevTools MCP（dev `127.0.0.1:5197`，reduced-motion）：768×1024 悬浮徽章为 88 视图单位的圆角矩形，实测 55.73×55.73px，旧面部元素 0 个；实际点击后面板正常打开，头像同为「筒」字徽章。375×812 面板宽 329.28px、left 31.72 / right 361，无横向溢出，关闭后面板正常退出，控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（18.01s，仅既有动态导入/chunk 告警）均退出 0；`ChatBot.vue` 的 `git diff --check` 干净。

- [x] **2026-12-23 小筒 UI 徽章修正（已提交 `39702af`，已发布生产）**
  - 在用户提供的黑色小筒与此前 UI 图之间确认后者才是目标效果：页头沿用圆角方形外框，内部改为 accent 混色的 SVG「筒」字；不再使用触角团子或黑色圆球形象。
  - 按用户选择移除空状态大型小筒及其桌面/移动尺寸样式，保留标题、说明、三列能力卡与快捷提问；仅改 `XiaotongMascot.vue`、`AssistantView.vue`，不改助手 API、SSE、会话逻辑或依赖。
  - Chrome DevTools MCP（dev `127.0.0.1:5197`，reduced-motion）：375×812 页头徽章 52×52px、圆角 16px，空状态大形象 0 个，`clientWidth/scrollWidth=375`，最后一行快捷提问 bottom 507.4、输入区 top 538.4，间距 31px；768×1024 与 1440×900 均为三卡、无大形象、无横向溢出或输入区遮挡，控制台 error/warn 为 0。
  - 最终 `npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（13.63s，仅既有动态导入/chunk 告警）均退出 0；两文件 `git diff --check` 干净。

- [x] **2026-12-22 前端改版子批 9.8：全站验收与 4 处小修（已提交 `5490980`，已部署测试站，未部署生产）**
  - 原施工提示词只列 9.1–9.7，之后为「全站验收」；用户明确选择将 9.8 定义为该验收。以批次 0 前 `bb3fd38` 对比当前 `d33c291`：改版累计 29 个文件，`api/**`、`frontend/src/views/mahjong/**`、`sql/**` 与 `package.json` / lockfile 均无改动；工作区原有后端、麻将与安全脚本脏文件保持原样。
  - 本批仅改 4 个前端文件（6 行新增、3 行删除）：`KbDetailView.vue` 的 Markdown 正文增加 `overflow-wrap:anywhere`，解决 375px 长 DOI 链接造成 1px 页面横溢出；`LuckMeterView.vue` 在 ≤768px 将装饰光晕水平 inset 收到 0，解决 4px 横溢出；`LicenseBadge.vue` 浅色公共领域徽章用 `--lic-public` 94% + `--text` 混色，页面底色上的对比度由 4.45:1 提升到 4.81:1，白色表面为 5.30:1；`ep-instance.ts` 删除 `ElLoading.install()` 已完成的重复 `loading` 指令注册，保留指令与 `$loading` 服务能力。
  - 路由巡检：Chrome DevTools MCP + 真实 Vue router，覆盖首页、素材、详情、投稿、知识、助手、定价、表单、消息、小玩意子页、个人中心、作者、内容页、认证页、后台登录、设计系统和 404 等 32 个前台入口。375×812 初检发现上述 2 处溢出，修复后最终 32/32 无横向溢出；768×1024 与 1440×900 各 32/32 通过（桌面 `clientWidth/scrollWidth=1430`，滚动条占位 10px）。开放站点访问 `/maintenance` 回首页属既有设计。
  - 主题：通过真实 `useThemeStore.setTheme/setAccent` 切换 light/dark × aurora/nova/jade，在 9 个代表页面形成 54 组检查，根属性、Token、正文计算色、横向尺寸与可见图片异常均为 0；375 浅色星玫、375 暗色极昼、1440 浅色紫电素材详情截图复核正常，reduced-motion 全程启用。
  - 许可与核心路径：四类徽章在页面底色/白色表面均 ≥4.5:1，修复后浅色最低 4.81:1、暗色最低 5.97:1。首页通过 initScript 在真实 3 秒时采样：375×812 于 3045ms 可见「查这张图能不能商用」及 2 张已加载素材卡，1440×900 于 3067ms 可见主张及 3 张 hero 素材卡。素材库 375/1440 均为 24/24 卡片直显许可；详情 375 许可结论 top 475–507、1440 top 184–220，均在首屏且速查网格可见。
  - 移动底部「素材 / 知识 / 小玩意 / 我的」各 93.75×63px，中心命中、实际分别进入 `/assets`、`/kb`、`/extras`、`/profile` 且 `aria-current=page`；`/gallery → /assets`、`/upload → /assets/submit`、`/artwork/2382 → /assets/2382`、两条 `/games` 重定向均正确。最终控制台 error/warn 为 0。
  - 最终验证：`npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（13.14s，仅既有动态导入/chunk 告警）均退出 0；4 文件 `git diff --check` 干净，lint 前后工作区 diff 哈希一致。硬刷新后连续两次进入后台登录，`loading` 指令均存在且控制台 error/warn 为 0。已提交为 `5490980` 并推送 Gitee 测试与 GitHub；测试站 CDN 已固定 HTTPS 回源并刷新缓存，静态产物已部署且核心路由返回 200，生产未操作。

- [x] **2026-12-22 前端改版子批 9.7：404 与维护页套居中单卡片骨架（已提交 `d33c291`，未部署）**
  - 改 2 个文件：`frontend/src/views/NotFoundView.vue`、`MaintenanceView.vue`；未改 `api/**`、路由、`useMaintenance` 或依赖，两文件 grep 十六进制/`rgba` 0 命中。
  - NotFoundView：新增 `.nf-shell` 居中玻璃单卡，将原麻将牌插画、标题、说明与操作全部收进卡片，移除重复底部返回链接；牌面、文字与光效全部改用 `--surface` / `--bg` / `--accent` / `--accent2` / `--glass-*` + `color-mix`，不再按暗色另写硬编码色。主按钮改 accent→accent2 渐变、46px、focus-visible，素材库次按钮保留；hover 与 reduced-motion 齐备。
  - MaintenanceView：品牌、主卡与页脚作为一组垂直居中（自动 margin，内容超高时自动归零不裁顶），主卡统一玻璃 Token；新增 46px 渐变「返回首页」。公告、倒计时、15 秒轮询、开放后自动回首页、管理员入口、公益折叠与 4 个外链原逻辑保留；背景光斑、网格和 mask 的 `rgba` 全改 Token `color-mix`，补 focus-visible 与 reduced-motion。
  - 验证：`npm run lint`（--fix）、`npm run type-check`、`node scripts/css-animation-lint.js`、`npm run build`（13.35s，仅既有动态导入/chunk 告警）均退出 0；两文件 `git diff --check` 干净，lint 后无计划外变更。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5198`，reduced-motion）：404 在 375×812 暗色下单卡 321×461、两个按钮均 113×46 且中心命中、`scrollWidth=375`，点击「回到首页」实际到 `/`；768×1024 浅色单卡 580×526、`scrollWidth=768`；1440×900 浅色单卡 580×555、left 425、`scrollWidth=1430 ≤ 1440`。维护页通过浏览器 initScript 模拟闭站响应（不改后端或数据库）：375×812 暗色主卡 345×562、回首页 313×46 且中心命中，公告与四段倒计时正常，公益展开后 4 个外链齐全、仅纵向滚动且 `scrollWidth=375`；768×1024 浅色主卡 640×570、1440×900 暗色主卡 640×599 且水平居中误差 0，回首页均 46px。维护页按钮已实际点击到 `/`，闭站时仍由维护页接管属原设计；齿轮/光斑在 reduced-motion 下停止，所有正常路径控制台 error/warn 为 0。
  - 提交已落实为 `d33c291`，范围仅上述 2 个 Vue 文件与 `STATE.md`。

- [x] **2026-12-22 前端改版子批 9.6：消息页与通知铃铛套个人中心骨架（已提交 `901ea32`，未部署）**
  - 改 2 个文件：`frontend/src/views/MessagesView.vue`、`frontend/src/components/MessageBell.vue`；本批 diff 未改 `api/**`、`frontend/src/api/notifications.ts`、路由或依赖，两文件 grep 十六进制/`rgba` 0 命中。
  - MessagesView 套个人中心骨架：全局居中 `section-title` + 880px 版心 → 玻璃概览头卡（渐变铃铛圆标、消息说明、当前分类总数/已加载未读两项统计、全部已读主按钮）→ 渐变激活的分类胶囊 → 单列消息流玻璃卡（类型 chip、mono 时间、明确未读圆点、标题、两行摘要/展开全文）→ 已显示计数与加载更多；空态/登录门禁改图标玻璃卡。≤640px 头卡与统计纵向排布、操作 44px，≤380px 三分类等宽；hover/focus/reduced-motion 齐备。
  - 消息逻辑保留：脚本仅新增 `unreadLoaded` computed 用于概览统计；`api.list({page,per_page,kind})`、`markRead`、`markAllRead`、分类切换、展开/链接跳转、登录 watch、分页加载全部沿用原实现，未新增删除接口或伪造数据。
  - MessageBell 同步 Token：未读角标改 `--state-error` + `--bg`，弹层/即时提示改 `--glass-bg`、`--glass-line`、`--radius-lg`、`--shadow`，投稿 chip 改 `--lic-attribution(-bg)`；未读行有淡 accent 底，铃铛/消息/关闭/页脚按钮补 focus-visible，面板与 toast 动画补 reduced-motion。30s 轮询、8 条最近消息、未读数修正、全部已读和跳转逻辑未改。
  - 验证：最终 `npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（13.90s，仅既有动态导入/chunk 告警）均退出 0；两文件 `git diff --check` 干净。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5197`，暗色 + reduced-motion，另用 ThemeToggle 切浅色）：375×812 概览卡/消息卡 353 宽，统计各 153×77、分类各 112×42 且中心命中，`scrollWidth=375`；全部/公告/投稿审核分别实测 10/21、2/2、10/19，连续加载更多到 20/21、21/21 后显示已全部加载；移动铃铛 343×467（left 16 / right 359）、8 行、面板内无横向溢出、查看全部命中。768×1024 页面与消息卡 736 宽，概览 127 高，统计与全部已读不重叠，`scrollWidth=758 ≤ 768`（滚动条占位）；1440×900 页面 880 宽居中（left 275），消息卡 880，桌面铃铛 320 宽/8 行，`scrollWidth=1430 ≤ 1440`。浅色玻璃卡、文字与投稿 chip 计算色正常；角标 `--state-error`/`--bg` 对比度浅色 6.19:1、暗色 7.57:1；控制台 error/warn 为 0。当前账号真实 21 条均已读（铃铛未读也是 0），故未伪造未读数据或执行写状态操作，未读点做模板/样式核验。
  - 提交已落实为 `901ea32`，范围仅上述 2 个 Vue 文件与 `STATE.md`。

- [x] **2026-12-22 前端改版子批 9.5：更新日志 / 隐私说明 / 会员额度三内容页套文章流骨架（已提交 `7bc2668`，未部署）**
  - 改 3 个文件：`frontend/src/views/ChangelogView.vue`、`PrivacyView.vue`、`PricingView.vue`；三文件 grep 十六进制/`rgba` 0 命中，无新依赖、无新组件、未改 `api/**`，接口与交互逻辑全部保留。
  - 统一骨架（对应 `KbDetailView` 文章流：不加目录侧栏）：`.article-page` 居中单列（内容页 max-width 760，业务卡片页 `.pricing` max-width 1000）+ `.article-head`（clamp(28,3vw,40) 标题 + `--text-3` 副标题）→ 无目录、无 `section-title` 居中装饰。≤640px 间距收紧。
  - ChangelogView：保留 `useChangelogApi().fetchList()`、加载/错误/空态与时间线（版本胶囊 + 标题 + mono 日期 + `pre-line` 正文），玻璃卡改用 `--glass-bg-soft`/`--radius-lg`，错误态文案改 `--state-error`，移除原 `#f66`；新增 glass 空/错/加载状态框。
  - PrivacyView：按要求**移除目录导航**（删 `.pv-toc`、`TOC` 常量、`goTo()` 及旧注释），13 节正文与 5 张表格原样保留（含滚动容器 `.pv-table-wrap`）；诚实声明改为 `--glass-line` 玻璃卡 + accent 左描边；h2 统一为 1.15rem/800 + `--line` 下划线；≤640px 表格字号 0.82rem、首列允许换行；`#sN` 锚点 id 保留（无目录亦无害）。
  - PricingView：**保留价格卡**与全部逻辑（套餐加载、当前套餐与用量、按月/按年切换、下单→模拟收银台→`mockPay`、兑换码、`useSeo`、`is_public !== 1 → /contact`、未登录跳登录），模板结构基本未动，样式全部 Token 化：移除 `#d9534f` / `#fff` / `rgba(...)`；`--state-error` 用于错误提示；周期切换改渐变胶囊 chip；`.plan` 玻璃卡（hot 用 accent 描边、current 内环）；CTA / 兑换按钮统一渐变胶囊 44px；收银台面板玻璃化，遮罩改 `color-mix(in srgb, var(--bg) 62%, transparent)` + blur（无硬编码色），**z-index 60 → 2000**（避免被 MobileTabBar 90 / ChatBot 1000 / NavBar 100 覆盖，属随页面一起的层级修正）；输入框 44px，移动端表单满宽。
  - 验证：`npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（20.31s，仅既有 chunk 告警）均退出 0；`git diff --check` 干净。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5196`，暗色 + reduced-motion，另切浅色）：375×812 三页 `.article-page`/`.pricing` 均 353 宽、`scrollWidth=375`；更新日志 21 张时间线卡、隐私页 13 节 + 5 表格（`.pv-toc` 不存在，表格在 353 内自适应无内滚）、定价页 3 张价格卡（353 宽，CTA 44px 中心命中；已登录显示当前套餐条）；切「按年」价格变为 ¥168/年、¥468/年并显示折合 ¥14/月、¥39/月，`cycle button.on` 为按年；768×1024 三页 `scrollWidth=768`、内容页 746 宽、价格卡 238 宽；1440×900 更新日志/隐私 760 宽居中（left 335）、定价 1000 宽居中（left 215）、3 张价格卡等宽 323（全屏下计划数据稍后才到，已二次等待确认）、`scrollWidth=1430`；更新日志切浅色截图复查正常；全程控制台 error/warn 为 0。
  - 提交已落实为 `7bc2668`，范围仅上述 3 个 Vue 文件与 `STATE.md`。

- [x] **2026-12-22 前端改版子批 9.4：五类表单页套投稿页居中单列骨架（已提交 `eaac0b2`，未部署）**
  - 改 5 个文件：`frontend/src/views/ComplaintView.vue`、`ContactView.vue`、`ForgotPasswordView.vue`、`ResetPasswordView.vue`、`BindEmailView.vue`；全部保留原脚本逻辑（接口、字段、校验、倒计时、验证码、会话刷新、跳转），仅重排模板结构与样式；5 文件 grep 十六进制/`rgba` 0 命中，统一走 Token（颜色新增使用 `--state-error` 语义色、成功/强调 `--accent`、玻璃层 `--glass-*`），无新依赖、无新组件、未改 `api/**`。
  - 统一骨架（对齐投稿页 `AssetSubmitView` 的「页头 h1 + 副标题 → 居中单列表单卡 → 字段 → 主操作按钮」结构；按要求不带上传区与预览卡）：`.formpage` 居中单列（普通表单 max-width 640、认证类 `.formpage--auth` 480）→ `.formpage__head`（clamp(28,3vw,40) 标题 + `--text-3` 副标题）→ `.formcard` 玻璃卡（`--glass-line` 描边、`--radius-lg`、`--glass-bg`、`--shadow`、blur 18px）→ `.f-row/.f-label`（13px 加粗，必填星号 `--state-error`）→ `.f-input`（min-height 44px、`--radius-md`、聚焦 accent 描边+3px 光晕）→ `.f-btn--primary` 渐变胶囊按钮（44–46px 高，hover 上浮，focus-visible 描边，disabled 降透明）→ `.f-btn--ghost` 次按钮 → 错误文案 `--state-error`、成功文案 `--accent`。≤640px 卡片内边距 18px 16px、按钮撑满整行；≤480px 双按钮纵向堆叠；≤360px 验证码输入与图片上下堆叠；`prefers-reduced-motion` 关过渡/旋转动画。
  - 逐页：**投诉**保留关联素材框、类型 select、联系方式、说明计数、证据链接、回执卡（改为玻璃卡 + 渐变对勾圆标 + `再提交一条`）、底部 `/contact` 说明；**联系**保留邮箱卡（`mailto:3232762850@qq.com`，玻璃卡 + icon 方块）、反馈表单（内容/联系方式/验证码图片或算术题/刷新提示）、`/changelog` 相关卡；**忘记密码**保留成功态（对勾、提示列表、返回登录/再试一次）、邮箱+验证码、限流倒计时按钮文案；**重置密码**保留缺参/校验中（accent 旋转 spinner，reduced-motion 停止旋转）/成功/失效四态与表单（新密码、确认、显示密码勾选 44px、提示），副标题随状态切换；**绑定邮箱**保留 未登录/已验证/待重发/待绑定 四态、重发与更换邮箱、跳过链接（44px）。
  - **行为修正（实测发现）**：`ContactView` 原实现是按钮 `@click` 触发、不带原生校验阻塞；改为 `type="submit"` 后浏览器 `required` 会先拦截，导致原自定义错误提示不出现。已在 `<form>` 加 `novalidate`，恢复原「请填写反馈内容和联系方式 / 请输入验证码」的 JS 校验提示（回车提交同样可用）。
  - 验证：`npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、最终 `npm run build`（19.65s，仅既有 chunk 告警）均退出 0；5 文件 `git diff --check` 干净。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5195`，暗色 + reduced-motion，另切浅色）：375×812 五页卡片均 353 宽，input/select 44px、textarea 145–169px、按钮 44–46px 且滚动到位后中心点命中自身，`scrollWidth=375`；投诉空提交校验「说明至少 10 个字」、联系空提交显示自定义错误「请填写反馈内容和联系方式」且验证码图 `naturalWidth=120` 加载成功、忘记密码错误态出现「请输入验证码」且计算色为 `--state-error`（暗色 rgb(217,138,122)）、重置密码缺参态显示「链接不完整」+ 按钮，伪造 token 时 `email_token_peek.php` 返回 400 后静默降级为表单（与原逻辑一致），密码不一致校验显示「两次输入的密码不一致」，显示密码勾选行 44px；绑定邮箱已登录态为 ok 阶段（显示当前邮箱 3232762850@qq.com 与「进入个人中心」按钮）。768×1024：五页 `scrollWidth=768`，卡片宽 640/640/480/480/480；1440×900：`scrollWidth=1430–1440`（滚动条占位），卡片居中（left≈395 / 475–480）；联系页切浅色复查正常；正常路径控制台 error/warn 为 0（仅重置页伪造 token 探测日志有一条预期的 400）。
  - 提交范围应仅显式添加上述 5 个 Vue 文件与 `STATE.md`；建议提交信息 `refactor(forms): 五类表单页统一投稿页居中单列骨架`。

- [x] **2026-12-22 前端改版子批 9.3：作者主页 `/user/:id` 套用个人中心骨架（已提交 `455f814`，未部署）**
  - 改 `frontend/src/views/UserPublicView.vue`（561 → 697 行，模板/脚本/样式重写，`socialApi.author(id)` 接口、解析函数与「仅渲染 minis」的数据口径保留）；grep 十六进制与 `rgba` 0 命中，全部走既有 Token + `color-mix(var(--accent))`，无新依赖。
  - 骨架对齐 `ProfileView` 个人中心：全局 `.section-title` 居中渐变标题「作者主页」+ 玻璃头卡（84px 渐变圆头像含 accent 光环/无头像首字兜底、`h2` 昵称 + accent `role-tag`「小页面作者」（仅有小页面时显示）、`@username`、简介、数据格 `stat-grid`：小页面数 / 加入年份，数字走 accent→accent2 渐变）+ 分隔线 + 主操作位「关注」渐变胶囊按钮及一行「即将上线」说明 + 「TA 的小页面」宫格（`section-heading` accent 圆点标题 + `.mini-card` 玻璃卡：56px 图标容器（上传图标或 emoji）、单行名称、两行描述，整卡沿用原 `target=_blank rel=noopener noreferrer` 外链）。
  - **关注能力核实（只读，不改 api）**：`frontend/src` 与 `api/`、`sql/` 均无关注/粉丝相关表或接口（`user_interactions.php` 仅支持 `target_type: artwork|mini` 的 like/favorite；`grep follow|关注` 在 api 仅命中 `CURLOPT_FOLLOWLOCATION` 与文案词）。按施工边界未改后端、未伪造关注请求：**「关注」按钮为诚实占位，点击弹全局 Toast「关注功能即将上线，敬请期待」**，并同步在按钮旁标注（即将上线）。**`[需确认]`**：若要让关注真实生效，需另开后端小批（`follows` 表 + 接口 + CSRF/登录校验 + 计数回填），前端再在此处接线。
  - 三态与边界：加载时展示与头卡同构的 shimmer 骨架（头像圆 + 三行 + 2 个数据格）；错误/空态改为与 9.1/9.2 一致的玻璃虚线卡（图标 + 按错误类型切换的标题：`找不到这位作者` / `这位作者还没有公开内容` / `作者信息加载失败` + 后端 msg + 渐变「返回首页」）；无小页面时显示「TA 还没有公开发布内容」+「逛逛素材库」次按钮；`document.title` 仍按「昵称 的主页 - 陆筒分享」设置，请求包 try/catch 失败有兜底文案。
  - 验证：`npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、最终 `npm run build`（14.60s，仅既有 chunk 体积告警）均退出 0；`git diff --check` 干净。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5194`；`/user/2` 为真实作者「六筒 / @luoteng」，有 2 个小页面：百度、电脑开荒网）：375×812 单列头卡 353×405（头像居中、stat-grid 2 列各 155px、跟随按钮 104×42 中心命中、说明行在下方），mini-grid 2 列 172×142 且首卡中心命中自身、`target=_blank`，`scrollWidth=375`，底部 tab 无激活（作者页非四个主路径，预期）；点「关注」真实弹出 Toast「关注功能即将上线，敬请期待」；768×1024 头卡 746 宽、stat 2 列、mini 3 列（241px）、tabbar 隐藏/汉堡显示、`scrollWidth=768`；1440×900 头卡 880×225、头像 84px 图已加载、mini 4 列（208px）命中、`scrollWidth=1430`（滚动条占位）；暗色 + 浅色各截图复查正常；`/user/1`（无公开作品）走错误态，显示标题「这位作者还没有公开内容」+ 后端 msg「该用户暂无公开作品」+「返回首页」链接，`scrollWidth=1430`；**该 404 是后端 `json_out(...,404)` 设计状态，浏览器控制台会记录一条该请求的 404 资源日志，非脚本异常**；正常作者页 `/user/2` 控制台 error/warn 为 0。
  - 提交范围应仅显式添加 `frontend/src/views/UserPublicView.vue` 与 `STATE.md`；建议提交信息 `refactor(user): 作者主页套用个人中心骨架`。

- [x] **2026-12-22 前端改版子批 9.2：小玩意 `/extras` 与我的互动 `/profile/collections` 套列表骨架、改 3:2 横卡（已提交 `c984b7f`，未部署）**
  - 改 `frontend/src/views/ExtrasView.vue`（485 → 473 行，结构与样式重写，脚本逻辑保留）与 `frontend/src/views/MyCollectionsView.vue`（289 → 467 行，模板/样式重写，数据逻辑保留）；两文件 grep 十六进制颜色 0 命中，全部走既有 Token + `color-mix(var(--accent))`，无新依赖。
  - **形态口径（设计稿仅有「卡片改 3:2 横卡 + 大图标」一句，已按字面实现并在汇报中说明可在提交前调整）**：横卡 = 左侧固定 3:2 媒体区（`aspect-ratio:3/2` + `align-self:center` 防止 flex 拉伸破坏比例）+ 右侧文案的横向卡片；桌面/768 两列（卡 525/367px，媒体 132×88 / 112×75），≤480 单列（卡 353px，媒体 100×67/104×69）。Extras 媒体区为大图标（emoji 42/36px 或上传图标 60/52px 圆角图，带 accent 投影与悬停缩放），MyCollections 媒体区为素材真实缩略图（无图时内联 SVG 兜底）。
  - ExtrasView：旧版是 800px 居中 hero + 3 列密集中标卡（≤768 卡片文字被压到 0.58rem 单行省略）；新版改为与 9.1 一致的 toolbar（h1「小玩意」+ `aria-live` 计数「N 个小页面 · 更多持续加入」）+ 两列横卡；保留 `getExtraPages()` 数据源、`HIDDEN_KEYS=['fortune','luck-meter','games','mahjong']` 过滤（注意 `countdown/confession/moodboard/rain/secret` 仍按旧逻辑展示，其中 countdown/rain 等路由自身有 requiresAuth 守卫，未在本批改过滤口径）、`isImageIcon`、外链 `target=_blank rel=noopener` 与外链角标（改为玻璃 chip + 内外联 SVG 图标）、作者投稿 chip。**移除了实际未生效的 `useScrollRevealGroup(gridRef,…)` 接线与 `data-reveal`**：`gridRef` 挂在 `v-else-if="pages.length"` 节点，首次 mount 时 `loaded=false` 该节点不存在，组合式 onMounted 取到 null 直接返回，显现动画从未接管；新卡改用 hover/focus 反馈与 reduced-motion 降级，未删 composable 本身（其他页面可能使用）。新增错误态「重新加载」（把原 onMounted 逻辑抽为 `load()`）与「返回首页」次按钮；空态文案沿用旧版「更多有趣的小页面正在加入中」。
  - MyCollectionsView：保留 `tab=favorites|likes`、`getMyAssets(tab)`、`assetPreview/licenseBadge` 与 `/assets/:id` 跳转；旧版 4:3 竖卡 + 单行标题改为 3:2 横卡（标题两行 clamp、来源·许可单行省略、右侧箭头 hover/focus 显现，整卡可点）；旧的纯文字「加载中…/错误/空」三态升级为 6 个同构横卡骨架（shimmer）、错误卡含重试按钮、空状态玻璃卡含「逛逛素材库」渐变 CTA；收藏/点赞 tab 从描边小按钮改为与 KB 一致的渐变激活 chip（保留 `role=tab/tablist` 与 `aria-selected`），标题右侧新增「N 件」计数 pill；删除旧的 uppercase kicker 与 aurora-text 类以对齐列表骨架标题（与 9.1/批次 6 一致）。
  - 验证：`npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、最终 `npm run build`（14.34s，仅既有 chunk 告警）均退出 0；`git diff --check` 干净。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5193`，暗色 + reduced-motion，另切浅色复查）：Extras 375×812 首屏 7 张横卡单列（353×112，媒体 100×67=1.49≈3:2，中心点命中自身）、底部 tab「小玩意」激活、`scrollWidth=375`；点击「心情板」真实进入 `/extras/moodboard`；外链卡（百度/瞬投/电脑开荒网）`target=_blank rel="noopener noreferrer"` 且有「外部」角标；768×1024 两列（367×112，媒体 112×75=1.5，tabbar 隐藏/汉堡显示，无横向溢出）；1440×900 两列（525×132，媒体 132×88=1.5，`scrollWidth=1430` 滚动条占位）；浅色主题白玻璃卡/文字/角标对比正常；控制台 error/warn 0。
  - MyCollections 因 `/profile/collections` 有 `requiresAuth`，自动化浏览器初始为无 Cookie 干净会话、访问被重定向 `/?action=login&redirect=...`（守卫行为正确）；**经用户在 MCP 浏览器手动登录后完成真实数据实测**（登录账号为超级管理员，含 1 条收藏 + 1 条点赞，均为 `/assets/3233` CC0 Cleveland 素材）：1440 浅色两列（525×118，缩略图 126×84=1.5、图片 `complete && naturalWidth>0`，来源+许可 meta 正常，计数「1 件」，收藏 chip 激活）；点「点赞」chip 正常切换并加载 1 条；点卡片真实进入 `/assets/3233`；375 移动单列（353×104 命中，缩略图 104×69=1.5，双 tab chip 横排，底部 MobileTabBar「我的」按 `/profile` 前缀正确激活，`scrollWidth=375`）；控制台 error/warn 0。
  - 提交范围应仅显式添加 `frontend/src/views/ExtrasView.vue`、`frontend/src/views/MyCollectionsView.vue` 与 `STATE.md`；建议提交信息 `refactor(extras): 小玩意与我的互动统一为 3:2 横卡网格`（施工提示词允许分批自拟 `refactor(...)` 信息）。

- [x] **2026-12-22 前端改版子批 9.1：知识库列表套素材库骨架（已提交 `b3828c1`，未部署）**
  - 批次 9 按施工提示词「分批提交、不在同一批混入多个页面结构性改动」拆为 7 个子批：9.1 KB 列表（`KbListView.vue`，提交信息 `refactor(kb): 列表页套用素材库骨架`）→ 9.2 小玩意/我的互动（`ExtrasView.vue` + `MyCollectionsView.vue`，3:2 横卡+大图标）→ 9.3 作者主页（`UserPublicView.vue`，编辑换关注，关注接口能力需先核）→ 9.4 五类表单页（`Complaint/Contact/ForgotPassword/ResetPassword/BindEmailView` 套投稿页骨架，去上传/预览）→ 9.5 内容页（`Changelog/Privacy/PricingView` 套知识详情文章流去目录，定价保留价格卡）→ 9.6 消息（`MessagesView.vue` 消息流+未读点）→ 9.7 特殊页（`NotFound/MaintenanceView` 居中单卡+渐变回首页）。每个子批独立三绿、实测、更新 STATE 并等显式提交。
  - **口径决策（已与用户确认）**：提示词要求 KB「筛选维度换分类/主题/难度」，但 `kb_entries` 表（`sql/2026_11_23_share_kb.sql`）只有 `type` ENUM（knowledge/tutorial/case/faq）+ 自由 JSON `tags`，无分类/主题/难度字段；`api/kb.php` 列表仅接受 `q/type/page/limit`。批次 9 禁止改 `api/**`，故 9.1 只接通真实存在的 `type` 维度（PC 侧栏 chips + ≤1024 横滑 chips），`tags` 仅作卡片标签展示，不伪造分类/难度、不做仅覆盖当前分页的前端 tag 筛选。若后续要分类/难度，需另开后端小批（迁移 + 接口/facets + 自测）。
  - 单文件重写 `frontend/src/views/KbListView.vue`（274 → 825 行，含 scoped 样式）：结构对齐批次 6 `AssetsView`——`kb-toolbar`（clamp 大标题 + `aria-live` 结果计数「N 条 · 类型」+ 胶囊搜索框，保留回车搜索与 `route.query.q` 落入）→ `kb-layout`（240px sticky 筛选侧栏：筛选头+激活计数、「内容类型」chips 组 全部/知识点/教程/案例/问答、渐变重置按钮；主区 `kb-main`）→ ≤1024 显示横滑 chiprow（维度仅一组，未复制素材库的「高级筛选」空面板）→ 三态（9 个纯文字 shimmer 骨架卡 / 错误重试 / 空状态带清除按钮）→ 卡片网格 → 「加载更多」+ IntersectionObserver 哨兵（rootMargin 300px，按钮兜底，卸载 disconnect）+「已加载全部 N 条」。
  - KB 无封面图，卡片为纯文字玻璃卡 `.kb-card`：类型 accent 胶囊 + `license_name`、两行标题 clamp、三行摘要 clamp、最多 3 个 tag + `+N`、整卡为 `router-link` 到 `/kb/:id`；网格桌面 3 列（256px 卡）、≤1024 两列（367px）、≤480 单列（353px，延续旧版全宽卡可读性）；悬停 accent 描边/上浮，focus-visible 描边，reduced-motion 关 shimmer 与过渡。全部颜色走 Token/`color-mix(var(--accent))`，新文件 grep 十六进制颜色 0 命中，阴影用 `var(--shadow)`。
  - URL 状态：`?q=&type=` 双向同步，`selectType/applySearch/clearFilters` 用 `router.replace`，route query watcher 比较 `q/type` 相同值拦截自触发；非法 type 白名单归一为空；浏览器前进后退与首页搜索跳入可正确恢复。
  - 验证：`npm run type-check`、`npm run lint`（--fix）、`node scripts/css-animation-lint.js`、`npm run build`（13.74s，仅既有 chunk 体积告警）均退出 0；`git diff --check` 干净。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5192`，暗色 + reduced-motion）：375×812 `/kb` 首屏 12 卡单列（353×222，中心点命中自身）、chips 5 个、侧栏 none/移动条 flex、底部 MobileTabBar「知识」激活（批次 8 联动正确）、`scrollWidth=375`、计数「242 条 · 全部类型」；点「教程」→ `?type=tutorial`、仅 1 卡且类型正确、计数「1 条 · 教程」；无结果 query `?type=faq&q=zzz_no_match_xyz` 显示空状态且搜索框保留词，点「清除筛选」URL 清空、恢复 12 卡/全部 chip/空搜索；「加载更多」12→24。768×1024：2 列（367px）、侧栏隐藏、chiprow flex、底部 tabbar `display:none`（≥640）、汉堡 flex（≤900）、`scrollWidth=768`。1440×900：3 列（256×226）、侧栏 block 240px/sticky top84、移动条/tabbar/汉堡均 none、`scrollWidth=1430`（滚动条占位无横向滚动）；`/kb?type=knowledge` 初始化即激活侧栏「知识点」并显示「240 条 · 知识点」；`/kb?q=CC%20BY` 搜索框回填「CC BY」并出结果，点首卡真实进入 `/kb/120` 详情且标题渲染；切浅色主题复查玻璃卡/Chip/Tag 对比度正常；控制台 error/warn 为 0。
  - 提交范围应仅显式添加 `frontend/src/views/KbListView.vue` 与 `STATE.md`；提交信息沿用施工提示词：`refactor(kb): 列表页套用素材库骨架`。

- [x] **2026-12-22 前端改版批次 8：移动端底部四格导航（已提交 `6897b85`，未部署）**
  - 新增 `frontend/src/components/MobileTabBar.vue`：仅 `≤639px` 显示的 fixed 底部 `<nav>`，四格等宽（`repeat(4, minmax(0,1fr))`）为「素材 `/assets` · 知识 `/kb` · 小玩意 `/extras` · 我的 `/profile`」，内联 SVG 图标无新依赖；激活判定为精确或前缀匹配，「我的」同时承接 `/messages`（未登录访问 `/messages` 会被路由守卫重定向到登录态首页，属既有行为）；激活项用 `--accent` 图标/文字/顶部小圆点 + `aria-current="page"`，每项 `min-height:48px`，`:active` 缩放与 `:focus-visible` 描边齐备，并尊重 `prefers-reduced-motion`。
  - 组件内非 scoped 样式定义共享变量 `:root{--mobile-tabbar-height:64px}`，`≥640px` 置 `0px`；tab 自身高度 `calc(64px + env(safe-area-inset-bottom))` 且 `padding-bottom: env(safe-area-inset-bottom)`，安全区由 tab 统一处理。`DefaultLayout.vue` 在 `<FooterBar>` 后挂载 `<MobileTabBar>`（位于 `ChatBot` 前），并在 `≤639px` 给 `.app-wrapper` 加 `padding-bottom: calc(var(--mobile-tabbar-height,64px) + env(safe-area-inset-bottom))`，保证页脚最后一行滚到底时停在 tab 上沿。
  - `NavBar.vue` 汉堡抽屉保留全部次级入口：动态主导航（首页/素材库/助手/知识库/联系我们）+ 固定「会员 `/pricing`」与登录后「个人中心」之外，新增 `.nav-secondary-mobile` 分组承载「隐私说明 `/privacy` · 更新日志 `/changelog`」与兜底「联系我们 `/contact`」；用 `hasPrimaryContact` 计算属性检测动态导航是否已含 `/contact`，已含则不重复渲染，后台精简导航时由该组兜底。分组默认 `display:none`，`≤900px` 抽屉内 grid 纵列，链接最小高度 44px 并带 hover/active/focus-visible 样式。
  - 联动避让（均为本批遮挡实测后的必要修正，未做批次 9 的页面模板改造）：①`ChatBot.vue` 在 `≤639px` 把浮球 `bottom` 改为 `calc(64px + safe-area + 12px)`，不再被 tab 盖住「我的」；②`BackToTop.vue` 在 `≤639px` 把 `bottom` 改为 `calc(64px + safe-area + 78px)`，居于上抬后浮球上方；③`AssetDetailView.vue` 在 `≤639px` 让 fixed 操作条 `bottom: calc(64px + safe-area)` 叠在 tab 正上方、自身不再重复加安全区内边距，右侧预留由 82px 增至 96px 避开上抬后的聊天宠物，并给 `.detail` 补足底部留白；另新增一个非 scoped 样式块，用 `.app-wrapper:has(.mobile-action-bar)` 在 `≤760px` 给外层布局补 `calc(var(--mobile-tabbar-height,0px) + 78px + safe-area)`，修复批次 7 遗留的「详情滚到底页脚备案行被固定操作条盖住」（`≤760` 且 `>639` 无 tab 时同样生效）；④`AssistantView.vue` 的 sticky `.assistant-composer` 在 `≤639px` 增加 `bottom: calc(64px + safe-area)`。
  - 验证：`npm run type-check`、`npm run lint`（`--fix` 未触碰白名单外文件）、`node scripts/css-animation-lint.js`、最终 `npm run build`（45.05s）均退出 0，仅既有 chunk 体积告警。
  - Chrome DevTools MCP 实测（dev `127.0.0.1:5191`，暗色 + reduced-motion）：375×812 首页 tabbar `display:grid`、top=748/高 64，四项均 93.8×63（≥44px），四个中心点 `elementFromPoint` 均命中自身链接；真实点击依次进入 `/assets` `/kb` `/extras` `/profile`，对应项加 `is-active` 与 `aria-current="page"`，全程 `scrollWidth=375`。汉堡抽屉 `z-index:99`、遮罩 98 均高于 tabbar 90，打开时 tab 被遮罩盖住不可误点；次级链接 44px 高、中心点命中。`/assets/3233` 操作条 679–748 与 tabbar 748–812 无缝叠放，下载/收藏与四个 tab 中心点全部命中；滚到底后页脚备案行 bottom≈639 < 操作条顶 679，收藏按钮 right=279 < 聊天宠物 left=285（6px 间隙）；`/assets/2381` 复测无横向溢出。`/assistant` composer 计算 `bottom=64px`、输入框中心点命中、ChatBot 浮球按批次 4 隐藏。首页滚到底页脚末行 bottom=692 < tab 顶 748，聊天宠物 bottom=736 < 748，「我的」中心命中其内部图标。768×1024：tabbar `display:none`、变量 `0px`、汉堡仍显示（≤900 断点）、`scrollWidth=768`；1440×900：tabbar/汉堡/次级组均隐藏、`.nav-links` flex、`scrollWidth=1430`（滚动条占位，无横向滚动）。控制台仅 vite/pinia debug/log，无 error/warn。
  - 备注：实测截图底部中央的「V | 准星」药丸是 Vue DevTools 开发态浮动锚点（`.vue-devtools__panel`），生产构建不存在，不属于本组件；未对其做避让。
  - 提交范围应显式添加 `frontend/src/components/MobileTabBar.vue`、`frontend/src/components/NavBar.vue`、`frontend/src/layouts/DefaultLayout.vue`、`frontend/src/components/ChatBot.vue`、`frontend/src/components/BackToTop.vue`、`frontend/src/views/AssetDetailView.vue`、`frontend/src/views/AssistantView.vue` 与 `STATE.md`；提交信息沿用施工提示词：`feat(mobile): 新增底部四格导航，主路径一级化`。

- [x] **2026-12-22 前端改版批次 7：素材详情 `/assets/:id` 许可优先重排（已提交 `4cd2dac`，未部署）**
  - 主改 `frontend/src/views/AssetDetailView.vue`（约 776 增/62 删，含样式与脚本），并向后兼容扩展 `frontend/src/components/LicenseBadge.vue`：新增可选 `label` 与 `lg` 尺寸；不传新 props 的既有 `sm/md` 调用保持原文案与尺寸。原因是原组件只有固定四态文案，无法准确承载详情页顶部「可商用 / 需署名」两个独立结论；本批未改 `api/**`。
  - 信息栏顺序按施工提示词重排：顶部两枚 36px 大号 `LicenseBadge`（商业结论用 `free/personal` 色调，署名结论用 `attribution/public` 色调）→ 标题 + 原 AI 翻译入口 → 来源 · 许可名 · 日期元信息 → 2×2 许可速查（可商用 / 需署名 / 可修改 / 可再分发，每格图标、标签、说明、是/否）→ 引用格式代码块 + 复制按钮（成功切「已复制」2 秒，失败给手动复制提示与 `execCommand` 兜底）→ 渐变主按钮「下载原图」与描边次按钮「查看原许可」→ 保留类型/尺寸/大小规格、投诉、标签、打包导出、点赞/收藏/评论与 AI 翻译。
  - 引用文本由当前真实 `asset/source/license` 元数据生成：作者、年份、标题、类型、来源、`source_url`、许可名；署名型许可额外附加后端 `license.attribution_text`（如 Apache NOTICE / CC BY 模板），复制内容与页面许可义务一致。实测 `/assets/2381` 复制文本包含「齐奉飞. 信号 [图标] … 许可：Apache-2.0. 署名要求：信号 · 齐奉飞 · Apache-2.0（保留 NOTICE）」；`/assets/3233` 的 CC0 文本包含 Cleveland 来源与 CC0 1.0 名称。
  - 许可速查口径：`可商用/需署名/可再分发` 优先使用详情接口已返回的 `license.commercial / attribution / download`；`可修改` 因 `license_view` 未返回 `modify/redistribute/share_alike` 字段，仅在前端按仓库许可字典标准 code 做展示层归并，`by-nd/custom/mixed/unknown/空 code` 从严为否。**后续若要消除前端许可规则重复，应在 `api/license_lib.php::license_view()` 增补 `modification_ok/redistribute_ok/share_alike`，但本批受「不改 api」约束未做。**
  - 已知数据缺口：详情接口 `api/assets.php?id=` 的 `asset` 白名单未输出 `created_at`（虽然 SQL 用 `a.*` 查出），因此元信息日期仅在字段存在时渲染；当前真实接口不显示日期，未用当天日期伪造。后续小批后端可在详情白名单补 `'created_at' => (string)$row['created_at']`，前端无需再改。
  - 移动端 ≤760px：主图区压缩为 `clamp(220px,38vh,340px)` 且 `object-fit:contain`，保证两枚结论徽章在首屏且位于固定操作条上方；新增 fixed 底部操作条（下载/前往来源 + 收藏，高度 48px，含 `env(safe-area-inset-bottom)`），收藏与正文互动区共用 `toggleFavorite`/`interact.favorited`；正文内重复收藏按钮与主下载按钮在移动隐藏，「查看原许可」保留为正文描边按钮。底栏右侧预留 82px 给全站聊天浮球，命中测试下载/收藏中心点均落在自身元素。≤1023px 详情双栏改单栏，平板主图高度限制 420px；768×1024 徽章 top=603、首屏可见，`scrollWidth=758`。
  - 验证：`npm run type-check`、`npm run lint`、`node scripts/css-animation-lint.js`、最终 `npm run build`（17.57s）均退出 0，仅既有 chunk 体积告警；两个改动 Vue 文件 VS Code 诊断 0；ESLint `--fix` 后工作区 36 项（批次前既有脏文件 + 本批 2 个代码文件），未产生额外文件。
  - Chrome DevTools 实测：1440×900 `/assets/2381` 两枚徽章 94×36、top=184，四格速查 202×76，引用块与主/次按钮位置正确，主按钮在无 `original_url` 时按既有安全逻辑降级为「前往来源获取」；`/assets/3233` 主按钮为「下载原图」并指向 Cleveland CDN，次按钮指向 CC0 deed。375×812 `scrollWidth=375`，徽章 top=471/bottom=503、固定条 top=743，徽章完整在操作条上方；两列速查 158×61，底栏按钮 193×48 与 144×48，`elementFromPoint` 命中下载 `<a>` 与收藏 `<button>`；滚到底后评论末项不被底栏覆盖。控制台 error/warn 为 0。
  - 提交范围应显式添加 `frontend/src/views/AssetDetailView.vue`、`frontend/src/components/LicenseBadge.vue` 与 `STATE.md`；提交信息沿用施工提示词：`feat(asset-detail): 信息栏按许可优先重排，补许可速查网格`。

- [x] **2026-12-22 前端改版批次 6：素材库 `/assets` AssetCard 与许可筛选（已提交 `47b1913`，未部署）**
  - 仅重写 `frontend/src/views/AssetsView.vue`（单文件 1089 增/234 删，主要为作用域样式）：旧的一整行下拉筛选 + 内联 `.card` 列表替换为「顶部标题/结果计数/搜索/排序/投稿 + 240px PC 侧栏 + `AssetCard` 响应式网格 + 移动横滑许可 chips/可展开高级筛选 + 骨架/错误/空状态」。
  - 每张卡片直接复用批次 2 `AssetCard` 与批次 1 `LicenseBadge`，无需点进详情即可看到许可；`license_code/license_name/commercial_ok/attribution_required` 映射到四态。映射顺序已收紧：`by-nc/by-nd` 或 `commercial_ok=false` 先归 `personal`，再判 CC0/公共领域/署名，避免非商用素材因带署名要求被误标成可商用。
  - PC 侧栏第一组固定「许可类型」：`全部`、`可商用`、接口 `filters.licenses` 生成的 chips（线上当前为 `cc0 / pd / apache-2`，展示名为 `CC0 免署名 / 公共领域 / Apache-2.0`），URL 带入但 facet 未返回的 code（如首页胶囊的 `by`）也会补 chip 并保持激活；后续组为可滚动「来源」单选列表与「分类与比例」（类型/题材/比例下拉）。底部渐变「重置筛选」清空全部条件和 URL query。
  - ≤1024px 隐藏侧栏，显示顶部横向可滑许可 chips（隐藏滚动条但保留触摸横滑）与「筛选」按钮；展开面板含来源/类型/题材/比例和清除按钮。网格：桌面 4 列、≤1280/≤1024 为 3 列、≤768 为 2 列、≤480 压缩卡片内边距与徽章尺寸。
  - 查询链路保留原有 `getAssets({page,limit,q,kind,topic,ratio,license,source,sort,commercial})` 与 24 条分页/IntersectionObserver 无限滚动；新增 `onMounted` 和路由 query watcher 读取 `license/commercial`，接通批次 5 首页 `/assets?license=cc0|by` 胶囊。chips 采用快捷单选语义：选具体 license 时取消 `commercial`，点「可商用」时清空 license；高级下拉仍可与其他条件组合。
  - 后端边界（本批按施工提示词只改 `AssetsView.vue`，未改 `api/assets.php`）：后端仅支持单个 `license` 精确匹配与 `commercial=1`（`l.commercial_ok=1 AND l.tier<=1`），没有「仅个人/非商用」OR 筛选参数，因此未伪造「仅个人使用」筛选 chip；设计稿中的该选项需后端新增 `personal=1`/许可族分组后再接线。验收要求的「筛选可商用后不出现仅个人」由 `commercial=1` 保证。
  - 验证：`npm run type-check`、`npm run lint`、`node scripts/css-animation-lint.js`、最终 `npm run build`（27.90s）均退出 0，仅既有 chunk 体积告警；VS Code 诊断 0；ESLint `--fix` 后工作区仍为 35 项，未产生本批之外的新改动。
  - Chrome DevTools 实测（dev server + 生产代理数据）：1440×900 打开 `/assets?license=cc0`，请求为 `page=1&limit=24&license=cc0&sort=latest`，摘要「567 件」，网格 4×187.5px、24 张卡均有徽章、无「仅个人」，CC0 chip 激活且侧栏/计数/排序正常；点击「可商用」发出 `commercial=1`，摘要「3231 件」，24 张卡均有徽章且 personal 数为 0；`/assets?license=by`（当前线上无 BY 精确 code）显示空状态「没有匹配的素材 / 清除筛选」，点击后回到 `/assets`、24 张卡、摘要 3231、全部 chip 激活。
  - 375×812：`scrollWidth=375`，侧栏 `display:none`、移动条 `display:flex`，chips 行 `scrollWidth=427/clientWidth=286` 可内部横滑且页面不溢出，网格 2×171px，24 张卡均有徽章；「筛选」展开面板 353×368、含 4 个 select 与清除按钮，页面仍无横向溢出。768×1024：`scrollWidth=758`，移动筛选条显示、网格 2×362px（命中 ≤768 断点）。滚到底后卡片 24→48，自动发出 `page=2` 请求；控制台 error/warn 为 0。
  - 提交范围应仅显式添加 `frontend/src/views/AssetsView.vue` 与 `STATE.md`。

- [x] **2026-12-22 前端改版批次 5：首页 `/` 价值主张 Hero 改版（已提交 `1b512b6`，未部署）**
  - 仅改 `frontend/src/views/HomeView.vue`：H1 从「陆筒/分享」字标改为「查这张图 / 能不能商用」（「商用」沿用 `aurora-text` 渐变，h1 文本仍为完整一句话），品牌名继续只存在于 NavBar。
  - Hero 内新增 `55fr / 45fr` 双栏（≥901px）：左栏为 kicker + 新 H1 + 原说明文案（压缩字号/间距，未删信息）+ 上提的 `GlobalSearchBox`（原独立 `#search` 区块整体移入，保留素材/知识双域聚合与原组件，未给组件硬改 tab）+ 信任行 + 两枚许可胶囊；右栏为 3 张 `AssetCard` 错落堆叠（-7° / 居中 1.5° / 6°，带骨架与封面内联 SVG 兜底）。≤900px 隐藏右侧堆叠卡，保持单列顺序：标题 → 搜索 → 信任行 → 标签 → 今日推荐。
  - 信任行「3231 件素材 · 242 条知识 · 每日更新」：数字优先取 `assetTotal` / `kbTotal`，为 0 或加载失败时回退设计稿静态值 3231 / 242。
  - 许可胶囊为两个 `router-link`：`/assets?license=cc0`、`/assets?license=by`（code 与 `sql/2026_11_16_share_core.sql` 许可字典一致；`cc0→free`、`pd→public`、`by/by-sa/apache-2→attribution`、`by-nc/by-nd→personal`，未知 code 不强行给徽章）。注意：`AssetsView` 目前仍只读 `route.query.q`，`license` 查询参数的真正筛选在批次 6 接线，本批链接先保证路由可达、不报错。
  - 「今日可商用推荐」整体上移到 Hero 之后并改为玻璃面板 + 横向 `daily-strip` 卡片条，复用 `AssetCard`；≤560px 卡片条切换为 84vw 横向大卡（124px 缩略图 + 正文），首张卡完整落入首屏。原垂直目录行结构从该区块移除，但其数据加载、 loading/error/empty 状态与「查看更多」入口（移到面板头部，≤560px 隐藏，卡内标题仍可进详情）保留；后面的图版、素材库目录、知识库等区块内容与顺序未删改。
  - 验证：`npm run type-check`、`npm run lint`、`node scripts/css-animation-lint.js`、`npm run build` 均退出 0，构建 20.64s，仅既有 chunk 体积告警；VS Code 诊断 0；ESLint `--fix` 未产生本批之外的新增改动（工作区 35 项均为既有脏文件 + HomeView）。
  - Chrome DevTools 实测：1440×900 `scrollWidth=1430`（滚动条占位，无横向滚动），Hero 640px、双栏 1286×504，H1 679×136，搜索/信任行/两枚胶囊位置正确，右侧 3 卡均有图与许可徽章且错落在 Hero 内，今日推荐条紧贴 Hero 底部、首屏可见首卡；768×1024 `scrollWidth=758`，堆叠卡按 ≤900 隐藏，今日首卡图完整可见；375×812 `scrollWidth=375`，顺序 top：标题131 → 搜索339 → 信任397 → 胶囊442 → 推荐508，移动横卡 315×125 位于 622–747，标题/徽章均在首屏内，条内横向滚动宽度 1960。
  - 交互：CC0 胶囊真实跳转 `/assets?license=cc0` 且素材库页正常渲染；Hero 中卡标题链接 `/assets/2381` 真实进入详情页；Hero 搜索输入「风景」后面板在 Hero 内展开（bottom 626 < Hero bottom 717），结果项正常、无裁切；控制台 error/warn 为 0。
  - LCP 对比（同一 dev server、1440 桌面、暖缓存、DevTools performance trace）：改前 LCP 929ms / CLS 0.01，改后 LCP 839ms / CLS 0.01，未劣化；Hero 实拍底仍为 `fetchpriority=high`，新增 AssetCard 图均 `loading=lazy`。
  - 提交范围应仅显式添加 `frontend/src/views/HomeView.vue` 与 `STATE.md`。

- [x] **2026-12-22 前端改版批次 4：助手页 `/assistant` 许可顾问布局（已提交 `f404d56`，未部署）**
  - `frontend/src/views/AssistantView.vue`：H1 改为「小筒 · 许可顾问」，指定副标题原样保留；空状态追加 `assistant-empty` 语义类并在作用域样式中实现 flex 居中、`min-height: calc(100vh - var(--nav-h, 96px/80px))` 与底部 120px 预留；三张能力卡追加 `cap-card`，「查许可」加 `is-primary` 极光描边/微光；快捷问题容器追加 `quick-asks`，PC 四列等宽、≤640px 两列；form 外包 `assistant-composer` 并实现 `position: sticky; bottom: 0`、Token 间距与底部渐变。
  - `frontend/src/components/ChatBot.vue`：根节点复用现有 `isAssistantPage` 增加 `v-if="!isAssistantPage"`，助手页不渲染右下浮球；未新写路由判断，未改 ChatBot 其他逻辑。
  - 适配修正：375px 首测时三张能力卡纵向堆叠导致吸底 composer 与第二行快捷问题重叠 37px；已在 ≤640px 将空状态消息体改为 `max-height: calc(100vh - 350px)` 的内部滚动区，并收敛空状态与 composer 底部间距，复测无重叠。
  - 验证：`npm run type-check`、`npm run lint`、`node scripts/css-animation-lint.js`、`npm run build` 均退出 0，构建 34.76s，仅保留既有 chunk 体积与混合导入告警；两个改动文件 VS Code 诊断 0。
  - Chrome DevTools 实测：1440×900 下标题/副标题正确、`.chatbot` 不存在、空状态 847×804 居中、快捷按钮 4×195×57 等宽、查许可主卡高光生效、composer 为 sticky 且贴视口底部；768×1024 下四列 159px、无横向滚动；375×812 下 `scrollWidth=375`、两列 144×57、无 chip/composer 重叠，composer 保持视口内。用不可收缩 1400px 占位模拟长消息后，消息容器 `scrollHeight=1564/clientHeight=471` 可独立滚动，composer 位于容器外且在滚动位置 900→200 时位移为 0；控制台 error/warn 为 0。
  - 备注：仓库原本没有全局 `--nav-h`，本批按文件范围未改 `main.css`，在 `AssistantView.vue` 内局部定义桌面 96px / ≤768px 80px；批次 8 做移动端底部导航时需一起复核安全区与该高度。提交范围应仅显式添加 `frontend/src/views/AssistantView.vue`、`frontend/src/components/ChatBot.vue` 与 `STATE.md`。

- [x] **2026-12-22 前端改版批次 3：ChatBot 快捷问题许可导向（已提交 `700b830`，未部署）**
  - 仅改 `frontend/src/components/ChatBot.vue` 两处：`IDLE_STATUS` 改为「许可顾问 · 在线」；`quickQuestions` 改为「这张图能商用吗？」「CC0 和 CC BY 有什么区别？」「引用格式怎么写？」「商用被投诉了怎么办？」。未改 `send(q)`、SSE 链路、欢迎语、样式或后端。
  - 验证：`npm run type-check`、`npm run lint`、`npm run build` 均退出 0，构建 28.13s，仅保留既有 chunk 体积与混合导入告警；VS Code 诊断 0。Chrome DevTools 模拟 375×812 打开浮层：面板 343×568，副标题与 4 个 chip 文案正确，chip 高度 30px、快捷区与 `document` 均无横向溢出，控制台 error/warn 为 0。
  - 交互验证用浏览器内 fetch 桩返回最小 SSE `delta + done`：点击首个 chip 后请求体消息原文为「这张图能商用吗？」，用户气泡显示同一文案，模拟应答完成后状态恢复「许可顾问 · 在线」。四个 chip 共用同一 `v-for` 与 `send(q)` 绑定；未向生产代理连发真实 AI 请求。
  - 只读执行 `D:\php82\php.exe` 调用 `faqFallback()` 检查无 AI 关键词兜底：商用问命中商用答案，引用问命中引用答案；「CC0 和 CC BY 有什么区别？」未命中关键词而走默认兜底，「商用被投诉了怎么办？」因 FAQ 数组按顺序首个命中「商用」而返回商用答案、未进入投诉组。主路径为 SSE/AI，且本批明确禁止改 `api/**`，故未在前端批次修后端匹配顺序；若要求离线 FAQ 也逐问对应，需后续单独开后端小批处理。
  - 备注：`WELCOME` 仍含「小游戏」字样，但施工提示词批次 3 明确列出的改动只有快捷问题与副标题；为避免超范围未改，留待后续文案收口批次确认。提交范围应仅显式添加 `frontend/src/components/ChatBot.vue` 与 `STATE.md`。

- [x] **2026-12-22 前端改版批次 2：AssetCard 素材卡（已提交 `f1d421b`，未部署）**
  - 排查确认仓库无独立 `ArtworkCard` / `AssetCard`；`AssetsView`、`HomeView`、`MyCollectionsView` 仍是页面内联卡片。本批只新增 `frontend/src/components/AssetCard.vue`（162 行），支持 `grid / row` 布局、`id/title/thumb/licenses/source/date` props，并复用批次 1 的 `LicenseBadge` 与 `LicenseType`。
  - 卡片使用 `--radius-lg`、`--glass-bg`、`--glass-line`、`--space-*`、`--dur-*`、`--ease-*` 与 `--accent`；缩略图 `loading="lazy"`、`decoding="async"`、`aspect-ratio: 4 / 3`，标题单行截断；标题链接的 `::after` 覆盖整卡，保证整张卡片可点击且保留真实 `/assets/:id` 链接。
  - 验证：`npm run type-check`、`npm run lint`、`node scripts/css-animation-lint.js`、`npm run build` 均退出 0，构建 26.33s，仅保留既有 chunk 体积与混合导入告警；VS Code 诊断 0。
  - 浏览器通过临时路由挂载 4 张 grid 卡：375px 下 `document.scrollWidth=375`，两列宽度均 154px、高度均 255px，卡片/正文无横向溢出；4 张图均 `complete`、`naturalWidth>0`、`loading=lazy`、计算比例 `4 / 3`、实测渲染比 1.33；href 分别为 `/assets/3250..3253`。另测 row 卡宽 321px、无溢出；命中卡片上部覆盖层链接为 `/assets/3250`，真实点击后路由进入 `/assets/3250`。清理临时路由后重新干净挂载，控制台 error/warn 为 0。
  - 本批未替换 `AssetsView` / `HomeView` / `MyCollectionsView`，避免与批次 6 及后续页面套模板混批；当前临时存在新旧卡片结构，批次 6 起按计划接入。提交范围应仅显式添加 `frontend/src/components/AssetCard.vue` 与 `STATE.md`。

- [x] **2026-12-22 前端改版批次 1：LicenseBadge 许可徽章（已提交 `2958ec6`，未部署）**
  - 新增 `frontend/src/components/LicenseBadge.vue`：支持 `free / attribution / public / personal` 四态与 `sm / md` 尺寸，圆点使用 CSS 伪元素，不引图标库；SFC 普通 `<script lang="ts">` 导出 `LicenseType` / `LicenseBadgeSize`，供批次 2 `AssetCard` 复用。
  - 样式全部消费批次 0 的 `--lic-*` 与 `--radius-pill` Token。浏览器实测发现浅色下直接把 `--lic-free` / `--lic-attribution` 放在 10% 同色透明底上只有 3.74 / 4.06，未达 4.5:1；已在组件内仅对浅色态用 `color-mix(... var(--text))` 加深（free 保留 76% 许可色、attribution 保留 82%），未改批次 0 Token、未写死颜色。
  - 验证：最终代码 `npm run type-check`、`npm run lint`、`npm run build` 均退出 0，构建 23.08s，仅保留既有 chunk 体积与混合导入告警；VS Code 诊断 0。Chrome DevTools 模拟 375×812 实测 `md=22px` / `sm=18px`，8 个徽章无内部溢出，`document.scrollWidth=375`；最终对比度暗色为 7.53 / 8.52 / 5.89 / 5.85，浅色为 5.41 / 5.32 / 4.77 / 5.36，控制台 error/warn 为 0。临时挂载节点与模拟视口均已清理，未改动任何页面。
  - 提交范围应仅显式添加 `frontend/src/components/LicenseBadge.vue` 与 `STATE.md`；工作区原有其他未提交改动继续隔离。下一步为批次 2 `AssetCard.vue`，开工前先确认是否已有 `ArtworkCard` 或等价卡片可改造。

- [x] **2026-12-22 前端改版批次 0：设计 Token 落地（已提交 `e1cc7ee`，未部署）**
  - 范围仅 `frontend/src/styles/main.css`：浅色 `:root` 新增圆角 4 个、间距 8 个、许可前景/背景色 8 组；`[data-theme='dark']` 覆盖许可前景/背景色 8 组。未改任何选择器、现有变量、组件、依赖或接口。
  - 验证：`npm run type-check` 退出 0；`npm run lint` 退出 0 且未新增计划外文件改动；`npm run build` 退出 0，构建 19.44s，仅保留既有动态/静态混合导入与 chunk 体积告警。
  - 运行时：Chrome DevTools 打开 `http://127.0.0.1:5174/`，在 1440 宽下读取浅色/暗色计算值，新增 Token 与施工提示词一致；控制台 error/warn 为 0，`scrollWidth=1697` 小于窗口宽度。Playwright MCP 因缺少 `chromium_headless_shell-1200` 未启动，未为此安装依赖，改用 Chrome DevTools MCP 验收。
  - 工作区原有后端、安全、麻将及少量前端未提交改动均未触碰；本批提交时只显式添加 `frontend/src/styles/main.css` 与 `STATE.md`。下一步为批次 1 `LicenseBadge.vue`。

- [x] **2026-12-21 主旨换向与游戏下架（两轮收尾，本地完成，未部署）**
  - 路由：`frontend/src/router/index.ts` 删除 `/games`、`/games/:id`、`/games/mahjong`、`/games/mahjong/room/:roomId`、`/games/mahjong/game/:roomId` 五条路由与 5 个 view 懒加载 import，改为 `{ path: '/games', redirect: '/' }` 与 `{ path: '/games/:pathMatch(.*)*', redirect: '/' }`；`views/games`（实为 `views/GameCenterView.vue` / `GamePlayerView.vue`）、`views/mahjong`、`components/games`、`api/mj/`、`api/admin/mahjong.php` 全部保留。
  - 入口清理：`QuickNavModal.vue` 去掉「游戏中心 / 麻将大厅」两条（空态提示改为「素材 / 知识 / 日志」）；`NavBar.vue` 兜底 navItems 与 `EN_HINTS` 去掉 `extras`；`AiStreamText.vue` 站内链接白名单去掉 `/games`；`HomeView.vue` 删除整块「7) 小玩意入口」（模板、`miniPages`/`MiniPage`、`miniRef` 滚动显现、`#mini-pages` 样式、`useMaintenance` 引用）。
  - 后台：`AdminLayout.vue` 去掉「麻将管理」菜单项与 `menuVisible` 里的 `mahjong`，`AdminMahjongView.vue` 与路由保留。
  - ExtrasView 两项：入口来自数据库 `extra_pages`（非组件静态列表），前端按 key 过滤 `fortune` / `luck-meter`；**彻底下架需后台「小页面管理」停用这两条或改库**（`[需确认]`）。
  - 主旨：首页 Hero kicker 改「开放许可素材库 · LUTO SHARE」，正文改「这张图能不能商用？」口径，次 CTA 由「看看小玩意」改为「查许可说明」→ `/kb`；`index.html` title/description、首页路由 meta title 与 `useSeo` description 同步为新口径（路由 meta 会覆盖 document.title，只改 index.html 标签页看不到）。
  - 验证：`npm run type-check` / `lint` / `build` 全绿；dist 中已无 GameCenter/GamePlayer/Snake/Tetris/TicTacToe chunk，只剩 `AdminMahjongView`（后台路由仍在）与 `MahjongCountdownView`（`/extras/countdown` 仍在）；`public/sitemap.xml`、`dist/sitemap.xml` 与 `scripts/gen_sitemap.php` 静态路由均无 `/games`。
  - 遗留已清：`NotFoundView.vue` 的「去游戏中心」已改为「去素材库」→ `/assets`（「回到首页」与「返回陆筒分享」不变）。
  - 小筒已改写为许可顾问口径：`chatbot_prompt_lib.php` 定位段重写（开放许可素材库，核心回答「这张图能不能商用 / 要不要署名 / 引用格式怎么写」），入口清单改为 `素材库 /assets（可按许可筛选）+ 知识库与许可 /kb + 小筒助手 /assistant`；职责去掉「小游戏」保留「小页面」；FAQ **下标 1、2 原位替换**为「商用」「署名/引用」（数组长度与下标不动），末尾追加下标 7「版权/侵权 → `/complaint`」；`faqEnrich` 的 `case 1` 不再拼游戏清单；兜底话术改为「素材、许可、引用格式、登录」。
  - `rag_lib.php`：删除小游戏语料段并重排段落编号；`rag_faq_url()` 的 `$map` 按新下标对齐（1→`/assets`、2→`/kb`、7→`/complaint`）。
  - `site_digest_lib.php`：删除 `site_digest_games()`、其调用与第 9 段（extras 早已在第 6 段渲染，故第 6 段标题由「小页面/互动卡片」改为「小页面入口」，第 9 段整段删除）。
  - 工具清单只剩 4 个：`search_artworks` / `get_artwork_detail` / `list_rankings` / `get_announcements`。`check_mahjong_room_status` 已从定义、分发、汇总标签、实现、前端 `AiToolName`、`ai_contract_selftest` / `sse_stream_selftest` 断言与 `gen_api_doc.js` 表格中删除；`ai_tools_allowed_games()` 去掉麻将 key。
  - 静态游戏页已删：`frontend/public/pages/games/`（`game2048` / `bubbles` / `tetris` / `audio` 全目录，含第三方 MIT 许可的 `LICENSES.md`）删除，`dist/pages/games/` 已不存在；`dist/pages/audio/` 保留（`RainView.vue` 在用）。被删三款游戏的来源与许可见 git 历史 `76f95d3` 的 `LICENSES.md`。**线上需部署后才生效，部署后要验证 `/pages/games/game2048/index.html`、`/pages/games/bubbles/index.html`、`/pages/games/tetris/index.html` 均返回 404。**
  - 死引用判定（只确认不删）：`stores/mahjong.ts`、`composables/useMahjongCanvas.ts`、`composables/useMahjongWS.ts`、`styles/game-mahjong.css` 的引用数均 > 0，引用方全部是待删的 `views/mahjong/*`，按「麻将代码不删」口径保留。
  - `list_rankings` 的 `type=game`：前端无 `/rankings` 路由、无排行榜页面，唯一入口（`GameCenterView.vue` 的排行榜模态框、`MahjongLobbyView.vue` 的榜单）都是待删死文件，**无可见残留**，后端分支保留不动。
  - `ADMIN_MODULES['mahjong']`：`api/config.php` 是纯后端鉴权白名单（`require_admin` 模块校验 + `api/admin/users.php` 白名单校验），`api/admin/*.php` 不把它输出给前端，**未动**；前端镜像 `constants/adminPerms.ts` 已移除 `mahjong` 键，后台「用户管理 → 编辑管理员」不再出现「麻将管理」勾选项。
  - 布局修复：`.hero` 加 `overflow: hidden`（`HomeView.vue`），消除 375/320 下极光弧（`74vmax` 绝对定位）造成的横向滚动条；实测两个宽度 `scrollWidth` 与视口一致、无横向滚动。
  - 麻将资产全线保留作可恢复：DB 表、SQL 迁移、`api/mj/`、WS 部署包、`api/admin/mahjong.php`、`AdminMahjongView.vue`、`MahjongCountdownView.vue` 均未删；测试站 8283 的 `mj-websocket-test` 服务有意不停。
  - 已知例外（有意保留，勿当遗漏）：两条 `/games` redirect（旧书签兼容）；`list_rankings` 的 `type=game` 后端分支；`api/admin/maintenance.php` 的 `games` / `mahjong` 默认键；`api/config.php` 的 `ADMIN_MODULES['mahjong']`；`api/leaderboard.php` 的 `$ALLOWED_GAMES` 仍含麻将。
  - 待清理批次（当前无引用，需另行确认后再删）：`views/GameCenterView.vue`、`views/GamePlayerView.vue`、`views/mahjong/**`、`components/games/**`、`constants/games.ts`、`composables/useGameStorage.ts`、`api/leaderboard.ts`（仅被上述死文件引用）。

- [x] **省赛交付物按当前项目全量更新（2026-11-17，未提交）**
  - 技术文档 v2.0（28 页 A4）：定位改为「开放素材库 + 知识库 + 双端 Agent」，重写 1/2/3/5/6/7/8 章与附录；新增 4.7 Agent 运行时与 5.1–5.8 模块；架构 SVG 文字同步（采集器、许可字典、会员与订单、20s 缓存）。
  - 作品介绍文档（47 页）：评审快速入口、9 章与附录全部重写；15 张新页面实拍 + 7 张代码图 + 4 张 SVG；目录压缩后不再出现大半页空白。
  - 实测口径统一为 2026-11-17：素材 3232 / 知识 242 条 / 565 切片 / 许可 10 / 源 8 / 接口 124 + 30 库 / 56 表 / TS 100%；上下文缓存命中 62.9%、等效输入成本降约 56%；AI 累计 217 次、成功 98.6%、均值 1045ms（取自 `/admin/dashboard`）。
  - 许可口径修正为代码事实：可商用标记覆盖 L0–L2（BY-SA 为 L2，须相同方式共享），付费链路要求「可商用 + tier ≤ 1」，导出仅 tier=0 且可商用（CC0/PD）。场景名对齐 `ai_usage_scenes()`：`agent_step` / `image_meta` / `tool_call` 等，不再使用 `agent_plan` / `agent_answer` / `vision` 作为用量场景（`agent_plan` 仅作缓存场景）。
  - 作品介绍 PPT 重做为 22 页（`.ppt_build/deck3.js`）；`README.md` 与 `PROJECT.md` 同步新定位（含「不做真实资金结算」口径）。
  - 源码包重建：`参赛作品资料/陆筒分享-作品源代码完整包-20261117.zip`（658 项 / 52.9MB，含两份 PDF、HTML 源、API 文档、PPT 与 22 张截图；不含 .git / dist / node_modules / vendor / uploads / *.local.php）。
  - 品牌与赛事名称校正（2026-11-17）：交付文件名由「陆筒工作室-*」统一为「陆筒分享-*」；赛事名按官方新名统一为「第十七届全国大学生计算机应用能力与数字素养大赛暨第九届传智杯全国大学生数智创新与 AI 应用大赛 · AI WEB 网页开发挑战赛」（文档、PPT、README、PROJECT、API 文档同步）。
  - 测试站信息下线（2026-11-17，按用户要求）：技术文档、作品介绍文档、PPT、README、PROJECT、API 文档中删除 `测试站`、「测试站 / 测试环境 / 测试库 / 两站 / 双远端 / 双站」等描述；部署口径统一为「生产站 + 本地开发环境隔离、Gitee Webhook 自动发布」。源码与仓库代码中的多环境配置（CORS、`test_domain`、部署脚本等）为运行所需，未改动。
  - 源码级脱敏（2026-11-17）：清理跟踪文件中全部 `测试站` / `luoteng.top.test` / `luoteng_test` / 测试站等引用；CORS 白名单、`site_config`、后台配置表单移除测试域名；`deploy/*` 默认目标改为生产、`--site=test` 下线；SQL/脚本注释改为生产口径；删除 `测试站.nginx.conf`、`mj-websocket-test.service`、`patch_nginx_webp.py`；`deploy/test-env/` → `deploy/env/`；`scripts/asset_audit.php` 改由 `LUOTENG_AUDIT_DB` 显式指定审计库。前端 `type-check / lint / build` 全绿，PHP 27 个文件 `php -l` 全过。
  - 发布与线上核验（2026-11-17）：提交 `1070abe` 已推 origin/prod；prod 工作区干净后 `git pull --ff-only` 成功（Webhook 队列此前有旧失败记录，未依赖它）；本地新 dist 以 tar 覆盖上传（保留旧 hash chunk），`.build-info = 2026-11-17 19:44:37 / 1070abe`，权限统一 644/755；生产 `site_settings.json` 移除 `test_domain`（备份 `site_settings.json.bak.*`）。线上核验：首页引用 `static/index-DzFepeIX.js`；`/api/config/site.php` 不再返回 `test_domain`；CORS 对 `www.luoteng.top` 回显该 Origin、对非白名单 Origin 回退 `*`；`dist/static/*.js` 中 `test.luoteng/测试站/测试域名` 0 命中。源码包重建为 658 项 / 52.9MB，包内文本 0 命中、无测试专用路径。
  - 观察者放行筒长（2026-11-17，用户提交 `66dec27`）：`api/agent/admin_run.php` 改为 `sse_require_admin(true)`，观察者可只读使用「筒长」（工具全只读、CSRF 与个人日额度 100 次仍生效）；`agent_tools_selftest` 新增 3 项，本机实跑 103 项全过。文档同步：自测计数 94→103、合计 724→733，评审账号说明补「可只读使用筒长」；重新导出 PDF（27 / 47 页）与 PPT（22 页），源码包重建（658 项，HEAD=`66dec27`）。前端无改动（观察者菜单本就可见、发送按钮不限角色），未重建 dist。
  - prod 已快进到 `66dec27`（同日 `git pull --ff-only`）；该改动为后端运行时行为，前端产物无需更新。
  - 交付物已复制到 `参赛作品资料/`：`陆筒分享-技术文档.pdf`、`陆筒分享-作品介绍文档.pdf`、`陆筒分享-作品介绍.pptx`；`luoteng.top/output` 同步。
  - 说明：根目录 `*.md` 与 `output/` 已被 `.gitignore` 排除（`b8d826d` 起文档移出版本库），本次改动**无需 commit**；源码包以 `git archive HEAD` 为底，再覆盖 README / PROJECT / output 最新文件。

- [x] **小筒历史对话 / 导航入口 / 接口对账（2026-11-18，已上线两站）**
  - 会话历史仅登录用户：新增 `agent_conversations` + `agent_messages`（`sql/2026_11_18_agent_conversations.sql`），`api/agent/conversations.php` 提供 `list / get / delete / rename`（未登录 401、写操作 CSRF、读写都带 `user_id`）。
  - `api/agent/agent_run.php` 接收 `conversation_id`：越权/已删一律当新会话；成功后同事务落「用户问题 + 助手回答 + 来源」，`done.conversation_id` 回传；匿名与中途停止不落库。
  - 前端助手页：登录后左侧「历史对话」侧栏（标题/条数/更新时间、打开恢复、删除、新对话），匿名不显示也不请求；`useAi.streamAgent` 透传 `conversation_id`，首轮拿到 id 后自动续写并刷新列表。
  - 隐私口径：`PROJECT.md` 与 `/privacy` 已写明「登录用户对话保存为历史、可删除、保留 90 天；匿名不入库」，`purge_agent_runs.php` 同步清理 90 天前会话与消息。
  - 导航：后台「筒长 Agent」移到「数据概览」正下方；两站 `nav_items.json` 已把「小筒助手」插到素材库与知识库之间（备份 `nav_items.json.bak.20261117161151`）。
  - 接口对账：新增 `scripts/api_routes_selftest.php`，扫描前端 84 个接口路径，全部存在；顺带修正 `AdminAgentBlocks.vue` 注释里的错误端点。
  - 验证：`agent_conversations_selftest` 18/18、`agent_run_smoke` 13/13、`agent_tools_selftest` 94/6（缺表基线）、`api_routes_selftest` PASS；前端 `type-check / lint / build` 通过；两站迁移、后端文件、`frontend/dist` 均已部署并 reload php-fpm。

- [x] **小筒 Agent 体检表 Q1–Q8（2026-11-17，仅本地/test 库，未部署生产）**
  - Q1 停止即止损：工具循环、回答调用前后与 delta 循环都检查 `connection_aborted()`，命中记 `status=limited` 并跳过第二次付费调用。
  - Q2 每 IP 日额度：`agent_runs.ip_hash`（新迁移）+ 前台每 IP 60 次 / ¥0.3 双层刹车；控制台新增「IP 今日用量」；换 UA 不能重置，后台筒长仍按 100 次独立口径。
  - Q3 留痕生命周期：新增 `scripts/purge_agent_runs.php`（默认 dry-run，`--apply` 事务内先删 step 再删 run，保留 90 天）；`PROJECT.md` 口径改为「`ai_usage` 只记指标；小筒只存截断目标与步骤摘要，保留 90 天」。
  - Q4 多轮规划：`api/agent/context_lib.php` 只取最近 2 轮、每条 150 字、忽略非法角色；追问继承主题且当前条件覆盖历史，历史不进入回答事实来源。
  - Q5 规划缓存：`ai_cache` 新增 `agent_plan` 场景（TTL 1800s），命中后 `done.plan_cache_hit=true` 并落 `agent_runs.plan_cache_hit`。
  - Q6 降级归因：`fallback_reason`（no_keys / plan_parse_fail / timeout / cost_cap / answer_fail）写 `done` 与运行记录，控制台可按原因切片并显示规划缓存命中数。
  - Q7 引用编号：回答模型收到按 `sources` 顺序编号的清单，越界【n】返回前清理；助手页把【n】渲染为可点击编号，滚动并高亮对应来源。
  - Q8 契约回归：新增 `scripts/agent_run_smoke.php`（子进程捕获 SSE，`LUOTENG_AI_AGENT_DISABLE_KEYS=1` 零付费），断言帧序、`done` 字段与 `quota_exceeded` 分支；另加临时素材夹具，严格校验 `ui` 帧。
  - 验证：`agent_tools_selftest` 94 通过 / 6 项为测试库缺表基线；`ai_contract_selftest` 85 项全过；`client_ip_selftest --run` 50 项全过；`agent_run_smoke` 13 项全过；前端 `type-check` / `lint` / `build` 通过；`purge_agent_runs --dry-run` 当前待删 0/0。

- [x] **验收债清理：写路径 / Lighthouse / P95 / 备份 / 路由口径（2026-11-17）**
  - 写路径点验（`luto_ops`，全部 PASS）：小玩意「每日一筒」隐藏→展示往返；素材评论「提交→待审核→后台通过→前台可见→后台删除」全链路；素材投稿「上传 PNG→`/admin/review` 通过→素材入库（asset_id 3234）」；反馈/留言页仅有「已读 / 已处理」，没有审核语义。测试数据已清理：评论按内容删除、投稿行与文件删除、测试素材置 `taken_down`（`GET /api/assets.php?id=3234` 404，素材 3233 评论数 0）。
  - 后台真实路由：素材投稿是 `/admin/review`（不是 `/admin/submissions`），素材评论审核在 `/admin/comments`。
  - Lighthouse 移动端（首页）：Accessibility 100 / Best Practices 100 / SEO 100 / Agentic Browsing 67；唯一失败项 `llms-txt`。已新增 `frontend/public/llms.txt`（H1 + 简介 + 主要入口 + 抓取建议）并部署，线上 200、`text/plain`、内容含 H1，但复跑审计该项仍未通过（疑审计规则更严），不影响页面功能。
  - 性能 trace（未节流）：LCP 596ms（TTFB 196 / 资源加载延迟 341 / 渲染 57）、CLS 0。
  - P95 压测（源站直连 `--resolve 127.0.0.1`，每档 100 次）：调优前 c=5 → assets 77ms / search 79ms / kb 48ms；c=10 → 178 / 196 / 104ms；c=20 → 432 / 651 / 299ms。全部 200。
  - FPM 调优（2026-11-17，已生效）：`/www/server/php/82/etc/php-fpm.conf` 从 `pm = ondemand`（start 5 / max 30）改为 `pm = dynamic`（start 8 / min 4 / max 12 / max_children 24），备份 `php-fpm.conf.bak.*`，`php-fpm -t` 通过后 reload。调优后 c=20 冷启动：assets 360 / search 454 / kb 264ms；预热后：349 / 429 / 248ms；c=30：502 / 636 / 339ms。
  - 另测 `pm = static`（20 子进程）：c=20 时 assets 335–391ms、search 403–447ms，与 dynamic 差异在噪声内，但内存 444MB / 21 进程，对 1.6G 机器不划算，已回退到 dynamic。结论：c=20 的 P95 约 350–450ms 属 **2 核 CPU 饱和**，不是进程池问题。
  - 读缓存（2026-11-17，已上线）：`api/config.php` 新增 `api_cache_enable($ns, $ttl=20)`，只对**无 Cookie 的 GET** 生效，命中直接回放 JSON（`X-Api-Cache: HIT`），未命中则 `ob_start` + `register_shutdown_function` 落盘到 `/tmp/luto-api-cache`；带 Cookie、带 `X-HTTP-Method-Override`、非 GET 一律旁路；每 100 次写入以 1% 概率清理 1 小时前的旧文件。已接入 `assets.php` 列表、`search.php`、`kb.php` 列表；`assets.php?id=` 详情、`action=filters`、后台写接口不接缓存。TTL 20s，管理端改动最迟 20s 生效，不做主动失效。
  - 读缓存效果（源站直连，每档 100–200 次）：热缓存 c=20 → assets 132 / search 161 / kb 179ms（P95），**三接口全部进入 300ms 内**；c=40 → 265 / 316 / 335ms；c=100 → 805 / 1125 / 961ms（仍受 2 核限制）。全 miss（每条 URL 唯一）c=20 → 336 / 421 / 239ms，与加缓存前持平，**无回归**。命中校验：两次请求字节一致（18667B），Cookie 请求不返回 `X-Api-Cache`。
  - 备份演练：`scripts/backup_db.php` 产出 `db_20261117_010902.sql.gz`（675KB）；`gzip -t` 通过、dump 内 56 个 `CREATE TABLE` 与线上 56 张表一致、结尾 `Dump completed`。
  - 完整恢复演练（2026-11-17，已完成）：`luoteng_app` 有 `CREATE TEMPORARY TABLES` 但无 `DROP`，无法建库/建持久表，因此改用**会话级临时表**：把 dump 改写为 `CREATE TEMPORARY TABLE drill_*` + `INSERT INTO drill_*`，剥离外键（7 条）与 `FULLTEXT/SPATIAL KEY`（MySQL 8 临时表不支持），跳过 `LOCK/UNLOCK/DROP/ALTER`（170 行），在同一个 mysql 客户端会话内导入并与线上逐表对比，会话结束自动消失。用 cron 最新备份 `db_20261117_030002.sql.gz`（`gzip -t` 通过）：56 张表全部导入成功（3.73MB SQL，1.7s），**51 张行数完全一致**；6 张有差额且均为备份后（03:00 之后）的真实写入：`assets 3232→3233`、`asset_files 2642→2643`、`asset_tags 20604→20605`（验收投稿素材 #3234，11:11:46 创建后置 `taken_down`）、`admin_logs 549→554`（同期后台操作）、`notifications 80→81`（`素材投稿已通过`）、`visit_logs 1111→1124`（备份后访问）。内容抽样 `assets.id=3233` 两侧标题一致。**无任何表出现「备份多于线上」**，即备份完整、恢复路径可用。
  - 演练收尾：早前权限探测留下的空表 `luoteng.drill_probe_priv`（0 行）已在宝塔 phpMyAdmin 执行 `DROP TABLE IF EXISTS \`luoteng\`.\`drill_probe_priv\`` 清理；复查 `SHOW TABLES LIKE 'drill%'` 为 0 条，`assets.id=3233` 等业务数据完好，**零残留**。
  - 路由口径：`/community`、`/play` 从未实现。设计文档已对齐现实——投稿并入 `/assets/submit`、游戏与麻将保留 `/games`、画廊/作品/上传路由删除，相关 6 处表述全部改写。

- [x] **主域名切到 www.luoteng.top（2026-11-17，已完成）**
  - 服务端：CDN `www` 源站改为 `<origin-host>:443`；Nginx 80 块按域名跳 `https://$host`，裸 IP 拆独立 server 跳 apex；443 把 apex 拆成独立 server 并 `return 301 https://www.luoteng.top$request_uri`（主站 443 的 `server_name` 收敛为 `www.luoteng.top <origin-host>`）。备份：`luoteng.top.conf.bak.20261117003942`（80 拆分）与 `luoteng.top.conf.bak.20261117004631`（443 拆分），两次均 `nginx -t` 通过后 reload。
  - 站点配置：`site_settings.json` 的 `domain` 改为 `www.luoteng.top`（17 键完整）；`config/site_config.php` 默认值同步。
  - 代码（`cfc459e`）：`gen_sitemap.php` 默认 base 改 www，重建后 **3483 条 URL 全部 www**；`api/kb.php` / `api/admin/kb.php` 引用链接、麻将 `api/mj/config.php` 两处 CORS 白名单与兜底 origin、`api/mailer.php` CLI 兜底域名均改 www。
  - 代码（`f23ff04`）：`frontend/public/robots.txt` 的 Sitemap 指向 www。
  - 代码（`82080bd`）：首页补 `useSeo({ path: '/' })`，canonical 运行时跟随当前 origin；dist 部署 1002 → 1087 个文件、旧文件缺失 0、入口 `index-CdKxCfV6.js`，`.build-info = 82080bd`；部署后重建 `sitemap.xml`（3483 条）。
  - 验收（公网）：`https://luoteng.top/` 301 → `https://www.luoteng.top/`；`/assets?x=1` 跳转保留路径与查询；`https://www.luoteng.top/` 200；`sitemap.xml` 200 且全为 www；`robots.txt` 的 Sitemap 为 www；浏览器打开 apex 最终落到 www，标题正常、17 张图 0 破图、canonical = `https://www.luoteng.top/`、控制台 0 报错。
  - 已决定：443 的 `server_name` 保留裸 IP（删掉会让 IP:443 落到同机第一个 443 站点，可能暴露其它站点；现状只是证书告警）。
  - 遗留：CDN 可能仍缓存个别旧路径 301（如 `robots.txt` 曾命中 www→apex 的反向 301），建议对 `www` 与 `apex` 各做一次全目录刷新。

- [x] **导出物口径确认：压缩包 = 说明文件 + 纯图片（2026-11-17）**
  - 用户明确：导出交付物是**压缩包**，解压后为「开源/许可说明文件 + 纯图片」，不是单独一份 PDF。
  - 期间曾按设计文档「授权清单 PDF」加过 PDF 版本（`da8b866`），确认口径后整笔回退（`2452b95`，−295 行），`export_lib.php` / `export_pack.php` 恢复原状。
  - 现导出包结构：`assets/<id>-<slug>.<ext>` 图片 + `licenses.html`（可打印）+ `licenses.txt`（可复制检索）；不再含 `licenses.pdf`。
  - 验证：生产模拟装配 `entries=3`，`assets/2869-zoom-out.svg` 521B、`licenses.html` 1543B、`licenses.txt` 717B，`has_pdf=no`。
  - 生产部署（`2452b95`，纯后端）：上传 `api/export_lib.php` + `api/export_pack.php`；前端与 dist 未变。

- [x] **PATCH 请求被 CDN 拒绝的修复（2026-11-16，已发布生产）**
  - 起因：验收采集源启停时，停用请求返回 400 且非 JSON。直连复现得到 `HTTP/1.1 400`、`Server: Tengine`、`X-Swift-Error: request parse msg error`，说明阿里云 CDN 直接把 PATCH 拒在边缘，请求根本没到 PHP。同一时刻 DELETE（无 body）与 PUT 都能正常回 401，只有 PATCH 被拦。
  - 影响面：后端 9 个接口按 PATCH 分支处理（素材上下架、素材评论审核、素材投稿、作品、更新日志开关、小玩意开关、留言评论、采集源启停等），线上按钮此前都会 400。
  - 修法（中心化，不改各接口分支）：`useApi` 把 PATCH 改发 `POST` 并带 `X-HTTP-Method-Override: PATCH`；`api/config.php` 在入口处读该头还原 `$_SERVER['REQUEST_METHOD']`，各接口的 `=== 'PATCH'` 分支保持不变。
  - 验证：`php -l` 通过；`type-check` / `lint` / `build` 全绿（19.1s）；线上 `POST + 覆盖头` 未登录返回 401（证明已进入 PHP，不再是 CDN 400）。
  - 生产发布（`2f4025c`）：上传 `api/config.php` 与 dist（926 → 1002 个文件，旧文件缺失 0，`.build-info = 2026-11-16 23:41:59 / 2f4025c`），入口 `index-DvtcZGI-.js`。
  - 浏览器复验（luoteng 账号）：Cleveland 停用 → 启用数与行状态同步变化（4→3），再次启用 → 恢复 4/4；两次请求均为 `POST /api/admin/sources.php` 200；控制台 0 报错。
  - 同通道补验两处 PATCH 接口：更新日志启用开关（记录 21 关闭→激活，两请求 `POST /admin/changelog.php` 200，刷新后保持激活）；素材上下架（#3233 下架后 `/assets/3233` 不可见、上架后恢复，两请求 `POST /admin/assets.php` 200）。验收后已把 #3233 状态由 `published` 还原为 `license_checked`（`affected=1`，详情页 200）。
  - 顺带补验「我的收藏」卡片：临时收藏 #3233 后卡片出现（圆角 14px、描边 `rgb(28,35,64)`、缩略图/标题/来源许可齐全），取消收藏后回到 0 件空态，状态已复原。
  - 注意：部署过程中有一次 `tar -C frontend` 在 `frontend` 目录内执行导致失败，已改为在该目录内直接 `tar -czf ... dist` 重新部署，未产生半截上传。

- [x] **采集队列定时消费（2026-11-16，生产已生效）**
  - 服务器原本没有任何 crawler 定时任务，后台入队的任务永远不会被消费。已在 root crontab 追加（追加前备份 `/tmp/cron.bak.w12`，现共 29 行）：
    ```
    # W12 采集队列消费（每 10 分钟，www 身份，避免 root 落盘）
    */10 * * * * runuser -u www -- <php-bin> <site-root>/crawler/run.php --queued >> <site-root>/logs/ingest_queue.log 2>&1
    ```
  - 必须用 `runuser -u www`：root 身份跑会让新落盘的缩略图变 `root:root`，Nginx 读不到（与既有 IconPark 坑同源）。
  - 验证：`runuser -u www -- .../run.php --queued` 输出 `{"queued":0,"hint":"没有排队中的任务"}`；日志 `<site-root>/logs/ingest_queue.log`（root:root 644）可写。
  - 后台写路径补验（luoteng 账号）：新建任务 met / 种子 / 目标 1 → 列表出现 #3「排队中」、计数排队 1；取消并确认后变「已停止」、备注「后台手动取消」、结束时间 2026-11-16 23:32:49；抓取计数为 0，未产生内容；控制台 0 报错。
  - 生产性能抽样（源站 `--resolve 127.0.0.1`，排除 CDN 往返）：`/api/assets.php` ≈ 19–24ms、`/api/search.php?q=风景` ≈ 19–21ms，远低于 300ms 目标；经 CDN 实测 assets 83–118ms、search 244–317ms、kb 233ms，差值来自回源与 TLS。

- [x] **我的收藏页极光布局（2026-11-16，已发布生产）**
  - `MyCollectionsView.vue` 只改模板头部与样式，数据流与两个 tab 逻辑未动：新增 kicker「数字自留地 · 我的素材」、渐变大标题（`.aurora-text`）、右侧「N 件」计数、`.aurora-hairline` 渐变细线；tabs 改为 `var(--line)` 描边 + 极光选中态；卡片统一 `var(--surface)/var(--line)`、悬浮上移 3px + 描边转极光色、图片 1.04 倍缩放、右下箭头淡入；补齐 `prefers-reduced-motion` 与 640px 单列降级。
  - 验证：`css-animation-lint` 通过；`type-check` / `lint` / `build` 全绿（19.8s）。
  - 生产发布（`24bb15e`）：dist 合并部署（849 → 926 个文件，旧文件缺失 0，`.build-info = 2026-11-16 23:23:45 / 24bb15e`），入口 `index-F9ZOmF3-.js`。
  - 生产浏览器验收（luoteng 账号，只读）：kicker 文案与渐变大标题（#8B6BFF → #34D8FF）生效、右侧「0 件」、1px 渐变细线、两个胶囊 tab 选中态正常、空态文案正确、控制台 0 报错；**卡片样式因该账号 0 收藏未实测**。

- [x] **后台许可字典（2026-11-16，已发布生产）**
  - 新增 `api/admin/licenses.php`：`GET` 列表（四要素、分层、模板、排序、各许可素材数与已公开数）；`POST action=update` 保存。写操作 `require_super_admin` + `verify_csrf` + `admin_log`（记录前后 tier/可商用/署名），读操作 `require_backend`。
  - 服务端硬校验：名称 1–64 字、tier 只在 L0–L4、「可再分发」必须同时可商用、「可商用」只能落在 L0/L1；避免把前台导出与商用判定改乱。
  - 新增 `/admin/licenses` 页：10 行表格 + 四要素标签 + 素材数；编辑弹窗含名称/分层/四个勾选/署名模板/排序，仅 `super_admin` 显示「编辑」，其余角色显示「仅超管可改」。
  - 边界：投诉工单仍留在 `/admin/complaints`，本页不重复实现。
  - 验证：`php -l` 双文件通过；`type-check` / `lint` / `build` 全绿（18.2s）；测试库 SQL 实测 10 条许可（cc0 567 / pd 23 / apache-2 2658 / unknown 91 等），未登录接口 401。
  - 生产发布（`84843d1`）：先提交后端 `91dfa9b` 再提交前端，规避上次单提交过大；上传 PHP 与 dist（771 → 849 个文件，旧文件缺失 0，`.build-info = 2026-11-16 23:18:22 / 84843d1`），入口 `index-Bbx-HvlW.js`。
  - 生产浏览器验收（luoteng 账号，只读）：页头「共 10 种 · 可商用 5 · 可再分发 4」；10 行 × 7 列齐全（cc0 L0 可商用+可再分发 567/567）；该账号为 admin 非超管，操作列全部显示「仅超管可改」，未出现编辑按钮；控制台 0 报错。

- [x] **后台采集任务（2026-11-16，已发布生产）**
  - 新增 `api/admin/ingest.php`：`GET` 任务列表（状态/源筛选、分页、状态计数）与 `?action=logs&job_id=` 日志（最多 200 行）；`POST action=enqueue` 只写 `ingest_jobs`（校验源存在且 `enabled=1`、模式白名单、目标 1–500）；`POST action=cancel` 仅允许取消 `queued`，置 `stopped` 并写备注。写入均 `require_admin` + `verify_csrf` + `admin_log`。
  - 新增 `/admin/ingest` 页（`AdminIngestView.vue`）：五项状态计数、状态/来源筛选、进度列、日志抽屉、新建任务弹窗（仅列已启用源）、取消排队；观察者只读。`api/admin.ts`、`ADMIN_MODULES`、`adminPathPerm`、`AdminLayout` 菜单同步。
  - 设计取舍：页面**不直接执行 crawler**，只入队；实际抓取仍由 `crawler/run.php --queued` 消费，避免 Web 进程等长任务。
  - 验证：`php -l` 双文件通过；`type-check` / `lint` / `build` 全绿（16.1s）；测试库实测 `ingest_jobs=23 / ingest_logs=350`，列表 SQL 取到 #25–#21 且源信息正常；未登录接口 401。
  - 生产发布（`69d09f2`）：上传 `api/admin/ingest.php` + `api/config.php` + dist（694 → 771 个文件，旧文件缺失 0，`.build-info = 2026-11-16 23:12:10 / 69d09f2`），入口 `index-52fi70nP.js`。
  - 生产浏览器验收（管理员登录，只读）：计数「排队 0 · 运行中 0 · 完成 2」；表格 2 行（The Met Open Access / 种子 / 5/5/0/0/0 / 完成）；新建任务弹窗列出 4 个已启用源（met / iconpark / nasa / cleveland），关闭未提交；控制台 0 报错。
  - 偏差：本次单次提交 585 行，超过「约 300 行先拆」门禁；后续同类后台页按「后端 → 前端」分两次提交。

- [x] **后台采集源管理（2026-11-16，已发布生产）**
  - 新增 `api/admin/sources.php`：`GET` 列表（源/许可分层/限速/UA/条款快照/素材总数与已公开数/最近采集/连续失败），`PATCH { id, enabled }` 启停；重新启用时清零 `fail_streak`；写操作 `require_admin` + `verify_csrf` + `admin_log`，读操作 `require_backend`（观察者只读）。
  - 新增 `/admin/sources` 页（`AdminSourcesView.vue`）：搜索、启用状态筛选、启停二次确认；`api/admin.ts` 加 `getSources` / `patchSourceEnabled`；`ADMIN_MODULES`、`adminPathPerm`、`AdminLayout` 内容管理菜单同步。
  - 口径：素材数统计「总数 / 已公开」，已公开 = `license_checked + published`（与前台 `ASSET_PUBLIC_STATUS` 一致）；若只数 `published`，测试库会全部显示 0。
  - 验证：`php -l` 双文件通过；`type-check` / `lint` / `build` 全绿（17.2s）；测试库 SQL 实跑 8 个源数据正确（met 500 / iconpark 2658 / polyhaven 20 / nasa 23 / cleveland 138，smithsonian / openverse / user_submission 停用）；未登录访问接口返回 401。
  - 生产发布（`dfbdf38`）：上传 `api/admin/sources.php` + `api/config.php` + dist（618 → 694 个文件，旧文件缺失 0，`.build-info = 2026-11-16 23:05:14 / dfbdf38`），入口 `index-fvA56HBF.js`，`AdminSourcesView` chunk 200，`/admin/sources` 200。
  - 未做：试采（后台触发 crawler）需要先确定执行方式（同步跑 3 条 / 写 `ingest_jobs` 队列）；管理员登录后的页面级验收待补。

- [x] **素材库比例筛选 + 无限滚动（2026-11-16，已发布生产）**
  - `api/assets.php` 新增 `ratio` 参数：`landscape`（宽 > 1.05×高）、`portrait`（高 > 1.05×宽）、`square`（0.95〜1.05 倍）、`wide`（宽 ≥ 2×高）；宽高缺失或高度 ≤ 0 的素材在应用比例筛选时排除，参数非法忽略。
  - `frontend/src/api/assets.ts` 的 `AssetListParams` 增加 `ratio`；`AssetsView.vue` 在题材与许可之间加「全部比例 / 横图 / 竖图 / 方图 / 超宽（≥2:1）」下拉。
  - `AssetsView.vue` 分页改为无限滚动：`load(reset)` 统一「替换 / 追加」，`hasMore = page < totalPages`，哨兵用 `IntersectionObserver`（`rootMargin: 400px`）自动加载，底部保留「加载更多」按钮兜底；追加失败回退页码并在按钮上方提示；全部加载完显示「已加载全部 N 件」，卸载时 `disconnect()`。
  - 验证：`php -l` 通过；`type-check` / `lint` / `build` 均 exit=0。测试站接口实测 `all=3232 / landscape=74 / portrait=75 / square=2651 / wide=24`，抽样宽高比全部落在阈值内。浏览器层验证待发布后补（测试站 CDN 仍缓存旧 `index.html`）。
  - 生产发布（`29e3b81`）：推送 `origin` + `prod` 后上传 `api/assets.php` 与 dist（544 → 618 个文件，旧文件缺失 0，未用 `--delete`，`.build-info = 2026-11-16 22:52:58 / 29e3b81`），公网入口 `index-CW2fIP3o.js`。
  - 生产浏览器验收：比例下拉存在且「竖图」75 条全部为竖版（实测 62 张宽高比 0.32–0.90）；无分页控件，滚动自动追加 24 → 168 且无重复；控制台 0 报错。仅「加载更多」按钮的点击路径未取到证据（滚动自动加载会先把按钮推出视口），按钮存在性已确认。

- [x] **首页补齐改版（2026-11-16，已发布生产）**
  - 只改 `frontend/src/views/HomeView.vue`（+237 / −8，245 行 diff）：图版区后新增独立 `#daily`「今日可商用推荐」，最近入库 `#works` 不动；`#works` 与「小玩意」之间新增 `#knowledge`「知识库与许可」。
  - 今日推荐与最近入库是两条独立数据流：推荐走 `getAssets({ limit: 6, commercial: 1, sort: 'quality' })`，按访问者**本地自然日**取 `Date.UTC(y,m,d)/86400000 % 页数` 定页，同一天刷新结果稳定、次日换批；目标页不足 6 件时用第一页按 id 去重补齐。
  - 知识区块一次 `getEntries({ page: 1, limit: 3 })` 同时取公开总数与最新 3 条；许可卡与「进入知识库」入口不依赖接口成功，许可卡固定链到 `/kb?q=许可`。
  - 三个模块各自有 loading / error / empty 态，单接口失败不影响其他区块；`assetPreview` / `thumbSrcset` / `licenseBadge` / `kbTypeLabel` 全部复用既有工具，未新增依赖、未改 PHP、未改库表。
  - 验证：`npm run type-check` / `npm run lint` / `git diff --check` / `npm run build` 均 exit=0（构建 27.4s，仅既有 chunk 体积与重复导入告警）。
  - 生产发布（`de8f894` + 修复 `d2b78c9`）：推送 `origin` + `prod` 后部署 dist（397 → 544 个文件，旧文件缺失 0，未用 `--delete`，未在服务器构建，`.build-info = 2026-11-16 22:38:28 / d2b78c9`）；公网根路径与 `/index.html` 均已返回新入口 `index-vGkFOIvo.js`。
  - 发布中发现并修掉一个既有数据缺口：生产库有 2642 条 IconPark 素材，但服务器的 `/uploads/share/iconpark/` 目录从未同步（整库 82% 素材缩略图 404）。已从测试站同步 2642 个 SVG 到生产（`www:www`、文件 644、目录 755），抽查 `word.svg` / `windmill-one.svg` 均 200。
  - 同时修掉列表卡片的通用缺陷：`thumbSrcset()` 会给 SVG 派生 `.640x.svg` / `.1280x.svg` 光栅变体（后端只对位图生成），浏览器优先取 srcset 导致破图；已让 `thumbSrcset` 对 `.svg` 直接返回空串，回退单 `src`（`d2b78c9`，2 行改动）。
  - 生产浏览器验收（硬刷新）：今日推荐 6 件、缩略图 6/6 正常、无 ≥400 请求；最近入库 6 件图片正常；知识区块显示「242 条公开条目」+ 3 条条目链接；控制台 0 报错。

- [x] **双库聚合搜索（2026-11-16，已发布生产）**
  - 新增 `api/search_lib.php`（关键词归一化 / 长度校验 / LIKE 通配符转义）与 `scripts/search_selftest.php`（13 条断言全绿）；新增 `api/search.php`，一次请求同时返回素材（标题/作者，公开状态、质量分排序）与知识条目（标题/摘要，published）。
  - 前端新增 `api/search.ts`、`composables/useGlobalSearch.ts`（260ms 防抖 + 丢弃过期响应）与 `GlobalSearchBox.vue`；首页新增「双库搜索」区块，快捷导航面板（Ctrl/⌘+K）可直接命中素材与知识并跳转详情。
  - 素材库与知识库列表支持从 `?q=` 回填关键词；补齐 `/index.html → /` 路由兼容。
  - 验证：`type-check` / `lint` / `build` 全绿；测试站实测搜索「风景」命中素材、搜索「许可」命中 5 条知识、点结果进详情、查看全部落到 `/assets?q=风景` 且列表已过滤，控制台 0 错误。
  - 生产发布（`b22ba58`）：代码推送双远端，生产 dist 合并部署（旧 hash 保留，`dist/static` 335 个文件，`.build-info = 2026-11-16 18:26:57 / b22ba58`）；生产实测搜索「风景」命中素材、搜索「许可」命中 5 条知识、点结果进详情、Ctrl+K 面板可用，控制台 0 错误。
  - 已知外部项：生产根路径 `/` 仍为 CDN 旧 301 缓存（`/index.html`、`/assets` 已是新构建），需在阿里云 CDN 刷新根 URL。

- [x] **素材形式 + 题材标签全覆盖（2026-11-16，已发布生产）**
  - 形式复用 `assets.kind` 八种枚举；题材采用 20 个受控词表（`landscape`…`other`），落库为 `tags.slug = topic-<code>`，普通标签全部保留。
  - 新增 `crawler/lib/asset_topics.php`（规则 + `asset_topic_infer()` + 幂等 `asset_topic_assign()`）与 `scripts/asset_topics_selftest.php`（32 条断言全绿）；补标脚本 `scripts/asset_topics_backfill.php` 默认 dry-run、`--apply` 写库、分批幂等。
  - 测试库实测：3339 条素材 100% 覆盖，无题材 0、多题材 0；普通标签关联 17372 条前后完全一致；分布中 `other` 603 条（18.1%），最大类为 `design` 661、`business` 405。
  - `crawler/run.php` 与 `api/admin/asset_submissions.php` 入库时自动归类（无普通标签也会写 `other`）；`api/assets.php` 支持 `topic` 筛选、filters 返回 8 种形式 + 20 个题材计数、列表批量返回 `topic/topic_name`、详情把题材与普通标签分开返回（保 AI 翻译下标稳定）；`api/agent/tool_registry.php` 题材单独给 `topic` 字段。
  - 前端 `AssetsView.vue` 增加题材下拉与「形式 + 题材」双徽标，`AssetDetailView.vue` 增加题材标签；`npm run type-check` / `npm run lint` / `npm run build` 全绿。
  - 测试站已合并部署 dist（旧 hash 文件保留，`dist/static` 303 个文件，`.build-info = 2026-11-16 16:08:45 / ac44aaf`）；浏览器实测题材筛选 24 卡、双徽标 0 缺失、0 破图、控制台 0 错误。
  - 生产发布（`db5cc35`）：代码推送 `origin` + `prod` 后部署 dist（旧 hash 保留，`dist/static` 249 个文件，`.build-info = 2026-11-16 16:27:28 / db5cc35`）；生产库 3232 条素材 100% 覆盖、单素材单题材，普通标签 17372 条不变；KB 迁移 + seed 50 条 + OpenAlex 200 条后为 242 条目 / 565 切片；公告表旧品牌已改为「陆筒分享 / Luto Share」；浏览器实测生产 `/assets` 与 `/kb` 均 PASS。
  - 生产遗留（外部）：CDN 根路径 `/` 仍命中旧的 301 自环缓存（`/assets`、`/kb` 均 200），需在阿里云 CDN 刷新根 URL；源站 https 已实测 200 且回源端口为 443。

- [x] **M1-1 素材许可与疑似重复只读审计（2026-11-15，仅测试站，未提交）**：新增 `crawler/lib/asset_audit_lib.php`、`scripts/asset_audit.php`、`scripts/asset_audit_selftest.php`；本地与测试站新增 PHP 文件语法检查均通过，内存自测均为 `PASS=47 FAIL=0`。
  - 测试站 PHP 8.3.6、实际库 `luoteng_test` 实测：素材 3339 条（`license_checked=3232`、`blocked=107`），`duplicate_of` 非空 0；许可四要素问题 0、状态异常 0；有效 pHash 0、缺失 3339、非法 0。
  - 疑似重复候选：pHash 0 对（没有有效哈希可比较，不代表不存在重复图片）；标题作者归一化候选 151 组 / 498 对，只供人工复核，不能直接判定同图。
  - 审计前后素材总数、状态分布、`duplicate_of` 非空数量完全一致；全程只读，未改素材、未下载图片或补算 pHash，未连接生产库，未提交、推送或部署生产。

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

- [x] **W7 知识库扩到 200 条（2026-11-15，测试站已上线）**：新增 `sql/2026_11_16_kb_docs_chunks.sql` + `scripts/kb_docs_migrate.php`（`kb_docs` 来源文档 / `kb_chunks` 切片，ngram 全文索引，回填现有条目）、`api/kb_chunk_lib.php`（按标题路径切 500–800 字、重叠 15%、稳定锚点）、`scripts/kb_chunk.php`（`--all` / `--doc=ID` 事务重建）、`scripts/kb_chunk_selftest.php`（**27/27 全绿**，本机与测试站各跑一次）、`scripts/kb_import.php`（OpenAlex 按主题取论文元数据 + 本地种子，四要素缺失即跳过，`--dry-run`）、`data/kb_seed.json`（30 条许可/素材/AI 术语 + 20 条公版古诗文）。`api/kb.php` 的 `q` 改为优先 `kb_chunks` 全文召回、未命中回退 LIKE；`api/admin/kb.php` 保存后同步 `kb_docs` 与切片（表缺失只记日志）。
  - 测试库执行：迁移回填 3 条；种子导入 50 条 / 50 片；OpenAlex 两轮共导入 200 条 / 531 片（同名论文按 title 幂等合并，实际净增 189 条）。当前 **242 条 published / 242 篇 docs / 565 片**，超过 200 条目标。
  - 接口实测：`/api/kb.php` total=242；`q=开放许可` 首条为「合理使用不是免费通行证」、`q=道德经` 两条古籍命中、`q=CC0` 命中许可速查；`?id=1` 详情正常。
  - 浏览器回归（测试站）：`/kb` 首屏 12 卡、分页 `1/21` 双向可用；搜索「开放许可」得 `1/17` 且结果相关；`/kb/1` 正文、许可卡、GB/T 7714 与 APA 引用、相关条目均正常，console 0。前端无改动，未重新构建 dist。
  - 已知偏差：OpenAlex 前三个主题（open access licensing / creative commons / copyright law）就填满了配额，论文条目偏许可与版权方向；后续扩量可改按主题配额分配。

- [ ] **素材化改造（P0，仅测试站）**：作品集前台整体下线，「小小众页面」改名「小玩意」，素材库承接后续互动能力
  - [x] 第一阶段（2026-11-13，`d6b5e5e` + `e941ec0`）：删除 `/gallery`、`/artwork/:id`、`/upload` 路由与 `GalleryView` / `ArtworkDetailView` / `UploadView` 三个页面文件；首页作品集区块改为「素材库」最近 6 件（数据来自 `/api/assets.php`，卡片跳 `/assets/:id`），hero CTA 改「浏览素材库 / 看看小玩意」；NavBar 默认项与 `QuickNavMenu`、`AiStreamText` 白名单移除作品相关路径；「小小众页面」全站更名「小玩意」（导航、首页区块、维护管理分组、`ADMIN_MODULES`、快捷导航）；后台菜单文案改为 素材管理 / 素材分类 / 素材评论 / 素材投稿 / 小玩意管理；维护管理移除「作品集」卡片与 `gallery-page`、`artwork` 开关；`useMaintenance` 去掉 `gallery` 字段；`MyCollectionsView` 链接暂指 `/assets`；`ProfileView` 投稿「查看」暂落 `/extras`。测试站 `nav_items.json` 重写为 首页/素材库/知识库/小玩意/联系我们（5 项）。type-check / lint 全绿，覆盖率 **86.5%（122/141）**；浏览器回归：首页素材卡 6 行 + 更多素材、导航 5 项无「作品集/投稿」、`/gallery` 404、`/extras` 标题「小玩意」、后台菜单与维护分组均无作品集；console 0
  - [x] 第二阶段（2026-11-13，`f97782f`）：素材点赞 / 收藏 / 评论。新增 `sql/2026_11_13_asset_interactions.sql` + `scripts/asset_interactions_migrate.php`（幂等、`--yes`/`--check`），测试库三表已建（`asset_likes` / `asset_favorites` / `asset_comments`）；`api/asset_interactions.php`（`state` / `comments` / `my` 查询 + `like` / `favorite` / `comment` 写操作，登录 + 邮箱验证 + CSRF + 限流，评论默认 pending 并做长度/敏感词校验）；`api/admin/asset_comments.php`（列表 / 改状态 / 删除，写操作 `require_admin` + `admin_log`）；`api/assets.ts` / `api/admin.ts` 补接口；`AssetDetailView` 增加点赞/收藏按钮与评论区（500 字、先审后显）；`MyCollectionsView` 整体重写为「我的收藏 / 我的点赞」并转 TS；`AdminCommentsView` 切到素材评论接口、标题改「素材评论」、字段 `asset_*`。`php -l` 3 文件全绿，type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 86.5% → **87.2%（123/141）**；构建 15.1s，部署 `.build-info` = `22:56 / f97782f`。浏览器回归（`test3`）：`/assets/3385` 点赞 0→1、收藏 0→1（刷新后 `is-active` 保持）；发表评论返回「评论已提交，审核通过后展示」且列表不显示；`/profile/collections` 收藏 1 卡、切「点赞」tab 正常；后台 `/admin/comments` 列表显示「素材评论 + 归属素材标题 + 待审核」，改「已通过」后前台评论数 1、内容与昵称正常，删除后回「暂无评论」并提示「删除成功」；相关页 console 0
  - [x] 第三阶段（2026-11-13，`db2733f`）：素材投稿上传。新增 `sql/2026_11_13_asset_submissions.sql` + `scripts/asset_submissions_migrate.php`（`asset_submissions` 表 + `sources.user_submission` 来源行，`enabled=0` 不参与采集），测试库已执行；`api/asset_submissions.php`（`action=list` 我的投稿 + multipart 投稿：登录/邮箱验证/CSRF/每小时 5 次限流/JPG-PNG-GIF-WebP ≤10MB/MIME 魔数/敏感词/版权声明，落盘 `uploads/share/submissions/`）；`api/admin/asset_submissions.php`（列表/详情/通过时事务写入 `assets` + `asset_files` 并置 `published`、驳回填原因、删除时关联素材转 `taken_down`，写操作 `require_admin` + `admin_log`，审核结果发站内通知）；新增 `/assets/submit` 投稿页（`AssetSubmitView`，含许可四选一、版权声明、我的投稿状态与驳回原因），素材库头部加「投稿素材」入口；后台 `/admin/review` 换成 `AdminAssetSubmissionsView`（预览弹窗、通过/驳回/删除、移动端卡片），删除旧作品投稿审核页 `AdminReviewView.vue`。`php -l` 3 文件全绿，type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 87.2% → **88.0%（125/142）**；构建 14.6s，部署 `.build-info` = `23:06 / db2733f`。浏览器回归（`test3`）：投稿页表单与作者预填正常，上传 PNG 后提交成功、我的投稿显示「审核中」；后台列表出现该投稿（缩略图正常），驳回填原因后用户端显示「未通过 + 驳回原因」；再次投稿后「通过」，`/assets` 首卡即新素材（`/assets/3386`，来源「本站用户投稿」、CC0、可下载），详情页标题/作者/许可/图片均正常；后台删除两条测试投稿后素材变 `taken_down`，`/assets/3386` 返回「素材不存在或未公开」，投稿列表归零；相关页 console 0
  - [x] 收尾（2026-11-13，`63d32a0`）：`ProfileView` 的「我的投稿」改读素材投稿接口（全部/审核中/已通过/未通过客户端筛选、驳回原因、通过后「查看素材」跳 `/assets/:id`），统计卡与列表封面同步；新增 `api/admin/assets.php`（素材列表/搜索/类型/状态筛选 + 状态统计 + 上架/下架，写操作 `require_admin` + `admin_log`）与 `AdminAssetsView`，`/admin/artworks` 由旧作品管理改为「素材管理」；删除已无引用的 `AdminArtworksView.vue`、`api/artworks.ts`、`api/submissions.ts`；后台删除投稿时，未入库记录的物理文件一并清理（已入库素材只下架、保留文件）。`php -l` 全绿，type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 88.0% → **88.6%（124/140）**；构建 14.0s，部署 `.build-info` = `23:16 / 63d32a0`。浏览器回归（`test3`）：`/profile?tab=submissions` 空态与统计 0 正常；投稿后个人中心显示「1 审核中」+ 封面；后台通过后变「已通过」且「查看素材」指向 `/assets/:id`；`/admin/artworks` 显示共 3339 件、20 行、缩略图正常，对测试素材「下架」后前台 404、「上架」后恢复；删除已入库投稿后素材下架且文件保留；再投一稿并驳回后删除，投稿文件已从 `uploads/share/submissions/` 移除；测试素材与残留文件已清理（库内 3341 → 3339，投稿目录为空），相关页 console 0
  - [x] TS 收口（2026-11-14，`bbd9215`）：`HomeView` 转 `lang="ts"`（`HomeAsset` / `BannerPayload` / `MiniPage` 类型，轮播回调 `banner: unknown` 收窄后再取 `description`，`padNo` / `formatMonth` / `tickTime` 参数与返回值标注）；`ProfileView` 转 `lang="ts"`（`ProfileInfo` / `HistoryItem` / `SubRow` / `MsgType`，投稿列表 `AssetSubmission` 映射、筛选与统计强类型，`uploadAvatar` 空值守卫，`route.query` 先收窄为 string）；删除已无引用的 `CommentItem.vue`、`ShareCardModal.vue`。type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 88.6% → **89.9%（124/138）**；构建 24.0s，部署 `.build-info` = `12:34 / bbd9215`。浏览器回归：首页 hero / 本地时间 / 图版文案 / 最近 6 件素材（共 3232 件）/ 6 个小玩意入口正常、缩略图 480px 加载；个人中心登录后「我的投稿」空态与统计 0、「基本资料」邮箱回填、「浏览记录」tab 正常；两页 console 0
  - [x] 公开页面 TS 化（2026-11-14，`095d1da`）：`ConfessionView` / `MoodboardView` 用 `unknown` + 类型守卫解析接口数据；`FortuneView` / `LuckMeterView` 补抽签历史、题目与结果类型及 SSE delta 收窄；`RainView` 补场景联合类型与 `HTMLAudioElement`；`SecretView` 保留旧 localStorage 卡片仅有 `text` 的兼容行为；`UserPublicView` 用解析函数收窄作者、作品与小页面数据。type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），覆盖率 89.9% → **94.9%（131/138）**；本地构建成功，部署 `.build-info` = `14:04 / 095d1da`。浏览器回归：告白墙与心情板数据可见；每日一筒抽签及历史落盘、牌运五题结算、听雨切换与播放/暂停、隐藏页封存纪念卡均正常，相关请求 200、console 无应用错误；`/user/999999` 正确显示「用户不存在」且接口按预期 404。作者公开页成功分支因测试库无公开作者 / 已发布作品而未覆盖
  - [x] 游戏 / 麻将 / 后台页面 TS 化（2026-11-14，`1c43695`）：`games/SnakeGame`（`GameState` / `Direction` / `SnakeGameSnapshot`、`HTMLAudioElement`、帧回调参数标注）、`games/TetrisGame`（`PieceKey` / `Piece` / `BoardCell`、7-bag 取块空值守卫、`HTMLAudioElement`）、`GameCenterView`（服务端月度榜数据用 `unknown` + 解析函数收窄，`ServerBoard` 缓存结构）、`MahjongCountdownView`（预设时长与谐音梗轮换的类型、定时器 `number | null`）、`mahjong/MahjongLobbyView`（地区 / 房间类型 / 番型联合类型，stats / stats2 全部走解析函数，`MahjongInvite` 解析）、`admin/AdminDashboardView`（`DashboardData` 各区块接口、`StatKey` 约束 KPI 动画索引、ECharts formatter 参数标注）、`admin/AdminMahjongView`（房间 / 对局 / 玩家行类型、`FormInstance` / `FormRules`、错误文案统一提取）。type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），**TS 覆盖率 94.9% → 100%（138/138 = 91 个 `.vue` + 47 个 `.ts`，`.js` 为 0）**；构建 18.6s，部署 `.build-info` = `2026-11-14 15:12 / 1c43695`。浏览器回归：`/games` 5 款游戏 + 麻将卡、排行榜 6 个榜单（`leaderboard.php` 全 200，空数据态正常）、设置弹窗两个音量滑杆与清空按钮；`/games/snake` 画布 1117×1117 持续重绘、HUD 得分 / 长度 / 速度正常；`/games/tetris` 棋盘 381×763 逐帧变化、得分 0→10、下一个预览有图形；`/games/mahjong` 地区 5 卡、7 天周榜、30 天趋势与牌谱统计均渲染（非「暂不可用」）；`/extras/countdown` 预设 30 分钟 → `00:29:59`、写入 `stomach_clock_target`、谐音梗轮播；`/admin/dashboard` 6 项 KPI + 11 张图表全部绘制、邮件与 AI 区块含场景明细表、无 TDZ 报错；`/admin/mahjong` 概览 17/13/1/5/140、三个 tab 切换加载、重置豆子弹窗回填「测试用户3 (UID: 3)」后取消。以上页面 console 均无错误
  - [x] 端侧推理可行性评估（2026-11-14）：产出 `docs/audits/2026-11-14-ondevice-inference.md`，比对第三方端点 / 浏览器实时 / 构建期离线 / 服务端 ONNX / 现有 BM25 五种方案，结论是本期不立项（首访下载与移动端性能、需求侧无强诉求、前端判定不可信三条理由），二期只考虑构建期离线向量化，并给出 4 条可断言的重估条件与最小验证方案。本次为只读评估，未动 `package.json`、Vite 配置、`dist` 与任何 PHP 文件
  - [x] 陆筒分享 W6 素材打包导出（2026-11-14，`7273996` + `d13c2fc` + `7bb6ac5`）：新增 `sql/2026_11_14_export_packs.sql`（导出流水，按 user_id + created_at 统计额度）与 `scripts/export_packs_migrate.php`（幂等，测试库已执行）；`api/export_lib.php`（额度常量 `export_quota()`、`license_allows_export` 同源判定、次日重置秒数、清单 HTML/TXT 渲染）；`api/export_pack.php`（登录 + 邮箱验证 + CSRF + 60 秒频率 + 日额度；许可不合格 422、超张数 422、超体积 413、当日超额 429）；`api/license_lib.php` 增加 `exportable` 字段与 `license_allows_export()`；`/assets/:id` 增加「打包导出（含授权清单）」按钮。`php -l` 全绿，`scripts/export_quota_selftest.php` 31/31 通过（本地与服务器各跑一次），`type-check` / `lint` 无新增告警（仅 KbDetailView 2 条预期 v-html 警告）。实测（test3）：未登录 401、空选择 422 no_items、7 张 422 too_many_items、1 张 CC0 → 200 ZIP 100,936 字节且含 `licenses.html` / `licenses.txt` / `assets/`、60 秒内重复 429 too_frequent、次日额度 429 quota_exceeded（`retry_after` 21637s）；`export_packs` 落 1 条记录（user 3 / free / 1 张 / 100936B）。页面点击按钮在额度用尽时正确提示「今日免费额度 1 个导出包已用完，明天 00:00 重置」，console 仅该 429 资源错误。构建 28.4s，部署 `.build-info` = `2026-11-14 18:20 / d13c2fc`（其后两次提交仅 PHP 与文档，前端无变化）。两处偏差已记录：清单为 HTML+TXT 而非 PDF；取材改为「本地多档回退 + 受限外链下载」（库内无 preview 档，Met 图床从服务器不可达）
  - [x] 陆筒分享 W5 检索与排序（2026-11-14，`6a307c7` + `f0505cd`）：`api/assets.php` 增加 `sort=latest|quality|relevance`（白名单校验，非法值回落 `latest`；`relevance` 用 `MATCH(a.title) AGAINST(... IN NATURAL LANGUAGE MODE)`，关键词不足 2 字时回落质量分并回传实际排序）与 `action=filters`（许可 / 来源 / 类型按公开状态计数，返回 `{licenses,sources,kinds}`）；前端 `AssetsView` 增加类型 / 许可 / 来源 / 排序四个下拉与 `getAssetFilters()`，筛选项加载失败只记日志不影响列表。`php -l`、`type-check`、`lint` 全绿（仅 KbDetailView 2 条预期 v-html 警告），构建 18.9s，部署 `.build-info` = `2026-11-14 16:10 / f0505cd`，旧产物备份 `dist.bak.1794648656`。实测（测试库 3232 条可见、许可 / 来源 / 类型计数与总数对齐）；`sort=latest` 首三条 3385/3384/3383；`q=缩小&sort=relevance` 首条「缩小」且后续为「整体缩小」「全局缩小2」；`q=缩`（单字）回落 `quality`；非法 sort 回落 `latest`；`license=cc0`、`commercial=1` 过滤生效。查询耗时：latest 1.2ms / quality 5.3ms / relevance 6.1ms / filters 7.3ms（均值为 10 次，远低于 300ms 目标）；EXPLAIN 显示 relevance 走 `type=ALL + Using filesort`，3.2k 行可接受，行数上万后需改索引或预计算。浏览器回归：`/assets` 四个下拉含计数、选 CC0 得 24 页、CC0+NASA 组合为 0（NASA 属 pd）、仅 NASA 23 条无分页、相关度搜索首屏命中，接口全 200、console 0
  - [x] 导出限免授权（2026-11-14，`b87fcae`）：管理员 / 超管**永久免额度**（`export_role_plan()`），指定用户可开**限时豁免**——新增 `sql/2026_11_14_export_quota_grants.sql` + `scripts/export_grants_migrate.php`（测试库已建，7 列）与 `api/admin/export_grants.php`（列表 / 新增 / 撤销，写操作 `verify_csrf` + `admin_log`）；`export_plan_for_user(PDO,$uid)` 按「管理员 → 生效授权 → free」解析；管理员档不限包数，限免档按订阅档 **20 包/日**，两者单包 50 张、200MB、10 秒防连点。后台新增 `/admin/export-quota` 页面（用户远程搜索、起止时间选择、状态筛选、撤销二次确认），模块权限键 `export`（超管天然放行，普通管理员需在用户管理里勾选）。`type-check` / `lint` 无新增告警，`export_quota_selftest.php` 扩到 **40 条断言**全过，构建 22.7s，部署 `.build-info` = `2026-11-14 18:05 / b87fcae`（限免改口径后重构建部署 `18:12 / efdf974`）。实测：test3（超管）在当日免费额度已用尽的情况下再次导出 → **200 ZIP 135,656 字节**；给 test5#7 授权 → 列表显示「生效中 / 验收测试 / 操作人 test3」，`export_plan_for_user(7)` 返回 `granted`；撤销后列表清空、档位恢复 `free`；弹窗含用户远程搜索与两个时间选择器，页面 console 0；限免口径复核定稿为订阅档（`granted` 20 包/日、管理员 `admin` 不限），实测 `granted packs=20 items=50`、`admin unlimited=true`
  - [x] 知识库条目页引用与相关条目（2026-11-14，`573f33a` + `cf346c7` + `46b4096`）：`api/kb.php` 详情响应新增 `related`（同类型优先、不足补最新、排除自身，最多 4 条）；`KbDetailView` 增加「引用格式」区块（GB/T 7714 与 APA 7 两版，作者缺省「陆筒」，链接取当前站点 `/kb/:id`）与「相关条目」列表。type-check / lint 无新增告警，构建 25.0s，部署 `.build-info` = `2026-11-14 18:26 / 46b4096`。浏览器实测 `/kb/1`：GB/T 文本为「陆筒. 开放许可速查…[EB/OL]. 陆筒分享, 2026-11-12. https://测试站/kb/1.」、APA 为「(2026, 11月12日)…」；点复制返回「已复制 GB/T 7714 引用」；相关条目列出「图标和 SVG 素材能直接改颜色吗」与「NASA 素材怎么找…」，console 0。注：库内仅 3 条且类型各异，纯同类型查询会为空，故排序改为同类型优先再补最新
  - [x] 知识库后台编辑与发布（2026-11-14，`465ddba`）：新增 `api/admin/kb.php`（列表含草稿 / 详情 / 许可字典 `action=meta` / 保存 / 发布下架 / 删除草稿；`require_admin` + CSRF + `admin_log`，标题唯一冲突转 422，首次发布才写 `published_at`）；后台 `/admin/kb` 页面（状态与类型筛选、搜索、分页、Markdown 正文编辑、许可下拉、标签与关联素材逗号输入、存草稿 / 保存并发布、草稿删除二次确认），菜单挂在「内容管理 → 知识库」，新增模块权限键 `kb`。`php -l` / `type-check` / `lint` 全绿（仅 KbDetailView 2 条预期 v-html 警告），构建 21.3s，部署 `.build-info` = `2026-11-14 18:30 / 465ddba`。实测：未登录 401；登录后后台列表 3 条；新建草稿 id=7 → 后台 4 条、前台检索 0 条；发布 → 前台 1 条；下架 + 删除 → 后台回到 3 条（测试数据已清理）；编辑弹窗回填问答条目（标题 17 字、摘要 75 字、许可 CC BY 4.0 tier 1），2 个 textarea / 2 个下拉 / 三个操作按钮齐全；页面 console 0

- [x] **W8 Agent 工具、预算刹车、前台助手页与后台控制台**
  - [x] 运行时与工具（2026-11-14）：新增 `sql/2026_11_15_agent_runs.sql`（`agent_runs` 一次运行一行 + `agent_steps` 一步一行，含 `idx_user_day` / `idx_anon_day`）+ `scripts/agent_runs_migrate.php`（幂等，测试库已执行）；`api/agent/budget_lib.php`（四道刹车：步数 ≤4、免费 20 次/日、单步 30s / 整轮 90s、单轮成本 ≤¥0.05；身份键登录按 uid、匿名按 `client_ip()`+UA 哈希）；`api/agent/tool_registry.php`（4 个只读工具 `search_assets` / `get_asset` / `check_license` / `search_kb`，入参白名单 + 结果统一 `{ok,data,refs,summary,ui,error}`，文本经 `ai_guard_neutralize`）；`api/agent/agent_run.php`（SSE 入口：meta → thinking → plan → 每步 tool_call/observation/ui → delta → done，含 `run_id` / `cost` / `ai_generated`；规划用 LLM JSON、失败回退关键词规则；回答只依据工具摘要，超时/超成本降级为摘要）；`api/sse_stream_lib.php` 事件白名单扩到 10 个（新增 `plan` / `observation` / `artifact` / `ui`，老前端 default 忽略已实测不崩）；`output/API接口文档.md` 增加 W8 契约段。`php -l` 5 文件全绿，`scripts/agent_tools_selftest.php` **47/47 通过**（工具白名单、非法入参、CC0/可商用/16:9 口径、许可四要素、额度 19/20、成本与时间刹车、SSE 白名单、轨迹写入）。HTTP 实测（服务器本机走 origin）：剧本 A「找 8 张可商用 16:9」→ plan 1 步、命中 2 条且全部 CC0/可商用/比例正确、回答如实说明不足 8 张（库内 CC0+16:9 仅 2 条）；剧本 B「素材 3334 能印在包装上吗」→ get_asset + check_license 两步，结论与 `licenses` 表一致（CC0 可商用/无需署名/可下载/可导出）并带「不构成法律意见」提示，`sources` 已按 kind+id 去重；错误路径：GET → `method_not_allowed`、1 字目标 → `bad_request`、同 IP 第 9 次/分钟 → `rate_limited`（retry_after 59）、当日第 21 次 → `quota_exceeded`（used/limit/retry_after/upgrade）。测试产生的 `agent_runs` / `agent_steps` 已清空（0/0）
  - [x] 前台助手页与四帧渲染（2026-11-14，`05974ce` + `ee59dc6` + `39ea13f`）：新增 `/assistant`（`AssistantView`）与 `AssistantUiBlocks`——`useAi.ts` 增加 `streamAgent()` 并透传 `plan` / `observation` / `artifact` / `ui` 四个回调（沿用同一 SSE 解析与 CSRF 自愈）；页面渲染计划条、每步执行摘要、流式正文、停止/重试、来源列表、执行步数与估算成本，额度按 `meta` + 成功收尾本地 +1 展示；卡片支持 `asset_cards` / `asset_card` / `license_card` / `kb_cards`，未知块类型静默忽略，图片加载失败只隐藏图片。入口：悬浮客服右上「全屏」、⌘K 快捷导航、`/assistant?q=`；测试站 `nav_items.json` 仍是 5 项（未改数据，导航管理可自行添加）。后端顺带修 `search_kb` 整句检索：0 命中时按空格/标点拆核心词再 OR 一次（`39ea13f`），并把「q 只放核心名词」写进规划提示词。type-check / lint 全绿（仅 KbDetailView 2 条预期 v-html 警告），构建 53.7s，部署 `.build-info` = `2026-11-14 20:34 / ee59dc6`。浏览器实测：A「找 8 张可商用 16:9」→ 1 步计划 + 2 张素材卡（CC0 / 可商用 / 3400×1897）+ 2 条来源 + ¥0.0015；B「素材 3334 能印包装吗」→ 2 步计划 + 素材卡 + 许可卡（可商用 / 无需署名 / 允许下载 / 允许导出）+「不构成法律意见」；KB 问题修正后命中「开放许可速查」卡并给出 CC0 与 CC BY 的署名差异；额度 `3/20 → 4/20` 随运行递增；相关页 console 0；测试轨迹已清空（0/0）
  - [x] 后台「筒长」Agent 与控制台（2026-11-14，`d3eda5c` + `089cf50` + `2f59293`）：新增 `api/agent/admin_tools.php`（`asset_stats` / `audit_batch` / `weekly_report` / `search_assets_admin`，全部只读，UI 块 `stat_cards` / `audit_list` / `asset_rows` / `report_card`）、`api/agent/admin_run.php`（同四帧 SSE；`sse_require_admin(false)` + 模块权限 `agent` + CSRF；限流 4 次/分、额度 100 次/日，`agent='admin'`；写操作工具不提供）与 `api/admin/agent_console.php`（概览 / Top 工具 / 趋势 / 最近 20 条 / 单次回放，`require_backend` 观察者可读）；`api/config.php` 增 `agent` 模块与 `admin_run.php` 映射，`budget_lib` 增后台额度与按端统计。后台新增 `/admin/agent`（KPI 5 项、筒长对话、Top 工具、最近运行、回放抽屉），菜单挂「运营互动」，权限键 `agent`；`useAi` 增 `streamAdminAgent()`，前端 UI 块渲染器 `AdminAgentBlocks`。`php -l` 全绿，`agent_tools_selftest.php` 扩到 **65/65 通过**（后台 4 工具 / 非法入参 / 只读拒绝 / 100 次额度）。HTTP 实测（test3 超管）：概况 → `stat_cards` + 1 步 ¥0.0015；初筛 → `audit_list`（当前 0 条待处理）；周报 → `report_card` 11 项；控制台 `runs=3 / success_rate=100 / avg_steps=1 / avg_cost=0.0014`，回放抽屉显示步骤与参数。浏览器实测：KPI、Top 工具、最近运行、周报卡与素材概况卡正常，回放抽屉可打开，console 0；测试轨迹已清空（0/0）。写操作（采集 / 批量打标）按 §10.6 留待后续版本（需 super_admin + 二次确认）

- [x] **W10 会员与订单骨架（2026-11-14，`12c7e77` + `ccd9132`）**
  - [x] 库与套餐：`sql/2026_11_14_billing.sql` + `scripts/billing_migrate.php`（幂等）建 `plans` / `orders` / `subscriptions` / `billing_redeem_codes`，种子 4 档：free（1 包/日、6 张、助手 20）、creator（¥19/168、20/50、200）、pro（¥49/468、50/100、500）、team（¥1980/年、200/200、2000，`is_public=0` 仅后台开通）。本机库与测试库均已执行（`plans` 4 条、`--check` 通过）；**生产库尚未执行**。
  - [x] 后端：`api/billing_lib.php`（套餐归一、生效订阅解析、自然月顺延、订单号、下单、幂等入账、兑换码事务核销；表缺失时一律按免费档降级）+ `api/pricing.php`（公开套餐）+ `api/billing.php`（`me` / `create_order` / `redeem` / `notify`）+ `api/admin/billing.php`（概览 / 订单分页 / 兑换码 / 保存套餐 / 手动开通 / 退订 / 退款 / 批量生成码），`ADMIN_MODULES` 新增 `billing`。`export_lib` 增 `export_quota_for()`，`export_plan_for_user()` 改为「管理员 → 限免 → 订阅 → free」；`budget_lib` 登录额度改读套餐（匿名仍 20）。导出超额文案由「今日免费额度」改为「今日导出额度」。
  - [x] 前端：`/pricing`（月/年切换、三档对比、兑换码、当前套餐与今日用量、team 转「联系我们」）、后台 `/admin/billing`（4 项 KPI + 订单/套餐/订阅/兑换码四个 tab、手动开通、退款、退订、生成码）、`NavBar` 固定「会员」入口（进主菜单、不依赖 `nav_items.json`）、`ProfileView` 头部一行「我的套餐 + 今日用量」。`api/billing.ts` 含前台与后台两套方法。
  - [x] 验证：`php -l` 10 文件全绿；`billing_selftest.php` **64/64**（含「兜底套餐与 `export_quota()` 数值防漂移」、SQLite 读路径验证套餐驱动额度、月末顺延边界、兑换码字符集与订单号格式）；`export_quota_selftest.php` **40/40**；`type-check` / `lint` 全绿（仅 KbDetailView 2 条预期 v-html 警告）；构建 53.3s。本机 HTTP：`/api/pricing.php` 200 且 4 档数据与种子一致、未登录 `billing?me` 与 `admin/billing` 均 401。本地冒烟（临时脚本已删）：兑换 → 订阅 creator → 同码二次被拒 → 顺延 +2 月 → 支付回调两次（`paid` / `already_paid`）→ 清理归零，全过。浏览器（临时 5174，代理指本机 8080）：`/pricing` 三张卡、按年 168/468、导航「会员」可点、console 0。`output/API接口文档.md` 追加 W10 契约段。
  - [x] 测试站上线（2026-11-14）：推 `origin/master`（`ccd9132`）后 webhook 已拉到同一提交；测试库执行 `billing_migrate.php --yes`（四表 + 4 条套餐，`--check` 通过）；`npm run build` 后 tar+scp 替换 `frontend/dist`，`.build-info` = `2026-11-14 21:54:26 / 12c7e77`，旧产物备份 `frontend/dist_bak_20261114_2056`。实测：`/api/pricing.php` 200（三档价格与额度同种子）、未登录 `billing?me` 与 `admin/billing` 均 401、`/pricing` 三张卡 + 导航「会员」+ console 0；后台 `overview` / `orders` / `codes` 用超管 CLI 探针在服务器上均 200；随后用 `test3` 做了浏览器回归（为登录临时重置密码，**跑完已还原原 hash**）：`/admin/billing` KPI 4 项、四个 tab、套餐四行（免费/创作者/专业/团队的价格与额度）全部正确，183 条请求无 4xx/5xx、console 0，未触发任何写操作；`/assets`、`/assistant`、`/api/assets.php` 均 200（无回归）。生产未发布。

- [x] **模拟支付收银台（2026-11-17）**
  - 后端：`api/billing_lib.php` 新增 `billing_mock_pay_enabled()`（读环境变量 `BILLING_MOCK_PAY`，默认开启，`0/false/off/no` 关闭）；`api/billing.php` 新增 `mock_pay`：登录 + 邮箱已验证 + CSRF + 10 次/分限流，只认本人 `pending` 订单，复用既有 `billing_mark_paid()` 幂等入账，`pay_channel=mock`，并记 `admin_log('billing_mock_pay')`；`create_order` 的 `pay_mode` 改为 `mock`；`api/pricing.php` 的 `payment.mode=mock` 并提示「演示环境不产生真实扣款」。
  - 前端：`/pricing` 下单后弹「收银台 · 模拟支付」浮层（套餐 / 周期 / 金额 / 订单号 + 取消 / 模拟支付成功），成功即刷新当前套餐与今日额度；后台订单表新增「支付渠道」列（`mock` 显示「模拟支付」）。
  - 验证：`php -l` 3 文件通过；`scripts/billing_selftest.php` **68/68**（新增模拟支付开关 4 条断言）；`type-check` / `lint` / `build` 全绿。
  - 生产部署：**已部署生产站，测试站未部署**；上传 `api/billing.php` / `api/billing_lib.php` / `api/pricing.php` 与最新 dist（入口 `index-1CRfWZiH.js`），三个 PHP 文件与本地 SHA256 一致。生产 `/api/pricing.php` 已返回 `payment.mode=mock`，旧「支付通道接入中」提示不再出现；部署后重建 sitemap，共 **3483 条 URL**。
  - 生产验收：浏览器完成「下单 → 取消 → 再下单 → 模拟支付成功」，收银台正常关闭，套餐立即刷新至 2026-12-17；数据库确认订单 `paid`、渠道 `mock`，后台新文案与「支付渠道」列正常。独立 API 验证：跨用户订单 404、重复支付 422 且不再次顺延、无效 CSRF 403、未登录 401。验收订单与新建订阅均已清理并恢复未订阅状态，部署前已有的两笔 pending 订单保留。
  - 口径：模拟支付是演示能力，不接任何渠道、不产生扣款；公开站点若不想被免费开通，设 `BILLING_MOCK_PAY=0` 关闭。真实支付仍走 `notify`（需 `BILLING_NOTIFY_SECRET`）。

- [x] **W11 投诉与许可合规闭环（2026-11-14，`d2d88cf`）**
  - [x] 库与后端：`sql/2026_11_14_complaints.sql` + `scripts/complaints_migrate.php`（本机与测试库均已执行）；`api/complaint_lib.php`（回执编号、48h SLA、联系方式与证据校验）；`api/complaints.php`（公开 `meta` + 提交，5 次/小时限流，表缺失返回 503 并给备用渠道）；`api/admin/complaints.php`（`summary` / `list` / `handle`，`require_admin` + CSRF + `admin_log`，权限键 `complaints`）。下架把原状态记入 `asset_prev_status`，恢复时按原状态回滚，不直接强推 `published`。
  - [x] 前端：`/complaint` 公开页（关联素材标题、类型、联系方式、说明、证据链接、回执编号与截止时间）；`/admin/complaints`（4 项 KPI、状态/类型/关键词筛选、SLA 剩余与超时、处置弹窗）；素材详情许可卡下加「提交投诉」、页脚加「版权投诉」、隐私页第九节补 48h 承诺与站内入口。
  - [x] 验证：`php -l` 6 文件全绿；`complaint_selftest.php` **28/28**（编号格式、SLA 边界、联系方式、证据链接）；`type-check` / `lint` 全绿（仅既有 2 条 v-html 警告）；构建 53.7s，测试站 `.build-info` = `2026-11-14 22:13:09 / d2d88cf`，旧产物备份 `dist_bak_20261114_2213`（另有 20:56 一份）。浏览器实测：`/assets/3250` →「提交投诉」→ 关联素材标题正确 → 提交得回执 `LT261114BJEU7M`（截止 2026-11-16 22:15:49）；后台 `test3` 处置为「已处置 + 下架素材」后 `/assets/3250` 变「素材不存在或未公开」，再「恢复上架」后标题 / CC0 / 来源全部恢复。回归工单与临时改动已清理（`complaints` 0 条、素材状态 `license_checked`、test3 密码 hash 已还原）。

- [x] **W11 SEO / 质量分 / 性能（2026-11-14，`468d8df` + `8c318bb`）**
  - [x] 质量分：`crawler/quality.php`（分辨率 40% + 元数据 25% + 来源 20% + 许可 15%，0–5 分，发布门槛 3.0；方案里的「构图 15%」用「许可完整度」替代）；采集入库即写 `quality_score`；`scripts/recompute_quality.php` 支持预览 / `--yes` / `--limit`，`scripts/quality_selftest.php` **22/22**。测试库回填 3339 条：min 2.14 / max 5.00 / avg 3.96，≥3 分 3151 条、<3 分 188 条（多为 Met 早期缺尺寸条目）。`sort=quality` 首屏由 16K HDRI 占位，和 `latest` 已有明显区分。
  - [x] SEO：`frontend/src/composables/useSeo.ts` 统一注入 canonical / description / JSON-LD；素材详情出 `ImageObject`，知识条目出 `Article`，列表页补 canonical；首页 title/description 改「陆筒分享」口径；`robots.txt` 补 `/profile`、`/messages`、`/assets/submit`；`scripts/gen_sitemap.php` 生成 3244 条（9 静态 + 3232 素材 + 3 条目，`text/xml`、XML 解析通过），`frontend/public/sitemap.xml` 改为不含 `/gallery` 的兜底；README 计划任务补 sitemap 与质量分两条。
  - [x] 性能：前台路由统一懒加载，首屏 JS 424KB→125.9KB（gzip 153.6→46.2KB），首屏合计 gzip ≈93KB（目标 ≤180KB）；`/assets` 加载态改 12 个骨架卡 + 卡片文字区定高 + 标题改 h2。检索 P95（测试站 100 次串行）：latest 35ms / quality 52ms / relevance 54ms（目标 ≤300ms）。移动端 Lighthouse `/assets`：performance **98**（77→98）、accessibility 100、best-practices 100、SEO 100；FCP 1.53s / LCP 2.15s / TBT 80ms / CLS **0.044**（0.395→0.044）。
  - [x] 测试站部署：`.build-info` = `2026-11-14 22:56:30 / 8c318bb`，旧产物备份 `dist_bak_20261114_2244`、`dist_bak_20261114_2256`；服务器已跑质量回填与 sitemap 重建；浏览器复验 `/assets/3250` 的 title / canonical / `ImageObject`、`/kb/1` 的 canonical / `Article` 均正确，两页 console 0。

- [x] **W12 生产发布（2026-11-14，`df52490`）**
  - [x] 发布前：生产库 `backup_db.php` 备份 `db_20261114_225314.sql.gz`（0.09MB）；`git push prod master` 130 个提交（`e06d67c → 510b0ac`），生产 webhook 已拉到 `df52490`。
  - [x] 迁移：生产库依次执行 `billing_migrate`（4 套餐）、`complaints_migrate`、`agent_runs_migrate`、`asset_interactions_migrate`、`asset_submissions_migrate`、`export_packs_migrate`、`export_grants_migrate`；补充核验 20 张依赖表全部存在。
  - [x] 数据与产物：`recompute_quality.php --yes` 重算 5 条；`npm run build`（27.7s）后 tar+scp 替换 `frontend/dist`，`.build-info` = `2026-11-14 22:57:40 / df52490`，旧产物备份 `frontend/dist_bak_20261114_2258`；生产与测试站均重建 sitemap（17 / 3244 条）。
  - [x] 计划任务：向 root crontab 追加 `gen_sitemap.php`（05:00）与 `recompute_quality.php --yes`（04:00），改前备份 `crontab_backup_20261114.txt`。
  - [x] 旧路径：SPA 路由补 `/gallery → /assets`、`/upload → /assets/submit`、`/artwork/:id → /assets/:id`，首页路由标题统一「陆筒分享」。
  - [x] 源站验证（`curl -k -H Host:luoteng.top https://127.0.0.1`）：`/` `/assets` `/kb` `/pricing` `/complaint` `/sitemap.xml` `/robots.txt` 均 200；`/api/pricing.php` 200（3 档）、`/api/complaints.php?action=meta` 200、`/api/assets.php` 200、未登录 `billing?me` 与 `admin/complaints` 均 401；首页 title 已是「陆筒分享 · 开放许可的素材与知识库」。
  - [x] 素材同步（2026-11-14）：从 `luoteng_test` 同步公开素材到生产——sources 2 个新增（nasa / cleveland）、tags 4388 个、assets 3227 条（跳过 5 条生产已有）、asset_files 2642 条、asset_tags 17348 条；重算质量分 3232 条（avg 4.01，<3 分 97 条），重建 sitemap 3244 条。公网复核：`/api/assets.php` total=3232、首条详情与详情页 200、缩略图 200。
  - [ ] **未完成（外部阻塞）**：公网 `https://luoteng.top` 已恢复（www 单跳 301 → apex 200）；剩余可选项仅为「www 作为主域」——需先把 CDN www 源站端口改 443，再把源站 80 规则从 apex 改回 `$host`。

- [x] 邮箱验证 / 忘记密码链路的人工验收（`EMAIL_AUTH_CHECKLIST.md` 第 7 章，7.8 → 7.19）
  - 2026-11-15 完成 7.8 / 7.9 / 7.11 / 7.12 / 7.13 / 7.19：防枚举同文案、重复邮箱 409、存量空邮箱用户绑定闭环、观察者引导到 `/bind-email` 后验证回后台、375/414px 四页无横向溢出且按钮 ≥44px、近 48h 无发信失败
  - 2026-11-15 完成 7.16：DirectMail 控制台 DKIM / SPF / DMARC / MX 均验证通过；经阿里云公共 DNS `223.5.5.5` 复查四项记录全部生效，其中 DKIM 为 `aliyun-cn-hangzhou._domainkey.mail.luoteng.top`，DMARC 为 `_dmarc.mail.luoteng.top`；第 7 章全部收口

## 下一步

**前端改版按 `设计稿/施工提示词.md` 分批推进：批次 0–8 已提交（末尾为 `4cd2dac` / `6897b85`），子批 9.1 `b3828c1`、9.2 `c984b7f`、9.3 `455f814`、9.4 `eaac0b2`、9.5 `7bc2668` 已提交。子批 9.6 消息页与通知铃铛已本地完成并通过三绿、375/768/1440/浅色实测，等待本次显式提交（白名单仅 `frontend/src/views/MessagesView.vue`、`frontend/src/components/MessageBell.vue` 与 `STATE.md`，建议提交信息 `refactor(messages): 消息页与通知铃铛套用个人中心骨架`）。提交后继续 9.7（404 / 维护页）单卡片收尾，再按施工提示词做全站验收；仍一组一停、验证后等显式提交。**

0. **W10 上线前置（硬顺序）**：发布新代码前先执行 `php scripts/billing_migrate.php --yes`（或 mysql 跑 `sql/2026_11_14_billing.sql`），否则 `/pricing` 能看、下单与兑换会 500；「会员」是 `NavBar` 的全局固定入口，发布节奏必须跟迁移一致。真实支付（支付宝 / 微信）仍需商户资质与密钥：接之前先配 `BILLING_NOTIFY_SECRET`，再用 `action=notify` 联调，回调已按 `order_no` 幂等。后台 `/admin/billing` 已用 `test3` 做过浏览器回归，无需重复。
1. 陆筒分享 W3 收尾：**测试站已全部跑通**（`/assets` 列表与详情、`/kb`、CMA 138 条、许可卡与下载链接均实测通过），按用户指示**生产暂缓**；后续动生产时再执行 `sql/2026_11_13_add_cleveland_source.sql`、发布 `crawler/sources/cleveland.php` 并跑一轮。`/kb` 译文落库仍需登录后人工验收（`SELECT ai_translation, ai_assisted FROM kb_entries WHERE id=1;`）；Openverse 已因 DNS 污染放弃、Smithsonian 因无媒体直链不接入，两份快照已写明结论（`docs/licenses/` 图源侧收口）
2. CDN 证书续期属运维操作，凭据与私钥由维护者本地持有、不入仓库。
3. 邮箱验证 / 忘记密码第 7 章 **已全部收口（2026-11-15）**：7.8–7.19 全部通过，DKIM / SPF / DMARC / MX 四项 DNS 均已生效；无后续待办
4. 端侧推理（P1-3 嵌入 / P1-4 分类）：**评估已完成，结论是本期不立项**（`docs/audits/2026-11-14-ondevice-inference.md`）。线上实时端侧模型会带来数十 MB 级首访下载，与移动端 87 分目标冲突；P1-4 由「敏感词 + 云端 LLM 审核 + 人工」覆盖，端侧分类不提升可信度。二期若启动只走「构建期离线向量化」，重估条件见文档 §7
5. 渐进 TS：**2026-11-14 完成 100%（138/138）**，`frontend/src` 下 91 个 `.vue` 全部为 `lang="ts"`、47 个 `.ts`，`.js` 已清零；后续按 TS 规范维护，不再有批量迁移任务
6. 陆筒分享 W6 **已落地**（`7bb6ac5` + `b87fcae`）：导出接口、额度表、清单、详情页入口与后台「导出限免」全部可用。管理员/超管永久不限包数，指定用户可按起止时间限免（有效期内 20 包/日）；超管天然可改，普通管理员需勾选 `export` 模块权限。剩余两项未用真实数据覆盖：邮箱未验证 403（需未验证账号）、CC BY 不可导出 422（需 tier=1 素材）。**W8 已全部完成**：前台 `/assistant` 四帧 + 卡片、后台「筒长」只读 Agent、Agent 控制台（KPI / Top 工具 / 最近运行 / 回放）。后续若要开放写操作工具（采集 / 批量打标 / 许可修改），按 §10.6 必须 `super_admin` + 二次确认，并先补「建议→人工采纳」的落库流程。另 `assets.quality_score` 已在 W11 补齐（见上条），「质量优先」已有区分度；但库内 CC0 + 16:9 仍仅 2 条，剧本 A 的「8 张」只能靠扩充采集量满足
7. **生产收尾（可选）**：①若要让 www 作为主域：CDN www 源站端口改 443，然后把源站 80 的跳转从 `https://luoteng.top` 改回 `$host`；②生产复跑检索 P95 与移动端 Lighthouse（测试站已达标：P95 ≤54ms、Lighthouse 98/100/100/100）；③生产素材已同步（3232 条），后续新增量走 crawler 或再次同步。
8. **M1 剩余验收**：M1-1 只读审计已完成，但 M1 总验收未完成。3339 条素材 pHash 全部缺失，需另行确认补算与覆盖策略后才能产生图像哈希候选；151 组 / 498 对标题作者候选只能人工复核，不能自动写 `duplicate_of`。五源各至少 1000 条、随机 20 条元数据核验、连续 2 小时采集无内存增长仍未闭环；W1–W2 的 `published`、同批复跑、备份回滚演练等字面验收差异也不由本审计替代。
9. **素材题材标签（已完成 2026-11-16）**：测试库与生产库均已补标，生产 3232 条 100% 覆盖、单素材单题材、普通标签 17372 条不变；补标脚本生产需显式 `--allow-prod`。生产根路径 CDN 旧 301 缓存已于 2026-11-16 晚自然失效（`https://luoteng.top/` 直接 200 并返回新入口），无需再刷。库内历史 `mail_logs` / `notifications` / `artworks` 仍有旧品牌词，属历史数据，未批量改写。

## 已知坑

| 现象 | 原因 | 绕过方式 |
|---|---|---|
| 新许可快捷问题在无 AI 的 FAQ 兜底中答非所问 | `faq_groups()` 按数组顺序首个关键词命中即返回；「商用被投诉了怎么办」先命中「商用」，CC0/CC BY 区别问没有对应关键词 | 主路径 SSE/AI 不受影响；若要严格验收离线兜底，需单独修改 `api/chatbot_prompt_lib.php` 的关键词或匹配优先级，前端批次不越界改 `api/**` |
| LicenseBadge 浅色态直接使用 `--lic-free` / `--lic-attribution` 时对比度不足 | 10% 同色透明底会同时压暗衬底；实测 free 3.74、attribution 4.06，低于 4.5:1 | 组件浅色态用 `color-mix(in srgb, var(--lic-*) ..., var(--text))` 加深；新增许可徽章必须在真实透明底上复测，不能只对纯白底计算 |
| 移动端固定底栏互相遮挡（批次 8） | `MobileTabBar`（z-90，≤639px）、详情操作条（z-50，≤760px）、ChatBot（z-1000）、BackToTop（z-900）各自 `bottom:0/14` 定位；固定元素不占文档流，页面内 padding 推不到布局外层的 FooterBar | 统一消费 `--mobile-tabbar-height`（64px，≥640px 为 0）+ `env(safe-area-inset-bottom)`；详情页用 `.app-wrapper:has(.mobile-action-bar)` 在外层补操作条高度；新增任何移动端 fixed 底栏必须在 375px 做 `elementFromPoint` 命中与滚到底页脚检查 |
| Playwright MCP 启动 Chromium 失败，提示缺少 `chromium_headless_shell-1200` | 本机 Playwright 浏览器二进制未安装或版本已更新 | 不为单次视觉检查新增安装；改用 Chrome DevTools MCP 连接本机 Chrome，或在明确需要时执行 `npx playwright install chromium` |
| 生产首页 `/` 301 跳回自身，`/assets`、`/kb` 正常 | 阿里云 CDN 缓存了早期回源 80 时产生的 301；源站现在 https 直出 200、回源端口 443 | 在 CDN 控制台刷新根 URL `/`，不要删源站配置；判断依据看 `x-cache: HIT` 与 `location: https://luoteng.top/` |
| 后台按钮报「服务器响应异常（非 JSON）」，接口 400 | 阿里云 CDN 不接受 PATCH，直接回 `400` + `X-Swift-Error: request parse msg error`，请求未到 PHP | 前端统一走 `POST + X-HTTP-Method-Override`（`useApi` 已封装），后端 `api/config.php` 入口还原方法；新增写接口不要用 PATCH + 自定义 fetch 绕开该封装 |
| 素材卡片缩略图全破，请求 `xxx.640x.svg` 返回 404 | `thumbSrcset()` 给 SVG 也派生 640x/1280x 光栅变体，后端 `image_generate_thumb` 只对位图生成 | `thumbSrcset` 对 `.svg` 直接返回空串、回退单 `src`（`d2b78c9`）；新页面统一走该工具，不要自己拼 srcset |
| 生产库有 2642 条 IconPark 素材，缩略图整批 404 | 素材同步只灌了数据库，`/uploads/share/iconpark/` 目录没跟着同步，服务器上目录根本不存在 | 同步素材必须同时同步 `uploads/share/<source>/`；生产已补齐 2642 个 SVG（`www:www`、644/755）；排查先 `ls` 目录再怀疑接口 |
| 题材补标写了 3339 条，复查却显示 0 覆盖 | 题材 slug 用连字符 `topic-<code>`，SQL 里却写 `LIKE 'topic\_%'`（下划线转义），永不匹配 | 受控题材一律用 `LIKE 'topic-%'` 匹配；`_` 是单字符通配，不是 slug 分隔符 |
| 审计显示 pHash 候选为 0，但实际没有完成图像判重 | 有效 pHash 为 0 时没有哈希对可比较 | 先看有效 / 缺失 / 非法覆盖；缺失或非法值不参与距离计算，0 候选不能解释为不存在重复图片 |
| 审计前后状态分布数值相同，严格数组比较却失败 | MySQL ENUM 的 `ORDER BY status` 按定义顺序而非字典序返回 | 对状态关联数组先 `ksort()` 再严格比较，避免把键顺序差异误判为数据变化 |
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
| 服务器 `/usr/bin/php` 跑 HTTP 自测全红 | 它是 PHP 8.3 且未启用 curl，与站点 php-fpm 不是同一安装 | 走 HTTP 的自测显式用 `<php-bin>`；纯 PDO 脚本两者皆可 |
| Met 采集返回 404 / 空结果 | `/public/collection/v1/search` 已于 2026-10-01 下线 | 改用 `/public/collection/v1.1/search`，且 `offset + limit ≤ 10000` |
| 采集插库报 1064，错误指向 `cursor` 附近 | `cursor` 是 MySQL 8.0 保留字，SQL 里列名未加反引号 | `ingest_jobs` 相关 SQL 的列名一律用反引号包裹 |
| 采集报 `Call to undefined function mb_strtolower()` | 服务器 `/usr/bin/php` 8.3 未启用 mbstring，站点 php-fpm 8.2 才有 | 采集用 `<php-bin>`；代码已加 `function_exists` 降级 |
| IconPark 落盘 SVG 是半截、含 `' + '` 或 `props.xxx` | npm 包 ES 模块里 SVG 是字符串拼接，带 `props.size` 等占位 | 抽 `<svg>` 后先替换 props 默认值，再删 `' + '` 连接符 |
| IconPark 的 SVG 写到 `/tmp/uploads` 而非站点目录 | 适配器在 `crawler/sources/`，到项目根是 2 层却写了 3 层 | 用 `dirname(__DIR__, 2)` |
| Poly Haven 取文件时键名对不上 | `files` 树里纹理是 `Diffuse`（大写），HDRI 是 `hdri`（小写）；分辨率分 1k/2k/4k/8k | 按类型分别取路径并逐级回退，不要用统一键名 |
| Poly Haven 的 `type` 含义不明 | 0 = HDRI、1 = 纹理、2 = 模型（实测） | 模型暂不接，遇 type=2 记 `unsupported_type` |
| 新页面在深色主题下浅底浅字 | 样式写死 `#fff`/`#fafafa` 背景，文字继承暗色主题的浅色 `--text`，对比度低至 1.17:1 | 素材相关页面一律用 `var(--surface)/var(--text)/var(--text-dim)/var(--text-3)/var(--line)`，禁止写死浅色 |
| 发版后访客仍看到旧样式 | `index.html` 响应只有 `ETag`/`Last-Modified`，没有 `Cache-Control`，浏览器缓存旧 HTML 引用旧 CSS | 发版后需硬刷新；后续给 HTML 加 `Cache-Control: no-cache` |
| `/assets` 路由打不开（301 到目录） | 构建产物目录默认叫 `dist/assets`，nginx `try_files $uri $uri/` 先把 `/assets` 301 到物理目录 | `vite.config.js` 的 `assetsDir` 已改为 `static`，勿改回 |
| Smithsonian Open Access 取不到图 | API 的 search / content 都不返回 `online_media`；记录页 403；`/media/{id}` 404；只有 `online_media_type` 标记与 `guid` | 素材库不接 Smithsonian；若以后拿到 `idsId` 再评估 IIIF |
| 迁移脚本执行第一条 SQL 就报 1064，错误位置指向中文注释结尾 | `preg_split('/\R/')` 未加 `/u` 时，PCRE 会把 UTF-8 多字节里的 `0x85`（NEL，例如「全」= `E5 85 A8` 的第二个字节）当成换行，把注释从中间劈开 | 按真实换行切：`preg_split('/\r\n|\n|\r/')`；再只执行以 `CREATE/INSERT/...` 开头的段（`scripts/agent_runs_migrate.php` 已改） |
| 匿名额度怎么刷都不涨（每次 `used` 都是 0） | 按 `session_id()` 统计，但不带 Cookie 的客户端每次请求都是新会话，等于每次「第一次」 | 匿名额度键改为 `client_ip()` + User-Agent 哈希（`agent_anon_key()`）；同一 NAT 共用额度是可接受的代价 |
| Agent 规划出的 `search_assets` 参数总是 0 命中 | 模型把「可商用」「16:9」「8 张」「背景图」全塞进 `q`，而素材标题是英文/主题词 | 规划提示词明确 `q` 只放主题词；规则回退也过滤数量、比例、用途词（`agent_goal_keywords()`） |
| 助手问「CC0 和 CC BY 有什么区别」却回答「知识库无覆盖」 | 规划器把整句问题当 `q`，`LIKE '%整句%'` 必然 0 命中；明明有《开放许可速查》条目 | `search_kb` 首次 0 命中时按空格/标点拆词、去掉词尾问法后再 OR 一次；提示词要求 `q` 只放核心名词（`39ea13f`） |
| 后台新页面数据全是空，KPI 显示「加载中」 | `useApi().get()` 返回的是 `{ success, data, message }` 信封，直接 `res.xxx` 永远 undefined | 读接口先解包：`const payload = res.data ?? res`；`AdminAgentView` 已加 `unwrapData()` |
| 后台 Agent 对话报 404 / 「回答中断了」 | 流式端点实际在 `api/agent/admin_run.php`，前端误写成 `/admin/agent_run.php` | 前端路径统一 `/agent/admin_run.php`；新增后台 Agent 端点时先核对文件所在目录 |
| 采集限速一直是 1 req/s | `http_get()` 内部无参调用 `crawler_throttle()`，只读全局 `req_per_sec`，没读 `sources.rate_per_sec` | 已加 `crawler_set_rate()`，`run.php` 在加载源后按其 `rate_per_sec` 设置 |
| NASA 部分直链含空格 | 少数 `nasa_id` 自带空格（如 `Moon to Mars ...`），直链原样带空格 | 适配器统一替换为 `%20`，历史数据已回填 |
| 新表 `license_code` 默认值查不到许可 | 凭印象写成 `'cc-by-4.0'`，而 `licenses.code` 实际是 `cc0` / `pd` / `by` / `by-sa` / `by-nc` / `by-nd` / `apache-2` / `custom` / `mixed` / `unknown` | 写任何 `license_code` 前先查 `licenses` 表；CC BY 4.0 对应 `by` |
| 调 `json_error()` 报参数过多 / 文案错位 | 该函数签名是 `json_error($message, $data, $code)`，不是 `($code, $message, ...)` | 只传 3 个参数，第一个就是给人看的文案 |
| AI 长文翻译被截断在半句话 | `ai-proxy.php` 的 `ai_proxy_max_tokens()` 未登记新场景 → 落 `generic` 默认 500 tokens | 新增长文本场景必须同时改 `ai_usage_scenes()` 白名单与 `ai_proxy_max_tokens()` 额度 |
| `sql/` 脚本用 mysql CLI 执行报 errno 1064 | seed 的 content 正文里有未转义 ASCII 单引号（如 `str_replace(' ', ...)`），提前闭合字符串；参数绑定写入不触发，所以测试库看不出问题 | 正文里的单引号一律写 `\'`；执行前可用"去转义后引号数是否为偶数"快速自检 |
| `scripts/agent_tools_selftest.php` 曾固定 6 项 FAIL | 本地 `luoteng_test` 缺 `kb_entries` / `asset_submissions` / `export_packs` 等表，`search_kb` / `asset_stats` / `weekly_report` 报 1146 | 2026-11-17 已按 `sql/` 补齐 8 张缺失表（含 kb_entries、asset_submissions、export_packs、asset_likes/favorites/comments、export_quota_grants、mail_logs、visit_logs），现 100/100 全绿；测试站库本身完整 |
| 本地跑小筒端到端会真的付费 | `api/ai-keys.local.php` 存在时 `ai_agent_load_keys()` 会加载真实密钥 | 契约回归加 `LUOTENG_AI_AGENT_DISABLE_KEYS=1`（`agent_run_smoke.php` 已内置探针，未生效直接中止） |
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
| 迁移脚本报 1064，位置指向 `SHOW TABLES LIKE ?` | MySQL 不支持在 `SHOW TABLES LIKE` 里用占位符 | 查表存在性走 `information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?`（`billing_migrate.php` 已改） |
| 前端拿不到新接口数据，`res.data.plans` 是 undefined | `useApi` 会把旧格式 `{ok:...}` 归一成 `{success, data: 整个响应体}`，字段挂在 `res.data` 下 | 读旧格式接口先解包：`const p = res.data as {...}`，不要直接 `res.plans` |
| 本地页面访问新接口 404（`404 Not Found nginx`） | `frontend/.env.development` 的 `VITE_API_PROXY_TARGET` 指向 `https://测试站`，新接口还没部署到测试站 | 本机验证另起一个 Vite 实例并覆盖代理：`$env:VITE_API_PROXY_TARGET='http://127.0.0.1:8080'; npx vite --port 5174` |
| 写测试用户时报 `Unknown column 'password'` | 本项目的 `users` 表密码列不叫 `password`，凭印象建用户会直接 1064 | 测试优先复用已有用户；不猜列名，先看 `information_schema.COLUMNS` |
| 临时改管理员密码后登录页报「密码为 6 位旧数字密码，或 8-20 位不含空格」 | 登录页前端有 8–20 位长度校验，超长密码在浏览器侧就被拦下（服务端未必拒绝） | 回归用临时密码控制在 8–20 位；不要用 21 位以上的串 |
| 投诉 / 会员接口在未迁移的库上 500 | 新表缺失时直接 prepare 会抛异常 | `complaints` 已显式 catch 并返回 503 + 备用渠道；上线顺序仍是先跑迁移脚本 |
| 首屏 JS 远超预算，`marked` / `DOMPurify` 混进入口包 | 路由里把 `KbDetailView` 等页面静态 import，页面依赖被算进首屏 chunk | 前台页面一律 `() => import()` 懒加载，入口只留首页与全局壳；改完用 `dist/index.html` 的 modulepreload 清单核对 |
| Lighthouse CLS 0.39，页脚被推走 | 列表加载态只有一行「加载中」，数据回来后 24 张卡把内容整体下推 | 加载态渲染与真实卡同结构的骨架（含 `aspect-ratio`）并给卡片文字区定高，实测 CLS 0.044 |
| 生产发布只跑 billing/complaints 迁移后页面仍 500 | 生产从 11-12 停更，缺的不止三张表：`asset_likes` / `asset_favorites` / `asset_comments` / `asset_submissions` / `export_packs` / `export_quota_grants` / `agent_runs` 全缺 | 发布前用 `information_schema` 逐表核验，一次跑完 7 个 `*_migrate.php`；不要凭「测试站能跑」推断生产表齐 |
| 导入 150 条论文后条目数只有 192（预期 203） | `kb_import` 按 `kb_entries.title` 幂等，不同来源的同名论文被当成同一条更新 | 这是有意的去重口径；要凑够目标条数就继续扩量导入，或给同名条目加来源后缀后再写 |
| 生产 sitemap 只有 17 条（2026-11-14 已解决） | 当时生产素材库只有 5 条演示数据；同步 3227 条后重跑 `gen_sitemap.php`，现为 3244 条 | 生成逻辑没问题；数据同步后必须重跑一次 sitemap |
| 公网 HTTPS：`www` 报 `ERR_CERT_DATE_INVALID`（2026-11-14 已解决） | 原来 `www.luoteng.top` CNAME 指向旧边缘 `a1.initmm.com`，下发 2026-11-10 过期的旧证书；现 DNS 已切到 `www.luoteng.top.w.kunlunaq.com`，边缘证书为 `CN=luoteng.top`（→ 2027-01-17） | 本地/ISP DNS 有 600s 缓存，需 `ipconfig /flushdns` + 浏览器 InPrivate 复验；后续若再报证书错误，先比对 `openssl s_client` 的 NotAfter 与当前 CNAME |
| `https://www.luoteng.top/` 301 到自己、无限跳转（2026-11-14 已解决） | 两层原因：①源站 80 原为 `return 301 https://$host`，www 回源端口 80 导致自环；②CDN 把这条 301 按 URL 缓存。已把源站 80 改为 `return 301 https://luoteng.top$request_uri`（备份 + `nginx -t` + reload），并由 CDN 刷新掉根路径缓存 | 现状：`https://www.luoteng.top/` 单跳 301 → `https://luoteng.top/` 并 200；若以后改回 www 主域，需要先把 CDN www 的源站端口改为 443，再把源站 80 规则改回 `$host` |
| 改了 `NavBar.vue` 默认导航却看不到新入口 | 前台导航以 `nav_items.json` 为准（`api/nav.php` 读取，后台「导航管理」写它），默认数组只在接口失败时兜底 | 新增入口要改 `nav_items.json`（或在后台导航管理里加），不是只改前端默认值 |
| 页面已更新但访客仍看到旧路由/404 页 | SPA 的 `index.html` 与实际 chunk 都可能被浏览器缓存，旧 JS 里没有新路由 → 渲染 NotFound | 先硬刷新；用干净浏览器上下文复验（无缓存）再判断是代码问题还是缓存问题 |
| TS 化后模板报 `aria-pressed` 类型不对 | 写成静态属性 `aria-pressed="mode === 'x'"` 时整串是字符串常量，`lang="ts"` 下按字面量类型校验，且无障碍树里值恒为真 | 布尔型 aria 属性一律用 `:aria-pressed="..."` 绑定 |
| TS 化后 `import QRCode from 'qrcode'` 报「找不到声明文件」 | `qrcode` 不带 d.ts，也未装 `@types/qrcode` | 在 `env.d.ts`（全局脚本文件）里 `declare module 'qrcode'` 补最小声明；勿在 `export {}` 的模块文件里写，否则会被当成模块增强 |
| 类型签名里的参数名被 lint 判「未使用」 | `fn: (x: number, y: number) => void` 的参数名只是类型占位，但 `no-unused-vars` 仍按变量统计 | 类型位置的占位参数一律写 `_x` / `_y`；TS 文件里 `catch (e)` 不使用时同理改可选绑定 |
| ssh 远程脚本里的 `$(date +%s)` 被本机展开 | 双引号包 ssh 命令时 PowerShell 先解析 `$()`，远程收到空值，`mv dist dist.bak.` 失败并可能半途中断 | 远程脚本整体用单引号包裹；失败后先 `ls -ld dist` 确认产物未被破坏再重跑 |
| `Invoke-RestMethod` 报 `Invalid URI: The hostname could not be parsed` | PowerShell 把 `"$base?$qs"` 里的 `$base?` 当成变量名，展开后 URL 以 `?` 开头 | 拼接时写 `${base}?${qs}` 显式界定变量名 |
| 推了代码但测试站 `git log` 还是旧提交 | Gitee webhook 未触发（不是 key 变更，也没有失败日志），源码不会自动同步 | 确认 `git status` 干净后手动 `git pull --ff-only origin master`，再核对 `grep` 目标改动是否存在 |
| 素材「相关度排序」在关键词不足 2 字时无效果 | MySQL ngram 最小分词为 2 字，单字查询 `MATCH` 恒为 0 | 接口在此时回落 `quality` 并在响应 `sort` 里回传实际排序；前端排序下拉保留「相关度优先」并加 title 说明 |
| `sort=quality` 与 `sort=latest` 结果几乎一样 | `assets.quality_score` 目前全为 0（采集侧还没打分），质量优先退化为 id 倒序 | 属数据侧未填充，不是排序 bug；接入质量分后再复验区分度 |
| 素材导出时找不到 preview 档文件 | `asset_files` 只有 `original`（2642 条 IconPark），Met / Cleveland 的缩略图是外链 URL，库里没有 preview 档 | 取材按「本地 preview→thumb→original → 来源展示图」逐级回退；不要假设 preview 一定存在 |
| 服务端取来源图时打包卡死或临时盘被占满 | 外链响应可能极慢或体积过大 | curl 固定 8MB / 6s 上限，并用 `CURLOPT_PROGRESSFUNCTION` 超限中断；取不到就跳过并在清单标「未包含文件」 |
| 知识库「相关条目」为空 | 早期语料只有 3 条且类型互不相同，纯同类型查询必然空 | 查询按 `ORDER BY (type = ?) DESC, published_at DESC, id DESC`，同类型优先、不足用最新补齐 |
| 后台保存知识库条目提示「条目不存在」但条目明明在 | `UPDATE` 内容未变化时 `rowCount()` 返回 0，不能直接当失败 | 保存后若 rowCount=0，先 `SELECT 1` 复核存在性再决定报错 |

## 决策记录

- 已知风险：历史含一处生产主机地址（e9d3d40–b8d826d）。结论：不重写历史，处置为 SSH 关闭密码登录、端口收敛或限源、源站仅接受 CDN 回源。若仓库被 fork 或需承担更强形象责任，重新评估。
- 不用 PHP 框架 / ORM：2C2G + 2 人团队，框架带来的运维成本大于收益
- 表变更只走 `sql/` 脚本：双站 + 无迁移工具，手改线上必冲突
- 前台不引 Element Plus：控首屏体积（移动端 Lighthouse 74 → 87）
- `dist` 本地构建后上传：线上构建会 OOM
- AI 用量只记指标不落正文：合规成本最低，也避免隐私风险
- 双远端（test / prod）分轨发布：测试站故障不污染生产
- 数据库账号拆分：Web 用 `luoteng_app`（扩权版，含 CREATE/ALTER 以支撑运行时惰性 DDL），root 只留在 `/root` 下；备份脚本继续用同一份 app 配置（已去掉 `--routines`）。后续若把运行时 DDL 全挪进 `sql/` 脚本，可收回 CREATE/ALTER 回到纯 DML
- 素材打包导出额度：免费 1 包/自然日、单包 ≤ 6 张、展示档（本地 preview/thumb，缺失时取来源展示图）、仅 `tier=0` 许可（CC0 / PD / Apache-2.0）；授权清单免费版照给（合规不阉割），页脚标注「不构成法律意见」；额度常量集中在 `export_lib.php`，收费档位等 W10
- 导出豁免：管理员 / 超管永久不限包数（角色判定，不落表）；限免走 `export_quota_grants` 表按起止时间生效，**有效期内按订阅档 20 包/日**，到期自动回免费档；两者都只能由超管或勾选了 `export` 模块权限的管理员修改，且不允许给管理员再发限免

## 暂缓事项

- 素材色系（颜色）筛选：已从改版清单移除（2026-11-16 用户决定），不做颜色字段、不做全量补算，设计文档中相关表述已删
- 端侧模型推理（P1-3 / P1-4）：已评估，本期不立项，重估条件见 `docs/audits/2026-11-14-ondevice-inference.md`
- 访问 / 操作 / 邮件日志的自动清理：`/privacy` 明确写"无计划任务，后台手动触发"，加任务就得同步改文案
- 任何移动端 App / 小程序形态
