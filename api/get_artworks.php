<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 幂等补齐 author_id / 审核相关表（点赞收藏查询可安全降级）

$search   = $_GET['search'] ?? '';
$status   = $_GET['status'] ?? '';
$category = $_GET['category'] ?? '';
$tag      = $_GET['tag'] ?? '';

// Redis 缓存命中直接返回
$cacheKey = 'artworks:' . ($status ?: 'published') . ':' . ($search ?: '_all')
    . ':cat-' . ($category ?: '_') . ':tag-' . ($tag ?: '_');
$cached   = cache_get($cacheKey);
if ($cached !== null) {
    json_out(data: $cached);
}

$pdo = db();

// 主查询（含作者：用户投稿并入画廊可标记来源；旧库降级分支在 catch 中）
$likesSub = "SELECT COUNT(*) FROM likes lk WHERE lk.target_type = 'artwork' AND lk.target_id = a.id";
$favsSub = "SELECT COUNT(*) FROM favorites fv WHERE fv.target_type = 'artwork' AND fv.target_id = a.id";
$colsWithAuthor = "SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.ai_style, a.ai_tags, a.tags, a.is_ai, a.status, a.sort_order, a.created_at, a.author_id, u.nickname AS author_name, u.username AS author_username, u.avatar AS author_avatar,
    ($likesSub) AS like_count,
    ($favsSub) AS favorite_count
    FROM artworks a LEFT JOIN users u ON u.id = a.author_id";
$colsFallback  = 'SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.ai_style, a.ai_tags, a.is_ai, a.status, a.sort_order, a.created_at, a.author_id, u.nickname AS author_name FROM artworks a LEFT JOIN users u ON u.id = a.author_id';
$sql = $colsWithAuthor;
$conditions = [];
$params     = [];

$conditions[] = match ($status) {
    ''      => "a.status = 'published'",
    default => 'a.status = ?',
};
if ($status !== '') {
    $params[] = $status;
}

if ($search !== '') {
    $conditions[] = '(a.title LIKE ? OR a.description LIKE ?)';
    array_push($params, "%$search%", "%$search%");
}

if ($category !== '') {
    $conditions[] = 'a.category = ?';
    $params[] = $category;
}

if ($conditions !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY a.sort_order ASC, a.created_at DESC';

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $works = $stmt->fetchAll();
} catch (\Throwable $e) {
    // 旧库无 tags 列：降级为不含 tags 的查询（author 字段保留于语句中，author_id 列缺失时再降级）
    $sql = $colsFallback;
    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY a.sort_order ASC, a.created_at DESC';
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $works = $stmt->fetchAll();
    } catch (\Throwable $e2) {
        // 投稿模块未初始化（无 author_id 列）：纯基础查询
        $sql = 'SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.ai_style, a.ai_tags, a.is_ai, a.status, a.sort_order, a.created_at FROM artworks a';
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY a.sort_order ASC, a.created_at DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $works = $stmt->fetchAll();
        foreach ($works as &$w) {
            $w['tags'] = [];
            $w['author_id'] = null;
            $w['author_name'] = null;
        }
        unset($w);
        $tagsSupported = false;
    }
}

if ($works !== []) {
    $ids          = array_column($works, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("SELECT artwork_id, image_url, sort_order FROM artwork_images WHERE artwork_id IN ($placeholders) ORDER BY artwork_id, sort_order ASC");
    $stmt->execute($ids);
    $allImages = $stmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT artwork_id, COUNT(*) AS comment_count FROM comments WHERE artwork_id IN ($placeholders) GROUP BY artwork_id");
    $stmt->execute($ids);
    $commentCounts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    foreach ($works as &$work) {
        $work['images']        = $allImages[$work['id']] ?? [];
        $work['comment_count'] = (int)($commentCounts[$work['id']] ?? 0);
        // tags 列：JSON 数组字符串 → 数组；兼容旧数据为空
        $tagList = [];
        if (!empty($work['tags'])) {
            $decoded = json_decode($work['tags'], true);
            if (is_array($decoded)) {
                $tagList = array_values(array_filter(array_map('strval', $decoded)));
            }
        }
        $work['tags'] = $tagList;
        $work['is_user'] = !empty($work['author_id']);
    }
    unset($work);
}

// 标签筛选在 PHP 侧做（tags 为 JSON 文本，避免跨版本 SQL 函数差异）
if ($tag !== '') {
    $works = array_values(array_filter($works, function ($w) use ($tag) {
        return in_array($tag, $w['tags'] ?? [], true);
    }));
}

$result = ['ok' => true, 'artworks' => $works];
cache_set($cacheKey, $result, ttl: 300);
json_out(data: $result);
