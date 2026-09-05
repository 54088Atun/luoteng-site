<?php
/**
 * 作品分类管理（A-03）
 * GET    /api/admin/taxonomy.php?type=categories      分类列表（含使用计数）
 * POST   /api/admin/taxonomy.php                      新增/重命名/删除分类
 *   action: add | rename | delete
 * GET    /api/admin/taxonomy.php?type=tags            标签云（聚合 artworks.tags JSON）
 */
require __DIR__ . '/../config.php';

$pdo = db();

$categoriesFile = __DIR__ . '/../../artwork_categories.json';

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

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_backend();
    $type = $_GET['type'] ?? 'categories';

    if ($type === 'tags') {
        ensureTagsColumn($pdo);
        // 聚合所有已发布作品的 tags（JSON 数组字符串）；tags 列不可用时降级为空
        $counts = [];
        try {
            $stmt = $pdo->query("SELECT tags FROM artworks WHERE status = 'published' AND tags IS NOT NULL AND tags != ''");
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $raw) {
                $tags = json_decode($raw, true);
                if (!is_array($tags)) continue;
                foreach ($tags as $t) {
                    $t = trim((string)$t);
                    if ($t === '') continue;
                    $counts[$t] = ($counts[$t] ?? 0) + 1;
                }
            }
        } catch (\Throwable $e) {
            // 表/列未就绪时静默降级
            error_log('[taxonomy] tags 聚合失败: ' . $e->getMessage());
        }
        arsort($counts);
        $tags = [];
        foreach ($counts as $name => $count) {
            $tags[] = ['name' => $name, 'count' => $count];
        }
        json_success(['tags' => $tags]);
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

    json_error('未知操作');
}

json_error('请求方式不支持', null, 405);
