# Smithsonian Open Access · 条款快照

| 项 | 值 |
|---|---|
| 源 | Smithsonian Institution Open Access |
| 许可证 | **CC0**（元数据与部分图像；非全部条目） |
| 快照日期 | 2026-11-11 |
| 证据状态 | **未取证**：官方政策页返回反爬验证页（`Smithsonian request verification`），本次未取得原文；`edan.si.edu` 文档页为前端模板，无可读正文。2026-11-13 补充：API 实测不返回可用媒体，**已决定不接入** |
| 站内配置 | `sources.code = 'smithsonian'`，`tier = 0`，`rate_per_sec = 0.50`，`ua_required = 1`，`enabled = 0`（**已放弃接入**，保留登记便于审计） |
| 适配器 | 不实现（无可用图像直链） |

> ⚠️ **结论（2026-11-13）：素材库不接入 Smithsonian。**
> API 的 search / content 均不返回 `online_media`；记录页 403；`/media/{id}` 404；只剩 `online_media_type` 标记与 `guid`，拿不到图片直链。
> 若以后能拿到 `idsId`，再评估走 IIIF；在此之前本文件不作为采集依据。

---

## 1. 官方出处

| 用途 | 链接 |
|---|---|
| Open Access 门户 | https://www.si.edu/openaccess |
| 常见问题 | https://www.si.edu/openaccess/faq |
| 使用条款 | https://www.si.edu/termsofuse |
| API 文档 | https://edan.si.edu/openaccess/apidocs/ |
| API 基址 | https://api.si.edu/openaccess/api/v1.0 |
| api.data.gov 注册 | https://api.data.gov/signup/ |
| CC0 1.0 法律文本 | https://creativecommons.org/publicdomain/zero/1.0/ |

## 2. 已知许可口径（待核验）

以下为公开资料与项目方案中的既有结论，**本次未取得官方原文**：

- Open Access 计划将馆藏中属于公有领域的**元数据与部分图像**以 CC0 发布。
- **并非全部条目都是 CC0**：同一批数据中混有受版权保护或权利状态复杂的条目，必须逐条判断。
- 3D 资源（扫描模型）也在开放范围内，但同样按条目区分权利状态。
- 使用 API 需先在 api.data.gov 注册并申请 key；配额按 key 计算。

## 3. 技术要求

| 项 | 约定 |
|---|---|
| 鉴权 | 必须带 `api_key`（api.data.gov），key 只放 `*.local.php` |
| 我方自限 | 0.5 请求/秒（保守起步，按 key 配额再调） |
| User-Agent | 自定义（`ua_required = 1`） |
| 分页 | 按 API 的 `start` / `rows` 翻页（具体上限 W3 核对） |

## 4. 我方使用方式（W3 接入时执行）

| 维度 | 做法 |
|---|---|
| 收录条件 | **只收条目元数据明确标注 CC0 的**；`usage` / 权利字段缺失或非 CC0 一律排除 |
| 兜底策略 | 无法判定权利状态的条目 → `blocked(license_unknown)`，不做「先收后审」 |
| 素材类型 | `photo` / `model` / `other`，按条目类型映射 |
| 文件策略 | 首周只存元数据与预览图 URL，不落原始资产 |
| 许可记录 | `license_code = 'cc0'`，`license_url` 指向 CC0 文本 |
| key 管理 | `config/crawler_local.php` 增 `smithsonian_key`，服务器属主 `www:www`、640 |

## 5. 明确不做

- 不整库拉取（510 万级）
- 不对权利状态不明的条目做「推定 CC0」
- 不使用 Smithsonian 名称/Logo 作为本站品牌背书

## 6. 待办（随不接入决定一并关闭）

> 2026-11-13：无可用媒体直链，以下条目不再执行；保留原文以便将来 IIIF 方案可行时复用。

- [ ] 人工打开政策页，补「原文摘录」章节，把本文件标记为「已取证」
- [ ] 确认 API 返回结构中权利字段的准确名称与取值（如 `usage.access`）
- [ ] 确认 3D 模型的文件分发方式与体积上限
- [ ] 申请 api.data.gov key 并测通一次查询
- [ ] 核对「510 万+ 资源」这一规模的官方现行表述

## 7. 变更记录

| 日期 | 变更 |
|---|---|
| 2026-11-11 | 首版：登记已知口径与保守收录策略；**标注未取证**，明确 W3 接入前须补原文 |
| 2026-11-13 | 补充 API 实测：无 `online_media`、记录页 403、`/media/{id}` 404，无图片直链；决定不接入，源保持 `enabled=0` |
