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

// ===== AI 调用用量（P2-5）=====
// 降级原则与上方邮件区块一致：ai_usage 表或相关列尚未迁移时，返回零值 + 就绪标记，
// 前端据此隐藏/降级该区块，**绝不 500**。
//
// 口径说明（重要，避免误读面板）：
//   - `prompt_tokens` 是上游返回的**总输入**，其中 `prompt_cached_tokens` 命中上下文缓存
//     （P2-3，按约 1/10 计价）。因此「真实计费输入」= prompt_tokens - prompt_cached_tokens。
//     只看 prompt_tokens 会明显高估成本。
//   - `cache_hit = 1` 的行表示**本地响应缓存命中**（P2-4），根本没调用上游：
//     其 token 为 NULL、latency 为本地读取耗时（通常 <1ms）。
//     故统计平均上游耗时与平均 token 时必须排除这些行，否则会被拉低而失真。
$aiReady        = false;
$aiHasCtxCache  = false;   // 是否已有 prompt_cached_tokens 列（P2-3）
$aiHasCacheHit  = false;   // 是否已有 cache_hit 列（P2-4）
$aiStats = [
    'total' => 0, 'today' => 0, 'failed' => 0, 'ok_rate' => 0,
    'cache_hits' => 0, 'cache_hit_rate' => 0,
    'upstream_calls' => 0, 'avg_upstream_ms' => 0,
    'prompt_tokens' => 0, 'prompt_cached_tokens' => 0, 'real_input_tokens' => 0,
    'ctx_cache_hit_rate' => 0, 'reply_tokens' => 0,
];
$aiSceneDist = [];
$aiDaily30   = [];

try {
    $hasAiTable = (int)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ai_usage'"
    )->fetchColumn();

    if ($hasAiTable) {
        $aiReady = true;
        $aiCols  = $pdo->query('SHOW COLUMNS FROM ai_usage')->fetchAll(PDO::FETCH_COLUMN);
        $aiHasCtxCache = in_array('prompt_cached_tokens', $aiCols, true);
        $aiHasCacheHit = in_array('cache_hit', $aiCols, true);

        // 列缺失时用常量 0 兜底，使查询在老库上依然可跑（而不是抛错）
        $ctxSum  = $aiHasCtxCache ? 'COALESCE(SUM(prompt_cached_tokens), 0)' : '0';
        $hitSum  = $aiHasCacheHit ? 'COALESCE(SUM(cache_hit), 0)' : '0';
        $hitCond = $aiHasCacheHit ? 'cache_hit = 0' : '1 = 1';

        $row = $pdo->query(
            "SELECT COUNT(*)                                        AS total,
                    SUM(DATE(created_at) = CURDATE())                AS today,
                    SUM(ok = 0)                                      AS failed,
                    {$hitSum}                                        AS cache_hits,
                    SUM({$hitCond})                                  AS upstream_calls,
                    ROUND(AVG(CASE WHEN {$hitCond} THEN latency_ms END)) AS avg_upstream_ms,
                    COALESCE(SUM(prompt_tokens), 0)                  AS prompt_tokens,
                    {$ctxSum}                                        AS prompt_cached_tokens,
                    COALESCE(SUM(reply_tokens), 0)                   AS reply_tokens
             FROM ai_usage"
        )->fetch() ?: [];

        foreach (['total', 'today', 'failed', 'cache_hits', 'upstream_calls',
                  'prompt_tokens', 'prompt_cached_tokens', 'reply_tokens'] as $k) {
            $aiStats[$k] = (int)($row[$k] ?? 0);
        }
        $aiStats['avg_upstream_ms'] = (int)($row['avg_upstream_ms'] ?? 0);

        $total = $aiStats['total'];
        $aiStats['ok_rate']            = $total > 0 ? round(($total - $aiStats['failed']) * 100 / $total, 1) : 0.0;
        $aiStats['cache_hit_rate']     = $total > 0 ? round($aiStats['cache_hits'] * 100 / $total, 1) : 0.0;
        $aiStats['real_input_tokens']  = max(0, $aiStats['prompt_tokens'] - $aiStats['prompt_cached_tokens']);
        $aiStats['ctx_cache_hit_rate'] = $aiStats['prompt_tokens'] > 0
            ? round($aiStats['prompt_cached_tokens'] * 100 / $aiStats['prompt_tokens'], 1)
            : 0.0;

        // 场景分布：除调用次数外一并返回 token，使面板能回答「哪个场景在花钱」，
        // 而不只是「调用了几次」。token 缺失（老记录/上游未返回）按 0 计。
        $aiSceneDist = $pdo->query(
            "SELECT scene,
                    COUNT(*)                       AS cnt,
                    SUM(ok = 0)                    AS failed,
                    " . ($aiHasCacheHit ? 'COALESCE(SUM(cache_hit), 0)' : '0') . " AS hits,
                    COALESCE(SUM(prompt_tokens), 0)  AS prompt_tokens,
                    {$ctxSum}                        AS ctx_cached,
                    COALESCE(SUM(reply_tokens), 0)   AS reply_tokens
             FROM ai_usage
             GROUP BY scene
             ORDER BY prompt_tokens DESC, cnt DESC"
        )->fetchAll();

        // 近 30 日趋势：把输入拆成「按全价计费」与「命中上下文缓存」两段，
        // 这样图表能直接体现 P2-3 的省钱效果，而不是只看到总量。
        $aiDaily30 = $pdo->query(
            "SELECT DATE(created_at) AS date,
                    COUNT(*)                                       AS calls,
                    COALESCE(SUM(prompt_tokens), 0)                AS prompt_tokens,
                    {$ctxSum}                                      AS ctx_cached,
                    COALESCE(SUM(reply_tokens), 0)                 AS reply_tokens
             FROM ai_usage
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
             GROUP BY DATE(created_at)
             ORDER BY date"
        )->fetchAll();
    }
} catch (Throwable $e) {
    error_log('[DASHBOARD_AI] ' . $e->getMessage());
    // 出错时退回未就绪状态：整块隐藏，不影响仪表盘其余部分
    $aiReady = false;
    $aiStats = array_map(static fn() => 0, $aiStats);
    $aiSceneDist = [];
    $aiDaily30 = [];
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
    'email_verified_ready' => $hasVerifiedCol,
    // AI 调用用量（P2-5）
    'ai_stats' => $aiStats,
    'ai_scene_dist' => $aiSceneDist,
    'ai_daily_30' => $aiDaily30,
    // 就绪标记：ai_usage 表不存在时整块隐藏；
    // 两个列标记用于前端提示「哪些指标暂不可用」（老库尚未补列时）
    'ai_ready' => $aiReady,
    'ai_ctx_cache_ready' => $aiHasCtxCache,
    'ai_cache_hit_ready' => $aiHasCacheHit
]]);
