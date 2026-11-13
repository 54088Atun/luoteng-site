# Cleveland Museum of Art Open Access · 条款快照

| 项 | 值 |
|---|---|
| 源 | Cleveland Museum of Art（克利夫兰艺术博物馆）Open Access |
| 许可证 | **CC0**（数据集整库 CC0；图片仅 `share_license_status = CC0` 的作品为 CC0） |
| 快照日期 | 2026-11-13 |
| 证据状态 | **已取证**：`clevelandart.org/open-access` 与 `openaccess-api.clevelandart.org` 均返回 200，原文摘录见下 |
| 站内配置 | `sources.code = 'cleveland'`，`tier = 0`，`rate_per_sec = 0.50`，`ua_required = 1`，`enabled = 1` |
| 适配器 | `crawler/sources/cleveland.php` |

---

## 1. 官方出处

| 用途 | 链接 |
|---|---|
| 条款页 | https://www.clevelandart.org/open-access |
| API 文档 | https://openaccess-api.clevelandart.org/ |
| 许可原文 | https://creativecommons.org/publicdomain/zero/1.0/ |
| 数据集 LICENSE | 仓库内 `LICENSE`（API 文档页注明） |

## 2. 原文摘录（2026-11-13 抓取）

条款页 https://www.clevelandart.org/open-access：

> The Cleveland Museum of Art is proud to be an open access institution, offering the public the ability to download, share, collaborate, remix, and reuse images of public-domain artworks from the museum's collection, as well as metadata for the entire collection—all without asking permission.

> High-resolution images and data related to the CMA's collection are made available under a Creative Commons Zero (CC0) designation.

> Images, data, software, and documentation offered with Creative Commons Zero can be used in any application, from art making, education, digital media projects, scholarly research, and publications to data science—all without fees or restriction.

API 文档 https://openaccess-api.clevelandart.org/（页面标注最后更新 2025-07-11）：

> The Cleveland Museum of Art provides datasets of information on more than 64,000 artwork records in its Collection for unrestricted commercial and noncommercial use. Additionally, the museum provides image assets for over 37,000 works, which are made available under the same terms.

> To the extent possible under law, The Cleveland Museum of Art has waived all copyright and related or neighboring rights to this dataset using Creative Commons Zero.

关于「哪些作品有 CC0 图片」的原文（该页版本说明）：

> While all data in the dataset is released with a CC0 designation, only artworks with the CC0 share_license_status will additionally provide access to CC0 images.

`share_license_status` 取值：`CC0` / `Copyrighted` / `Other`。

## 3. 技术要求（实测）

| 项 | 约定 |
|---|---|
| 鉴权 | 匿名可访问，无需 API key |
| 列表 | `GET /api/artworks/?cc0=1&has_image=1&skip=N&limit=M` |
| `skip` | 结果偏移量，与 `limit` 配合分页 |
| `limit` | 不传则返回最多 1000 条；本站固定 `100` |
| 详情 | `GET /api/artworks/{id}`，返回 `{"data": {...}}` |
| 稳定标识 | 作品 `id`（整数），作 `source_asset_id` |
| 图片字段 | `images.web`（约 748×893）/ `images.print`（约 2849×3400）/ `images.full`（TIF，数十 MB，不取），均带 `url/width/height/filesize` |
| 藏品页 | `url`，形如 `https://clevelandart.org/art/1915.534`（另有 `accession_number`） |
| 作者 | `creators[].description`，如 `John Singleton Copley (American, born The Thirteen Colonies, 1738–1815)` |
| 限速 | 官方文档未公布具体数字，本站按 `0.50 req/s` 保守起步 |

## 4. 我方使用方式

| 维度 | 做法 |
|---|---|
| 收录条件 | 只收 `cc0=1&has_image=1` 且 `share_license_status = CC0` 的作品 |
| 许可映射 | `CC0` → `cc0`；`Copyrighted` / `Other` → `blocked:not_cc0` |
| 必填四要素 | `license_code=cc0`、`license_url`（CC0 deed）、`author`（`creators[].description`，缺失记 `Unknown`）、`source_url`（藏品页） |
| 图片 | `thumb_path` 取 `images.web.url`，`original_url` 取 `images.print.url`（不取 `full` 的 TIF，避免数十 MB 文件） |
| 宽高/字节 | 取 `images.print` 的 `width/height/filesize` |
| 缺图片 | `blocked:no_image`，不猜、不回退到只有元数据的记录 |
| 缺藏品页 | `blocked:missing_source_url` |
| 标签 | 取 `department` / `type` / `technique` / `culture` / `collection` |

## 5. 明确不做

- 不收录 `Copyrighted` / `Other` 的作品图片（元数据虽为 CC0，图片不是）
- 不下载 `images.full` 的 TIF 原件（体积过大，站点用 print 版本已足够）
- 不把「数据集 CC0」误读为「整库图片均可商用」
- 不使用 CMA 名称作为本站品牌背书

## 6. 变更记录

| 日期 | 变更 |
|---|---|
| 2026-11-13 | 首版：替代不可达的 Openverse；条款页与 API 文档均为当日抓取的原文摘录 |
