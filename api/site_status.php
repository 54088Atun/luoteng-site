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
$closedAt = null;
$resumeAt = null;
if (file_exists($flagFile)) {
    $flag = json_decode(file_get_contents($flagFile), true);
    if (is_array($flag)) {
        $announcement = $flag['announcement'] ?? '';
        $closedAt = $flag['closed_at'] ?? null;
        $resumeAt = $flag['resume_at'] ?? null;
    }
}

json_success([
    'closed'       => $closed,
    'announcement' => $announcement,
    'closed_at'    => $closedAt,
    'resume_at'    => $resumeAt,
    'admin_bypass' => is_admin_session(),
]);