<?php
require_once __DIR__ . '/config.php';

// 自动建表（幂等）
try {
    $db = db();
    $db->exec("CREATE TABLE IF NOT EXISTS changelog (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        version VARCHAR(20) NOT NULL DEFAULT '' COMMENT '版本号',
        title VARCHAR(100) NOT NULL COMMENT '更新标题',
        content TEXT NOT NULL COMMENT '更新明细（多行）',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {
    json_out(['success' => false, 'message' => '数据库初始化失败'], 500);
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

// GET 无参数 — 公开，获取全部激活的更新日志（时间倒序）
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === '') {
    $db = db();
    $stmt = $db->query("SELECT id, version, title, content, created_at FROM changelog WHERE is_active = 1 ORDER BY created_at DESC");
    $data = $stmt->fetchAll();
    json_out(['success' => true, 'data' => $data]);
}

// POST — 管理员，新增更新日志
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    $input = get_post();
    $version = trim($input['version'] ?? '');
    $title = trim($input['title'] ?? '');
    $content = trim($input['content'] ?? '');
    if (empty($title) || empty($content)) {
        json_out(['success' => false, 'message' => '标题和内容不能为空'], 400);
    }
    $db = db();
    $stmt = $db->prepare("INSERT INTO changelog (version, title, content) VALUES (?, ?, ?)");
    $stmt->execute([$version, $title, $content]);
    json_out(['success' => true, 'message' => '更新日志已发布', 'id' => (int)$db->lastInsertId()]);
}

// DELETE — 管理员，删除/下架更新日志
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    require_admin();
    verify_csrf();
    $input = get_post();
    $id = intval($input['id'] ?? 0);
    if ($id <= 0) {
        json_out(['success' => false, 'message' => '无效的ID'], 400);
    }
    $db = db();
    $stmt = $db->prepare("UPDATE changelog SET is_active = 0 WHERE id = ?");
    $stmt->execute([$id]);
    json_out(['success' => true, 'message' => '更新日志已下架']);
}

json_out(['success' => false, 'message' => '无效的请求'], 400);
