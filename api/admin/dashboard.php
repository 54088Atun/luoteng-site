<?php
require __DIR__ . '/../config.php';
require_backend();

$pdo = db();

// 统计数据
$totalUsers = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$totalVisits = $pdo->query('SELECT COUNT(*) FROM page_visits')->fetchColumn();
$todayVisits = $pdo->query("SELECT COUNT(*) FROM page_visits WHERE DATE(visited_at) = CURDATE()")->fetchColumn();
$adminCount = $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('super_admin','admin')")->fetchColumn();
$totalArtworks = $pdo->query('SELECT COUNT(*) FROM artworks')->fetchColumn();
$todayArtworks = $pdo->query("SELECT COUNT(*) FROM artworks WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$totalComments = $pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn();
$todayComments = $pdo->query("SELECT COUNT(*) FROM comments WHERE DATE(created_at) = CURDATE()")->fetchColumn();

// 角色分布
$roleDist = $pdo->query("SELECT role, COUNT(*) as cnt FROM users GROUP BY role")->fetchAll();

// 最近7天每日访问量
$dailyVisits = $pdo->query("
    SELECT DATE(visited_at) as date, COUNT(*) as cnt
    FROM page_visits
    WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(visited_at)
    ORDER BY date
")->fetchAll();

// 最近注册用户
$recentUsers = $pdo->query('SELECT id, username, nickname, role, created_at FROM users ORDER BY created_at DESC LIMIT 10')->fetchAll();

// 最近访问
$recentVisits = $pdo->query(
    'SELECT pv.page_name, pv.page_url, pv.visited_at, u.nickname
     FROM page_visits pv JOIN users u ON pv.user_id = u.id
     ORDER BY pv.visited_at DESC LIMIT 20'
)->fetchAll();

// 最近操作日志
$recentLogs = $pdo->query(
    'SELECT admin_name, action, detail, created_at FROM admin_logs ORDER BY created_at DESC LIMIT 10'
)->fetchAll();

json_out(['ok' => true, 'data' => [
    'stats' => [
        'total_users' => (int)$totalUsers,
        'total_visits' => (int)$totalVisits,
        'today_visits' => (int)$todayVisits,
        'admin_count' => (int)$adminCount,
        'total_artworks' => (int)$totalArtworks,
        'today_artworks' => (int)$todayArtworks,
        'total_comments' => (int)$totalComments,
        'today_comments' => (int)$todayComments
    ],
    'role_dist' => $roleDist,
    'daily_visits' => $dailyVisits,
    'recent_users' => $recentUsers,
    'recent_visits' => $recentVisits,
    'recent_logs' => $recentLogs
]]);
