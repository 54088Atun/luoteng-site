# luoteng.top 前端（Vue 3 + Vite）

这是陆筒工作室官网的 Vue 3 前端工程，位于仓库 `frontend/` 目录（仓库同时部署到 `luoteng.top` 生产与 `test.luoteng.top` 测试；构建产物 `dist/` **不入库**，本地构建后上传，见下文「构建」一节）。

## 技术栈

* Vue 3（组合式 API + `<script setup>`）

* Vue Router 4

* Pinia

* Vite 5

* 前台样式：原生 CSS 变量（明暗主题 + 强调色切换，见 `src/styles/main.css`）

* 后台：Element Plus；图表：ECharts（vue-echarts）；图标：lucide-vue-next

* Tailwind / PostCSS / Sass 已配置（`tailwind.config.js`、`postcss.config.js`）

## 目录结构

```
frontend/
├── public/              # 不参与构建的静态资源
│   ├── images/          # logo、备案图标等
│   └── pages/           # 独立静态页（听雨音频、开源小游戏）
├── src/
│   ├── api/             # API 模块（artworks / submissions / admin / auth 等）
│   ├── components/      # 公共组件
│   ├── composables/     # 组合式函数（useApi、useMaintenance、useScrollReveal 等）
│   ├── constants/       # 常量
│   ├── directives/      # 自定义指令
│   ├── layouts/         # 页面布局（前台 / 后台）
│   ├── plugins/         # 插件注册
│   ├── router/          # 路由配置（含后台路由与登录守卫）
│   ├── stores/          # Pinia 状态
│   ├── styles/          # 全局样式
│   ├── utils/           # 工具函数
│   └── views/           # 页面视图（admin/ 为后台页面）
├── index.html
├── package.json
└── vite.config.js
```

## 开发

```bash
# 进入工程目录
cd frontend

# 安装依赖（首次）
npm install

# 启动开发服务器
npm run dev
```

开发服务器默认运行在 <http://localhost:5173/>。

`vite.config.js` 中 `/api` 与 `/uploads` 按 `.env.development` 的 `VITE_API_PROXY_TARGET` 转发（当前指向 `https://test.luoteng.top`，未设置时回退 `http://127.0.0.1:8080`），因此开发时无需本地跑 PHP 即可联调测试站接口。`/pages` 不代理：`public/pages` 下的静态页（小游戏、小页面）由本地直接服务，与线上行为一致。

## 构建

```bash
npm run build          # 等价于 vite build
```

构建产物输出到 `frontend/dist/` 目录。部署时：

1. 将 `dist/` 内的文件放到站点根目录
2. Nginx 配置所有非文件/非 API 请求回退到 `index.html`
3. `/api/*` 继续由 php-fpm 处理

产物**不随 git 提交入库**（`frontend/dist/` 已在 `.gitignore` 中）。发布方式：

```bash
# 在仓库根目录执行：本地构建 + 上传到服务器
bash deploy/publish-frontend.sh --site=test --apply
```

服务器只做 git 同步、不在线上构建（2C2G 跑 vite build 易 OOM），详见仓库根 `deploy/README.md`。

## 代码检查

```bash
npm run lint           # eslint --fix
npm run format         # prettier --write
```

## 当前进度

* [x] Vue 3 + Vite 工程搭建

* [x] 路由、布局、导航、页脚组件

* [x] `useApi` 统一请求封装（兼容 CSRF / JWT）

* [x] 首页（轮播、作品集目录、点击热度排行榜）

* [x] 作品集 / 画廊（分类与标签筛选，词表来自后台）

* [x] 作品详情（多图轮播 + 点击整屏放大、点赞 / 收藏 / 评论）

* [x] 用户投稿（图片 / zip 上传、编辑重投、提交审核、个人中心投稿管理）

* [x] 站内消息、作者公开页、我的互动（赞过 / 收藏 / 评论过）

* [x] 登录 / 注册 / 邮箱验证 / 忘记密码（`AuthModal.vue` 弹窗 + 独立页面）

* [x] 后台管理（仪表盘、作品、分类标签、投稿审核、评论、用户、公告、轮播、小页面、媒体、导航、反馈、日志、邮件日志、访问日志、麻将、备份、维护、站点配置）

* [x] 游戏中心与麻将（游戏大厅、游戏播放器、麻将大厅 / 房间 / 对局）

## 注意事项

* 由于沙箱权限限制，首次安装依赖时请使用 `npm install --cache ./.npm-cache`

* 构建验证建议用 `npm run build`；若 npm 日志写入受限目录导致退出码异常，可改用 `npx vite build`
