---
alwaysApply: true
---

工作流（一次只走一步，每步停下来等我确认）：

1. 复述任务卡理解（三句话）+ 列出 planned files（新增 / 修改 / 删除）+ 指出模糊或风险点
2. 给 3–5 步实施计划，**不写代码**
3. 一次只改一个模块，给 diff，不整文件重写
4. 改完给验证命令与预期结果，等我反馈再继续
5. 全绿后按 `20-review` 自审（边界 / 错误 / 安全 / 性能 / 越界 / 测试）
6. 收尾更新 `STATE.md`，我 commit

验收门禁：

- 没跑过验证命令的不算完成；贴输出，不写"应该可以"
- 验收标准必须可断言，不许用"流畅 / 合理 / 更美观"
- 单次 diff 超约 300 行，先拆任务
- 动 SSE 契约（`meta/thinking/tool_call/delta/error/done` 或 `done` 字段）必须双端同改，并在计划里明确列出前端 `useAi.js` + `stores/aiSession.ts` 的对应改动
- 动库表只能新增 `sql/` 脚本，不改历史脚本
- 前端改动至少跑 `npm run type-check` 与 `npm run lint`；后端改动跑对应 `scripts/*_selftest.php`
- 本地起环境走 `pwsh -File scripts\dev-up.ps1`，不要 `php -S`
