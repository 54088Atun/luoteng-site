# 任务：为素材库增加许可与疑似重复只读审计

_创建：2026-11-15　优先级：高　动契约：否　动库表：否_

## 目标

增加一个可复跑的测试库只读审计入口，输出许可缺失、异常状态和疑似重复候选，为后续 M1 去重决策提供证据。

## 现状

素材表已有 `license_code`、`license_url`、`author`、`source_url`、`phash`、`duplicate_of` 等字段，采集链路已具备同源幂等与许可拦截；当前尚无 `scripts/asset_audit.php`，也未发现完整的跨源 pHash 疑似重复审计实现。本任务只读取已有数据，不补算图片哈希，不自动判重或改状态。

## 验收标准

- [ ] `php scripts/asset_audit_selftest.php` 全绿，覆盖许可四要素缺失、空值、非法 pHash、汉明距离 6/7 边界、标题与作者归一化。
- [ ] `php scripts/asset_audit.php` 在测试站输出素材总数、许可问题数、pHash 覆盖数、疑似重复候选数及对应素材 ID 与原因码。
- [ ] 无 pHash 或 pHash 非法的条目不参与距离判断，只计入未覆盖或无效统计，脚本不报错。
- [ ] 标题与作者归一化结果只作为疑似候选，不直接判定同图，不写入 `duplicate_of`。
- [ ] 审计前后测试库素材状态分布和 `duplicate_of IS NOT NULL` 数量完全一致，证明没有数据写入。
- [ ] 新增 PHP 文件均通过 `php -l` 语法检查。
- [ ] 全程不连接或修改生产库，不新增 API、库表、前端页面或 SSE 契约。

## 约束

- 只读测试库；禁止 `INSERT`、`UPDATE`、`DELETE`、表结构变更及任何素材状态回写。
- 不修改 `status`、`duplicate_of`，不将 `license_checked` 批量改为 `published`。
- 不下载图片、不补算 pHash、不执行自动去重，不处理生产数据。
- 不引入或升级依赖；数据库读取遵循现有 `db()` 与 PDO 预处理约定。
- 单次 diff 超约 300 行时先拆任务；新增单文件原则上不超过 300 行。
- 不提交、不推送、不部署生产，除非用户另行明确要求。

## 不在本次范围

- 自动选择“最优来源”或合并、下架重复素材。
- 重跑 Met、IconPark 或其他来源采集。
- 补齐 W1–W2 的 `published`、同批复跑、备份回滚演练等字面验收差异。
- 直接勾选设计方案的 M1 总验收项。

## 影响文件

| 文件 | 动作 | 说明 |
|---|---|---|
| `tasks/2026-11-15-m1-asset-audit.md` | 新增 | 固定任务边界、验收标准与验证方式 |
| `crawler/lib/asset_audit_lib.php` | 新增 | 纯审计与疑似重复判定函数，不直接写库 |
| `scripts/asset_audit.php` | 新增 | 测试库只读查询与 CLI 报告输出 |
| `scripts/asset_audit_selftest.php` | 新增 | 使用内存样例覆盖规则与边界 |
| `STATE.md` | 修改 | 验证后记录真实结果与剩余 M1 缺口 |

## 实施步骤

1. 实现审计库，将许可检查、pHash 距离和标题作者归一化保持为可独立自测的函数。
2. 实现 CLI，只查询测试库并输出统计与问题明细，不提供任何写回入口。
3. 增加内存样例自测，覆盖正常、缺失、非法值和疑似重复边界。
4. 运行语法检查与自测，再在测试站执行审计，对比执行前后数据状态以验证只读性。
5. 按真实结果更新 `STATE.md`，展示 diff 和仍未完成的 M1 验收项。

## 验证命令

```powershell
php -l crawler/lib/asset_audit_lib.php
php -l scripts/asset_audit.php
php -l scripts/asset_audit_selftest.php
php scripts/asset_audit_selftest.php
```

测试站实际审计与只读性对比命令在代码确认后给出，执行前先核对当前目录和数据库环境。

## 发布与数据边界

- 仅在测试环境验证；测试站文件同步方式在执行前确认。
- 不发布生产，不在生产库运行审计。
- 无库表或业务数据回滚；代码回滚仅涉及本次新增脚本及 `STATE.md` 文档变更。

## 遗留问题

待实际审计后填写许可问题、pHash 覆盖和疑似重复候选的真实数量；本任务不直接判定 M1 总验收通过。
