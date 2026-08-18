<?php
require __DIR__ . '/config.php';

$pdo = db();
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));

// 只返回近 6 个月的记录
$stmt = $pdo->prepare(
    'SELECT m.id, m.user_id, m.mood_type, m.content, m.created_at, u.nickname AS author_nickname
     FROM moods m
     LEFT JOIN users u ON m.user_id = u.id
     WHERE m.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     ORDER BY m.created_at DESC
     LIMIT ? OFFSET ?'
);
$stmt->execute([$limit, $offset]);
$moods = $stmt->fetchAll();

// 输出转义防 XSS
foreach ($moods as &$m) {
    $m['content'] = h($m['content']);
    $m['author_nickname'] = h($m['author_nickname'] ?? '');
}
unset($m);

$current_uid = $_SESSION['user_id'] ?? null;

json_out(['ok' => true, 'moods' => $moods, 'current_uid' => $current_uid]);
