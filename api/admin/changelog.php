<?php
/**
 * api/admin/changelog.php - 后台日志管理接口（changelog 表 CRUD）
 *
 * 权限：
 *   GET    → require_backend()    （超级管理员 / 管理员 / 观察者均可查看）
 *   POST   → require_admin() + verify_csrf()（新增）
 *   PUT    → require_admin() + verify_csrf()（修改）
 *   DELETE → require_admin() + verify_csrf()（删除）
 *
 * 校验：version 必填且唯一、title 必填、content 长度限制、created_at 可选
 */
require __DIR__ . '/../config.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

// ===== 查询（列表分页 / 单条）=====
if ($method === 'GET') {
    require_backend();

    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, version, title, content, is_active, created_at FROM changelog WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            json_out(['ok' => false, 'msg' => '日志不存在'], 404);
        }
        json_out(['ok' => true, 'item' => $row]);
    }

    $page   = max(1, (int)($_GET['page'] ?? 1));
    $q      = trim($_GET['q'] ?? '');
    $status = $_GET['status'] ?? '';

    $baseSql    = 'SELECT id, version, title, content, is_active, created_at FROM changelog';
    $conditions = [];
    $params     = [];

    if ($q !== '') {
        $conditions[] = '(version LIKE ? OR title LIKE ? OR content LIKE ?)';
        $kw = '%' . $q . '%';
        $params[] = $kw;
        $params[] = $kw;
        $params[] = $kw;
    }
    if ($status === 'active') {
        $conditions[] = 'is_active = 1';
    } elseif ($status === 'inactive') {
        $conditions[] = 'is_active = 0';
    }

    if (!empty($conditions)) {
        $baseSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $baseSql .= ' ORDER BY created_at DESC, id DESC';

    $result = db_paginate($baseSql, $params, $page, 15);
    json_out([
        'ok'          => true,
        'items'       => $result['rows'],
        'total'       => $result['total'],
        'page'        => $result['page'],
        'per_page'    => $result['per_page'],
        'total_pages' => $result['total_pages'],
    ]);
}

// ===== 输入校验（新增 / 修改共用）=====
function validate_changelog_input(array $data, ?int $excludeId, PDO $pdo): array {
    $version    = trim($data['version'] ?? '');
    $title      = trim($data['title'] ?? '');
    $content    = trim($data['content'] ?? '');
    $is_active  = isset($data['is_active']) ? (int)$data['is_active'] : 1;
    $created_at = trim($data['created_at'] ?? '');

    if ($version === '') {
        json_out(['ok' => false, 'msg' => '版本号不能为空'], 400);
    }
    if (mb_strlen($version) > 20) {
        json_out(['ok' => false, 'msg' => '版本号不能超过20个字符'], 400);
    }
    if ($title === '') {
        json_out(['ok' => false, 'msg' => '标题不能为空'], 400);
    }
    if (mb_strlen($title) > 100) {
        json_out(['ok' => false, 'msg' => '标题不能超过100个字符'], 400);
    }
    if ($content === '') {
        json_out(['ok' => false, 'msg' => '内容不能为空'], 400);
    }
    if (mb_strlen($content) > 5000) {
        json_out(['ok' => false, 'msg' => '内容不能超过5000个字符'], 400);
    }
    if ($is_active !== 0 && $is_active !== 1) {
        $is_active = 1;
    }

    // 版本号唯一（修改时排除自身）
    $sql = 'SELECT COUNT(*) FROM changelog WHERE version = ?';
    $p   = [$version];
    if ($excludeId) {
        $sql .= ' AND id <> ?';
        $p[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    if ((int)$stmt->fetchColumn() > 0) {
        json_out(['ok' => false, 'msg' => '版本号已存在，请更换'], 409);
    }

    // created_at 可选：留空默认当前时间；传入则校验格式
    if ($created_at === '') {
        $created_at = date('Y-m-d H:i:s');
    } else {
        $ts = strtotime($created_at);
        if ($ts === false) {
            json_out(['ok' => false, 'msg' => '时间格式无效'], 400);
        }
        $created_at = date('Y-m-d H:i:s', $ts);
    }

    return [$version, $title, $content, $is_active, $created_at];
}

// ===== 新增 =====
if ($method === 'POST') {
    require_admin();
    verify_csrf();
    $data = get_post();
    [$version, $title, $content, $is_active, $created_at] = validate_changelog_input($data, null, $pdo);
    $stmt = $pdo->prepare('INSERT INTO changelog (version, title, content, is_active, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$version, $title, $content, $is_active, $created_at]);
    $id = (int)$pdo->lastInsertId();
    admin_log('save_changelog', json_encode(['id' => $id, 'version' => $version, 'title' => $title]));
    json_out(['ok' => true, 'id' => $id, 'msg' => '日志已创建']);
}

// ===== 状态切换（仅更新 is_active）=====
elseif ($method === 'PATCH') {
    require_admin();
    verify_csrf();
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    $is_active = isset($data['is_active']) ? (int)$data['is_active'] : -1;
    if ($id <= 0) {
        json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    }
    if ($is_active !== 0 && $is_active !== 1) {
        json_out(['ok' => false, 'msg' => '状态无效'], 400);
    }
    $stmt = $pdo->prepare('UPDATE changelog SET is_active = ? WHERE id = ?');
    $stmt->execute([$is_active, $id]);
    admin_log('toggle_changelog', json_encode(['id' => $id, 'is_active' => $is_active]));
    json_out(['ok' => true, 'msg' => '状态已更新']);
}

// ===== 修改 =====
elseif ($method === 'PUT') {
    require_admin();
    verify_csrf();
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) {
        json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    }
    [$version, $title, $content, $is_active, $created_at] = validate_changelog_input($data, $id, $pdo);
    $stmt = $pdo->prepare('UPDATE changelog SET version=?, title=?, content=?, is_active=?, created_at=? WHERE id=?');
    $stmt->execute([$version, $title, $content, $is_active, $created_at, $id]);
    admin_log('update_changelog', json_encode(['id' => $id, 'version' => $version, 'title' => $title]));
    json_out(['ok' => true, 'msg' => '日志已更新']);
}

// ===== 删除 =====
elseif ($method === 'DELETE') {
    require_admin();
    verify_csrf();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    }
    $stmt = $pdo->prepare('DELETE FROM changelog WHERE id = ?');
    $stmt->execute([$id]);
    admin_log('delete_changelog', json_encode(['id' => $id]));
    json_out(['ok' => true, 'msg' => '日志已删除']);
}

else {
    json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
}
