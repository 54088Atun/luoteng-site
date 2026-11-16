<?php
/**
 * api/admin/kb.php —— 知识库条目管理（后台）
 *
 * GET  ?action=meta                    许可字典 + 条目类型（编辑弹窗选项）
 * GET  ?id=1                           单条（含草稿）
 * GET  ?page=1&status=&type=&q=        列表（含草稿）
 * POST {action:'save', ...}            新建 / 更新
 * POST {action:'status', id, status}   发布 / 下架（draft|published）
 * POST {action:'delete', id}           删除（仅草稿）
 *
 * 权限：require_admin()。超管天然放行；普通管理员需勾选「知识库」模块（ADMIN_MODULES 的 kb）。
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../kb_chunk_lib.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

require_admin();

const KB_ADMIN_TYPES = ['knowledge', 'tutorial', 'case', 'faq'];

/** 统一取出并校验提交字段 */
function kb_admin_payload(array $body): array
{
    $type = (string)($body['type'] ?? 'knowledge');
    if (!in_array($type, KB_ADMIN_TYPES, true)) $type = 'knowledge';

    $tags = $body['tags'] ?? [];
    if (is_string($tags)) {
        $tags = array_filter(array_map('trim', explode(',', $tags)), static fn($t) => $t !== '');
    }
    $tags = is_array($tags) ? array_values(array_slice(array_map('strval', $tags), 0, 20)) : [];

    $assetIds = [];
    foreach ((array)($body['asset_ids'] ?? []) as $aid) {
        $aid = (int)$aid;
        if ($aid > 0) $assetIds[] = $aid;
    }
    $assetIds = array_values(array_unique($assetIds));

    return [
        'type'         => $type,
        'title'        => trim((string)($body['title'] ?? '')),
        'summary'      => trim((string)($body['summary'] ?? '')),
        'content'      => (string)($body['content'] ?? ''),
        'author'       => trim((string)($body['author'] ?? '')),
        'license_code' => trim((string)($body['license_code'] ?? 'by')),
        'tags'         => $tags,
        'asset_ids'    => $assetIds,
        'status'       => (string)($body['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
    ];
}

/* ---------------- 选项 ---------------- */
if ($method === 'GET' && (string)($_GET['action'] ?? '') === 'meta') {
    $licenses = [];
    foreach ($pdo->query('SELECT code, name, tier FROM licenses ORDER BY tier, code')->fetchAll() as $l) {
        $licenses[] = ['code' => (string)$l['code'], 'name' => (string)$l['name'], 'tier' => (int)$l['tier']];
    }
    json_out(['ok' => true, 'licenses' => $licenses, 'types' => KB_ADMIN_TYPES]);
}

/* ---------------- 单条 ---------------- */
if ($method === 'GET' && (int)($_GET['id'] ?? 0) > 0) {
    $stmt = $pdo->prepare('SELECT * FROM kb_entries WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_GET['id']]);
    $row = $stmt->fetch();
    if (!$row) json_out(['ok' => false, 'msg' => '条目不存在'], 404);

    json_out(['ok' => true, 'entry' => [
        'id'           => (int)$row['id'],
        'type'         => (string)$row['type'],
        'title'        => (string)$row['title'],
        'summary'      => (string)$row['summary'],
        'content'      => (string)$row['content'],
        'author'       => (string)$row['author'],
        'license_code' => (string)$row['license_code'],
        'tags'         => json_decode((string)($row['tags'] ?? 'null'), true) ?: [],
        'asset_ids'    => json_decode((string)($row['asset_ids'] ?? 'null'), true) ?: [],
        'status'       => (string)$row['status'],
        'published_at' => $row['published_at'],
        'updated_at'   => $row['updated_at'],
    ]]);
}

/* ---------------- 列表 ---------------- */
if ($method === 'GET') {
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = min(50, max(1, (int)($_GET['limit'] ?? 20)));
    $status = trim((string)($_GET['status'] ?? ''));
    $type   = trim((string)($_GET['type'] ?? ''));
    $q      = trim((string)($_GET['q'] ?? ''));

    $where  = ['1=1'];
    $params = [];
    if (in_array($status, ['draft', 'published'], true)) {
        $where[]  = 'k.status = ?';
        $params[] = $status;
    }
    if (in_array($type, KB_ADMIN_TYPES, true)) {
        $where[]  = 'k.type = ?';
        $params[] = $type;
    }
    if ($q !== '') {
        $where[]  = '(k.title LIKE ? OR k.summary LIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM kb_entries k' . $whereSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $offset = ($page - 1) * $limit;
    $stmt = $pdo->prepare(
        'SELECT k.id, k.type, k.title, k.summary, k.status, k.published_at, k.updated_at
         FROM kb_entries k' . $whereSql . '
         ORDER BY k.updated_at DESC, k.id DESC
         LIMIT ' . $limit . ' OFFSET ' . $offset
    );
    $stmt->execute($params);

    $list = [];
    foreach ($stmt->fetchAll() as $r) {
        $list[] = [
            'id'           => (int)$r['id'],
            'type'         => (string)$r['type'],
            'title'        => (string)$r['title'],
            'summary'      => (string)$r['summary'],
            'status'       => (string)$r['status'],
            'published_at' => $r['published_at'],
            'updated_at'   => (string)$r['updated_at'],
        ];
    }

    json_out([
        'ok'         => true,
        'list'       => $list,
        'total'      => $total,
        'page'       => $page,
        'pageSize'   => $limit,
        'totalPages' => (int)ceil($total / max(1, $limit)),
    ]);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'msg' => '不支持的方法'], 405);
}

verify_csrf();
$body   = get_post();
$action = (string)($body['action'] ?? 'save');

/* ---------------- 发布 / 下架 ---------------- */
if ($action === 'status') {
    $id     = (int)($body['id'] ?? 0);
    $status = (string)($body['status'] ?? '');
    if ($id <= 0) json_out(['ok' => false, 'msg' => '缺少条目ID'], 422);
    if (!in_array($status, ['draft', 'published'], true)) {
        json_out(['ok' => false, 'msg' => '状态不合法'], 422);
    }

    // 首次发布才写 published_at，重复发布 / 下架再上架都保留最初时间
    if ($status === 'published') {
        $stmt = $pdo->prepare(
            "UPDATE kb_entries SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id = ?"
        );
    } else {
        $stmt = $pdo->prepare("UPDATE kb_entries SET status = 'draft' WHERE id = ?");
    }
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) json_out(['ok' => false, 'msg' => '条目不存在'], 404);

    admin_log('kb_status', json_encode(['id' => $id, 'status' => $status]));
    json_out(['ok' => true, 'msg' => $status === 'published' ? '已发布' : '已下架']);
}

/* ---------------- 删除（仅草稿） ---------------- */
if ($action === 'delete') {
    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => '缺少条目ID'], 422);

    $stmt = $pdo->prepare('SELECT status, title FROM kb_entries WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) json_out(['ok' => false, 'msg' => '条目不存在'], 404);
    if ((string)$row['status'] === 'published') {
        json_out(['ok' => false, 'msg' => '已发布条目请先下架再删除'], 422);
    }

    $pdo->prepare('DELETE FROM kb_entries WHERE id = ?')->execute([$id]);
    admin_log('kb_delete', json_encode(['id' => $id, 'title' => $row['title']]));
    json_out(['ok' => true, 'msg' => '已删除']);
}

/* ---------------- 新建 / 更新 ---------------- */
$data = kb_admin_payload($body);
$id   = (int)($body['id'] ?? 0);

if ($data['title'] === '') json_out(['ok' => false, 'msg' => '标题不能为空'], 422);
if (mb_strlen($data['title'], 'UTF-8') > 200) json_out(['ok' => false, 'msg' => '标题最多 200 字'], 422);
if (mb_strlen($data['summary'], 'UTF-8') > 500) json_out(['ok' => false, 'msg' => '摘要最多 500 字'], 422);
if ($data['status'] === 'published' && trim($data['content']) === '') {
    json_out(['ok' => false, 'msg' => '发布前需要填写正文'], 422);
}

$stmt = $pdo->prepare('SELECT 1 FROM licenses WHERE code = ? LIMIT 1');
$stmt->execute([$data['license_code']]);
if (!$stmt->fetchColumn()) json_out(['ok' => false, 'msg' => '许可代码不存在'], 422);

$tagsJson  = json_encode($data['tags'], JSON_UNESCAPED_UNICODE);
$assetsJson = json_encode($data['asset_ids'] ?: null, JSON_UNESCAPED_UNICODE);

try {
    if ($id > 0) {
        $stmt = $pdo->prepare(
            'UPDATE kb_entries SET type = ?, title = ?, summary = ?, content = ?, author = ?,
                    license_code = ?, tags = ?, asset_ids = ?, status = ?,
                    published_at = CASE WHEN ? = \'published\' THEN COALESCE(published_at, NOW()) ELSE published_at END
             WHERE id = ?'
        );
        $stmt->execute([
            $data['type'], $data['title'], $data['summary'], $data['content'], $data['author'],
            $data['license_code'], $tagsJson, $assetsJson, $data['status'],
            $data['status'], $id,
        ]);
        if ($stmt->rowCount() === 0) {
            // rowCount 为 0 也可能是内容未变，先确认条目是否存在
            $chk = $pdo->prepare('SELECT 1 FROM kb_entries WHERE id = ?');
            $chk->execute([$id]);
            if (!$chk->fetchColumn()) json_out(['ok' => false, 'msg' => '条目不存在'], 404);
        }
        admin_log('kb_update', json_encode(['id' => $id, 'title' => $data['title']]));
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO kb_entries (type, title, summary, content, author, license_code, tags, asset_ids, status, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['type'], $data['title'], $data['summary'], $data['content'], $data['author'],
            $data['license_code'], $tagsJson, $assetsJson, $data['status'],
            $data['status'] === 'published' ? date('Y-m-d H:i:s') : null,
        ]);
        $id = (int)$pdo->lastInsertId();
        admin_log('kb_create', json_encode(['id' => $id, 'title' => $data['title']]));
    }

    // 条目正文变更后同步来源文档与切片；未执行 kb_docs 迁移的库只记录日志，不阻断保存
    kb_docs_sync_entry($pdo, $id, $data);
} catch (PDOException $e) {
    if ((int)$e->errorInfo[1] === 1062) {
        json_out(['ok' => false, 'msg' => '同名条目已存在，请改标题'], 422);
    }
    safe_error('kb_admin save: ' . $e->getMessage(), '保存失败，请稍后重试');
}

json_out(['ok' => true, 'id' => $id, 'status' => $data['status'], 'msg' => '已保存']);

/**
 * 把条目同步为 kb_docs 来源文档并重建切片。
 *
 * 后台保存不应因迁移缺失而失败：表不存在或切片异常只记日志，条目本身已保存成功。
 * source_url 用站内条目地址，保证四要素里的「来源」始终可点击。
 */
function kb_docs_sync_entry(PDO $pdo, int $entryId, array $data): void
{
    if ($entryId <= 0) return;

    try {
        $sourceUrl = 'https://www.luoteng.top/kb/' . $entryId;
        $content   = (string)$data['content'];

        $upsert = $pdo->prepare(
            "INSERT INTO kb_docs
                (entry_id, doc_type, title, author, publisher, language,
                 license_code, license_url, source_url, content, content_hash, status, fetched_at)
             VALUES (?, 'entry', ?, ?, '陆筒分享', 'zh', ?, '', ?, ?, SHA2(?, 256), 'active', NOW())
             ON DUPLICATE KEY UPDATE
                title        = VALUES(title),
                author       = VALUES(author),
                license_code = VALUES(license_code),
                source_url   = VALUES(source_url),
                content      = VALUES(content),
                content_hash = VALUES(content_hash)"
        );
        $upsert->execute([
            $entryId,
            (string)$data['title'],
            (string)$data['author'],
            (string)$data['license_code'],
            $sourceUrl,
            $content,
            $content,
        ]);

        $find = $pdo->prepare('SELECT id FROM kb_docs WHERE entry_id = ? LIMIT 1');
        $find->execute([$entryId]);
        $docId = (int)$find->fetchColumn();
        if ($docId <= 0) return;

        $chunks = kb_chunk_split($content);

        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM kb_chunks WHERE doc_id = ?')->execute([$docId]);
        $insert = $pdo->prepare(
            'INSERT INTO kb_chunks (doc_id, seq, heading, anchor, content, char_count)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($chunks as $i => $chunk) {
            $insert->execute([
                $docId,
                $i + 1,
                $chunk['heading'],
                $chunk['anchor'],
                $chunk['content'],
                $chunk['char_count'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('kb_docs_sync_entry(' . $entryId . '): ' . $e->getMessage());
    }
}
