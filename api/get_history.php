<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT page_name, page_url, visited_at FROM page_visits
     WHERE user_id = ? AND visited_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     ORDER BY visited_at DESC LIMIT 50'
);
$stmt->execute([$_SESSION['user_id']]);
$history = $stmt->fetchAll();

json_out(['ok' => true, 'history' => $history]);
