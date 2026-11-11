# AGENTS.md（Trae 总入口）

本项目（陆筒工作室站点 / luoteng-site）用 Vibe Coding 工作流。规则在 `.trae/rules/` 自动注入，这里只做索引与最小的硬约束复述。

## 必读上下文（每次会话先读）

- `PROJECT.md` — 在做什么、给谁、**明确不做什么**
- `STACK.md` — 版本 / 命令 / 目录约定，禁止猜技术栈
- `RULES.md` — 硬约束与项目红线，违反即返工
- `STATE.md` — 当前阶段、已知坑、下一步（第一行永远是最新的）
- `tasks/<本次任务>.md` — 任务卡

## 工作规则（详见 .trae/rules/）

- `00-context.md` — 上下文加载与"未读不写码"
- `10-workflow.md` — 六步循环 + 验收门禁
- `20-review.md` — 提交前自审（只报问题）
- `30-rescue.md` — 同一问题两轮没修好就刹车

## 三条最容易犯的错，先记住

1. **改 SSE 契约只改一端**：六帧 `meta/thinking/tool_call/delta/error/done` 与 `done` 字段必须双端同步
2. **凭记忆写技术栈 / 扩展名**：版本看 `frontend/package.json`，文件看仓库实际路径
3. **本地直接 `php -S` 调流式接口**：必须 `pwsh -File scripts\dev-up.ps1`

## 任务方式

- 新任务：复制 `tasks/TASK_TEMPLATE.md` 到 `tasks/2026-11-10-简述.md`，填"目标 + 验收标准"（每条要能变成命令）
- 开会话：直接说"按 STATE.md 继续，先读 tasks/xxx.md"
- 收尾：贴 `prompts/02-wrapup.md`，按输出更新 `STATE.md` 与 `CHECKLIST.md`
- 提交前：过 `CHECKLIST.md`，再让 AI 按 `prompts/04-review.md` 审 diff
