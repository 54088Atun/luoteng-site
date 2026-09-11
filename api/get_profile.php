<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 幂等补齐 users.bio

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$pdo = db();
// email_verified 列在迁移（sql/add_email_auth.sql）执行前不存在，此处按列存在性拼 SQL 平滑降级
$hasVerifiedCol = users_has_email_verified();
$cols = 'id, username, nickname, phone, email, role, avatar, bio';
$stmt = $pdo->prepare('SELECT ' . $cols . ($hasVerifiedCol ? ', email_verified' : '') . ' FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    json_out(['ok' => false, 'msg' => '用户不存在'], 404);
}

// 邮箱验证状态（供个人中心展示徽标 / 重发按钮）
$user['email'] = ($user['email'] === null || $user['email'] === '') ? null : (string)$user['email'];
$user['email_verified'] = ($hasVerifiedCol && (int)($user['email_verified'] ?? 0) === 1) ? 1 : 0;
$user['email_verify_exempt'] = in_array((string)$user['role'], EMAIL_VERIFY_EXEMPT_ROLES, true) ? 1 : 0;

json_out(['ok' => true, 'user' => $user]);
