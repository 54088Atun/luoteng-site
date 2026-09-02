<?php
/**
 * Gitee Webhook 自动部署脚本
 * 触发条件：Push 事件
 * 执行内容：git pull + 解压 frontend/dist-deploy.zip 覆盖 dist
 *
 * 安全：验证 Gitee Webhook 签名（HMAC-SHA256）
 */
header('Content-Type: application/json');

$configFile = __DIR__ . '/../deploy/deploy.config.php';
if (!file_exists($configFile)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => '配置文件不存在：deploy/deploy.config.php']);
    exit;
}

$config = require $configFile;
$secret   = $config['secret'] ?? '';
$repoDir  = $config['target_dir'] ?? '/www/wwwroot/luoteng.top.test';
$logFile  = $config['log_file'] ?? $repoDir . '/deploy.log';

if ($secret === '') {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => '未配置 webhook secret']);
    exit;
}

$signature = $_SERVER['HTTP_X_GITEE_TOKEN'] ?? '';
$event     = $_SERVER['HTTP_X_GITEE_EVENT'] ?? '';
$payload   = file_get_contents('php://input');

// Gitee 实际发送的事件头可能是 'Push Hook' 或 'push_hooks'，兼容处理
$validEvents = ['push', 'push_hooks', 'Push Hook', 'push_hook'];
if (!in_array($event, $validEvents, true) && !in_array(strtolower($event), array_map('strtolower', $validEvents), true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => '只接受 Push 事件，收到：' . $event]);
    exit;
}

$expected = hash_hmac('sha256', $payload, $secret);
// 兼容两种鉴权方式：
// 1. Gitee 签名密钥模式：X-Gitee-Token = HMAC-SHA256(payload, secret)
// 2. Gitee 密码模式：X-Gitee-Token 直接等于 secret
if (!hash_equals($expected, $signature) && !hash_equals($secret, $signature)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => '签名验证失败']);
    exit;
}

$zipPath = $repoDir . '/frontend/dist-deploy.zip';
$distDir = $repoDir . '/frontend/dist';

$logDir = dirname($logFile);
if (!is_dir($logDir)) {
    mkdir($logDir, 0755, true);
}

function log_msg($msg) {
    global $logFile;
    file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . $msg . "\n", FILE_APPEND);
}

try {
    $branch = $config['branch'] ?? 'master';

    $cmd1 = "cd " . escapeshellarg($repoDir) . " && git pull origin " . escapeshellarg($branch) . " 2>&1";
    $output1 = shell_exec($cmd1);
    log_msg("git pull:\n" . trim($output1 ?? ''));

    if (!file_exists($zipPath)) {
        throw new Exception('frontend/dist-deploy.zip 不存在，请确认已提交构建包');
    }

    if (is_dir($distDir)) {
        shell_exec("rm -rf " . escapeshellarg($distDir) . " 2>&1");
    }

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
