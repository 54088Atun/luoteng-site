<?php
/**
 * api/toggle_like.php - 告白墙 / 心情板 点赞/取消点赞（toggle）
 *
 * 依赖 likes 表（多态点赞）：
 *   id, target_type('confession'|'mood'), target_id, user_id, created_at
 *   UNIQUE KEY (target_type, target_id, user_id) 保证同一用户对同一内容只赞一次
 *
 * 请求：POST { target_type: 'confession'|'mood', target_id: int }
 * 返回：{ ok, liked(bool), like_count(int) }
 */

require __DIR__ . '/config.php';

// 点赞要求登录，防刷
if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先注册/登录后再使用此功能'], 401);
}

// 邮箱验证门禁（D3）：点赞属写操作
require_verified_email();

// 防刷：每用户每 30 秒最多 10 次点赞/取消操作
ratelimit('like_u' . (int)$_SESSION['user_id'], 10, 30);

$data = get_post();
$targetType = $data['target_type'] ?? '';
$targetId   = (int)($data['target_id'] ?? 0);

$allowedTypes = ['confession' => 'confessions', 'mood' => 'moods'];
if (!isset($allowedTypes[$targetType])) {
    json_out(['ok' => false, 'msg' => '参数错误'], 400);
}
if ($targetId <= 0) {
    json_out(['ok' => false, 'msg' => '参数错误'], 400);
}

$pdo    = db();
$table  = $allowedTypes[$targetType];
$uid    = (int)$_SESSION['user_id'];

// 校验目标内容存在
$stmt = $pdo->prepare("SELECT id FROM `{$table}` WHERE id = ?");
$stmt->execute([$targetId]);
if (!$stmt->fetch()) {
    json_out(['ok' => false, 'msg' => '内容不存在或已删除'], 404);
}

// 查询当前是否已赞
$stmt = $pdo->prepare(
    'SELECT id FROM likes WHERE target_type = ? AND target_id = ? AND user_id = ?'
);
$stmt->execute([$targetType, $targetId, $uid]);
$exists = $stmt->fetch();

if ($exists) {
    // 取消点赞
    $stmt = $pdo->prepare('DELETE FROM likes WHERE id = ?');
    $stmt->execute([$exists['id']]);
} else {
    // 点赞（INSERT IGNORE + 唯一索引兜底，防并发重复）
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO likes (target_type, target_id, user_id) VALUES (?, ?, ?)'
    );
    $stmt->execute([$targetType, $targetId, $uid]);
}

// 以最终落库状态为准（处理并发边界）
$stmt = $pdo->prepare(
    'SELECT id FROM likes WHERE target_type = ? AND target_id = ? AND user_id = ?'
);
$stmt->execute([$targetType, $targetId, $uid]);
$liked = (bool)$stmt->fetch();

// 返回最新点赞数
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM likes WHERE target_type = ? AND target_id = ?'
);
$stmt->execute([$targetType, $targetId]);
$likeCount = (int)$stmt->fetchColumn();

json_out(['ok' => true, 'liked' => $liked, 'like_count' => $likeCount]);
