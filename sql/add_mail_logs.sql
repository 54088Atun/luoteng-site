-- ============================================================
-- 邮件去向追踪 · mail_logs 建表迁移
-- 目标：记录每封事务性邮件的发送结果与链接点击结果，
--       形成「发出 → 点击」闭环，供后台「邮件管理」排查与统计。
--
-- ⭐ 推荐改用 PHP 脚本执行（无选库歧义，幂等，带核验报告）：
--      cd /www/wwwroot/luoteng.top.test
--      php scripts/mail_logs_migrate.php            # 先预览将执行的变更
--      php scripts/mail_logs_migrate.php --yes      # 确认后执行
--      php scripts/mail_logs_migrate.php --check    # 只做核验
--    本 SQL 文件保留给习惯用 phpMyAdmin / mysql 客户端的场景，
--    但导入前必须在左侧栏先点中站点库，否则会报 #1109。
--
-- ⚠️ 若报 #1109 Unknown table 'USERS' in information_schema
--    说明 phpMyAdmin 的当前库不是业务库（可能停留在 information_schema）。
--    解决：取消下面这行的注释并改成实际库名后整体执行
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
-- 第 1 步：新建 mail_logs 邮件去向追踪表
--   - selector 关联 email_tokens.selector，用于统计「邮件是否被点击」
--   - status：pending（已落库待发）/ sent（SMTP 已接受）/ failed（发送失败）
--   - last_click_result：ok / used / expired / mismatch / not_found
-- ============================================================
CREATE TABLE IF NOT EXISTS `mail_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT 0 COMMENT '关联 users.id，0=无关联',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '收件邮箱',
  `purpose` varchar(20) NOT NULL DEFAULT 'other' COMMENT '邮件种类：verify/reset/test/notify/other',
  `subject` varchar(255) NOT NULL DEFAULT '' COMMENT '邮件主题',
  `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT '发送状态：pending/sent/failed',
  `error` varchar(500) NOT NULL DEFAULT '' COMMENT '失败原因（仅失败时）',
  `smtp_response` varchar(255) NOT NULL DEFAULT '' COMMENT 'SMTP 应答摘要（如 250 Data Ok: queued as ...）',
  `selector` char(32) DEFAULT NULL COMMENT '关联 email_tokens.selector，用于统计点击',
  `sent_at` datetime DEFAULT NULL COMMENT '发出时间（SMTP 接受）',
  `clicked_at` datetime DEFAULT NULL COMMENT '首次点击邮件链接时间',
  `click_count` int unsigned NOT NULL DEFAULT 0 COMMENT '链接点击次数',
  `last_click_result` varchar(16) NOT NULL DEFAULT '' COMMENT '最近一次点击结果：ok/used/expired/mismatch/not_found',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '触发发送的客户端 IP',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_user` (`user_id`),
  KEY `idx_purpose` (`purpose`),
  KEY `idx_status` (`status`),
  KEY `idx_selector` (`selector`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='邮件发送与点击追踪';


-- ============================================================
-- 第 2 步：迁移结果核验
-- ============================================================
SELECT '=== 迁移后核验 ===' AS section;

SELECT COLUMN_NAME AS 列名, COLUMN_TYPE AS 类型, IS_NULLABLE AS 可空,
       IFNULL(COLUMN_DEFAULT, 'NULL') AS 默认值
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mail_logs'
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME AS 索引名, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS 列
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mail_logs'
GROUP BY INDEX_NAME;

SELECT COUNT(*) AS mail_logs表已创建_1为是
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mail_logs';

-- ============================================================
-- 迁移完成。预期结果：
--   1. mail_logs 表已创建 = 1
--   2. 列清单包含 selector / status / click_count / last_click_result 等
--   3. 索引包含 PRIMARY 与 idx_email / idx_user / idx_purpose / idx_status / idx_selector / idx_created
-- 说明：本表仅记录发信与点击，不含任何业务写操作；建表后可平滑上线，无需重新部署代码。
-- ============================================================
