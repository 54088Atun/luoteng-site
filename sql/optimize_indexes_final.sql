-- ============================================================
-- 数据库索引优化 - 最终版（仅添加真正缺失的索引）
-- 背景：init.sql / setup.sql / add_*.sql 已预置多数索引，
--       本脚本只补充缺失且高价值的索引，避免重复冲突。
-- 执行方式：mysql -u你的用户名 -p luoteng < optimize_indexes_final.sql
-- 或在 phpMyAdmin 选中 luoteng 库后导入本文件
-- ============================================================

USE luoteng;

-- ============================================================
-- 1. users 表
--    已有：uk_username / uk_nickname / idx_phone / idx_email / idx_nickname
--    补充：按角色筛选、在线状态判断
-- ============================================================
ALTER TABLE users ADD INDEX idx_role (role);
ALTER TABLE users ADD INDEX idx_last_active (last_active);

-- ============================================================
-- 2. artworks 表
--    已有：idx_sort_order (sort_order)
--    补充：前台列表组合索引（最重要）、后台按日期统计
-- ============================================================
ALTER TABLE artworks ADD INDEX idx_status_sort_created (status, sort_order, created_at);
ALTER TABLE artworks ADD INDEX idx_created_at (created_at);

-- ============================================================
-- 3. artwork_images 表
--    已有：INDEX(artwork_id)
--    补充：按作品查图集并排序的组合索引
-- ============================================================
ALTER TABLE artwork_images ADD INDEX idx_artwork_sort (artwork_id, sort_order);

-- ============================================================
-- 4. comments 表
--    已有：idx_artwork / idx_parent / idx_status / idx_artwork_id
--    补充：作品评论按时间排序、后台按日期统计
-- ============================================================
ALTER TABLE comments ADD INDEX idx_artwork_created (artwork_id, created_at);
ALTER TABLE comments ADD INDEX idx_created_at (created_at);

-- ============================================================
-- 5. page_visits 表
--    已有：idx_user_id / idx_visited_at
--    补充：个人历史记录的复合索引（user_id + visited_at）
-- ============================================================
ALTER TABLE page_visits ADD INDEX idx_user_visited (user_id, visited_at);

-- ============================================================
-- 6. admin_logs 表
--    已有：idx_admin / idx_action / idx_time
--    补充：按操作类型筛选后按时间排序
-- ============================================================
ALTER TABLE admin_logs ADD INDEX idx_action_created (action, created_at);

-- ============================================================
-- 说明：以下表已有充分索引，无需补充
--   confessions / moods     → 已有 idx_created_at
--   game_mj_users           → uid 主键 + idx_beans
--   game_mj_rooms           → idx_status / idx_type_status / idx_created
--   game_mj_players         → uk_room_pos / uk_room_uid / idx_room
--   game_mj_games           → idx_room / idx_winner / idx_created
--   game_mj_friends         → idx_pair / idx_friend_uid
--   game_mj_invites         → idx_invitee_status / idx_inviter
-- ============================================================

-- ============================================================
-- 验证命令（导入后执行）
-- ============================================================
-- EXPLAIN SELECT * FROM artworks WHERE status='published' ORDER BY sort_order, created_at;
--   预期 key 列为 idx_status_sort_created
-- EXPLAIN SELECT * FROM comments WHERE artwork_id=1 ORDER BY created_at;
--   预期 key 列为 idx_artwork_created
-- EXPLAIN SELECT * FROM page_visits WHERE user_id=1 AND visited_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) ORDER BY visited_at DESC LIMIT 50;
--   预期 key 列为 idx_user_visited
