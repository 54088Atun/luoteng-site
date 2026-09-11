<?php
/**
 * api/forgot_password.php —— 忘记密码：发送重置邮件
 *
 * POST（无需登录，但需图形验证码 + CSRF）
 *   email   注册邮箱
 *   captcha 图形验证码（大小写不敏感）
 *
 * 响应（防用户枚举：邮箱是否存在均返回同一文案）：
 *   ok=true  "如果该邮箱已注册，我们已发送重置邮件"
 *
 * 限流：每 IP 每小时 3 次
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/email_flow_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'msg' => '请求方式错误'], 405);
}

verify_csrf();
ratelimit('forgot_password', 3, 3600);

$data = get_post();
$email = trim($data['email'] ?? '');
$captcha = trim($data['captcha'] ?? '');

// 验证码校验（大小写不敏感，校验后销毁）
$sessionCaptcha = $_SESSION['captcha'] ?? '';
if ($sessionCaptcha === '' || strcasecmp($sessionCaptcha, $captcha) !== 0) {
    json_out(['ok' => false, 'msg' => '验证码错误或已过期，请刷新后重试'], 400);
}
unset($_SESSION['captcha'], $_SESSION['captcha_ts']);

// 邮箱格式校验失败也走统一成功文案，避免泄露「哪些邮箱格式是对的」
$successMsg = '如果该邮箱已注册，我们已发送重置邮件';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_out(['ok' => true, 'msg' => $successMsg]);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id, email FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if ($user) {
    try {
        email_send_reset((int)$user['id'], $email);
    } catch (Throwable $e) {
        error_log('[FORGOT_PASSWORD] 发送重置邮件失败: ' . $e->getMessage());
    }
}

json_out(['ok' => true, 'msg' => $successMsg]);
