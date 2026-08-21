-- ============================================================
-- 陆筒工作室 数据库日志 & 网站更新日志 合并脚本（三合一）
-- 目标库: luoteng (生产) / luoteng_test (测试)
-- 合并来源:
--   1. luoteng_update_log.sql                  db_update_log 表 + v1.0~v2.8 schema 变更日志
--   2. luoteng_changelog_backfill.sql          changelog 网站更新日志补录 v2.1~v2.7（完整版）
--   3. luoteng_changelog_backfill_v2_3_v2_7.sql v2.3~v2.7 子集，已被 #2 完整版覆盖，故不重复拼接
-- 幂等性: CREATE TABLE IF NOT EXISTS + WHERE NOT EXISTS version 守卫，可重复执行
-- 说明: 本脚本仅生成，不负责执行；执行请用 mysql 客户端或 phpMyAdmin
-- ============================================================



-- ############################################################################
-- # PART 1 / 2  数据库 schema 变更日志（db_update_log）
-- # 来源: luoteng_update_log.sql
-- ############################################################################

-- ============================================================
-- 更新日志元数据表
-- 用于记录每次数据库 schema/结构变更的版本、说明、SQL 内容与执行时间
-- ============================================================
CREATE TABLE IF NOT EXISTS `db_update_log` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version`     VARCHAR(20)  NOT NULL DEFAULT '' COMMENT '版本号',
  `phase`       VARCHAR(50)  NOT NULL DEFAULT '' COMMENT '所属阶段',
  `title`       VARCHAR(200) NOT NULL COMMENT '变更标题',
  `description` TEXT COMMENT '变更详细说明',
  `sql_text`    LONGTEXT COMMENT '本次执行的 SQL 内容（节选或完整）',
  `applied_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '记录应用时间',
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '是否有效',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_version` (`version`),
  KEY `idx_phase` (`phase`),
  KEY `idx_applied_at` (`applied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='数据库 schema 更新日志';

-- ============================================================
-- v1.0  项目初始化（基线库结构）
-- 阶段: 项目初始化
-- 说明: 站点基线表结构，包含 users / artworks / comments / confessions /
--       moods / page_visits / admin_logs 等核心表。
--       具体建表语句见仓库历史 init.sql / setup.sql，本日志仅做记录。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v1.0', '项目初始化', '站点基线库结构初始化',
  '创建用户表、作品表、作品图片表、评论表、告白墙表、心情板表、页面访问统计表、管理员日志表等核心表结构；定义主键、外键与初始索引。',
  '-- 基线 schema（详见历史 init.sql / setup.sql）\n-- CREATE TABLE users (...);\n-- CREATE TABLE artworks (...);\n-- CREATE TABLE artwork_images (...);\n-- CREATE TABLE comments (...);\n-- CREATE TABLE confessions (...);\n-- CREATE TABLE moods (...);\n-- CREATE TABLE page_visits (...);\n-- CREATE TABLE admin_logs (...);',
  '2026-08-01 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v1.0');

-- ============================================================
-- v1.1  麻将模块基础表
-- 阶段: 业务功能
-- 说明: 在线麻将模块所需表结构：用户资产、房间、玩家、对局、好友关系等。
--       具体建表语句见 ws/ 与 api/mj/ 历史脚本，本日志仅做记录。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v1.1', '业务功能', '在线麻将模块基础表创建',
  '创建 game_mj_users（豆子资产）、game_mj_rooms（房间）、game_mj_players（玩家座位）、game_mj_games（对局记录）、game_mj_friends（好友关系）等表，支持实时 WebSocket 对战。',
  '-- 麻将模块 schema（详见历史麻将相关脚本）\n-- CREATE TABLE game_mj_users (...);\n-- CREATE TABLE game_mj_rooms (...);\n-- CREATE TABLE game_mj_players (...);\n-- CREATE TABLE game_mj_games (...);\n-- CREATE TABLE game_mj_friends (...);',
  '2026-08-05 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v1.1');

-- ============================================================
-- v2.1  旧密码兼容迁移
-- 阶段: 安全加固
-- 文件: sql/add_legacy_6digit.sql
-- 说明: 登录时若检测到 6 位旧密码，系统自动补两个 0 升级为 8 位，并标记该字段。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.1', '安全加固', '旧 6 位密码兼容迁移标记',
  '为 users 表新增 legacy_6digit 字段并建立索引，用于兼容历史 6 位密码用户；登录时自动在末尾补 00 升级为 8 位密码。',
  "ALTER TABLE users ADD COLUMN legacy_6digit TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否原6位密码用户（末尾补00迁移）' AFTER password_hash;\nCREATE INDEX idx_users_legacy_6digit ON users(legacy_6digit);",
  '2026-08-12 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.1');

-- ============================================================
-- v2.2  好友邀请通知表
-- 阶段: 业务功能
-- 文件: sql/add_invite_table.sql
-- 说明: 麻将好友邀请功能，支持 pending / accepted / rejected / expired 四种状态。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.2', '业务功能', '麻将好友邀请通知表',
  '新增 game_mj_invites 表，用于存储好友邀请、房间邀请状态与过期时间，支持 invitee 与 inviter 双向索引。',
  "CREATE TABLE IF NOT EXISTS game_mj_invites (\n  id INT AUTO_INCREMENT PRIMARY KEY,\n  inviter_uid INT NOT NULL,\n  invitee_uid INT NOT NULL,\n  room_id VARCHAR(10) NOT NULL,\n  status ENUM('pending','accepted','rejected','expired') NOT NULL DEFAULT 'pending',\n  reject_reason VARCHAR(100) DEFAULT NULL,\n  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n  expires_at DATETIME NOT NULL,\n  INDEX idx_invitee_status (invitee_uid, status),\n  INDEX idx_inviter (inviter_uid)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",
  '2026-08-13 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.2');

-- ============================================================
-- v2.3  用户最后活跃时间字段
-- 阶段: 业务功能
-- 文件: sql/add_last_active.sql
-- 说明: 用于好友在线状态判断与后续索引优化。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.3', '业务功能', '用户最后活跃时间字段',
  '为 users 表添加 last_active 字段，用于好友在线状态判断；后续在 optimize_indexes_final.sql 中补充 idx_last_active 索引。',
  "USE luoteng;\nALTER TABLE users ADD COLUMN last_active DATETIME DEFAULT NULL;",
  '2026-08-14 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.3');

-- ============================================================
-- v2.4  数据库索引优化（完整版）
-- 阶段: 性能优化
-- 文件: sql/optimize_indexes.sql
-- 说明: 覆盖 13 个表的索引补充，包含唯一索引、复合索引与普通索引。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.4', '性能优化', '数据库索引优化（完整版）',
  '针对登录识别、后台筛选、作品列表、评论查询、访问记录、管理日志、告白墙/心情板、麻将运营等场景补充索引；共覆盖 users / artworks / artwork_images / comments / page_visits / admin_logs / confessions / moods / game_mj_rooms / game_mj_players / game_mj_games / game_mj_users 等表。',
  "ALTER TABLE users ADD UNIQUE INDEX uk_username (username), ADD UNIQUE INDEX uk_phone (phone), ADD UNIQUE INDEX uk_email (email), ADD INDEX idx_role (role), ADD INDEX idx_nickname (nickname), ADD INDEX idx_last_active (last_active);\nALTER TABLE artworks ADD INDEX idx_status_sort_created (status, sort_order, created_at), ADD INDEX idx_sort_order (sort_order), ADD INDEX idx_created_at (created_at);\nALTER TABLE artwork_images ADD INDEX idx_artwork_sort (artwork_id, sort_order);\nALTER TABLE comments ADD INDEX idx_artwork_created (artwork_id, created_at), ADD INDEX idx_artwork_status_created (artwork_id, status, created_at), ADD INDEX idx_created_at (created_at);\nALTER TABLE page_visits ADD INDEX idx_user_visited (user_id, visited_at), ADD INDEX idx_visited_at (visited_at);\nALTER TABLE admin_logs ADD INDEX idx_action_created (action, created_at), ADD INDEX idx_created_at (created_at);\nALTER TABLE confessions ADD INDEX idx_created_at (created_at);\nALTER TABLE moods ADD INDEX idx_created_at (created_at);\nALTER TABLE game_mj_rooms ADD INDEX idx_status_type_created (status, game_type, created_at), ADD INDEX idx_status (status);\nALTER TABLE game_mj_players ADD INDEX idx_room_position (room_id, position);\nALTER TABLE game_mj_games ADD INDEX idx_created_at (created_at);\nALTER TABLE game_mj_users ADD INDEX idx_beans (beans DESC), ADD INDEX idx_uid (uid);",
  '2026-08-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.4');

-- ============================================================
-- v2.5  数据库索引优化（最终版 · 仅补缺失索引）
-- 阶段: 性能优化
-- 文件: sql/optimize_indexes_final.sql
-- 说明: 基于已有索引去重，仅补充真正缺失且高价值的索引，避免重复冲突。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.5', '性能优化', '数据库索引优化（最终版 · 去重补全）',
  '在完整版索引优化基础上，识别 init.sql / setup.sql / 前期脚本已预置的索引，仅补充缺失且高价值的索引：users.role、users.last_active、artworks.status_sort_created、artworks.created_at、artwork_images.artwork_sort、comments.artwork_created、comments.created_at、page_visits.user_visited、admin_logs.action_created。',
  "USE luoteng;\nALTER TABLE users ADD INDEX idx_role (role), ADD INDEX idx_last_active (last_active);\nALTER TABLE artworks ADD INDEX idx_status_sort_created (status, sort_order, created_at), ADD INDEX idx_created_at (created_at);\nALTER TABLE artwork_images ADD INDEX idx_artwork_sort (artwork_id, sort_order);\nALTER TABLE comments ADD INDEX idx_artwork_created (artwork_id, created_at), ADD INDEX idx_created_at (created_at);\nALTER TABLE page_visits ADD INDEX idx_user_visited (user_id, visited_at);\nALTER TABLE admin_logs ADD INDEX idx_action_created (action, created_at);",
  '2026-08-15 12:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.5');

-- ============================================================
-- v2.6  多态点赞表
-- 阶段: 业务功能
-- 文件: sql/likes_table.sql
-- 说明: 同一张表同时支持告白墙(confession)与心情板(mood)点赞，带唯一约束防刷。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.6', '业务功能', '告白墙/心情板多态点赞表',
  '新增 likes 表，通过 target_type + target_id 多态支持告白墙与心情板点赞；使用唯一键 uq_like 保证同一用户对同一内容只能点赞一次；外键 users.id ON DELETE CASCADE 实现用户注销级联清理。',
  "CREATE TABLE IF NOT EXISTS `likes` (\n  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n  `target_type` ENUM('confession','mood') NOT NULL COMMENT '点赞目标类型',\n  `target_id` BIGINT UNSIGNED NOT NULL COMMENT '目标内容ID（confessions.id / moods.id）',\n  `user_id` INT UNSIGNED NOT NULL COMMENT '点赞用户ID（users.id）',\n  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '点赞时间',\n  PRIMARY KEY (`id`),\n  UNIQUE KEY `uq_like` (`target_type`, `target_id`, `user_id`),\n  KEY `idx_target` (`target_type`, `target_id`),\n  CONSTRAINT `likes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='告白墙/心情板 点赞表';",
  '2026-08-16 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.6');

-- ============================================================
-- v2.7  WebSocket 服务增量字段
-- 阶段: 业务功能
-- 文件: ws/schema.sql
-- 说明: 支持人机陪玩与机器人占座昵称。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.7', '业务功能', '麻将玩家表人机字段扩展',
  '为 game_mj_players 表新增 is_bot 与 nickname 字段，用于标识机器人玩家与显示人机昵称，支持机器人陪玩功能。',
  "USE luoteng;\nALTER TABLE game_mj_players ADD COLUMN is_bot TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否机器人';\nALTER TABLE game_mj_players ADD COLUMN nickname VARCHAR(64) DEFAULT '' COMMENT '玩家/人机昵称（人机占座时使用）';",
  '2026-08-17 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.7');

-- ============================================================
-- v2.8  六大创新模块数据库变更
-- 阶段: 业务功能
-- 文件: sql/innovation_20260820.sql
-- 说明: 画廊热度统计、AI 标签、作品点赞、更新日志表。
-- ============================================================
INSERT INTO `db_update_log` (`version`, `phase`, `title`, `description`, `sql_text`, `applied_at`)
SELECT 'v2.8', '业务功能', '六大创新模块数据库变更',
  '新增 artwork_views 表记录作品级浏览；扩展 likes.target_type 支持 artwork；为 artworks 增加 ai_style / ai_tags / is_ai 字段；新增 changelog 表用于常态化展示功能迭代。',
  "CREATE TABLE IF NOT EXISTS `artwork_views` (\n  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n  `artwork_id` INT UNSIGNED NOT NULL,\n  `user_id` INT UNSIGNED DEFAULT NULL,\n  `viewed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,\n  PRIMARY KEY (`id`),\n  KEY `idx_artwork_time` (`artwork_id`, `viewed_at`),\n  KEY `idx_user_time` (`user_id`, `viewed_at`)\n);\nALTER TABLE `likes` MODIFY COLUMN `target_type` ENUM('confession','mood','artwork') NOT NULL;\nALTER TABLE `artworks` ADD COLUMN `ai_style` VARCHAR(50) DEFAULT NULL, ADD COLUMN `ai_tags` VARCHAR(255) DEFAULT NULL, ADD COLUMN `is_ai` TINYINT(1) NOT NULL DEFAULT 0;\nCREATE TABLE IF NOT EXISTS `changelog` (\n  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,\n  `version` VARCHAR(20) NOT NULL DEFAULT '',\n  `title` VARCHAR(100) NOT NULL,\n  `content` TEXT NOT NULL,\n  `is_active` TINYINT(1) NOT NULL DEFAULT 1,\n  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,\n  PRIMARY KEY (`id`),\n  KEY `idx_active_time` (`is_active`, `created_at`)\n);",
  '2026-08-20 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `db_update_log` WHERE `version` = 'v2.8');

-- ============================================================
-- 查询示例：查看全部更新记录
-- ============================================================
-- SELECT version, phase, title, applied_at FROM db_update_log WHERE is_active = 1 ORDER BY applied_at;


-- ############################################################################
-- # PART 2 / 2  网站更新日志补录（changelog）v2.1 ~ v2.7
-- # 来源: luoteng_changelog_backfill.sql（完整版，已覆盖 v2_3_v2_7 子集）
-- ############################################################################

-- ============================================================
-- 陆筒工作室 更新日志(changelog) 历史版本补录脚本（完整版）
-- 目标库: luoteng (生产) / luoteng_test (测试)
-- 补录范围: v2.1 ~ v2.7（v2.8 六模块已存在于 sql/innovation_20260820.sql 初始数据，本脚本不重复插入）
-- 幂等性: 每条均带 WHERE NOT EXISTS version 守卫，可重复执行
-- created_at 显式指定为各里程碑 commit 时间，保证 changelog.html 按时间倒序展示正确
-- 说明: 本脚本仅生成，不负责执行；执行请用 mysql 客户端或 phpMyAdmin
-- ============================================================

-- v2.7  hover 时长提升至 0.4s 渐进渐出（对应 commit cb33196）
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.7', 'hover 手感提升：渐进渐出时长增至 0.4s', '下划线/扫光/卡片 zoom/遮罩统一 --dur-slow(0.4s) + ease-out-soft 柔和曲线\n按压快反馈保持 0.15s 不被拖慢\n全站 hover 渐进渐出更自然平和', '2026-08-20 15:07:31'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.7');

-- v2.6  hover 动效柔和化（对应 commit 37e7eb5）
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.6', 'hover 动效柔和化：渐进渐出过渡', '下划线/扫光补 opacity 联合过渡，消除僵硬硬切\n过渡曲线统一 ease-out-soft\n版本号全站同步递增', '2026-08-20 13:30:29'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.6');

-- v2.5  hover 全站动效提升（对应 commit 339be15）
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.5', '全站 hover 动效提升', '按钮按压反馈\n作品卡片 hover zoom\n链接下划线滑入展开\n覆盖全站 CSS 与游戏子站', '2026-08-20 12:56:11'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.5');

-- v2.4  hover 质感专项（对应 commit f0e23e7）
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.4', 'hover 质感专项：全站过渡补齐', '全站 hover/focus-visible 补齐 transition，统一 150-250ms 柔和曲线\n颜色 hover 杜绝硬切\nfocus-visible 键盘态注入不与 hover 冲突\ncommon.css 魔法数字消除', '2026-08-19 20:11:24'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.4');

-- v2.3  全站动效规范统一（对应 commit ae9525c）
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.3', '全站动效规范统一', 'easing/时长 CSS 变量化，替换魔法数字（--dur-fast/base/slow、--ease-out-soft）\nhover 统一 150-250ms 柔和曲线\n模态/入场动画统一 ease-out-soft', '2026-08-19 19:46:32'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.3');

-- v2.2  08-19 社区互动与移动端体验升级（对应 commits 65dae52/8c534d3/ceb08a2/17cb125/259de6c/db6b8e8 等）
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.2', '社区互动与移动端体验升级', '告白墙/心情板点赞功能，点赞弹跳动画\n社区互动微交互优化（评论/留言动效）\n麻将页全新设计 + 游戏大厅页脚/筛选/hover 优化\n回到顶部独立注入 + 作品集加载更多 + 全站按钮加载态统一\n移动端专项：评论区排行榜卡片化、小游戏横屏适配\na11y 收尾：骨架屏同构消除 CLS、对比度加深、表单标签关联', '2026-08-19 15:57:36'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.2');

-- v2.1  08-18 全站可访问性与移动端体验基础专项（对应 commits 47c9a69/77dc71f/6672cd9/9969ce3/4327ca2 等）
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.1', '全站可访问性与移动端体验基础', '可访问性专项：对比度加深/触控目标优化/可爬取链接/语义标签\n留言防垃圾 + 后台权限细分 + 数据库备份 + 健康检查\nUX P0：动效与断点规范、吸顶阴影、移动端抽屉导航+底部 Tab 栏、单列布局、横屏处理、footer 与返回顶部、主题切换、44px 触控目标\nP1 体验：卡片 hover 提升、图片懒加载渐入、作品集骨架屏、阅读进度条', '2026-08-18 20:49:09'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.1');
