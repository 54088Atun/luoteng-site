<?php
/**
 * 素材导出流水表迁移（W6）
 *
 * 用法（在站点根目录执行）：
 *   php scripts/export_packs_migrate.php           # 预览
 *   php scripts/export_packs_migrate.php --yes     # 正式执行
 *   php scripts/export_packs_migrate.php --check   # 只核验表是否存在
 *
 * 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。
 * DDL 与 sql/2026_11_14_export_packs.sql 保持一致（该文件仅供人工查阅）。
 */

require_once __DIR__ . '/../config.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$doExecute = false;
$doCheck   = false;
foreach (array_slice($argv, 1) as $arg) {
    switch ($arg) {
        case '--yes':
        case '-y':
            $doExecute = true;
            break;
        case '--check':
            $doCheck = true;
            break;
        case '--help':
        case '-h':
            echo "用法: php scripts/export_packs_migrate.php [--yes] [--check]\n";
            exit(0);
        default:
            echo "未知参数: {$arg}\n";
            exit(1);
    }
}

const EXPORT_PACKS_DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS `export_packs` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `plan`       VARCHAR(16) NOT NULL DEFAULT 'free',
  `item_count` INT NOT NULL DEFAULT 0,
  `bytes`      INT NOT NULL DEFAULT 0,
  `status`     ENUM('done','failed') NOT NULL DEFAULT 'done',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_created` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材打包导出流水（额度统计）'
SQL;

$pdo = db();

$exists = false;
$stmt = $pdo->query("SHOW TABLES LIKE 'export_packs'");
if ($stmt && $stmt->fetchColumn()) {
    $exists = true;
}

if ($doCheck) {
    echo $exists ? "export_packs 已存在\n" : "export_packs 不存在\n";
    exit($exists ? 0 : 1);
}

echo $exists ? "表 export_packs 已存在，跳过建表\n" : "将创建表 export_packs\n";

if (!$doExecute) {
    echo "预览模式：加 --yes 正式执行\n";
    exit(0);
}

try {
    $pdo->exec(EXPORT_PACKS_DDL);
    echo "建表完成\n";
} catch (Throwable $e) {
    echo '建表失败：' . $e->getMessage() . "\n";
    exit(1);
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
$stmt->execute(['export_packs']);
echo '列数：' . (int)$stmt->fetchColumn() . "\n";
