<?php
/**
 * M2 数据库迁移执行器（PHP 直连业务库，不依赖 phpMyAdmin / mysql 客户端）
 *
 * 为什么需要这个脚本：
 *   sql/add_email_auth.sql 走 phpMyAdmin 导入时，若左侧未先选中站点库，
 *   DATABASE() 会返回 information_schema，脚本里的 `FROM users` 被解析到
 *   系统库，直接报 #1109 Unknown table 'USERS'。m2_precheck.sql 同理会一起失败。
 *   本脚本经 config/db_config.php 直连业务库执行，没有选库歧义。
 *
 * 用法（在站点根目录执行）：
 *   php scripts/m2_migrate.php              # 预览：只显示将要执行的动作，不改任何数据
 *   php scripts/m2_migrate.php --check      # 只做迁移后核验
 *   php scripts/m2_migrate.php --yes        # 正式执行迁移
 *   php scripts/m2_migrate.php --yes --backup   # 先 mysqldump 备份，再执行
 *
 * 全部步骤幂等：重复执行不会因「列/索引/表已存在」而中断。
 */

require_once __DIR__ . '/../config.php';

// config.php 内设了 error_reporting(0)，此处重新开启以便看到诊断信息
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

// ---------- 参数解析 ----------
$doExecute = false;   // 是否真正执行
$doCheck   = false;   // 只做核验
$doBackup  = false;   // 执行前备份
$doUsers   = false;   // 逐账号列出验证状态
$doBackupTest = false; // 仅测试「纯 PHP 导出」回退路径（不迁移）
foreach (array_slice($argv, 1) as $arg) {
    switch ($arg) {
        case '--yes':
        case '-y':
            $doExecute = true;
            break;
        case '--check':
            $doCheck = true;
            break;
        case '--users':
            $doUsers = true;
            break;
        case '--backup':
            $doBackup = true;
            break;
        case '--backup-test':
            $doBackupTest = true;
            break;
        case '--help':
        case '-h':
            echo "用法: php scripts/m2_migrate.php [--yes] [--check] [--users] [--backup] [--backup-test]\n";
            echo "  （无参数）      = 预览模式，只显示将执行的动作\n";
            echo "  --yes           = 正式执行迁移\n";
            echo "  --check         = 只做迁移后核验\n";
            echo "  --users         = 逐账号列出邮箱验证状态（排查谁还没验证）\n";
            echo "  --backup        = 执行前自动备份（优先 mysqldump；失败回退纯 PHP 导出）\n";
            echo "  --backup-test   = 只测试「纯 PHP 导出」回退路径：导出 + 逐表核对行数，不迁移\n";
            echo "                    用于验证兜底备份真的可用（默认 mysqldump 可用时它不会被执行）\n";
            exit(0);
        default:
            echo "未知参数: {$arg}（用 --help 查看用法）\n";
            exit(1);
    }
}

/** 按码点截断（CLI 可能没装 mbstring，不依赖它） */
function u_cut(string $s, int $n): string {
    if ($n <= 0) return '';
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $n, 'UTF-8');
    }
    if (preg_match('/^.{0,' . $n . '}/us', $s, $m)) {
        return $m[0];
    }
    return $s;
}

/** 显示宽度估算：CJK / 全角字符按 2 计，用于对齐表格 */
function u_width(string $s): int {
    $cps = preg_match_all('/./us', $s, $m) ? $m[0] : [];
    $w = 0;
    foreach ($cps as $ch) {
        $wide = preg_match(
            '/[\x{1100}-\x{115F}\x{2E80}-\x{A4CF}\x{AC00}-\x{D7A3}'
            . '\x{F900}-\x{FAFF}\x{FE30}-\x{FE6F}\x{FF00}-\x{FF60}\x{FFE0}-\x{FFE6}]/u',
            $ch
        );
        $w += $wide ? 2 : 1;
    }
    return $w;
}

/** 按显示宽度右侧补空格 */
function u_pad(string $s, int $width): string {
    $pad = $width - u_width($s);
    return $pad > 0 ? $s . str_repeat(' ', $pad) : $s;
}

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 72)); }

// 输出带状态图标的一步结果
function step(string $tag, string $msg): void {
    line(sprintf('  %s %s', $tag, $msg));
}

line(str_repeat('=', 72));
line('M2 · 邮箱验证体系数据库迁移');
line(str_repeat('=', 72));
line('PHP 版本   : ' . PHP_VERSION);
line('配置主机   : ' . (defined('DB_HOST') ? DB_HOST : '(未定义)'));
line('配置库名   : ' . (defined('DB_NAME') ? DB_NAME : '(未定义)'));
line('执行模式   : ' . ($doUsers ? '账号清单' : ($doCheck ? '仅核验' : ($doExecute ? '正式执行' : '预览（不改动任何数据）'))));
line('执行时间   : ' . date('Y-m-d H:i:s'));
line();

// ---------- 连接数据库 ----------
try {
    $pdo = db();
} catch (Throwable $e) {
    line('❌ 数据库连接失败：' . $e->getMessage());
    line('   请检查 config/db_config.php 的库名与凭据。');
    exit(1);
}
line('数据库连接 : ✅ 成功');
try {
    $actualDb = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    line('当前实际库 : ' . $actualDb);
    if (defined('DB_NAME') && $actualDb !== DB_NAME) {
        line('⚠️ 实际库名与配置不一致，请先确认后再继续。');
    }
} catch (Throwable $e) {
    line('⚠️ 无法读取当前库名：' . $e->getMessage());
}
line();

// ---------- 元信息读取辅助 ----------
$hasColumn = function (string $table, string $column) use ($pdo): bool {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
};
$hasIndex = function (string $table, string $index) use ($pdo): bool {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
    );
    $stmt->execute([$table, $index]);
    return (int)$stmt->fetchColumn() > 0;
};
$columnMeta = function (string $table, string $column) use ($pdo): ?array {
    $stmt = $pdo->prepare(
        'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    $row = $stmt->fetch();
    return $row ?: null;
};

// ---------- --backup-test：只验证「纯 PHP 导出」回退路径 ----------
// 为什么需要：常规路径走 mysqldump，纯 PHP 导出只有在 mysqldump 缺失/exec 被禁用/
// mysqldump 失败时才会触发。也就是说它是「兜底但平时不被执行」的代码——
// 不主动验证就等于没验证过。本开关让它可被随时实测（不改任何库数据）。
if ($doBackupTest) {
    line();
    line(str_repeat('=', 72));
    line('纯 PHP 导出回退路径测试（不迁移、不改数据）');
    line(str_repeat('=', 72));

    $backupDir = getenv('M2_BACKUP_DIR') ?: (getenv('BACKUP_DIR') ?: '/www/backup/db');
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    if (!is_dir($backupDir) || !is_writable($backupDir)) {
        line('❌ 备份目录不可写：' . $backupDir);
        line('   可用 M2_BACKUP_DIR=/your/path 指定其他目录后重试。');
        exit(1);
    }

    $file = rtrim($backupDir, '/') . '/backuptest_' . DB_NAME . '_' . date('Ymd_His') . '.sql';

    line('目标文件 : ' . $file);
    line('说明     : 先测流式模式，失败自动退回缓冲模式');
    line();

    // ① 流式模式；失败则 ② 缓冲模式重试
    $counts = [];
    line('① 流式模式（unbuffered）…');
    $r = php_native_backup($pdo, $file, true, $counts);

    if ($r['ok']) {
        line('   ✅ ' . $r['msg']);
    } else {
        line('   ❌ ' . $r['msg']);
        $counts = [];
        line('② 缓冲模式（buffered）重试…');
        $r = php_native_backup($pdo, $file, false, $counts);

        if ($r['ok']) {
            line('   ✅ ' . $r['msg']);
        } else {
            line('   ❌ ' . $r['msg']);
            line();
            line('❌ 两条路径均失败，纯 PHP 导出不可用。');
            line('   迁移前请务必手动备份（宝塔 → 数据库 → 备份），');
            line('   或确认 mysqldump 可用后再执行 --backup。');
            exit(1);
        }
    }

    line();
    line('文件检查：');
    $exists = is_file($file);
    $size   = $exists ? filesize($file) : 0;
    line('   存在     : ' . ($exists ? '是' : '否'));
    line('   大小     : ' . number_format($size / 1024, 1) . ' KB');

    // 残留 .part 应为 0（成功路径会 rename 掉）
    $leftPart = glob($file . '.part') ?: [];
    line('   残留.part: ' . (count($leftPart) === 0 ? '无 ✅' : '⚠️ 有 ' . count($leftPart) . ' 个'));

    // 完成标记（写入在文件末尾，可用于判断是否被中途打断）
    $marker = false;
    if ($exists) {
        $tail = (string)@file_get_contents($file, false, null, max(0, $size - 400));
        $marker = (strpos($tail, '-- 导出结束：') !== false);
    }
    line('   完成标记 : ' . ($marker ? '有 ✅' : '⚠️ 无（可能被截断）'));

    line();
    line('逐表行数核对（导出 vs 库中 COUNT(*)）：');
    hr();

    $mismatch = [];
    $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $baseCount = 0;
    $totalDb = 0;
    foreach ($tables as $t) {
        $name = (string)$t[0];
        if (strtoupper((string)($t[1] ?? '')) === 'VIEW') {
            continue;
        }
        $baseCount++;
        $dbRows = (int)$pdo->query('SELECT COUNT(*) FROM ' . '`' . str_replace('`', '``', $name) . '`')->fetchColumn();
        $exRows = $counts[$name] ?? null;
        $totalDb += $dbRows;

        if ($exRows === null) {
            $mismatch[] = "{$name}: 导出中缺失（库中 {$dbRows} 行）";
            printf("  ❌ %-34s 库=%d  导出=缺失\n", $name, $dbRows);
        } elseif ($exRows !== $dbRows) {
            $mismatch[] = "{$name}: 导出 {$exRows} ≠ 库 {$dbRows}";
            printf("  ❌ %-34s 库=%d  导出=%d\n", $name, $dbRows, $exRows);
        }
    }

    printf("  %d 张基础表，库中合计 %d 行；逐表比对 %s\n",
        $baseCount, $totalDb,
        $mismatch ? '发现 ' . count($mismatch) . ' 处不符' : '全部一致 ✅');

    line();
    line(str_repeat('-', 72));
    $allOk = $exists && $size > 0 && $marker && count($leftPart) === 0 && !$mismatch;
    if ($allOk) {
        line('✅ 纯 PHP 导出回退路径验证通过（可安全兜底）');
        line('   已删除测试文件：' . basename($file));
        @unlink($file);
        exit(0);
    }

    line('❌ 验证未通过：');
    foreach ($mismatch as $m) {
        line('   - ' . $m);
    }
    if (!$marker) line('   - 文件缺少完成标记，可能被中途截断');
    if (count($leftPart) > 0) line('   - 残留 .part 文件，rename 未完成');
    line();
    line('测试文件已保留以便排查：' . $file);
    exit(1);
}

// ---------- 前置检查：users 表必须存在 ----------
if (!$hasColumn('users', 'id')) {
    line('❌ 当前库中找不到 users 表，请确认库选对了。');
    exit(1);
}

// ---------- --users：逐账号列出验证状态 ----------
if ($doUsers) {
    $hasCol = $hasColumn('users', 'email_verified');
    if (!$hasCol) {
        line('❌ users.email_verified 字段不存在，请先执行迁移。');
        exit(1);
    }

    line();
    line(str_repeat('=', 72));
    line('账号邮箱验证状态');
    line(str_repeat('=', 72));

    $rows = $pdo->query(
        "SELECT id, username, nickname, role, email, email_verified, email_verified_at
         FROM users ORDER BY id"
    )->fetchAll();

    line(u_pad('ID', 5) . u_pad('用户名', 18) . u_pad('角色', 14)
        . u_pad('邮箱', 30) . '验证状态');
    hr();

    $nExempt = 0; $nVerified = 0; $nPending = 0; $nNoMail = 0;
    foreach ($rows as $u) {
        $role     = (string)$u['role'];
        $mail     = trim((string)($u['email'] ?? ''));
        $isExempt = in_array($role, ['super_admin', 'admin'], true);
        $ok       = ((int)$u['email_verified'] === 1);

        if ($isExempt) {
            $nExempt++;
            $status = '豁免（管理员）';
        } elseif ($ok) {
            $nVerified++;
            $status = '✅ 已验证';
            if (!empty($u['email_verified_at'])) {
                $status .= ' ' . substr((string)$u['email_verified_at'], 0, 16);
            }
        } elseif ($mail === '') {
            $nNoMail++;
            $status = '⚠️ 未绑定邮箱';
        } else {
            $nPending++;
            $status = '⬜ 未验证（登录会引导）';
        }

        line(u_pad((string)$u['id'], 5)
            . u_pad(u_cut((string)$u['username'], 16), 18)
            . u_pad(u_cut($role, 12), 14)
            . u_pad($mail === '' ? '(未绑定)' : u_cut($mail, 28), 30)
            . $status);
    }

    hr();
    line(sprintf(
        '合计：豁免 %d · 已验证 %d · 未验证 %d · 未绑定邮箱 %d · 总计 %d',
        $nExempt, $nVerified, $nPending, $nNoMail, count($rows)
    ));
    line();
    line('说明：豁免与「未绑定邮箱」都不计入「未验证」。');
    line('      「未验证」用户浏览不受影响，仅在投稿/评论/点赞/后台时被引导。');
    line();
    exit(0);
}

// ---------- 迁移后核验 ----------
$runVerify = function () use ($pdo, $hasColumn, $hasIndex): void {
    line();
    line(str_repeat('=', 72));
    line('迁移结果核验');
    line(str_repeat('=', 72));

    // 1. 新增字段
    foreach (['email_verified', 'email_verified_at'] as $col) {
        $stmt = $pdo->prepare(
            "SELECT COLUMN_TYPE, IS_NULLABLE, IFNULL(COLUMN_DEFAULT, 'NULL') AS def
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?"
        );
        $stmt->execute([$col]);
        $r = $stmt->fetch();
        if ($r) {
            step('✅', sprintf(
                '字段 %-18s %s, 可空=%s, 默认=%s',
                $col, $r['COLUMN_TYPE'], $r['IS_NULLABLE'], $r['def']
            ));
        } else {
            step('❌', "字段 {$col} 不存在");
        }
    }

    // 2. email 列可空性与默认值
    $stmt = $pdo->query(
        "SELECT COLUMN_TYPE, IS_NULLABLE, IFNULL(COLUMN_DEFAULT, 'NULL') AS def
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email'"
    );
    $e = $stmt->fetch();
    if ($e) {
        $ok = ($e['IS_NULLABLE'] === 'YES' && $e['def'] === 'NULL');
        step($ok ? '✅' : '⚠️', sprintf(
            'email 列           %s, 可空=%s, 默认=%s%s',
            $e['COLUMN_TYPE'], $e['IS_NULLABLE'], $e['def'],
            $ok ? '' : '   ← 期望「可空 + 默认 NULL」'
        ));
    }

    // 3. uk_email 唯一索引
    if ($hasIndex('users', 'uk_email')) {
        $stmt = $pdo->query(
            "SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols, MAX(NON_UNIQUE) AS nq
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uk_email'"
        );
        $u = $stmt->fetch();
        step((int)$u['nq'] === 0 ? '✅' : '⚠️', sprintf(
            'uk_email 唯一索引  (%s)%s',
            $u['cols'], (int)$u['nq'] === 0 ? '' : '   ← 非唯一，请检查'
        ));
    } else {
        step('❌', 'uk_email 唯一索引 不存在（可能因重复邮箱被跳过，请重跑）');
    }

    // 4. 用户验证状态分布
    if ($hasColumn('users', 'email_verified')) {
        $stmt = $pdo->query(
            "SELECT
                SUM(CASE WHEN email_verified = 1 THEN 1 ELSE 0 END) AS v,
                SUM(CASE WHEN email_verified = 0 THEN 1 ELSE 0 END) AS nv,
                SUM(CASE WHEN email IS NULL OR email = '' THEN 1 ELSE 0 END) AS no_mail,
                COUNT(*) AS total
             FROM users"
        );
        $s = $stmt->fetch();
        step('✅', sprintf(
            '用户统计           已验证=%d, 未验证=%d, 无邮箱=%d, 总数=%d',
            (int)$s['v'], (int)$s['nv'], (int)$s['no_mail'], (int)$s['total']
        ));
        line('     （无邮箱 > 0 属正常：登录后会引导绑定邮箱）');
    }

    // 5. email_tokens 表
    $stmt = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens'"
    );
    $hasTokens = (int)$stmt->fetchColumn() > 0;
    step($hasTokens ? '✅' : '❌', 'email_tokens 表    ' . ($hasTokens ? '已创建' : '不存在'));
    if ($hasTokens) {
        $stmt = $pdo->query('SELECT COUNT(*) FROM email_tokens');
        $idx = $pdo->query(
            "SELECT GROUP_CONCAT(DISTINCT INDEX_NAME ORDER BY INDEX_NAME)
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens'"
        )->fetchColumn();
        step('  ', '索引               ' . ($idx ?: '(无)'));
        step('  ', '现有令牌记录数     ' . (int)$stmt->fetchColumn());
    }

    // 6. 冗余索引提示
    if ($hasIndex('users', 'uk_email') && $hasIndex('users', 'idx_email')) {
        line();
        line('  💡 提示：users 上已同时存在 uk_email 与 idx_email，后者已被覆盖（冗余）。');
        line('     如需清理可执行：ALTER TABLE users DROP INDEX idx_email;');
    }
};

// ---------- --check：只核验 ----------
if ($doCheck) {
    $runVerify();
    line();
    exit(0);
}

// ---------- 规划动作 ----------
line('迁移步骤：');
hr();

$plan = [];   // 收集将要执行的 SQL（预览模式也用它打印）

// 步骤 1：email_verified
if ($hasColumn('users', 'email_verified')) {
    step('⏭', '[1/8] email_verified 字段已存在，跳过');
} else {
    $sql = "ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 "
         . "COMMENT '邮箱是否已验证' AFTER email";
    step('➕', '[1/8] 新增字段 users.email_verified TINYINT(1) NOT NULL DEFAULT 0');
    $plan[] = ['新增 email_verified 字段', $sql];
}

// 步骤 2：email_verified_at
if ($hasColumn('users', 'email_verified_at')) {
    step('⏭', '[2/8] email_verified_at 字段已存在，跳过');
} else {
    $sql = "ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL "
         . "COMMENT '邮箱验证通过时间' AFTER email_verified";
    step('➕', '[2/8] 新增字段 users.email_verified_at DATETIME NULL');
    $plan[] = ['新增 email_verified_at 字段', $sql];
}

// 步骤 3：规范化 email 列（可空 + 默认 NULL）
$emailMeta = $columnMeta('users', 'email');
if ($emailMeta === null) {
    step('❌', '[3/8] users.email 列不存在，请确认库是否选对');
    exit(1);
}
$needNullable = ($emailMeta['IS_NULLABLE'] !== 'YES');
$needNullDefault = ($emailMeta['COLUMN_DEFAULT'] !== null);
if (!$needNullable && !$needNullDefault) {
    step('⏭', '[3/8] email 列已「可空 + 默认 NULL」，跳过');
} else {
    $cs = '';
    if (!empty($emailMeta['CHARACTER_SET_NAME'])) {
        $cs = " CHARACTER SET {$emailMeta['CHARACTER_SET_NAME']}"
            . " COLLATE {$emailMeta['COLLATION_NAME']}";
    }
    $sql = "ALTER TABLE users MODIFY COLUMN email {$emailMeta['COLUMN_TYPE']}{$cs} "
         . "NULL DEFAULT NULL COMMENT '邮箱（未绑定时为 NULL）'";
    $why = [];
    if ($needNullable) $why[] = '放开可空';
    if ($needNullDefault) $why[] = '默认值由空串改为 NULL';
    step('🔧', '[3/8] 规范化 email 列（' . implode(' + ', $why) . '）');
    $plan[] = ['规范化 email 列', $sql];
}

// 步骤 4：空字符串邮箱转 NULL
$emptyCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email = ''")->fetchColumn();
if ($emptyCount === 0) {
    step('⏭', '[4/8] 无空字符串邮箱，跳过');
} else {
    step('🔧', "[4/8] 将 {$emptyCount} 行空字符串邮箱转为 NULL（必须早于加唯一索引）");
    $plan[] = ['空邮箱转 NULL', "UPDATE users SET email = NULL WHERE email = ''"];
}

// 步骤 5：补 uk_email 唯一索引
if ($hasIndex('users', 'uk_email')) {
    step('⏭', '[5/8] uk_email 唯一索引已存在，跳过');
} else {
    $dupCount = (int)$pdo->query(
        "SELECT COUNT(*) FROM (
            SELECT email FROM users
            WHERE email IS NOT NULL AND email <> ''
            GROUP BY email HAVING COUNT(*) > 1
         ) AS d"
    )->fetchColumn();
    if ($dupCount > 0) {
        step('⚠️', "[5/8] 检出 {$dupCount} 组重复邮箱，已跳过加索引");
        line('        请先执行：php scripts/m2_fix_dup_email.php --fix-keep=<ID> --yes');
    } else {
        step('➕', '[5/8] 补充 uk_email 唯一索引');
        $plan[] = ['加唯一索引', 'ALTER TABLE users ADD UNIQUE INDEX uk_email (email)'];
    }
}

// 步骤 6：管理员豁免验证
$exemptCount = $hasColumn('users', 'email_verified')
    ? (int)$pdo->query(
        "SELECT COUNT(*) FROM users
         WHERE role IN ('super_admin','admin') AND email_verified = 0"
      )->fetchColumn()
    : -1;
if ($exemptCount === 0) {
    step('⏭', '[6/8] 管理员均已豁免，跳过');
} else {
    step('🔧', '[6/8] 豁免管理员邮箱验证（super_admin / admin）'
        . ($exemptCount > 0 ? "，待处理 {$exemptCount} 人" : ''));
    $plan[] = ['豁免管理员', "UPDATE users SET email_verified = 1, email_verified_at = NOW()
    WHERE role IN ('super_admin','admin') AND email_verified = 0"];
}

// 步骤 7：建 email_tokens 表
$tokensExists = (int)$pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens'"
)->fetchColumn() > 0;
if ($tokensExists) {
    step('⏭', '[7/8] email_tokens 表已存在，跳过');
} else {
    step('➕', '[7/8] 创建 email_tokens 令牌表（含 uk_selector / idx_user_purpose / idx_expires）');
    $plan[] = ['建 email_tokens 表', 'CREATE TABLE IF NOT EXISTS email_tokens (...)'];
}

// 步骤 8：核验
step('🔍', '[8/8] 迁移后核验（见下方报告）');

line();
hr();

// ---------- 预览模式：到此为止 ----------
if (!$doExecute) {
    if (empty($plan)) {
        line('✅ 所有步骤均已完成，无需执行任何变更。');
        line('   如需查看核验报告：php scripts/m2_migrate.php --check');
    } else {
        line('预览完成：共 ' . count($plan) . ' 项变更待执行。');
        line();
        line('将要执行的 SQL：');
        foreach ($plan as $i => $item) {
            line(sprintf('  [%d] %s', $i + 1, $item[0]));
            foreach (explode("\n", $item[1]) as $l) {
                line('      ' . $l);
            }
        }
        line();
        line('确认无误后执行：');
        line('  php scripts/m2_migrate.php --yes            # 直接执行');
        line('  php scripts/m2_migrate.php --yes --backup   # 先备份再执行（推荐）');
    }
    line();
    exit(0);
}

// ---------- 正式执行 ----------
line('开始执行迁移…');
line();

/**
 * 函数是否可用。
 *
 * 注：被 disable_functions 禁用的函数会从函数表中移除，
 *     此时 function_exists() 本身即返回 false，无需再解析 ini 的 disable_functions。
 */
function fn_available(string $fn): bool {
    return function_exists($fn);
}

/**
 * 纯 PHP 数据库备份（不依赖 mysqldump / exec / shell_exec）。
 *
 * 定位：**兜底方案**，不是常规路径。
 *   本机实测：/www/server/php/82/etc/php-cli.ini 的 disable_functions 为空，
 *   function_exists('exec') === true，且 /www/server/mysql/bin/mysqldump 可执行，
 *   因此常规情况走上方 mysqldump 分支。
 *   本函数覆盖三种异常情况：mysqldump 缺失 / exec 被禁用 / mysqldump 执行失败。
 *   注意：宝塔 FPM ini（/www/server/php/82/etc/php.ini）里的 disable_functions
 *   只作用于 Web 请求；本脚本有 CLI-only 守卫，不受其影响。
 *
 * 覆盖范围（与 mysqldump 的差异，务必知悉）：
 *   含：BASE TABLE 的建表语句 + 全量数据、VIEW 的建视图语句
 *   不含：存储过程 / 函数 / 事件（需 mysqldump --routines --events）
 *   本站实测：无视图、无 routines、无 events、无 triggers，故两者等价
 *
 * 一致性：REPEATABLE READ + WITH CONSISTENT SNAPSHOT，
 *         读取期间的线上写入不会进入本次快照（等价 mysqldump --single-transaction）。
 *
 * 内存：默认切换为 unbuffered query 逐行流式读取，
 *       避免 PDO_MySQL 默认缓冲把整表拉进 PHP 内存（分批 flush 只解决输出侧）。
 *       若流式模式在你的环境不可用（PDO 驱动差异等），调用方会自动退回
 *       缓冲模式重试一次——宁可多占内存，也不能拿不到备份。
 *
 * 原子性：先写 <file>.part，全部成功后才 rename。
 *         中途发生 fatal（OOM / 超时，catch 抓不到）只会留下 .part，
 *         不会被误当成可用备份。
 *
 * 完整性：任一对象读取失败即整体判失败并删除半成品，
 *         不产出「显示成功、实则缺表」的备份。
 *
 * @param bool       $useUnbuffered 是否启用流式读取（false = 缓冲模式，占用内存但兼容性最好）
 * @param array|null $tableRows     出参：每张表的导出行数，供调用方与库中 COUNT(*) 核对
 * @return array{ok:bool, msg:string, bytes:int}
 */
function php_native_backup(PDO $pdo, string $file, bool $useUnbuffered = true, ?array &$tableRows = null): array {
    $part = $file . '.part';
    $fh = @fopen($part, 'wb');
    if (!$fh) {
        return ['ok' => false, 'msg' => '无法写入备份文件：' . $part, 'bytes' => 0];
    }

    $written = 0;
    $skipped = [];   // 读取建表/建视图语句失败而被跳过的对象
    $bufferedOriginal = null;   // null = 该属性不可控，未改动

    $w = function (string $s) use ($fh, &$written): void {
        $written += strlen($s);
        fwrite($fh, $s);
    };
    // 失败出口统一在此：删半成品 + 还原连接属性。
    // 还原属性是必须的——否则调用方的「缓冲模式重试」会因为属性残留为
    // unbuffered 而继续以流式模式跑，重试形同虚设。
    $fail = function (string $msg) use ($fh, $part, &$written, $pdo, &$bufferedOriginal): array {
        @fclose($fh);
        @unlink($part);
        if ($bufferedOriginal !== null && defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            try {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $bufferedOriginal);
            } catch (Throwable $e) {
                // 还原失败无法补救，交由调用方判断
            }
            $bufferedOriginal = null;
        }
        return ['ok' => false, 'msg' => $msg, 'bytes' => $written];
    };

    // ---- 建立一致性快照 + 按需切换读取模式 ----
    try {
        $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();

        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            $bufferedOriginal = (bool)$pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
            // 目标：流式时不缓冲；缓冲模式时显式设回 true
            // （重试场景下属性可能被上一次尝试改成了 false，必须主动纠正）
            $target = !$useUnbuffered;
            if ($bufferedOriginal !== $target) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $target);
            }
        }
    } catch (Throwable $e) {
        return $fail('初始化备份会话失败：' . $e->getMessage());
    }

    $w("-- 纯 PHP 导出（未使用 mysqldump）\n");
    $w("-- 数据库: {$dbName}\n");
    $w('-- 时间: ' . date('Y-m-d H:i:s') . "\n");
    $w("-- 一致性: REPEATABLE READ + WITH CONSISTENT SNAPSHOT\n");
    $w('-- 读取模式: ' . ($useUnbuffered ? 'unbuffered（流式）' : 'buffered（缓冲）') . "\n");
    $w("-- 覆盖: 表结构 + 数据 + 视图；不含 routines / events\n");
    $w("-- 回放: 需先创建并 USE 目标库（本文件不含 CREATE DATABASE / USE）\n\n");
    $w("SET NAMES utf8mb4;\n");
    $w("SET FOREIGN_KEY_CHECKS=0;\n\n");

    try {
        $objects = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    } catch (Throwable $e) {
        return $fail('枚举表失败：' . $e->getMessage());
    }

    $q = static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`';

    // 视图依赖表，故先导表、后导视图
    $baseTables = [];
    $views = [];
    foreach ($objects as $o) {
        $name = (string)$o[0];
        if (strtoupper((string)($o[1] ?? '')) === 'VIEW') {
            $views[] = $name;
        } else {
            $baseTables[] = $name;
        }
    }

    $tableCount = 0;
    $rowTotal = 0;

    foreach ($baseTables as $table) {
        $stmt = null;
        try {
            $stmt = $pdo->query('SHOW CREATE TABLE ' . $q($table));
            $createRow = $stmt ? $stmt->fetch(PDO::FETCH_NUM) : false;
            if ($stmt) $stmt->closeCursor();

            if (!is_array($createRow) || !isset($createRow[1]) || (string)$createRow[1] === '') {
                $skipped[] = $table;
                continue;
            }
            $create = (string)$createRow[1];

            $w("-- ---------- 表 {$table} ----------\n");
            $w("DROP TABLE IF EXISTS {$q($table)};\n");
            $w($create . ";\n\n");

            $stmt = $pdo->query('SELECT * FROM ' . $q($table));
            if ($stmt === false) {
                $skipped[] = $table;
                continue;
            }

            $cols = null;
            $buffer = [];
            $bufferRows = 0;
            $tRows = 0;   // 本表累计行数（供出参核对）

            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                if ($cols === null) {
                    $cols = array_map($q, array_keys($row));
                }
                $vals = [];
                foreach ($row as $v) {
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } elseif (is_int($v) || is_float($v)) {
                        $vals[] = (string)$v;
                    } else {
                        $vals[] = $pdo->quote((string)$v);
                    }
                }
                $buffer[] = '(' . implode(', ', $vals) . ')';
                $bufferRows++;
                $rowTotal++;
                $tRows++;

                if ($bufferRows >= 200) {
                    $w("INSERT INTO {$q($table)} (" . implode(', ', $cols) . ") VALUES\n"
                        . implode(",\n", $buffer) . ";\n");
                    $buffer = [];
                    $bufferRows = 0;
                }
            }
            // unbuffered 模式必须释放游标，否则连接无法执行下一条查询
            $stmt->closeCursor();

            if ($buffer) {
                $w("INSERT INTO {$q($table)} (" . implode(', ', $cols) . ") VALUES\n"
                    . implode(",\n", $buffer) . ";\n");
            }
            $w("\n");
            if ($tableRows !== null) {
                $tableRows[$table] = $tRows;
            }
            $tableCount++;
        } catch (Throwable $e) {
            $skipped[] = $table;
            $w("-- ⚠️ 表 {$table} 导出失败：{$e->getMessage()}\n\n");
        } finally {
            // 兜底释放：unbuffered 模式下若异常路径不释放，连接会保持 busy，
            // 后续所有查询都会失败（Cannot execute queries while other unbuffered
            // queries are active）。放 finally 覆盖异常路径。
            if ($stmt instanceof PDOStatement) {
                try { $stmt->closeCursor(); } catch (Throwable $e2) {}
            }
        }
    }

    // 视图：仅结构（数据为派生，无需导出）
    $viewCount = 0;
    foreach ($views as $view) {
        $stmt = null;
        try {
            $stmt = $pdo->query('SHOW CREATE VIEW ' . $q($view));
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
            if ($stmt) $stmt->closeCursor();

            $ddl = is_array($row) ? (string)($row['Create View'] ?? '') : '';
            if ($ddl === '') {
                $skipped[] = $view;
                continue;
            }
            // 去掉 DEFINER：回放到不含该账号的库时否则会失败
            $ddl = preg_replace('/\sDEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $ddl) ?? $ddl;

            $w("-- ---------- 视图 {$view} ----------\n");
            $w("DROP VIEW IF EXISTS {$q($view)};\n");
            $w($ddl . ";\n\n");
            $viewCount++;
        } catch (Throwable $e) {
            $skipped[] = $view;
            $w("-- ⚠️ 视图 {$view} 导出失败：{$e->getMessage()}\n\n");
        } finally {
            if ($stmt instanceof PDOStatement) {
                try { $stmt->closeCursor(); } catch (Throwable $e2) {}
            }
        }
    }

    // ---- 恢复连接属性、结束只读事务 ----
    if ($bufferedOriginal !== null && defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
        try {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $bufferedOriginal);
        } catch (Throwable $e) {
            // 属性恢复失败不影响已导出的内容
        }
        $bufferedOriginal = null;
    }
    try {
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        // 只读事务，提交失败无副作用
    }

    // 有跳过对象即判失败：不能留下「看起来成功、实则缺表」的备份
    if ($skipped) {
        return $fail(
            '导出不完整，已放弃本次备份（跳过 ' . count($skipped) . ' 个对象：'
            . implode(', ', array_slice($skipped, 0, 8))
            . (count($skipped) > 8 ? ' …' : '') . '）'
        );
    }

    $w("SET FOREIGN_KEY_CHECKS=1;\n");
    $w("-- 导出结束：{$tableCount} 张表 / {$viewCount} 个视图 / {$rowTotal} 行\n");

    if (!@fclose($fh)) {
        @unlink($part);
        return ['ok' => false, 'msg' => '备份文件写入收尾失败', 'bytes' => $written];
    }

    // 原子落盘：只有全部成功才出现最终文件
    if (!@rename($part, $file)) {
        @unlink($part);
        return ['ok' => false, 'msg' => '备份文件落盘失败（rename）', 'bytes' => $written];
    }

    return [
        'ok'    => true,
        'msg'   => "纯 PHP 导出成功：{$tableCount} 张表 / {$viewCount} 个视图 / {$rowTotal} 行",
        'bytes' => $written,
    ];
}

// 可选：备份
if ($doBackup) {
    // 备份目录优先级：M2_BACKUP_DIR > BACKUP_DIR > /www/backup/db
    // 刻意放在 **web 根目录之外**，与既有 scripts/backup_db.php 保持同一惯例：
    //   - 避免依赖 nginx 的 *.sql 拦截规则（纵深防御，不把安全押在单条规则上）
    //   - 避免落在站点目录内被 git 误提交（备份含全部用户数据）
    $backupDir = getenv('M2_BACKUP_DIR') ?: (getenv('BACKUP_DIR') ?: '/www/backup/db');
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    if (!is_dir($backupDir) || !is_writable($backupDir)) {
        line('⚠️ 备份目录不可写：' . $backupDir);
        line('   已中止迁移，未做任何改动。');
        line('   请二选一后重跑：');
        line('     A. 先到「宝塔 → 数据库 → 备份」手动备份，再执行：');
        line('        php scripts/m2_migrate.php --yes        （不带 --backup）');
        line('     B. 指定一个可写目录后重跑：');
        line('        M2_BACKUP_DIR=/your/path php scripts/m2_migrate.php --yes --backup');
        exit(1);
    }
    $file = rtrim($backupDir, '/') . '/db_' . DB_NAME . '_' . date('Ymd_His') . '.sql';

    // 优先用 mysqldump；缺失 / exec 被禁用 / 执行失败时回退纯 PHP 导出
    // 覆盖范围差异：mysqldump 默认含「表 + 数据 + 视图 + 触发器」，不含 routines/events
    //              纯 PHP 回退含「表 + 数据 + 视图」，同样不含 routines/events
    $mysqldump = null;
    foreach (['/www/server/mysql/bin/mysqldump', '/usr/bin/mysqldump', '/usr/local/bin/mysqldump'] as $c) {
        if (is_file($c) && is_executable($c)) { $mysqldump = $c; break; }
    }
    if ($mysqldump === null && fn_available('shell_exec')) {
        $found = trim((string)@shell_exec('command -v mysqldump 2>/dev/null'));
        if ($found !== '') $mysqldump = $found;
    }

    $backupOk = false;
    $cnfFile = null;

    if ($mysqldump !== null && fn_available('exec')) {
        line('备份方式：mysqldump（' . $mysqldump . '）');
        line('  覆盖：表结构 + 数据 + 视图 + 触发器（mysqldump 默认）；不含 routines / events');

        // 凭据优先走临时 defaults 文件：避免 -p<密码> 短暂出现在 ps 进程列表
        $cnfFile = @tempnam(sys_get_temp_dir(), 'm2dump');
        $useCnf = false;
        if (is_string($cnfFile) && $cnfFile !== '') {
            $useCnf = @file_put_contents(
                $cnfFile,
                "[client]\nhost=" . DB_HOST . "\nuser=" . DB_USER . "\npassword=" . DB_PASS . "\n"
            ) !== false;
            if ($useCnf) {
                @chmod($cnfFile, 0600);
            }
        }
        if (!$useCnf) {
            line('  ⚠️ 临时凭据文件创建失败，回退命令行传参（密码会短暂出现在 ps 中）');
        }

        // --defaults-extra-file 必须是第一个选项
        $connArgs = $useCnf
            ? '--defaults-extra-file=' . escapeshellarg((string)$cnfFile) . ' '
            : '-h ' . escapeshellarg(DB_HOST)
                . ' -u ' . escapeshellarg(DB_USER)
                . ' -p' . escapeshellarg(DB_PASS) . ' ';

        $cmd = escapeshellarg($mysqldump) . ' ' . $connArgs
            . '--single-transaction --default-character-set=utf8mb4 '
            . escapeshellarg(DB_NAME)
            . ' --result-file=' . escapeshellarg($file);

        $out = [];
        $code = 0;
        exec($cmd . ' 2>&1', $out, $code);
        if ($code === 0 && is_file($file) && filesize($file) > 0) {
            $backupOk = true;
        } else {
            line('⚠️ mysqldump 失败（退出码 ' . $code . '），改用纯 PHP 导出重试');
            foreach (array_slice($out, 0, 5) as $o) line('     ' . $o);
            @unlink($file);
        }

        if ($useCnf && $cnfFile !== null) {
            @unlink($cnfFile);
            $cnfFile = null;
        }
    } else {
        $why = [];
        if ($mysqldump === null) $why[] = '未找到 mysqldump';
        if (!fn_available('exec')) $why[] = 'exec 被禁用';
        line('备份方式：纯 PHP 导出回退（' . implode(' + ', $why) . '）');
        line('  覆盖：表结构 + 数据 + 视图；不含 routines / events');
    }

    if (!$backupOk) {
        // 先试流式（省内存）；失败则退回缓冲模式重试一次（兼容性优先）。
        // 两者都失败才中止——「拿不到备份」比「多占点内存」严重得多。
        $r = php_native_backup($pdo, $file, true);
        if (!$r['ok']) {
            line('  ⚠️ 流式导出未成功：' . $r['msg']);
            line('  改用缓冲模式重试一次（占用内存更高，但兼容性最好）…');
            $r = php_native_backup($pdo, $file, false);
        }

        if ($r['ok']) {
            $backupOk = true;
            line('  ' . $r['msg']);
        } else {
            line('❌ 备份失败：' . $r['msg']);
            line('   已中止迁移，未做任何改动。');
            line('   请先到「宝塔 → 数据库 → 备份」手动备份，再执行：');
            line('     php scripts/m2_migrate.php --yes        （不带 --backup）');
            @unlink($file);
            exit(1);
        }
    }

    line('✅ 备份完成：' . $file . '（' . number_format(filesize($file) / 1024, 1) . ' KB）');
    line();
}

$failed = 0;
$execOne = function (string $label, string $sql) use ($pdo, &$failed): void {
    try {
        $pdo->exec($sql);
        step('✅', $label);
    } catch (Throwable $e) {
        $failed++;
        step('❌', $label . ' —— ' . $e->getMessage());
    }
};

// 步骤 1
if (!$hasColumn('users', 'email_verified')) {
    $execOne('新增 email_verified 字段',
        "ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 "
        . "COMMENT '邮箱是否已验证' AFTER email");
} else {
    step('⏭', 'email_verified 已存在');
}

// 步骤 2
if (!$hasColumn('users', 'email_verified_at')) {
    $execOne('新增 email_verified_at 字段',
        "ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL "
        . "COMMENT '邮箱验证通过时间' AFTER email_verified");
} else {
    step('⏭', 'email_verified_at 已存在');
}

// 步骤 3
$emailMeta = $columnMeta('users', 'email');
if ($emailMeta !== null
    && ($emailMeta['IS_NULLABLE'] !== 'YES' || $emailMeta['COLUMN_DEFAULT'] !== null)) {
    $cs = '';
    if (!empty($emailMeta['CHARACTER_SET_NAME'])) {
        $cs = " CHARACTER SET {$emailMeta['CHARACTER_SET_NAME']}"
            . " COLLATE {$emailMeta['COLLATION_NAME']}";
    }
    $execOne('规范化 email 列',
        "ALTER TABLE users MODIFY COLUMN email {$emailMeta['COLUMN_TYPE']}{$cs} "
        . "NULL DEFAULT NULL COMMENT '邮箱（未绑定时为 NULL）'");
} else {
    step('⏭', 'email 列无需规范化');
}

// 步骤 4
try {
    $stmt = $pdo->exec("UPDATE users SET email = NULL WHERE email = ''");
    step('✅', '空字符串邮箱转为 NULL（' . (int)$stmt . ' 行）');
} catch (Throwable $e) {
    $failed++;
    step('❌', '空邮箱转 NULL —— ' . $e->getMessage());
}

// 步骤 5
if (!$hasIndex('users', 'uk_email')) {
    $dupCount = (int)$pdo->query(
        "SELECT COUNT(*) FROM (
            SELECT email FROM users
            WHERE email IS NOT NULL AND email <> ''
            GROUP BY email HAVING COUNT(*) > 1
         ) AS d"
    )->fetchColumn();
    if ($dupCount > 0) {
        $failed++;
        step('❌', '存在重复邮箱，跳过加索引（请先跑 m2_fix_dup_email.php）');
    } else {
        $execOne('加 uk_email 唯一索引', 'ALTER TABLE users ADD UNIQUE INDEX uk_email (email)');
    }
} else {
    step('⏭', 'uk_email 已存在');
}

// 步骤 6
try {
    $stmt = $pdo->exec(
        "UPDATE users SET email_verified = 1, email_verified_at = NOW()
         WHERE role IN ('super_admin','admin') AND email_verified = 0"
    );
    step('✅', '豁免管理员邮箱验证（' . (int)$stmt . ' 行）');
} catch (Throwable $e) {
    $failed++;
    step('❌', '豁免管理员 —— ' . $e->getMessage());
}

// 步骤 7
$execOne('创建 email_tokens 表',
    "CREATE TABLE IF NOT EXISTS email_tokens (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='邮箱验证/重置密码令牌'");

line();
if ($failed > 0) {
    line('❌ 迁移结束，但有 ' . $failed . ' 个步骤失败，请把上面输出发给开发者排查。');
} else {
    line('✅ 迁移执行完毕。');
}

$runVerify();
line();
line(str_repeat('=', 72));
line('下一步：');
line('  1. 用真实邮箱走一遍注册 → 收信 → 验证');
line('  2. 忘记密码全流程（提交 → 收信 → 重置 → 新密码登录）');
line('  3. 观察者账号登录，确认被引导到绑定页且验证后可回跳后台');
line('  4.（可选）挂每日清理计划任务：');
line('     0 4 * * * cd ' . dirname(__DIR__) . ' && php scripts/purge_email_tokens.php');
line(str_repeat('=', 72));

exit($failed > 0 ? 1 : 0);
