<?php
/**
 * 数据库自动备份脚本（CLI）
 *
 * 用途：每日凌晨备份 MySQL 数据库，gzip 压缩，保留最近 7 天，自动清理过期备份。
 *
 * 宝塔计划任务配置（Shell 脚本）：
 *   /www/server/php/82/bin/php /www/wwwroot/luoteng.top/scripts/backup_db.php >> /www/wwwroot/luoteng.top/logs/backup_db.log 2>&1
 *
 * 说明：
 *   - 数据库凭据直接读取 config/db_config.php，无需重复维护密码
 *   - 通过 MYSQL_PWD 环境变量传递密码，避免出现在命令行进程列表
 *   - 仅限 CLI 运行（宝塔 Web 环境禁用 shell_exec，此处走计划任务 CLI 不受影响）
 *   - 备份目录默认 /www/backup/db，可通过环境变量 BACKUP_DIR 覆盖
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "本脚本仅限 CLI 运行（宝塔计划任务 → Shell 脚本）\n");
    exit(1);
}

$siteDir = dirname(__DIR__);                     // /www/wwwroot/luoteng.top
$configFile = $siteDir . '/config/db_config.php';
if (!is_file($configFile)) {
    fwrite(STDERR, "错误：找不到 {$configFile}（请先在站点目录放置数据库配置）\n");
    exit(1);
}
require $configFile;

$backupDir = getenv('BACKUP_DIR') ?: '/www/backup/db';
$keepDays  = 7;                                  // 保留天数
$prefix    = date('Ymd_His');

if (!function_exists('shell_exec')) {
    fwrite(STDERR, "错误：shell_exec 不可用（请确认 CLI php.ini 未禁用该函数）\n");
    exit(1);
}

// 创建备份目录（www 属主，便于宝塔查看）
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0755, true);
}
if (!is_writable($backupDir)) {
    fwrite(STDERR, "错误：备份目录不可写：$backupDir\n");
    exit(1);
}

$sqlFile = $backupDir . '/db_' . $prefix . '.sql';
$gzFile  = $sqlFile . '.gz';

echo '[' . date('Y-m-d H:i:s') . "] 开始备份数据库 " . DB_NAME . " ...\n";

// 通过环境变量传密码，避免出现在进程列表
putenv('MYSQL_PWD=' . DB_PASS);

// 用应用账号（非 root）连接：2026-11-12 起 db_config.php 只保留最小权限账号，
// root 凭据不再落在 www 可读的配置文件里。
//
// 刻意不加 --routines：MySQL 8.0.13 没有 SHOW_ROUTINE 权限，导出 routines 需要
// 全局 SELECT（能读 mysql.user 的密码哈希），与最小权限目标冲突。
// 实测生产库 routines=0 / events=0 / views=0 / triggers=0，故去掉后备份覆盖度不变。
// 若将来引入存储过程/函数，需单独给备份账号全局 SELECT，或改用 root 计划任务。
$dumpCmd = sprintf(
    'mysqldump -h%s -u%s --single-transaction --triggers --quick %s 2>&1',
    escapeshellarg(DB_HOST),
    escapeshellarg(DB_USER),
    escapeshellarg(DB_NAME)
);
$dumpOut = shell_exec($dumpCmd . ' > ' . escapeshellarg($sqlFile));

// 基础校验：文件存在且非空（mysqldump 正常输出至少 1KB）
if (!is_file($sqlFile) || filesize($sqlFile) < 1024) {
    fwrite(STDERR, "备份失败：输出异常\n");
    fwrite(STDERR, "mysqldump 输出：$dumpOut\n");
    if (is_file($sqlFile)) @unlink($sqlFile);
    exit(1);
}

// gzip 压缩并删除原始 sql
$gzOut = shell_exec('gzip -f ' . escapeshellarg($sqlFile) . ' 2>&1');
if (!is_file($gzFile)) {
    fwrite(STDERR, "gzip 压缩失败：$gzOut\n");
    if (is_file($sqlFile)) @unlink($sqlFile);
    exit(1);
}

$sizeMB = round(filesize($gzFile) / 1048576, 2);
echo "备份完成：$gzFile ({$sizeMB} MB)\n";

// 清理 N 天前的备份
$cutoff = time() - $keepDays * 86400;
$removed = 0;
foreach (glob($backupDir . '/db_*.sql.gz') ?: [] as $old) {
    if (filemtime($old) < $cutoff) {
        @unlink($old);
        $removed++;
        echo "已清理过期备份：$old\n";
    }
}
echo "[" . date('Y-m-d H:i:s') . "] 备份任务结束（清理 {$removed} 个过期备份）\n";
