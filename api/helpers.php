<?php
/**
 * api/helpers.php - API 层统一入口与通用函数
 *
 * 统一加载链（所有 API 入口只需 require 本文件或 api/config.php）：
 *   api/helpers.php
 *     ├─ require 根 config.php（提供 db()/json_out()/get_post()/h()/safe_error()/csrf 等）
 *     └─ 定义权限校验函数 require_admin / require_backend / require_super_admin
 *
 * 麻将子系统（api/mj/）直接 require 根 config.php，不经过本文件（另有 JWT 等专属函数）。
 * WebSocket（ws/）同样直接 require 根 config.php。
 */

require_once __DIR__ . '/../config.php';

/**
 * 统一权限中间件（阶段 B）
 * @param array|string $roles  允许的角色（可多个）
 * @param string       $msg    无权限提示文案
 */
function require_role(array|string $roles, string $msg = '无权限'): void {
    if (!isset($_SESSION['user_id'])) {
        json_out(['ok'=>false,'msg'=>'请先登录'], 401);
    }
    $allowed = is_array($roles) ? $roles : [$roles];
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || !in_array($user['role'], $allowed, true)) {
        json_out(['ok'=>false,'msg'=>$msg], 403);
    }
}

/**
 * 基础管理员权限（admin 或 super_admin）
 */
function require_admin(): void {
    require_role(['admin', 'super_admin']);
}

/**
 * 后台访问权限（含观察者，仅查看）
 */
function require_backend(): void {
    require_role(['super_admin', 'admin', 'observer']);
}

/**
 * 仅超级管理员
 */
function require_super_admin(): void {
    require_role('super_admin', '仅超级管理员可操作');
}
