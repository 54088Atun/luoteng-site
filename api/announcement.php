<?php
require_once __DIR__ . '/config.php';

// 自动建表（新表含统计列；旧表由 ensureStatsColumns 惰性补齐）
try {
    $db = db();
    $db->exec("CREATE TABLE IF NOT EXISTS announcements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        content TEXT NOT NULL,
        is_active TINYINT DEFAULT 1,
        view_count INT NOT NULL DEFAULT 0,
        close_count INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {
    json_out(['success' => false, 'message' => '数据库初始化失败: ' . $e->getMessage()], 500);
}

// A-06：幂等补齐统计列（旧表升级用）
function ensureStatsColumns(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo = db();
        foreach (['view_count INT NOT NULL DEFAULT 0', 'close_count INT NOT NULL DEFAULT 0'] as $colDef) {
            $col = explode(' ', $colDef)[0];
            $stmt = $pdo->query("SHOW COLUMNS FROM announcements LIKE '{$col}'");
            if ($stmt->fetch() === false) {
                $pdo->exec("ALTER TABLE announcements ADD COLUMN {$colDef}");
            }
        }
    } catch (Exception $e) {
        // 静默降级，不影响公告主流程
    }
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

// GET 无参数 — 公开，获取当前激活公告
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === '') {
    $db = db();
    $stmt = $db->query("SELECT id, title, content, created_at FROM announcements WHERE is_active = 1 ORDER BY created_at DESC");
    $data = $stmt->fetchAll();
    json_out(['success' => true, 'data' => $data]);
}

// GET ?action=track — 公开埋点（A-06）：展示 / 关闭计数，带限流
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'track') {
    ratelimit('ann_track', 30, 60);
    $id = (int)($_GET['id'] ?? 0);
    $type = $_GET['type'] ?? '';
    if ($id <= 0 || !in_array($type, ['view', 'close'], true)) {
        json_out(['success' => false, 'message' => '参数无效'], 400);
    }
    ensureStatsColumns();
    $db = db();
    $col = $type === 'close' ? 'close_count' : 'view_count';
    $db->prepare("UPDATE announcements SET {$col} = {$col} + 1 WHERE id = ?")->execute([$id]);
    json_out(['success' => true, 'message' => 'ok']);
}

// GET ?action=all — 后台用户（含观察者），获取全部公告
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'all') {
    require_backend();
    ensureStatsColumns();
    $db = db();
    $stmt = $db->query("SELECT * FROM announcements ORDER BY created_at DESC");
    $data = $stmt->fetchAll();
    json_out(['success' => true, 'data' => $data]);
}

// POST — 管理员，添加公告
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    $input = get_post();
    $title = trim($input['title'] ?? '');
    $content = trim($input['content'] ?? '');

    if (empty($title) || empty($content)) {
        json_out(['success' => false, 'message' => '标题和内容不能为空'], 400);
    }

    $db = db();
    $stmt = $db->prepare("INSERT INTO announcements (title, content) VALUES (?, ?)");
    $stmt->execute([$title, $content]);
    json_out(['success' => true, 'message' => '公告已发布', 'id' => (int)$db->lastInsertId()]);
}

// PUT — 管理员，更新公告
if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    require_admin();
    $input = get_post();
    $id = intval($input['id'] ?? 0);
    if ($id <= 0) {
        json_out(['success' => false, 'message' => '无效的ID'], 400);
    }

    $fields = [];
    $params = [];

    if (isset($input['title'])) {
        $fields[] = "title = ?";
        $params[] = trim($input['title']);
    }
    if (isset($input['content'])) {
        $fields[] = "content = ?";
        $params[] = trim($input['content']);
    }
    if (isset($input['is_active'])) {
        $fields[] = "is_active = ?";
        $params[] = intval($input['is_active']);
    }

    if (empty($fields)) {
        json_out(['success' => false, 'message' => '没有需要更新的字段'], 400);
    }

    $params[] = $id;
    $db = db();
    $stmt = $db->prepare("UPDATE announcements SET " . implode(', ', $fields) . " WHERE id = ?");
    $stmt->execute($params);
    json_out(['success' => true, 'message' => '公告已更新']);
}

// DELETE — 管理员，删除公告
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    require_admin();
    verify_csrf();
    $input = get_post();
    $id = intval($input['id'] ?? 0);
    if ($id <= 0) {
        json_out(['success' => false, 'message' => '无效的ID'], 400);
    }

    $db = db();
    $stmt = $db->prepare("DELETE FROM announcements WHERE id = ?");
    $stmt->execute([$id]);
    json_out(['success' => true, 'message' => '公告已删除']);
}

// 未匹配到有效路由
json_out(['success' => false, 'message' => '无效的请求'], 400);
