-- 2026_11_13_add_cleveland_source.sql
-- 注册克利夫兰艺术博物馆（CMA）Open Access 采集源，替代 DNS 污染不可达的 Openverse。
-- 只新增 sources 行；licenses 已有 cc0，无需补码表。
-- 幂等：重复执行只更新展示字段，不覆盖 enabled / last_cursor / 人工下架。

INSERT INTO `sources`
  (`code`, `name`, `homepage`, `api_base`, `default_license`, `tier`, `rate_per_sec`, `ua_required`, `tos_snapshot`, `enabled`, `note`)
VALUES
  ('cleveland', 'Cleveland Museum of Art Open Access',
   'https://www.clevelandart.org/open-access',
   'https://openaccess-api.clevelandart.org/api',
   'cc0', 0, 0.50, 1, 'docs/licenses/cleveland-20261113.md', 1,
   '6.4 万条藏品元数据 + 3.7 万张 CC0 图；无需 key；官方未公布限速，本站自限 0.5 req/s')
ON DUPLICATE KEY UPDATE
  `name`            = VALUES(`name`),
  `homepage`        = VALUES(`homepage`),
  `api_base`        = VALUES(`api_base`),
  `default_license` = VALUES(`default_license`),
  `tier`            = VALUES(`tier`),
  `rate_per_sec`    = VALUES(`rate_per_sec`),
  `ua_required`     = VALUES(`ua_required`),
  `tos_snapshot`    = VALUES(`tos_snapshot`),
  `note`            = VALUES(`note`);
