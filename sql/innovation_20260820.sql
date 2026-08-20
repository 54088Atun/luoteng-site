-- ============================================================
-- luoteng.top 六大创新模块 数据库变更脚本
-- 执行日期：2026-08-20
-- 说明：请在 测试库(test.luoteng.top) 执行验证后再到生产库执行。
--       执行前请确保已切换到站点对应的数据库。
-- ============================================================

-- ------------------------------------------------------------
-- 模块2/3：画廊作品级浏览统计表（新增）
--   · 记录每次作品详情页浏览（登录用户记 user_id，匿名记 NULL）
--   · 供"本周热度榜 / 与上周对比 / 个人浏览趋势"使用
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `artwork_views` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `artwork_id`  INT UNSIGNED NOT NULL COMMENT '作品ID（artworks.id）',
  `user_id`     INT UNSIGNED DEFAULT NULL COMMENT '浏览用户ID，匿名为NULL',
  `viewed_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '浏览时间',
  PRIMARY KEY (`id`),
  KEY `idx_artwork_time` (`artwork_id`, `viewed_at`),
  KEY `idx_user_time` (`user_id`, `viewed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='作品浏览统计（创新模块2）';

-- ------------------------------------------------------------
-- 模块2：likes 表扩展支持 artwork（作品点赞）
--   原 ENUM('confession','mood') → 增加 'artwork'
-- ------------------------------------------------------------
ALTER TABLE `likes`
  MODIFY COLUMN `target_type` ENUM('confession','mood','artwork') NOT NULL COMMENT '点赞目标类型';

-- ------------------------------------------------------------
-- 模块3：artworks 表新增 AI 标签字段
--   ai_style    风格标签（主风格，如"赛博朋克""国风水墨"）
--   ai_tags     逗号分隔的标签串（"ai,插画,赛博朋克"）
--   is_ai       是否 AI 辅助创作（0=纯人工，1=AI辅助/生成）
--   注意：MySQL 8.0 不支持 ADD COLUMN IF NOT EXISTS，
--         请确认字段不存在后执行一次；重复执行会报 Duplicate column。
-- ------------------------------------------------------------
ALTER TABLE `artworks`
  ADD COLUMN `ai_style` VARCHAR(50) DEFAULT NULL COMMENT 'AI风格标签（主风格）' AFTER `category`,
  ADD COLUMN `ai_tags` VARCHAR(255) DEFAULT NULL COMMENT 'AI标签串（逗号分隔）' AFTER `ai_style`,
  ADD COLUMN `is_ai` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否AI辅助创作' AFTER `ai_tags`;

-- ------------------------------------------------------------
-- 模块6：更新日志表（新增）
--   用于"更新日志"常态化展示近期功能迭代
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `changelog` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version`    VARCHAR(20) NOT NULL DEFAULT '' COMMENT '版本号（如 v2.8）',
  `title`      VARCHAR(100) NOT NULL COMMENT '本次更新标题',
  `content`    TEXT NOT NULL COMMENT '更新明细（多行，每行一条）',
  `is_active`  TINYINT(1) NOT NULL DEFAULT 1 COMMENT '是否展示',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_active_time` (`is_active`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='更新日志（创新模块6）';

-- ------------------------------------------------------------
-- 初始化示例数据（测试库验证用，生产库请按实际情况调整）
-- ------------------------------------------------------------
INSERT INTO `changelog` (`version`, `title`, `content`, `is_active`) VALUES
('v2.8', '数据创新模块上线', '麻将战绩周榜与变化趋势\n画廊热度榜与历史对比\nAI 风格图谱\n牌谱数据分析可视化\nAPI 服务化与违禁词自检\n反馈有礼与更新日志', 1)
ON DUPLICATE KEY UPDATE `id` = `id`;
