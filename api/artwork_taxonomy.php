<?php
/**
 * 作品分类/标签公开接口（A-03）
 * GET /api/artwork_taxonomy.php
 * 返回分类列表与标签列表，供前台筛选与投稿页使用。
 *
 * 数据来源与后台「分类 / 标签管理」完全一致：
 *   - 分类：artwork_categories.json（后台可增删改）
 *   - 标签：artwork_tags.json（规范池）∪ 作品上实际出现过的标签
 * 这样投稿页的可选项与后台管理项不会再出现两套词表。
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

// 标签：规范池 ∪ 已发布作品实际使用（与后台 merged_tags 同口径）
$tagsFile = __DIR__ . '/../artwork_tags.json';
$pool = [];
if (file_exists($tagsFile)) {
    $raw = json_decode((string)file_get_contents($tagsFile), true);
    if (is_array($raw)) {
        foreach ($raw as $item) {
            $name = trim((string)(is_array($item) ? ($item['name'] ?? '') : $item));
            if ($name !== '' && !in_array($name, $pool, true)) $pool[] = $name;
        }
    }
}

$counts = [];
try {
    $stmt = $pdo->query("SELECT tags FROM artworks WHERE status = 'published' AND tags IS NOT NULL AND tags != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $raw) {
        $arr = json_decode((string)$raw, true);
        if (!is_array($arr)) continue;
        foreach ($arr as $t) {
            $t = trim((string)$t);
            if ($t === '') continue;
            $counts[$t] = ($counts[$t] ?? 0) + 1;
        }
    }
} catch (\Throwable $e) {
    // tags 列可能尚不存在，静默返回空标签
    $counts = [];
}

$tags = [];
$seen = [];
foreach ($pool as $name) {
    $seen[$name] = true;
    $tags[] = ['name' => $name, 'count' => (int)($counts[$name] ?? 0), 'in_pool' => true];
}
foreach ($counts as $name => $c) {
    if (isset($seen[$name])) continue;
    $tags[] = ['name' => (string)$name, 'count' => (int)$c, 'in_pool' => false];
}
usort($tags, function (array $a, array $b): int {
    if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
    if ($a['in_pool'] !== $b['in_pool']) return $a['in_pool'] ? -1 : 1;
    return strcmp($a['name'], $b['name']);
});

json_success([
    'categories' => $categories,
    // 兼容旧字段：纯标签名数组，供只需名称的调用方使用
    'tags'       => $tags,
    'tag_names'  => array_column($tags, 'name'),
]);
