-- ------------------------------------------------------------
-- 素材打包导出流水（2026-11-14，W6）
--   用途：按 user_id + 自然日统计导出次数，支撑免费额度（1 包/日）
--   幂等：CREATE TABLE IF NOT EXISTS
--   执行：php scripts/export_packs_migrate.php --yes
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `export_packs` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL COMMENT '导出人（users.id）',
  `plan`       VARCHAR(16) NOT NULL DEFAULT 'free' COMMENT '额度档位：free/creator/team',
  `item_count` INT NOT NULL DEFAULT 0 COMMENT '本次打包素材数',
  `bytes`      INT NOT NULL DEFAULT 0 COMMENT 'ZIP 字节数',
  `status`     ENUM('done','failed') NOT NULL DEFAULT 'done' COMMENT '结果',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_created` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材打包导出流水（额度统计）';
