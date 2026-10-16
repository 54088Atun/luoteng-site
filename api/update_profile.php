<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 幂等补齐 users.bio

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$data = get_post();
$nickname = trim($data['nickname'] ?? '');
$phone = trim($data['phone'] ?? '');
$email = trim($data['email'] ?? '');
// bio 单独处理：允许提交空值以清空简介
$hasBio = array_key_exists('bio', $data);
$bio = mb_strimwidth(trim((string)($data['bio'] ?? '')), 0, 200, '', 'UTF-8');

if ($nickname === '' && $phone === '' && $email === '' && !$hasBio) {
    json_out(['ok' => false, 'msg' => '没有需要更新的内容'], 400);
}

$pdo = db();

// 获取当前用户信息
$stmt = $pdo->prepare('SELECT id, nickname, phone, email, bio FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$current = $stmt->fetch();
if (!$current) {
    json_out(['ok' => false, 'msg' => '用户不存在'], 404);
}

$updates = [];
$params = [];

// 昵称：如果变更，校验唯一性
if ($nickname !== '' && $nickname !== $current['nickname']) {
    if (mb_strlen($nickname) > 30) {
        json_out(['ok' => false, 'msg' => '昵称不能超过 30 个字符'], 400);
    }
    if (sensitive_words($nickname)) {
        json_out(['ok' => false, 'msg' => '昵称包含不当词汇'], 400);
    }
    $stmt = $pdo->prepare('SELECT id FROM users WHERE nickname = ? AND id != ?');
    $stmt->execute([$nickname, $_SESSION['user_id']]);
    if ($stmt->fetch()) {
        json_out(['ok' => false, 'msg' => '该昵称已被占用，请换一个'], 400);
    }
    $updates[] = 'nickname = ?';
    $params[] = $nickname;
}

// 简介：字段存在即更新（允许清空），并进行敏感词校验
if ($hasBio) {
    if ($bio !== '' && function_exists('sensitive_words') && sensitive_words($bio)) {
        json_out(['ok' => false, 'msg' => '简介包含不当词汇'], 400);
    }
    $updates[] = 'bio = ?';
    $params[] = $bio;
}

// 手机号：如果变更，校验格式
if ($phone !== '' && $phone !== $current['phone']) {
    if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
        json_out(['ok' => false, 'msg' => '手机号格式不正确'], 400);
    }
    $updates[] = 'phone = ?';
    $params[] = $phone;
}

// 邮箱：变更时校验格式 + 唯一性，并强制重置验证状态后重发验证邮件
$emailChanged = false;
if ($email !== '' && $email !== trim((string)($current['email'] ?? ''))) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_out(['ok' => false, 'msg' => '邮箱格式不正确'], 400);
    }
    // 唯一性：避免与他人重复（否则忘记密码会命中多个账号）
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
    $stmt->execute([$email, $_SESSION['user_id']]);
    if ($stmt->fetch()) {
        json_out(['ok' => false, 'msg' => '该邮箱已被其他账号使用'], 409);
    }
    $updates[] = 'email = ?';
    $params[] = $email;
    $emailChanged = true;

    // 换邮箱必须重新验证，否则改个邮箱即绕过验证体系
    if (users_has_email_verified()) {
        $updates[] = 'email_verified = 0';
        $updates[] = 'email_verified_at = NULL';
    }
}

if (empty($updates)) {
    json_out(['ok' => true, 'msg' => '资料无需更新']);
}

$sql = 'UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = ?';
$params[] = $_SESSION['user_id'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

// 邮箱变更后：作废旧验证令牌并向新邮箱发送验证邮件（失败不影响资料更新结果）
$verifyMailMsg = '';
if ($emailChanged) {
    try {
        require_once __DIR__ . '/email_flow_lib.php';
        email_token_invalidate((int)$_SESSION['user_id'], 'verify');
        $sent = email_send_verification(
            (int)$_SESSION['user_id'],
            $email,
            '你的账号已更新绑定邮箱，请验证新邮箱以继续使用。'
        );
        $verifyMailMsg = $sent['ok']
            ? '，验证邮件已发送至新邮箱，请查收并完成验证'
            : '，但验证邮件发送失败，请到个人中心重新发送';
    } catch (Throwable $e) {
        error_log('[UPDATE_PROFILE] 换邮箱后发送验证邮件失败: ' . $e->getMessage());
        $verifyMailMsg = '，但验证邮件发送失败，请到个人中心重新发送';
    }
}

json_out([
    'ok' => true,
    'msg' => '资料更新成功' . $verifyMailMsg,
    'nickname' => $nickname !== '' ? $nickname : $current['nickname'],
    'email_changed' => $emailChanged ? 1 : 0,
    'email_verified' => $emailChanged ? 0 : null,
]);
