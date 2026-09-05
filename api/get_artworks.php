<?php
require __DIR__ . '/config.php';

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

$baseCols   = 'SELECT id, title, description, content, image_url, file_url, category, ai_style, ai_tags, is_ai, status, sort_order, created_at';
$tagsSupported = true;
$sql        = 'SELECT id, title, description, content, image_url, file_url, category, ai_style, ai_tags, tags, is_ai, status, sort_order, created_at FROM artworks';
$conditions = [];
$params     = [];

$conditions[] = match ($status) {
    ''      => "status = 'published'",
    default => 'status = ?',
};
if ($status !== '') {
    $params[] = $status;
}

if ($search !== '') {
    $conditions[] = '(title LIKE ? OR description LIKE ?)';
    array_push($params, "%$search%", "%$search%");
}

if ($category !== '') {
    $conditions[] = 'category = ?';
    $params[] = $category;
}

if ($conditions !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY sort_order ASC, created_at DESC';

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $works = $stmt->fetchAll();
} catch (\Throwable $e) {
    // 旧库无 tags 列：降级为不含 tags 的查询
    $tagsSupported = false;
    $sql = $baseCols . ' FROM artworks';
    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY sort_order ASC, created_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $works = $stmt->fetchAll();
    foreach ($works as &$w) {
        $w['tags'] = [];
    }
    unset($w);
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
