<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$data = get_post();
$old_password = $data['old_password'] ?? '';
$new_password = $data['new_password'] ?? '';
$confirm_password = $data['confirm_password'] ?? '';

// 新密码：8-20 位不含空格的任意字符（数字/字母/特殊字符均可，与注册规则一致）
if (!preg_match('/^\S{8,20}$/', $new_password)) {
    json_out(['ok' => false, 'msg' => '新密码需为 8-20 位，可使用数字、字母和特殊字符'], 400);
}
if ($new_password !== $confirm_password) {
    json_out(['ok' => false, 'msg' => '两次输入的新密码不一致'], 400);
}
if ($old_password === '') {
    json_out(['ok' => false, 'msg' => '请输入原密码'], 400);
}

$pdo = db();

$stmt = $pdo->prepare('SELECT id, username, password_hash, legacy_6digit FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    json_out(['ok' => false, 'msg' => '用户不存在'], 404);
}

// 验证原密码：兼容原 6 位密码（自动补 00 后验证）
$verified = password_verify($old_password, $user['password_hash']);
if (!$verified && preg_match('/^\d{6}$/', $old_password)) {
    $verified = password_verify($old_password . '00', $user['password_hash']);
}
if (!$verified) {
    json_out(['ok' => false, 'msg' => '原密码不正确'], 400);
}

// 新密码不能与原密码相同（同一密码规则下禁止相同值）
if ($old_password === $new_password || ($old_password . '00') === $new_password) {
    json_out(['ok' => false, 'msg' => '新密码不能与原密码相同'], 400);
}

// 更新密码，同时清除旧 6 位密码标记
$hash = password_hash($new_password, PASSWORD_BCRYPT);
$pdo->prepare('UPDATE users SET password_hash = ?, legacy_6digit = 0 WHERE id = ?')
    ->execute([$hash, $user['id']]);

// 修改密码后重新生成 session ID，防止会话固定
session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['username'] = $user['username'];

json_out(['ok' => true, 'msg' => '密码修改成功']);
