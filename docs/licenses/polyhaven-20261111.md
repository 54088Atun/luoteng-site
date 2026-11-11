# Poly Haven · 条款快照

| 项 | 值 |
|---|---|
| 源 | Poly Haven（HDRI / PBR 纹理 / 3D 模型） |
| 许可证 | **CC0 1.0**（全站统一） |
| 快照日期 | 2026-11-11 |
| 证据状态 | **已取证**：许可见 `https://polyhaven.com/license`，2026-11-11 抓取到原文语句（见 §2） |
| 站内配置 | `sources.code = 'polyhaven'`，`tier = 0`，`rate_per_sec = 0.50`，`enabled = 0`（W3 接入） |
| 适配器 | 未实现（W3） |

> 本文是**要点归纳与工程约束**，不是法律文件。发生歧义时以官方许可页与 CC0 法律文本为准。

---

## 1. 官方出处

| 用途 | 链接 |
|---|---|
| 站点 | https://polyhaven.com/ |
| 许可页 | https://polyhaven.com/license |
| CC0 1.0 法律文本 | https://creativecommons.org/publicdomain/zero/1.0/ |
| CC0 FAQ（官方引用） | https://wiki.creativecommons.org/wiki/CC0_FAQ |
| API | https://api.polyhaven.com |

## 2. 许可原文摘录（2026-11-11 抓取）

> All assets are licensed as **CC0**, which is effectively **Public Domain** even in jurisdictions that do not support the concept of Public Domain.

> **CC0 means absolute freedom.**（许可页 meta description）

许可页引用的 CC0 FAQ 原文：

> Once the creator or a subsequent owner of a work applies CC0 to a work, the work is no longer his or her property […] use it in any way and for any purpose, including commercial purposes.

**结论**：全站资产统一 CC0，可商用、可修改、可再分发，**无需署名**。

## 3. 技术要求

| 项 | 事实 / 约定 |
|---|---|
| API 基址 | `https://api.polyhaven.com` |
| 鉴权 | 无需 key |
| 官方口径 | API 永久免费、允许商用（**待复核**：以 W3 接入时页面为准） |
| User-Agent | **必须自定义**，官方明确要求可识别的 UA |
| 我方自限 | 0.5 请求/秒（资产体积大，避免带宽压力） |
| 资源体积 | HDRI 单文件可达数十 MB，3D 模型含多张贴图 |

## 4. 我方使用方式（W3 接入时执行）

| 维度 | 做法 |
|---|---|
| 收录条件 | 仅 `license == 'cc0'` 的条目；其余排除 |
| 素材类型 | `kind = 'texture'`（PBR 纹理）/ `'model'`（3D 模型）/ `'photo'`（HDRI 预览图） |
| 文件策略 | 首周**只存元数据与文件 URL，不落原始资产**；预览图可按需落小图 |
| 署名 | CC0 不强制；详情页仍展示来源页链接 |
| 许可记录 | `license_code = 'cc0'`、`license_url = https://creativecommons.org/publicdomain/zero/1.0/` |
| 署名模板 | 无（`licenses.template` 为 NULL） |
| 限速 | 读 `sources.rate_per_sec = 0.50` |

## 5. 明确不做

- 不整站镜像（HDRI 全量可达 TB 级）
- 不转码、不重新打包原始资产
- 不把 Poly Haven 名称/Logo 用于本站品牌背书

## 6. 待复核（W3 接入前）

- [ ] 官方 API 文档中「免费含商用」的现行表述是否变化
- [ ] 是否需要为本站申请 API key（当前公开接口无需）
- [ ] 单 IP 的隐性限速阈值
- [ ] 3D 模型的贴图是否全部随模型一起以 CC0 发布（逐条目确认）

## 7. 变更记录

| 日期 | 变更 |
|---|---|
| 2026-11-11 | 首版：取证 CC0 原文、登记必须自定义 UA 与 0.5 req/s 自限、标注不落原始资产 |
