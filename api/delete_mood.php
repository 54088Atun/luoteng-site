<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$data = get_post();
$id = (int)($data['id'] ?? 0);
if ($id <= 0) {
    json_out(['ok' => false, 'msg' => '参数错误'], 400);
}

$pdo = db();

$stmt = $pdo->prepare('SELECT m.user_id, u.role FROM moods m JOIN users u ON u.id = ? WHERE m.id = ?');
$stmt->execute([$_SESSION['user_id'], $id]);
$row = $stmt->fetch();

if (!$row) {
    json_out(['ok' => false, 'msg' => '记录不存在'], 404);
}

$is_admin = in_array($row['role'], ['super_admin', 'admin']);
if ((int)$row['user_id'] !== (int)$_SESSION['user_id'] && !$is_admin) {
    json_out(['ok' => false, 'msg' => '无权删除'], 403);
}

$stmt = $pdo->prepare('DELETE FROM moods WHERE id = ?');
$stmt->execute([$id]);

// 级联清理该心情的点赞记录（likes 多态表无内容外键，由代码层清理）
$stmt = $pdo->prepare("DELETE FROM likes WHERE target_type = 'mood' AND target_id = ?");
$stmt->execute([$id]);

json_out(['ok' => true, 'msg' => '已删除']);
