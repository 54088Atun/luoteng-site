-- ============================================================
-- M2 前置核验（只读，不做任何修改）
-- 目的：确认 users 表现状，决定迁移脚本能否安全执行
--
-- ⚠️ 若报 #1109 Unknown table 'USERS' in information_schema
--    说明 phpMyAdmin 的当前库不是业务库（可能停留在 information_schema）。
--    两种解决办法（推荐第一种）：
--
--    ① 改用 PHP 脚本直连业务库（无选库歧义，推荐）：
--         cd /www/wwwroot/luoteng.top.test
--         php scripts/m2_precheck.php
--
--    ② 继续用 phpMyAdmin：取消下面这行的注释并改成实际库名后整体执行
--  USE luoteng_test;
-- ============================================================

-- ---------- 0. 执行环境自检（务必先看这一行结果） ----------
SELECT
    DATABASE() AS 当前数据库,
    CASE
        WHEN DATABASE() IS NULL
            THEN '❌ 未选择数据库：请在左侧栏点击站点库后重新执行'
        WHEN DATABASE() = 'information_schema'
            THEN '❌ 当前连的是 information_schema：请切换到站点库后重新执行'
        WHEN DATABASE() IN ('mysql', 'performance_schema', 'sys')
            THEN CONCAT('❌ 当前连的是系统库 ', DATABASE(), '：请切换到站点库')
        ELSE CONCAT('✅ 环境正确：', DATABASE())
    END AS 环境自检;

-- ---------- 1. 邮箱数据分布 ----------
SELECT '=== 1. 邮箱数据分布 ===' AS section;
SELECT
    COUNT(*)                                                          AS 用户总数,
    SUM(CASE WHEN email = '' THEN 1 ELSE 0 END)                       AS 空字符串邮箱,
    SUM(CASE WHEN email IS NULL THEN 1 ELSE 0 END)                    AS NULL邮箱,
    SUM(CASE WHEN email IS NOT NULL AND email <> '' THEN 1 ELSE 0 END) AS 有效邮箱
FROM users;

-- ---------- 2. uk_email 唯一索引是否已存在 ----------
SELECT '=== 2. uk_email 索引状态 ===' AS section;
SELECT
    INDEX_NAME,
    COLUMN_NAME,
    NON_UNIQUE,
    IF(NON_UNIQUE = 0, '唯一索引', '普通索引') AS 类型
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'users'
  AND INDEX_NAME = 'uk_email';

-- ---------- 3. users 表全部索引 ----------
SELECT '=== 3. users 全部索引 ===' AS section;
SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS 列
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
GROUP BY INDEX_NAME;

-- ---------- 4. 重复邮箱检查（有重复则不能加唯一索引） ----------
SELECT '=== 4. 重复邮箱（必须为空结果） ===' AS section;
SELECT email AS 重复邮箱, COUNT(*) AS 出现次数
FROM users
WHERE email IS NOT NULL AND email <> ''
GROUP BY email
HAVING COUNT(*) > 1;

-- ---------- 5. 角色分布（决定谁豁免验证） ----------
SELECT '=== 5. 角色分布 ===' AS section;
SELECT
    IFNULL(role, '(NULL)') AS 角色,
    COUNT(*)               AS 人数,
    IF(role IN ('super_admin', 'admin'), '豁免验证', '需验证') AS 验证要求
FROM users
GROUP BY role
ORDER BY 人数 DESC;

-- ---------- 6. 邮箱/昵称/角色相关列现状 ----------
SELECT '=== 6. users 相关列现状 ===' AS section;
SELECT COLUMN_NAME AS 列名, COLUMN_TYPE AS 类型, IS_NULLABLE AS 可空,
       IFNULL(COLUMN_DEFAULT, 'NULL') AS 默认值
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'users'
  AND (COLUMN_NAME REGEXP 'email|nickname|phone|role|legacy')
ORDER BY ORDINAL_POSITION;

-- ---------- 7. email_tokens 表是否已存在 ----------
SELECT '=== 7. email_tokens 表状态 ===' AS section;
SELECT COUNT(*) AS 是否已存在_1为存在
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens';
