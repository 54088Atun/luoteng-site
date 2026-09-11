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
// 迁移未执行时 helper 会统一按豁免处理，避免把全部用户导向尚不可用的绑定页
$user = array_merge($user, email_verify_flags_for_client(
    (string)$user['role'],
    $user['email'] ?? null,
    (int)($user['email_verified'] ?? 0)
));

json_out(['ok' => true, 'logged_in' => true, 'user' => $user, 'csrf_token' => $csrf]);
