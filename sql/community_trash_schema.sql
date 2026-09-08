-- ============================================================
-- 社区投稿/回收站 一次性结构迁移
-- 适用：正式库 luoteng 与测试库 luoteng_test 各执行一次
-- 位置：宝塔 → 数据库 → phpMyAdmin → SQL（或面板「数据库」执行 SQL）
-- 说明：本文件为一次性兜底；正常情况下 api/moderation_lib.php 也会自动补全，
--       重复执行均幂等（IF NOT EXISTS / 列存在检查）。
-- ============================================================

-- 1) submissions：status 枚举扩展 draft；补 trashed_at 回收站时间列
ALTER TABLE submissions
  MODIFY COLUMN status ENUM('pending','approved','rejected','manual','draft') NOT NULL DEFAULT 'pending';
ALTER TABLE submissions
  ADD COLUMN trashed_at DATETIME DEFAULT NULL COMMENT '回收站时间（作者删除后保留期起点）' AFTER reviewed_at;

-- 2) users：个人简介
ALTER TABLE users
  ADD COLUMN bio VARCHAR(200) NOT NULL DEFAULT '' COMMENT '个人简介' AFTER avatar;

-- 3) artworks / extra_pages：作者标记（幂等兜底）
ALTER TABLE artworks
  ADD COLUMN author_id INT UNSIGNED DEFAULT NULL COMMENT '投稿用户ID（管理员作品为NULL）' AFTER sort_order,
  ADD KEY idx_author_status (author_id, status);
ALTER TABLE extra_pages
  ADD COLUMN author_id INT UNSIGNED DEFAULT NULL COMMENT '投稿用户ID（官方卡片为NULL）' AFTER sort_order;

-- 4) likes：支持 artwork/mini 点赞（target_id 改为 varchar 以容纳小页面 key）
ALTER TABLE likes
  MODIFY COLUMN target_type ENUM('confession','mood','artwork','mini') NOT NULL;
ALTER TABLE likes
  MODIFY COLUMN target_id VARCHAR(40) NOT NULL;

-- 5) favorites：收藏表
CREATE TABLE IF NOT EXISTS favorites (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  target_type ENUM('artwork','mini') NOT NULL COMMENT '收藏目标类型',
  target_id VARCHAR(40) NOT NULL COMMENT 'artwork.id / extra_pages.key',
  user_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fav (target_type, target_id, user_id),
  KEY idx_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='用户收藏';
