-- ------------------------------------------------------------
-- 素材互动：点赞 / 收藏 / 评论（2026-11-13）
--   作品集下线后，互动能力迁到素材库（assets）。
--   幂等：全部 CREATE TABLE IF NOT EXISTS。
--   执行：php scripts/asset_interactions_migrate.php --yes
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `asset_likes` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_id`   BIGINT NOT NULL COMMENT '素材ID（assets.id）',
  `user_id`    INT UNSIGNED NOT NULL COMMENT '用户ID（users.id）',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_asset_user` (`asset_id`,`user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材点赞';

CREATE TABLE IF NOT EXISTS `asset_favorites` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_id`   BIGINT NOT NULL COMMENT '素材ID（assets.id）',
  `user_id`    INT UNSIGNED NOT NULL COMMENT '用户ID（users.id）',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_asset_user` (`asset_id`,`user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材收藏';

CREATE TABLE IF NOT EXISTS `asset_comments` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_id`   BIGINT NOT NULL COMMENT '素材ID（assets.id）',
  `user_id`    INT UNSIGNED NOT NULL COMMENT '用户ID（users.id）',
  `content`    VARCHAR(500) NOT NULL COMMENT '评论正文（纯文本）',
  `status`     ENUM('pending','approved','deleted') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_asset_status` (`asset_id`,`status`),
  KEY `idx_status_created` (`status`,`created_at`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材评论（默认先审后显）';
