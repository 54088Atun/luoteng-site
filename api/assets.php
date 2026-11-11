<?php
/**
 * api/assets.php —— 素材库公开只读接口
 *
 * GET ?id=123                                 取单条（含许可卡、文件、标签）
 * GET ?page=1&limit=24&q=&kind=&license=&commercial=1&source=
 *
 * 只暴露 status ∈ (license_checked, published) 的素材；
 * 许可卡统一走 api/license_lib.php，不在前端重写规则。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/license_lib.php';

$pdo = db();

/** 可对外的状态：已过许可闸或已上架 */
const ASSET_PUBLIC_STATUS = "('license_checked','published')";

/* ---------------- 详情 ---------------- */
$id = (int)($_GET['id'] ?? 0);
if ($id > 0) {
    $stmt = $pdo->prepare(
        "SELECT a.*, s.code AS source_code, s.name AS source_name, s.homepage AS source_homepage
         FROM assets a JOIN sources s ON s.id = a.source_id
         WHERE a.id = ? AND a.status IN " . ASSET_PUBLIC_STATUS . " LIMIT 1"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_error('素材不存在或未公开', null, 404);
    }

    $stmt = $pdo->prepare('SELECT variant, format, width, height, bytes, path FROM asset_files WHERE asset_id = ? ORDER BY FIELD(variant, "original", "preview", "thumb"), width DESC');
    $stmt->execute([$id]);
    $files = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT t.name, t.slug, at.confidence FROM asset_tags at JOIN tags t ON t.id = at.tag_id WHERE at.asset_id = ? ORDER BY t.name');
    $stmt->execute([$id]);
    $tags = $stmt->fetchAll();

    json_success([
        'asset'   => [
            'id'           => (int)$row['id'],
            'title'        => $row['title'],
            'author'       => $row['author'],
            'kind'         => $row['kind'],
            'width'        => $row['width'] === null ? null : (int)$row['width'],
            'height'       => $row['height'] === null ? null : (int)$row['height'],
            'bytes'        => $row['bytes'] === null ? null : (int)$row['bytes'],
            'mime'         => $row['mime'],
            'thumb_path'   => $row['thumb_path'],
            'original_url' => $row['original_url'],
            'source_url'   => $row['source_url'],
            'license_url'  => $row['license_url'],
        ],
        'license' => license_view($row),
        'files'   => $files,
        'tags'    => $tags,
        'source'  => [
            'code'     => $row['source_code'],
            'name'     => $row['source_name'],
            'homepage' => $row['source_homepage'],
        ],
    ]);
}

/* ---------------- 列表 ---------------- */
$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = min(48, max(1, (int)($_GET['limit'] ?? 24)));
$q          = trim((string)($_GET['q'] ?? ''));
$kind       = trim((string)($_GET['kind'] ?? ''));
$license    = trim((string)($_GET['license'] ?? ''));
$sourceCode = trim((string)($_GET['source'] ?? ''));
$commercial = (int)($_GET['commercial'] ?? 0);

$where  = ['a.status IN ' . ASSET_PUBLIC_STATUS];
$params = [];

if ($q !== '') {
    $where[]  = 'a.title LIKE ?';
    $params[] = '%' . $q . '%';
}
if ($kind !== '') {
    $where[]  = 'a.kind = ?';
    $params[] = $kind;
}
if ($license !== '') {
    $where[]  = 'a.license_code = ?';
    $params[] = $license;
}
if ($sourceCode !== '') {
    $where[]  = 's.code = ?';
    $params[] = $sourceCode;
}
if ($commercial === 1) {
    $where[] = 'l.commercial_ok = 1 AND l.tier <= 1';
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM assets a JOIN sources s ON s.id = a.source_id JOIN licenses l ON l.code = a.license_code" . $whereSql
);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$offset = ($page - 1) * $limit;
$sql = "SELECT a.id, a.title, a.author, a.kind, a.license_code, a.license_url, a.source_url,
               a.thumb_path, a.original_url, a.width, a.height, a.bytes, a.mime, a.created_at,
               s.code AS source_code, s.name AS source_name,
               l.name AS license_name, l.commercial_ok, l.attribution_required, l.tier
        FROM assets a
        JOIN sources s ON s.id = a.source_id
        JOIN licenses l ON l.code = a.license_code" . $whereSql;
// LIMIT/OFFSET 为整数，已强转，无注入面
$sql .= ' ORDER BY a.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

foreach ($rows as &$r) {
    $r['id']           = (int)$r['id'];
    $r['width']        = $r['width'] === null ? null : (int)$r['width'];
    $r['height']       = $r['height'] === null ? null : (int)$r['height'];
    $r['bytes']        = $r['bytes'] === null ? null : (int)$r['bytes'];
    $r['commercial_ok']        = (int)$r['commercial_ok'] === 1;
    $r['attribution_required'] = (int)$r['attribution_required'] === 1;
    $r['tier']         = (int)$r['tier'];
    $r['download']     = (int)$r['tier'] <= 1;
}
unset($r);

json_success([
    'list'       => $rows,
    'total'      => $total,
    'page'       => $page,
    'pageSize'   => $limit,
    'totalPages' => (int)ceil($total / $limit),
]);
