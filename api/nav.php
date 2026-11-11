<?php
/**
 * 前台导航接口（阶段 B + A-02）
 * GET /api/nav.php
 * 读取后台可管理的导航配置；未配置时返回默认项。仅返回启用项。
 */
require_once __DIR__ . '/../config.php';

$navFile = __DIR__ . '/../nav_items.json';

$items = [];
if (file_exists($navFile)) {
    $data = json_decode(file_get_contents($navFile), true);
    if (is_array($data)) $items = $data;
}

// 无配置/解析失败时使用默认四项
if ($items === []) {
    $items = [
        ['id' => 'home',    'label' => '首页',       'type' => 'internal', 'path' => '/',        'url' => '', 'match' => 'exact',  'enabled' => true, 'sort_order' => 0],
        ['id' => 'assets',  'label' => '素材库',     'type' => 'internal', 'path' => '/assets',  'url' => '', 'match' => 'prefix', 'enabled' => true, 'sort_order' => 1],
        ['id' => 'extras',  'label' => '小小众页面', 'type' => 'internal', 'path' => '/extras',  'url' => '', 'match' => 'prefix', 'enabled' => true, 'sort_order' => 2],
        ['id' => 'contact', 'label' => '联系我们',   'type' => 'internal', 'path' => '/contact', 'url' => '', 'match' => 'prefix', 'enabled' => true, 'sort_order' => 3],
    ];
}

// 仅保留启用项，按 sort_order 排序，并移除敏感字段之外的多余键
$frontend = [];
usort($items, fn($a, $b) => (int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0));
foreach ($items as $it) {
    if (empty($it['enabled'])) continue;
    $frontend[] = [
        'id'    => $it['id'] ?? '',
        'label' => $it['label'] ?? '',
        'type'  => ($it['type'] ?? 'internal') === 'external' ? 'external' : 'internal',
        'path'  => $it['path'] ?? '',
        'url'   => $it['url'] ?? '',
        'match' => ($it['match'] ?? 'prefix') === 'exact' ? 'exact' : 'prefix',
    ];
}

// 兼容老字段 frontend / admin（后台侧导航仍由前端静态配置，admin 仅占位）
json_success([
    'frontend' => $frontend,
    'admin'    => [],
]);
