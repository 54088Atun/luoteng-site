<?php
/**
 * crawler/sources/cleveland.php —— Cleveland Museum of Art Open Access 适配器
 *
 * 事实基线（2026-11-13 实测，条款原文见 docs/licenses/cleveland-20261113.md）：
 *  - 列表：https://openaccess-api.clevelandart.org/api/artworks/?cc0=1&has_image=1&skip=N&limit=M
 *    返回 info.total 与 data[]；limit 不传时最多 1000 条，本站固定 100
 *  - 详情：/api/artworks/{id}，返回 {"data": {...}}
 *  - 许可：数据集整库 CC0，但**图片**只有 share_license_status = "CC0" 的作品才可用；
 *    取值还有 "Copyrighted" / "Other"，一律不收录
 *  - 图片：images.web（约 748×893）/ images.print（约 2849×3400）/ images.full（TIF，数十 MB，不取）
 *  - 匿名无 key；官方未公布限速，sources.rate_per_sec 按 0.50 保守起步
 */

const CMA_API          = 'https://openaccess-api.clevelandart.org/api';
const CMA_PAGE_SIZE    = 100;
const CMA_LICENSE_URL  = 'https://creativecommons.org/publicdomain/zero/1.0/';
const CMA_TERMS_URL    = 'https://www.clevelandart.org/open-access';

/** 源内许可映射（供审计与人工核对） */
function src_license_map(): array {
    return [
        'CC0'         => 'cc0',
        'Copyrighted' => 'blocked:not_cc0',
        'Other'       => 'blocked:not_cc0',
    ];
}

/**
 * 发现：按 skip 分页拉 CC0 且有图的作品。
 * cursor 形如 skip:300，恢复时从该偏移继续（页内重复由 run.php 幂等跳过）。
 */
function src_discover(array $ctx): array {
    $limit  = max(1, (int)($ctx['limit'] ?? 200));
    $cursor = (string)($ctx['cursor'] ?? '');

    $skip = 0;
    if ($cursor !== '' && preg_match('/^skip:(\d+)$/', $cursor, $m)) {
        $skip = (int)$m[1];
    }

    $out   = [];
    $guard = 0;
    while (count($out) < $limit && $guard < 200) {
        $guard++;
        $url = CMA_API . '/artworks/?cc0=1&has_image=1&skip=' . $skip . '&limit=' . CMA_PAGE_SIZE;

        $res = http_get($url, ['timeout' => 40]);
        if (!$res['ok'] || !is_array($res['json'])) {
            // 一条都没拿到 → 视为源不可用，交给 run.php 以退出码 2 结束
            if ($out === []) {
                throw new RuntimeException('discover_failed: ' . ($res['error'] ?? 'unknown') . ' skip=' . $skip);
            }
            break;
        }

        $data = $res['json']['data'] ?? [];
        if (!is_array($data) || $data === []) break;

        $idx = 0;
        foreach ($data as $it) {
            $id = (string)($it['id'] ?? '');
            if ($id === '') continue;
            $out[] = [
                'source_asset_id' => $id,
                // 条目级游标：本轮只跑 limit=20 时也能前进，不依赖 limit > 页大小；
                // 恢复时会重读最后一条，由 run.php 的幂等预检跳过，避免崩溃时漏条
                'cursor'          => 'skip:' . ($skip + $idx),
            ];
            $idx++;
            if (count($out) >= $limit) break;
        }

        $skip += CMA_PAGE_SIZE;
    }

    return $out;
}

/** 拉单个作品详情；失败返回空数组（run.php 计 failed） */
function src_detail(string $id): array {
    $id = preg_replace('/\D/', '', $id) ?? '';
    if ($id === '') return [];

    $res = http_get(CMA_API . '/artworks/' . $id, ['retries' => 1, 'timeout' => 40]);
    if (!$res['ok'] || !is_array($res['json'])) return [];

    $row = $res['json']['data'] ?? null;
    return is_array($row) ? $row : [];
}

/**
 * 映射为 assets 行。
 * 非 CC0 / 无图 / 缺藏品页三种情况返回 status=blocked + reject_reason，
 * 由 run.php 计入 blocked，不进入后续状态。
 */
function src_normalize(array $raw, int $sourceId): array {
    $id      = (string)($raw['id'] ?? '');
    $title   = norm_text($raw['title'] ?? '', 255, 'Untitled');
    $status  = strtoupper(trim((string)($raw['share_license_status'] ?? '')));
    $pageUrl = norm_text($raw['url'] ?? '', 255);

    $web   = (string)($raw['images']['web']['url'] ?? '');
    $print = (string)($raw['images']['print']['url'] ?? '');
    if ($web === '')   $web   = $print;
    if ($print === '') $print = $web;

    // 作者：creators[].description 可能有多人，去重后逗号拼接；缺失记 Unknown
    $author = '';
    if (!empty($raw['creators']) && is_array($raw['creators'])) {
        $names = [];
        foreach ($raw['creators'] as $c) {
            if (!is_array($c)) continue;
            $n = norm_text($c['description'] ?? '', 128);
            if ($n === '') $n = norm_text($c['name_in_original_language'] ?? '', 128);
            if ($n !== '') $names[$n] = true;
        }
        if ($names !== []) $author = norm_text(implode(', ', array_keys($names)), 128);
    }
    if ($author === '') $author = 'Unknown';

    $accession = (string)($raw['accession_number'] ?? '');
    if ($pageUrl === '' && $accession !== '') {
        // source_url 列 NOT NULL：缺藏品页时用 accession 兜底，但仍按 missing_source_url 拦截
        $pageUrl = 'https://clevelandart.org/art/' . rawurlencode($accession);
    }

    $base = [
        'source_id'       => $sourceId,
        'source_asset_id' => $id,
        'kind'            => 'photo',
        'title'           => $title,
        'author'          => $author,
        'license_url'     => CMA_LICENSE_URL,
        'source_url'      => $pageUrl !== '' ? $pageUrl : CMA_TERMS_URL,
        'original_url'    => $print !== '' ? $print : null,
        'thumb_path'      => $web !== '' ? $web : null,
        'width'           => norm_int($raw['images']['print']['width'] ?? null),
        'height'          => norm_int($raw['images']['print']['height'] ?? null),
        'bytes'           => norm_int($raw['images']['print']['filesize'] ?? null),
        'mime'            => 'image/jpeg',
    ];

    if ($status !== 'CC0') {
        return $base + ['license_code' => 'unknown', 'status' => 'blocked', 'reject_reason' => 'not_cc0'];
    }
    if ($web === '' || $print === '') {
        return $base + ['license_code' => 'cc0', 'status' => 'blocked', 'reject_reason' => 'no_image'];
    }
    if (norm_text($raw['url'] ?? '', 255) === '') {
        return $base + ['license_code' => 'cc0', 'status' => 'blocked', 'reject_reason' => 'missing_source_url'];
    }

    $tags = array_merge(
        norm_list($raw['department'] ?? ''),
        norm_list($raw['type'] ?? ''),
        norm_list($raw['technique'] ?? ''),
        norm_list($raw['culture'] ?? [], 32, 4),
        norm_list($raw['collection'] ?? '')
    );

    $base['license_code'] = 'cc0';
    $base['tags']         = array_values(array_unique($tags));

    return $base;
}
