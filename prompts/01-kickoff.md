# 开场提示词（陆筒工作室版）

_每次新会话、新任务时贴在开头。_

---

```
请先读以下文件建立上下文：
PROJECT.md / STACK.md / RULES.md / STATE.md
以及 tasks/【任务名】.md

然后严格按此流程执行：

【第一步：对齐，先别写代码】
1. 用三句话复述你对这个任务的理解
2. 列出你打算改动的文件清单（新增/修改/删除），路径按仓库实际结构写，不要凭记忆
3. 给出 3–5 步实施计划，每步一句话
4. 指出任务卡里你觉得模糊或有风险的地方
5. 若涉及 SSE 契约 / 库表 / 密钥，单独说明：改哪一帧哪个字段、双端怎么同步；新 sql 脚本叫什么；会不会碰 local 配置

以上输出后停下，等我确认。我确认前不要动代码。

【执行规则】
- 一次只改一个模块，输出 diff，不要整文件重写
- 每步改完附上验证命令和预期结果，等我反馈再继续
- 前端改动至少给 npm run type-check 与 npm run lint；后端改动给对应 scripts/*_selftest.php
- 本地调流式接口必须走 pwsh -File scripts\dev-up.ps1，不要 php -S
- 遇到不确定的地方标 [需确认]，不要自行假设（AI 口径统一为自研智能体「小筒」）
- 不引入任务卡之外的新依赖，不做计划外的重构
- 不顺手修改无关代码，哪怕看起来是"明显的问题"
- 不升级依赖，不提交 dist / vendor / node_modules

【验收】
全部完成后，逐条对照任务卡的验收标准输出结果，
未验证的项明确标"未验证"，不要用"应该可以"代替。
```

---

## 项目速查（AI 提问时可直接引用）

- 前端：`frontend/`（Vue 3 + Vite；`npm run dev` 端口 5173）
- 后端：`api/` 下的 PHP 接口，公共函数在根 `config.php`，权限在 `api/helpers.php`
- AI 链路：`api/chatbot_stream.php`（SSE 六帧）、`api/ai_provider_lib.php`（节点路由/熔断）、`api/ai_tools_lib.php`（工具层）
- 实时：`ws/`（Workerman，默认 8282）
- 表变更：只能新增 `sql/` 脚本
- 运维脚本：`scripts/`（dev-*.ps1、*_selftest.php、mj_ws.sh）
