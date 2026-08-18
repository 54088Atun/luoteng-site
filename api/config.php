<?php
require_once __DIR__ . '/../config.php';

// 基础管理员权限（admin 或 super_admin）
function require_admin(): void {
    if (!isset($_SESSION['user_id'])) { json_out(['ok'=>false,'msg'=>'请先登录'],401); }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || !in_array($user['role'], ['admin','super_admin'])) {
        json_out(['ok'=>false,'msg'=>'无权限'],403);
    }
}

// 后台访问权限（含观察者，仅查看）
function require_backend(): void {
    if (!isset($_SESSION['user_id'])) { json_out(['ok'=>false,'msg'=>'请先登录'],401); }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || !in_array($user['role'], ['super_admin','admin','observer'])) {
        json_out(['ok'=>false,'msg'=>'无权限'],403);
    }
}

// 仅超级管理员
function require_super_admin(): void {
    if (!isset($_SESSION['user_id'])) { json_out(['ok'=>false,'msg'=>'请先登录'],401); }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['role'] !== 'super_admin') {
        json_out(['ok'=>false,'msg'=>'仅超级管理员可操作'],403);
    }
}
