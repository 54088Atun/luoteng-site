<?php
/**
 * api/admin/complaints.php —— 投诉工单（后台，W11）
 *
 * GET  ?action=summary                      计数：待受理 / 处理中 / 超时 / 近 30 天已处置
 * GET  ?action=list&status=&type=&q=&page=  工单列表（20/页，含 SLA 状态）
 * POST { action:'handle', id, status, note?, disposition? }
 *      status      = processing | resolved | rejected
 *      disposition = none | takedown | restored
 *
 * 规则：
 * - 首次处理自动写 first_response_at，SLA 以 48 小时计（见 api/complaint_lib.php）；
 * - 下架只在这里发生：记录下架前状态到 asset_prev_status，恢复时按原状态回滚；
 * - 全部写操作 require_admin + CSRF + admin_log，权限键 complaints。
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../complaint_lib.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

require_admin();

/** 工单行 → 前端结构 */
function complaint_admin_row(array $r): array
{
    $sla = complaint_sla_state($r);
    return [
        'id'                => (int)$r['id'],
        'complaint_no'      => (string)$r['complaint_no'],
        'asset_id'          => $r['asset_id'] !== null ? (int)$r['asset_id'] : null,
        'asset_title'       => (string)($r['asset_title'] ?? ''),
        'user_id'           => $r['user_id'] !== null ? (int)$r['user_id'] : null,
        'username'          => (string)($r['username'] ?? ''),
        'contact'           => (string)$r['contact'],
        'claim_type'        => (string)$r['claim_type'],
        'claim_label'       => complaint_claim_label((string)$r['claim_type']),
        'content'           => (string)$r['content'],
        'evidence_url'      => (string)($r['evidence_url'] ?? ''),
        'status'            => (string)$r['status'],
        'status_label'      => complaint_status_label((string)$r['status']),
        'action'            => (string)$r['action'],
        'resolution_note'   => (string)($r['resolution_note'] ?? ''),
        'created_at'        => (string)$r['created_at'],
        'first_response_at' => $r['first_response_at'] ? (string)$r['first_response_at'] : null,
        'resolved_at'       => $r['resolved_at'] ? (string)$r['resolved_at'] : null,
        'sla_due_at'        => $sla['due_at'],
        'sla_overdue'       => $sla['overdue'],
        'sla_hours_left'    => $sla['hours_left'],
    ];
}

/* ---------------- GET ---------------- */
if ($method === 'GET') {
    $action = (string)($_GET['action'] ?? 'list');

    if ($action === 'summary') {
        $open = "(status IN ('pending','processing') AND first_response_at IS NULL
                  AND created_at < DATE_SUB(NOW(), INTERVAL " . COMPLAINT_SLA_HOURS . " HOUR))";
        json_out([
            'ok' => true,
            'summary' => [
                'pending'      => (int)$pdo->query("SELECT COUNT(*) FROM complaints WHERE status = 'pending'")->fetchColumn(),
                'processing'   => (int)$pdo->query("SELECT COUNT(*) FROM complaints WHERE status = 'processing'")->fetchColumn(),
                'overdue'      => (int)$pdo->query("SELECT COUNT(*) FROM complaints WHERE {$open}")->fetchColumn(),
                'resolved_30d' => (int)$pdo->query(
                    "SELECT COUNT(*) FROM complaints WHERE status IN ('resolved','rejected')
                     AND resolved_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
                )->fetchColumn(),
            ],
            'sla_hours' => COMPLAINT_SLA_HOURS,
        ]);
    }

    if ($action !== 'list') json_out(['ok' => false, 'msg' => '未知操作'], 400);

    $where  = [];
    $params = [];
    $status = trim((string)($_GET['status'] ?? ''));
    if ($status === 'overdue') {
        $where[] = "status IN ('pending','processing') AND first_response_at IS NULL
                    AND created_at < DATE_SUB(NOW(), INTERVAL " . COMPLAINT_SLA_HOURS . ' HOUR)';
    } elseif (in_array($status, ['pending', 'processing', 'resolved', 'rejected'], true)) {
        $where[]  = 'c.status = ?';
        $params[] = $status;
    }

    $type = trim((string)($_GET['type'] ?? ''));
    if (in_array($type, complaint_claim_types(), true)) {
        $where[]  = 'c.claim_type = ?';
        $params[] = $type;
    }

    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
        $where[]  = '(c.complaint_no LIKE ? OR c.contact LIKE ? OR a.title LIKE ?)';
        $like     = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $page = max(1, (int)($_GET['page'] ?? 1));
    $size = 20;
    $sql  = 'FROM complaints c
             LEFT JOIN assets a ON a.id = c.asset_id
             LEFT JOIN users u ON u.id = c.user_id';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);

    $count = $pdo->prepare('SELECT COUNT(*) ' . $sql);
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT c.*, a.title AS asset_title, u.username ' . $sql .
        ' ORDER BY (c.status IN (\'pending\',\'processing\')) DESC, c.id DESC LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size)
    );
    $stmt->execute($params);

    json_out([
        'ok'          => true,
        'complaints'  => array_map('complaint_admin_row', $stmt->fetchAll() ?: []),
        'total'       => $total,
        'page'        => $page,
        'pages'       => max(1, (int)ceil($total / $size)),
        'sla_hours'   => COMPLAINT_SLA_HOURS,
    ]);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'msg' => '不支持的方法'], 405);
}

verify_csrf();
$body   = get_post();
$action = (string)($body['action'] ?? '');

if ($action !== 'handle') {
    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

$id          = (int)($body['id'] ?? 0);
$status      = (string)($body['status'] ?? '');
$disposition = (string)($body['disposition'] ?? 'none');
$note        = trim((string)($body['note'] ?? ''));

if ($id <= 0) json_out(['ok' => false, 'msg' => '缺少工单 ID'], 422);
if (!in_array($status, ['processing', 'resolved', 'rejected'], true)) {
    json_out(['ok' => false, 'msg' => '状态不正确'], 422);
}
if (!in_array($disposition, ['none', 'takedown', 'restored'], true)) {
    json_out(['ok' => false, 'msg' => '处置动作不正确'], 422);
}
if (in_array($status, ['resolved', 'rejected'], true) && mb_strlen($note, 'UTF-8') < 4) {
    json_out(['ok' => false, 'msg' => '结案请填写至少 4 个字的处置说明'], 422);
}
if (mb_strlen($note, 'UTF-8') > 500) {
    json_out(['ok' => false, 'msg' => '处置说明最多 500 字'], 422);
}

$stmt = $pdo->prepare('SELECT * FROM complaints WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) json_out(['ok' => false, 'msg' => '工单不存在'], 404);

$outAction = (string)$row['action'];
$prevStatus = $row['asset_prev_status'] !== null ? (string)$row['asset_prev_status'] : null;

/* ---- 素材处置：只有下架/恢复会动 assets 表 ---- */
if ($disposition === 'takedown') {
    if (empty($row['asset_id'])) json_out(['ok' => false, 'msg' => '该工单未关联素材，无法下架'], 422);

    $stmt = $pdo->prepare('SELECT id, status FROM assets WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$row['asset_id']]);
    $asset = $stmt->fetch();
    if (!$asset) json_out(['ok' => false, 'msg' => '素材已不存在'], 404);

    if ((string)$asset['status'] !== 'taken_down') {
        $prevStatus = (string)$asset['status'];
        $pdo->prepare("UPDATE assets SET status = 'taken_down' WHERE id = ?")->execute([(int)$asset['id']]);
    }
    $outAction = 'takedown';
} elseif ($disposition === 'restored') {
    if (empty($row['asset_id'])) json_out(['ok' => false, 'msg' => '该工单未关联素材，无法恢复'], 422);
    if ($prevStatus === null || $prevStatus === '') json_out(['ok' => false, 'msg' => '没有可恢复的下架记录'], 422);

    $pdo->prepare('UPDATE assets SET status = ? WHERE id = ?')->execute([$prevStatus, (int)$row['asset_id']]);
    $outAction = 'restored';
}

$now     = (new DateTime('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s');
$closed  = in_array($status, ['resolved', 'rejected'], true);
$resolvedAt = $closed ? $now : ($row['resolved_at'] ? (string)$row['resolved_at'] : null);

$update = $pdo->prepare(
    'UPDATE complaints SET status = ?, action = ?, asset_prev_status = ?, resolution_note = ?,
            handled_by = ?, first_response_at = COALESCE(first_response_at, ?), resolved_at = ?
     WHERE id = ?'
);
$update->execute([
    $status,
    $outAction,
    $prevStatus,
    $note !== '' ? mb_substr($note, 0, 500, 'UTF-8') : ($row['resolution_note'] ?: null),
    (int)($_SESSION['user_id'] ?? 0),
    $now,
    $resolvedAt,
    $id,
]);

admin_log('complaint_handle', json_encode([
    'id'       => $id,
    'status'   => $status,
    'action'   => $outAction,
    'asset_id' => $row['asset_id'] !== null ? (int)$row['asset_id'] : 0,
], JSON_UNESCAPED_UNICODE));

$stmt->execute([$id]);
$fresh = $stmt->fetch();

json_out([
    'ok'        => true,
    'msg'       => '已更新',
    'complaint' => $fresh ? complaint_admin_row($fresh) : null,
]);
