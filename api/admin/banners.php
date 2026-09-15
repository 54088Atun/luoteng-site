<?php
/**
 * 首页轮播管理（A-04）
 * GET  /api/admin/banners.php        全部轮播项（含禁用）
 * POST /api/admin/banners.php        新增 / 更新 / 删除 / 排序 / 启停
 *   action: add | update | delete | move | toggle
 */
require __DIR__ . '/../config.php';

$pdo = db();
$bannersFile = __DIR__ . '/../../banners.json';

function loadBanners(string $path): array {
    if (!file_exists($path)) return [];
    $data = json_decode(file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function saveBanners(string $path, array $items): void {
    $json = json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) json_error('轮播数据序列化失败');
    if (file_put_contents($path, $json, LOCK_EX) === false) {
        json_error('写入轮播配置失败，请检查权限');
    }
}

function normalizeBanner(array $raw): array {
    $image = trim((string)($raw['image'] ?? ''));
    if ($image === '' || !preg_match('#^(/|https?://)#', $image)) {
        json_error('请提供有效的轮播图片地址（以 / 或 http 开头）');
    }
    $title = trim((string)($raw['title'] ?? ''));
    $subtitle = trim((string)($raw['subtitle'] ?? ''));
    if (mb_strlen($title, 'UTF-8') > 60) json_error('标题不能超过 60 字');
    if (mb_strlen($subtitle, 'UTF-8') > 120) json_error('副标题不能超过 120 字');

    // 详细简介：主页轮播图右侧文案，随图片切换而变化（可空）
    $description = trim((string)($raw['description'] ?? ''));
    if (mb_strlen($description, 'UTF-8') > 300) json_error('详细简介不能超过 300 字');

    // A-04b：展示方式 —— cover 铺满裁剪 | contain 完整显示 | fill 拉伸铺满 | none 原尺寸 | scale-down 缩小完整显示
    $fitMap = ['cover', 'contain', 'fill', 'none', 'scale-down'];
    $fit = in_array($raw['fit'] ?? 'cover', $fitMap, true) ? $raw['fit'] : 'cover';
    // 对齐方式（cover/contain 裁剪与留边方向）：center 居中 | top 顶部 | bottom 底部
    $position = in_array($raw['position'] ?? 'center', ['center', 'top', 'bottom'], true) ? $raw['position'] : 'center';
    // 画面比例：auto(原图比例) 或自定义如 21/9、16/9、4/3、1/1
    $ratio = trim((string)($raw['ratio'] ?? ''));
    if ($ratio !== '' && $ratio !== 'auto' && !preg_match('#^\d+(\.\d+)?\s*/\s*\d+(\.\d+)?$#', $ratio)) {
        json_error('画面比例格式应为 auto 或如 16/9、4/3');
    }

    $type = ($raw['type'] ?? 'internal') === 'external' ? 'external' : 'internal';
    $path = trim((string)($raw['path'] ?? ''));
    $url = trim((string)($raw['url'] ?? ''));
    if ($type === 'internal') {
        if ($path !== '' && $path[0] !== '/') json_error('站内链接须以 / 开头');
        $url = '';
    } else {
        if ($url === '' || !preg_match('#^https?://#i', $url)) json_error('外链须以 http(s):// 开头');
        $path = '';
    }

    return [
        'id'         => trim((string)($raw['id'] ?? '')) !== ''
            ? trim((string)$raw['id'])
            : 'b_' . bin2hex(random_bytes(4)),
        'image'      => $image,
        'title'      => $title,
        'subtitle'   => $subtitle,
        'description' => $description,
        'fit'        => $fit,
        'position'   => $position,
        'ratio'      => $ratio === '' ? 'auto' : $ratio,
        'type'       => $type,
        'path'       => $path,
        'url'        => $url,
        'enabled'    => !empty($raw['enabled']),
        'sort_order' => (int)($raw['sort_order'] ?? 0),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_backend();
    $items = loadBanners($bannersFile);
    usort($items, fn($a, $b) => (int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0));
    json_success(['items' => $items, 'file_exists' => file_exists($bannersFile)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();
    $body = get_post();
    $action = $body['action'] ?? '';
    $items = loadBanners($bannersFile);

    if ($action === 'add') {
        $item = normalizeBanner($body);
        $maxOrder = 0;
        foreach ($items as $it) $maxOrder = max($maxOrder, (int)$it['sort_order']);
        $item['sort_order'] = $maxOrder + 1;
        $items[] = $item;
        saveBanners($bannersFile, $items);
        admin_log('banner_add', '新增轮播：' . ($item['title'] ?: $item['image']));
        json_success(['items' => $items], '轮播已添加');
    }

    if ($action === 'update') {
        $id = trim((string)($body['id'] ?? ''));
        $found = false;
        foreach ($items as &$it) {
            if ($it['id'] === $id) {
                $it = normalizeBanner(array_merge($it, $body));
                $it['id'] = $id;
                $found = true;
                break;
            }
        }
        unset($it);
        if (!$found) json_error('轮播项不存在');
        saveBanners($bannersFile, $items);
        admin_log('banner_update', '更新轮播：' . $id);
        json_success(['items' => $items], '轮播已更新');
    }

    if ($action === 'delete') {
        $id = trim((string)($body['id'] ?? ''));
        $kept = array_values(array_filter($items, fn($it) => $it['id'] !== $id));
        if (count($kept) === count($items)) json_error('轮播项不存在');
        saveBanners($bannersFile, $kept);
        admin_log('banner_delete', '删除轮播：' . $id);
        json_success(['items' => $kept], '轮播已删除');
    }

    if ($action === 'toggle') {
        $id = trim((string)($body['id'] ?? ''));
        foreach ($items as &$it) {
            if ($it['id'] === $id) {
                $it['enabled'] = !empty($it['enabled']) ? false : true;
                saveBanners($bannersFile, $items);
                admin_log('banner_toggle', ($it['enabled'] ? '启用' : '停用') . '轮播：' . $id);
                json_success(['items' => $items], $it['enabled'] ? '已启用' : '已停用');
            }
        }
        json_error('轮播项不存在');
    }

    if ($action === 'move') {
        $id = trim((string)($body['id'] ?? ''));
        $direction = ($body['direction'] ?? '') === 'up' ? 'up' : 'down';
        $idx = -1;
        foreach ($items as $i => $it) if ($it['id'] === $id) { $idx = $i; break; }
        if ($idx < 0) json_error('轮播项不存在');
        $swap = $direction === 'up' ? $idx - 1 : $idx + 1;
        if ($swap < 0 || $swap >= count($items)) json_error('已在最' . ($direction === 'up' ? '前' : '后'));
        $tmp = $items[$idx]; $items[$idx] = $items[$swap]; $items[$swap] = $tmp;
        foreach ($items as $i => &$it) $it['sort_order'] = $i;
        unset($it);
        saveBanners($bannersFile, $items);
        admin_log('banner_move', '调整轮播顺序：' . $id);
        json_success(['items' => $items], '顺序已调整');
    }

    json_error('未知操作');
}

json_error('请求方式不支持', null, 405);
