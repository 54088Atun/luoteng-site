-- ============================================================
-- 陆筒工作室站点 - 数据库索引优化脚本
-- 执行方式：mysql -u用户名 -p 数据库名 < optimize_indexes.sql
-- 或登录 MySQL 后 source /www/wwwroot/luoteng.top/sql/optimize_indexes.sql
-- ============================================================

-- ============================================================
-- 1. 检查慢查询日志是否开启（可选，建议开启）
-- ============================================================
-- SHOW VARIABLES LIKE 'slow_query_log%';
-- SHOW VARIABLES LIKE 'long_query_time';
-- 如需开启可执行：
-- SET GLOBAL slow_query_log = 'ON';
-- SET GLOBAL long_query_time = 2;

-- ============================================================
-- 2. users 表索引优化
-- ============================================================

-- 登录接口通过手机号/邮箱/用户名自动识别，需唯一索引加速并保证唯一性
ALTER TABLE users ADD UNIQUE INDEX uk_username (username);
ALTER TABLE users ADD UNIQUE INDEX uk_phone (phone);
ALTER TABLE users ADD UNIQUE INDEX uk_email (email);

-- 管理后台按角色筛选、好友搜索、评论查询 JOIN
ALTER TABLE users ADD INDEX idx_role (role);
ALTER TABLE users ADD INDEX idx_nickname (nickname);

-- 更新最后活跃时间、在线状态判断
ALTER TABLE users ADD INDEX idx_last_active (last_active);

-- ============================================================
-- 3. artworks 表索引优化
-- ============================================================

-- 前台作品列表：WHERE status='published' ORDER BY sort_order, created_at
ALTER TABLE artworks ADD INDEX idx_status_sort_created (status, sort_order, created_at);

-- 排序交换时查找相邻节点
ALTER TABLE artworks ADD INDEX idx_sort_order (sort_order);

-- 管理后台按日期统计
ALTER TABLE artworks ADD INDEX idx_created_at (created_at);

-- ============================================================
-- 4. artwork_images 表索引优化
-- ============================================================

-- 按作品查图集并排序
ALTER TABLE artwork_images ADD INDEX idx_artwork_sort (artwork_id, sort_order);

-- ============================================================
-- 5. comments 表索引优化
-- ============================================================

-- 前台按作品查评论（按时间排序）
ALTER TABLE comments ADD INDEX idx_artwork_created (artwork_id, created_at);

-- 管理后台：按作品+状态筛选
ALTER TABLE comments ADD INDEX idx_artwork_status_created (artwork_id, status, created_at);

-- 按日期统计
ALTER TABLE comments ADD INDEX idx_created_at (created_at);

-- ============================================================
-- 6. page_visits 表索引优化
-- ============================================================

-- 个人历史记录：WHERE user_id=? AND visited_at>=? ORDER BY visited_at DESC
ALTER TABLE page_visits ADD INDEX idx_user_visited (user_id, visited_at);

-- 管理后台今日/近7天统计、最近访问列表
ALTER TABLE page_visits ADD INDEX idx_visited_at (visited_at);

-- ============================================================
-- 7. admin_logs 表索引优化
-- ============================================================

-- 按操作类型筛选后按时间排序
ALTER TABLE admin_logs ADD INDEX idx_action_created (action, created_at);

-- 最近日志列表
ALTER TABLE admin_logs ADD INDEX idx_created_at (created_at);

-- ============================================================
-- 8. confessions / moods 表索引优化
-- ============================================================

-- 近6个月按时间倒序分页
ALTER TABLE confessions ADD INDEX idx_created_at (created_at);
ALTER TABLE moods ADD INDEX idx_created_at (created_at);

-- ============================================================
-- 9. game_mj_rooms 表索引优化
-- ============================================================

-- 管理后台按状态/类型筛选并排序
ALTER TABLE game_mj_rooms ADD INDEX idx_status_type_created (status, game_type, created_at);

-- 活跃房间统计
ALTER TABLE game_mj_rooms ADD INDEX idx_status (status);

-- ============================================================
-- 10. game_mj_players 表索引优化
-- ============================================================

-- 同步房间时按房间查玩家并排序
ALTER TABLE game_mj_players ADD INDEX idx_room_position (room_id, position);

-- ============================================================
-- 11. game_mj_games 表索引优化
-- ============================================================

-- 管理后台按时间倒序分页
ALTER TABLE game_mj_games ADD INDEX idx_created_at (created_at);

-- ============================================================
-- 12. game_mj_users 表索引优化
-- ============================================================

-- 管理后台按豆子数排名
ALTER TABLE game_mj_users ADD INDEX idx_beans (beans DESC);

-- 关联主站用户
ALTER TABLE game_mj_users ADD INDEX idx_uid (uid);

-- ============================================================
-- 13. game_mj_invites 表（已存在，可忽略重复报错）
-- ============================================================
-- 建表时已有 idx_invitee_status 和 idx_inviter，无需重复添加。

-- ============================================================
-- 14. 验证命令
-- ============================================================
-- 执行后可用以下命令验证索引是否生效：
--
-- EXPLAIN SELECT * FROM artworks WHERE status='published' ORDER BY sort_order, created_at;
-- EXPLAIN SELECT * FROM comments WHERE artwork_id=1 ORDER BY created_at;
-- EXPLAIN SELECT * FROM page_visits WHERE user_id=1 AND visited_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) ORDER BY visited_at DESC LIMIT 50;
--
-- 预期 type 列应为：ref / range / index，避免 ALL（全表扫描）
