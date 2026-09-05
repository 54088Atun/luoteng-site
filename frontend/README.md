# luoteng.top 前端（Vue 3 + Vite）

这是陆筒工作室官网的 Vue 3 前端工程，位于仓库 `frontend/` 目录（仓库同时部署到 `luoteng.top` 生产与 `test.luoteng.top` 测试，构建产物 `dist/` 提交入库）。

## 技术栈

* Vue 3（组合式 API + `<script setup>`）

* Vue Router 4

* Pinia

* Vite 5

* 原生 CSS 变量（继承原站配色）

## 目录结构

```
frontend/
├── public/              # 不参与构建的静态资源
│   └── images/          # logo、备案图标等
├── src/
│   ├── api/             # API 模块（待扩展）
│   ├── assets/          # 构建处理的资源（待扩展）
│   ├── components/      # 公共组件
│   ├── composables/     # 组合式函数
│   ├── layouts/         # 页面布局
│   ├── router/          # 路由配置
│   ├── stores/          # Pinia 状态
│   ├── styles/          # 全局样式
│   └── views/           # 页面视图
├── index.html
├── package.json
└── vite.config.js
```

## 开发

```bash
# 进入工程目录
cd frontend

# 安装依赖（首次）
npm install --cache ./.npm-cache

# 启动开发服务器
npx vite --host 127.0.0.1
```

开发服务器默认运行在 <http://127.0.0.1:5173/。>

`vite.config.js` 中已配置 `/api` 代理到 `http://localhost`，因此开发时前端请求 `/api/xxx` 会自动转发到本地 PHP 后端。

## 构建

```bash
npx vite build
```

构建产物输出到 `frontend/dist/` 目录。部署时：

1. 将 `dist/` 内的文件放到站点根目录
2. Nginx 配置所有非文件/非 API 请求回退到 `index.html`
3. `/api/*` 继续由 php-fpm 处理

## 当前进度

* [x] Vue 3 + Vite 工程搭建

* [x] 路由、布局、导航、页脚组件

* [x] `useApi` 统一请求封装（兼容 CSRF / JWT）

* [x] 首页占位视图

* [x] 联系我们页迁移（含反馈表单 + 验证码）

* [x] 作品集 / 画廊

* [x] 登录 / 注册（通过 `AuthModal.vue` 弹窗实现）

* [x] 后台管理（含登录、仪表盘、用户、作品、评论、公告、维护、日志等模块）

* [x] 游戏中心与麻将（游戏大厅、游戏播放器、麻将大厅 / 房间 / 对局）

## 注意事项

* 由于沙箱权限限制，首次安装依赖时请使用 `npm install --cache ./.npm-cache`

* 构建验证请使用 `npx vite build`，避免 npm 日志写入受限目录导致退出码异常

