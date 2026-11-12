<?php
/**
 * crawler/sources/polyhaven.php —— Poly Haven 适配器（HDRI + PBR 纹理）
 *
 * 事实基线（2026-11-11 核对）：
 *  - 全站资产 CC0，许可页原文：All assets are licensed as CC0, which is effectively Public Domain
 *  - API 基址 https://api.polyhaven.com，无需 key，但**必须带自定义 UA**
 *  - /assets?t=hdris|textures|models 返回 {id: {...}}
 *  - /info/{id} 返回详情；/files/{id} 返回文件树
 *  - type：0 = HDRI，1 = 纹理，2 = 模型
 *
 * 首轮只接 HDRI 与纹理；模型（type=2）体量与贴图结构复杂，留到后续评估。
 * 只存元数据与文件 URL，**不下载原始资产**（HDRI 单文件可达数百 MB）。
 */

const POLYHAVEN_API     = 'https://api.polyhaven.com';
const POLYHAVEN_SITE    = 'https://polyhaven.com';
const POLYHAVEN_LICENSE = 'https://creativecommons.org/publicdomain/zero/1.0/';
const POLYHAVEN_LIST    = ['hdris', 'textures'];

/** 源内许可映射 */
function src_license_map(): array {
    return ['*' => 'cc0'];
}

/**
 * 发现：拉 HDRI 与纹理两个列表，按 id 排序后输出。
 * cursor 用资产 id，恢复时从该 id 之后继续。
 */
function src_discover(array $ctx): array {
    $limit  = max(1, (int)($ctx['limit'] ?? 200));
    $cursor = (string)($ctx['cursor'] ?? '');

    $ids = [];
    foreach (POLYHAVEN_LIST as $type) {
        $res = http_get(POLYHAVEN_API . '/assets?t=' . $type, ['timeout' => 40]);
        if (!$res['ok'] || !is_array($res['json'])) {
            if ($ids === []) {
                throw new RuntimeException('discover_failed: ' . ($res['error'] ?? 'empty') . ' type=' . $type);
            }
            continue;
        }
        foreach ($res['json'] as $id => $meta) {
            if (is_string($id) && $id !== '') $ids[$id] = true;
        }
    }

    $ids = array_keys($ids);
    sort($ids, SORT_STRING);

    $out     = [];
    $started = ($cursor === '');
    foreach ($ids as $id) {
        if (!$started) {
            if ($id === $cursor) $started = true;
            continue;
        }
        $out[] = ['source_asset_id' => $id, 'cursor' => $id];
        if (count($out) >= $limit) break;
    }
    return $out;
}

/** 详情：info（元数据）+ files（文件树），id 一并带回供 normalize 拼来源页 */
function src_detail(string $id): array {
    $info = http_get(POLYHAVEN_API . '/info/' . rawurlencode($id), ['retries' => 1]);
    if (!$info['ok'] || !is_array($info['json'])) return [];

    $files = http_get(POLYHAVEN_API . '/files/' . rawurlencode($id), ['retries' => 1]);

    return [
        'id'    => $id,
        'info'  => $info['json'],
        'files' => ($files['ok'] && is_array($files['json'])) ? $files['json'] : [],
    ];
}

/** 从文件树里挑一个代表文件（优先 2K，逐级回退） */
function polyhaven_pick(array $files, array $path): ?array {
    $node = $files;
    foreach ($path as $key) {
        if (!is_array($node) || !isset($node[$key])) return null;
        $node = $node[$key];
    }
    return (is_array($node) && !empty($node['url'])) ? $node : null;
}

/** 映射为 assets 行；不支持的 type 记 blocked，不猜结构 */
function src_normalize(array $raw, int $sourceId): array {
    $id    = (string)($raw['id'] ?? '');
    $info  = (array)($raw['info'] ?? []);
    $files = (array)($raw['files'] ?? []);
    $type  = (int)($info['type'] ?? -1);

    $authors = array_keys((array)($info['authors'] ?? []));

    $row = [
        'source_id'       => $sourceId,
        'source_asset_id' => $id,
        'kind'            => 'other',
        'title'           => norm_text($info['name'] ?? '', 255, $id !== '' ? $id : 'Untitled'),
        'author'          => norm_text(implode(', ', $authors), 128, 'Unknown'),
        'license_code'    => 'cc0',
        'license_url'     => POLYHAVEN_LICENSE,
        'source_url'      => POLYHAVEN_SITE . '/a/' . $id,
        'original_url'    => null,
        'thumb_path'      => null,
        'width'           => null,
        'height'          => null,
        'bytes'           => null,
        'mime'            => null,
    ];

    $dim = null;
    if ($type === 1) {
        $row['kind'] = 'texture';
        $row['mime'] = 'image/jpeg';
        $pick = polyhaven_pick($files, ['Diffuse', '2k', 'jpg'])
             ?? polyhaven_pick($files, ['Diffuse', '1k', 'jpg'])
             ?? polyhaven_pick($files, ['Diffuse', '4k', 'jpg']);
        $dim = $info['dimensions'] ?? null;
    } elseif ($type === 0) {
        $row['kind'] = 'photo';
        $row['mime'] = 'image/vnd.radiance';
        $pick = polyhaven_pick($files, ['hdri', '2k', 'hdr'])
             ?? polyhaven_pick($files, ['hdri', '1k', 'hdr'])
             ?? polyhaven_pick($files, ['hdri', '4k', 'hdr']);
        $dim = $info['max_resolution'] ?? null;
        // HDRI 原文件是 .hdr/.exr，浏览器无法直显；tonemapped 是官方给的正片预览 JPG。
        // 目前 thumb_path 存远程 URL（尚未落盘），前端 assetPreview() 会优先取它。
        if (!empty($files['tonemapped']['url'])) {
            $row['thumb_path'] = (string)$files['tonemapped']['url'];
        }
    } else {
        $row['status']        = 'blocked';
        $row['reject_reason'] = 'unsupported_type';
        return $row;
    }

    if ($pick === null) {
        $row['status']        = 'blocked';
        $row['reject_reason'] = 'no_file';
        return $row;
    }

    if (is_array($dim) && count($dim) >= 2) {
        $row['width']  = (int)$dim[0];
        $row['height'] = (int)$dim[1];
    }
    $row['original_url'] = (string)$pick['url'];
    $row['bytes']        = isset($pick['size']) ? (int)$pick['size'] : null;

    $tags = array_merge(
        norm_list($info['tags'] ?? []),
        norm_list($info['categories'] ?? [])
    );
    $row['tags'] = array_values(array_unique($tags));

    return $row;
}
