<?php
/**
 * api/notifications.php - 用户站内消息
 * GET  ?action=list&page&per_page  我的消息（kind announcement/submission）
 * GET  ?action=unread              未读数
 * POST {action:read, id}           标记已读
 * POST {action:read_all}           全部已读
 * 登录用户私有。
 */
require_once __DIR__ . '/moderation_lib.php';

if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}
$pdo = db();
$uid = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';
    if ($action === 'unread') {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$uid]);
        json_out(['ok' => true, 'unread' => (int)$stmt->fetchColumn()]);
    }
    // list
    $kind = $_GET['kind'] ?? '';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = min(50, max(1, (int)($_GET['per_page'] ?? 15)));

    $conds = ['user_id = ?'];
    $params = [$uid];
    if (in_array($kind, ['announcement', 'submission'], true)) {
        $conds[] = 'kind = ?';
        $params[] = $kind;
    }
    $where = ' WHERE ' . implode(' AND ', $conds);

    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications' . $where);
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT id, kind, title, content, link, is_read, created_at FROM notifications' . $where
        . ' ORDER BY id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$uid]);
    $unread = (int)$stmt->fetchColumn();

    json_out(['ok' => true, 'items' => $items, 'total' => $total, 'unread' => $unread, 'page' => $page]);
}

if ($method === 'POST') {
    verify_csrf();
    $data = get_post();
    $action = $data['action'] ?? '';
    if ($action === 'read') {
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        json_out(['ok' => true, 'msg' => '已读']);
    }
    if ($action === 'read_all') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$uid]);
        json_out(['ok' => true, 'msg' => '已全部标记为已读']);
    }
    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
