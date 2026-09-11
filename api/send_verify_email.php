<?php
/**
 * api/send_verify_email.php —— 发送邮箱验证邮件
 *
 * POST（需登录 + CSRF）
 *   无参；向当前登录用户的邮箱发送验证邮件
 *
 * 响应：
 *   ok=true                    已发送 / 已验证 / 无需验证
 *   need_email_bind=true       尚未绑定邮箱，前端引导到绑定页
 *   ok=false (500)             发信失败
 *
 * 限流：每 IP 每小时 5 次；另有 60 秒内重复请求直接返回「已发送」，避免用户连点。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/email_flow_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'msg' => '请求方式错误'], 405);
}
if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}
// 迁移未执行时功能尚未就绪：此时前端不会引导用户到此页，此处兜底防止 500
if (!email_auth_ready()) {
    json_out(['ok' => false, 'msg' => '邮箱验证服务暂未开放，请稍后再试'], 503);
}
verify_csrf();
ratelimit('send_verify_mail', 5, 3600);

$pdo = db();
$uid = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT id, role, email, email_verified FROM users WHERE id = ?');
$stmt->execute([$uid]);
$user = $stmt->fetch();
if (!$user) {
    json_out(['ok' => false, 'msg' => '用户不存在'], 404);
}

// 豁免角色（super_admin / admin）无需验证
if (in_array((string)$user['role'], EMAIL_VERIFY_EXEMPT_ROLES, true)) {
    json_out(['ok' => true, 'msg' => '该账号无需邮箱验证']);
}

$email = trim((string)($user['email'] ?? ''));
if ($email === '') {
    json_out([
        'ok' => false,
        'msg' => '请先绑定邮箱后再发送验证邮件',
        'need_email_bind' => true,
    ], 400);
}

if ((int)$user['email_verified'] === 1) {
    json_out(['ok' => true, 'msg' => '该邮箱已完成验证']);
}

// 60 秒内已发过一封且仍有效：直接返回成功，避免连点导致重复发信
$stmt = $pdo->prepare(
    "SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS ago
     FROM email_tokens
     WHERE user_id = ? AND purpose = 'verify' AND used_at IS NULL AND expires_at > NOW()
     ORDER BY id DESC LIMIT 1"
);
$stmt->execute([$uid]);
$ago = $stmt->fetchColumn();
if ($ago !== false && $ago !== null && (int)$ago < 60) {
    json_out(['ok' => true, 'msg' => '验证邮件已发送，请稍后查收（含垃圾箱）']);
}

$result = email_send_verification($uid, $email);
json_out($result, $result['ok'] ? 200 : 500);
