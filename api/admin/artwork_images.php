<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user || !in_array($user['role'], ['super_admin', 'admin'])) {
    json_out(['ok' => false, 'msg' => '无权访问'], 403);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    // 添加图片
    verify_csrf();
    $data = get_post();
    $artworkId = (int)($data['artwork_id'] ?? 0);
    $imageUrl = trim($data['image_url'] ?? '');

    if ($artworkId <= 0 || empty($imageUrl)) {
        json_out(['ok' => false, 'msg' => '参数不完整'], 400);
    }

    // 验证作品存在
    $stmt = $pdo->prepare('SELECT id FROM artworks WHERE id = ?');
    $stmt->execute([$artworkId]);
    if (!$stmt->fetch()) {
        json_out(['ok' => false, 'msg' => '作品不存在'], 404);
    }

    $stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) FROM artwork_images WHERE artwork_id = ?');
    $stmt->execute([$artworkId]);
    $nextOrder = (int)$stmt->fetchColumn() + 1;

    $stmt = $pdo->prepare('INSERT INTO artwork_images (artwork_id, image_url, sort_order) VALUES (?, ?, ?)');
    $stmt->execute([$artworkId, $imageUrl, $nextOrder]);

    json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'sort_order' => $nextOrder, 'msg' => '图片已添加']);
}

elseif ($method === 'DELETE') {
    verify_csrf();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    }

    // 先查所属作品
    $stmt = $pdo->prepare('SELECT artwork_id, image_url FROM artwork_images WHERE id = ?');
    $stmt->execute([$id]);
    $img = $stmt->fetch();
    if (!$img) {
        json_out(['ok' => false, 'msg' => '图片不存在'], 404);
    }

    $stmt = $pdo->prepare('DELETE FROM artwork_images WHERE id = ?');
    $stmt->execute([$id]);

    // 尝试删除物理文件
    $physPath = __DIR__ . '/../../' . ltrim($img['image_url'], '/');
    if (file_exists($physPath)) {
        @unlink($physPath);
    }

    json_out(['ok' => true, 'msg' => '图片已删除']);
}

elseif ($method === 'GET') {
    $artworkId = (int)($_GET['artwork_id'] ?? 0);
    if ($artworkId <= 0) {
        json_out(['ok' => false, 'msg' => '作品ID无效'], 400);
    }
    $stmt = $pdo->prepare('SELECT id, image_url, sort_order FROM artwork_images WHERE artwork_id = ? ORDER BY sort_order ASC');
    $stmt->execute([$artworkId]);
    json_out(['ok' => true, 'images' => $stmt->fetchAll()]);
}

else {
    json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
}
