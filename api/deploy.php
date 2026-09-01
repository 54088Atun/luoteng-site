<?php
/**
 * Gitee Webhook 自动部署脚本
 * 触发条件：Push 事件
 * 执行内容：git pull + 解压 frontend/dist-deploy.zip 覆盖 dist
 *
 * 安全：验证 Gitee Webhook 签名（HMAC-SHA256）
 */
header('Content-Type: application/json');

// 从环境变量读取密钥，未设置则禁止执行
$secret = getenv('GITEE_WEBHOOK_SECRET') ?: '';
if ($secret === '') {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => '未配置 GITEE_WEBHOOK_SECRET']);
    exit;
}

$signature = $_SERVER['HTTP_X_GITEE_TOKEN'] ?? '';
$event     = $_SERVER['HTTP_X_GITEE_EVENT'] ?? '';
$payload   = file_get_contents('php://input');

// 仅允许 Push 事件
if (strtolower($event) !== 'push') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => '只接受 Push 事件']);
    exit;
}

// 验证签名
$expected = hash_hmac('sha256', $payload, $secret);
if (!hash_equals($expected, $signature)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => '签名验证失败']);
    exit;
}

$repoDir = '/www/wwwroot/luoteng.top.test';
$zipPath = $repoDir . '/frontend/dist-deploy.zip';
$distDir = $repoDir . '/frontend/dist';
$logFile = $repoDir . '/deploy.log';

function log_msg($msg) {
    global $logFile;
    file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . $msg . "\n", FILE_APPEND);
}

try {
    // 1. git pull
    $cmd1 = "cd " . escapeshellarg($repoDir) . " && git pull origin master 2>&1";
    $output1 = shell_exec($cmd1);
    log_msg("git pull:\n" . trim($output1 ?? ''));

    if (!file_exists($zipPath)) {
        throw new Exception('frontend/dist-deploy.zip 不存在，请确认已提交构建包');
    }

    // 2. 删除旧 dist
    if (is_dir($distDir)) {
        $cmdRm = "rm -rf " . escapeshellarg($distDir) . " 2>&1";
        shell_exec($cmdRm);
    }

    // 3. 解压新 dist
    $cmd2 = "unzip -o " . escapeshellarg($zipPath) . " -d " . escapeshellarg($distDir) . " 2>&1";
    $output2 = shell_exec($cmd2);
    log_msg("unzip:\n" . trim($output2 ?? ''));

    if (!is_dir($distDir) || count(glob($distDir . '/*')) === 0) {
        throw new Exception('解压后 dist 目录为空');
    }

    echo json_encode(['ok' => true, 'msg' => '部署成功']);
} catch (Exception $e) {
    log_msg('error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
}
