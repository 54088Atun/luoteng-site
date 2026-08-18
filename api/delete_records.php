<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$data = get_post();
$type = trim($data['type'] ?? 'all');
$valid_types = ['all', 'visits', 'confessions', 'moods'];
if (!in_array($type, $valid_types)) {
    json_out(['ok' => false, 'msg' => '无效的记录类型'], 400);
}

$pdo = db();
$uid = $_SESSION['user_id'];
$deleted = [];

if ($type === 'all' || $type === 'visits') {
    $stmt = $pdo->prepare('DELETE FROM page_visits WHERE user_id = ?');
    $stmt->execute([$uid]);
    $deleted['visits'] = $stmt->rowCount();
}

if ($type === 'all' || $type === 'confessions') {
    $stmt = $pdo->prepare('DELETE FROM confessions WHERE user_id = ?');
    $stmt->execute([$uid]);
    $deleted['confessions'] = $stmt->rowCount();
}

if ($type === 'all' || $type === 'moods') {
    $stmt = $pdo->prepare('DELETE FROM moods WHERE user_id = ?');
    $stmt->execute([$uid]);
    $deleted['moods'] = $stmt->rowCount();
}

$total = array_sum($deleted);
json_out(['ok' => true, 'msg' => "已删除 {$total} 条记录", 'deleted' => $deleted, 'total' => $total]);
