<?php
require __DIR__ . '/config.php';

$pdo = db();
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
$current_uid = $_SESSION['user_id'] ?? null;

// 只返回近 6 个月的记录；同时输出点赞数 like_count 与当前用户是否已赞 liked
$stmt = $pdo->prepare(
    'SELECT c.id, c.user_id, c.nickname, c.content, c.created_at, u.nickname AS author_nickname,
            (SELECT COUNT(*) FROM likes l WHERE l.target_type = \'confession\' AND l.target_id = c.id) AS like_count,
            (SELECT COUNT(*) FROM likes l WHERE l.target_type = \'confession\' AND l.target_id = c.id AND l.user_id = ?) AS liked
     FROM confessions c
     LEFT JOIN users u ON c.user_id = u.id
     WHERE c.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     ORDER BY c.created_at DESC
     LIMIT ? OFFSET ?'
);
$stmt->execute([$current_uid, $limit, $offset]);
$confessions = $stmt->fetchAll();

// 输出转义防 XSS，并规范化数字/布尔字段
foreach ($confessions as &$c) {
    $c['content'] = h($c['content']);
    $c['nickname'] = h($c['nickname']);
    $c['author_nickname'] = h($c['author_nickname'] ?? '');
    $c['like_count'] = (int)$c['like_count'];
    $c['liked'] = (int)$c['liked'] > 0;
}
unset($c);

// 返回当前登录用户 ID，用于前端判断是否可删除

json_out(['ok' => true, 'confessions' => $confessions, 'current_uid' => $current_uid]);
