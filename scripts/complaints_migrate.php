<?php
/**
 * W11 · 投诉工单表迁移
 *
 * 用法（站点根目录）：
 *   php scripts/complaints_migrate.php           # 预览
 *   php scripts/complaints_migrate.php --yes     # 执行
 *   php scripts/complaints_migrate.php --check   # 只核验
 *
 * 幂等：CREATE TABLE IF NOT EXISTS。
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
            echo "用法: php scripts/complaints_migrate.php [--yes] [--check]\n";
            exit(0);
        default:
            echo "未知参数: {$arg}\n";
            exit(1);
    }
}

const COMPLAINTS_DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS `complaints` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_no`      VARCHAR(24)     NOT NULL COMMENT '给投诉人回执的编号',
  `asset_id`          BIGINT UNSIGNED DEFAULT NULL,
  `user_id`           INT UNSIGNED    DEFAULT NULL COMMENT '登录用户提交时记录',
  `contact`           VARCHAR(100)    NOT NULL COMMENT '邮箱或电话',
  `claim_type`        ENUM('copyright','privacy','license','other') NOT NULL DEFAULT 'copyright',
  `content`           TEXT            NOT NULL,
  `evidence_url`      VARCHAR(255)    DEFAULT NULL,
  `status`            ENUM('pending','processing','resolved','rejected') NOT NULL DEFAULT 'pending',
  `action`            ENUM('none','takedown','restored','license_fix') NOT NULL DEFAULT 'none',
  `asset_prev_status` VARCHAR(24)     DEFAULT NULL COMMENT '下架前的素材状态，用于恢复',
  `resolution_note`   VARCHAR(500)    DEFAULT NULL,
  `handled_by`        INT UNSIGNED    DEFAULT NULL,
  `first_response_at` DATETIME        DEFAULT NULL,
  `resolved_at`       DATETIME        DEFAULT NULL,
  `created_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_no` (`complaint_no`),
  KEY `idx_status_time` (`status`,`created_at`),
  KEY `idx_asset` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='侵权/隐私/许可投诉工单'
SQL;

$pdo = db();

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
);
$stmt->execute(['complaints']);
$exists = (int)$stmt->fetchColumn() > 0;

if ($doCheck) {
    echo $exists ? "complaints 已存在\n" : "complaints 不存在\n";
    exit($exists ? 0 : 1);
}

echo $exists ? "表 complaints 已存在，跳过建表\n" : "将创建表 complaints\n";

if (!$doExecute) {
    echo "预览模式：加 --yes 正式执行\n";
    exit(0);
}

try {
    $pdo->exec(COMPLAINTS_DDL);
    echo "建表完成\n";
} catch (Throwable $e) {
    echo '建表失败：' . $e->getMessage() . "\n";
    exit(1);
}
