# CHECKLIST — 陆筒工作室版

> 打印出来或钉在屏幕角。每次 commit 前过一遍。

## 开一个新任务前

- [ ] `PROJECT.md / STACK.md / RULES.md / STATE.md` 是最新的（尤其 STATE 的"当前阶段"一行）
- [ ] 任务卡写完了，验收标准**每条都能变成一条命令或一次可复现操作**
- [ ] 验收标准里没有形容词（"流畅""合理""更美观"）
- [ ] "不在本次范围"写了
- [ ] 这次会不会动跨端契约？动就先把 SSE 六帧 / `done` 字段的双端改动写进任务卡
- [ ] 这次会不会动库表？动就先把 `sql/` 新脚本名写进任务卡
- [ ] 当前在干净分支，上个任务已 commit

## 执行中

- [ ] AI 复述完理解、列完计划，我确认过才开工
- [ ] 一次只改一个模块
- [ ] 本地起环境用 `scripts\dev-up.ps1`（不要 `php -S`，SSE 会阻塞）
- [ ] 每步跑完验证命令才往下走
- [ ] diff 人眼看过，没有无关改动
- [ ] 没有顺手升级依赖、没有新增库

## 各模块的验证命令（跑过才认）

| 改了什么 | 必跑 |
|---|---|
| 任意前端改动 | `npm run type-check`、`npm run lint` |
| AI 接口 / SSE | `php scripts/ai_contract_selftest.php`、`php scripts/sse_stream_selftest.php` |
| 推理节点路由 / 熔断 | `php scripts/ai_provider_selftest.php` |
| 限流 / 客户端 IP | `php scripts/client_ip_selftest.php` |
| 识图 | `php scripts/vision_probe.php`（至少一家 PASS） |
| 投稿 OCR 预筛 | `php scripts/image_prescreen_selftest.php` |
| 接口签名变更 | `node scripts/gen_api_doc.js` 重生成文档并 diff |
| 麻将 / WS | `bash scripts/mj_ws.sh restart` + 两账号进房对打一局 |

## 宣布完成前

- [ ] 命令真跑了，贴了输出，不是"应该能过"
- [ ] 类型检查、lint 无新增告警
- [ ] 验收标准逐条对照过，没验证的写"未验证"
- [ ] 跑了 `prompts/04-review.md`
- [ ] 双站顺序对：先在 test 验证，再推 prod
- [ ] `git status` 里没有 `config/db_config.php`、`api/ai-keys.local.php`、`api/mail_config.local.php`、`deploy/deploy.config.php`
- [ ] 没有 `frontend/dist/`、`vendor/`、`node_modules/` 被跟踪
- [ ] commit 信息写了"为什么"，并注明是否动契约

## 存档后

- [ ] `STATE.md` 更新了（已完成 / 进行中 / 已知坑 / 下一步）
- [ ] 新踩的坑写进"已知坑"表格（现象 → 原因 → 绕过方式）
- [ ] 新做的取舍写进"决策记录"

---

## 硬刹车

| 触发 | 动作 |
|---|---|
| 同问题改 3 轮还不对 | 回退 commit，贴 `03-rescue.md`，重写任务卡 |
| AI 改了无关文件 | 停，收紧约束重说 |
| 单次 diff > 约 300 行 | 拆成两个任务 |
| 测试没跑就说完成 | 不认，打回 |
| 改了 SSE 契约只改了一端 | 立刻停，补齐另一端再谈完成 |
| 我说不清验收标准 | 先别开工，需求还没想清楚 |

---

## 两句话版

**想清楚、说清楚、留好退路、对结果负责。**
AI 出初稿，人做验收，Git 和自测脚本当刹车。
