<?php
/**
 * 过期令牌清理（CLI，可挂宝塔计划任务）
 *
 * 用途：删除 email_tokens 中已过期一段时间的历史记录，避免表无限增长。
 *      已消费（used_at 非空）但未过期的记录不清理，便于短期排查。
 *
 * 用法（在站点根目录执行）：
 *   php scripts/purge_email_tokens.php            # 清理过期超过 7 天的记录
 *   php scripts/purge_email_tokens.php 30         # 自定义保留天数
 *   php scripts/purge_email_tokens.php 7 --dry    # 只统计不删除
 *
 * 建议计划任务：每天凌晨 4 点执行一次
 *   0 4 * * * cd /www/wwwroot/<站点> && php scripts/purge_email_tokens.php >> /tmp/purge_email_tokens.log 2>&1
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/email_token_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

$keepDays = 7;
$dryRun = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry' || $arg === '-n') {
        $dryRun = true;
    } elseif (ctype_digit((string)$arg)) {
        $keepDays = (int)$arg;
    }
}

echo str_repeat('=', 56), "\n";
echo "邮箱令牌清理\n";
echo str_repeat('=', 56), "\n";
echo '执行时间  : ', date('Y-m-d H:i:s'), "\n";
echo '保留天数  : ', $keepDays, " 天\n";
echo '模式      : ', $dryRun ? "试运行（不删除）" : "实删", "\n\n";

try {
    $pdo = db();
} catch (Throwable $e) {
    echo "数据库连接失败：", $e->getMessage(), "\n";
    exit(1);
}

// email_tokens 表不存在（迁移未执行）时直接退出，避免报错
$exists = (int)$pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens'"
)->fetchColumn();

if ($exists === 0) {
    echo "email_tokens 表不存在（M2 迁移尚未执行），无需清理。\n";
    exit(0);
}

try {
    $stmt = $pdo->prepare(
        'SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN used_at IS NOT NULL THEN 1 ELSE 0 END) AS used_cnt,
            SUM(CASE WHEN expires_at < NOW() AND used_at IS NULL THEN 1 ELSE 0 END) AS expired_cnt
         FROM email_tokens'
    );
    $stmt->execute();
    $stat = $stmt->fetch() ?: ['total' => 0, 'used_cnt' => 0, 'expired_cnt' => 0];

    echo '当前令牌总数 : ', (int)$stat['total'], "\n";
    echo '已消费       : ', (int)$stat['used_cnt'], "\n";
    echo '已过期未消费 : ', (int)$stat['expired_cnt'], "\n\n";

    if ($dryRun) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM email_tokens WHERE expires_at < DATE_SUB(NOW(), INTERVAL ? DAY)'
        );
        $stmt->execute([$keepDays]);
        echo '符合清理条件（试运行，未删除）: ', (int)$stmt->fetchColumn(), " 条\n";
        exit(0);
    }

    $removed = email_token_purge_expired($keepDays);
    echo '已清理过期超过 ', $keepDays, " 天的令牌: ", $removed, " 条\n";

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM email_tokens WHERE expires_at < DATE_SUB(NOW(), INTERVAL ? DAY)'
    );
    $stmt->execute([$keepDays]);
    $left = (int)$stmt->fetchColumn();
    echo $left === 0 ? "✅ 清理完成，无残留\n" : "⚠️ 仍有 {$left} 条未清理，请检查权限或重试\n";
} catch (Throwable $e) {
    echo '清理失败：', $e->getMessage(), "\n";
    exit(1);
}
