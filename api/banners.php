<?php
/**
 * 首页轮播公开接口（A-04）
 * GET /api/banners.php
 * 返回启用中的轮播，按 sort_order 排序。无配置返回空数组。
 */
require_once __DIR__ . '/config.php';

$bannersFile = __DIR__ . '/../banners.json';

$items = [];
if (file_exists($bannersFile)) {
    $data = json_decode(file_get_contents($bannersFile), true);
    if (is_array($data)) $items = $data;
}

usort($items, fn($a, $b) => (int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0));

$out = [];
foreach ($items as $it) {
    if (empty($it['enabled']) || empty($it['image'])) continue;
    $out[] = [
        'id'     => $it['id'] ?? '',
        'image'  => $it['image'],
        'title'  => $it['title'] ?? '',
        'subtitle' => $it['subtitle'] ?? '',
        'description' => $it['description'] ?? '',
        'fit'    => $it['fit'] ?? 'cover',
        'position' => $it['position'] ?? 'center',
        'ratio'  => $it['ratio'] ?? '16/9',
        'type'   => ($it['type'] ?? 'internal') === 'external' ? 'external' : 'internal',
        'path'   => $it['path'] ?? '',
        'url'    => $it['url'] ?? '',
    ];
}

json_success(['banners' => $out]);
