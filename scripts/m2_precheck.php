<?php
/**
 * M2 前置核验（PHP 版，只读，不修改任何数据）
 *
 * 为什么用 PHP 而不是 phpMyAdmin：
 *   phpMyAdmin 的「当前数据库」上下文可能停留在 information_schema，
 *   导致 `FROM users` 被解析到该系统库，报 #1109 Unknown table 'USERS'。
 *   本脚本经 config/db_config.php 直连业务库，不存在选库歧义。
 *
 * 用法（在站点根目录执行）：
 *   /www/server/php/82/bin/php scripts/m2_precheck.php
 *   或：php scripts/m2_precheck.php
 *
 * 输出：全部为只读查询结果，可安全反复执行。
 */

require_once __DIR__ . '/../config.php';

// config.php 内设了 error_reporting(0)，此处重新开启以便看到诊断信息
error_reporting(E_ALL);
ini_set('display_errors', '1');

echo str_repeat('=', 60), "\n";
echo "M2 前置核验（只读）\n";
echo str_repeat('=', 60), "\n\n";

echo "PHP 版本 : ", PHP_VERSION, "\n";
echo "配置库名 : ", defined('DB_NAME') ? DB_NAME : '(未定义)', "\n";
echo "配置主机 : ", defined('DB_HOST') ? DB_HOST : '(未定义)', "\n";
echo "执行时间 : ", date('Y-m-d H:i:s'), "\n\n";

try {
    $pdo = db();
    echo "数据库连接: ✅ 成功\n\n";
} catch (Throwable $e) {
    echo "数据库连接: ❌ 失败\n";
    echo "  原因：", $e->getMessage(), "\n";
    echo "  请检查 config/db_config.php 的库名与凭据。\n";
    exit(1);
}

// ---------- 0. 当前库确认 ----------
echo str_repeat('-', 60), "\n";
echo "[0] 当前连接的库\n";
echo str_repeat('-', 60), "\n";
$curDb = $pdo->query('SELECT DATABASE()')->fetchColumn();
echo "SELECT DATABASE() = ", var_export($curDb, true), "\n";
echo $curDb === DB_NAME
    ? "✅ 与配置一致\n\n"
    : "⚠️ 与配置的 DB_NAME(" . DB_NAME . ") 不一致，请注意\n\n";

// ---------- 1. 定位 users 表到底在哪个库 ----------
echo str_repeat('-', 60), "\n";
echo "[1] 全库扫描：哪些库存在 users 表（排查库名不符）\n";
echo str_repeat('-', 60), "\n";
try {
    $rows = $pdo->query(
        "SELECT TABLE_SCHEMA, TABLE_NAME, TABLE_ROWS, ENGINE
         FROM information_schema.TABLES
         WHERE TABLE_NAME = 'users'
         ORDER BY TABLE_SCHEMA"
    )->fetchAll(PDO::FETCH_ASSOC);
    if ($rows) {
        foreach ($rows as $r) {
            $mark = ($r['TABLE_SCHEMA'] === $curDb) ? '  ← 当前库' : '';
            printf("  %-24s %-10s 约%s行 engine=%s%s\n",
                $r['TABLE_SCHEMA'], $r['TABLE_NAME'],
                $r['TABLE_ROWS'] === null ? '?' : $r['TABLE_ROWS'],
                $r['ENGINE'] ?? '?', $mark);
        }
    } else {
        echo "  ⚠️ 所有库中都没有名为 users 的表！\n";
    }
} catch (Throwable $e) {
    echo '  !! 扫描失败：', $e->getMessage(), "\n";
}
echo "\n";

// ---------- 2. 确认当前库确实有 users ----------
echo str_repeat('-', 60), "\n";
echo "[2] 当前库的 users 表是否存在\n";
echo str_repeat('-', 60), "\n";
try {
    $t = $pdo->query("SHOW TABLES LIKE 'users'")->fetchAll(PDO::FETCH_COLUMN);
    echo $t ? "✅ 存在：users\n\n" : "❌ 当前库没有 users 表，后续查询都会失败\n\n";
} catch (Throwable $e) {
    echo '  !! ', $e->getMessage(), "\n\n";
}

// ---------- 3. 邮箱数据分布 ----------
echo str_repeat('-', 60), "\n";
echo "[3] 邮箱数据分布\n";
echo str_repeat('-', 60), "\n";
try {
    $r = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN email = '' THEN 1 ELSE 0 END) AS empty_str,
            SUM(CASE WHEN email IS NULL THEN 1 ELSE 0 END) AS null_cnt,
            SUM(CASE WHEN email IS NOT NULL AND email <> '' THEN 1 ELSE 0 END) AS has_email
         FROM users"
    )->fetch(PDO::FETCH_ASSOC);
    printf("  用户总数         : %s\n", $r['total']);
    printf("  email 为空字符串 : %s   ← 需转 NULL\n", $r['empty_str']);
    printf("  email 为 NULL    : %s\n", $r['null_cnt']);
    printf("  email 有值       : %s\n\n", $r['has_email']);
} catch (Throwable $e) {
    echo '  !! ', $e->getMessage(), "\n\n";
}

// ---------- 4. email 列定义 ----------
echo str_repeat('-', 60), "\n";
echo "[4] email 列定义（决定能否写入 NULL）\n";
echo str_repeat('-', 60), "\n";
try {
    $cols = $pdo->query(
        "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
           AND COLUMN_NAME IN ('email','nickname','phone','role','legacy_6digit',
                               'email_verified','email_verified_at')
         ORDER BY ORDINAL_POSITION"
    )->fetchAll(PDO::FETCH_ASSOC);
    if ($cols) {
        foreach ($cols as $c) {
            printf("  %-18s %-16s NULL=%-4s DEFAULT=%-8s KEY=%s\n",
                $c['COLUMN_NAME'], $c['COLUMN_TYPE'], $c['IS_NULLABLE'],
                $c['COLUMN_DEFAULT'] === null ? 'NULL' : $c['COLUMN_DEFAULT'],
                $c['COLUMN_KEY'] === '' ? '-' : $c['COLUMN_KEY']);
        }
    } else {
        echo "  (无输出)\n";
    }
    // 关键判断
    foreach ($cols as $c) {
        if ($c['COLUMN_NAME'] === 'email') {
            echo $c['IS_NULLABLE'] === 'YES'
                ? "\n  ✅ email 可空，第 4 步可直接写 NULL\n"
                : "\n  ⚠️ email 为 NOT NULL，迁移第 3 步会先放开可空性\n";
        }
    }
} catch (Throwable $e) {
    echo '  !! ', $e->getMessage(), "\n";
}
echo "\n";

// ---------- 5. 重复邮箱 ----------
echo str_repeat('-', 60), "\n";
echo "[5] 重复邮箱（必须为空才能加唯一索引）\n";
echo str_repeat('-', 60), "\n";
try {
    $dup = $pdo->query(
        "SELECT email, COUNT(*) AS c FROM users
         WHERE email IS NOT NULL AND email <> ''
         GROUP BY email HAVING c > 1"
    )->fetchAll(PDO::FETCH_ASSOC);
    if ($dup) {
        foreach ($dup as $d) {
            printf("  ⚠️ 重复：%s × %s\n", $d['email'], $d['c']);
        }
        echo "  → 迁移第 5 步会跳过加索引，需先清理重复数据\n\n";
    } else {
        echo "  ✅ 无重复，可安全添加 uk_email 唯一索引\n\n";
    }
} catch (Throwable $e) {
    echo '  !! ', $e->getMessage(), "\n\n";
}

// ---------- 6. uk_email 索引现状 ----------
echo str_repeat('-', 60), "\n";
echo "[6] users 全部索引\n";
echo str_repeat('-', 60), "\n";
try {
    $idx = $pdo->query(
        "SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
         GROUP BY INDEX_NAME, NON_UNIQUE"
    )->fetchAll(PDO::FETCH_ASSOC);
    $hasUkEmail = false;
    foreach ($idx as $i) {
        $kind = ((int)$i['NON_UNIQUE'] === 0) ? '唯一' : '普通';
        printf("  %-24s %s (%s)\n", $i['INDEX_NAME'], $kind, $i['cols']);
        if ($i['INDEX_NAME'] === 'uk_email') $hasUkEmail = true;
    }
    echo $hasUkEmail
        ? "\n  ✅ uk_email 已存在，迁移会跳过创建\n\n"
        : "\n  ℹ️ uk_email 尚未创建，迁移第 5 步会补上\n\n";
} catch (Throwable $e) {
    echo '  !! ', $e->getMessage(), "\n\n";
}

// ---------- 7. 角色分布 ----------
echo str_repeat('-', 60), "\n";
echo "[7] 角色分布（决定谁豁免验证）\n";
echo str_repeat('-', 60), "\n";
try {
    $roles = $pdo->query(
        "SELECT IFNULL(role,'(NULL)') AS role, COUNT(*) AS c
         FROM users GROUP BY role ORDER BY c DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($roles as $r) {
        $exempt = in_array($r['role'], ['super_admin', 'admin'], true)
            ? '  ← 豁免验证' : '  ← 需验证';
        printf("  %-16s %s%s\n", $r['role'], $r['c'], $exempt);
    }
    echo "\n";
} catch (Throwable $e) {
    echo '  !! ', $e->getMessage(), "\n\n";
}

// ---------- 8. email_tokens 表现状 ----------
echo str_repeat('-', 60), "\n";
echo "[8] email_tokens 表\n";
echo str_repeat('-', 60), "\n";
try {
    $t = $pdo->query("SHOW TABLES LIKE 'email_tokens'")->fetchAll(PDO::FETCH_COLUMN);
    echo $t ? "  已存在（迁移会跳过创建）\n\n" : "  不存在 —— 迁移第 7 步会创建\n\n";
} catch (Throwable $e) {
    echo '  !! ', $e->getMessage(), "\n\n";
}

echo str_repeat('=', 60), "\n";
echo "核验完成（未做任何修改）\n";
echo "下一步：确认 [5] 重复邮箱为「无重复」后，执行 sql/add_email_auth.sql\n";
echo str_repeat('=', 60), "\n";
