<?php
/**
 * api/admin/ingest.php —— 后台「采集任务」
 *
 * GET  ?status=&source_id=&page=        任务列表 + 状态计数
 * GET  ?action=logs&job_id=123          单个任务的日志（最多 200 行）
 * POST { action: 'enqueue', source_id, mode, target_limit }  入队一个采集任务
 * POST { action: 'cancel', id }         取消排队中的任务（running 不允许取消）
 *
 * 权限：GET require_backend()（观察者只读）；写操作 require_admin() + verify_csrf()
 * 说明：这里只写队列，不直接执行 crawler；实际抓取由 `crawler/run.php --queued` 消费。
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

const INGEST_MODES = ['seed', 'detail', 'incremental', 'full'];
const INGEST_STATUS = ['queued', 'running', 'done', 'failed', 'stopped'];

/* ================= GET 日志 ================= */
if ($isRead && ($_GET['action'] ?? '') === 'logs') {
    $jobId = (int)($_GET['job_id'] ?? 0);
    if ($jobId <= 0) json_out(['ok' => false, 'msg' => '任务ID无效'], 400);

    $stmt = $pdo->prepare(
        'SELECT id, job_id, level, code, message, created_at
         FROM ingest_logs WHERE job_id = ? ORDER BY id ASC LIMIT 200'
    );
    $stmt->execute([$jobId]);
    $logs = $stmt->fetchAll();

    foreach ($logs as &$row) {
        $row['id']     = (int)$row['id'];
        $row['job_id'] = (int)$row['job_id'];
    }
    unset($row);

    json_out(['ok' => true, 'items' => $logs, 'total' => count($logs)]);
}

/* ================= GET 任务列表 ================= */
if ($isRead) {
    $status   = trim((string)($_GET['status'] ?? ''));
    $sourceId = (int)($_GET['source_id'] ?? 0);
    $page     = max(1, (int)($_GET['page'] ?? 1));
    $per      = 20;

    $conds  = [];
    $params = [];
    if ($status !== '' && in_array($status, INGEST_STATUS, true)) {
        $conds[]  = 'j.status = ?';
        $params[] = $status;
    }
    if ($sourceId > 0) {
        $conds[]  = 'j.source_id = ?';
        $params[] = $sourceId;
    }
    $where = $conds ? ' WHERE ' . implode(' AND ', $conds) : '';

    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM ingest_jobs j' . $where);
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT j.id, j.source_id, j.mode, j.cursor, j.target_limit, j.fetched, j.accepted,
                j.blocked, j.failed, j.status, j.started_at, j.ended_at, j.note, j.created_at,
                s.code AS source_code, s.name AS source_name
         FROM ingest_jobs j
         LEFT JOIN sources s ON s.id = j.source_id'
        . $where
        . ' ORDER BY j.id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per
    );
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    foreach ($items as &$row) {
        foreach (['id', 'source_id', 'target_limit', 'fetched', 'accepted', 'blocked', 'failed'] as $k) {
            $row[$k] = (int)$row[$k];
        }
    }
    unset($row);

    $counts = ['queued' => 0, 'running' => 0, 'done' => 0, 'failed' => 0, 'stopped' => 0];
    foreach ($pdo->query('SELECT status, COUNT(*) c FROM ingest_jobs GROUP BY status') as $r) {
        if (isset($counts[$r['status']])) $counts[$r['status']] = (int)$r['c'];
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

/* ================= POST 入队 / 取消 ================= */
$data   = get_post();
$action = (string)($data['action'] ?? '');

if ($action === 'enqueue') {
    $sourceId = (int)($data['source_id'] ?? 0);
    $mode     = (string)($data['mode'] ?? 'seed');
    $limit    = (int)($data['target_limit'] ?? 50);

    if ($sourceId <= 0) json_out(['ok' => false, 'msg' => '请选择采集源'], 400);
    if (!in_array($mode, INGEST_MODES, true)) json_out(['ok' => false, 'msg' => '任务模式无效'], 400);
    if ($limit < 1 || $limit > 500) json_out(['ok' => false, 'msg' => '目标条数需在 1–500 之间'], 400);

    $stmt = $pdo->prepare('SELECT id, code, name, enabled FROM sources WHERE id = ?');
    $stmt->execute([$sourceId]);
    $source = $stmt->fetch();
    if (!$source) json_out(['ok' => false, 'msg' => '采集源不存在'], 404);
    if (!(int)$source['enabled']) json_out(['ok' => false, 'msg' => '该源已停用，请先启用'], 422);

    $pdo->prepare(
        "INSERT INTO ingest_jobs (`source_id`, `mode`, `target_limit`, `status`) VALUES (?,?,?, 'queued')"
    )->execute([$sourceId, $mode, $limit]);
    $jobId = (int)$pdo->lastInsertId();

    admin_log('enqueue_ingest_job', json_encode([
        'job_id'    => $jobId,
        'source_id' => $sourceId,
        'code'      => $source['code'],
        'mode'      => $mode,
        'limit'     => $limit,
        'operator'  => (int)$_SESSION['user_id'],
    ]));

    json_out(['ok' => true, 'id' => $jobId, 'msg' => '任务已入队']);
}

if ($action === 'cancel') {
    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => '任务ID无效'], 400);

    $stmt = $pdo->prepare('SELECT id, status FROM ingest_jobs WHERE id = ?');
    $stmt->execute([$id]);
    $job = $stmt->fetch();
    if (!$job) json_out(['ok' => false, 'msg' => '任务不存在'], 404);
    if ($job['status'] !== 'queued') {
        json_out(['ok' => false, 'msg' => '只有排队中的任务可以取消'], 422);
    }

    $pdo->prepare("UPDATE ingest_jobs SET status = 'stopped', ended_at = NOW(), note = ? WHERE id = ?")
        ->execute(['后台手动取消', $id]);

    admin_log('cancel_ingest_job', json_encode([
        'job_id'   => $id,
        'operator' => (int)$_SESSION['user_id'],
    ]));

    json_out(['ok' => true, 'msg' => '任务已取消']);
}

json_out(['ok' => false, 'msg' => '不支持的操作'], 400);
