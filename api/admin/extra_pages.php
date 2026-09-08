<?php
/**
 * api/admin/extra_pages.php - 小小众小页面卡片管理接口
 *
 * 权限：
 *   GET    → require_backend()    （超级管理员 / 管理员 / 观察者均可查看）
 *   POST   → require_admin() + verify_csrf()（新增）
 *   PUT    → require_admin() + verify_csrf()（修改）
 *   PATCH  → require_admin() + verify_csrf（状态切换）
 *   DELETE → require_admin() + verify_csrf()（删除）
 */
require __DIR__ . '/../config.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

// 幂等建表（与迁移脚本保持一致，确保新环境可直接使用）
$pdo->exec("CREATE TABLE IF NOT EXISTS extra_pages (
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

// 幂等升级：icon 列加宽以容纳上传图片 URL（兼容已按旧版建表的库）
function ensure_extra_pages_icon_width(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo = db();
        $stmt = $pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'extra_pages' AND COLUMN_NAME = 'icon'");
        $len = $stmt ? (int)$stmt->fetchColumn() : 0;
        if ($len > 0 && $len < 500) {
            $pdo->exec("ALTER TABLE extra_pages MODIFY COLUMN `icon` VARCHAR(500) NOT NULL DEFAULT '🔗'");
        }
    } catch (Throwable $e) {
        // 静默降级
    }
}
ensure_extra_pages_icon_width();

// 前台读取接口：/api/admin/extra_pages.php?action=list_public
function list_public(PDO $pdo): void {
    $stmt = $pdo->query("SELECT `key`, name, icon, description, url, link_type, sort_order
                          FROM extra_pages
                          WHERE is_active = 1
                          ORDER BY sort_order DESC, id ASC");
    $items = $stmt->fetchAll();
    json_out(['ok' => true, 'items' => $items]);
}

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';
    if ($action === 'list_public') {
        list_public($pdo);
        return;
    }

    require_backend();

    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, `key`, name, icon, description, url, link_type, is_active, sort_order, created_at, updated_at FROM extra_pages WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            json_out(['ok' => false, 'msg' => '小页面不存在'], 404);
        }
        json_out(['ok' => true, 'item' => $row]);
    }

    $page   = max(1, (int)($_GET['page'] ?? 1));
    $q      = trim($_GET['q'] ?? '');
    $status = $_GET['status'] ?? '';

    $baseSql    = 'SELECT id, `key`, name, icon, description, url, link_type, is_active, sort_order, created_at, updated_at FROM extra_pages';
    $conditions = [];
    $params     = [];

    if ($q !== '') {
        $conditions[] = '(`key` LIKE ? OR name LIKE ? OR description LIKE ? OR url LIKE ?)';
        $kw = '%' . $q . '%';
        $params[] = $kw;
        $params[] = $kw;
        $params[] = $kw;
        $params[] = $kw;
    }
    if ($status === 'active') {
        $conditions[] = 'is_active = 1';
    } elseif ($status === 'inactive') {
        $conditions[] = 'is_active = 0';
    }

    if (!empty($conditions)) {
        $baseSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $baseSql .= ' ORDER BY sort_order DESC, id ASC';

    $result = db_paginate($baseSql, $params, $page, 15);
    json_out([
        'ok'          => true,
        'items'       => $result['rows'],
        'total'       => $result['total'],
        'page'        => $result['page'],
        'per_page'    => $result['per_page'],
        'total_pages' => $result['total_pages'],
    ]);
}

function validate_extra_page_input(array $data, ?int $excludeId, PDO $pdo): array {
    $key         = trim($data['key'] ?? '');
    $name        = trim($data['name'] ?? '');
    $icon        = trim($data['icon'] ?? '🔗');
    $description = trim($data['description'] ?? '');
    $url         = trim($data['url'] ?? '');
    $linkType    = ($data['link_type'] ?? '') === 'external' ? 'external' : 'internal';
    $isActive    = isset($data['is_active']) ? (int)$data['is_active'] : 1;
    $sortOrder   = (int)($data['sort_order'] ?? 0);

    if ($key === '') {
        json_out(['ok' => false, 'msg' => '唯一标识不能为空'], 400);
    }
    if (!preg_match('/^[a-z0-9_-]+$/', $key)) {
        json_out(['ok' => false, 'msg' => '唯一标识仅支持小写字母、数字、下划线、中横线'], 400);
    }
    if (mb_strlen($key) > 32) {
        json_out(['ok' => false, 'msg' => '唯一标识不能超过32个字符'], 400);
    }
    if ($name === '') {
        json_out(['ok' => false, 'msg' => '名称不能为空'], 400);
    }
    if (mb_strlen($name) > 50) {
        json_out(['ok' => false, 'msg' => '名称不能超过50个字符'], 400);
    }
    if (mb_strlen($icon) > 500) {
        json_out(['ok' => false, 'msg' => '图标内容不能超过500个字符'], 400);
    }
    if (mb_strlen($description) > 120) {
        json_out(['ok' => false, 'msg' => '简介不能超过120个字符'], 400);
    }
    if ($url === '') {
        json_out(['ok' => false, 'msg' => '跳转地址不能为空'], 400);
    }
    if (mb_strlen($url) > 500) {
        json_out(['ok' => false, 'msg' => '跳转地址不能超过500个字符'], 400);
    }
    if ($linkType === 'external') {
        if (!preg_match('/^https?:\/\//i', $url)) {
            json_out(['ok' => false, 'msg' => '外部链接请以 http:// 或 https:// 开头'], 400);
        }
    } else {
        if (!str_starts_with($url, '/')) {
            json_out(['ok' => false, 'msg' => '内部路由请以 / 开头'], 400);
        }
    }
    if ($isActive !== 0 && $isActive !== 1) {
        $isActive = 1;
    }

    // key 唯一（修改时排除自身）
    $sql = 'SELECT COUNT(*) FROM extra_pages WHERE `key` = ?';
    $p   = [$key];
    if ($excludeId) {
        $sql .= ' AND id <> ?';
        $p[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    if ((int)$stmt->fetchColumn() > 0) {
        json_out(['ok' => false, 'msg' => '唯一标识已存在，请更换'], 409);
    }

    return [$key, $name, $icon, $description, $url, $linkType, $isActive, $sortOrder];
}

if ($method === 'POST') {
    require_admin();
    verify_csrf();
    $data = get_post();
    [$key, $name, $icon, $description, $url, $linkType, $isActive, $sortOrder] = validate_extra_page_input($data, null, $pdo);
    $stmt = $pdo->prepare('INSERT INTO extra_pages (`key`, name, icon, description, url, link_type, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$key, $name, $icon, $description, $url, $linkType, $isActive, $sortOrder]);
    $id = (int)$pdo->lastInsertId();
    admin_log('save_extra_page', json_encode(['id' => $id, 'key' => $key, 'name' => $name]));
    json_out(['ok' => true, 'id' => $id, 'msg' => '小页面已创建']);
}

elseif ($method === 'PATCH') {
    require_admin();
    verify_csrf();
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    $isActive = isset($data['is_active']) ? (int)$data['is_active'] : -1;
    if ($id <= 0) {
        json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    }
    if ($isActive !== 0 && $isActive !== 1) {
        json_out(['ok' => false, 'msg' => '状态无效'], 400);
    }
    $stmt = $pdo->prepare('UPDATE extra_pages SET is_active = ? WHERE id = ?');
    $stmt->execute([$isActive, $id]);
    admin_log('toggle_extra_page', json_encode(['id' => $id, 'is_active' => $isActive]));
    json_out(['ok' => true, 'msg' => '状态已更新']);
}

elseif ($method === 'PUT') {
    require_admin();
    verify_csrf();
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) {
        json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    }
    [$key, $name, $icon, $description, $url, $linkType, $isActive, $sortOrder] = validate_extra_page_input($data, $id, $pdo);
    $stmt = $pdo->prepare('UPDATE extra_pages SET `key`=?, name=?, icon=?, description=?, url=?, link_type=?, is_active=?, sort_order=? WHERE id=?');
    $stmt->execute([$key, $name, $icon, $description, $url, $linkType, $isActive, $sortOrder, $id]);
    admin_log('update_extra_page', json_encode(['id' => $id, 'key' => $key, 'name' => $name]));
    json_out(['ok' => true, 'msg' => '小页面已更新']);
}

elseif ($method === 'DELETE') {
    require_admin();
    verify_csrf();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    }
    $stmt = $pdo->prepare('DELETE FROM extra_pages WHERE id = ?');
    $stmt->execute([$id]);
    admin_log('delete_extra_page', json_encode(['id' => $id]));
    json_out(['ok' => true, 'msg' => '小页面已删除']);
}

else {
    json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
}
