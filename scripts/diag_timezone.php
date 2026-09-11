<?php
/**
 * 时区一致性诊断（只读）
 *
 * 背景：M7 测试时发现 PHP 的 date() 与 MySQL 的 NOW() 相差 8 小时，
 *       这会让 email_tokens 的过期判断失效（令牌实际寿命被拉长 8 倍）。
 *       本脚本用于确认 PHP / MySQL 各自的时区配置与真实偏移。
 *
 * 用法：php scripts/diag_timezone.php
 */

// ⚠️ 必须在 require config.php 之前读取原始值：
// config.php 会在 ini 为空时回填 date.timezone，之后就读不到原始配置了。
$rawIniTz = (string)ini_get('date.timezone');
$rawTz    = date_default_timezone_get();

require_once __DIR__ . '/../config.php';

$effTz = date_default_timezone_get();

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

echo str_repeat('=', 64), "\n";
echo "时区一致性诊断\n";
echo str_repeat('=', 64), "\n\n";

// ---------- 运行时身份（定位「CLI 与站点是否同一个 PHP」）----------
echo "【运行时身份】\n";
printf("  SAPI                    : %s%s\n", PHP_SAPI, PHP_SAPI === 'cli' ? '（命令行 —— 与站点 php-fpm 可能是不同的 PHP）' : '');
printf("  PHP 版本                : %s\n", PHP_VERSION);
printf("  已加载 php.ini          : %s\n", php_ini_loaded_file() ?: '(无 —— 使用编译内置默认)');
$scanned = (string)php_ini_scanned_files();
printf("  额外扫描的 ini          : %s\n", trim($scanned) !== '' ? trim($scanned) : '(无)');
echo "\n";
echo "  提示：站点 Web 请求走 php-fpm，通常是另一份 php.ini（宝塔：\n";
echo "        /www/server/php/82/etc/php.ini 与 php-cli.ini 分别对应 fpm 与 CLI）。\n";
echo "        本脚本为 CLI，若它与站点时区不同，请以 Web 侧为准。\n";
echo "        站点侧自查：在站点目录放一个临时 PHP 打印 date_default_timezone_get()，\n";
echo "        或用「宝塔 → 网站 → 对应站点 → 运行环境」查看。\n\n";

// ---------- PHP 侧 ----------
$phpDate   = date('Y-m-d H:i:s');
$phpOffset = (new DateTime('now', new DateTimeZone($effTz)))->getOffset();

echo "【PHP】\n";
printf("  php.ini 原始 date.timezone: %s\n", $rawIniTz !== '' ? $rawIniTz : '(空 —— 若代码未干预，PHP 会回退 UTC)');
printf("  加载 config.php 前生效    : %s\n", $rawTz);
printf("  加载 config.php 后生效    : %s%s\n", $effTz, $effTz !== $rawTz ? '  ← 已被 config.php 纠正' : '');
printf("  相对 UTC 偏移            : %+d 小时 %+d 分\n", intdiv($phpOffset, 3600), abs($phpOffset % 3600) / 60);
printf("  date() 当前时间          : %s\n", $phpDate);
printf("  time() 时间戳            : %d\n", time());
echo "\n";

// ---------- MySQL 侧 ----------
try {
    $pdo = db();
} catch (Throwable $e) {
    echo "❌ 数据库连接失败：", $e->getMessage(), "\n";
    exit(1);
}

echo "【MySQL】\n";
$myNow     = (string)$pdo->query('SELECT NOW()')->fetchColumn();
$myUtc     = (string)$pdo->query('SELECT UTC_TIMESTAMP()')->fetchColumn();
$myTz      = (string)$pdo->query("SELECT @@session.time_zone")->fetchColumn();
$mySysTz   = (string)$pdo->query("SELECT @@system_time_zone")->fetchColumn();
$myOffset  = (int)$pdo->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())')->fetchColumn();

printf("  @@session.time_zone     : %s\n", $myTz);
printf("  @@system_time_zone      : %s\n", $mySysTz);
printf("  NOW()                   : %s\n", $myNow);
printf("  UTC_TIMESTAMP()         : %s\n", $myUtc);
printf("  相对 UTC 偏移           : %+d 小时 %+d 分\n", intdiv($myOffset, 3600), abs($myOffset % 3600) / 60);
echo "\n";

// ---------- 一致性判定 ----------
$diff = strtotime($myNow) - strtotime($phpDate);

echo str_repeat('-', 64), "\n";
echo "【一致性判定】\n";
printf("  PHP 时间    : %s\n", $phpDate);
printf("  MySQL 时间  : %s\n", $myNow);
printf("  两者相差    : %d 秒（约 %.1f 小时）\n", $diff, $diff / 3600);
echo "\n";

if ($diff === 0) {
    echo "  ✅ 完全一致，令牌过期判断正常。\n";
} else {
    echo "  ❌ 不一致！\n\n";
    echo "     影响：email_token_lib.php 的 email_token_check() 用\n";
    echo "           strtotime(expires_at) < time() 判断过期。\n";
    echo "           expires_at 由 MySQL NOW() 生成，strtotime 按 PHP 时区解析，\n";
    echo "           两者错位会让「1 小时有效」的链接实际寿命被拉长/缩短约 "
        . abs(round($diff / 3600, 1)) . " 小时。\n\n";
    echo "     修复：在根 config.php 顶部统一 date_default_timezone_set()，\n";
    echo "           与 MySQL 保持一致；同时把过期判断改为 SQL 侧比较。\n";
}
echo "\n";

// ---------- 现存令牌的实际状态 ----------
try {
    $exists = (int)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens'"
    )->fetchColumn();

    if ($exists === 0) {
        echo "（email_tokens 表不存在，跳过令牌检查）\n";
        exit($diff === 0 ? 0 : 1);
    }

    echo str_repeat('-', 64), "\n";
    echo "【现存令牌有效期核对】\n";

    $rows = $pdo->query(
        "SELECT id, purpose, email, created_at, expires_at, used_at,
                TIMESTAMPDIFF(MINUTE, created_at, expires_at) AS ttl_min,
                (expires_at <= NOW())                        AS sql_expired
         FROM email_tokens ORDER BY id DESC LIMIT 10"
    )->fetchAll();

    if (!$rows) {
        echo "  暂无令牌记录。\n";
    } else {
        foreach ($rows as $r) {
            $phpExpired = (strtotime((string)$r['expires_at']) < time()) ? '1' : '0';
            $sqlExp     = (string)(int)$r['sql_expired'];
            $mismatch   = ($phpExpired !== $sqlExp) ? '   ← ❌ 两种判断结果不一致' : '';
            printf(
                "  #%d %-6s ttl=%s分  created=%s  expires=%s\n      SQL判定过期=%s / PHP判定过期=%s%s\n",
                (int)$r['id'],
                (string)$r['purpose'],
                (string)$r['ttl_min'],
                (string)$r['created_at'],
                (string)$r['expires_at'],
                $sqlExp,
                $phpExpired,
                $mismatch
            );
        }
    }
    echo "\n";
} catch (Throwable $e) {
    echo "  !! 令牌检查失败：", $e->getMessage(), "\n";
}

echo str_repeat('=', 64), "\n";
exit($diff === 0 ? 0 : 1);
