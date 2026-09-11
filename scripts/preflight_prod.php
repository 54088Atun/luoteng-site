<?php
/**
 * 生产上线前置自检（只读，不修改任何数据）
 *
 * 目的：在一个命令里摸清生产的全部前置状态，避免逐项试错。
 *       所有检查均为只读查询 / 文件存在性判断，不写入任何数据。
 *
 * 用法（在【生产站点根目录】执行，务必用站点同版本的 PHP）：
 *   cd /www/wwwroot/luoteng.top
 *   /www/server/php/82/bin/php scripts/preflight_prod.php
 *
 * 输出末尾会给出「下一步该做什么」的明确指引。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/mailer.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 72)); }

/**
 * 函数是否可用。
 * 被 disable_functions 禁用的函数会从函数表中移除，
 * 此时 function_exists() 即返回 false，无需另解析 ini。
 */
function fn_exists(string $fn): bool {
    return function_exists($fn);
}

$blockers = [];   // 必须先解决的问题
$warnings = [];   // 需要留意但不阻塞
$nextSteps = [];

line(str_repeat('=', 72));
line('生产上线前置自检（只读）');
line(str_repeat('=', 72));
line('执行时间 : ' . date('Y-m-d H:i:s'));
line();

// ============================================================
// 1. 运行时环境
// ============================================================
line('【1】运行时环境');
hr();

// 探测 CLI 侧的 exec / shell_exec 可用性（必须早于输出使用）
// 注意：这里读的是 **CLI 的 ini**。宝塔 FPM ini 里的 disable_functions
//      只作用于 Web 请求，与本脚本无关（脚本另有 CLI-only 守卫）。
$canShell = fn_exists('shell_exec');
$canExec  = fn_exists('exec');

$phpVer = PHP_VERSION;
$hasCurl = function_exists('curl_init');
$tz = date_default_timezone_get();
$siteDir = dirname(__DIR__);

printf("  PHP 版本        : %s (SAPI: %s)\n", $phpVer, PHP_SAPI);
printf("  php.ini         : %s\n", php_ini_loaded_file() ?: '(无)');
printf("  时区            : %s\n", $tz);
printf("  curl 扩展       : %s\n", $hasCurl ? '✅ 有' : '⚠️ 无（发信走 SMTP socket，不依赖 curl；但 m2_selftest 需要）');
printf("  站点根目录      : %s\n", $siteDir);
printf("  shell_exec      : %s\n", $canShell ? '✅ 可用' : '❌ 被禁用（将影响 --backup 调用 mysqldump）');
printf("  exec            : %s\n", $canExec ? '✅ 可用' : '❌ 被禁用（将影响 --backup 调用 mysqldump）');
line();
line('  注：脚本以 CLI 运行，此处读的是【CLI 的 ini】（见上方 php.ini 路径）。');
line('      宝塔 FPM ini（如 /www/server/php/82/etc/php.ini）里的 disable_functions');
line('      只作用于 Web 请求，不影响本脚本。');

// 版本判断：站点要求 PHP 8.x
if (version_compare($phpVer, '8.0.0', '<')) {
    $blockers[] = "PHP 版本过低（{$phpVer}），项目要求 8.x";
}

// 时区提示（仅提示，代码已统一）
if ($tz !== 'Asia/Shanghai' && $tz !== 'PRC') {
    $warnings[] = "PHP 时区为 {$tz}（非东八区）：config.php 已显式统一为 Asia/Shanghai，功能不受影响，仅命令行显示可能出现 8 小时差";
}

// SMTP 扩展（PHPMailer 走 socket，需要 fsockopen / openssl）
$hasSock = function_exists('fsockopen');
$hasSsl  = extension_loaded('openssl');
printf("  fsockopen       : %s\n", $hasSock ? '✅ 有' : '❌ 无（SMTP 发信必需）');
printf("  openssl 扩展    : %s\n", $hasSsl ? '✅ 有' : '❌ 无（465 SSL 发信必需）');
if (!$hasSock) $blockers[] = '缺少 fsockopen 函数，SMTP 无法发信';
if (!$hasSsl)  $blockers[] = '缺少 openssl 扩展，465 端口 SSL 发信无法进行';
line();

// ============================================================
// 2. 代码版本
// ============================================================
// 宝塔生产环境常禁用 shell_exec / exec —— 已在【1】之前探测，此处直接使用

/** 不依赖 shell_exec 读取 git HEAD：直接解析 .git */
function read_git_head(string $dir): string {
    $gitDir = $dir . '/.git';
    if (!is_dir($gitDir)) {
        // 兼容 worktree / submodule：.git 可能是文件，内容形如 "gitdir: /path"
        if (is_file($gitDir)) {
            $c = trim((string)@file_get_contents($gitDir));
            if (stripos($c, 'gitdir:') === 0) {
                $gitDir = trim(substr($c, 7));
            } else {
                return '';
            }
        } else {
            return '';
        }
    }

    $head = trim((string)@file_get_contents($gitDir . '/HEAD'));
    if ($head === '') return '';

    // 形如 "ref: refs/heads/master"
    if (stripos($head, 'ref:') === 0) {
        $ref = trim(substr($head, 4));
        $sha = trim((string)@file_get_contents($gitDir . '/' . $ref));
        if ($sha === '') return "({$ref} 无提交)";
        return "{$ref} @ " . substr($sha, 0, 7);
    }
    return 'detached @ ' . substr($head, 0, 7);
}

line('【2】代码版本');
hr();

$headInfo = read_git_head($siteDir);
if ($headInfo !== '') {
    line('  HEAD            : ' . $headInfo);
} elseif ($canShell) {
    $out = trim((string)@shell_exec('cd ' . escapeshellarg($siteDir) . ' && git log --oneline -1 2>/dev/null'));
    line('  HEAD            : ' . ($out !== '' ? $out : '(无法读取，可能非 git 部署)'));
} else {
    line('  HEAD            : (无法读取 —— 未找到 .git 且 shell_exec 被禁用)');
    $warnings[] = '无法确认代码版本，请自行核对 git log';
}

// 关键文件齐备性
$required = [
    'api/email_token_lib.php'  => '令牌库',
    'api/email_flow_lib.php'   => '邮件流程',
    'api/mailer.php'           => '发信封装',
    'api/send_verify_email.php'=> '发验证信接口',
    'api/verify_email.php'     => '验证接口',
    'api/forgot_password.php'  => '忘记密码接口',
    'api/reset_password.php'   => '重置密码接口',
    'lib/PHPMailer/PHPMailer.php' => 'PHPMailer',
    'sql/add_email_auth.sql'   => '迁移 SQL',
    'scripts/m2_migrate.php'   => '迁移执行器',
    'scripts/m2_fix_dup_email.php' => '重复邮箱处理',
    'scripts/m2_precheck.php'  => '前置核验',
];

$missing = [];
foreach ($required as $rel => $desc) {
    if (!is_file($siteDir . '/' . $rel)) {
        $missing[] = $rel;
    }
}
if ($missing) {
    line('  ❌ 缺失文件：');
    foreach ($missing as $m) {
        line('       - ' . $m);
    }
    $blockers[] = '代码文件缺失（' . count($missing) . ' 个），请确认部署已完成';
} else {
    line('  ✅ 全部关键文件就位（' . count($required) . ' 个）');
}
line();

// ============================================================
// 3. 数据库配置与连接
// ============================================================
line('【3】数据库配置与连接');
hr();

$dbCfgFile = $siteDir . '/config/db_config.php';
printf("  db_config.php   : %s\n", is_file($dbCfgFile) ? '✅ 存在' : '❌ 不存在');
if (!is_file($dbCfgFile)) {
    $blockers[] = 'config/db_config.php 不存在，无法连接数据库';
    line();
} else {
    try {
        $pdo = db();
        $curDb = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        printf("  连接            : ✅ 成功\n");
        printf("  当前库          : %s\n", $curDb);
        printf("  配置库名        : %s\n", defined('DB_NAME') ? DB_NAME : '(未定义)');
        if (defined('DB_NAME') && $curDb !== DB_NAME) {
            $warnings[] = "实际库名({$curDb}) 与配置 DB_NAME({DB_NAME}) 不一致";
        }

        // 这是生产站吗？（与测试站区分）
        $isProdLike = (stripos($curDb, 'test') === false);
        printf("  库名特征        : %s\n", $isProdLike ? '看起来是【生产库】' : '⚠️ 库名含 test，请确认连的是生产库');
        if (!$isProdLike) {
            $warnings[] = "当前库名({$curDb})含 test，请确认这是在【生产站点目录】下执行的";
        }
        line();
    } catch (Throwable $e) {
        printf("  连接            : ❌ 失败\n");
        printf("  原因            : %s\n", $e->getMessage());
        line();
        $blockers[] = '数据库连接失败：' . $e->getMessage();
        $pdo = null;
    }
}

// ============================================================
// 4. 迁移状态（决定下一步做什么）
// ============================================================
$migrationDone = false;
if (isset($pdo) && $pdo !== null) {
    line('【4】M2 迁移状态');
    hr();

    $hasCol = (int)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email_verified'"
    )->fetchColumn() > 0;
    $hasTokens = (int)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens'"
    )->fetchColumn() > 0;
    $hasIdx = (int)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uk_email'"
    )->fetchColumn() > 0;

    printf("  users.email_verified 列 : %s\n", $hasCol ? '✅ 已存在' : '❌ 不存在');
    printf("  email_tokens 表         : %s\n", $hasTokens ? '✅ 已存在' : '❌ 不存在');
    printf("  uk_email 唯一索引       : %s\n", $hasIdx ? '✅ 已存在' : '❌ 不存在');

    $migrationDone = ($hasCol && $hasTokens);
    printf("  判定                    : %s\n", $migrationDone ? '✅ 迁移已完成' : '⬜ 尚未迁移（待执行）');
    line();

    // ============================================================
    // 5. 数据前置检查（重复邮箱是迁移的硬阻塞）
    // ============================================================
    line('【5】数据前置检查');
    hr();

    $uTotal = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $emptyCnt = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email = ''")->fetchColumn();
    $nullCnt = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE email IS NULL')->fetchColumn();
    $validCnt = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email IS NOT NULL AND email <> ''")->fetchColumn();

    printf("  用户总数        : %d\n", $uTotal);
    printf("  空字符串邮箱    : %d%s\n", $emptyCnt, $emptyCnt > 0 ? '  ← 迁移会转为 NULL' : '');
    printf("  NULL 邮箱       : %d\n", $nullCnt);
    printf("  有效邮箱        : %d\n", $validCnt);
    line();

    // 重复邮箱（唯一索引的硬阻塞）
    $dups = $pdo->query(
        "SELECT email, COUNT(*) AS c FROM users
         WHERE email IS NOT NULL AND email <> ''
         GROUP BY email HAVING COUNT(*) > 1
         ORDER BY c DESC"
    )->fetchAll();

    if ($dups) {
        line('  ❌ 检出重复邮箱 ' . count($dups) . ' 组（会阻断 uk_email 唯一索引）：');
        foreach ($dups as $d) {
            printf("       %-34s × %d\n", $d['email'], (int)$d['c']);
        }
        line();
        line('     处置：先运行重复邮箱处理脚本，否则迁移第 5 步会跳过加索引');
        line('       /www/server/php/82/bin/php scripts/m2_fix_dup_email.php                    # 看分组');
        line('       /www/server/php/82/bin/php scripts/m2_fix_dup_email.php --fix-keep=<ID>    # 预览');
        line('       /www/server/php/82/bin/php scripts/m2_fix_dup_email.php --fix-keep=<ID> --yes  # 执行');
        $blockers[] = '存在重复邮箱，需先处理再迁移';
    } else {
        line('  ✅ 无重复邮箱，可安全执行迁移');
    }
    line();

    // 角色分布（决定豁免人数）
    $roles = $pdo->query(
        "SELECT role, COUNT(*) AS c FROM users GROUP BY role ORDER BY c DESC"
    )->fetchAll();
    line('  角色分布：');
    foreach ($roles as $r) {
        $exempt = in_array((string)$r['role'], ['super_admin', 'admin'], true);
        printf("       %-14s %d 人  %s\n", (string)$r['role'], (int)$r['c'], $exempt ? '→ 豁免验证' : '→ 需验证');
    }
    line();
}

// ============================================================
// 6. 发信配置
// ============================================================
line('【6】发信配置');
hr();

$mailFile = $siteDir . '/api/mail_config.local.php';
printf("  mail_config.local.php : %s\n", is_file($mailFile) ? '✅ 存在' : '❌ 不存在');

if (!is_file($mailFile)) {
    line();
    line('     处置（同机可从测试站拷贝，务必改站点地址）：');
    line('       cp /www/wwwroot/luoteng.top.test/api/mail_config.local.php \\');
    line('          ' . $siteDir . '/api/mail_config.local.php');
    line('       sed -i \'s|https://test.luoteng.top|https://luoteng.top|\' \\');
    line('          ' . $siteDir . '/api/mail_config.local.php');
    line('       chown www:www ' . $siteDir . '/api/mail_config.local.php');
    $blockers[] = 'api/mail_config.local.php 不存在，注册/找回密码将无法发信';
} else {
    $cfg = mail_config();
    $configured = mail_is_configured();

    printf("  SMTP 就绪             : %s\n", $configured ? '✅ 是' : '❌ 否（缺少 host/user/pass）');
    printf("  MAIL_HOST             : %s\n", $cfg['host'] !== '' ? $cfg['host'] : '(空)');
    printf("  MAIL_PORT / SECURE    : %s / %s\n", $cfg['port'], $cfg['secure']);
    printf("  MAIL_USER             : %s\n", $cfg['user'] !== '' ? $cfg['user'] : '(空)');
    printf("  MAIL_PASS             : %s\n", $cfg['pass'] !== '' ? '(已设置，' . strlen($cfg['pass']) . ' 字符)' : '(空)');
    printf("  MAIL_FROM_NAME        : %s\n", $cfg['from_name']);
    printf("  MAIL_REPLY_TO         : %s\n", $cfg['reply_to'] !== '' ? $cfg['reply_to'] : '(空)');
    printf("  MAIL_SITE_URL         : %s\n", $cfg['site_url'] !== '' ? $cfg['site_url'] : '(空 —— 会按请求推断)');

    // ★ 最关键的一项：站点地址必须是生产域名
    $siteUrl = $cfg['site_url'];
    if ($siteUrl === '') {
        $warnings[] = 'MAIL_SITE_URL 未设置，邮件链接将按请求域名推断（CLI 发信时会回退生产域名，但建议显式设置）';
    } elseif (stripos($siteUrl, 'test.') !== false) {
        line();
        line('  ❌ MAIL_SITE_URL 指向【测试站】：' . $siteUrl);
        line('     后果：生产发出的验证/重置邮件，链接会跳到测试站，用户无法完成验证。');
        line('     修复：');
        line('       sed -i \'s|https://test.luoteng.top|https://luoteng.top|\' \\');
        line('          ' . $mailFile);
        $blockers[] = "MAIL_SITE_URL 仍指向测试站({$siteUrl})，必须改为生产域名";
    } elseif (stripos($siteUrl, 'luoteng.top') === false) {
        $warnings[] = "MAIL_SITE_URL({$siteUrl}) 不含 luoteng.top，请确认是否为预期域名";
    } else {
        line('  ✅ MAIL_SITE_URL 指向生产域名');
    }

    if (!$configured) {
        $blockers[] = 'SMTP 凭据不完整（host/user/pass 有缺失）';
    }
}
line();

// ============================================================
// 7. 备份目录可写性
// ============================================================
line('【7】备份目录');
hr();

$backupDir = getenv('M2_BACKUP_DIR') ?: (getenv('BACKUP_DIR') ?: '/www/backup/db');
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0755, true);
}
$backupOk = is_dir($backupDir) && is_writable($backupDir);
printf("  备份目录        : %s\n", $backupDir);
printf("  存在且可写      : %s\n", $backupOk ? '✅ 是' : '❌ 否');
if (!$backupOk) {
    $warnings[] = "备份目录不可写({$backupDir})：可用 --backup 之外的方式先手动备份，或设 M2_BACKUP_DIR";
}

// mysqldump 可用性
$mysqldump = '';
foreach (['/www/server/mysql/bin/mysqldump', '/usr/bin/mysqldump', '/usr/local/bin/mysqldump'] as $c) {
    if (is_file($c) && is_executable($c)) { $mysqldump = $c; break; }
}
if ($mysqldump === '') {
    $found = trim((string)@shell_exec('command -v mysqldump 2>/dev/null'));
    if ($found !== '') $mysqldump = $found;
}
printf("  mysqldump       : %s\n", $mysqldump !== '' ? '✅ ' . $mysqldump : '⚠️ 未找到');
$useDump = ($mysqldump !== '' && $canExec);
printf("  --backup 方案   : %s\n", $useDump
    ? 'mysqldump（表+数据+视图+触发器）'
    : '纯 PHP 导出回退（表+数据+视图）');
if (!$useDump) {
    $why = [];
    if ($mysqldump === '') $why[] = '未找到 mysqldump';
    if (!$canExec)        $why[] = 'exec 被禁用';
    $warnings[] = '--backup 将走纯 PHP 导出回退（' . implode(' + ', $why)
        . '）：覆盖表+数据+视图，不含 routines/events，足以回放迁移';
}
line('  两者均不含 routines / events；本库实测无视图/触发器/routines/events，故等价。');
line();

// 站点内是否有遗留备份（安全）
$storageDir = $siteDir . '/storage';
if (is_dir($storageDir)) {
    $found = glob($storageDir . '/**/*.sql') ?: [];
    $cnt = count($found);
    printf("  站点内遗留备份  : %s\n", $cnt > 0 ? "⚠️ 发现 {$cnt} 个 .sql（含用户数据，建议移出 web 根）" : '无');
    if ($cnt > 0) {
        $warnings[] = "站点目录内存在 {$cnt} 个 .sql 备份，建议移到 /www/backup/db";
    }
} else {
    line('  站点内遗留备份  : 无 ✅');
}
line();

// ============================================================
// 8. 汇总与下一步
// ============================================================
line(str_repeat('=', 72));
line('自检汇总');
line(str_repeat('=', 72));

if ($blockers) {
    line('❌ 阻塞项 ' . count($blockers) . ' 个（必须先解决）：');
    foreach ($blockers as $i => $b) {
        printf("   %d) %s\n", $i + 1, $b);
    }
} else {
    line('✅ 无阻塞项');
}
line();

if ($warnings) {
    line('⚠️ 提醒 ' . count($warnings) . ' 个（不阻塞）：');
    foreach ($warnings as $i => $w) {
        printf("   %d) %s\n", $i + 1, $w);
    }
    line();
}

line(str_repeat('-', 72));
line('下一步');
line(str_repeat('-', 72));

$PHP = '/www/server/php/82/bin/php';

if ($blockers) {
    line('① 先解决上面的阻塞项，然后重新运行本自检：');
    line('     ' . $PHP . ' scripts/preflight_prod.php');
} elseif (!$migrationDone) {
    line('① 生产库迁移（先看预览，再执行；--backup 会先自动备份）：');
    line('     ' . $PHP . ' scripts/m2_migrate.php');
    line('     ' . $PHP . ' scripts/m2_migrate.php --yes --backup');
    line('     ' . $PHP . ' scripts/m2_migrate.php --check');
    line();
    line('② 迁移后发一封测试信确认链路：');
    line('     ' . $PHP . ' scripts/test_mail.php <你的邮箱>');
    line();
    line('③ 浏览器硬刷新（Ctrl+F5）走一遍：注册 → 收信验证 → 忘记密码');
} else {
    line('① 迁移已完成，直接冒烟测试：');
    line('     ' . $PHP . ' scripts/test_mail.php <你的邮箱>');
    line();
    line('② 逐账号查看验证状态：');
    line('     ' . $PHP . ' scripts/m2_migrate.php --users');
    line();
    line('③ 浏览器硬刷新（Ctrl+F5）走一遍：注册 → 收信验证 → 忘记密码');
}

line();
line(str_repeat('=', 72));

exit($blockers ? 1 : 0);
