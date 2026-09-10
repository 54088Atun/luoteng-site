-- ============================================================
-- M2 · 邮箱验证体系数据库迁移
-- 目标：users 增加验证状态字段 + 新建 email_tokens 令牌表
--
-- 执行前提：
--   1. 已先执行 sql/m2_precheck.sql 并确认「重复邮箱」结果为空
--   2. 已备份数据库（宝塔 → 数据库 → 备份）
--
-- 执行方式：
--   宝塔 → 数据库 → phpMyAdmin → 选中站点库 → SQL 标签 → 粘贴执行
--
-- 安全性：
--   全部语句幂等，可重复执行不会报错；已存在的列/索引/表会跳过。
-- ============================================================

-- ============================================================
-- 第 0 步：确认当前库
-- ============================================================
SELECT DATABASE() AS 当前数据库, NOW() AS 执行时间;


-- ============================================================
-- 第 1 步：users 增加 email_verified 字段
--   1 = 已验证 / 0 = 未验证；管理员后续单独置 1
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
-- 第 3 步：空字符串邮箱转 NULL（必须在加唯一索引之前！）
--   原因：MySQL 唯一索引下 '' 只能存在一行，多个手机注册用户的
--         空邮箱会互相冲突，导致注册写入失败。
-- ============================================================
UPDATE users SET email = NULL WHERE email = '';
SELECT ROW_COUNT() AS 已转为NULL的行数;


-- ============================================================
-- 第 4 步：补 uk_email 唯一索引（带重复数据防护）
--   仅当：索引不存在 且 无重复邮箱 时才执行
-- ============================================================
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
               AND INDEX_NAME = 'uk_email');
SET @dup := (SELECT COUNT(*) FROM (
                SELECT email FROM users
                WHERE email IS NOT NULL AND email <> ''
                GROUP BY email HAVING COUNT(*) > 1
             ) AS d);
SET @s := IF(@idx = 0 AND @dup = 0,
    'ALTER TABLE users ADD UNIQUE INDEX uk_email (email)',
    IF(@idx > 0,
       'SELECT ''uk_email 已存在，跳过'' AS info',
       'SELECT ''存在重复邮箱，已跳过加索引！请先清理重复数据'' AS warning'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;


-- ============================================================
-- 第 5 步：管理员豁免验证（D1：仅 super_admin / admin 豁免）
--   注意：observer 不在豁免列表，必须验证（D2）
-- ============================================================
UPDATE users
SET email_verified = 1, email_verified_at = NOW()
WHERE role IN ('super_admin', 'admin')
  AND email_verified = 0;
SELECT ROW_COUNT() AS 已豁免的管理员数;


-- ============================================================
-- 第 6 步：新建 email_tokens 令牌表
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
-- 第 7 步：迁移结果核验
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
-- 迁移完成。下一步：
--   1. 若「无邮箱」用户数 > 0，属预期（D3：登录后引导绑定）
--   2. 观察者（observer）应为「未验证」，登录时会被引导绑定邮箱
--   3. 继续 M3：编写 api/send_verify_email.php 与 api/verify_email.php
-- ============================================================
