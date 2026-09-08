<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 幂等补齐 users.bio

if (!isset($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '未登录'], 401);
}

$data = get_post();
$nickname = trim($data['nickname'] ?? '');
$phone = trim($data['phone'] ?? '');
$email = trim($data['email'] ?? '');
// bio 单独处理：允许提交空值以清空简介
$hasBio = array_key_exists('bio', $data);
$bio = mb_strimwidth(trim((string)($data['bio'] ?? '')), 0, 200, '', 'UTF-8');

if ($nickname === '' && $phone === '' && $email === '' && !$hasBio) {
    json_out(['ok' => false, 'msg' => '没有需要更新的内容'], 400);
}

$pdo = db();

// 获取当前用户信息
$stmt = $pdo->prepare('SELECT id, nickname, phone, email, bio FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$current = $stmt->fetch();
if (!$current) {
    json_out(['ok' => false, 'msg' => '用户不存在'], 404);
}

$updates = [];
$params = [];

// 昵称：如果变更，校验唯一性
if ($nickname !== '' && $nickname !== $current['nickname']) {
    if (mb_strlen($nickname) > 30) {
        json_out(['ok' => false, 'msg' => '昵称不能超过 30 个字符'], 400);
    }
    if (sensitive_words($nickname)) {
        json_out(['ok' => false, 'msg' => '昵称包含不当词汇'], 400);
    }
    $stmt = $pdo->prepare('SELECT id FROM users WHERE nickname = ? AND id != ?');
    $stmt->execute([$nickname, $_SESSION['user_id']]);
    if ($stmt->fetch()) {
        json_out(['ok' => false, 'msg' => '该昵称已被占用，请换一个'], 400);
    }
    $updates[] = 'nickname = ?';
    $params[] = $nickname;
}

// 简介：字段存在即更新（允许清空），并进行敏感词校验
if ($hasBio) {
    if ($bio !== '' && function_exists('sensitive_words') && sensitive_words($bio)) {
        json_out(['ok' => false, 'msg' => '简介包含不当词汇'], 400);
    }
    $updates[] = 'bio = ?';
    $params[] = $bio;
}

// 手机号：如果变更，校验格式
if ($phone !== '' && $phone !== $current['phone']) {
    if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
        json_out(['ok' => false, 'msg' => '手机号格式不正确'], 400);
    }
    $updates[] = 'phone = ?';
    $params[] = $phone;
}

// 邮箱：如果变更，校验格式
if ($email !== '' && $email !== ($current['email'] ?? '')) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_out(['ok' => false, 'msg' => '邮箱格式不正确'], 400);
    }
    $updates[] = 'email = ?';
    $params[] = $email;
}

if (empty($updates)) {
    json_out(['ok' => true, 'msg' => '资料无需更新']);
}

$sql = 'UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = ?';
$params[] = $_SESSION['user_id'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

json_out(['ok' => true, 'msg' => '资料更新成功', 'nickname' => $nickname !== '' ? $nickname : $current['nickname']]);
