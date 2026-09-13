<?php
/**
 * api/verify_email.php —— 校验邮箱验证令牌并置为已验证
 *
 * 入参（GET 或 POST 均可）：
 *   selector  32 位十六进制
 *   token     64 位十六进制（明文仅存在于邮件链接）
 *
 * 说明：
 *   - 邮件链接点击为 GET，故两种方法都接受
 *   - 无需登录：用户可能在未登录状态点击邮件链接
 *   - 令牌单次使用、1 小时过期；邮箱若已变更则旧链接立即失效
 *
 * 响应：
 *   ok=true                    验证成功（或此前已完成）
 *   ok=false + code            失败原因：not_found | used | expired | mismatch
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/email_token_lib.php';
require_once __DIR__ . '/mail_log_lib.php';

// 迁移未执行时该功能尚未开放（此期间不存在任何有效令牌，此处兜底防止 500）
if (!email_auth_ready()) {
    json_out(['ok' => false, 'msg' => '邮箱验证服务暂未开放，请稍后再试'], 503);
}

$data = get_post();
$selector = trim((string)($data['selector'] ?? $_GET['selector'] ?? ''));
$token    = trim((string)($data['token']    ?? $_GET['token']    ?? ''));

if ($selector === '' || $token === '') {
    json_out(['ok' => false, 'msg' => '缺少验证参数，请从邮件中的链接进入'], 400);
}

$check = email_token_check($selector, $token, 'verify');
if (!$check['ok']) {
    // 点击埋点：令牌校验失败（not_found / used / expired / mismatch）
    mail_log_track_click($selector, (string)$check['reason']);
    json_out([
        'ok' => false,
        'code' => $check['reason'],
        'msg' => email_token_reason_text($check['reason'], 'verify'),
    ], 400);
}

// 点击埋点：令牌校验通过（后续分支含 email_changed / 用户不存在 / 成功，均视为一次有效点击）
mail_log_track_click($selector, 'ok');

$row = $check['row'];
$pdo = db();

$stmt = $pdo->prepare('SELECT id, role, email, email_verified FROM users WHERE id = ?');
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
        'msg' => '账号邮箱已变更，该验证链接已失效，请重新发送验证邮件',
    ], 400);
}

// 已验证过：消费令牌后直接返回成功，避免重复提示失败
if ((int)$user['email_verified'] === 1) {
    email_token_consume((int)$row['id']);
    json_out(['ok' => true, 'msg' => '该邮箱此前已完成验证', 'already' => true, 'email' => $userEmail]);
}

$pdo->prepare('UPDATE users SET email_verified = 1, email_verified_at = NOW() WHERE id = ?')
    ->execute([(int)$user['id']]);

// 单次使用：消费当前令牌，并清掉其余 verify 令牌
email_token_consume((int)$row['id']);
$pdo->prepare("DELETE FROM email_tokens WHERE user_id = ? AND purpose = 'verify'")
    ->execute([(int)$user['id']]);

// 站内信通知（失败不影响验证结果）
try {
    require_once __DIR__ . '/moderation_lib.php';
    if (function_exists('moderation_notify')) {
        moderation_notify(
            $pdo,
            (int)$user['id'],
            '邮箱验证成功',
            '你的邮箱 ' . $userEmail . ' 已完成验证，现在可以正常投稿、评论与互动。',
            '/profile'
        );
    }
} catch (Throwable $e) {
    error_log('[EMAIL_VERIFY] 站内信写入失败: ' . $e->getMessage());
}

json_out(['ok' => true, 'msg' => '邮箱验证成功', 'email' => $userEmail]);
