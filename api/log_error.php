<?php
/**
 * 前端错误日志接收接口
 * 接收 JS 运行时错误、未处理 Promise 异常、Vue 渲染错误，并落盘到 logs/client_errors/
 */
require_once __DIR__ . '/../config.php';

// 允许跨域上报（测试/生产域名已在 config.php 处理）
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// 频率限制：单 IP 60 秒内最多 20 条
ratelimit('client_error', 20, 60);

$input = get_post();
if (!$input) {
    json_success(['received' => false], '空请求已忽略');
}

$type      = isset($input['type'])      ? substr((string)$input['type'], 0, 32) : 'unknown';
$message   = isset($input['message'])   ? substr((string)$input['message'], 0, 1000) : '';
$source    = isset($input['source'])    ? substr((string)$input['source'], 0, 500) : '';
$lineno    = isset($input['lineno'])    ? intval($input['lineno']) : 0;
$colno     = isset($input['colno'])     ? intval($input['colno']) : 0;
$stack     = isset($input['stack'])     ? substr((string)$input['stack'], 0, 2000) : '';
$url       = isset($input['url'])       ? substr((string)$input['url'], 0, 1000) : '';
$userAgent = isset($input['userAgent']) ? substr((string)$input['userAgent'], 0, 500) : '';
$time      = isset($input['time'])      ? substr((string)$input['time'], 0, 64) : date('c');

$logDir = __DIR__ . '/../logs/client_errors';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}

$logFile = $logDir . '/' . date('Y-m-d') . '.log';
$record = json_encode([
    'time'       => $time,
    'ip'         => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    'type'       => $type,
    'message'    => $message,
    'source'     => $source,
    'lineno'     => $lineno,
    'colno'      => $colno,
    'stack'      => $stack,
    'url'        => $url,
    'user_agent' => $userAgent,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

@file_put_contents($logFile, $record . PHP_EOL, FILE_APPEND | LOCK_EX);

// 同步写入 PHP error_log，便于宝塔/系统日志统一收集
error_log('[CLIENT_ERROR] ' . $type . ': ' . $message . ' @ ' . $url);

json_success(['received' => true], '错误已记录');
