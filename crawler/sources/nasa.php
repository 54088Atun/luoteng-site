<?php
/**
 * crawler/sources/nasa.php —— NASA Image and Video Library 适配器
 *
 * 事实基线（2026-11-12 服务器实测）：
 *  - API：https://images-api.nasa.gov/search?q=&media_type=image&page=&page_size=
 *  - 返回 collection.items[]，每项含 data[0]（nasa_id/title/description/center/keywords/photographer）
 *    与 links[0].href（图片直链，~small.jpg / ~medium.jpg）
 *  - 许可：NASA 媒体多数不受版权保护（公有领域），但含 NASA logo、第三方素材、人物肖像的
 *    记录不适用；快照见 docs/licenses/nasa-20261112.md
 *  - 官方建议 1000 请求/小时，故 sources.rate_per_sec 设为 0.25
 *
 * 这里把许可统一记为 pd（公有领域）。含 logo / 人物的条目在 W4 人工抽检时降级，
 * 不在采集阶段做图像识别（避免误杀与额外依赖）。
 */

const NASA_API = 'https://images-api.nasa.gov';
const NASA_PAGE_SIZE = 100;
const NASA_LICENSE_URL = 'https://www.nasa.gov/nasa-brand-center/images-and-media/';
const NASA_KEYWORDS = [
    'earth', 'moon', 'mars', 'nebula', 'galaxy',
    'astronaut', 'launch', 'satellite', 'space station', 'sun',
];

/** 源内许可映射 */
function src_license_map(): array {
    return ['*' => 'pd'];
}

/**
 * 发现：按关键词轮询分页。
 * cursor 形如 "3:2"（第 3 个关键词、第 2 页），恢复时从该位置继续。
 */
function src_discover(array $ctx): array {
    $limit  = max(1, (int)($ctx['limit'] ?? 200));
    $cursor = (string)($ctx['cursor'] ?? '');

    $kwIdx = 0;
    $page  = 1;
    if ($cursor !== '' && preg_match('/^(\d+):(\d+)$/', $cursor, $m)) {
        $kwIdx = (int)$m[1];
        $page  = max(1, (int)$m[2]);
    }

    $out = [];
    while (count($out) < $limit && $kwIdx < count(NASA_KEYWORDS)) {
        $kw  = NASA_KEYWORDS[$kwIdx];
        $url = NASA_API . '/search?q=' . rawurlencode($kw)
             . '&media_type=image&page=' . $page . '&page_size=' . NASA_PAGE_SIZE;

        $res = http_get($url, ['timeout' => 40]);
        if (!$res['ok'] || !is_array($res['json'])) {
            if ($out === []) {
                throw new RuntimeException('discover_failed: ' . ($res['error'] ?? 'empty') . ' q=' . $kw);
            }
            break;
        }

        $items = $res['json']['collection']['items'] ?? [];
        if (!is_array($items) || $items === []) {
            $kwIdx++;
            $page = 1;
            continue;
        }

        foreach ($items as $it) {
            $nid = (string)($it['data'][0]['nasa_id'] ?? '');
            if ($nid === '') continue;
            $out[] = ['source_asset_id' => $nid, 'cursor' => $kwIdx . ':' . $page];
            if (count($out) >= $limit) break;
        }
        $page++;
    }

    return $out;
}

/** 详情：列表里已有全部字段，这里按 nasa_id 再取一次，保证接口语义一致 */
function src_detail(string $id): array {
    $res = http_get(NASA_API . '/search?nasa_id=' . rawurlencode($id), ['retries' => 1, 'timeout' => 40]);
    if (!$res['ok'] || !is_array($res['json'])) return [];

    $item = $res['json']['collection']['items'][0] ?? null;
    return is_array($item) ? ['item' => $item] : [];
}

/** 映射为 assets 行 */
function src_normalize(array $raw, int $sourceId): array {
    $item = (array)($raw['item'] ?? []);
    $data = (array)($item['data'][0] ?? []);

    $nasaId = (string)($data['nasa_id'] ?? '');
    $href   = (string)($item['links'][0]['href'] ?? '');
    // 部分 nasa_id 含空格（如 "Moon to Mars Multidisciplinary Science"），
    // 直链里也是原文空格；统一编码，避免代理/浏览器对空格的处理不一致
    $href = str_replace(' ', '%20', $href);

    if ($nasaId === '') {
        return ['status' => 'blocked', 'reject_reason' => 'missing_id'];
    }
    if ($href === '' || !preg_match('#^https?://#i', $href)) {
        return [
            'source_id'       => $sourceId,
            'source_asset_id' => $nasaId,
            'kind'            => 'photo',
            'title'           => norm_text($data['title'] ?? '', 255, $nasaId),
            'author'          => 'NASA',
            'license_code'    => 'pd',
            'license_url'     => NASA_LICENSE_URL,
            'source_url'      => 'https://images.nasa.gov/details/' . rawurlencode($nasaId),
            'status'          => 'blocked',
            'reject_reason'   => 'no_image',
        ];
    }

    $author = $data['photographer'] ?? '';
    if ($author === '' || $author === null) {
        $author = $data['secondary_creator'] ?? '';
    }
    if ($author === '' || $author === null) {
        $author = $data['center'] ?? 'NASA';
    }

    $mime = 'image/jpeg';
    if (preg_match('/\.png(\?|$)/i', $href)) $mime = 'image/png';

    // 列表链接常见 ~medium.jpg，缩略图换 ~small；不是这种命名就复用原图
    $thumb = str_replace(['~medium.jpg', '~large.jpg'], '~small.jpg', $href);

    $tags = norm_list($data['keywords'] ?? []);
    if (!empty($data['center'])) {
        $tags[] = (string)$data['center'];
    }

    return [
        'source_id'       => $sourceId,
        'source_asset_id' => $nasaId,
        'kind'            => 'photo',
        'title'           => norm_text($data['title'] ?? '', 255, $nasaId),
        'author'          => norm_text((string)$author, 128, 'NASA'),
        'license_code'    => 'pd',
        'license_url'     => NASA_LICENSE_URL,
        'source_url'      => 'https://images.nasa.gov/details/' . rawurlencode($nasaId),
        'original_url'    => $href,
        'thumb_path'      => $thumb,
        'width'           => null,
        'height'          => null,
        'bytes'           => null,
        'mime'            => $mime,
        'tags'            => array_values(array_unique($tags)),
    ];
}
