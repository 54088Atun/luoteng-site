# Openverse · 条款快照

| 项 | 值 |
|---|---|
| 源 | Openverse（WordPress 基金会运营的开放内容聚合器） |
| 许可证 | **逐条不同**：CC0 / BY / BY-SA / BY-ND / BY-NC 等 |
| 快照日期 | 2026-11-11 |
| 证据状态 | **已定性为不可用（DNS 污染，2026-11-13 复测）**：本机解析 `128.242.250.157`、服务器解析 `2a03:2880:f131:83:face:b00c:0:25de`（均为 Facebook 地址段）；`openverse.org` 与 `api.openverse.org` 两端 curl 均 20s 超时（000），同一台服务器 `api.github.com` 返回 200 |
| 站内配置 | `sources.code = 'openverse'`，`tier = 1`，`rate_per_sec = 0.33`，`enabled = 0`（**已放弃接入**，保留登记便于审计） |
| 适配器 | 不实现（源不可达） |

> ⚠️ **结论（2026-11-13）：本站在当前网络环境下无法访问 Openverse，W3 不再接入。**
> 图源改由 Cleveland Museum of Art 承担（见 `docs/licenses/cleveland-20261113.md`）。
> 若未来通过合规代理恢复可达，需重新抓取条款与限速原文后再另开任务评估，本文件不得直接当作已核验依据。

---

## 1. 官方出处

| 用途 | 链接 |
|---|---|
| 站点 | https://openverse.org/ |
| 文档站 | https://docs.openverse.org/ |
| API 基址 | https://api.openverse.org/v1/ |
| 源码仓库 | https://github.com/WordPress/openverse |
| CC 许可总览 | https://creativecommons.org/share-your-work/cclicenses/ |

## 2. 已知许可口径（待核验）

- Openverse 是**聚合器**，本身不是权利人；许可随每条结果附带。
- 单条结果通常含：`license`（如 `cc0`、`by`、`by-sa`、`by-nc`）、`license_version`、`license_url`、`creator`、`source`、`foreign_landing_url`。
- 因此**必须逐条判定**，不存在「整源可商用」的许可分层——这也是本站在 `sources` 里把它记为 `default_license = 'mixed'`、`tier = 1` 的原因。
- 聚合来源包含 Flickr、Wikimedia Commons、Jamendo 等，各来源的原始条款可能叠加。

## 3. 技术要求（待实测）

| 项 | 约定 |
|---|---|
| 鉴权 | 匿名可访问（限速更严）；注册后可申请更高配额 |
| 匿名限速 | **未知**，任务卡按 0.33 req/s 保守起步，待 W3 实测官方文档 |
| User-Agent | 自定义，带联系邮箱 |
| 分页 | `page` / `page_size`（具体上限待核） |
| 稳定标识 | 用 Openverse 的 `id`（UUID）作为 `source_asset_id` |

## 4. 我方使用方式（W3 接入时执行）

| 维度 | 做法 |
|---|---|
| 收录条件 | 只收 `cc0` / `by` / `by-sa`；`by-nc` / `by-nd` 一律 `blocked`，不进付费链路 |
| 分级映射 | cc0 → `cc0`；by → `by`；by-sa → `by-sa`；其余 → `by-nc` / `by-nd` / `unknown` |
| 必填四要素 | `license_code`、`license_url`（取结果的 `license_url`）、`author`（取 `creator`）、`source_url`（取 `foreign_landing_url`） |
| 缺字段处理 | 任一缺失 → `blocked`，不猜、不补默认值 |
| 双重来源 | 详情页同时展示「Openverse 聚合页」与「原始站点」两个链接 |
| 限速 | 读 `sources.rate_per_sec = 0.33`，实测后再调 |

## 5. 明确不做

- 不把 Openverse 当作单一许可源整批入库
- 不收录权利状态为 `unknown` 的条目
- 不绕过原始站点的额外限制（如 Flickr 的「All Rights Reserved」）
- 不使用 Openverse / WordPress 名称作为本站品牌背书

## 6. 待办（随 W3 放弃接入一并关闭）

> 2026-11-13：源不可达，以下条目不再执行；保留原文以便未来恢复可达时复用。

- [ ] 换网络环境抓取 `https://docs.openverse.org/` 与限速章节，补原文摘录
- [ ] 实测匿名与带 key 两种配额
- [ ] 确认 `license` 字段的全部取值枚举，与本站 `licenses.code` 建立完整映射表
- [ ] 确认音频类结果的许可与文件格式
- [ ] 核对聚合来源是否有额外署名要求（如 Flickr 的机器可读许可标记）

## 7. 变更记录

| 日期 | 变更 |
|---|---|
| 2026-11-11 | 首版：登记逐条许可策略与保守限速；**标注未取证**（本次网络不可达） |
| 2026-11-13 | 定性为不可用：本机与服务器 DNS 均被污染到 Facebook 地址段，双向 20s 超时；W3 放弃接入，图源改用 Cleveland Museum of Art |
