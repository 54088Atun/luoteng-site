-- ============================================================
-- 访问日志 · visit_logs 建表迁移
-- 目标：记录每一次页面访问的「谁 / 从哪来 / 看了哪个页面」，
--       同时覆盖登录用户与未登录陌生人，供后台「访问日志管理」排查与统计。
--
-- 为什么不在原 page_visits 上扩展：
--   1) page_visits.user_id 为 NOT NULL 且有外键指向 users(id)，
--      陌生人没有用户行，物理上无法插入；
--   2) page_visits 同时承担「我的浏览历史」（get_history.php 按 user_id 查），
--      混入陌生人与高频匿名访问会污染该语义；
--   3) 本表定位是审计日志，不做外键约束 —— 用户注销后历史访问记录仍需保留。
--
-- ⭐ 推荐改用 PHP 脚本执行（无选库歧义，幂等，带核验报告）：
--      cd /www/wwwroot/luoteng.top.test
--      php scripts/visit_logs_migrate.php            # 先预览将执行的变更
--      php scripts/visit_logs_migrate.php --yes      # 确认后执行
--      php scripts/visit_logs_migrate.php --check    # 只做核验
--    本 SQL 文件保留给习惯用 phpMyAdmin / mysql 客户端的场景，
--    但导入前必须在左侧栏先点中站点库，否则会报 #1109。
--
-- ⚠️ 若报 #1109 Unknown table 'USERS' in information_schema
--    说明 phpMyAdmin 的当前库不是业务库。解决：取消下面这行注释并改成实际库名后整体执行
--  USE luoteng_test;
--
-- 执行前提：已备份数据库（宝塔 → 数据库 → 备份）
-- 安全性：CREATE TABLE IF NOT EXISTS，幂等，可重复执行不报错。
-- ============================================================

-- ============================================================
-- 第 0 步：执行环境自检（务必先确认这一行输出）
-- ============================================================
SELECT
    DATABASE() AS 当前数据库,
    CASE
        WHEN DATABASE() IS NULL
            THEN '❌ 未选择数据库：请在左侧栏点击站点库后重新执行'
        WHEN DATABASE() = 'information_schema'
            THEN '❌ 当前连的是 information_schema：请切换到站点库后重新执行'
        WHEN DATABASE() IN ('mysql', 'performance_schema', 'sys')
            THEN CONCAT('❌ 当前连的是系统库 ', DATABASE(), '：请切换到站点库')
        ELSE CONCAT('✅ 环境正确：', DATABASE(), '，可继续执行后续步骤')
    END AS 环境自检;


-- ============================================================
-- 第 1 步：新建 visit_logs 访问日志表
--   - user_id：登录用户（关联 users.id）；0 表示陌生人，与 mail_logs 约定一致
--   - visitor_key：陌生人在浏览器本地生成的稳定标识（32 位十六进制），
--                  用于把同一访客的多次访问串成一条轨迹；登录用户可为空
--   - ip：客户端 IP（IPv6 最长 45 字符），来源 REMOTE_ADDR（与全站其它接口一致）
--   - 不建外键：审计日志需在用户被删除后依然保留
-- ============================================================
CREATE TABLE IF NOT EXISTS `visit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT 0 COMMENT '关联 users.id，0=陌生人（未登录）',
  `visitor_key` char(32) DEFAULT NULL COMMENT '匿名访客本地标识（32位十六进制）',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '客户端 IP',
  `user_agent` varchar(255) NOT NULL DEFAULT '' COMMENT '浏览器 UA（已截断）',
  `page_name` varchar(100) NOT NULL DEFAULT '' COMMENT '页面名称',
  `page_url` varchar(255) NOT NULL DEFAULT '' COMMENT '页面路径',
  `referer` varchar(255) NOT NULL DEFAULT '' COMMENT '来源页（站外来源或站内上一页）',
  `visited_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '访问时间',
  PRIMARY KEY (`id`),
  KEY `idx_user_visited` (`user_id`,`visited_at`),
  KEY `idx_visitor_visited` (`visitor_key`,`visited_at`),
  KEY `idx_ip` (`ip`),
  KEY `idx_visited` (`visited_at`),
  KEY `idx_page_url` (`page_url`(64))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='网站访问日志（含未登录陌生人）';


-- ============================================================
-- 第 2 步：迁移结果核验
-- ============================================================
SELECT '=== 迁移后核验 ===' AS section;

SELECT COLUMN_NAME AS 列名, COLUMN_TYPE AS 类型, IS_NULLABLE AS 可空,
       IFNULL(COLUMN_DEFAULT, 'NULL') AS 默认值
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'visit_logs'
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME AS 索引名, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS 列
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'visit_logs'
GROUP BY INDEX_NAME;

SELECT COUNT(*) AS visit_logs表已创建_1为是
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'visit_logs';

-- ============================================================
-- 迁移完成。预期结果：
--   1. visit_logs 表已创建 = 1
--   2. 列清单包含 user_id / visitor_key / ip / user_agent / page_name / page_url / referer / visited_at
--   3. 索引包含 PRIMARY 与 idx_user_visited / idx_visitor_visited / idx_ip / idx_visited / idx_page_url
-- 说明：本表仅记录访问，不含任何业务写操作；建表后可平滑上线，无需重新部署代码。
--       未建表时埋点接口静默跳过、后台页显示「尚未迁移」，不影响前台访问。
-- ============================================================
