<?php
require_once __DIR__ . '/../config.php';

// ===== A-09 后台可写模块集合（key → 展示名）=====
const ADMIN_MODULES = [
    'users'         => '用户管理',
    'artworks'      => '作品管理',
    'categories'    => '分类标签',
    'comments'      => '评论管理',
    'feedback'      => '反馈管理',
    'announcements' => '公告管理',
    'changelog'     => '日志管理',
    'mahjong'       => '麻将管理',
    'maintenance'   => '维护管理',
    'config'        => '站点配置',
    'nav'           => '导航管理',
    'backup'        => '数据备份',
    'media'         => '媒体库',
    'banners'       => '轮播管理',
    'ai'            => 'AI 文案助手',
    'review'        => '投稿审核',
];

/**
 * 脚本名 → 模块映射（供 require_admin 自动做模块级写门禁；null = 不限制）。
 * 注意：读操作走 require_backend，不受此处影响。
 */
function current_admin_module(): ?string {
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $map = [
        'users.php'          => 'users',
        'artworks.php'       => 'artworks',
        'artwork_images.php' => 'artworks',
        'taxonomy.php'       => 'categories',
        'comments.php'       => 'comments',
        'feedback.php'       => 'feedback',
        'announcement.php'   => 'announcements',
        'changelog.php'      => 'changelog',
        'mahjong.php'        => 'mahjong',
        'maintenance.php'    => 'maintenance',
        'site_config.php'    => 'config',
        'nav_config.php'     => 'nav',
        'backup.php'         => 'backup',
        'media.php'          => 'media',
        'banners.php'        => 'banners',
        'ai_writer.php'      => 'ai',
        'extra_pages.php'    => 'extras',
    ];
    return $map[$script] ?? null;
}

/**
 * 判断用户 perms（JSON 字符串）是否允许管理某模块。
 * NULL / 空 / 空对象 = 老用户，默认全模块可管（向后兼容）。
 */
function user_can_manage_module(?string $permsJson, string $module): bool {
    if ($permsJson === null || trim($permsJson) === '') return true;
    $perms = json_decode($permsJson, true);
    if (!is_array($perms) || $perms === []) return true;
    return !empty($perms[$module]);
}

/**
 * 解析 perms JSON → 数组（供前端回显），非法返回 null。
 */
function decode_user_perms(?string $permsJson): ?array {
    if ($permsJson === null || trim($permsJson) === '') return null;
    $perms = json_decode($permsJson, true);
    return is_array($perms) ? $perms : null;
}

// A-09：幂等补齐 users.perms 列
function ensure_perms_column(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo = db();
        $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'perms'");
        if ($stmt->fetch() === false) {
            $pdo->exec('ALTER TABLE users ADD COLUMN perms TEXT NULL AFTER role');
        }
    } catch (\Exception $e) {
        // 静默降级
    }
}

// 基础管理员权限（admin 或 super_admin）
function require_admin(): void {
    ensure_perms_column();
    if (!isset($_SESSION['user_id'])) { json_out(['ok'=>false,'msg'=>'请先登录'],401); }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role, perms FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || !in_array($user['role'], ['admin','super_admin'])) {
        json_out(['ok'=>false,'msg'=>'无权限'],403);
    }

    // A-09：模块级写权限门禁（admin 且 perms 非空时校验）
    if ($user['role'] === 'admin') {
        $module = current_admin_module();
        if ($module !== null && !user_can_manage_module($user['perms'], $module)) {
            json_out(['ok'=>false,'msg'=>'无该模块的操作权限'],403);
        }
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

// ===== 观察者只读策略工具（A-09）=====

/** 当前会话是否观察者（仅查看角色） */
function is_observer(): bool {
    return ($_SESSION['role'] ?? '') === 'observer';
}

/**
 * 隐私字段掩码：观察者视角下非空值一律替换为 ****。
 * 用于在读取接口响应层做权威脱敏（手机 / 邮箱 / IP / 联系方式等）。
 */
function mask_privacy($value) {
    if (!is_observer()) return $value;
    return ($value === null || $value === '') ? $value : '****';
}
