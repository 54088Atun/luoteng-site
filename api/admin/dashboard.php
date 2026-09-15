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

// ===== A-10 访问分析（近 30 日，数据源：登录用户访问记录）=====
// 注：原先另有一条「近 7 日每日访问量」查询，其结果前端从未消费，
// 且与下方 30 日趋势完全重叠（30 日含 7 日），故移除，避免每次加载白跑一趟聚合。

// 近 30 日每日访问趋势
$daily30 = $pdo->query("
    SELECT DATE(visited_at) as date, COUNT(*) as cnt
    FROM page_visits
    WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY DATE(visited_at)
    ORDER BY date
")->fetchAll();

// 近 30 日热门页面 TOP10
$topPages = $pdo->query("
    SELECT page_name, page_url, COUNT(*) as cnt
    FROM page_visits
    WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY page_name, page_url
    ORDER BY cnt DESC
    LIMIT 10
")->fetchAll();

// 近 30 日访问时段分布（0-23 点）
$hourlyDist = $pdo->query("
    SELECT HOUR(visited_at) as hour, COUNT(*) as cnt
    FROM page_visits
    WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY HOUR(visited_at)
    ORDER BY hour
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

// ===== A-11 邮件与邮箱验证（对应邮箱认证/邮件去向追踪功能）=====
// 降级原则：mail_logs 表或 users.email_verified 列尚未迁移时，
// 相关统计一律返回零值 + 就绪标记，前端据此隐藏该区块，绝不 500。
require_once __DIR__ . '/../mail_log_lib.php';

$mailReady        = mail_logs_ready();
$hasVerifiedCol   = users_has_email_verified();

// --- 邮箱验证覆盖 ---
// 管理员角色（super_admin/admin）为豁免角色，不要求验证，
// 故基数只算「需要验证」的用户，否则验证率会被管理员稀释得失真。
$verifyStats = ['need' => 0, 'verified' => 0, 'exempt' => 0, 'rate' => 0];
if ($hasVerifiedCol) {
    $row = $pdo->query(
        "SELECT
            SUM(role NOT IN ('super_admin','admin'))                            AS need,
            SUM(role NOT IN ('super_admin','admin') AND email_verified = 1)      AS verified,
            SUM(role IN ('super_admin','admin'))                                AS exempt
         FROM users"
    )->fetch() ?: [];
    $verifyStats['need']     = (int)($row['need'] ?? 0);
    $verifyStats['verified'] = (int)($row['verified'] ?? 0);
    $verifyStats['exempt']   = (int)($row['exempt'] ?? 0);
    $verifyStats['rate']     = $verifyStats['need'] > 0
        ? round($verifyStats['verified'] * 100 / $verifyStats['need'], 1)
        : 0.0;
}

// --- 邮件发送与点击 ---
$mailStats   = ['total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'today' => 0, 'clicked' => 0, 'click_rate' => 0];
$mailDaily30 = [];
$recentMails = [];
if ($mailReady) {
    // 空表时 SUM(...) 返回 NULL，统一用 ?? 兜成 0
    $row = $pdo->query(
        "SELECT
            COUNT(*)                        AS total,
            SUM(status = 'sent')            AS sent,
            SUM(status = 'failed')          AS failed,
            SUM(status = 'pending')         AS pending,
            SUM(DATE(created_at) = CURDATE()) AS today,
            SUM(click_count > 0)            AS clicked
         FROM mail_logs"
    )->fetch() ?: [];
    foreach (['total', 'sent', 'failed', 'pending', 'today', 'clicked'] as $k) {
        $mailStats[$k] = (int)($row[$k] ?? 0);
    }
    $mailStats['click_rate'] = $mailStats['total'] > 0
        ? round($mailStats['clicked'] * 100 / $mailStats['total'], 1)
        : 0.0;

    // 近 30 日发送趋势：已发出 / 失败 分列，供堆叠柱图使用
    $mailDaily30 = $pdo->query(
        "SELECT DATE(created_at) AS date,
                SUM(status = 'sent')   AS sent,
                SUM(status = 'failed') AS failed
         FROM mail_logs
         WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
         GROUP BY DATE(created_at)
         ORDER BY date"
    )->fetchAll();

    // 最近邮件（邮件管理页的轻量投影，便于概览快速判断发信是否正常）
    $recentMails = $pdo->query(
        'SELECT id, email, purpose, status, sent_at, click_count, last_click_result, created_at
         FROM mail_logs ORDER BY id DESC LIMIT 8'
    )->fetchAll();
}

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
    'daily_30' => $daily30,
    'top_pages' => $topPages,
    'hourly_dist' => $hourlyDist,
    'recent_users' => $recentUsers,
    'recent_visits' => $recentVisits,
    'recent_logs' => $recentLogs,
    // 邮件与邮箱验证（新增功能）
    'mail_stats' => $mailStats,
    'mail_daily_30' => $mailDaily30,
    'recent_mails' => $recentMails,
    'verify_stats' => $verifyStats,
    // 就绪标记：前端据此决定是否渲染「邮件与邮箱验证」区块
    'mail_ready' => $mailReady,
    'email_verified_ready' => $hasVerifiedCol
]]);
