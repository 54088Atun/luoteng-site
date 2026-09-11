<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先注册/登录后再使用此功能'], 401);
}

// 邮箱验证门禁（D3）：发心情属写操作
require_verified_email();

// 防垃圾：每用户每 60 秒最多 5 条心情
ratelimit('mood_u' . (int)$_SESSION['user_id'], 5, 60);

$data = get_post();
$content = trim($data['content'] ?? '');
$mood_type = trim($data['mood_type'] ?? 'calm');

$valid_types = ['happy', 'sad', 'angry', 'calm', 'spicy'];
if (!in_array($mood_type, $valid_types)) {
    $mood_type = 'calm';
}

if ($content === '') {
    json_out(['ok' => false, 'msg' => '内容不能为空'], 400);
}
if (mb_strlen($content) > 140) {
    json_out(['ok' => false, 'msg' => '内容不能超过 140 字'], 400);
}

$pdo = db();
$stmt = $pdo->prepare('INSERT INTO moods (user_id, mood_type, content) VALUES (?, ?, ?)');
$stmt->execute([$_SESSION['user_id'], $mood_type, $content]);

$id = $pdo->lastInsertId();
json_out(['ok' => true, 'msg' => '发布成功', 'id' => (int)$id]);
