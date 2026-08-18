<?php
/**
 * 操作日志查询 API
 * 登录后台用户均可查
 */
require __DIR__ . '/../config.php';
require_backend();

$action = trim($_GET['action'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));

$where  = '';
$params = [];

if ($action !== '') {
    $where  = 'WHERE action = ?';
    $params = [$action];
}

$result = db_paginate(
    "SELECT id, admin_id, admin_name, action, detail, ip, created_at FROM admin_logs $where ORDER BY created_at DESC",
    $params,
    $page,
    30
);

json_out([
    'ok'       => true,
    'logs'     => $result['rows'],
    'total'    => $result['total'],
    'page'     => $result['page'],
    'pages'    => $result['total_pages'],
    'per_page' => $result['per_page'],
]);
