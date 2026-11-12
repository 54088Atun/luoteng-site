<?php
/**
 * crawler/lib/http.php —— 采集侧 HTTP 客户端（零依赖、无 composer 包）
 *
 * 设计要点：
 *  - curl 优先，缺失时回退 stream（服务器 /usr/bin/php 未启用 curl，站点 8.2 有）
 *  - UA 与速率从 config/crawler_local.php 读；文件缺失用不含邮箱的保守默认值
 *  - 429 / 403 与网络错误按 1→2→4 秒退避重试，其余 4xx 不重试（404 重试无意义）
 *  - 只做 GET + JSON 解码，采集侧不需要 POST
 *
 * 配置示例（config/crawler_local.php，已被 .gitignore 忽略）：
 *   return [
 *       'ua'          => 'LutoShareBot/0.1 (+https://luoteng.top/about; contact: you@example.com)',
 *       'req_per_sec' => 1.0,
 *   ];
 */

/** 采集配置（进程内缓存一次） */
function crawler_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;

    $default = [
        'ua'              => 'LutoShareBot/0.1 (+https://luoteng.top/about)',
        'req_per_sec'     => 1.0,
        'timeout'         => 20,
        'connect_timeout' => 10,
        'retries'         => 3,
    ];

    $file = dirname(__DIR__, 2) . '/config/crawler_local.php';
    if (is_file($file)) {
        $local = require $file;
        $cfg   = is_array($local) ? array_merge($default, $local) : $default;
    } else {
        $cfg = $default;
        // 只提示一次：没有本地配置时 UA 不含联系方式，部分源站会拒绝
        error_log('[crawler] 未找到 config/crawler_local.php，使用不含联系邮箱的默认 UA');
    }
    return $cfg;
}

/**
 * 设置本次运行的限速（以 sources.rate_per_sec 为准）。
 * 传 null 表示回到 config/crawler_local.php 的全局值。
 */
function crawler_set_rate(?float $rps): void {
    if ($rps === null) {
        unset($GLOBALS['__crawler_rate_override']);
    } else {
        $GLOBALS['__crawler_rate_override'] = $rps;
    }
}

function crawler_throttle(?float $rps = null): void {
    static $last = 0.0;
    if ($rps === null && array_key_exists('__crawler_rate_override', $GLOBALS)) {
        $rps = (float)$GLOBALS['__crawler_rate_override'];
    }
    $rps = $rps ?? (float)(crawler_config()['req_per_sec'] ?? 1.0);
    if ($rps <= 0) return;

    $minInterval = 1.0 / $rps;
    $now         = microtime(true);
    $wait        = $last + $minInterval - $now;
    if ($wait > 0) {
        usleep((int)round($wait * 1000000));
    }
    $last = microtime(true);
}

/**
 * GET 一个 URL 并解码 JSON（可选）。
 *
 * @param array $opt timeout / connect_timeout / retries / raw(不解析 JSON)
 * @return array{ok:bool,status:int,body:string,json:?array,error:?string,attempts:int}
 */
function http_get(string $url, array $opt = []): array {
    $cfg      = crawler_config();
    $timeout  = (int)($opt['timeout'] ?? $cfg['timeout']);
    $connect  = (int)($opt['connect_timeout'] ?? $cfg['connect_timeout']);
    $retries  = max(0, (int)($opt['retries'] ?? $cfg['retries']));
    $wantJson = empty($opt['raw']);
    $ua       = (string)$cfg['ua'];

    $attempts = 0;
    $status   = 0;
    $body     = '';
    $error    = null;

    for ($i = 0; $i <= $retries; $i++) {
        $attempts++;
        crawler_throttle();

        [$status, $body, $error] = http_request_once($url, $ua, $timeout, $connect);

        $retryable = ($error !== null) || $status === 429 || $status === 403 || $status >= 500;
        if (!$retryable || $i === $retries) break;

        // 429/403/5xx/网络错误：1 → 2 → 4 秒退避
        sleep(1 << $i);
    }

    $ok   = ($error === null && $status >= 200 && $status < 300);
    $json = null;

    if ($ok && $wantJson) {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'status' => $status, 'body' => $body, 'json' => null,
                    'error' => 'json_decode_failed', 'attempts' => $attempts];
        }
        $json = $decoded;
    }

    return [
        'ok'       => $ok,
        'status'   => $status,
        'body'     => $body,
        'json'     => $json,
        'error'    => $ok ? null : ($error ?? ('http_' . $status)),
        'attempts' => $attempts,
    ];
}

/**
 * 单次请求（不重试）。curl 优先，缺失时走 stream。
 *
 * @return array{0:int,1:string,2:?string} [status, body, error]
 */
function http_request_once(string $url, string $ua, int $timeout, int $connectTimeout): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Accept-Encoding: identity'],
        ]);
        $body   = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error  = curl_error($ch);
        // PHP 8.0+ 句柄随作用域自动释放；curl_close() 在 8.5 已废弃，不调用（8.2 亦无行为差异）

        if ($body === false) {
            return [0, '', $error !== '' ? $error : 'curl_failed'];
        }
        return [$status, (string)$body, null];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'header'        => "User-Agent: {$ua}\r\nAccept: application/json\r\nAccept-Encoding: identity\r\n",
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    $body   = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int)$m[1];
        }
    }

    if ($body === false) {
        return [0, '', 'stream_failed'];
    }
    return [$status, (string)$body, null];
}
