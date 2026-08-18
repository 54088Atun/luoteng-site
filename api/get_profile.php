<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id, username, nickname, phone, email, role, avatar FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    json_out(['ok' => false, 'msg' => '用户不存在'], 404);
}

json_out(['ok' => true, 'user' => $user]);
