<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$data = get_post();
$page_name = trim($data['page_name'] ?? '');
$page_url = trim($data['page_url'] ?? '');

if (!$page_name || !$page_url) {
    json_out(['ok' => false, 'msg' => '参数不完整'], 400);
}

$pdo = db();
$stmt = $pdo->prepare('INSERT INTO page_visits (user_id, page_name, page_url) VALUES (?, ?, ?)');
$stmt->execute([$_SESSION['user_id'], $page_name, $page_url]);

json_out(['ok' => true, 'msg' => '已记录']);
