-- ============================================================
-- 素材投稿（W4）：用户上传 → 后台审核 → 入 assets
-- 创建日期：2026-11-13
--
-- 说明：
--   1) 全部 IF NOT EXISTS / ON DUPLICATE KEY UPDATE，可重复执行
--   2) 实际执行走 scripts/asset_submissions_migrate.php（DDL 内联，--yes / --check）
--   3) 本文件仅供人工查阅，与迁移脚本保持一致
-- ============================================================

-- ------------------------------------------------------------
-- 1. 投稿记录（未审核通过前不进 assets）
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `asset_submissions` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED    NOT NULL COMMENT '投稿人（users.id）',
  `title`        VARCHAR(120)    NOT NULL COMMENT '素材标题',
  `description`  VARCHAR(500)    DEFAULT NULL COMMENT '补充说明',
  `kind`         ENUM('photo','illustration','icon','texture','other') NOT NULL DEFAULT 'photo' COMMENT '素材类型',
  `license_code` VARCHAR(32)     NOT NULL COMMENT '投稿人声明的许可（licenses.code）',
  `author`       VARCHAR(128)    NOT NULL COMMENT '作者/权利人署名',
  `source_url`   VARCHAR(255)    DEFAULT NULL COMMENT '原始来源页（可选）',
  `file_path`    VARCHAR(255)    NOT NULL COMMENT '相对站点根的文件路径',
  `width`        INT             DEFAULT NULL COMMENT '宽度（px）',
  `height`       INT             DEFAULT NULL COMMENT '高度（px）',
  `bytes`        INT             DEFAULT NULL COMMENT '字节数',
  `mime`         VARCHAR(48)     DEFAULT NULL COMMENT 'MIME 类型',
  `status`       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' COMMENT '审核状态',
  `review_note`  VARCHAR(300)    DEFAULT NULL COMMENT '审核意见（驳回时展示给投稿人）',
  `reviewer_id`  INT UNSIGNED    DEFAULT NULL COMMENT '审核人（users.id）',
  `reviewed_at`  DATETIME        DEFAULT NULL COMMENT '审核时间',
  `asset_id`     BIGINT          DEFAULT NULL COMMENT '通过后生成的 assets.id',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_status_created` (`status`,`created_at`),
  KEY `idx_asset` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材投稿（先审后入素材库）';

-- ------------------------------------------------------------
-- 2. 来源行：审核通过时写入 assets.source_id
--    enabled=0：不参与采集，仅作来源标识
-- ------------------------------------------------------------
INSERT INTO `sources`
  (`code`,`name`,`homepage`,`api_base`,`default_license`,`tier`,`rate_per_sec`,`ua_required`,`tos_snapshot`,`enabled`,`note`)
VALUES
  ('user_submission','本站用户投稿','/assets/submit',NULL,'cc0',3,0.00,0,NULL,0,'用户投稿审核通过后入库；许可以投稿人声明为准')
ON DUPLICATE KEY UPDATE
  `name`            = VALUES(`name`),
  `homepage`        = VALUES(`homepage`),
  `default_license` = VALUES(`default_license`),
  `tier`            = VALUES(`tier`),
  `enabled`         = VALUES(`enabled`),
  `note`            = VALUES(`note`);
