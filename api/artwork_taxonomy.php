<?php
/**
 * 作品分类/标签公开接口（A-03）
 * GET /api/artwork_taxonomy.php
 * 返回分类列表与标签云，供前台筛选使用。
 */
require __DIR__ . '/config.php';

$pdo = db();

// 分类（复用后台管理文件，含默认值）
$categoriesFile = __DIR__ . '/../artwork_categories.json';
$categories = [];
if (file_exists($categoriesFile)) {
    $data = json_decode(file_get_contents($categoriesFile), true);
    if (is_array($data)) {
        foreach ($data as $cat) {
            $categories[] = is_array($cat) ? ($cat['name'] ?? '') : (string)$cat;
        }
    }
}
$categories = array_values(array_filter(array_map('strval', $categories)));
if ($categories === []) {
    $categories = ['插画', '设计', '漫画', '其他'];
}

// 标签云：聚合已发布作品 tags JSON 列
$tags = [];
try {
    $stmt = $pdo->query("SELECT tags FROM artworks WHERE status = 'published' AND tags IS NOT NULL AND tags != ''");
    $counts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $raw) {
        $arr = json_decode($raw, true);
        if (!is_array($arr)) continue;
        foreach ($arr as $t) {
            $t = trim((string)$t);
            if ($t === '') continue;
            $counts[$t] = ($counts[$t] ?? 0) + 1;
        }
    }
    arsort($counts);
    foreach ($counts as $name => $count) {
        $tags[] = ['name' => $name, 'count' => $count];
    }
} catch (\Exception $e) {
    // tags 列可能尚不存在，静默返回空标签
    $tags = [];
}

json_success([
    'categories' => $categories,
    'tags'       => $tags,
]);
