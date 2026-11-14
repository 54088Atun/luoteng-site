<?php
/**
 * api/assets.php —— 素材库公开只读接口
 *
 * GET ?id=123                                 取单条（含许可卡、文件、标签）
 * GET ?page=1&limit=24&q=&kind=&license=&commercial=1&source=&sort=
 *      sort ∈ latest（默认）| quality | relevance
 *      relevance 需 q 至少 2 字（ngram 最小分词为 2），否则回落 quality
 * GET ?action=filters                         取筛选项（许可 / 来源 / 类型及各自计数）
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

/* ---------------- 筛选项 ---------------- */
// 许可/来源/类型的选项与计数都按公开状态统计，避免下拉里出现点进去是空列表的项
if (($_GET['action'] ?? '') === 'filters') {
    $licenseMeta = [];
    foreach ($pdo->query('SELECT code, name, tier, commercial_ok FROM licenses ORDER BY tier, code')->fetchAll() as $l) {
        $licenseMeta[(string)$l['code']] = $l;
    }

    $licenses = [];
    $stmt = $pdo->query(
        'SELECT a.license_code AS code, COUNT(*) AS cnt FROM assets a
         WHERE a.status IN ' . ASSET_PUBLIC_STATUS . '
         GROUP BY a.license_code ORDER BY cnt DESC, a.license_code'
    );
    foreach ($stmt->fetchAll() as $r) {
        $code = (string)$r['code'];
        $meta = $licenseMeta[$code] ?? null;
        $licenses[] = [
            'code'          => $code,
            'name'          => $meta ? (string)$meta['name'] : $code,
            'tier'          => $meta ? (int)$meta['tier'] : 9,
            'commercial_ok' => $meta ? (int)$meta['commercial_ok'] === 1 : false,
            'count'         => (int)$r['cnt'],
        ];
    }

    $sources = [];
    $stmt = $pdo->query(
        'SELECT s.code, s.name, COUNT(*) AS cnt FROM assets a JOIN sources s ON s.id = a.source_id
         WHERE a.status IN ' . ASSET_PUBLIC_STATUS . '
         GROUP BY s.id, s.code, s.name ORDER BY cnt DESC, s.code'
    );
    foreach ($stmt->fetchAll() as $r) {
        $sources[] = ['code' => (string)$r['code'], 'name' => (string)$r['name'], 'count' => (int)$r['cnt']];
    }

    $kinds = [];
    $stmt = $pdo->query(
        'SELECT a.kind, COUNT(*) AS cnt FROM assets a
         WHERE a.status IN ' . ASSET_PUBLIC_STATUS . '
         GROUP BY a.kind ORDER BY cnt DESC'
    );
    foreach ($stmt->fetchAll() as $r) {
        $kinds[] = ['code' => (string)$r['kind'], 'count' => (int)$r['cnt']];
    }

    json_success(['licenses' => $licenses, 'sources' => $sources, 'kinds' => $kinds]);
}

/* ---------------- 列表 ---------------- */
$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = min(48, max(1, (int)($_GET['limit'] ?? 24)));
$q          = trim((string)($_GET['q'] ?? ''));
$kind       = trim((string)($_GET['kind'] ?? ''));
$license    = trim((string)($_GET['license'] ?? ''));
$sourceCode = trim((string)($_GET['source'] ?? ''));
$commercial = (int)($_GET['commercial'] ?? 0);
$sort       = trim((string)($_GET['sort'] ?? ''));
if (!in_array($sort, ['latest', 'quality', 'relevance'], true)) {
    $sort = 'latest';
}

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
// 排序：白名单外的值已在上面回落为 latest；LIMIT/OFFSET 为整数，无注入面
$listParams = $params;
$orderSql = ' ORDER BY a.id DESC';
if ($sort === 'quality') {
    $orderSql = ' ORDER BY a.quality_score DESC, a.id DESC';
} elseif ($sort === 'relevance') {
    // ngram 最小分词为 2 字；单字查询用 MATCH 恒为 0，直接回落质量分而不是空转
    if ($q !== '' && mb_strlen($q, 'UTF-8') >= 2) {
        $orderSql = ' ORDER BY MATCH(a.title) AGAINST (? IN NATURAL LANGUAGE MODE) DESC, a.quality_score DESC, a.id DESC';
        $listParams[] = $q;
    } else {
        // 回传实际生效的排序，避免前端以为走了相关度
        $sort = 'quality';
        $orderSql = ' ORDER BY a.quality_score DESC, a.id DESC';
    }
}
$sql .= $orderSql . ' LIMIT ' . $limit . ' OFFSET ' . $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($listParams);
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
    'sort'       => $sort,
]);
