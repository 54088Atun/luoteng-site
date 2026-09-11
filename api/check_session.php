<?php
require __DIR__ . '/config.php';

$logged_in = isset($_SESSION['user_id']);
$csrf = csrf_token();
if (!$logged_in) {
    json_out(['ok' => true, 'logged_in' => false, 'csrf_token' => $csrf]);
}

$pdo = db();
// A-09：确保 perms 列存在后读取
ensure_perms_column();
// email_verified 列在迁移执行前不存在，按列存在性拼 SQL 平滑降级
$hasVerifiedCol = users_has_email_verified();
$stmt = $pdo->prepare(
    'SELECT id, username, nickname, role, avatar, perms, email'
    . ($hasVerifiedCol ? ', email_verified' : '')
    . ' FROM users WHERE id = ?'
);
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    json_out(['ok' => true, 'logged_in' => false, 'csrf_token' => $csrf]);
}

$user['perms'] = decode_user_perms($user['perms'] ?? null);

// 邮箱验证状态（前端路由守卫据此引导用户去绑定/验证邮箱）
$user['email'] = ($user['email'] === null || $user['email'] === '') ? null : (string)$user['email'];
$user['email_verified'] = ($hasVerifiedCol && (int)($user['email_verified'] ?? 0) === 1) ? 1 : 0;
$user['email_verify_exempt'] = in_array((string)$user['role'], EMAIL_VERIFY_EXEMPT_ROLES, true) ? 1 : 0;

json_out(['ok' => true, 'logged_in' => true, 'user' => $user, 'csrf_token' => $csrf]);
