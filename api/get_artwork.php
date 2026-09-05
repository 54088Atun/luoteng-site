<?php
require __DIR__ . '/config.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    json_out(data: ['ok' => false, 'msg' => '作品ID无效'], code: 400);
}

$userId  = $_SESSION['user_id'] ?? null;
$isAdmin = match (true) {
    $userId === null => false,
    default          => (function () use ($pdo, $userId): bool {
        $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        return $user && in_array($user['role'], ['super_admin', 'admin']);
    })(),
};

// A-03：优先读取 tags 列；旧库无此列时降级为不含 tags 的查询
$sql = 'SELECT id, title, description, content, image_url, file_url, category, ai_style, ai_tags, tags, is_ai, status, sort_order, created_at FROM artworks WHERE id = ?';
if (!$isAdmin) {
    $sql .= " AND status = 'published'";
}
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $artwork = $stmt->fetch();
} catch (\Throwable $e) {
    $sql = 'SELECT id, title, description, content, image_url, file_url, category, ai_style, ai_tags, is_ai, status, sort_order, created_at FROM artworks WHERE id = ?';
    if (!$isAdmin) {
        $sql .= " AND status = 'published'";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $artwork = $stmt->fetch();
    if ($artwork) {
        $artwork['tags'] = null;
    }
}

if (!$artwork) {
    json_out(data: ['ok' => false, 'msg' => '作品不存在'], code: 404);
}

// tags JSON 列 → 数组（旧库无此列时 $artwork['tags'] 不存在，按空数组处理）
$tagList = [];
if (!empty($artwork['tags'])) {
    $decoded = json_decode($artwork['tags'], true);
    if (is_array($decoded)) {
        $tagList = array_values(array_filter(array_map('strval', $decoded)));
    }
}
$artwork['tags'] = $tagList;

$stmt = $pdo->prepare('SELECT id, image_url, sort_order FROM artwork_images WHERE artwork_id = ? ORDER BY sort_order ASC');
$stmt->execute([$id]);
$artwork['images'] = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM comments WHERE artwork_id = ?');
$stmt->execute([$id]);
$artwork['comment_count'] = (int)$stmt->fetchColumn();

// 记录作品浏览（创新模块2：热度榜数据源；不影响主流程返回）
try {
    $viewStmt = $pdo->prepare('INSERT INTO artwork_views (artwork_id, user_id) VALUES (?, ?)');
    $viewStmt->execute([$id, $userId]);
} catch (Throwable $e) {
    // artwork_views 表未就绪时不阻塞浏览
}

json_out(data: ['ok' => true, 'artwork' => $artwork]);
