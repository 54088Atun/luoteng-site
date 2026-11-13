<?php
/**
 * 素材投稿表迁移（W4）
 *
 * 用法（在站点根目录执行）：
 *   php scripts/asset_submissions_migrate.php           # 预览
 *   php scripts/asset_submissions_migrate.php --yes     # 正式执行
 *   php scripts/asset_submissions_migrate.php --check   # 只核验表是否已存在
 *
 * 幂等：CREATE TABLE IF NOT EXISTS + INSERT ... ON DUPLICATE KEY UPDATE。
 * DDL 与 sql/2026_11_13_asset_submissions.sql 保持一致（该文件仅供人工查阅）。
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
            echo "用法: php scripts/asset_submissions_migrate.php [--yes] [--check]\n";
            exit(0);
        default:
            echo "未知参数: {$arg}\n";
            exit(1);
    }
}

const ASSET_SUBMISSIONS_DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS `asset_submissions` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED    NOT NULL COMMENT '投稿人（users.id）',
  `title`        VARCHAR(120)    NOT NULL COMMENT '素材标题',
  `description`  VARCHAR(500)    DEFAULT NULL COMMENT '补充说明',
  `kind`         ENUM('photo','illustration','icon','texture','other') NOT NULL DEFAULT 'photo' COMMENT '素材类型',
  `license_code` VARCHAR(32)     NOT NULL COMMENT '投稿人声明的许可（licenses.code）',
  `author`       VARCHAR(128)    NOT NULL COMMENT '作者/权利人署名',
  `source_url`   VARCHAR(255)    DEFAULT NULL COMMENT '原始来源页（可选）',
  `file_path`    VARCHAR(255)    NOT NULL COMMENT '相对站点根的文件路径',
  `width`        INT             DEFAULT NULL COMMENT '宽度（px）',
  `height`       INT             DEFAULT NULL COMMENT '高度（px）',
  `bytes`        INT             DEFAULT NULL COMMENT '字节数',
  `mime`         VARCHAR(48)     DEFAULT NULL COMMENT 'MIME 类型',
  `status`       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' COMMENT '审核状态',
  `review_note`  VARCHAR(300)    DEFAULT NULL COMMENT '审核意见（驳回时展示给投稿人）',
  `reviewer_id`  INT UNSIGNED    DEFAULT NULL COMMENT '审核人（users.id）',
  `reviewed_at`  DATETIME        DEFAULT NULL COMMENT '审核时间',
  `asset_id`     BIGINT          DEFAULT NULL COMMENT '通过后生成的 assets.id',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_status_created` (`status`,`created_at`),
  KEY `idx_asset` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材投稿（先审后入素材库）'
SQL;

const USER_SUBMISSION_SOURCE_SQL = <<<'SQL'
INSERT INTO `sources`
  (`code`,`name`,`homepage`,`api_base`,`default_license`,`tier`,`rate_per_sec`,`ua_required`,`tos_snapshot`,`enabled`,`note`)
VALUES
  ('user_submission','本站用户投稿','/assets/submit',NULL,'cc0',3,0.00,0,NULL,0,'用户投稿审核通过后入库；许可以投稿人声明为准')
ON DUPLICATE KEY UPDATE
  `name`            = VALUES(`name`),
  `homepage`        = VALUES(`homepage`),
  `default_license` = VALUES(`default_license`),
  `tier`            = VALUES(`tier`),
  `enabled`         = VALUES(`enabled`),
  `note`            = VALUES(`note`)
SQL;

$pdo = db();

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function source_exists(PDO $pdo, string $code): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM sources WHERE code = ?');
    $stmt->execute([$code]);
    return (int)$stmt->fetchColumn() > 0;
}

if ($doCheck) {
    echo (table_exists($pdo, 'asset_submissions') ? '[ok]   ' : '[miss] ') . "asset_submissions\n";
    echo (source_exists($pdo, 'user_submission') ? '[ok]   ' : '[miss] ') . "sources.user_submission\n";
    exit(0);
}

$exists = table_exists($pdo, 'asset_submissions');
if (!$doExecute) {
    echo ($exists ? '[skip] ' : '[plan] ') . "asset_submissions\n";
    echo (source_exists($pdo, 'user_submission') ? '[skip] ' : '[plan] ') . "sources.user_submission\n";
    exit(0);
}

if (!$exists) {
    $pdo->exec(ASSET_SUBMISSIONS_DDL);
}
echo (table_exists($pdo, 'asset_submissions') ? '[ok]   ' : '[fail] ') . "asset_submissions\n";

$pdo->exec(USER_SUBMISSION_SOURCE_SQL);
echo (source_exists($pdo, 'user_submission') ? '[ok]   ' : '[fail] ') . "sources.user_submission\n";
