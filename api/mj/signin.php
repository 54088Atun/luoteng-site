<?php
/**
 * 签到系统 API
 * GET  /api/mj/signin.php              — 返回当月签到记录 + 里程碑状态
 * POST /api/mj/signin.php action=sign  — 执行今日签到（50豆）
 * POST /api/mj/signin.php action=claim_bonus&milestone=5 — 领取里程碑奖励
 */
require_once __DIR__ . '/config.php';
$uid = auth();
$db = db();

define('TABLE_SIGNIN', 'game_mj_signin');
define('TABLE_BONUS', 'game_mj_signin_bonus');

// 自动建表
$db->exec("CREATE TABLE IF NOT EXISTS " . TABLE_SIGNIN . " (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uid INT NOT NULL,
    sign_date DATE NOT NULL,
    beans_rewarded INT NOT NULL DEFAULT 0,
    INDEX idx_uid_date (uid, sign_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$db->exec("CREATE TABLE IF NOT EXISTS " . TABLE_BONUS . " (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uid INT NOT NULL,
    year SMALLINT NOT NULL,
    month TINYINT NOT NULL,
    milestone_days INT NOT NULL,
    beans INT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY idx_uid_ym_m (uid, year, month, milestone_days)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ===== 里程碑配置 =====
$MILESTONES = [
    5  => 100,
    10 => 150,
    15 => 200,
    20 => 250,
    25 => 300,
    30 => 350,
];

// ===== GET：返回当月签到数据 + 里程碑 =====
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $year  = isset($_GET['y']) ? (int)$_GET['y'] : (int)date('Y');
    $month = isset($_GET['m']) ? (int)$_GET['m'] : (int)date('m');

    $daysInMonth = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
    $todayDay    = (int)date('d');
    $isCurrentMonth = ($year === (int)date('Y') && $month === (int)date('m'));

    // 签到记录
    $stmt = $db->prepare(
        "SELECT sign_date FROM " . TABLE_SIGNIN .
        " WHERE uid = ? AND YEAR(sign_date) = ? AND MONTH(sign_date) = ? ORDER BY sign_date ASC"
    );
    $stmt->execute([$uid, $year, $month]);
    $records = $stmt->fetchAll();

    $signedDates = [];
    foreach ($records as $r) {
        $signedDates[] = (int)substr($r['sign_date'], 8, 2);
    }
    $signedCount = count($signedDates);
    $todaySigned = $isCurrentMonth ? in_array($todayDay, $signedDates) : false;

    // 已领取的里程碑
    $bonusStmt = $db->prepare(
        "SELECT milestone_days, beans FROM " . TABLE_BONUS .
        " WHERE uid = ? AND year = ? AND month = ?"
    );
    $bonusStmt->execute([$uid, $year, $month]);
    $claimedRows = $bonusStmt->fetchAll();
    $claimed = [];
    foreach ($claimedRows as $r) {
        $claimed[(int)$r['milestone_days']] = true;
    }

    // 构建里程碑列表
    $milestones = [];
    foreach ($MILESTONES as $days => $beans) {
        $milestones[] = [
            'days'    => $days,
            'beans'   => $beans,
            'claimed' => isset($claimed[$days]),
            'reachable' => $isCurrentMonth && $signedCount >= $days && !isset($claimed[$days]),
        ];
    }

    json([
        'ok'            => true,
        'year'          => $year,
        'month'         => $month,
        'days_in_month' => $daysInMonth,
        'today'         => $todayDay,
        'today_signed'  => $todaySigned,
        'signed_dates'  => $signedDates,
        'signed_count'  => $signedCount,
        'milestones'    => $milestones,
    ]);
    exit;
}

// ===== POST =====
$action = post('action', '');

// === 每日签到 ===
if ($action === 'sign') {
    $today = date('Y-m-d');
    $year  = (int)date('Y');
    $month = (int)date('m');

    $check = $db->prepare("SELECT COUNT(*) AS c FROM " . TABLE_SIGNIN . " WHERE uid = ? AND sign_date = ?");
    $check->execute([$uid, $today]);
    if ((int)$check->fetch()['c'] > 0) {
        json(['ok' => false, 'error' => 'already_signed']);
    }

    $reward = 50;

    $db->prepare("INSERT INTO " . TABLE_SIGNIN . " (uid, sign_date, beans_rewarded) VALUES (?, ?, ?)")
       ->execute([$uid, $today, $reward]);

    $db->prepare("UPDATE " . TABLE_USERS . " SET beans = beans + ? WHERE uid = ?")
       ->execute([$reward, $uid]);

    // 返回签到后天数
    $cntStmt = $db->prepare(
        "SELECT COUNT(*) AS c FROM " . TABLE_SIGNIN .
        " WHERE uid = ? AND YEAR(sign_date) = ? AND MONTH(sign_date) = ?"
    );
    $cntStmt->execute([$uid, $year, $month]);
    $signedCount = (int)$cntStmt->fetch()['c'];

    json([
        'ok'           => true,
        'reward'       => $reward,
        'signed_count' => $signedCount,
    ]);
    exit;
}

// === 领取里程碑 ===
if ($action === 'claim_bonus') {
    $milestone = (int)post('milestone', 0);
    if (!isset($MILESTONES[$milestone])) {
        json(['ok' => false, 'error' => '无效的里程碑']);
    }

    $year  = (int)date('Y');
    $month = (int)date('m');

    // 检查签到天数是否达标
    $cntStmt = $db->prepare(
        "SELECT COUNT(*) AS c FROM " . TABLE_SIGNIN .
        " WHERE uid = ? AND YEAR(sign_date) = ? AND MONTH(sign_date) = ?"
    );
    $cntStmt->execute([$uid, $year, $month]);
    $signedCount = (int)$cntStmt->fetch()['c'];

    if ($signedCount < $milestone) {
        json(['ok' => false, 'error' => '签到天数不足']);
    }

    // 检查是否已领取
    $check = $db->prepare(
        "SELECT COUNT(*) AS c FROM " . TABLE_BONUS .
        " WHERE uid = ? AND year = ? AND month = ? AND milestone_days = ?"
    );
    $check->execute([$uid, $year, $month, $milestone]);
    if ((int)$check->fetch()['c'] > 0) {
        json(['ok' => false, 'error' => '已领取过']);
    }

    $beans = $MILESTONES[$milestone];

    // 写入领取记录
    $db->prepare(
        "INSERT INTO " . TABLE_BONUS . " (uid, year, month, milestone_days, beans) VALUES (?, ?, ?, ?, ?)"
    )->execute([$uid, $year, $month, $milestone, $beans]);

    // 加豆
    $db->prepare("UPDATE " . TABLE_USERS . " SET beans = beans + ? WHERE uid = ?")
       ->execute([$beans, $uid]);

    json([
        'ok'    => true,
        'beans' => $beans,
    ]);
    exit;
}

json(['ok' => false, 'error' => '无效操作']);
