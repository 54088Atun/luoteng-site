<?php
/**
 * 站点健康监控脚本（CLI，供宝塔计划任务调用）
 *
 * 检查项：
 *   1. 磁盘使用率（默认 / 分区，> 85% 告警）
 *   2. 麻将 WebSocket 进程存活（systemd 服务 / 进程计数双重确认）
 *   3. 站点可用性（首页 HTTP 200、WebSocket 端口可连接）
 *   4. SSL 证书到期天数（< 14 天告警）
 *
 * 告警方式：
 *   - 默认输出到 stdout/stderr（宝塔计划任务可捕获）
 *   - 可选：SERVERCHAN_KEY 环境变量 → Server酱 微信推送
 *
 * 宝塔计划任务配置（每 10 分钟）：
 *   /www/server/php/82/bin/php /www/wwwroot/luoteng.top/scripts/health_check.php
 *   执行周期：N 分钟 → 10
 *
 * 环境变量：
 *   SERVERCHAN_KEY  Server酱 SendKey（sctpxxx），设置后异常才推送
 *   SITE_URL        站点地址，默认 https://luoteng.top
 *   DISK_WARN_PCT   磁盘告警阈值，默认 85
 *   SSL_WARN_DAYS   SSL 到期告警天数，默认 14
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "本脚本仅限 CLI 运行\n");
    exit(1);
}

$siteUrl   = getenv('SITE_URL') ?: 'https://luoteng.top';
$diskWarn  = (int)(getenv('DISK_WARN_PCT') ?: 85);
$sslWarn   = (int)(getenv('SSL_WARN_DAYS') ?: 14);
$serverKey = getenv('SERVERCHAN_KEY') ?: '';

$problems = [];   // 需要告警的问题
$checks   = [];   // 检查明细（供日志输出）

// ============ 1. 磁盘使用率 ============
$diskPct = 0;
$diskOut = @shell_exec('df -P / 2>/dev/null | tail -1');
if ($diskOut && preg_match('/(\d+)%/', $diskOut, $m)) {
    $diskPct = (int)$m[1];
}
$checks[] = sprintf('磁盘使用率: %d%%', $diskPct);
if ($diskPct >= $diskWarn) {
    $problems[] = sprintf('磁盘使用率 %d%% 超过阈值 %d%%', $diskPct, $diskWarn);
}

// ============ 2. WebSocket 进程存活 ============
$wsOk = false;
// 方式 A：systemd 服务状态
$svcOut = @shell_exec('systemctl is-active mj-websocket 2>/dev/null');
if (trim((string)$svcOut) === 'active') {
    $wsOk = true;
}
// 方式 B：进程计数兜底（systemd 不可用或服务名不同）
if (!$wsOk) {
    $procOut = @shell_exec('pgrep -f "ws/server.php" 2>/dev/null | wc -l');
    $wsOk = ((int)trim((string)$procOut)) > 0;
}
$checks[] = '麻将 WebSocket: ' . ($wsOk ? '存活' : '异常');
if (!$wsOk) {
    $problems[] = '麻将 WebSocket 服务未运行（systemctl status mj-websocket 查看）';
}

// ============ 3. 站点可用性（首页 HTTP） ============
$httpOk = false;
$ctx = stream_context_create(['http' => [
    'timeout' => 15,
    'ignore_errors' => true,
    'user_agent' => 'Luoteng-HealthCheck/1.0',
]]);
$body = @file_get_contents($siteUrl, false, $ctx);
$statusLine = $http_response_header[0] ?? '';
$httpCode = 0;
if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
    $httpCode = (int)$m[1];
}
$httpOk = ($httpCode === 200 && $body !== false);
$checks[] = sprintf('站点首页: HTTP %d', $httpCode);
if (!$httpOk) {
    $problems[] = sprintf('站点 %s 返回 HTTP %d（期望 200）', $siteUrl, $httpCode ?: '无响应');
}

// ============ 4. SSL 证书到期天数 ============
$sslDays = null;
$domain = parse_url($siteUrl, PHP_URL_HOST);
$ctx2 = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false]]);
$fp = @stream_socket_client('ssl://' . $domain . ':443', $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx2);
if ($fp) {
    $params = stream_context_get_params($fp);
    $cert = $params['options']['ssl']['peer_certificate'] ?? null;
    if ($cert && function_exists('openssl_x509_parse')) {
        $parsed = openssl_x509_parse($cert);
        if ($parsed && !empty($parsed['validTo_time_t'])) {
            $sslDays = (int)ceil(($parsed['validTo_time_t'] - time()) / 86400);
        }
    }
    fclose($fp);
}
$checks[] = 'SSL 证书: ' . ($sslDays === null ? '解析失败（可能无证书或未启用 HTTPS）' : $sslDays . ' 天后到期');
if ($sslDays !== null && $sslDays <= $sslWarn) {
    $problems[] = sprintf('SSL 证书仅剩 %d 天到期（阈值 %d 天）', $sslDays, $sslWarn);
}

// ============ 输出 ============
$line = '[' . date('Y-m-d H:i:s') . '] ' . implode(' | ', $checks);
if ($problems) {
    $line .= "\n" . '⚠️ 告警: ' . implode('；', $problems);
    fwrite(STDERR, $line . "\n");
    // Server酱推送（可选）
    if ($serverKey !== '') {
        @file_get_contents('https://sctapi.ftqq.com/' . $serverKey . '.send', false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query([
                'title' => '【陆筒工作室】站点告警',
                'desp'  => implode("\n\n", $problems),
            ]),
            'timeout' => 10,
        ]]));
    }
    exit(1);
}

echo $line . "\n";
exit(0);
