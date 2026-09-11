<?php
require __DIR__ . '/../config.php';
require_admin();
ensure_perms_column();

$pdo = db();
$isSuperAdmin = ($_SESSION['role'] ?? '') === 'super_admin';
$method = $_SERVER['REQUEST_METHOD'];
$data = get_post();

// GET: 用户列表（支持搜索）
if ($method === 'GET') {
    $search = trim($_GET['search'] ?? '');
    $roleFilter = trim($_GET['role'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1));

    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = '(username LIKE ? OR nickname LIKE ? OR phone LIKE ? OR email LIKE ?)';
        $kw = "%$search%";
        array_push($params, $kw, $kw, $kw, $kw);
    }
    if ($roleFilter !== '') {
        $where[] = 'role = ?';
        $params[] = $roleFilter;
    }
    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    // email_verified 列在迁移执行前不存在，按列存在性拼 SQL 平滑降级
    $hasVerifiedCol = users_has_email_verified();
    $result = db_paginate(
        "SELECT id, username, nickname, phone, email, role, perms, created_at, last_login"
        . ($hasVerifiedCol ? ', email_verified' : '')
        . " FROM users $whereSQL ORDER BY created_at DESC",
        $params,
        $page,
        20
    );

    $rows = $result['rows'];
    foreach ($rows as &$r) {
        $r['perms'] = decode_user_perms($r['perms'] ?? null);
        // 邮箱验证状态（供后台列表展示）
        $r['email_verified'] = $hasVerifiedCol ? (int)($r['email_verified'] ?? 0) : 0;
        // 观察者仅查看：手机 / 邮箱等隐私字段掩码显示
        if (is_observer()) {
            $r['phone'] = mask_privacy($r['phone'] ?? null);
            $r['email'] = mask_privacy($r['email'] ?? null);
            unset($r['perms']);
        }
    }
    unset($r);

    json_out(['ok' => true, 'users' => $rows, 'total' => $result['total'], 'page' => $result['page'], 'per_page' => $result['per_page']]);
}

// POST: 操作需要超级管理员
if ($method === 'POST') {
    verify_csrf();
    $action = $data['action'] ?? '';

    if ($action === 'update_user') {
        require_super_admin();
        $targetId = (int)($data['user_id'] ?? 0);

        $stmt = $pdo->prepare('SELECT id, role FROM users WHERE id = ?');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target) json_out(['ok' => false, 'msg' => '用户不存在'], 404);
        if ((int)$targetId === (int)$_SESSION['user_id']) {
            json_out(['ok' => false, 'msg' => '不能修改自己的角色'], 400);
        }

        $newUsername = trim($data['username'] ?? '');
        $newNickname = trim($data['nickname'] ?? '');
        $newPhone = trim($data['phone'] ?? '');
        $newEmail = trim($data['email'] ?? '');
        $newRole = $data['role'] ?? '';
        $newPerms = $data['perms'] ?? null; // A-09：仅 admin 记录模块权限；null = 全模块

        if ($newUsername === '' || $newNickname === '') {
            json_out(['ok' => false, 'msg' => '用户名和昵称不能为空'], 400);
        }
        if (preg_match('/[\x{4e00}-\x{9fa5}]/u', $newUsername)) {
            json_out(['ok' => false, 'msg' => '用户名不能包含中文'], 400);
        }
        if (!in_array($newRole, ['super_admin', 'admin', 'observer', 'user'])) {
            json_out(['ok' => false, 'msg' => '无效的角色'], 400);
        }
        if ($newPhone !== '' && !preg_match('/^1[3-9]\d{9}$/', $newPhone)) {
            json_out(['ok' => false, 'msg' => '手机号格式不正确'], 400);
        }
        if ($newEmail !== '' && !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            json_out(['ok' => false, 'msg' => '邮箱格式不正确'], 400);
        }

        // 权限白名单校验：仅允许 ADMIN_MODULES 内的键且值为布尔
        $permsJson = null;
        if ($newPerms !== null && $newPerms !== '') {
            $permsArr = is_array($newPerms) ? $newPerms : json_decode((string)$newPerms, true);
            if (!is_array($permsArr)) {
                json_out(['ok' => false, 'msg' => '权限格式不正确'], 400);
            }
            $clean = [];
            foreach (ADMIN_MODULES as $key => $label) {
                $clean[$key] = !empty($permsArr[$key]);
            }
            $permsJson = json_encode($clean, JSON_UNESCAPED_UNICODE);
        }

        // 检查用户名唯一性
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
        $stmt->execute([$newUsername, $targetId]);
        if ($stmt->fetch()) {
            json_out(['ok' => false, 'msg' => '用户名已存在'], 400);
        }

        $pdo->prepare('UPDATE users SET username = ?, nickname = ?, phone = ?, email = ?, role = ?, perms = ? WHERE id = ?')
            ->execute([$newUsername, $newNickname, $newPhone, $newEmail, $newRole, $permsJson, $targetId]);
        admin_log('update_user', json_encode(['user_id' => $targetId, 'username' => $newUsername, 'role' => $newRole]));
        json_out(['ok' => true, 'msg' => '用户信息已更新']);
    }

    if ($action === 'update_role') {
        require_super_admin();
        $targetId = (int)($data['user_id'] ?? 0);
        $newRole = $data['role'] ?? '';

        if (!in_array($newRole, ['super_admin', 'admin', 'user'])) {
            json_out(['ok' => false, 'msg' => '无效的角色'], 400);
        }

        $stmt = $pdo->prepare('SELECT id, role FROM users WHERE id = ?');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target) json_out(['ok' => false, 'msg' => '用户不存在'], 404);
        if ($target['role'] === 'super_admin' && !$isSuperAdmin) {
            json_out(['ok' => false, 'msg' => '无权修改超级管理员'], 403);
        }
        if ((int)$targetId === (int)$_SESSION['user_id']) {
            json_out(['ok' => false, 'msg' => '不能修改自己的角色'], 400);
        }

        $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $targetId]);
        admin_log('update_role', json_encode(['user_id' => $targetId, 'new_role' => $newRole]));
        json_out(['ok' => true, 'msg' => '角色已更新']);
    }

    if ($action === 'delete_user') {
        require_super_admin();
        $targetId = (int)($data['user_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, role, avatar FROM users WHERE id = ?');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target) json_out(['ok' => false, 'msg' => '用户不存在'], 404);
        if ($target['role'] === 'super_admin') {
            json_out(['ok' => false, 'msg' => '不能删除超级管理员'], 403);
        }
        if ((int)$targetId === (int)$_SESSION['user_id']) {
            json_out(['ok' => false, 'msg' => '不能删除自己'], 400);
        }

        // 删除头像文件
        if ($target['avatar']) {
            $avatarPath = __DIR__ . '/../../' . ltrim($target['avatar'], '/');
            if (file_exists($avatarPath)) {
                @unlink($avatarPath);
            }
        }

        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
        admin_log('delete_user', json_encode(['user_id' => $targetId, 'username' => $target['username']]));
        json_out(['ok' => true, 'msg' => '用户已删除']);
    }

    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
