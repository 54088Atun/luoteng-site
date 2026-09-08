<?php
/**
 * api/admin/submissions.php - 后台投稿审核管理（作品 + 外链小页面）
 *
 * 权限：
 *   GET    → require_backend()                    （观察者只读可见）
 *   POST/PATCH/DELETE → require_admin() + verify_csrf()（模块 review）
 *
 * 支持：
 *   GET  列表（type / status / q 筛选分页）+ 状态统计 + 单条详情
 *   PATCH 人工判定：{id, verdict: approved|rejected|manual, reason}
 *   POST  {action:'re_ai', id} 重新执行 AI 审核
 *   DELETE 删除投稿（含清理待审图片）
 */
require_once __DIR__ . '/../moderation_lib.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$isRead = $method === 'GET';

// 观察者可读；写操作要求管理员 + CSRF（模块级权限由 current_admin_module 自动门禁）
if ($isRead) {
    require_backend();
} else {
    require_admin();
    verify_csrf();
}

/* ================= GET ================= */
if ($isRead) {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT s.id, s.user_id, s.type, s.title, s.payload, s.status, s.ai_result, s.review_reason, s.reviewer_id, s.reviewed_at, s.created_at,
                                      u.username, u.nickname, u.avatar
                               FROM submissions s LEFT JOIN users u ON u.id = s.user_id WHERE s.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
        $row['payload'] = json_decode((string)$row['payload'], true);
        $row['ai_result'] = $row['ai_result'] ? json_decode($row['ai_result'], true) : null;
        json_out(['ok' => true, 'item' => $row]);
    }

    $type = $_GET['type'] ?? '';
    $status = $_GET['status'] ?? '';
    $q = trim($_GET['q'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = min(50, max(1, (int)($_GET['per_page'] ?? 15)));

    $conds = [];
    $params = [];
    if (in_array($type, ['artwork', 'mini'], true)) { $conds[] = 's.type = ?'; $params[] = $type; }
    if (in_array($status, ['pending', 'approved', 'rejected', 'manual'], true)) { $conds[] = 's.status = ?'; $params[] = $status; }
    if ($q !== '') { $conds[] = '(s.title LIKE ? OR u.username LIKE ? OR u.nickname LIKE ?)'; $kw = "%$q%"; $params[] = $kw; $params[] = $kw; $params[] = $kw; }
    $where = $conds === [] ? '' : ' WHERE ' . implode(' AND ', $conds);

    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM submissions s LEFT JOIN users u ON u.id = s.user_id' . $where);
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT s.id, s.user_id, s.type, s.title, s.status, s.review_reason, s.reviewed_at, s.created_at,
                                  u.username, u.nickname
                           FROM submissions s LEFT JOIN users u ON u.id = s.user_id' . $where . ' ORDER BY s.id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    // 待处理数（后台徽标）：manual + pending
    $waiting = (int)$pdo->query("SELECT COUNT(*) FROM submissions WHERE status IN ('pending','manual')")->fetchColumn();
    $counts = ['pending' => 0, 'manual' => 0, 'approved' => 0, 'rejected' => 0, 'waiting' => $waiting];
    $cs = $pdo->query('SELECT status, COUNT(*) c FROM submissions GROUP BY status');
    foreach ($cs as $c) {
        if (isset($counts[$c['status']])) $counts[$c['status']] = (int)$c['c'];
    }

    json_out(['ok' => true, 'items' => $items, 'counts' => $counts, 'total' => $total, 'page' => $page]);
}

/* ================= POST re_ai / 其它动作 ================= */
if ($method === 'POST') {
    $data = get_post();
    $action = $data['action'] ?? '';
    $id = (int)($data['id'] ?? 0);

    if ($action === 're_ai') {
        if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
        $res = moderation_auto_review($pdo, $id);
        json_out(['ok' => true, 'status' => $res['status'], 'reason' => $res['reason'], 'msg' => 'AI 复核完成']);
    }
    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

/* ================= PATCH 人工判定 ================= */
if ($method === 'PATCH') {
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    $verdict = $data['verdict'] ?? '';
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    if (!in_array($verdict, ['approved', 'rejected', 'manual'], true)) {
        json_out(['ok' => false, 'msg' => '判定结果无效'], 400);
    }
    $reason = mb_strimwidth(trim((string)($data['reason'] ?? '')), 0, 300, '', 'UTF-8');
    $reviewer = (int)$_SESSION['user_id'];

    $stmt = $pdo->prepare('SELECT type, status FROM submissions WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);

    if ($verdict === 'approved') {
        $res = moderation_approve($pdo, $id, $reviewer);
        if (!$res['ok']) json_out(['ok' => false, 'msg' => $res['msg']], 500);
        admin_log('approve_submission', json_encode(['id' => $id, 'reviewer' => $reviewer]));
        json_out(['ok' => true, 'msg' => $res['msg']]);
    }

    if ($verdict === 'rejected' && $reason === '') {
        json_out(['ok' => false, 'msg' => '驳回时请填写原因（将展示给投稿人）'], 400);
    }
    $pdo->prepare('UPDATE submissions SET status=?, review_reason=?, reviewer_id=?, reviewed_at=NOW() WHERE id=?')
        ->execute([$verdict, $reason, $reviewer, $id]);
    admin_log('review_submission', json_encode(['id' => $id, 'verdict' => $verdict, 'reviewer' => $reviewer]));
    json_out(['ok' => true, 'msg' => $verdict === 'rejected' ? '已驳回' : '已转人工']);
}

/* ================= DELETE 删除投稿 ================= */
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    $res = moderation_remove($pdo, $id);
    if (!$res['ok']) json_out($res, 404);
    admin_log('delete_submission', json_encode(['id' => $id]));
    json_out($res);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
