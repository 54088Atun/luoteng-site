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
    // 会话中的 user_id 已失效：清空会话并下发新令牌。
    // 旧写法只 session_destroy() 而不补发令牌，客户端缓存的令牌随之作废，
    // 后续写操作会持续 403。
    json_out(['ok' => false, 'msg' => '用户不存在', 'csrf_token' => session_fresh_start()], 404);
}

// 邮箱验证状态（供个人中心展示徽标 / 重发按钮）
// 迁移未执行时 helper 会统一按豁免处理，避免徽标与按钮指向尚不可用的功能
$user = array_merge($user, email_verify_flags_for_client(
    (string)$user['role'],
    $user['email'] ?? null,
    (int)($user['email_verified'] ?? 0)
));

json_out(['ok' => true, 'user' => $user]);
