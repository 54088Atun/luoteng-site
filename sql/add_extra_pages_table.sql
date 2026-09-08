-- ============================================================
-- 小小众小页面卡片管理表
-- 说明：将前台 /extras 及游戏入口等所有小页面卡片纳入后台管理，
--       支持图标、名称、简介、跳转地址、显示隐藏、排序等设置。
--       link_type 区分内部路由(internal)与外部链接(external)。
--       icon 支持 emoji/字符，或上传图片后写入 /uploads/ 图片 URL。
-- ============================================================

CREATE TABLE IF NOT EXISTS `extra_pages` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key`         VARCHAR(32)  NOT NULL COMMENT '唯一标识（如 fortune / shuntou）',
  `name`        VARCHAR(50)  NOT NULL COMMENT '展示名称',
  `icon`        VARCHAR(500) NOT NULL DEFAULT '🔗' COMMENT '页面图标：emoji/字符，或 /uploads 图片 URL',
  `description` VARCHAR(120) NOT NULL DEFAULT '' COMMENT '简介',
  `url`         VARCHAR(500) NOT NULL COMMENT '跳转地址：内部路由以 / 开头，外部链接以 http(s):// 开头',
  `link_type`   ENUM('internal','external') NOT NULL DEFAULT 'internal' COMMENT '链接类型',
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '是否展示',
  `sort_order`  INT          NOT NULL DEFAULT 0 COMMENT '排序值，越大越靠前',
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key` (`key`),
  KEY `idx_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='小小众小页面卡片';

-- 已建表环境升级：icon 加长以容纳图片 URL（幂等，可重复执行）
ALTER TABLE `extra_pages`
  MODIFY COLUMN `icon` VARCHAR(500) NOT NULL DEFAULT '🔗' COMMENT '页面图标：emoji/字符，或 /uploads 图片 URL';

-- 初始化全部现有小页面卡片
INSERT INTO `extra_pages` (`key`, `name`, `icon`, `description`, `url`, `link_type`, `is_active`, `sort_order`) VALUES
('fortune',     '每日一筒',   '🀄', '抽一张今日麻将签，AI 帮你解今日签文',            '/extras/fortune',     'internal', 1, 100),
('countdown',   '摸牌倒计时', '⏰', '距离牌局开始还有...',                          '/extras/countdown',   'internal', 1, 90),
('moodboard',   '心情板',     '📌', '随便贴点什么',                                  '/extras/moodboard',   'internal', 1, 80),
('luck-meter',  '牌运测试',   '🌶️', '测测今日牌运，AI 运势点评',                    '/extras/luck-meter',  'internal', 1, 70),
('confession',  '告白墙',     '💌', '匿名说点什么',                                  '/extras/confession',  'internal', 1, 60),
('rain',        '听雨',       '🌧️', '白噪音放松，AI 陪你安静片刻',                  '/extras/rain',        'internal', 1, 50),
('shuntou',     '瞬投｜无畏契约点位库', '🎯', '专为国服玩家打造的无畏契约地图点位、技能阵容与投掷教学数据库。', 'https://shuntou.top/', 'external', 1, 40),
('games',       '小游戏合集', '🎮', '精选 H5 小游戏随心玩',                          '/games',              'internal', 1, 30),
('mahjong',     '麻将游戏',   '🀄', '贵阳捉鸡·重庆·成都·广东·北方',              '/games/mahjong',      'internal', 1, 20)
ON DUPLICATE KEY UPDATE `id` = `id`;
