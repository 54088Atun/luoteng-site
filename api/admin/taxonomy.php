<?php
/**
 * 作品分类管理（A-03）
 * GET    /api/admin/taxonomy.php?type=categories      分类列表（含使用计数）
 * GET    /api/admin/taxonomy.php?type=tags            标签列表（规范池 ∪ 作品实际使用）
 * POST   /api/admin/taxonomy.php                      新增/重命名/删除分类
 *   action: add | rename | delete
 * POST   /api/admin/taxonomy.php                      新增/重命名/删除标签
 *   action: add_tag | rename_tag | delete_tag
 */
require __DIR__ . '/../config.php';

$pdo = db();

$categoriesFile = __DIR__ . '/../../artwork_categories.json';
// 规范标签池：与分类同为一等公民，投稿页据此统一标签词表；
// 作品上实际出现的标签（历史数据/用户自建）会与之合并展示，不丢数据。
$tagsFile = __DIR__ . '/../../artwork_tags.json';

function defaultCategories(): array {
    return [
        ['name' => '插画', 'sort_order' => 0],
        ['name' => '设计', 'sort_order' => 1],
        ['name' => '漫画', 'sort_order' => 2],
        ['name' => '其他', 'sort_order' => 3],
    ];
}

function loadCategories(string $path): array {
    if (!file_exists($path)) {
        $defaults = defaultCategories();
        @file_put_contents($path, json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return $defaults;
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) {
        return defaultCategories();
    }
    return $data;
}

function saveCategories(string $path, array $data): void {
    $json = json_encode(array_values($data), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        json_error('分类数据序列化失败');
    }
    if (file_put_contents($path, $json, LOCK_EX) === false) {
        json_error('写入分类文件失败，请检查权限');
    }
}

/**
 * 确保 artworks.tags 列存在（幂等）。
 * 旧库无此列时自动补建，避免手工迁移。
 */
function ensureTagsColumn(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM artworks LIKE 'tags'");
        if ($stmt->fetch() === false) {
            $pdo->exec("ALTER TABLE artworks ADD COLUMN tags TEXT NULL AFTER category");
        }
    } catch (\Exception $e) {
        // 列已存在或无 DDL 权限时静默降级（标签功能不可用但不影响其他功能）
    }
}

/* ---------------- 规范标签池读写 ---------------- */

function loadTagPool(string $path): array {
    if (!file_exists($path)) return [];
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function saveTagPool(string $path, array $data): void {
    $json = json_encode(array_values($data), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) json_error('标签数据序列化失败');
    if (file_put_contents($path, $json, LOCK_EX) === false) json_error('写入标签文件失败，请检查权限');
}

/** 规范池内的标签名集合（顺序即池内顺序） */
function tag_pool_names(array $pool): array {
    $names = [];
    foreach ($pool as $item) {
        $name = trim((string)(is_array($item) ? ($item['name'] ?? '') : $item));
        if ($name !== '' && !in_array($name, $names, true)) $names[] = $name;
    }
    return $names;
}

/** 统计各标签在已发布作品中的出现次数 */
function tag_usage_counts(PDO $pdo): array {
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
        error_log('[taxonomy] tags 聚合失败: ' . $e->getMessage());
    }
    return $counts;
}

/**
 * 合并视图：规范池 ∪ 作品实际出现过的标签。
 * in_pool=true 表示该标签在规范池中（投稿页会展示）；false 表示仅历史数据里有，
 * 后台可据此决定是否纳入规范池，避免「后台看不到、投稿页也选不到」的割裂。
 */
function merged_tags(PDO $pdo, array $pool): array {
    $counts = tag_usage_counts($pdo);
    $out = [];
    $seen = [];
    foreach (tag_pool_names($pool) as $name) {
        $seen[$name] = true;
        $out[] = ['name' => $name, 'count' => (int)($counts[$name] ?? 0), 'in_pool' => true];
    }
    foreach ($counts as $name => $c) {
        if (isset($seen[$name])) continue;
        $seen[$name] = true;
        $out[] = ['name' => (string)$name, 'count' => (int)$c, 'in_pool' => false];
    }
    // 使用量大的在前，其次规范池优先，最后按名称，保证列表顺序稳定
    usort($out, function (array $a, array $b): int {
        if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
        if ($a['in_pool'] !== $b['in_pool']) return $a['in_pool'] ? -1 : 1;
        return strcmp($a['name'], $b['name']);
    });
    return $out;
}

/**
 * 批量改写作品标签：把旧名替换为新名（$to 为空则删除该标签）。
 * 返回被改动的作品数。
 */
function rewrite_artwork_tags(PDO $pdo, string $from, string $to): int {
    $affected = 0;
    try {
        $stmt = $pdo->query("SELECT id, tags FROM artworks WHERE tags IS NOT NULL AND tags != ''");
        $upd = $pdo->prepare('UPDATE artworks SET tags = ? WHERE id = ?');
        foreach ($stmt->fetchAll() as $row) {
            $arr = json_decode((string)$row['tags'], true);
            if (!is_array($arr)) continue;
            $next = [];
            $hit = false;
            foreach ($arr as $t) {
                $t = trim((string)$t);
                if ($t === '') continue;
                if ($t === $from) {
                    $hit = true;
                    if ($to !== '' && !in_array($to, $next, true)) $next[] = $to;
                    continue;
                }
                if (!in_array($t, $next, true)) $next[] = $t;
            }
            if (!$hit) continue;
            $upd->execute([json_encode(array_values($next), JSON_UNESCAPED_UNICODE), $row['id']]);
            $affected++;
        }
    } catch (\Throwable $e) {
        error_log('[taxonomy] 标签改写失败: ' . $e->getMessage());
    }
    return $affected;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_backend();
    $type = $_GET['type'] ?? 'categories';

    if ($type === 'tags') {
        ensureTagsColumn($pdo);
        json_success(['tags' => merged_tags($pdo, loadTagPool($tagsFile))]);
    }

    // 分类列表 + 每个分类的作品数
    $categories = loadCategories($categoriesFile);
    $usage = [];
    try {
        $stmt = $pdo->query("SELECT category, COUNT(*) AS c FROM artworks GROUP BY category");
        $usage = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (\Throwable $e) {
        error_log('[taxonomy] 分类计数失败: ' . $e->getMessage());
    }
    foreach ($categories as &$cat) {
        $cat['count'] = (int)($usage[$cat['name']] ?? 0);
    }
    unset($cat);
    json_success(['categories' => $categories]);
}

if ($method === 'POST') {
    require_admin();
    verify_csrf();
    $body = get_post();
    $action = $body['action'] ?? '';
    $categories = loadCategories($categoriesFile);

    if ($action === 'add') {
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') json_error('分类名称不能为空');
        if (mb_strlen($name, 'UTF-8') > 20) json_error('分类名称不能超过 20 个字符');
        foreach ($categories as $cat) {
            if ($cat['name'] === $name) json_error('分类已存在');
        }
        $maxOrder = 0;
        foreach ($categories as $cat) {
            $maxOrder = max($maxOrder, (int)($cat['sort_order'] ?? 0));
        }
        $categories[] = ['name' => $name, 'sort_order' => $maxOrder + 1];
        saveCategories($categoriesFile, $categories);
        admin_log('taxonomy_add_category', '新增分类：' . $name);
        json_success(['categories' => array_values($categories)], '分类已添加');
    }

    if ($action === 'rename') {
        $oldName = trim((string)($body['old_name'] ?? ''));
        $newName = trim((string)($body['new_name'] ?? ''));
        if ($oldName === '' || $newName === '') json_error('分类名称不能为空');
        if (mb_strlen($newName, 'UTF-8') > 20) json_error('分类名称不能超过 20 个字符');
        $found = false;
        foreach ($categories as $cat) {
            if ($cat['name'] === $newName && $cat['name'] !== $oldName) json_error('目标分类名已存在');
        }
        foreach ($categories as &$cat) {
            if ($cat['name'] === $oldName) {
                $cat['name'] = $newName;
                $found = true;
            }
        }
        unset($cat);
        if (!$found) json_error('原分类不存在');

        // 同步更新作品表中的分类名
        $stmt = $pdo->prepare('UPDATE artworks SET category = ? WHERE category = ?');
        $stmt->execute([$newName, $oldName]);
        cache_delete_prefix('artworks:');

        saveCategories($categoriesFile, $categories);
        admin_log('taxonomy_rename_category', $oldName . ' → ' . $newName);
        json_success(['categories' => array_values($categories)], '分类已重命名');
    }

    if ($action === 'delete') {
        $name = trim((string)($body['name'] ?? ''));
        $fallback = trim((string)($body['fallback'] ?? '其他'));
        if ($name === '') json_error('分类名称不能为空');

        $found = false;
        $kept = [];
        foreach ($categories as $cat) {
            if ($cat['name'] === $name) {
                $found = true;
            } else {
                $kept[] = $cat;
            }
        }
        if (!$found) json_error('分类不存在');

        // 该分类下的作品迁移到兜底分类
        $stmt = $pdo->prepare('UPDATE artworks SET category = ? WHERE category = ?');
        $stmt->execute([$fallback, $name]);
        cache_delete_prefix('artworks:');

        saveCategories($categoriesFile, $kept);
        admin_log('taxonomy_delete_category', '删除分类：' . $name . '，作品迁移至：' . $fallback);
        json_success(['categories' => array_values($kept)], '分类已删除');
    }

    /* ---------------- 标签：新增 / 重命名 / 删除 ---------------- */

    $pool = loadTagPool($tagsFile);

    if ($action === 'add_tag') {
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') json_error('标签名称不能为空');
        if (mb_strlen($name, 'UTF-8') > 20) json_error('标签名称不能超过 20 个字符');
        if (in_array($name, tag_pool_names($pool), true)) json_error('标签已存在');

        $pool[] = ['name' => $name];
        saveTagPool($tagsFile, $pool);
        admin_log('taxonomy_add_tag', '新增标签：' . $name);
        json_success(['tags' => merged_tags($pdo, $pool)], '标签已添加');
    }

    if ($action === 'rename_tag') {
        $oldName = trim((string)($body['old_name'] ?? ''));
        $newName = trim((string)($body['new_name'] ?? ''));
        if ($oldName === '' || $newName === '') json_error('标签名称不能为空');
        if (mb_strlen($newName, 'UTF-8') > 20) json_error('标签名称不能超过 20 个字符');
        if ($oldName === $newName) json_error('新旧标签名相同');
        if (in_array($newName, tag_pool_names($pool), true)) json_error('目标标签名已存在');

        // 池内改名（若旧标签只在作品中出现，则把新标签补进池，等效于「纳入规范池并改名」）
        $found = false;
        foreach ($pool as &$item) {
            $nm = trim((string)(is_array($item) ? ($item['name'] ?? '') : $item));
            if ($nm === $oldName) {
                if (is_array($item)) { $item['name'] = $newName; } else { $item = $newName; }
                $found = true;
            }
        }
        unset($item);
        if (!$found) $pool[] = ['name' => $newName];

        $affected = rewrite_artwork_tags($pdo, $oldName, $newName);
        cache_delete_prefix('artworks:');
        saveTagPool($tagsFile, $pool);
        admin_log('taxonomy_rename_tag', $oldName . ' → ' . $newName . '，影响作品：' . $affected);
        json_success(['tags' => merged_tags($pdo, $pool), 'affected' => $affected], '标签已重命名并同步 ' . $affected . ' 个作品');
    }

    if ($action === 'delete_tag') {
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') json_error('标签名称不能为空');

        $kept = [];
        foreach ($pool as $item) {
            $nm = trim((string)(is_array($item) ? ($item['name'] ?? '') : $item));
            if ($nm === $name) continue;
            $kept[] = $item;
        }
        // 是否同时从作品上移除该标签（默认只移出规范池，作品上的历史标签保留）
        $stripFromArtworks = !empty($body['strip']);
        $affected = 0;
        if ($stripFromArtworks) {
            $affected = rewrite_artwork_tags($pdo, $name, '');
            cache_delete_prefix('artworks:');
        }

        saveTagPool($tagsFile, $kept);
        admin_log('taxonomy_delete_tag', '删除标签：' . $name . '，作品清理：' . $affected);
        json_success(['tags' => merged_tags($pdo, $kept), 'affected' => $affected], $stripFromArtworks ? '标签已删除并同步 ' . $affected . ' 个作品' : '标签已移出规范池');
    }

    json_error('未知操作');
}

json_error('请求方式不支持', null, 405);
