<?php
/**
 * api/kb.php —— 知识库公开只读接口 + 写翻译保存
 *
 * 读接口：
 *   GET ?id=1                              取单条（content / tags / asset_ids JSON 解析 / 许可卡）
 *   GET ?page=1&limit=12&q=&type=          列表（只吐 status=published）
 *
 * 写接口（需登录）：
 *   POST ?action=save_translation
 *     body: { id, language, text }
 *     写回 ai_translation JSON 列（MySQL JSON_SET 按 language 键合并，null 变 {} 后再 set）
 *     同时置 ai_assisted=1（翻译也算 AI 辅助，与 artworks/announcements 粘性标记同口径）
 *     不做写授权以外的校验：翻译结果最终要人工过目，前端可以反复保存覆盖
 *
 * 复用：
 *   api/config.php → db() / get_post() / json_success() / json_error()
 *   api/license_lib.php → license_view()（同 assets.php 的许可卡口径）
 *
 * 门禁：
 *   只读端点无额外门禁；save_translation 只校验登录态 + 白名单 language，
 *   不做邮箱验证（翻译不写入正式发布内容）
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/license_lib.php';

$pdo = db();

/** 可对外的状态：只有 published 公开可见 */
const KB_PUBLIC_STATUS = "('published')";

/* ============================================================
 * 写：保存 AI 翻译
 * 链路：前端 KbDetailView → useAi.streamAiRequest('/ai-proxy.php', scene='kb_translate')
 *       → done 帧拿到 text → POST ?action=save_translation
 * ============================================================ */
$action = trim((string)($_GET['action'] ?? ''));
if ($action === 'save_translation') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_error('请用 POST', null, 405);
    }
    if (!isset($_SESSION['user_id'])) {
        json_error('请先登录', null, 401);
    }

    $body = get_post();
    $entryId  = (int)($body['id'] ?? 0);
    $language = strtolower(trim((string)($body['language'] ?? '')));
    $text     = trim((string)($body['text'] ?? ''));
    // 新版前端会把标题 / 标签 / 正文一起存成对象，旧客户端仍只传 text 字符串
    $data     = $body['data'] ?? null;

    if ($entryId <= 0)               { json_error('缺少 id'); }
    if ($language === '')            { json_error('缺少 language'); }
    if ($text === '' && !is_array($data)) { json_error('缺少 text'); }
    // 白名单：language 必须是 "xx" 或 "xx-yyy" 格式（最多 8 字符，ISO 639 + 可选脚本扩展）
    if (!preg_match('/^[a-z]{2}(-[a-z]{2,8})?$/', $language)) {
        json_error('language 格式不合法');
    }

    if (is_array($data)) {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || strlen($json) > 200000) {
            json_error('翻译内容过大或格式不合法');
        }
        // CAST(? AS JSON) 让对象按 JSON 存储，而不是被当成普通字符串
        $stmt = $pdo->prepare(
            "UPDATE kb_entries
             SET ai_translation = JSON_SET(COALESCE(ai_translation, JSON_OBJECT()), CONCAT('$.', ?), CAST(? AS JSON)),
                 ai_assisted = 1
             WHERE id = ?"
        );
        $stmt->execute([$language, $json, $entryId]);
    } else {
        // MySQL JSON_SET 合并到既有字典；COALESCE 把 NULL 变成 {} 再写
        $stmt = $pdo->prepare(
            "UPDATE kb_entries
             SET ai_translation = JSON_SET(COALESCE(ai_translation, JSON_OBJECT()), CONCAT('$.', ?), ?),
                 ai_assisted = 1
             WHERE id = ?"
        );
        $stmt->execute([$language, $text, $entryId]);
    }

    if ($stmt->rowCount() === 0) {
        // 译文与原值相同时 MySQL 也返回 0 行，不能直接判成「条目不存在」
        $exists = $pdo->prepare('SELECT 1 FROM kb_entries WHERE id = ? LIMIT 1');
        $exists->execute([$entryId]);
        if (!$exists->fetchColumn()) {
            json_error('条目不存在', null, 404);
        }
    }

    json_success(['id' => $entryId, 'language' => $language]);
    exit;
}

/* ============================================================
 * 详情
 * ============================================================ */
$id = (int)($_GET['id'] ?? 0);
if ($id > 0) {
    $stmt = $pdo->prepare(
        "SELECT k.*, l.name AS license_name, l.commercial_ok, l.attribution_required, l.tier
         FROM kb_entries k
         LEFT JOIN licenses l ON l.code = k.license_code
         WHERE k.id = ? AND k.status IN " . KB_PUBLIC_STATUS . " LIMIT 1"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_error('条目不存在或未公开', null, 404);
    }

    // 解析 JSON 列；json_decode 失败兜底为 [] / null
    $tags         = json_decode($row['tags'] ?? 'null', true) ?: [];
    $assetIds     = json_decode($row['asset_ids'] ?? 'null', true) ?: [];
    $aiTranslation = json_decode($row['ai_translation'] ?? 'null', true) ?: null;

    // 许可卡：license_view() 期望的字段与 assets 行一致。
    // 知识条目没有外部来源页，source_url 用本站条目地址，让署名模板的 {source}
    // 有可点击的实际出处（而非渲染出 "via " 空尾巴）。
    $license = license_view([
        'license_code' => $row['license_code'],
        'license_url'  => '',
        'title'        => $row['title'],
        'author'       => $row['author'],
        'source_url'   => 'https://www.luoteng.top/kb/' . (int)$row['id'],
    ]);
    // 从 licenses 表补齐 tier / commercial_ok（license_view 内部只算 template，不做 JOIN）
    if ($row['license_name'] !== null) {
        $license['name']        = $row['license_name'];
        $license['commercial']  = (int)$row['commercial_ok'] === 1;
        $license['attribution'] = (int)$row['attribution_required'] === 1;
        $license['tier']        = (int)$row['tier'];
    }

    // 相关条目：同类型优先，不足时用其他类型的最新条目补齐（排除自身）。
    // 早期语料只有几条、且类型互不相同时，纯同类型会得到空列表，页面上就少了连读入口。
    $stmt = $pdo->prepare(
        "SELECT id, type, title, summary FROM kb_entries
         WHERE status IN " . KB_PUBLIC_STATUS . " AND id <> ?
         ORDER BY (type = ?) DESC, published_at DESC, id DESC LIMIT 4"
    );
    $stmt->execute([$id, $row['type']]);
    $related = [];
    foreach ($stmt->fetchAll() as $r) {
        $related[] = [
            'id'      => (int)$r['id'],
            'type'    => (string)$r['type'],
            'title'   => (string)$r['title'],
            'summary' => (string)($r['summary'] ?? ''),
        ];
    }

    json_success([
        'entry' => [
            'id'             => (int)$row['id'],
            'type'           => $row['type'],
            'title'          => $row['title'],
            'summary'        => $row['summary'],
            'content'        => $row['content'],
            'author'         => $row['author'],
            'license_code'   => $row['license_code'],
            'asset_ids'      => $assetIds,
            'tags'           => $tags,
            'ai_translation' => $aiTranslation,
            'ai_assisted'    => (int)$row['ai_assisted'] === 1,
            'published_at'   => $row['published_at'],
        ],
        'license' => $license,
        'related' => $related,
    ]);
}

/* ============================================================
 * 列表
 * ============================================================ */
api_cache_enable('kb-list');
$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = min(24, max(1, (int)($_GET['limit'] ?? 12)));
$q     = trim((string)($_GET['q'] ?? ''));
$type  = trim((string)($_GET['type'] ?? ''));

$where  = ['k.status IN ' . KB_PUBLIC_STATUS];
$params = [];
$orderSql = ' ORDER BY k.published_at DESC';

if ($q !== '') {
    // 优先用 kb_chunks 的 ngram 全文召回（方案 §9.3）；未迁移 / 无命中时回退 LIKE
    $hitIds = kb_search_entry_ids($pdo, $q);
    if ($hitIds !== []) {
        $placeholders = implode(',', array_fill(0, count($hitIds), '?'));
        $where[]  = "k.id IN ({$placeholders})";
        $params   = array_merge($params, $hitIds);
        $orderSql = ' ORDER BY FIELD(k.id, ' . implode(',', $hitIds) . ')';
    } else {
        $where[]  = '(k.title LIKE ? OR k.summary LIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
}
if ($type !== '' && in_array($type, ['knowledge','tutorial','case','faq'], true)) {
    $where[]  = 'k.type = ?';
    $params[] = $type;
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM kb_entries k" . $whereSql);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$offset = ($page - 1) * $limit;

$sql = "SELECT k.id, k.type, k.title, k.summary, k.author, k.license_code, k.tags, k.published_at,
               l.name AS license_name
        FROM kb_entries k
        LEFT JOIN licenses l ON l.code = k.license_code"
       . $whereSql
       . $orderSql . ' LIMIT ' . $limit . ' OFFSET ' . $offset;

// WHERE 段带 ? 占位符，必须 prepare + execute 传参；
// 用 query() 直跑会在带筛选条件时抛 500（LIMIT/OFFSET 已强转整数，无注入面）
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

foreach ($rows as &$r) {
    $r['id']   = (int)$r['id'];
    $r['tags'] = json_decode($r['tags'] ?? 'null', true) ?: [];
}
unset($r);

json_success([
    'list'       => $rows,
    'total'      => $total,
    'page'       => $page,
    'pageSize'   => $limit,
    'totalPages' => (int)ceil($total / $limit),
]);

/**
 * 用切片全文索引找命中的条目 id（按相关度倒序）。
 *
 * 返回空数组代表「没有可用的切片结果」：可能是表未迁移、全文索引不可用，
 * 或查询词确实无命中，调用方统一回退到 kb_entries 的 LIKE 匹配。
 */
function kb_search_entry_ids(PDO $pdo, string $q, int $limit = 200): array
{
    $q = trim($q);
    if ($q === '') return [];
    $limit = max(1, min(500, $limit));

    try {
        $stmt = $pdo->prepare(
            "SELECT d.entry_id,
                    MAX(MATCH(c.heading, c.content) AGAINST (? IN NATURAL LANGUAGE MODE)) AS score
             FROM kb_chunks c
             JOIN kb_docs d ON d.id = c.doc_id
             WHERE d.status = 'active' AND d.entry_id IS NOT NULL
             GROUP BY d.entry_id
             HAVING score > 0
             ORDER BY score DESC
             LIMIT {$limit}"
        );
        $stmt->execute([$q]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $entryId = (int)($row['entry_id'] ?? 0);
            if ($entryId > 0) $ids[] = $entryId;
        }
        return $ids;
    } catch (Throwable $e) {
        return [];
    }
}
