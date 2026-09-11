<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先注册/登录后再使用此功能'], 401);
}

// 邮箱验证门禁（D3）：发告白属写操作
require_verified_email();

// 防垃圾：每用户每 60 秒最多 3 条告白
ratelimit('confess_u' . (int)$_SESSION['user_id'], 3, 60);

$data = get_post();
$content = trim($data['content'] ?? '');
$nickname = trim($data['nickname'] ?? '');

if ($content === '') {
    json_out(['ok' => false, 'msg' => '内容不能为空'], 400);
}
if (mb_strlen($content) > 140) {
    json_out(['ok' => false, 'msg' => '内容不能超过 140 字'], 400);
}
if ($nickname !== '' && mb_strlen($nickname) > 20) {
    json_out(['ok' => false, 'msg' => '昵称不能超过 20 字'], 400);
}

$display_name = $nickname === '' ? '匿名' : $nickname;

$pdo = db();
$stmt = $pdo->prepare('INSERT INTO confessions (user_id, nickname, content) VALUES (?, ?, ?)');
$stmt->execute([$_SESSION['user_id'], $display_name, $content]);

$id = $pdo->lastInsertId();
json_out(['ok' => true, 'msg' => '发布成功', 'id' => (int)$id]);
