<?php
/**
 * 日志轮转脚本
 * 当日志文件超过指定大小时，自动重命名并保留最近 N 个备份
 * 建议通过 cron 每天执行一次：
 *   0 3 * * * /usr/bin/php /www/wwwroot/luoteng.top/scripts/rotate_logs.php >/dev/null 2>&1
 */

$logFiles = [
    __DIR__ . '/../api/feedback_mails.log',
    __DIR__ . '/../vendor/workerman/workerman.log',
    __DIR__ . '/../ws/workerman.log',
];

$maxSize = 10 * 1024 * 1024; // 10 MB
$keepBackups = 5;

foreach ($logFiles as $file) {
    if (!file_exists($file)) {
        continue;
    }

    $size = filesize($file);
    if ($size === false || $size < $maxSize) {
        continue;
    }

    $backup = $file . '.' . date('Y-m-d-His') . '.bak';
    if (!rename($file, $backup)) {
        error_log("日志轮转失败: {$file}");
        continue;
    }

    // 创建新的空日志文件，保持权限一致
    touch($file);

    // 清理旧备份
    cleanOldBackups($file, $keepBackups);
}

function cleanOldBackups(string $file, int $keep): void {
    $pattern = $file . '.*.bak';
    $backups = glob($pattern);
    if ($backups === false || count($backups) <= $keep) {
        return;
    }

    // 按修改时间升序，删除最旧的
    usort($backups, function ($a, $b) {
        return filemtime($a) <=> filemtime($b);
    });

    $toDelete = array_slice($backups, 0, count($backups) - $keep);
    foreach ($toDelete as $b) {
        @unlink($b);
    }
}

echo "日志轮转完成\n";
