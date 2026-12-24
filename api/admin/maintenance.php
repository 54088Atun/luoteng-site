<?php
require __DIR__ . '/../config.php';

$maintenanceFile = __DIR__ . '/../../maintenance.json';
$closedFile = __DIR__ . '/../../site_closed.json';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_backend();
    $maintenance = loadMaintenance($maintenanceFile);

    $siteClosed = false;
    $closedAt = null;
    $announcement = '';
    $resumeAt = null;
    if (file_exists($closedFile)) {
        $data = json_decode(file_get_contents($closedFile), true);
        if ($data && !empty($data['closed'])) {
            $siteClosed = true;
            $closedAt = $data['closed_at'] ?? null;
            $announcement = $data['announcement'] ?? '';
            $resumeAt = $data['resume_at'] ?? null;
        }
    }

    json_out([
        'ok' => true,
        'site_closed' => $siteClosed,
        'closed_at' => $closedAt,
        'announcement' => $announcement,
        'resume_at' => $resumeAt,
        'maintenance' => $maintenance
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();
    $body = get_post();
    $action = $body['action'] ?? '';
    $target = $body['target'] ?? '';

    if ($action !== 'toggle' || empty($target)) {
        json_out(['ok' => false, 'msg' => '无效请求'], 400);
    }

    // 全站闭站开关 → 操作 site_closed.json（影响所有用户，仅超级管理员）
    // 开启时可携带 announcement（维护公告）与 resume_at（预计恢复时间）
    if ($target === 'site') {
        require_super_admin();
        $closed = false;
        if (file_exists($closedFile)) {
            $data = json_decode(file_get_contents($closedFile), true);
            $closed = !empty($data['closed']);
        }
        if ($closed) {
            // 当前关闭 → 开放
            if (file_exists($closedFile)) {
                unlink($closedFile);
            }
            admin_log('site_open', '网站重新开放');
            json_out(['ok' => true, 'site_closed' => false, 'msg' => '网站已开放']);
        } else {
            // 当前开放 → 关闭
            $announcement = trim((string)($body['announcement'] ?? ''));
            $resumeAt = trim((string)($body['resume_at'] ?? ''));
            if (mb_strlen($announcement, 'UTF-8') > 200) {
                json_out(['ok' => false, 'msg' => '维护公告不能超过 200 字'], 400);
            }
            if ($resumeAt !== '' && !strtotime($resumeAt)) {
                json_out(['ok' => false, 'msg' => '预计恢复时间格式不正确'], 400);
            }
            $flag = [
                'closed' => true,
                'closed_at' => date('Y-m-d H:i:s'),
            ];
            if ($announcement !== '') $flag['announcement'] = $announcement;
            if ($resumeAt !== '') $flag['resume_at'] = $resumeAt;
            file_put_contents($closedFile, json_encode($flag, JSON_UNESCAPED_UNICODE));
            admin_log('site_close', '全站闭站' . ($resumeAt !== '' ? '，预计 ' . $resumeAt . ' 恢复' : ''));
            json_out(['ok' => true, 'site_closed' => true, 'resume_at' => $resumeAt, 'announcement' => $announcement, 'msg' => '网站已关闭']);
        }
    }

    // 素材库开关 → 操作 maintenance.json gallery（键名保持兼容）
    if ($target === 'gallery') {
        $maintenance = loadMaintenance($maintenanceFile);
        $maintenance['gallery'] = !$maintenance['gallery'];
        saveMaintenance($maintenanceFile, $maintenance);
        admin_log('toggle_gallery', $maintenance['gallery'] ? '开启素材库' : '关闭素材库');
        json_out(['ok' => true, 'gallery' => $maintenance['gallery'], 'msg' => '素材库已' . ($maintenance['gallery'] ? '开启' : '关闭')]);
    }

    // 小页面开关 → target 格式 pages.xxx
    if (preg_match('/^pages\.(.+)$/', $target, $m)) {
        $pageKey = $m[1];
        $maintenance = loadMaintenance($maintenanceFile);
        if (!isset($maintenance['pages'][$pageKey])) {
            json_out(['ok' => false, 'msg' => '未知页面'], 400);
        }
        $maintenance['pages'][$pageKey] = !$maintenance['pages'][$pageKey];
        saveMaintenance($maintenanceFile, $maintenance);
        admin_log('toggle_page', $pageKey . ($maintenance['pages'][$pageKey] ? ' 开启' : ' 关闭'));
        json_out(['ok' => true, 'page' => $pageKey, 'enabled' => $maintenance['pages'][$pageKey], 'msg' => '页面已' . ($maintenance['pages'][$pageKey] ? '开启' : '关闭')]);
    }

    json_out(['ok' => false, 'msg' => '无效目标'], 400);
}

function loadMaintenance(string $path): array {
    $default = [
        'gallery' => true,
        'pages' => [
            // 首页·内容
            'gallery-page' => true,
            'artwork' => true,
            'changelog' => true,
            // 小小众小页面（二级）
            'extras' => true,
            'fortune' => true,
            'clock' => true,
            'moodboard' => true,
            'spicy-meter' => true,
            'confession' => true,
            'rain' => true,
            'wuweiqiyue' => true,
            'secret' => true,
            // 互动·服务
            'games' => true,
            'mahjong' => true,
            'contact' => true,
            'profile' => true,
        ]
    ];
    if (!file_exists($path)) {
        $written = file_put_contents($path, json_encode($default, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        if ($written === false) {
            // 无法创建文件，返回默认值以供内存使用（但 toggle 仍会因写失败报错）
            return $default;
        }
        return $default;
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) {
        return $default;
    }
    // 补齐缺失的 key（兼容旧文件升级）
    foreach ($default['pages'] as $key => $val) {
        if (!isset($data['pages'][$key])) {
            $data['pages'][$key] = $val;
        }
    }
    if (!isset($data['gallery'])) {
        $data['gallery'] = $default['gallery'];
    }
    return $data;
}

function saveMaintenance(string $path, array $data): void {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        json_out(['ok' => false, 'msg' => '数据序列化失败'], 500);
    }
    $written = file_put_contents($path, $json);
    if ($written === false) {
        json_out(['ok' => false, 'msg' => '写入维护配置失败，请检查目录权限'], 500);
    }
}
