<?php
// 闭站状态判断 —— 被 index.php 和 check_closed.php 共用
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

function site_is_closed(): bool {
    $flagFile = __DIR__ . '/site_closed.json';
    if (!file_exists($flagFile)) return false;
    $data = json_decode(file_get_contents($flagFile), true);
    return !empty($data['closed']);
}

function is_admin_session(): bool {
    return isset($_SESSION['user_id']) && isset($_SESSION['role'])
        && in_array($_SESSION['role'], ['super_admin', 'admin']);
}
