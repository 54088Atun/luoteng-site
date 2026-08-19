<?php
require __DIR__ . '/config.php';

$pdo = db();
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
$current_uid = $_SESSION['user_id'] ?? null;

// 只返回近 6 个月的记录；同时输出点赞数 like_count 与当前用户是否已赞 liked
$stmt = $pdo->prepare(
    'SELECT m.id, m.user_id, m.mood_type, m.content, m.created_at, u.nickname AS author_nickname,
            (SELECT COUNT(*) FROM likes l WHERE l.target_type = \'mood\' AND l.target_id = m.id) AS like_count,
            (SELECT COUNT(*) FROM likes l WHERE l.target_type = \'mood\' AND l.target_id = m.id AND l.user_id = ?) AS liked
     FROM moods m
     LEFT JOIN users u ON m.user_id = u.id
     WHERE m.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     ORDER BY m.created_at DESC
     LIMIT ? OFFSET ?'
);
$stmt->execute([$current_uid, $limit, $offset]);
$moods = $stmt->fetchAll();

// 输出转义防 XSS，并规范化数字/布尔字段
foreach ($moods as &$m) {
    $m['content'] = h($m['content']);
    $m['author_nickname'] = h($m['author_nickname'] ?? '');
    $m['like_count'] = (int)$m['like_count'];
    $m['liked'] = (int)$m['liked'] > 0;
}
unset($m);

json_out(['ok' => true, 'moods' => $moods, 'current_uid' => $current_uid]);
