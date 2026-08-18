<?php
require __DIR__ . '/config.php';

$pdo = db();
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));

// 只返回近 6 个月的记录
$stmt = $pdo->prepare(
    'SELECT c.id, c.user_id, c.nickname, c.content, c.created_at, u.nickname AS author_nickname
     FROM confessions c
     LEFT JOIN users u ON c.user_id = u.id
     WHERE c.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     ORDER BY c.created_at DESC
     LIMIT ? OFFSET ?'
);
$stmt->execute([$limit, $offset]);
$confessions = $stmt->fetchAll();

// 输出转义防 XSS
foreach ($confessions as &$c) {
    $c['content'] = h($c['content']);
    $c['nickname'] = h($c['nickname']);
    $c['author_nickname'] = h($c['author_nickname'] ?? '');
}
unset($c);

// 返回当前登录用户 ID，用于前端判断是否可删除
$current_uid = $_SESSION['user_id'] ?? null;

json_out(['ok' => true, 'confessions' => $confessions, 'current_uid' => $current_uid]);
