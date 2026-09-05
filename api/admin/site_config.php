<?php
/**
 * 站点全局配置管理（A-01）
 * GET  /api/admin/site_config.php  读取当前配置（含默认值 + 自定义覆盖）
 * POST /api/admin/site_config.php  保存自定义配置
 */
require __DIR__ . '/../config.php';

$defaultsFile = __DIR__ . '/../../config/site_config.php';
$settingsFile = __DIR__ . '/../../site_settings.json';

$defaults = is_file($defaultsFile) ? require $defaultsFile : [];
if (!is_array($defaults)) {
    $defaults = [];
}

function loadSettings(string $path, array $defaults): array {
    $settings = [];
    if (file_exists($path)) {
        $raw = file_get_contents($path);
        if ($raw !== false) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $settings = $decoded;
            }
        }
    }
    // 补默认值：默认非空而存储为空字符串时视为「未设置」，让默认值生效
    foreach ($defaults as $key => $val) {
        if (!array_key_exists($key, $settings)) {
            $settings[$key] = $val;
            continue;
        }
        if (is_string($val) && $val !== '' && (!is_string($settings[$key]) || $settings[$key] === '')) {
            $settings[$key] = $val;
        }
    }
    return $settings;
}

function saveSettings(string $path, array $data): void {
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        json_error('无法创建配置目录，请检查权限');
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        json_error('配置序列化失败');
    }
    $written = file_put_contents($path, $json, LOCK_EX);
    if ($written === false) {
        json_error('写入配置文件失败，请检查文件权限');
    }
}

function validateConfig(array $input, array &$errors): array {
    $allowed = [
        'site_name', 'sub_title', 'domain', 'test_domain',
        'icp', 'beian_text', 'beian_icon', 'owner', 'favicon', 'logo_2d', 'logo_3d',
        'contact_qq_group', 'contact_email',
        'seo_keywords', 'seo_description', 'footer_tagline',
    'banners_enabled'
    ];

    $out = [];
    foreach ($allowed as $key) {
        if (array_key_exists($key, $input)) {
            $out[$key] = is_string($input[$key]) ? trim($input[$key]) : (string)$input[$key];
        }
    }

    if (empty($out['sub_title'])) {
        $errors['sub_title'] = '工作室名称不能为空';
    } elseif (mb_strlen($out['sub_title'], 'UTF-8') > 30) {
        $errors['sub_title'] = '工作室名称不能超过 30 个字符';
    }

    if (!empty($out['site_name']) && mb_strlen($out['site_name'], 'UTF-8') > 30) {
        $errors['site_name'] = '站点署名不能超过 30 个字符';
    }

    if (!empty($out['contact_email']) && !filter_var($out['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['contact_email'] = '邮箱格式不正确';
    }

    foreach (['favicon', 'logo_2d', 'logo_3d', 'beian_icon'] as $imgKey) {
        if (!empty($out[$imgKey]) && !preg_match('#^(/|https?://)#', $out[$imgKey])) {
            $errors[$imgKey] = '图片路径须以 / 或 http(s):// 开头';
        }
    }

    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_backend();
    $settings = loadSettings($settingsFile, $defaults);
    json_success([
        'config' => $settings,
        'defaults' => $defaults,
        'writable' => is_writable(dirname($settingsFile)) || (file_exists($settingsFile) && is_writable($settingsFile))
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();

    $body = get_post();
    $errors = [];
    $updates = validateConfig($body, $errors);

    if (!empty($errors)) {
        json_error('参数校验失败', ['errors' => $errors]);
    }

    $settings = loadSettings($settingsFile, $defaults);
    foreach ($updates as $key => $val) {
        $settings[$key] = $val;
    }

    // 清理已无意义的空字符串，保持 JSON 整洁
    foreach ($settings as $key => $val) {
        if ($val === '') {
            // 保留显式置空的字段，但移除与默认值完全一致且无意义的覆盖
            if (isset($defaults[$key]) && $defaults[$key] === '') {
                unset($settings[$key]);
            }
        }
    }

    saveSettings($settingsFile, $settings);
    admin_log('site_config_update', '更新站点全局配置');

    $merged = array_merge($defaults, $settings);
    json_success(['config' => $merged], '配置已保存');
}

json_error('请求方式不支持', null, 405);
