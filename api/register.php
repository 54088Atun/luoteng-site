<?php
require __DIR__ . '/config.php';

ratelimit('register', 3, 300);  // 每 5 分钟最多 3 次注册

$data = get_post();
$username = trim($data['username'] ?? '');
$password = $data['password'] ?? '';
$confirm_password = $data['confirm_password'] ?? '';
$phone = trim($data['phone'] ?? '');
// 邮箱必填（D5）；昵称不再由用户填写，统一随机生成（D7）
$email = trim($data['email'] ?? '');

if (!preg_match('/^\S{8,20}$/', $password)) {
    json_out(['ok' => false, 'msg' => '密码需为 8-20 位，可使用数字、字母和特殊字符'], 400);
}
if ($password !== $confirm_password) {
    json_out(['ok' => false, 'msg' => '两次输入的密码不一致'], 400);
}

// 邮箱：必填 + 格式校验
if ($email === '') {
    json_out(['ok' => false, 'msg' => '请填写邮箱'], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_out(['ok' => false, 'msg' => '邮箱格式不正确'], 400);
}
// 手机号：选填，填了才校验格式
if ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) {
    json_out(['ok' => false, 'msg' => '手机号格式不正确'], 400);
}

$pdo = db();

// 邮箱唯一性：提前检查给出明确提示（并发下也由 uk_email 唯一索引兜底）
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$stmt->execute([$email]);
if ($stmt->fetch()) {
    json_out(['ok' => false, 'msg' => '该邮箱已被注册，请直接登录或找回密码'], 409);
}

// 用户名：空则随机生成，不能中文，不重复
if ($username === '') {
    $username = 'user_' . bin2hex(random_bytes(5));
}
if (preg_match('/[\x{4e00}-\x{9fa5}]/u', $username)) {
    json_out(['ok' => false, 'msg' => '用户名不能包含中文'], 400);
}
if (strlen($username) < 2 || strlen($username) > 30) {
    json_out(['ok' => false, 'msg' => '用户名 2-30 个字符'], 400);
}

$stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
$stmt->execute([$username]);
if ($stmt->fetch()) {
    for ($i = 0; $i < 5; $i++) {
        $username = 'user_' . bin2hex(random_bytes(5));
        $stmt->execute([$username]);
        if (!$stmt->fetch()) break;
    }
    if ($i >= 5) json_out(['ok' => false, 'msg' => '用户名生成失败，请手动输入'], 500);
}

// 昵称：一律随机生成，不重复，任意字符
$adjs = ['辣味','胃痛','火锅','深夜','戒辣','泡面','麻辣','微辣','超辣','酸辣','甜辣'];
$nouns = ['小辣','阿椒','辣条','辣椒','椒麻','火火','辣辣','小胃','阿痛','小痛','吃货','大胃'];
$nickname = $adjs[array_rand($adjs)] . $nouns[array_rand($nouns)] . random_int(10, 99);
$stmt = $pdo->prepare('SELECT id FROM users WHERE nickname = ?');
$stmt->execute([$nickname]);
if ($stmt->fetch()) {
    for ($i = 0; $i < 5; $i++) {
        $nickname .= random_int(0, 9);
        $stmt->execute([$nickname]);
        if (!$stmt->fetch()) break;
    }
    if ($i >= 5) json_out(['ok' => false, 'msg' => '昵称生成失败，请稍后重试'], 500);
}

$hash = password_hash($password, PASSWORD_BCRYPT);
// 手机号未填时写 NULL（空字符串会与外键/唯一索引约束冲突）；邮箱必填
$phoneValue = $phone === '' ? null : $phone;
$stmt = $pdo->prepare('INSERT INTO users (username, nickname, password_hash, phone, email) VALUES (?, ?, ?, ?, ?)');
$stmt->execute([$username, $nickname, $hash, $phoneValue, $email]);

$newUserId = (int)$pdo->lastInsertId();

// 会话固定防护：注册成功后重新生成 session ID
session_regenerate_id(true);

$_SESSION['user_id'] = $newUserId;
$_SESSION['username'] = $username;
$_SESSION['role'] = 'user';

// 注册后自动发送验证邮件（D5）。
// 发信失败不影响注册结果；迁移未执行时也静默降级，避免阻断注册流程。
try {
    require_once __DIR__ . '/email_flow_lib.php';
    @email_send_verification($newUserId, $email, '感谢注册陆筒工作室！最后一步：验证你的邮箱。');
} catch (Throwable $e) {
    error_log('[REGISTER] 验证邮件发送失败: ' . $e->getMessage());
}

json_out(['ok' => true, 'msg' => '注册成功', 'user' => [
    'id' => $newUserId,
    'username' => $username,
    'nickname' => $nickname,
    'email' => $email,
    'email_verified' => 0,
]]);
