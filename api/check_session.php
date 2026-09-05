<?php
require __DIR__ . '/config.php';

$logged_in = isset($_SESSION['user_id']);
$csrf = csrf_token();
if (!$logged_in) {
    json_out(['ok' => true, 'logged_in' => false, 'csrf_token' => $csrf]);
}

$pdo = db();
// A-09：确保 perms 列存在后读取
ensure_perms_column();
$stmt = $pdo->prepare('SELECT id, username, nickname, role, avatar, perms FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    json_out(['ok' => true, 'logged_in' => false, 'csrf_token' => $csrf]);
}

$user['perms'] = decode_user_perms($user['perms'] ?? null);

json_out(['ok' => true, 'logged_in' => true, 'user' => $user, 'csrf_token' => $csrf]);
