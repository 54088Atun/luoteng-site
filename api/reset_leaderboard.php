<?php
require __DIR__ . '/config.php';

// 仅允许已登录用户执行
if (!isset($_SESSION['user_id'])) {
    json_out(['success' => false, 'message' => '请先登录'], 401);
}

$pdo = db();
$pdo->exec('TRUNCATE TABLE game_leaderboard');
json_out(['success' => true, 'message' => '排行榜已清空']);
