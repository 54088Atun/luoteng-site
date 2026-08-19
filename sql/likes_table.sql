-- ============================================================
-- luoteng.top #13 点赞功能建表脚本
-- 在宝塔面板 phpMyAdmin / SQL 窗口，或服务器 MySQL 中执行本文件
-- 执行前请确保已切换到站点对应的数据库（如 luoteng）
--
-- 已按现有库结构对齐：
--   · confessions.id / moods.id 均为 bigint UNSIGNED → likes.target_id 用 BIGINT UNSIGNED
--   · users.id 为 int UNSIGNED → likes.user_id 用 INT UNSIGNED
--   · 与库内 confessions/moods 一致：user_id 外键 ON DELETE CASCADE（用户注销级联清理点赞）
--   · 目标内容删除时（delete_confession.php / delete_mood.php）已在代码内级联删除对应点赞
-- ============================================================

-- 多态点赞表：同一张表同时支持告白墙(confession)与心情板(mood)
CREATE TABLE IF NOT EXISTS `likes` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `target_type` ENUM('confession','mood') NOT NULL COMMENT '点赞目标类型',
  `target_id`   BIGINT UNSIGNED NOT NULL COMMENT '目标内容ID（confessions.id / moods.id）',
  `user_id`     INT UNSIGNED NOT NULL COMMENT '点赞用户ID（users.id）',
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '点赞时间',
  PRIMARY KEY (`id`),
  -- 同一用户对同一内容只能赞一次（防刷核心约束）
  UNIQUE KEY `uq_like` (`target_type`, `target_id`, `user_id`),
  KEY `idx_target` (`target_type`, `target_id`),
  -- 用户注销时级联清理其点赞记录（与库内 confessions/moods 外键风格一致）
  CONSTRAINT `likes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='告白墙/心情板 点赞表';
