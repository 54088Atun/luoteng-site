<?php
/**
 * api/extra_pages.php - 前台小页面卡片列表（公开）
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 幂等补齐 extra_pages.author_id 等列

$db = db();

// 幂等建表
$db->exec("CREATE TABLE IF NOT EXISTS extra_pages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key` VARCHAR(32) NOT NULL,
  name VARCHAR(50) NOT NULL,
  icon VARCHAR(500) NOT NULL DEFAULT '🔗',
  description VARCHAR(120) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL,
  link_type ENUM('internal','external') NOT NULL DEFAULT 'internal',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_key (`key`),
  KEY idx_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");

// 幂等升级：icon 列加宽以容纳上传图片 URL（与后台接口保持一致）
try {
    $stmt = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'extra_pages' AND COLUMN_NAME = 'icon'");
    $len = $stmt ? (int)$stmt->fetchColumn() : 0;
    if ($len > 0 && $len < 500) {
        $db->exec("ALTER TABLE extra_pages MODIFY COLUMN `icon` VARCHAR(500) NOT NULL DEFAULT '🔗'");
    }
} catch (Throwable $e) {
    // 静默降级
}

$stmt = $db->query("SELECT e.`key`, e.name, e.icon, e.description, e.url, e.link_type, e.sort_order,
                            e.author_id, u.nickname AS author_name, u.username AS author_username, u.avatar AS author_avatar
                     FROM extra_pages e
                     LEFT JOIN users u ON u.id = e.author_id
                     WHERE e.is_active = 1
                     ORDER BY e.sort_order DESC, e.id ASC");
$items = $stmt->fetchAll();

json_out(['ok' => true, 'items' => $items]);
