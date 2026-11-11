# STACK.md — 技术栈与命令

> 让 AI 不猜版本、不瞎引依赖、不用错命令。版本号写死。

## 语言与运行时

- 语言：<!-- 例：TypeScript 5.4 -->
- 运行时：<!-- 例：Node.js 20.11 LTS -->
- 包管理：<!-- 例：pnpm 9.x（不要用 npm/yarn） -->

## 框架与核心库

| 用途 | 选型 | 版本 |
|---|---|---|
| 框架 | <!-- Next.js --> | <!-- 14.2 --> |
| 数据库 | <!-- PostgreSQL --> | <!-- 16 --> |
| ORM | <!-- Prisma --> | <!-- 5.x --> |
| 测试 | <!-- Vitest --> | <!-- 1.x --> |
| 样式 | <!-- Tailwind --> | <!-- 3.4 --> |

## 目录结构

<!-- 贴出顶层目录树，标注每个目录放什么 -->

```
src/
├── app/          # 路由与页面
├── components/   # 通用 UI 组件
├── lib/          # 业务逻辑
├── server/       # 服务端与数据库
└── test/         # 测试文件
```

## 常用命令（AI 只能用它）

```bash
# 安装依赖
pnpm install

# 开发
pnpm dev

# 跑测试
pnpm test
pnpm test:watch

# 类型检查
pnpm typecheck

# lint
pnpm lint

# 构建
pnpm build
```

## 环境变量

<!-- 列出必需变量，不要写真实值 -->

```
DATABASE_URL=
JWT_SECRET=
```

## 部署

<!-- 平台、分支策略、发布方式 -->

-
