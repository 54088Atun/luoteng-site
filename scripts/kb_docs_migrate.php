<?php
/**
 * W7 · 知识库来源文档与切片表迁移
 *
 * 用法（站点根目录）：
 *   php scripts/kb_docs_migrate.php           # 预览
 *   php scripts/kb_docs_migrate.php --yes     # 执行
 *   php scripts/kb_docs_migrate.php --check   # 只核验
 *
 * 幂等：CREATE TABLE IF NOT EXISTS + 回填 ON DUPLICATE KEY UPDATE。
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
            echo "用法: php scripts/kb_docs_migrate.php [--yes] [--check]\n";
            exit(0);
        default:
            echo "未知参数: {$arg}\n";
            exit(1);
    }
}

const KB_DOCS_DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS `kb_docs` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entry_id`      BIGINT UNSIGNED DEFAULT NULL COMMENT '对应 kb_entries.id；批量导入的元数据可先为空',
  `doc_type`      ENUM('entry', 'paper', 'classic', 'dataset', 'tutorial') NOT NULL DEFAULT 'entry',
  `title`         VARCHAR(300) NOT NULL,
  `author`        VARCHAR(200) NOT NULL DEFAULT '',
  `publisher`     VARCHAR(120) NOT NULL DEFAULT '',
  `language`      VARCHAR(16)  NOT NULL DEFAULT 'zh',
  `license_code`  VARCHAR(30)  NOT NULL DEFAULT 'by',
  `license_url`   VARCHAR(255) NOT NULL DEFAULT '',
  `source_url`    VARCHAR(255) NOT NULL,
  `content`       LONGTEXT NOT NULL,
  `content_hash`  CHAR(64) NOT NULL DEFAULT '',
  `status`        ENUM('active', 'archived') NOT NULL DEFAULT 'active',
  `fetched_at`    DATETIME DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_entry_id` (`entry_id`),
  UNIQUE KEY `uk_source_url` (`source_url`(191)),
  KEY `idx_type_status` (`doc_type`, `status`),
  KEY `idx_license` (`license_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='知识库来源文档'
SQL;

const KB_CHUNKS_DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS `kb_chunks` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doc_id`     BIGINT UNSIGNED NOT NULL,
  `seq`        SMALLINT UNSIGNED NOT NULL,
  `heading`    VARCHAR(300) NOT NULL DEFAULT '',
  `anchor`     VARCHAR(40)  NOT NULL,
  `content`    MEDIUMTEXT NOT NULL,
  `char_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_doc_seq` (`doc_id`, `seq`),
  KEY `idx_doc` (`doc_id`),
  FULLTEXT KEY `ft_content` (`heading`, `content`) WITH PARSER ngram
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='知识库切片'
SQL;

const KB_DOCS_BACKFILL = <<<'SQL'
INSERT INTO `kb_docs`
  (`entry_id`, `doc_type`, `title`, `author`, `publisher`, `language`,
   `license_code`, `license_url`, `source_url`, `content`, `content_hash`, `status`, `fetched_at`)
SELECT
  k.`id`, 'entry', k.`title`, k.`author`, '陆筒分享', 'zh',
  k.`license_code`, '',
  CONCAT('https://luoteng.top/kb/', k.`id`),
  k.`content`, SHA2(k.`content`, 256), 'active', k.`created_at`
FROM `kb_entries` k
ON DUPLICATE KEY UPDATE
  `doc_type`     = VALUES(`doc_type`),
  `title`        = VALUES(`title`),
  `author`       = VALUES(`author`),
  `publisher`    = VALUES(`publisher`),
  `license_code` = VALUES(`license_code`),
  `content`      = VALUES(`content`),
  `content_hash` = VALUES(`content_hash`)
SQL;

$pdo = db();

$existsStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
);
$tableExists = static function (string $table) use ($existsStmt): bool {
    $existsStmt->execute([$table]);
    return (int)$existsStmt->fetchColumn() > 0;
};

$docsExists   = $tableExists('kb_docs');
$chunksExists = $tableExists('kb_chunks');
$entriesExists = $tableExists('kb_entries');

if ($doCheck) {
    echo 'kb_docs: ' . ($docsExists ? '存在' : '缺失') . "\n";
    echo 'kb_chunks: ' . ($chunksExists ? '存在' : '缺失') . "\n";
    if ($docsExists) {
        echo 'kb_docs 行数: ' . (int)$pdo->query('SELECT COUNT(*) FROM kb_docs')->fetchColumn() . "\n";
    }
    if ($chunksExists) {
        echo 'kb_chunks 行数: ' . (int)$pdo->query('SELECT COUNT(*) FROM kb_chunks')->fetchColumn() . "\n";
    }
    exit($docsExists && $chunksExists ? 0 : 1);
}

echo 'kb_docs: ' . ($docsExists ? '已存在，跳过建表' : '将创建') . "\n";
echo 'kb_chunks: ' . ($chunksExists ? '已存在，跳过建表' : '将创建') . "\n";
echo $entriesExists
    ? "将按 kb_entries 回填 kb_docs（不新增、不覆盖 status）\n"
    : "kb_entries 不存在，跳过回填（新库先建条目表）\n";

if (!$doExecute) {
    echo "预览模式：加 --yes 正式执行\n";
    exit(0);
}

try {
    $pdo->exec(KB_DOCS_DDL);
    $pdo->exec(KB_CHUNKS_DDL);
    $backfilled = $entriesExists ? $pdo->exec(KB_DOCS_BACKFILL) : 0;
    echo "建表完成；回填影响行数: {$backfilled}\n";
    echo 'kb_docs 现有: ' . (int)$pdo->query('SELECT COUNT(*) FROM kb_docs')->fetchColumn() . " 条\n";
} catch (Throwable $e) {
    echo '迁移失败：' . $e->getMessage() . "\n";
    exit(1);
}
