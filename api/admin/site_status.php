<?php
require __DIR__ . '/../config.php';

$flagFile = __DIR__ . '/../../site_closed.json';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $closed = false;
    $closed_at = null;
    if (file_exists($flagFile)) {
        $data = json_decode(file_get_contents($flagFile), true);
        if ($data && !empty($data['closed'])) {
            $closed = true;
            $closed_at = $data['closed_at'] ?? null;
        }
    }
    json_out(['ok' => true, 'closed' => $closed, 'closed_at' => $closed_at]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();
    $body = get_post();
    $action = $body['action'] ?? '';

    if ($action === 'close') {
        file_put_contents($flagFile, json_encode([
            'closed' => true,
            'closed_at' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE));
        json_out(['ok' => true, 'closed' => true, 'msg' => '网站已关闭']);
    }

    if ($action === 'open') {
        if (file_exists($flagFile)) {
            unlink($flagFile);
        }
        json_out(['ok' => true, 'closed' => false, 'msg' => '网站已开放']);
    }

    json_out(['ok' => false, 'msg' => '无效操作'], 400);
}
