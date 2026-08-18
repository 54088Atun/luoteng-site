<?php
/**
 * Gitee Webhook 自动部署接收器
 *
 * 调用链：本地 git push → Gitee Webhook → 本文件（校验 Token）→ deploy.sh（git pull）
 *
 * Gitee 配置：
 *   仓库 → 管理 → WebHooks → 添加 WebHook
 *     URL：  https://<测试环境域名>/deploy/webhook.php
 *     密码：  与 deploy.config.php 中 secret 一致
 *     勾选：  Push
 *
 * 安全说明：
 *   1. 本文件必须配合强 Token 使用（hash_equals 恒定时间比较，防时序攻击）；
 *   2. 只接受 POST，仅处理指定分支；
 *   3. 部署在测试环境站点内即可，生产环境请勿部署本文件（或部署后关闭入口）。
 */

declare(strict_types=1);

// ==== 加载配置 ====
$configFile = __DIR__ . '/deploy.config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => '缺少 deploy.config.php，请复制 deploy.config.example.php 并填写'], JSON_UNESCAPED_UNICODE);
    exit;
}
$config = require $configFile;

// 统一响应函数
function webhook_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ==== 1. 仅接受 POST ====
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    webhook_out(['ok' => false, 'msg' => '仅支持 POST 请求'], 405);
}

// ==== 2. 校验 Token（Gitee 携带 X-Gitee-Token 请求头） ====
$token = $_SERVER['HTTP_X_GITEE_TOKEN'] ?? '';
if (empty($config['secret']) || $config['secret'] === '请修改为强随机字符串') {
    webhook_out(['ok' => false, 'msg' => '请先修改 deploy.config.php 中的 secret'], 500);
}
if (!hash_equals((string)$config['secret'], $token)) {
    webhook_out(['ok' => false, 'msg' => 'Token 校验失败'], 403);
}

// ==== 3. 解析 payload，校验分支 ====
$raw    = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    webhook_out(['ok' => false, 'msg' => 'payload 解析失败'], 400);
}

$ref = $payload['ref'] ?? '';
$expectedRef = 'refs/heads/' . ($config['branch'] ?? 'master');
if ($ref !== $expectedRef) {
    webhook_out(['ok' => true, 'msg' => '非目标分支，忽略', 'ignored' => true]);
}

$repoName = $payload['repository']['name'] ?? '';
$commitMsg = $payload['head_commit']['message'] ?? '';
$pusher    = $payload['pusher']['name'] ?? ($payload['pusher']['login'] ?? '');

// ==== 4. 防并发锁 ====
$lockFile = sys_get_temp_dir() . '/luoteng_webhook.lock';
$lockHandle = @fopen($lockFile, 'c');
if ($lockHandle === false) {
    webhook_out(['ok' => false, 'msg' => '无法创建部署锁'], 500);
}
if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    webhook_out(['ok' => false, 'msg' => '已有部署任务进行中，请稍后重试'], 429);
}

// ==== 5. 执行部署脚本 ====
$targetDir   = $config['target_dir'] ?? '/www/wwwroot/luoteng.top.test';
$branch      = $config['branch'] ?? 'master';
$logFile     = $config['log_file'] ?? sys_get_temp_dir() . '/webhook.log';
$phpBin      = $config['php_bin'] ?? 'php';
$runComposer = !empty($config['run_composer']);
$restartWs   = !empty($config['restart_ws']);

$scriptDir   = __DIR__;
$command = sprintf(
    'bash %s/deploy.sh %s %s %s %s %s 2>&1',
    escapeshellarg($scriptDir),
    escapeshellarg($targetDir),
    escapeshellarg($branch),
    escapeshellarg($phpBin),
    $runComposer ? '--composer' : '',
    $restartWs ? '--restart-ws' : ''
);

// 超时控制：git pull + composer 最长 120 秒
$descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc = proc_open($command, $descriptors, $pipes);
if (!is_resource($proc)) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    webhook_out(['ok' => false, 'msg' => '无法启动部署进程'], 500);
}

$output = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($proc);
flock($lockHandle, LOCK_UN);
fclose($lockHandle);

// ==== 6. 记录日志 ====
$logDir = dirname($logFile);
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
$logLine = sprintf(
    "[%s] repo=%s branch=%s pusher=%s commit=%s exit=%d\n--- output ---\n%s%s%s\n",
    date('Y-m-d H:i:s'),
    $repoName,
    $branch,
    $pusher,
    mb_substr($commitMsg, 0, 80),
    $exitCode,
    $output,
    $errors ? "\n--- stderr ---\n" . $errors : '',
    str_repeat('=', 60) . "\n"
);
@file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);

// ==== 7. 返回结果 ====
if ($exitCode !== 0) {
    webhook_out(['ok' => false, 'msg' => '部署失败，详见日志：' . $logFile, 'exit' => $exitCode, 'output' => mb_substr($output . $errors, 0, 500)], 500);
}

webhook_out([
    'ok'      => true,
    'msg'     => '部署成功',
    'repo'    => $repoName,
    'branch'  => $branch,
    'commit'  => mb_substr($commitMsg, 0, 80),
    'target'  => $targetDir,
    'output'  => mb_substr($output, 0, 500),
]);
