-- ============================================================
-- 用户投稿与审核模块 数据库变更
-- 说明：1) artworks 支持「待审/驳回」与作者归属（用户投稿并入画廊）
--       2) extra_pages 记录作者（用户投稿卡片）
--       3) 新增 submissions 审核表（统一管理作品/小页面投稿 + AI 结果）
-- 幂等说明：CREATE 用 IF NOT EXISTS；MODIFY 可重复。ADD COLUMN/KEY 仅执行一次，
--           若提示 Duplicate column / Duplicate key name 属正常可忽略（代码层 ensure 亦会自动补齐）。
-- ============================================================

-- ---------- artworks：状态扩展 + 作者归属 ----------
ALTER TABLE `artworks`
  MODIFY COLUMN `status` ENUM('draft','pending','published','hidden','rejected')
    NOT NULL DEFAULT 'published' COMMENT 'draft草稿/pending待审/published已发布/hidden隐藏/rejected驳回',
  ADD COLUMN `author_id` INT UNSIGNED DEFAULT NULL COMMENT '投稿用户ID（管理员作品为NULL）' AFTER `sort_order`,
  ADD KEY `idx_author_status` (`author_id`,`status`);

-- ---------- extra_pages：作者归属（NULL=官方/管理员） ----------
ALTER TABLE `extra_pages`
  ADD COLUMN `author_id` INT UNSIGNED DEFAULT NULL COMMENT '投稿用户ID（官方卡片为NULL）' AFTER `sort_order`;

-- ---------- 投稿审核表 ----------
CREATE TABLE IF NOT EXISTS `submissions` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL COMMENT '投稿人',
  `type`         ENUM('artwork','mini') NOT NULL COMMENT 'artwork=作品 / mini=外链小页面',
  `title`        VARCHAR(100) NOT NULL COMMENT '标题/名称',
  `payload`      JSON NOT NULL COMMENT '投稿完整数据（作品/卡片字段）',
  `status`       ENUM('pending','approved','rejected','manual') NOT NULL DEFAULT 'pending'
                 COMMENT 'pending待处理/approved已通过/rejected已驳回/manual需人工',
  `ai_result`    TEXT NULL COMMENT 'AI 审核结果 JSON',
  `review_reason` VARCHAR(300) NOT NULL DEFAULT '' COMMENT '驳回/转人工原因（对投稿人可见）',
  `reviewer_id`  INT UNSIGNED DEFAULT NULL COMMENT '处理人',
  `reviewed_at`  DATETIME DEFAULT NULL COMMENT '处理时间',
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`,`created_at`),
  KEY `idx_status` (`status`,`created_at`),
  KEY `idx_type` (`type`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='用户投稿审核（作品+外链小页面）';
