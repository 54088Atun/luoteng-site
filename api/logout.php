<?php
require __DIR__ . '/config.php';

// 退出登录：清空会话数据并更换会话 ID。
// 同时下发**新会话的**令牌 —— 否则客户端仍持有已作废的令牌，
// 退出后立刻做「忘记密码」等写操作必然 403（用户会误判成验证码坏了）。
$csrf = session_fresh_start();

json_out(['ok' => true, 'msg' => '已退出登录', 'csrf_token' => $csrf]);
