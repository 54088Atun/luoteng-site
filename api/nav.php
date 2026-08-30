<?php
/**
 * 导航菜单接口（阶段 B）
 * GET /api/nav
 */
require_once __DIR__ . '/../config.php';

$frontend = [
    ['label' => '首页',       'path' => '/',        'match' => 'exact'],
    ['label' => '作品集',     'path' => '/gallery', 'match' => 'prefix'],
    ['label' => '小小众页面', 'path' => '/extras',  'match' => 'prefix'],
    ['label' => '联系我们',   'path' => '/contact', 'match' => 'prefix'],
];

$admin = [
    ['label' => 'Dashboard',  'path' => '/admin',             'icon' => 'LayoutDashboard'],
    ['label' => '公告管理',   'path' => '/admin/announcement', 'icon' => 'Megaphone'],
    ['label' => '反馈管理',   'path' => '/admin/feedback',    'icon' => 'MessageSquare'],
    ['label' => '作品管理',   'path' => '/admin/artworks',    'icon' => 'Image'],
    ['label' => '麻将管理',   'path' => '/admin/mahjong',     'icon' => 'Gamepad2'],
    ['label' => '维护闭站',   'path' => '/admin/maintenance', 'icon' => 'Settings'],
];

json_success([
    'frontend' => $frontend,
    'admin'    => $admin,
]);