<?php
/**
 * crawler/sources/met.php —— The Met Open Access 适配器
 *
 * 事实基线（2026-11-11 核对）：
 *  - /public/collection/v1/search 已于 2026-10-01 下线，改用 /v1.1/search
 *  - v1.1/search：limit 默认 100、最大 500；offset + limit ≤ 10,000
 *  - 官方限速 80 req/s，本站自限 1 req/s（sources.rate_per_sec）
 *
 * 首周范围（写死为可验收的量）：5 个部门 × 2 页 × 100 = 上限 1,000 个 ID。
 * 全量 47 万条不在 W1–W2 范围。
 */

const MET_BASE         = 'https://collectionapi.metmuseum.org/public/collection';
const MET_DEPTS        = [1, 6, 9, 11, 21];   // 美国馆 / 亚洲艺术 / 欧洲绘画 / 欧洲雕塑装饰 / 现代艺术
const MET_PAGE_OFFSETS = [0, 100];
const MET_PAGE_SIZE    = 100;

/** 源内许可映射（供审计与人工核对） */
function src_license_map(): array {
    return [
        'isPublicDomain=true'  => 'cc0',
        'isPublicDomain=false' => 'blocked:not_pd',
    ];
}

/**
 * 按部门分页拿 ID。
 * cursor 形如 dept:6:offset:100，恢复时从该页继续（页内重复由 run.php 幂等跳过）。
 */
function src_discover(array $ctx): array {
    $limit  = max(1, (int)($ctx['limit'] ?? 200));
    $cursor = (string)($ctx['cursor'] ?? '');

    $startDept = 0;
    $startPage = 0;
    if (preg_match('/^dept:(\d+):offset:(\d+)$/', $cursor, $m)) {
        $d = array_search((int)$m[1], MET_DEPTS, true);
        $p = array_search((int)$m[2], MET_PAGE_OFFSETS, true);
        if ($d !== false) {
            $startDept = (int)$d;
            $startPage = ($p === false) ? 0 : (int)$p;
        }
    }

    $out = [];
    for ($di = $startDept; $di < count(MET_DEPTS); $di++) {
        $dept = MET_DEPTS[$di];
        for ($pi = ($di === $startDept ? $startPage : 0); $pi < count(MET_PAGE_OFFSETS); $pi++) {
            $offset = MET_PAGE_OFFSETS[$pi];
            $url = MET_BASE . '/v1.1/search?departmentId=' . $dept
                 . '&hasImages=true&limit=' . MET_PAGE_SIZE . '&offset=' . $offset;

            $res = http_get($url);
            if (!$res['ok']) {
                // 一条都没拿到 → 视为源不可用，交给 run.php 以退出码 2 结束
                if ($out === []) {
                    throw new RuntimeException('discover_failed: ' . ($res['error'] ?? 'unknown') . ' dept=' . $dept);
                }
                return $out;
            }

            $ids = $res['json']['objectIDs'] ?? [];
            if (!is_array($ids)) continue;

            foreach ($ids as $id) {
                $out[] = [
                    'source_asset_id' => (string)$id,
                    'cursor'          => 'dept:' . $dept . ':offset:' . $offset,
                ];
                if (count($out) >= $limit) return $out;
            }
        }
    }
    return $out;
}

/** 拉单个对象详情；失败返回空数组（run.php 计 failed） */
function src_detail(string $id): array {
    $id = preg_replace('/\D/', '', $id) ?? '';
    if ($id === '') return [];

    $res = http_get(MET_BASE . '/v1/objects/' . $id, ['retries' => 1]);
    return ($res['ok'] && is_array($res['json'])) ? $res['json'] : [];
}

/**
 * 映射为 assets 行。
 * 非公有领域 / 无图 / 无来源页三种情况直接返回 status=blocked + reject_reason，
 * 由 run.php 计入 blocked，不进入后续状态。
 */
function src_normalize(array $raw, int $sourceId): array {
    $id        = (string)($raw['objectID'] ?? '');
    $title     = norm_text($raw['title'] ?? '', 255, 'Untitled');
    $author    = norm_text($raw['artistDisplayName'] ?? '', 128, 'Unknown');
    $objectUrl = norm_text($raw['objectURL'] ?? '', 255);
    $image     = norm_text($raw['primaryImageSmall'] ?? '', 255);

    // source_url 列 NOT NULL：原始链接缺失时用藏品页兜底，但仍按 missing_source_url 拦截
    $base = [
        'source_id'       => $sourceId,
        'source_asset_id' => $id,
        'kind'            => 'photo',
        'title'           => $title,
        'author'          => $author,
        'license_url'     => 'https://creativecommons.org/publicdomain/zero/1.0/',
        'source_url'      => $objectUrl !== ''
            ? $objectUrl
            : 'https://www.metmuseum.org/art/collection/search/' . $id,
        'original_url'    => $image !== '' ? $image : null,
        'mime'            => 'image/jpeg',
        // measurements 是物理尺寸（cm），不是像素；宁可留空也不写错语义
        'width'           => null,
        'height'          => null,
        'bytes'           => null,
    ];

    if (empty($raw['isPublicDomain'])) {
        return $base + ['license_code' => 'unknown', 'status' => 'blocked', 'reject_reason' => 'not_pd'];
    }
    if ($image === '') {
        return $base + ['license_code' => 'cc0', 'status' => 'blocked', 'reject_reason' => 'no_image'];
    }
    if ($objectUrl === '') {
        return $base + ['license_code' => 'cc0', 'status' => 'blocked', 'reject_reason' => 'missing_source_url'];
    }

    $tags = array_merge(
        norm_list($raw['department'] ?? ''),
        norm_list($raw['classification'] ?? ''),
        norm_list($raw['medium'] ?? ''),
        norm_list($raw['culture'] ?? '')
    );

    $base['license_code'] = 'cc0';
    $base['tags']         = array_values(array_unique($tags));

    return $base;
}
