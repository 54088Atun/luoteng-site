<?php
/**
 * api/reset_password.php —— 通过邮件链接重置密码
 *
 * POST（无需登录）
 *   selector        32 位十六进制
 *   token           64 位十六进制（明文仅存在于邮件链接）
 *   new_password    8-20 位不含空格
 *   confirm_password 确认密码
 *
 * 响应：
 *   ok=true   重置成功，已自动登录
 *   ok=false + code  失败原因：not_found | used | expired | mismatch
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/email_token_lib.php';
require_once __DIR__ . '/mail_log_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'msg' => '请求方式错误'], 405);
}

// 迁移未执行时该功能尚未开放（此期间不存在任何有效令牌，此处兜底防止 500）
if (!email_auth_ready()) {
    json_out(['ok' => false, 'msg' => '密码重置服务暂未开放，请稍后再试'], 503);
}

ratelimit('reset_password', 10, 3600);

$data = get_post();
$selector = trim((string)($data['selector'] ?? ''));
$token    = trim((string)($data['token'] ?? ''));
$newPassword = $data['new_password'] ?? '';
$confirmPassword = $data['confirm_password'] ?? '';

if ($selector === '' || $token === '') {
    json_out(['ok' => false, 'msg' => '缺少重置参数，请从邮件中的链接进入'], 400);
}
if (!preg_match('/^\S{8,20}$/', $newPassword)) {
    json_out(['ok' => false, 'msg' => '密码需为 8-20 位，可使用数字、字母和特殊字符'], 400);
}
if ($newPassword !== $confirmPassword) {
    json_out(['ok' => false, 'msg' => '两次输入的密码不一致'], 400);
}

$check = email_token_check($selector, $token, 'reset');
if (!$check['ok']) {
    // 点击埋点：令牌校验失败（not_found / used / expired / mismatch）
    mail_log_track_click($selector, (string)$check['reason']);
    json_out([
        'ok' => false,
        'code' => $check['reason'],
        'msg' => email_token_reason_text($check['reason'], 'reset'),
    ], 400);
}

$row = $check['row'];
$pdo = db();

$stmt = $pdo->prepare('SELECT id, username, nickname, role, email FROM users WHERE id = ?');
$stmt->execute([(int)$row['user_id']]);
$user = $stmt->fetch();
if (!$user) {
    email_token_consume((int)$row['id']);
    json_out(['ok' => false, 'msg' => '用户不存在，请联系管理员'], 404);
}

// 令牌签发时的邮箱需与当前账号邮箱一致，防止改邮箱后旧链接仍可用
$tokenEmail = trim((string)$row['email']);
$userEmail  = trim((string)($user['email'] ?? ''));
if ($userEmail === '' || strcasecmp($userEmail, $tokenEmail) !== 0) {
    email_token_consume((int)$row['id']);
    json_out([
        'ok' => false,
        'code' => 'email_changed',
        'msg' => '账号邮箱已变更，该重置链接已失效，请重新发起找回密码',
    ], 400);
}

// 更新密码并清除旧 6 位密码标记（新密码已走新规则）
$hash = password_hash($newPassword, PASSWORD_BCRYPT);
$pdo->prepare('UPDATE users SET password_hash = ?, legacy_6digit = 0 WHERE id = ?')
    ->execute([$hash, $user['id']]);

// 单次使用：消费当前令牌，并清掉该用户全部 reset 令牌
email_token_consume((int)$row['id']);
$pdo->prepare("DELETE FROM email_tokens WHERE user_id = ? AND purpose = 'reset'")
    ->execute([(int)$user['id']]);

// 点击埋点：成功改密（令牌已校验通过并消费）
mail_log_track_click($selector, 'ok');

// 重置成功后自动登录（提升体验），并做会话固定防护
session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['username'] = $user['username'];
$_SESSION['role'] = $user['role'];

// 站内信通知（失败不影响重置结果）
try {
    require_once __DIR__ . '/moderation_lib.php';
    if (function_exists('moderation_notify')) {
        moderation_notify(
            $pdo,
            (int)$user['id'],
            '密码已重置',
            '你的账号密码已通过邮件链接重置。如非本人操作，请尽快登录并修改密码。',
            '/profile'
        );
    }
} catch (Throwable $e) {
    error_log('[RESET_PASSWORD] 站内信写入失败: ' . $e->getMessage());
}

json_out([
    'ok' => true,
    'msg' => '密码重置成功，已自动登录',
    'user' => [
        'id' => (int)$user['id'],
        'username' => $user['username'],
        'nickname' => $user['nickname'],
        'role' => $user['role'],
        'email' => $userEmail,
    ],
]);
