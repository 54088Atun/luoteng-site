<?php
/**
 * Gitee Webhook 自动部署接收器
 *
 * 调用链：本地 git push → Gitee Webhook → 本文件（校验 Token）→ deploy-worker.sh → deploy.sh
 *
 * Gitee 配置：
 *   仓库 → 管理 → WebHooks → 添加 WebHook
 *     URL：  https://<站点域名>/deploy/webhook.php
 *     密码：  与 deploy.config.php 中 secret 一致
 *     勾选：  Push
 *
 * 环境说明（同一份代码，靠 deploy.config.php 区分）：
 *   - 测试环境：safe_pull=false → 强同步（reset --hard + git clean）
 *   - 生产环境：safe_pull=true  → 安全 pull（ff-only 合并，不 reset / 不 clean）
 *     测试与生产各自独立部署本文件，域名不同、secret 不同，天然隔离。
 *
 * 安全说明：
 *   1. 本文件必须配合强 Token 使用（hash_equals 恒定时间比较，防时序攻击）；
 *   2. 只接受 POST，仅处理指定分支；
 *   3. 生产环境务必设置 safe_pull=true，杜绝 reset --hard 覆盖线上文件。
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

// ==== 5. 写入部署队列标记（由计划任务 worker 消费） ====
// 说明：宝塔 php-fpm 默认禁用 proc_open/shell_exec 等，无法在此直接执行 deploy.sh，
//       故改为写标记文件，由 deploy-worker.sh（计划任务，CLI 环境）每 30 秒检查并执行。
$targetDir   = $config['target_dir'] ?? '/www/wwwroot/luoteng.top.test';
$branch      = $config['branch'] ?? 'master';
$logFile     = $config['log_file'] ?? sys_get_temp_dir() . '/webhook.log';
$phpBin      = $config['php_bin'] ?? 'php';
$runComposer = !empty($config['run_composer']);
$runFrontendBuild = !empty($config['run_frontend_build']);
$restartWs   = !empty($config['restart_ws']);
$safePull    = !empty($config['safe_pull']);

$logDir = dirname($logFile);
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}

$markerFile = $logDir . '/pending-deploy.json';
$marker = [
    'target_dir'   => $targetDir,
    'branch'       => $branch,
    'php_bin'      => $phpBin,
    'run_composer' => $runComposer,
    'run_frontend_build' => $runFrontendBuild,
    'restart_ws'   => $restartWs,
    'safe_pull'    => $safePull,
    'repo'         => $repoName,
    'commit'       => mb_substr($commitMsg, 0, 80),
    'pusher'       => $pusher,
    'queued_at'    => date('Y-m-d H:i:s'),
];
if (@file_put_contents($markerFile, json_encode($marker, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    webhook_out(['ok' => false, 'msg' => '无法写入部署标记文件：' . $markerFile], 500);
}

// ==== 6. 记录入队日志（部署结果由 worker 追加） ====
$modeLabel = $safePull ? 'SAFE_PULL(生产)' : 'RESET(测试)';
$logLine = sprintf(
    "[%s] repo=%s branch=%s pusher=%s commit=%s QUEUED (mode=%s，等待计划任务执行)\n",
    date('Y-m-d H:i:s'),
    $repoName,
    $branch,
    $pusher,
    mb_substr($commitMsg, 0, 80),
    $modeLabel
);
@file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);

// 释放入队锁
flock($lockHandle, LOCK_UN);
fclose($lockHandle);

// ==== 7. 返回结果 ====
webhook_out([
    'ok'     => true,
    'msg'    => '已加入部署队列，30 秒内自动部署',
    'repo'   => $repoName,
    'branch' => $branch,
    'commit' => mb_substr($commitMsg, 0, 80),
    'target' => $targetDir,
    'mode'   => $modeLabel,
]);
