<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 幂等补齐 author_id / 点赞收藏相关表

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

// A-03：优先读取 tags 列；旧库无此列时降级为不含 tags 的查询。
// 附带作者信息（用户投稿标记）：author_id 列缺失（投稿模块未启用/旧库）时自动降级。
$baseCols = 'SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.ai_style, a.ai_tags, a.tags, a.is_ai, a.status, a.sort_order, a.created_at, a.author_id, u.nickname AS author_name, u.username AS author_username, u.avatar AS author_avatar FROM artworks a LEFT JOIN users u ON u.id = a.author_id';
$baseColsNoTags = 'SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.ai_style, a.ai_tags, a.is_ai, a.status, a.sort_order, a.created_at, a.author_id, u.nickname AS author_name, u.username AS author_username, u.avatar AS author_avatar FROM artworks a LEFT JOIN users u ON u.id = a.author_id';
$sql = $baseCols . ' WHERE a.id = ?';
if (!$isAdmin) {
    $sql .= " AND a.status = 'published'";
}
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $artwork = $stmt->fetch();
} catch (\Throwable $e) {
    // 场景1：旧库无 tags 列
    $sql = $baseColsNoTags . ' WHERE a.id = ?';
    if (!$isAdmin) {
        $sql .= " AND a.status = 'published'";
    }
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);
        $artwork = $stmt->fetch();
    } catch (\Throwable $e2) {
        // 场景2：投稿模块未初始化（无 author_id 列）→ 纯基础查询
        $sql = 'SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.ai_style, a.ai_tags, a.is_ai, a.status, a.sort_order, a.created_at FROM artworks a WHERE a.id = ?';
        if (!$isAdmin) {
            $sql .= " AND a.status = 'published'";
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);
        $artwork = $stmt->fetch();
        if ($artwork) {
            $artwork['author_id'] = null;
            $artwork['author_name'] = null;
            $artwork['author_username'] = null;
            $artwork['author_avatar'] = null;
        }
    }
    if ($artwork && !isset($artwork['tags'])) {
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
$artwork['is_user'] = !empty($artwork['author_id']);

$stmt = $pdo->prepare('SELECT id, image_url, sort_order FROM artwork_images WHERE artwork_id = ? ORDER BY sort_order ASC');
$stmt->execute([$id]);
$artwork['images'] = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM comments WHERE artwork_id = ?');
$stmt->execute([$id]);
$artwork['comment_count'] = (int)$stmt->fetchColumn();

// 点赞/收藏计数（联动 user_interactions 的键值表）
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM likes WHERE target_type='artwork' AND target_id = ?");
    $stmt->execute([(string)$id]);
    $artwork['like_count'] = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE target_type='artwork' AND target_id = ?");
    $stmt->execute([(string)$id]);
    $artwork['favorite_count'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) {
    $artwork['like_count'] = 0;
    $artwork['favorite_count'] = 0;
}
// 当前用户对该作品的点赞/收藏状态
$artwork['liked'] = false;
$artwork['favorited'] = false;
if (!empty($userId)) {
    try {
        $stmt = $pdo->prepare("SELECT 1 FROM likes WHERE target_type='artwork' AND target_id = ? AND user_id = ?");
        $stmt->execute([(string)$id, $userId]);
        $artwork['liked'] = (bool)$stmt->fetch();
        $stmt = $pdo->prepare("SELECT 1 FROM favorites WHERE target_type='artwork' AND target_id = ? AND user_id = ?");
        $stmt->execute([(string)$id, $userId]);
        $artwork['favorited'] = (bool)$stmt->fetch();
    } catch (Throwable $e) {
        // 表未就绪时忽略
    }
}

// 记录作品浏览（创新模块2：热度榜数据源；不影响主流程返回）
try {
    $viewStmt = $pdo->prepare('INSERT INTO artwork_views (artwork_id, user_id) VALUES (?, ?)');
    $viewStmt->execute([$id, $userId]);
} catch (Throwable $e) {
    // artwork_views 表未就绪时不阻塞浏览
}

json_out(data: ['ok' => true, 'artwork' => $artwork]);
