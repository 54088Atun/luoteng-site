<?php
/**
 * 获取/重置每日麻将豆
 * GET /api/mj/getBeans.php
 */
require_once __DIR__ . '/config.php';
$uid = auth();

$db = db();

// 检查是否需要重置（每日 00:00）
$user = $db->prepare("SELECT beans, last_reset_time FROM " . TABLE_USERS . " WHERE uid = ?");
$user->execute([$uid]);
$row = $user->fetch();

if (!$row) {
    // 新用户，创建记录
    $db->prepare("INSERT INTO " . TABLE_USERS . " (uid, beans, last_reset_time) VALUES (?, 100, NOW())")->execute([$uid]);
    json(['ok' => true, 'beans' => 100, 'max_beans' => 100]);
}

$beans = (int)$row['beans'];
$lastReset = $row['last_reset_time'];
$today = date('Y-m-d');

if (substr($lastReset, 0, 10) !== $today) {
    // 新的一天，重置为 min(beans+500, 500)
    $beans = min($beans + 500, 500);
    $db->prepare("UPDATE " . TABLE_USERS . " SET beans = ?, last_reset_time = NOW() WHERE uid = ?")->execute([$beans, $uid]);
}

json(['ok' => true, 'beans' => $beans, 'max_beans' => 500]);
