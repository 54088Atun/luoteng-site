# crawler —— 素材采集（W2）

一条命令跑「发现 → 详情 → 落库」，带断点、幂等、限速、失败原因码。

## 用法

```bash
php crawler/run.php --source=met --limit=200 [--dry-run] [--mode=seed|detail|incremental]
php crawler/run.php --queued
```

| 参数 | 说明 |
|---|---|
| `--source=xxx` | `sources.code`，同时要求 `crawler/sources/xxx.php` 存在 |
| `--limit=N` | 本轮最多处理多少条，默认 200 |
| `--dry-run` | 只发现 + 打印前 5 条字段，不写 `assets` / `ingest_*` |
| `--mode=` | `seed` / `detail` / `incremental`，写入 `ingest_jobs.mode` |
| `--queued` | 取最早一条 `status=queued` 的任务执行，每轮只处理一条 |

退出码：`0` 全成功 / `1` 部分失败（`failed>0` 且 `accepted>0`）/ `2` 硬失败。
输出为单行 JSON，便于日志采集。

## 配置

`config/crawler_local.php`（已被 `.gitignore` 忽略，本地与服务器各一份）：

```php
return [
    'ua'          => 'LutoShareBot/0.1 (+https://luoteng.top/about; contact: 你的邮箱)',
    'req_per_sec' => 1.0,
];
```

服务器上属主 `www:www`、权限 `640`。UA 必须带可联系邮箱。

## 新增一个源

1. 在 `sources` 表插入一行（`code` 与文件名一致，`enabled=0` 先关着）
2. 新建 `crawler/sources/{code}.php`，实现四个函数：

```php
function src_discover(array $ctx): array   // [['source_asset_id'=>..,'cursor'=>..], ...]
function src_detail(string $id): array     // 该条目的原始字段
function src_normalize(array $raw, int $sourceId): array  // assets 行；可带 tags / files
function src_license_map(): array          // 源内许可映射（供审计）
```

3. 用 `--dry-run` 验证字段，再开 `enabled=1` 正式跑。

`src_normalize` 的返回约定：

- 必填：`kind` / `title` / `license_code` / `source_url`（`source_id`、`source_asset_id` 由 run.php 覆盖）
- `license_code` 走 `api/license_lib.php` 的闸门；四要素不全自动 `blocked`
- 可自行返回 `status=blocked` + `reject_reason`（如 `not_pd` / `no_image`），这类原因码不属许可错误码
- 可选 `tags`（字符串数组，`origin=pool`）与 `files`（`variant/format/width/height/bytes/path`）
- `files.width` 必须非空，否则 `uk_asset_variant` 对 NULL 不去重

## 行为说明

- **幂等**：入库前按 `(source_id, source_asset_id)` 预检，唯一键 1062 视为已存在
- **断点**：每 50 条把游标写回 `ingest_jobs.cursor` 与 `sources.last_cursor`
- **续跑**：新任务的起点是 `sources.last_cursor`，因此第二次运行通常是「新的一批」而非重复
- **限速**：读 `sources.rate_per_sec`，单进程串行；429/403/5xx 按 1→2→4 秒退避
- **源健康**：整轮无成功且有条目失败 → `fail_streak+1`，累计 3 次自动 `enabled=0`
- **日志**：单 job 最多 200 条 `info`，超出只记 `warn` / `error`

## PHP 环境

- 生产/测试站点用 `/www/server/php/82/bin/php`（有 mbstring）
- `/usr/bin/php`（8.3）未启用 curl / mbstring，代码已做降级，但建议用站点版本
- 本机 Windows PHP 若缺 CA 证书，外呼会报 `self-signed certificate in certificate chain`，属环境问题

## 目录

```
crawler/
├── run.php            CLI 入口：任务、幂等、断点、限速
├── lib/http.php       GET + JSON、UA、超时、退避
├── lib/normalize.php  去空白 / 限长 / 类型推断
└── sources/
    ├── met.php        The Met（v1.1/search + /objects/{id}）
    └── iconpark.php   IconPark（npm 包解包 + SVG 抽取）
```
