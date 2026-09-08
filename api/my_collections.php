<?php
/**
 * api/my_collections.php - 个人中心「我的互动」聚合
 *
 * 返回当前登录用户的：
 *   liked_artworks    我赞过的作品（含最新状态）
 *   favorited_artworks 我收藏的作品
 *   favorited_minis    我收藏的小页面
 *   commented_artworks 我评论过的作品
 *
 * GET（需登录）
 */
require_once __DIR__ . '/config.php';

if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}
$pdo = db();
$uid = (int)$_SESSION['user_id'];

/* 我赞过的作品 */
$stmt = $pdo->prepare("SELECT a.id, a.title, a.description, a.image_url, a.category, a.author_id, u.nickname AS author_name,
                              l.created_at AS acted_at
                       FROM likes l
                       JOIN artworks a ON a.id = CAST(l.target_id AS UNSIGNED)
                       LEFT JOIN users u ON u.id = a.author_id
                       WHERE l.target_type='artwork' AND l.user_id = ?
                         AND a.status = 'published'
                       ORDER BY l.created_at DESC LIMIT 200");
$stmt->execute([$uid]);
$likedArtworks = $stmt->fetchAll();

/* 我收藏的作品 */
$stmt = $pdo->prepare("SELECT a.id, a.title, a.description, a.image_url, a.category, a.author_id, u.nickname AS author_name,
                              f.created_at AS acted_at
                       FROM favorites f
                       JOIN artworks a ON a.id = CAST(f.target_id AS UNSIGNED)
                       LEFT JOIN users u ON u.id = a.author_id
                       WHERE f.target_type='artwork' AND f.user_id = ?
                         AND a.status = 'published'
                       ORDER BY f.created_at DESC LIMIT 200");
$stmt->execute([$uid]);
$favArtworks = $stmt->fetchAll();

/* 我收藏的小页面 */
$stmt = $pdo->prepare("SELECT e.`key`, e.name, e.icon, e.description, e.url, e.link_type, e.author_id, u.nickname AS author_name,
                              f.created_at AS acted_at
                       FROM favorites f
                       JOIN extra_pages e ON e.`key` = f.target_id
                       LEFT JOIN users u ON u.id = e.author_id
                       WHERE f.target_type='mini' AND f.user_id = ?
                         AND e.is_active = 1
                       ORDER BY f.created_at DESC LIMIT 200");
$stmt->execute([$uid]);
$favMinis = $stmt->fetchAll();

/* 我评论过的作品 */
$stmt = $pdo->prepare("SELECT a.id, a.title, a.image_url, a.category, MAX(c.created_at) AS acted_at, COUNT(c.id) AS my_comments
                       FROM comments c
                       JOIN artworks a ON a.id = c.artwork_id
                       WHERE c.user_id = ?
                         AND c.status = 'approved'
                         AND a.status = 'published'
                       GROUP BY a.id, a.title, a.image_url, a.category
                       ORDER BY acted_at DESC LIMIT 200");
$stmt->execute([$uid]);
$commented = $stmt->fetchAll();

foreach ([&$likedArtworks, &$favArtworks, &$commented] as &$list) {
    foreach ($list as &$r) {
        if (!empty($r['author_id'])) {
            $r['author_page'] = '/user/' . (int)$r['author_id'];
        } else {
            $r['author_page'] = '';
        }
    }
    unset($r);
}
unset($list);
foreach ($favMinis as &$r) {
    if (!empty($r['author_id'])) {
        $r['author_page'] = '/user/' . (int)$r['author_id'];
    } else {
        $r['author_page'] = '';
    }
}
unset($r);

json_out([
    'ok' => true,
    'liked_artworks'      => $likedArtworks,
    'favorited_artworks'  => $favArtworks,
    'favorited_minis'     => $favMinis,
    'commented_artworks'  => $commented,
]);
