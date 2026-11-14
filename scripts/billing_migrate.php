<?php
/**
 * W10 · 会员 / 订单 / 订阅 / 兑换码表迁移
 *
 * 用法（在站点根目录执行）：
 *   php scripts/billing_migrate.php           # 预览
 *   php scripts/billing_migrate.php --yes     # 正式执行
 *   php scripts/billing_migrate.php --check   # 只核验四张表与套餐种子
 *
 * 幂等：CREATE TABLE IF NOT EXISTS + INSERT IGNORE，可重复执行；
 * 重跑不会覆盖后台改过的价格与额度（种子只在缺失时插入）。
 * DDL 与 sql/2026_11_14_billing.sql 保持一致（该文件仅供人工查阅与 mysql CLI 执行）。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/billing_lib.php';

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
            echo "用法: php scripts/billing_migrate.php [--yes] [--check]\n";
            exit(0);
        default:
            echo "未知参数: {$arg}\n";
            exit(1);
    }
}

const BILLING_TABLES = ['plans', 'orders', 'subscriptions', 'billing_redeem_codes'];

const BILLING_DDL = [
    <<<'SQL'
CREATE TABLE IF NOT EXISTS `plans` (
  `code`        VARCHAR(32)   NOT NULL COMMENT '套餐代码：free / creator / pro / team',
  `name`        VARCHAR(64)   NOT NULL,
  `tagline`     VARCHAR(128)  DEFAULT NULL COMMENT '一句话卖点',
  `price_month` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `price_year`  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `limits_json` JSON          NOT NULL COMMENT '{"export":{...},"agent_runs_per_day":20}',
  `is_public`   TINYINT(1)    NOT NULL DEFAULT 1 COMMENT '0 = 仅后台手动开通（B 端）',
  `enabled`     TINYINT(1)    NOT NULL DEFAULT 1,
  `sort_order`  INT           NOT NULL DEFAULT 0,
  `updated_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='订阅套餐'
SQL,
    <<<'SQL'
CREATE TABLE IF NOT EXISTS `orders` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no`    VARCHAR(32)     NOT NULL,
  `user_id`     INT UNSIGNED    NOT NULL,
  `plan_code`   VARCHAR(32)     NOT NULL,
  `cycle`       ENUM('month','year') NOT NULL,
  `amount`      DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `status`      ENUM('pending','paid','cancelled','refunded') NOT NULL DEFAULT 'pending',
  `source`      ENUM('manual','redeem','payment') NOT NULL DEFAULT 'manual',
  `pay_channel` VARCHAR(24)     DEFAULT NULL,
  `pay_no`      VARCHAR(64)     DEFAULT NULL,
  `paid_at`     DATETIME        DEFAULT NULL,
  `remark`      VARCHAR(255)    DEFAULT NULL,
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_user_time` (`user_id`,`created_at`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='会员订单'
SQL,
    <<<'SQL'
CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`       INT UNSIGNED    NOT NULL,
  `plan_code`     VARCHAR(32)     NOT NULL,
  `started_at`    DATETIME        NOT NULL,
  `expires_at`    DATETIME        NOT NULL,
  `status`        ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
  `source`        ENUM('manual','redeem','payment') NOT NULL DEFAULT 'manual',
  `last_order_id` BIGINT UNSIGNED DEFAULT NULL,
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user` (`user_id`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_plan` (`plan_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='用户订阅（一人一行，续费顺延）'
SQL,
    <<<'SQL'
CREATE TABLE IF NOT EXISTS `billing_redeem_codes` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(32)     NOT NULL,
  `plan_code`  VARCHAR(32)     NOT NULL,
  `months`     TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `max_uses`   INT UNSIGNED    NOT NULL DEFAULT 1,
  `used_count` INT UNSIGNED    NOT NULL DEFAULT 0,
  `expires_at` DATETIME        DEFAULT NULL COMMENT '兑换码本身的有效期',
  `note`       VARCHAR(100)    DEFAULT NULL,
  `created_by` INT UNSIGNED    DEFAULT NULL,
  `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_code` (`code`),
  KEY `idx_plan` (`plan_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='订阅兑换码'
SQL,
];

$pdo = db();

$missing = [];
foreach (BILLING_TABLES as $table) {
    // SHOW TABLES LIKE 不支持占位符，改查 information_schema
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    if ((int)$stmt->fetchColumn() === 0) $missing[] = $table;
}

if ($doCheck) {
    if ($missing) {
        echo '缺表：' . implode(', ', $missing) . "\n";
        exit(1);
    }
    $count = (int)$pdo->query('SELECT COUNT(*) FROM plans')->fetchColumn();
    echo "四张表已存在，plans 共 {$count} 条\n";
    exit($count >= 4 ? 0 : 1);
}

echo $missing ? ('将创建：' . implode(', ', $missing) . "\n") : "四张表已存在，跳过建表\n";
echo "套餐种子：INSERT IGNORE（已存在则保留后台改过的值）\n";

if (!$doExecute) {
    echo "预览模式：加 --yes 正式执行\n";
    exit(0);
}

try {
    foreach (BILLING_DDL as $ddl) {
        $pdo->exec($ddl);
    }
    echo "建表完成\n";
} catch (Throwable $e) {
    echo '建表失败：' . $e->getMessage() . "\n";
    exit(1);
}

$seed = $pdo->prepare(
    'INSERT IGNORE INTO plans (code, name, tagline, price_month, price_year, limits_json, is_public, sort_order)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$inserted = 0;
foreach (billing_fallback_plans() as $plan) {
    $seed->execute([
        $plan['code'],
        $plan['name'],
        $plan['tagline'],
        $plan['price_month'],
        $plan['price_year'],
        json_encode($plan['limits'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $plan['is_public'],
        $plan['sort_order'],
    ]);
    $inserted += $seed->rowCount();
}
echo "套餐种子写入 {$inserted} 条\n";

$count = (int)$pdo->query('SELECT COUNT(*) FROM plans')->fetchColumn();
echo "plans 共 {$count} 条\n";
exit($count >= 4 ? 0 : 1);
