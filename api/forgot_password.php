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

// ===== 两级限流 =====
//
// ① 尝试次数（防验证码爆破）：宽松，每次请求都计数。
//    与 ② 分离的意义：验证码本身就是防自动化的关卡，不该因为「用户填错几次验证码」
//    就把发信配额也一并吃掉。
$wait = ratelimit_peek('forgot_password_attempt', 30, 3600);
if ($wait > 0) {
    if (!headers_sent()) header('Retry-After: ' . $wait);
    json_out([
        'ok'          => false,
        'code'        => 'rate_limited',
        'msg'         => '尝试次数过多，请稍后再试（' . ratelimit_wait_text($wait) . '后可重试）',
        'retry_after' => $wait,
    ], 429);
}
ratelimit_hit('forgot_password_attempt', 3600);

$data = get_post();
$email = trim($data['email'] ?? '');
$captcha = trim($data['captcha'] ?? '');

// 验证码校验（大小写不敏感，校验后销毁）
// 带 code='captcha' 供前端区分：只有这种情况才需要换一张验证码
$sessionCaptcha = $_SESSION['captcha'] ?? '';
if ($sessionCaptcha === '' || strcasecmp($sessionCaptcha, $captcha) !== 0) {
    json_out(['ok' => false, 'code' => 'captcha', 'msg' => '验证码错误或已过期，请刷新后重试'], 400);
}
unset($_SESSION['captcha'], $_SESSION['captcha_ts']);

// ② 发信配额：**仅在验证码通过后**才开始计数。
//
// 旧实现把限流放在验证码校验之前，导致「填错验证码」也算一次发信配额：
// 用户连错几次就被锁 1 小时，而返回的是 429 —— 他看不到「限流」二字，
// 只看到验证码在刷新，于是合理但错误地判断成「验证码坏了」。
$wait = ratelimit_peek('forgot_password', 5, 3600);
if ($wait > 0) {
    if (!headers_sent()) header('Retry-After: ' . $wait);
    json_out([
        'ok'          => false,
        'code'        => 'rate_limited',
        'msg'         => '发送过于频繁，请稍后再试（' . ratelimit_wait_text($wait) . '后可重试）',
        'retry_after' => $wait,
    ], 429);
}
ratelimit_hit('forgot_password', 3600);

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
