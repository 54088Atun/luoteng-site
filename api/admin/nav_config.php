<?php
/**
 * 前台导航菜单管理（A-02）
 * GET  /api/admin/nav_config.php         读取全部导航项（含默认兜底）
 * POST /api/admin/nav_config.php         新增 / 更新 / 删除 / 排序
 *   action: add | update | delete | move
 */
require __DIR__ . '/../config.php';

$pdo = db();
$navFile = __DIR__ . '/../../nav_items.json';

function defaultNavItems(): array {
    return [
        ['id' => 'home',    'label' => '首页',       'type' => 'internal', 'path' => '/',        'url' => '',          'match' => 'exact',  'enabled' => true,  'sort_order' => 0],
        ['id' => 'assets',  'label' => '素材库',     'type' => 'internal', 'path' => '/assets',  'url' => '',          'match' => 'prefix', 'enabled' => true,  'sort_order' => 1],
        ['id' => 'extras',  'label' => '小小众页面', 'type' => 'internal', 'path' => '/extras',  'url' => '',          'match' => 'prefix', 'enabled' => true,  'sort_order' => 2],
        ['id' => 'contact', 'label' => '联系我们',   'type' => 'internal', 'path' => '/contact', 'url' => '',          'match' => 'prefix', 'enabled' => true,  'sort_order' => 3],
    ];
}

function loadNavItems(string $path): array {
    if (!file_exists($path)) {
        $items = defaultNavItems();
        @file_put_contents($path, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return $items;
    }
    $data = json_decode(file_get_contents($path), true);
    return is_array($data) ? $data : defaultNavItems();
}

function saveNavItems(string $path, array $items): void {
    $json = json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) json_error('导航数据序列化失败');
    if (file_put_contents($path, $json, LOCK_EX) === false) {
        json_error('写入导航配置失败，请检查权限');
    }
}

function normalizeItem(array $raw): array {
    $id = trim((string)($raw['id'] ?? ''));
    $label = trim((string)($raw['label'] ?? ''));
    $type = ($raw['type'] ?? 'internal') === 'external' ? 'external' : 'internal';

    if ($label === '') json_error('菜单名称不能为空');
    if (mb_strlen($label, 'UTF-8') > 20) json_error('菜单名称不能超过 20 字');

    $path = trim((string)($raw['path'] ?? ''));
    $url = trim((string)($raw['url'] ?? ''));
    if ($type === 'external') {
        if ($url === '' || !preg_match('#^https?://#i', $url)) json_error('外链地址须以 http(s):// 开头');
        $path = '';
    } else {
        if ($path === '' || $path[0] !== '/') json_error('内部地址须以 / 开头');
        $url = '';
    }

    return [
        'id'         => $id !== '' ? $id : 'nav_' . bin2hex(random_bytes(4)),
        'label'      => $label,
        'type'       => $type,
        'path'       => $path,
        'url'        => $url,
        'match'      => ($raw['match'] ?? 'prefix') === 'exact' ? 'exact' : 'prefix',
        'enabled'    => !empty($raw['enabled']),
        'sort_order' => (int)($raw['sort_order'] ?? 0),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_backend();
    json_success(['items' => loadNavItems($navFile)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();
    $body = get_post();
    $action = $body['action'] ?? '';
    $items = loadNavItems($navFile);

    if ($action === 'add') {
        $item = normalizeItem($body);
        // 内部地址唯一性
        if ($item['type'] === 'internal') {
            foreach ($items as $it) {
                if ($it['type'] === 'internal' && $it['path'] === $item['path']) {
                    json_error('已存在相同地址的菜单项');
                }
            }
        }
        $maxOrder = 0;
        foreach ($items as $it) $maxOrder = max($maxOrder, (int)$it['sort_order']);
        $item['sort_order'] = $maxOrder + 1;
        $items[] = $item;
        saveNavItems($navFile, $items);
        admin_log('nav_add', '新增导航：' . $item['label']);
        json_success(['items' => $items], '导航已添加');
    }

    if ($action === 'update') {
        $id = trim((string)($body['id'] ?? ''));
        $found = false;
        foreach ($items as &$it) {
            if ($it['id'] === $id) {
                $next = normalizeItem(array_merge($it, $body));
                $next['id'] = $id;
                // 地址唯一性（排除自身）
                if ($next['type'] === 'internal') {
                    foreach ($items as $other) {
                        if ($other['id'] !== $id && $other['type'] === 'internal' && $other['path'] === $next['path']) {
                            json_error('已存在相同地址的菜单项');
                        }
                    }
                }
                $it = $next;
                $found = true;
                break;
            }
        }
        unset($it);
        if (!$found) json_error('菜单项不存在');
        saveNavItems($navFile, $items);
        admin_log('nav_update', '更新导航：' . ($body['label'] ?? $id));
        json_success(['items' => $items], '导航已更新');
    }

    if ($action === 'delete') {
        $id = trim((string)($body['id'] ?? ''));
        $kept = array_values(array_filter($items, fn($it) => $it['id'] !== $id));
        if (count($kept) === count($items)) json_error('菜单项不存在');
        saveNavItems($navFile, $kept);
        admin_log('nav_delete', '删除导航：' . $id);
        json_success(['items' => $kept], '导航已删除');
    }

    if ($action === 'move') {
        $id = trim((string)($body['id'] ?? ''));
        $direction = ($body['direction'] ?? '') === 'up' ? 'up' : 'down';
        $idx = -1;
        foreach ($items as $i => $it) {
            if ($it['id'] === $id) { $idx = $i; break; }
        }
        if ($idx < 0) json_error('菜单项不存在');
        $swap = $direction === 'up' ? $idx - 1 : $idx + 1;
        if ($swap < 0 || $swap >= count($items)) json_error('已在最' . ($direction === 'up' ? '前' : '后'));
        $tmp = $items[$idx];
        $items[$idx] = $items[$swap];
        $items[$swap] = $tmp;
        // 重排 sort_order
        foreach ($items as $i => &$it) $it['sort_order'] = $i;
        unset($it);
        saveNavItems($navFile, $items);
        admin_log('nav_move', '调整导航顺序：' . $id);
        json_success(['items' => $items], '顺序已调整');
    }

    json_error('未知操作');
}

json_error('请求方式不支持', null, 405);
