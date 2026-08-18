<?php
/**
 * JWT 签发端点
 * GET /api/mj/auth_jwt.php
 * 要求：已通过 Session 登录
 * 返回：{ok: true, token: "xxx.xxx.xxx", uid: 123}
 */
require_once __DIR__ . '/config.php';

// 强制使用 Session 验证（不走 JWT 路径避免循环）
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    json(['ok' => false, 'error' => '请先登录']);
}

$uid = (int)$_SESSION['user_id'];
$token = generateJWT($uid);

json([
    'ok'    => true,
    'token' => $token,
    'uid'   => $uid,
]);
