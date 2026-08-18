-- ============================================================
-- P2 WebSocket 服务 - 数据库增量变更
-- ============================================================
-- 执行方式: mysql -u用户名 -p < schema.sql
-- 如果列已存在会报 "Duplicate column"，可安全忽略
-- ============================================================

USE luoteng;

ALTER TABLE game_mj_players ADD COLUMN is_bot TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否机器人';
ALTER TABLE game_mj_players ADD COLUMN nickname VARCHAR(64) DEFAULT '' COMMENT '玩家/人机昵称（人机占座时使用）';
