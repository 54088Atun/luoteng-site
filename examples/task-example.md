# 任务：为回收站清理脚本加 --dry-run 预演

_创建：2026-11-10　优先级：中　预估：2h　动契约：否　动库表：否_

> 这是一张**填好的样例**，对象是仓库里真实存在的 `scripts/purge_trash.php`（现由计划任务 `0 0 * * *` 每天调用）。
> 需求本身是为演示补的增量；照抄结构填自己的任务即可。

## 目标

运维在真删 30 天前的投稿回收站之前，能先看清"这一轮会删掉哪些记录、哪些物理文件"，确认后再真跑。

## 现状

`scripts/purge_trash.php` 只有 18 行，逻辑全在 `api/moderation_lib.php` 的 `moderation_purge_expired('P30D')`：
直接删行 + 删物理文件，没有预演开关；计划任务里写的是不带参数的命令。

## 验收标准

- [ ] `php scripts/purge_trash.php --dry-run` 退出码 0，输出「命中 N 条 / 待删文件 M 个」与逐条 `id + 标题 + 文件路径`
- [ ] 同上执行前后，相关表行数与 `uploads/` 下对应文件数量**完全不变**
- [ ] 不带参数执行时行为与现状一致：真删、日志格式不变、计划任务命令无需修改
- [ ] 阈值不变：删除时间 29 天前不命中，31 天前命中（各造一条数据验证）
- [ ] 物理文件已丢失的记录：dry-run 标 `missing`，真跑只删行、不报错、不中断
- [ ] 未知参数（如 `--foo`）退出码非 0 并打印用法，不静默当真跑执行
- [ ] 两次运行后 `STATE.md` 的已知坑无新增（即没引入新问题，写进收尾输出）

## 约束

- 只动 `scripts/purge_trash.php`；必要时给 `moderation_purge_expired()` 加可选参数，默认行为不变
- 不引入新依赖，不改计划任务命令
- 遵循 `RULES.md`：表操作走 PDO 预处理，脚本输出沿用现有日志风格
- 不顺手改回收站的其他规则（恢复、软删、审计字段都不动）

## 契约与迁移

- SSE / `done` 帧：不涉及
- 库表：不涉及（不改表结构，只读 + 删既有数据）
- 权限：命令行脚本，无对外接口

## 不在本次范围

- 后台"回收站"页面的任何改动
- 30 天阈值可配置化
- 把清理结果推送到 Server酱 / 邮件

## 影响文件（AI 填，执行前先列给我确认）

| 文件 | 动作 | 说明 |
|---|---|---|
| `scripts/purge_trash.php` | 修改 | 解析 `--dry-run` / `--help`，分真删与预演两条路径 |
| `api/moderation_lib.php` | 修改（待确认） | `moderation_purge_expired()` 增加可选 `$dryRun`，默认 false 保持原行为 |

## 实施步骤（AI 填，不写代码）

1. 先读 `moderation_purge_expired()` 的实现，确认"查命中"与"删"能否拆开；拆不开就先把命中集合抽成独立查询
2. `scripts/purge_trash.php` 解析 `$argv`：`--dry-run` 预演、`--help` 打用法、未知参数退出码 1
3. 预演只打印，不 `unlink`、不 `DELETE`
4. 造两条数据（29 天 / 31 天）验证阈值，再补一条文件已丢失的记录
5. 真跑一次，对比命中数与预演输出是否一致

## 验证命令

```powershell
php scripts\purge_trash.php --dry-run
php scripts\backup_db.php
php scripts\purge_trash.php
php scripts\purge_trash.php --foo; "exit=$LASTEXITCODE"
```

## 上线顺序

- [ ] 测试站先跑 `--dry-run`，人眼核对命中清单
- [ ] 生产站跑 `--dry-run`，确认后再真跑
- [ ] 回滚：本改动无状态，`git revert` 单个提交即可

## 遗留问题

_收尾时填_
