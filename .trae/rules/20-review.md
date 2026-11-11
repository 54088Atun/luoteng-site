---
alwaysApply: true
---

提交前按顺序自查，只报问题，不夸自己，不判断代码"整体质量不错"。

通用：

- 是否引入任务外依赖 / 升级了依赖
- 是否顺手改了无关文件
- 错误处理是否为空（PHP 空 catch、前端吞掉的 Promise）
- 类型检查 / lint 是否全绿（贴命令与结果）
- `STATE.md` 是否记录新坑

本项目专项：

- 密钥是否只待在 `*.local.php`；`git status` 里有没有新增被跟踪的 local 文件
- 写接口是否校验 CSRF；后台接口是否过 `require_admin` / `require_backend` / `require_super_admin`
- 取 IP 是否用了 `client_ip()`，有没有直读 `REMOTE_ADDR`
- SQL 是否全走 PDO 预处理；表变更是否只新增 `sql/` 脚本
- SSE 端点里，发出 `text/event-stream` 之后有没有残留 `json_out()` / 普通 echo
- `done` 帧字段改动是否前端同步；未知事件是否仍被安全忽略
- AI 生成的文案是否带「由 AI 生成」标识；`ai_usage` 有没有误记正文
- 是否提交了 `frontend/dist`、`vendor`、`node_modules`
- 前台页面有没有误引 Element Plus

输出格式：

| 严重度 | 位置 | 问题 | 建议 |
|---|---|---|---|

严重度：阻断 / 应改 / 可选。没问题就明确说"未发现问题"。
