<?php
/**
 * 站点全局配置接口（阶段 B + A-01）
 * GET /api/config/site
 */
require_once __DIR__ . '/../../config.php';

$cfg = require __DIR__ . '/../../config/site_config.php';
$settingsFile = __DIR__ . '/../../site_settings.json';

// 加载运行时可覆盖的自定义配置
if (file_exists($settingsFile)) {
    $raw = file_get_contents($settingsFile);
    if ($raw !== false) {
        $settings = json_decode($raw, true);
        if (is_array($settings)) {
            $cfg = array_merge($cfg, $settings);
        }
    }
}

// 追加运行时可变状态
$flagFile = __DIR__ . '/../../site_closed.json';
$siteStatus = ['closed' => false, 'announcement' => ''];
if (file_exists($flagFile)) {
    $flag = json_decode(file_get_contents($flagFile), true);
    $siteStatus['closed'] = !empty($flag['closed']);
    $siteStatus['announcement'] = $flag['announcement'] ?? '';
}

json_success([
    'config' => $cfg,
    'status' => $siteStatus,
]);
