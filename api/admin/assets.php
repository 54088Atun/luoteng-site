<?php
/**
 * api/admin/assets.php —— 后台「素材管理」
 *
 * GET    ?q=&kind=&license=&source=&status=&page=   素材列表 + 状态统计
 * PATCH  { id, status }                             published（上架）/ taken_down（下架）
 *
 * 权限：GET require_backend()（观察者只读）；写操作 require_admin() + verify_csrf()
 */
require __DIR__ . '/../config.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];
$isRead = $method === 'GET';

if ($isRead) {
    require_backend();
} else {
    require_admin();
    verify_csrf();
}

/* ================= GET 列表 ================= */
if ($isRead) {
    $q       = trim((string)($_GET['q'] ?? ''));
    $kind    = trim((string)($_GET['kind'] ?? ''));
    $license = trim((string)($_GET['license'] ?? ''));
    $source  = trim((string)($_GET['source'] ?? ''));
    $status  = trim((string)($_GET['status'] ?? ''));
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $per     = 20;

    $conds  = [];
    $params = [];

    if ($q !== '') {
        $conds[]  = '(a.title LIKE ? OR a.author LIKE ?)';
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
    }
    if ($kind !== '') {
        $conds[]  = 'a.kind = ?';
        $params[] = $kind;
    }
    if ($license !== '') {
        $conds[]  = 'a.license_code = ?';
        $params[] = $license;
    }
    if ($source !== '') {
        $conds[]  = 's.code = ?';
        $params[] = $source;
    }
    if ($status !== '') {
        $conds[]  = 'a.status = ?';
        $params[] = $status;
    }
    $where = $conds ? ' WHERE ' . implode(' AND ', $conds) : '';

    $totalStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM assets a
         JOIN sources s ON s.id = a.source_id
         JOIN licenses l ON l.code = a.license_code' . $where
    );
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT a.id, a.title, a.author, a.kind, a.license_code, a.license_url, a.source_url,
                a.thumb_path, a.original_url, a.width, a.height, a.bytes, a.mime, a.status,
                a.created_at, s.code AS source_code, s.name AS source_name, l.name AS license_name
         FROM assets a
         JOIN sources s ON s.id = a.source_id
         JOIN licenses l ON l.code = a.license_code'
        . $where
        . ' ORDER BY a.id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per
    );
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    // 状态统计（全部素材，不受筛选影响）
    $counts = ['total' => 0, 'published' => 0, 'license_checked' => 0, 'taken_down' => 0];
    foreach ($pdo->query('SELECT status, COUNT(*) c FROM assets GROUP BY status') as $row) {
        $counts['total'] += (int)$row['c'];
        if (isset($counts[$row['status']])) $counts[$row['status']] = (int)$row['c'];
    }

    json_out([
        'ok'         => true,
        'items'      => $items,
        'counts'     => $counts,
        'total'      => $total,
        'page'       => $page,
        'per_page'   => $per,
        'totalPages' => (int)ceil($total / $per),
    ]);
}

/* ================= PATCH 上架 / 下架 ================= */
if ($method === 'PATCH') {
    $data   = get_post();
    $id     = (int)($data['id'] ?? 0);
    $status = (string)($data['status'] ?? '');

    if ($id <= 0) json_out(['ok' => false, 'msg' => '素材ID无效'], 400);
    if (!in_array($status, ['published', 'taken_down'], true)) {
        json_out(['ok' => false, 'msg' => '状态无效'], 400);
    }

    $stmt = $pdo->prepare('SELECT id, title FROM assets WHERE id = ?');
    $stmt->execute([$id]);
    $asset = $stmt->fetch();
    if (!$asset) json_out(['ok' => false, 'msg' => '素材不存在'], 404);

    $pdo->prepare('UPDATE assets SET status = ? WHERE id = ?')->execute([$status, $id]);
    admin_log('update_asset_status', json_encode([
        'asset_id' => $id,
        'status'   => $status,
        'reviewer' => (int)$_SESSION['user_id'],
    ]));

    json_out(['ok' => true, 'status' => $status, 'msg' => $status === 'published' ? '已上架' : '已下架']);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
