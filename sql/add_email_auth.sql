-- ============================================================
-- M2 · 邮箱验证体系数据库迁移
-- 目标：users 增加验证状态字段 + 新建 email_tokens 令牌表
--
-- ⭐ 推荐改用 PHP 脚本执行（无选库歧义，幂等，带核验报告）：
--      cd /www/wwwroot/luoteng.top.test
--      php scripts/m2_migrate.php            # 先预览将执行的变更
--      php scripts/m2_migrate.php --yes      # 确认后执行
--      php scripts/m2_migrate.php --yes --backup   # 执行前自动备份（推荐）
--    本 SQL 文件保留给习惯用 phpMyAdmin / mysql 客户端的场景，
--    但导入前必须在左侧栏先点中站点库，否则会报 #1109。
--
-- ⚠️ 若报 #1109 Unknown table 'USERS' in information_schema
--    说明 phpMyAdmin 的当前库不是业务库（可能停留在 information_schema）。
--    解决：取消下面这行的注释并改成实际库名后整体执行
--  USE luoteng_test;
--
-- 执行前提：
--   1. 已执行 php scripts/m2_precheck.php 并确认「重复邮箱」为空
--      ⚠️ 若有重复邮箱，必须先处理，否则第 5 步会跳过加唯一索引：
--         php scripts/m2_fix_dup_email.php                    # 查看重复分组
--         php scripts/m2_fix_dup_email.php --fix-keep=<ID>    # 预览处理方案
--         php scripts/m2_fix_dup_email.php --fix-keep=<ID> --yes   # 执行
--   2. 已备份数据库（宝塔 → 数据库 → 备份）
--   3. 执行完成务必查看第 8 步核验输出
--
-- 安全性：全部语句幂等，可重复执行不会报错；已存在的列/索引/表会跳过。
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
-- 第 1 步：users 增加 email_verified 字段
--   1 = 已验证 / 0 = 未验证；管理员在第 6 步单独置 1
-- ============================================================
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
             AND COLUMN_NAME = 'email_verified');
SET @s := IF(@c = 0,
    'ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''邮箱是否已验证'' AFTER email',
    'SELECT ''email_verified 已存在，跳过'' AS info');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;


-- ============================================================
-- 第 2 步：users 增加 email_verified_at 字段
-- ============================================================
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
             AND COLUMN_NAME = 'email_verified_at');
SET @s := IF(@c = 0,
    'ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL COMMENT ''邮箱验证通过时间'' AFTER email_verified',
    'SELECT ''email_verified_at 已存在，跳过'' AS info');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;


-- ============================================================
-- 第 3 步：规范化 email 列（可空性 + 默认值）
--   3a. 确保可空 —— 第 4 步要把空邮箱写成 NULL，NOT NULL 会直接失败
--   3b. 默认值改为 NULL —— 原默认值是 ''，未指定邮箱的新用户会写入空字符串，
--       在唯一索引下 '' 只能存在一行，第二行即冲突
--   本步自动读取原 COLUMN_TYPE，只改「可空性 + 默认值」，不改字段长度。
-- ============================================================
SET @ctype := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
                 AND COLUMN_NAME = 'email');
SET @isnull := (SELECT IS_NULLABLE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
                  AND COLUMN_NAME = 'email');
SET @isnull_default := (SELECT IFNULL(COLUMN_DEFAULT, 'NULL') FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
                          AND COLUMN_NAME = 'email');
SET @s := IF(@ctype IS NULL,
    'SELECT ''⚠️ email 列不存在，请确认库是否选对'' AS warning',
    IF(@isnull = 'YES' AND @isnull_default = 'NULL',
        'SELECT ''email 列已可空且默认 NULL，跳过'' AS info',
        CONCAT('ALTER TABLE users MODIFY COLUMN email ', @ctype,
               ' NULL DEFAULT NULL COMMENT ''邮箱（未绑定时为 NULL）''')));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;


-- ============================================================
-- 第 4 步：空字符串邮箱转 NULL（必须在加唯一索引之前！）
--   原因：MySQL 唯一索引下 '' 只能存在一行，多个手机注册用户的
--         空邮箱会互相冲突，导致注册写入失败。
-- ============================================================
UPDATE users SET email = NULL WHERE email = '';
SELECT ROW_COUNT() AS 已转为NULL的行数;


-- ============================================================
-- 第 5 步：补 uk_email 唯一索引（三重防护）
--   仅当：索引不存在 且 无重复邮箱 且 空字符串已转 NULL 时才执行
-- ============================================================
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
               AND INDEX_NAME = 'uk_email');
SET @dup := (SELECT COUNT(*) FROM (
                SELECT email FROM users
                WHERE email IS NOT NULL AND email <> ''
                GROUP BY email HAVING COUNT(*) > 1
             ) AS d);
SET @s := IF(@idx > 0,
    'SELECT ''uk_email 已存在，跳过'' AS info',
    IF(@dup > 0,
        CONCAT('SELECT ''⚠️ 存在重复邮箱，已跳过加索引！请先执行 ',
               'php scripts/m2_fix_dup_email.php --fix-keep=<ID> --yes 处理，再重跑本脚本'' AS warning'),
        'ALTER TABLE users ADD UNIQUE INDEX uk_email (email)'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;


-- ============================================================
-- 第 6 步：管理员豁免验证（D1：仅 super_admin / admin 豁免）
--   注意：observer 不在豁免列表，必须验证（D2）
-- ============================================================
UPDATE users
SET email_verified = 1, email_verified_at = NOW()
WHERE role IN ('super_admin', 'admin')
  AND email_verified = 0;
SELECT ROW_COUNT() AS 已豁免的管理员数;


-- ============================================================
-- 第 7 步：新建 email_tokens 令牌表
--   安全设计：selector 明文索引用于查找，token_hash 存 SHA-256，
--             明文 token 只存在于邮件链接中，库泄露也无法直接利用
-- ============================================================
CREATE TABLE IF NOT EXISTS email_tokens (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL                 COMMENT '关联 users.id',
    email       VARCHAR(100) NOT NULL                 COMMENT '目标邮箱（用于校验是否已变更）',
    selector    CHAR(32)     NOT NULL                 COMMENT '明文选择符，用于索引查找',
    token_hash  CHAR(64)     NOT NULL                 COMMENT '验证码 SHA-256，明文仅在邮件链接中',
    purpose     ENUM('verify','reset') NOT NULL       COMMENT '用途：邮箱验证 / 重置密码',
    expires_at  DATETIME     NOT NULL                 COMMENT '过期时间（签发后 1 小时）',
    used_at     DATETIME     NULL DEFAULT NULL        COMMENT '使用时间，非空表示已消费',
    ip          VARCHAR(45)  NULL DEFAULT NULL        COMMENT '签发时客户端 IP',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_selector (selector),
    KEY idx_user_purpose (user_id, purpose),
    KEY idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='邮箱验证/重置密码令牌';


-- ============================================================
-- 第 8 步：迁移结果核验
-- ============================================================
SELECT '=== 迁移后核验 ===' AS section;

SELECT COLUMN_NAME AS 新增列, COLUMN_TYPE AS 类型, IS_NULLABLE AS 可空,
       IFNULL(COLUMN_DEFAULT, 'NULL') AS 默认值
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
  AND COLUMN_NAME IN ('email_verified', 'email_verified_at');

SELECT INDEX_NAME AS 索引名, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS 列
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
  AND INDEX_NAME = 'uk_email'
GROUP BY INDEX_NAME;

SELECT
    SUM(CASE WHEN email_verified = 1 THEN 1 ELSE 0 END) AS 已验证,
    SUM(CASE WHEN email_verified = 0 THEN 1 ELSE 0 END) AS 未验证,
    SUM(CASE WHEN email IS NULL OR email = '' THEN 1 ELSE 0 END) AS 无邮箱,
    COUNT(*) AS 总用户数
FROM users;

SELECT COUNT(*) AS email_tokens表已创建_1为是
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens';

-- ============================================================
-- 迁移完成。预期结果：
--   1. 「无邮箱」用户数 > 0 属正常（D3：登录后引导绑定）
--   2. observer 应为「未验证」，登录时被引导绑定邮箱
--   3. email_tokens 表已创建 = 1
--   4. uk_email 索引行有输出（若第 5 步因重复数据跳过，此处无该行）
-- 下一步：M3 · 编写 api/send_verify_email.php 与 api/verify_email.php
-- ============================================================
