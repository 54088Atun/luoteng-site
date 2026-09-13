<?php
require __DIR__ . '/config.php';

$logged_in = isset($_SESSION['user_id']);
if (!$logged_in) {
    json_out(['ok' => true, 'logged_in' => false, 'csrf_token' => csrf_token()]);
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
    // user_id 指向已不存在的用户：清空会话，并下发**新会话的**令牌。
    // 旧写法先取 $csrf 再 session_destroy()，等于把已销毁会话的令牌发给客户端，
    // 客户端后续所有写操作都会 403（表现为「怎么点都失败」）。
    json_out(['ok' => true, 'logged_in' => false, 'csrf_token' => session_fresh_start()]);
}

$user['perms'] = decode_user_perms($user['perms'] ?? null);

// 邮箱验证状态（前端路由守卫据此引导用户去绑定/验证邮箱）
// 迁移未执行时 helper 会统一按豁免处理，避免把全部用户导向尚不可用的绑定页
$user = array_merge($user, email_verify_flags_for_client(
    (string)$user['role'],
    $user['email'] ?? null,
    (int)($user['email_verified'] ?? 0)
));

json_out(['ok' => true, 'logged_in' => true, 'user' => $user, 'csrf_token' => csrf_token()]);
