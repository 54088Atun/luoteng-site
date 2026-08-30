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

// 查询是否存在且属于当前用户（或当前用户为管理员）
$stmt = $pdo->prepare('SELECT c.user_id, u.role FROM confessions c JOIN users u ON u.id = ? WHERE c.id = ?');
$stmt->execute([$_SESSION['user_id'], $id]);
$row = $stmt->fetch();

if (!$row) {
    json_out(['ok' => false, 'msg' => '记录不存在'], 404);
}

$is_admin = in_array($row['role'], ['super_admin', 'admin']);
if ((int)$row['user_id'] !== (int)$_SESSION['user_id'] && !$is_admin) {
    json_out(['ok' => false, 'msg' => '无权删除'], 403);
}

$stmt = $pdo->prepare('DELETE FROM confessions WHERE id = ?');
$stmt->execute([$id]);

// 级联清理该告白的点赞记录（likes 多态表无内容外键，由代码层清理）
$stmt = $pdo->prepare("DELETE FROM likes WHERE target_type = 'confession' AND target_id = ?");
$stmt->execute([$id]);

json_out(['ok' => true, 'msg' => '已删除']);
