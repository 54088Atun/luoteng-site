<?php
/**
 * api/user_public.php - 作者公开页（浏览用户投稿的作者信息与其公开发布内容）
 *
 * GET ?id=<user_id>
 * 返回公开信息：昵称、用户名、头像、注册时间、简介、已发布作品/小页面列表。
 * 仅展示投稿人作者，管理员官方作品不产生作者页。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 幂等补齐 users.bio / author_id 等

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    json_out(['ok' => false, 'msg' => '用户ID无效'], 400);
}

$pdo = db();

$stmt = $pdo->prepare("SELECT id, username, nickname, avatar, bio, role, created_at,
                              (SELECT COUNT(*) FROM artworks a WHERE a.author_id = u.id AND a.status='published') AS art_cnt,
                              (SELECT COUNT(*) FROM extra_pages e WHERE e.author_id = u.id AND e.is_active = 1) AS mini_cnt
                       FROM users u WHERE u.id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) {
    json_out(['ok' => false, 'msg' => '用户不存在'], 404);
}
// 官方作者（管理员等无投稿来源）不出作者页
$stmt2 = $pdo->prepare("SELECT 1 FROM artworks WHERE author_id = ? LIMIT 1");
$stmt2->execute([$id]);
$isCreator = (bool)$stmt2->fetch();
if (!$isCreator && (int)$user['mini_cnt'] === 0) {
    json_out(['ok' => false, 'msg' => '该用户暂无公开作品'], 404);
}

// 公开作品（含点赞数）
$stmt = $pdo->prepare("SELECT a.id, a.title, a.description, a.image_url, a.category, a.tags, a.created_at,
                              (SELECT COUNT(*) FROM likes l WHERE l.target_type='artwork' AND l.target_id = a.id) AS like_count
                       FROM artworks a
                       WHERE a.author_id = ? AND a.status = 'published'
                       ORDER BY a.created_at DESC
                       LIMIT 100");
$stmt->execute([$id]);
$artworks = $stmt->fetchAll();
foreach ($artworks as &$w) {
    $w['tags'] = json_decode((string)($w['tags'] ?? '[]'), true) ?: [];
}
unset($w);

// 公开小页面
$stmt = $pdo->prepare("SELECT `key`, name, icon, description, url, link_type, sort_order,
                              (SELECT COUNT(*) FROM favorites f WHERE f.target_type='mini' AND f.target_id = e.`key`) AS favorite_count
                       FROM extra_pages e
                       WHERE e.author_id = ? AND e.is_active = 1
                       ORDER BY e.sort_order DESC, e.id ASC
                       LIMIT 100");
$stmt->execute([$id]);
$minis = $stmt->fetchAll();

json_out([
    'ok' => true,
    'user' => [
        'id'       => (int)$user['id'],
        'username' => $user['username'],
        'nickname' => $user['nickname'],
        'avatar'   => $user['avatar'],
        'created_at' => $user['created_at'],
        'bio'      => (string)($user['bio'] ?? ''),
    ],
    'artwork_count' => (int)$user['art_cnt'],
    'mini_count'    => (int)$user['mini_cnt'],
    'artworks'  => $artworks,
    'minis'     => $minis,
]);
