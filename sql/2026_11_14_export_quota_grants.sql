-- ------------------------------------------------------------
-- 素材导出限免授权（2026-11-14）
--   管理员角色永久豁免（代码内判定），本表只存「给指定用户的限时豁免」
--   幂等：CREATE TABLE IF NOT EXISTS
--   执行：php scripts/export_grants_migrate.php --yes
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `export_quota_grants` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL COMMENT '被授权用户（users.id）',
  `granted_by` INT UNSIGNED NOT NULL COMMENT '操作人（users.id）',
  `starts_at`  DATETIME NOT NULL COMMENT '生效时间（Asia/Shanghai）',
  `expires_at` DATETIME NOT NULL COMMENT '失效时间（Asia/Shanghai）',
  `note`       VARCHAR(100) DEFAULT NULL COMMENT '备注',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_window` (`user_id`,`starts_at`,`expires_at`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材导出限时免额度授权';
