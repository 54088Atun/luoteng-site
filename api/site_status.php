<?php
/**
 * 站点状态接口（阶段 B）
 * 返回闭站状态、公告、当前会话管理员是否可 Bypass。
 * GET /api/site_status
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../site_closed.php';

$closed = site_is_closed();

$flagFile = __DIR__ . '/../site_closed.json';
$announcement = '';
if (file_exists($flagFile)) {
    $flag = json_decode(file_get_contents($flagFile), true);
    $announcement = $flag['announcement'] ?? '';
}

json_success([
    'closed'       => $closed,
    'announcement' => $announcement,
    'admin_bypass' => is_admin_session(),
]);