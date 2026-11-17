<?php
/**
 * api/assets.php —— 素材库公开只读接口
 *
 * GET ?id=123                                 取单条（含许可卡、文件、标签）
 * GET ?page=1&limit=24&q=&kind=&license=&commercial=1&source=&topic=&ratio=&sort=
 *      sort ∈ latest（默认）| quality | relevance
 *      relevance 需 q 至少 2 字（ngram 最小分词为 2），否则回落 quality
 *      topic ∈ 受控题材 code（landscape / people / ... / other）
 * GET ?action=filters                         取筛选项（许可 / 来源 / 类型 / 题材及各自计数）
 *
 * 只暴露 status ∈ (license_checked, published) 的素材；
 * 许可卡统一走 api/license_lib.php，不在前端重写规则。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/license_lib.php';
require_once __DIR__ . '/../crawler/lib/asset_topics.php';

$pdo = db();

/** 可对外的状态：已过许可闸或已上架 */
const ASSET_PUBLIC_STATUS = "('license_checked','published')";

/** 形式固定顺序：即使当前计数为 0 也完整展示 */
const ASSET_KINDS = ['photo', 'illustration', 'icon', 'texture', 'model', 'audio', 'video', 'other'];

/** topic-<code> → <code>；非受控题材返回 null */
function asset_topic_code(string $slug): ?string {
    if (strncmp($slug, 'topic-', 6) !== 0) return null;
    $code = substr($slug, 6);
    return asset_topic_is_valid($code) ? $code : null;
}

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

    // 受控题材与普通标签分开返回：普通标签的数组下标要与 AI 翻译结果一一对应
    $stmt = $pdo->prepare('SELECT t.name, t.slug, at.confidence FROM asset_tags at JOIN tags t ON t.id = at.tag_id WHERE at.asset_id = ? ORDER BY t.name');
    $stmt->execute([$id]);
    $tagRows = $stmt->fetchAll();
    $tags = [];
    $topic = null;
    $definitions = asset_topic_definitions();
    foreach ($tagRows as $tagRow) {
        $code = asset_topic_code((string)$tagRow['slug']);
        if ($code !== null) {
            if ($topic === null) $topic = $code;
            continue;
        }
        $tags[] = $tagRow;
    }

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
        'topic'   => $topic === null ? null : ['code' => $topic, 'name' => $definitions[$topic]],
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

    $kindCounts = [];
    $stmt = $pdo->query(
        'SELECT a.kind, COUNT(*) AS cnt FROM assets a
         WHERE a.status IN ' . ASSET_PUBLIC_STATUS . '
         GROUP BY a.kind'
    );
    foreach ($stmt->fetchAll() as $r) {
        $kindCounts[(string)$r['kind']] = (int)$r['cnt'];
    }
    $kinds = [];
    foreach (ASSET_KINDS as $code) {
        $kinds[] = ['code' => $code, 'count' => $kindCounts[$code] ?? 0];
    }

    // 题材计数按公开状态统计；20 个受控题材始终完整返回，计数为 0 也保留
    $topicCounts = [];
    $stmt = $pdo->query(
        "SELECT t.slug, COUNT(DISTINCT at.asset_id) AS cnt
         FROM tags t
         JOIN asset_tags at ON at.tag_id = t.id
         JOIN assets a ON a.id = at.asset_id
         WHERE t.slug LIKE 'topic-%' AND a.status IN " . ASSET_PUBLIC_STATUS . '
         GROUP BY t.slug'
    );
    foreach ($stmt->fetchAll() as $r) {
        $code = asset_topic_code((string)$r['slug']);
        if ($code !== null) $topicCounts[$code] = (int)$r['cnt'];
    }
    $topics = [];
    foreach (asset_topic_definitions() as $code => $name) {
        $topics[] = ['code' => $code, 'name' => $name, 'count' => $topicCounts[$code] ?? 0];
    }

    json_success([
        'licenses' => $licenses,
        'sources'  => $sources,
        'kinds'    => $kinds,
        'topics'   => $topics,
    ]);
}

/* ---------------- 列表 ---------------- */
api_cache_enable('assets-list');
$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = min(48, max(1, (int)($_GET['limit'] ?? 24)));
$q          = trim((string)($_GET['q'] ?? ''));
$kind       = trim((string)($_GET['kind'] ?? ''));
$license    = trim((string)($_GET['license'] ?? ''));
$sourceCode = trim((string)($_GET['source'] ?? ''));
$topic      = trim((string)($_GET['topic'] ?? ''));
$ratio      = trim((string)($_GET['ratio'] ?? ''));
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
if ($topic !== '' && asset_topic_is_valid($topic)) {
    // 每条素材只有一个受控题材，用 EXISTS 避免 JOIN 造成重复行
    $where[]  = 'EXISTS (SELECT 1 FROM asset_tags at2 JOIN tags t2 ON t2.id = at2.tag_id WHERE at2.asset_id = a.id AND t2.slug = ?)';
    $params[] = asset_topic_db_slug($topic);
}
if ($ratio !== '' && in_array($ratio, ['landscape', 'portrait', 'square', 'wide'], true)) {
    // 宽高缺失的行无法判断比例，直接排除，避免它们混进任何一档
    $where[] = 'a.width IS NOT NULL AND a.height IS NOT NULL AND a.height > 0';
    if ($ratio === 'landscape') {
        $where[] = 'a.width > a.height * 1.05';
    } elseif ($ratio === 'portrait') {
        $where[] = 'a.height > a.width * 1.05';
    } elseif ($ratio === 'square') {
        // 与横/竖的阈值衔接：0.95〜1.05 视为方图，不重叠也不留空档
        $where[] = 'a.width BETWEEN a.height * 0.95 AND a.height * 1.05';
    } else {
        $where[] = 'a.width >= a.height * 2';
    }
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

// 当前页题材一次性批量取回，避免逐条查询（N+1）
$topicMap = [];
if ($rows !== []) {
    $ids = array_map(static fn(array $r): int => (int)$r['id'], $rows);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT at.asset_id, t.slug FROM asset_tags at
          JOIN tags t ON t.id = at.tag_id
          WHERE at.asset_id IN ({$in}) AND t.slug LIKE 'topic-%'"
    );
    $stmt->execute($ids);
    $definitions = asset_topic_definitions();
    foreach ($stmt->fetchAll() as $tr) {
        $code = asset_topic_code((string)$tr['slug']);
        if ($code !== null) {
            $topicMap[(int)$tr['asset_id']] = ['code' => $code, 'name' => $definitions[$code]];
        }
    }
}
foreach ($rows as &$r) {
    $topicRow = $topicMap[$r['id']] ?? null;
    $r['topic']      = $topicRow['code'] ?? null;
    $r['topic_name'] = $topicRow['name'] ?? null;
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
