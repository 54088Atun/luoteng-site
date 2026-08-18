<?php
require __DIR__ . '/config.php';

$logged_in = isset($_SESSION['user_id']);
if (!$logged_in) {
    json_out(['ok' => true, 'logged_in' => false]);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id, username, nickname, role, avatar FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    json_out(['ok' => true, 'logged_in' => false]);
}

json_out(['ok' => true, 'logged_in' => true, 'user' => $user]);
