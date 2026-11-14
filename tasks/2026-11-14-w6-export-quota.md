# 任务：定死素材打包导出的免费额度与边界（W6 前置）

_创建：2026-11-14　优先级：高　预估：2 小时（仅额度与契约，不含实现）　动契约：否　动库表：否_

## 目标

把「谁能导出、能导多少、能导哪些素材、超额怎么报」写成可直接实现的数字与错误码，作为 W6 打包导出的验收依据。

## 现状

- 方案 §3 已写「打包导出（授权清单 PDF + ZIP，仅 CC0/PD 可导出）」，§12.3 已定接口 `POST /api/export_pack.php`（登录 + 额度）。
- 代码侧尚未有 `entitlements` / 导出记录表，也没有额度函数；`api/assets.php` 的 `download` 字段目前是 `tier <= 1`（含 CC BY），与导出要更严的口径不同。
- 会员与支付在 W10，本次不实现收费，只定额度。

## 额度口径（本任务的核心产出）

| 身份 | 每日包数 | 单包张数 | 文件档位 | 其他限制 |
|---|---|---|---|---|
| 未登录 | 0 | — | — | `401`，提示登录 |
| 已登录但邮箱未验证 | 0 | — | — | `403 email_unverified` |
| 免费注册用户（已验证） | **1 包/自然日** | **≤ 6 张** | 展示档：本地 preview/thumb，缺失时取来源展示图 | 60 秒内重复提交返回 `429 too_frequent` |
| 管理员 / 超管 | 不限 | ≤ 50 张 | 展示档，可选 original | 永久豁免，无需授权 |
| 限免用户（后台授权） | **20 包/自然日** | ≤ 50 张 | 同上 | 有效期内按订阅档，到期恢复免费额度 |
| 创作者订阅（W10 落地） | 20 包/自然日 | ≤ 50 张 | `preview`，`tier=0` 可选 `original` | 同一小时 ≤ 5 包 |
| 团队 / 企业（W10 落地） | 不按人限 | ≤ 200 张 | 同上 | 按席位与合同 |

补充规则：

1. 计日口径为自然日 `Asia/Shanghai`，即 `DATE(created_at)`；重置文案统一写「明天 00:00 重置」。
2. 可打包范围：`assets.status ∈ (license_checked, published)` 且 `licenses.tier = 0` 且 `licenses.commercial_ok = 1`
   （即 CC0 / 公有领域 / Apache-2.0）。CC BY 及以下等级只能单张下载与外链，不进 ZIP。
   Apache-2.0 素材的清单里必须附一段 NOTICE 说明，满足其保留声明要求。
3. 单包压缩后上限 20MB；单张原图（仅订阅可选）单张上限 50MB。超限返回 `413 pack_too_large`。
4. 授权清单 PDF 免费版同样提供，内容含标题 / 作者 / 来源 / 许可 / 署名要求，页脚固定写
   「本清单由系统根据来源元数据生成，不构成法律意见」。
5. 额度常量集中放在 `api/export_lib.php` 的 `export_quota(string $plan): array`，
   不在接口里散写数字；后续接会员只需把 `plan` 从 `free` 换成 `creator`。
6. 超额响应：`429 quota_exceeded`，body 带 `retry_after`（到次日 00:00 的秒数）与
   `msg`「今日免费额度 1 个导出包已用完，明天 00:00 重置」。

成本复核（写下来防止额度拍脑袋）：免费包按 6 张 `preview`（约 300KB/张）≈ 1.8MB；
即使 1000 名免费用户每天都导满，月出站约 54GB，占 500GB/月 CDN 预算的 11%，可接受。

## 验收标准

- [x] `export_quota('free')` 返回 `{packs_per_day:1, items_per_pack:6, variants:['preview','thumb'], max_bytes:20971520}`，并有 `scripts/export_quota_selftest.php` 断言该结构
- [x] 未登录调用 `POST /api/export_pack.php` → `401`
- [ ] 登录但邮箱未验证 → `403`，`code=email_unverified`（测试库无未验证账号，未实测）
- [x] 免费用户当日第 2 次导出 → `429`，`code=quota_exceeded`，`retry_after > 0`
- [x] 单包提交 7 张 → `422`，`code=too_many_items`
- [ ] 提交 1 张 CC BY（`tier=1`）素材 → `422`，`code=license_not_exportable`（库内无 CC BY 素材，由离线自测覆盖）
- [x] 提交 1 张 CC0 → 200，返回 ZIP，内含素材文件与 `licenses.html` / `licenses.txt`，清单文本含标题/作者/来源/许可
- [x] 60 秒内重复提交同一用户 → `429`，`code=too_frequent`
- [x] 前端改动：`npm run type-check`、`npm run lint` 无新增告警
- [x] 后端改动：`php scripts/export_quota_selftest.php` 全绿（31 断言）
- [x] 接口新增后：`node scripts/gen_api_doc.js` 已重生成

## 约束

- 不动单张下载的既有口径（`assets.php` 的 `download = tier <= 1`），导出走独立判定
- 不引入新依赖；ZIP 用内置 `ZipArchive`，PDF 用最小自绘 PDF（不引 TCPDF / Dompdf）
- PDF 生成不得写入密钥或真实用户信息；清单只含素材公开元数据与用户名（可选）
- 遵循 `RULES.md`：写接口校验 CSRF、取 IP 用 `client_ip()`、禁止空 catch

## 契约与迁移

- 库表：新增 `sql/2026_11_14_export_packs.sql`（只新增，不改历史脚本）：
  `export_packs(id, user_id, item_count, bytes, status, created_at)` + `KEY (user_id, created_at)`
- 权限：登录 + 邮箱已验证；后台查看导出记录放 `admin` 层
- SSE：不涉及

## 不在本次范围

- 套餐、订单、支付回调、发票（W10）
- 合集 `collections` 与打包的联动
- 导出任务异步化 / 队列（首版同步生成，限制在 6 张以内）

## 影响文件（执行前先确认）

| 文件 | 动作 | 说明 |
|---|---|---|
| `sql/2026_11_14_export_packs.sql` | 新增 | 导出记录表，按用户与日期统计额度 |
| `api/export_lib.php` | 新增 | 额度常量、许可可导出判定、清单数据组装 |
| `api/export_pack.php` | 新增 | POST 入口：校验 → 取素材 → 生成 ZIP + PDF → 记流水 |
| `scripts/export_quota_selftest.php` | 新增 | 额度结构与许可判定的离线断言 |
| `frontend/src/api/assets.ts` | 修改 | 增加 `exportPack()` |
| `frontend/src/views/AssetDetailView.vue` | 修改 | 「打包导出」入口与超额提示 |
| `output/API接口文档.md` | 重新生成 | `node scripts/gen_api_doc.js` |

## 实施步骤

1. 建表脚本与 `export_lib.php`（额度 + 可导出判定），先跑离线自测。
2. 写 `export_pack.php`：参数校验、素材集合校验、ZIP 与 PDF 生成、落流水。
3. 前端接一个入口（详情页单个素材「加入导出」即可，不做多选合集）。
4. 测试站回归：401 / 403 / 422 / 429 / 200 五条路径各走一次，记录 PDF 文本抽查结果。
5. 更新 `STATE.md` 与 API 文档。

## 验证命令

```powershell
php scripts\export_quota_selftest.php
cd frontend; npm run type-check; npm run lint
node scripts\gen_api_doc.js
```

## 上线顺序

- [ ] 测试站先发（`luoteng.top.test`，双远端）
- [ ] 生产站再发；先执行 `php scripts/asset_interactions_migrate.php` 同款的建表脚本
- [ ] 回滚方式：`git revert` + 保留 `dist.bak.*`

## 遗留问题

- 订阅档的额度要等 W10 的套餐字段落地后才能读到 `plan`，当前一律按 `free` 处理。
- 两条验收未用真实数据覆盖：邮箱未验证 403（测试库无未验证账号）、CC BY 不可导出 422（库内无 tier=1 素材）。
  前者靠代码路径与门禁函数一致，后者由 `export_quota_selftest.php` 的许可断言兜底；补齐数据后需各补一次实测。
- 素材文件现状与假设不符：`asset_files` 只有 `original`（2642 条 IconPark），Cleveland / Poly Haven 的缩略图是外链，
  因此导出改为「本地多档回退 + 受限外链下载」，Met 图床从服务器不可达（connection reset）会被跳过并在清单标注「未包含文件」。
- 清单首版输出 `licenses.html` + `licenses.txt`，不是 PDF：零依赖生成含中文的 PDF 需要内嵌 CJK 字体
  （约 5–15MB 字体文件 + CID 字体排版代码），成本与回退风险都超过本期收益；HTML 带打印样式可直接另存为 PDF，
  文本也可复制。若后续确需 `.pdf` 文件，再单独立项评估字体打包与缓存方案。
