<?php
require __DIR__ . '/../config.php';

require_backend();

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $page    = max(1, (int)($_GET['page'] ?? 1));

    $search    = trim($_GET['search'] ?? '');
    $artworkId = (int)($_GET['artwork_id'] ?? 0);
    $status    = $_GET['status'] ?? '';

    $conditions = [];
    $params     = [];

    if ($artworkId > 0) {
        $conditions[] = 'c.artwork_id = ?';
        $params[]     = $artworkId;
    }

    if (!empty($status) && in_array($status, ['approved', 'pending', 'deleted'])) {
        $conditions[] = 'c.status = ?';
        $params[]     = $status;
    }

    if (!empty($search)) {
        $conditions[] = '(c.content LIKE ? OR u.nickname LIKE ?)';
        $params[]     = "%$search%";
        $params[]     = "%$search%";
    }

    $where = '';
    if (!empty($conditions)) {
        $where = ' WHERE ' . implode(' AND ', $conditions);
    }

    $result = db_paginate(
        "SELECT c.id, c.content, c.status, c.created_at,
                       u.nickname AS user_nickname, u.avatar AS user_avatar,
                       a.title AS artwork_title, a.id AS artwork_id
                FROM comments c
                JOIN users u ON u.id = c.user_id
                LEFT JOIN artworks a ON a.id = c.artwork_id"
             . $where
             . " ORDER BY c.created_at DESC",
        $params,
        $page,
        20
    );
    $data = $result['rows'];

    // 输出转义防 XSS + 头像路径补全
    foreach ($data as &$row) {
        $row['content']       = h($row['content']);
        $row['user_nickname'] = h($row['user_nickname']);
        if ($row['artwork_title'] !== null) {
            $row['artwork_title'] = h($row['artwork_title']);
        }
        // 头像路径归一化：兼容三种DB存储格式
        if (!empty($row['user_avatar'])) {
            if (strpos($row['user_avatar'], '/') === 0 || strpos($row['user_avatar'], 'http') === 0) {
                // 绝对路径或完整URL，不变
            } elseif (strpos($row['user_avatar'], '/') !== false) {
                // 相对路径如 uploads/avatars/xxx.jpg，补 /
                $row['user_avatar'] = '/' . $row['user_avatar'];
            } else {
                // 裸文件名，补完整前缀
                $row['user_avatar'] = '/uploads/avatars/' . $row['user_avatar'];
            }
        }
    }
    unset($row);

    json_out([
        'ok'       => true,
        'total'    => $result['total'],
        'page'     => $result['page'],
        'per_page' => $result['per_page'],
        'data'     => $data,
    ]);
}

elseif ($method === 'PATCH') {
    require_admin();
    verify_csrf();
    $data   = get_post();
    $id     = (int)($data['id'] ?? 0);
    $status = $data['status'] ?? '';

    if ($id <= 0) json_out(['ok' => false, 'msg' => '评论ID无效'], 400);
    if (!in_array($status, ['approved', 'pending', 'deleted'])) {
        json_out(['ok' => false, 'msg' => '状态无效'], 400);
    }

    $stmt = $pdo->prepare('UPDATE comments SET status = ? WHERE id = ?');
    $stmt->execute([$status, $id]);

    admin_log('update_comment', json_encode(['comment_id' => $id, 'status' => $status]));
    json_out(['ok' => true, 'msg' => '状态已更新']);
}

elseif ($method === 'DELETE') {
    require_admin();
    verify_csrf();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => '评论ID无效'], 400);

    $stmt = $pdo->prepare('SELECT id, artwork_id FROM comments WHERE id = ?');
    $stmt->execute([$id]);
    $comment = $stmt->fetch();
    if (!$comment) json_out(['ok' => false, 'msg' => '评论不存在'], 404);

    $stmt = $pdo->prepare('DELETE FROM comments WHERE id = ?');
    $stmt->execute([$id]);

    cache_delete("comments:{$comment['artwork_id']}");
    cache_delete_prefix('artworks:');

    admin_log('delete_comment', json_encode(['comment_id' => $id, 'artwork_id' => $comment['artwork_id']]));
    json_out(['ok' => true, 'msg' => '已删除']);
}

else {
    json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
}
