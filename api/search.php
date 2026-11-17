<?php
/**
 * api/search.php —— 双库聚合搜索（公开只读）
 *
 * GET ?q=关键词&limit=5
 *   - assets：标题 / 作者命中，只返回公开状态，按质量分倒序
 *   - kb：标题 / 摘要命中，只返回 published，按发布时间倒序
 *   limit：每组最多 10 条，默认 5
 *
 * q 为空或超长时返回空结果（不报错），方便快捷搜索面板边输边查。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/license_lib.php';
require_once __DIR__ . '/search_lib.php';
require_once __DIR__ . '/../crawler/lib/asset_topics.php';

$pdo = db();

api_cache_enable('search');

const SEARCH_ASSET_PUBLIC_STATUS = "('license_checked','published')";

$raw   = (string)($_GET['q'] ?? '');
$limit = min(10, max(1, (int)($_GET['limit'] ?? 5)));

if (!search_query_is_valid($raw)) {
    json_success(['q' => '', 'assets' => [], 'kb' => []]);
}

$q = search_normalize_query($raw);
$pattern = search_like_pattern($q);

$assets = [];
$stmt = $pdo->prepare(
    "SELECT a.id, a.title, a.author, a.kind, a.thumb_path, a.original_url, a.mime,
            a.license_code, s.name AS source_name, l.name AS license_name,
            l.commercial_ok,
            (SELECT t.slug FROM asset_tags at
              JOIN tags t ON t.id = at.tag_id
              WHERE at.asset_id = a.id AND t.slug LIKE 'topic-%' LIMIT 1) AS topic_slug
     FROM assets a
     JOIN sources s ON s.id = a.source_id
     LEFT JOIN licenses l ON l.code = a.license_code
     WHERE a.status IN " . SEARCH_ASSET_PUBLIC_STATUS . "
       AND (a.title LIKE ? OR a.author LIKE ?)
     ORDER BY a.quality_score DESC, a.id DESC
     LIMIT {$limit}"
);
$stmt->execute([$pattern, $pattern]);
$definitions = asset_topic_definitions();
foreach ($stmt->fetchAll() as $r) {
    $topic = null;
    $slug = (string)($r['topic_slug'] ?? '');
    if (strncmp($slug, 'topic-', 6) === 0) {
        $code = substr($slug, 6);
        if (isset($definitions[$code])) {
            $topic = ['code' => $code, 'name' => $definitions[$code]];
        }
    }
    $assets[] = [
        'id'            => (int)$r['id'],
        'title'         => (string)$r['title'],
        'author'        => (string)($r['author'] ?? ''),
        'kind'          => (string)$r['kind'],
        'thumb_path'    => $r['thumb_path'],
        'original_url'  => $r['original_url'],
        'mime'          => $r['mime'],
        'license_code'  => (string)($r['license_code'] ?? ''),
        'license_name'  => (string)($r['license_name'] ?? ''),
        'commercial_ok' => (int)($r['commercial_ok'] ?? 0) === 1,
        'source_name'   => (string)($r['source_name'] ?? ''),
        'topic'         => $topic,
    ];
}

$kb = [];
$stmt = $pdo->prepare(
    "SELECT id, type, title, summary, license_code
     FROM kb_entries
     WHERE status = 'published' AND (title LIKE ? OR summary LIKE ?)
     ORDER BY published_at DESC, id DESC
     LIMIT {$limit}"
);
$stmt->execute([$pattern, $pattern]);
foreach ($stmt->fetchAll() as $r) {
    $summary = (string)($r['summary'] ?? '');
    if (function_exists('mb_substr')) {
        $summary = mb_substr($summary, 0, 120, 'UTF-8');
    } else {
        $summary = substr($summary, 0, 120);
    }
    $kb[] = [
        'id'           => (int)$r['id'],
        'type'         => (string)$r['type'],
        'title'        => (string)$r['title'],
        'summary'      => $summary,
        'license_code' => (string)($r['license_code'] ?? ''),
    ];
}

json_success(['q' => $q, 'assets' => $assets, 'kb' => $kb]);
