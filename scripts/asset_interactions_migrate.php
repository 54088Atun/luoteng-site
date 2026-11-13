<?php
/**
 * 素材互动表迁移（点赞 / 收藏 / 评论）
 *
 * 用法（在站点根目录执行）：
 *   php scripts/asset_interactions_migrate.php           # 预览
 *   php scripts/asset_interactions_migrate.php --yes     # 正式执行
 *   php scripts/asset_interactions_migrate.php --check   # 只核验表是否存在
 *
 * 幂等：全部 CREATE TABLE IF NOT EXISTS，可重复执行。
 * DDL 与 sql/2026_11_13_asset_interactions.sql 保持一致（该文件仅供人工查阅）。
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
            echo "用法: php scripts/asset_interactions_migrate.php [--yes] [--check]\n";
            exit(0);
        default:
            echo "未知参数: {$arg}\n";
            exit(1);
    }
}

const ASSET_INTERACTIONS_DDL = [
    'asset_likes' => <<<'SQL'
CREATE TABLE IF NOT EXISTS `asset_likes` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_id`   BIGINT NOT NULL,
  `user_id`    INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_asset_user` (`asset_id`,`user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材点赞'
SQL,
    'asset_favorites' => <<<'SQL'
CREATE TABLE IF NOT EXISTS `asset_favorites` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_id`   BIGINT NOT NULL,
  `user_id`    INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_asset_user` (`asset_id`,`user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材收藏'
SQL,
    'asset_comments' => <<<'SQL'
CREATE TABLE IF NOT EXISTS `asset_comments` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_id`   BIGINT NOT NULL,
  `user_id`    INT UNSIGNED NOT NULL,
  `content`    VARCHAR(500) NOT NULL,
  `status`     ENUM('pending','approved','deleted') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_asset_status` (`asset_id`,`status`),
  KEY `idx_status_created` (`status`,`created_at`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材评论（默认先审后显）'
SQL,
];

$pdo = db();

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

if ($doCheck) {
    foreach (array_keys(ASSET_INTERACTIONS_DDL) as $table) {
        echo (table_exists($pdo, $table) ? '[ok]   ' : '[miss] ') . $table . "\n";
    }
    exit(0);
}

foreach (ASSET_INTERACTIONS_DDL as $table => $ddl) {
    $exists = table_exists($pdo, $table);
    if (!$doExecute) {
        echo ($exists ? '[skip] ' : '[plan] ') . $table . ($exists ? ' 已存在' : ' 待创建') . "\n";
        continue;
    }
    if ($exists) {
        echo "[skip] {$table} 已存在\n";
        continue;
    }
    $pdo->exec($ddl);
    echo (table_exists($pdo, $table) ? "[ok]   {$table}\n" : "[fail] {$table}\n");
}
