<?php
/**
 * api/admin/asset_comments.php —— 后台「素材评论」审核
 *
 * GET    ?page=&status=&search=&asset_id=  列表（默认全部）
 * PATCH  { id, status }                    approved / pending / deleted
 * DELETE ?id=                              物理删除
 */
require __DIR__ . '/../config.php';

require_backend();

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $page = max(1, (int)($_GET['page'] ?? 1));

    $search  = trim($_GET['search'] ?? '');
    $assetId = (int)($_GET['asset_id'] ?? 0);
    $status  = $_GET['status'] ?? '';

    $conditions = [];
    $params     = [];

    if ($assetId > 0) {
        $conditions[] = 'c.asset_id = ?';
        $params[]     = $assetId;
    }
    if (!empty($status) && in_array($status, ['approved', 'pending', 'deleted'], true)) {
        $conditions[] = 'c.status = ?';
        $params[]     = $status;
    }
    if ($search !== '') {
        $conditions[] = '(c.content LIKE ? OR u.nickname LIKE ?)';
        $params[]     = "%{$search}%";
        $params[]     = "%{$search}%";
    }

    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

    $result = db_paginate(
        "SELECT c.id, c.content, c.status, c.created_at,
                u.nickname AS user_nickname, u.avatar AS user_avatar,
                a.title AS asset_title, a.id AS asset_id
         FROM asset_comments c
         JOIN users u ON u.id = c.user_id
         LEFT JOIN assets a ON a.id = c.asset_id"
        . $where
        . ' ORDER BY c.created_at DESC',
        $params,
        $page,
        20
    );
    $data = $result['rows'];

    foreach ($data as &$row) {
        $row['content']       = h($row['content']);
        $row['user_nickname'] = h($row['user_nickname']);
        if ($row['asset_title'] !== null) {
            $row['asset_title'] = h($row['asset_title']);
        }
        if (!empty($row['user_avatar'])) {
            $av = $row['user_avatar'];
            if (strpos($av, '/') === 0 || strpos($av, 'http') === 0) {
                // 绝对路径或完整 URL
            } elseif (strpos($av, '/') !== false) {
                $row['user_avatar'] = '/' . $av;
            } else {
                $row['user_avatar'] = '/uploads/avatars/' . $av;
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

if ($method === 'PATCH') {
    require_admin();
    verify_csrf();
    $data   = get_post();
    $id     = (int)($data['id'] ?? 0);
    $status = $data['status'] ?? '';

    if ($id <= 0) json_out(['ok' => false, 'msg' => '评论ID无效'], 400);
    if (!in_array($status, ['approved', 'pending', 'deleted'], true)) {
        json_out(['ok' => false, 'msg' => '状态无效'], 400);
    }

    $stmt = $pdo->prepare('UPDATE asset_comments SET status = ? WHERE id = ?');
    $stmt->execute([$status, $id]);

    admin_log('update_asset_comment', json_encode(['comment_id' => $id, 'status' => $status]));
    json_out(['ok' => true, 'msg' => '状态已更新']);
}

if ($method === 'DELETE') {
    require_admin();
    verify_csrf();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => '评论ID无效'], 400);

    $stmt = $pdo->prepare('DELETE FROM asset_comments WHERE id = ?');
    $stmt->execute([$id]);

    admin_log('delete_asset_comment', json_encode(['comment_id' => $id]));
    json_out(['ok' => true, 'msg' => '已删除']);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
