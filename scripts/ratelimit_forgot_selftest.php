<?php
/**
 * 忘记密码 · 两级限流验证
 *
 * 目的：锁死「填错验证码不该消耗发信配额」这条语义。
 *
 * 旧实现的缺陷：限流在验证码校验之前计数，于是
 *   连填错 3 次验证码 → 发信配额被吃光 → 被锁 1 小时
 *   而返回的是 429（不带任何语义标记），前端又对所有失败都刷新验证码，
 *   用户看到的现象就是「验证码一直在变、怎么点都没反应」，
 *   从而合理但错误地判断成「验证码坏了」。
 *
 * 用法（需用站点同版本 PHP）：
 *   /www/server/php/82/bin/php scripts/ratelimit_forgot_selftest.php --run
 */

require_once __DIR__ . '/../config.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 68)); }

if (!in_array('--run', array_slice($argv, 1), true)) {
    line('用法: php scripts/ratelimit_forgot_selftest.php --run [--base=https://luoteng.top]');
    line('说明: 仅从本机出站请求，会消耗「本机来源 IP」的限流配额，不影响真实用户。');
    line('      --base 可指向其他环境（默认测试站），用于上线后验证生产站。');
    exit(0);
}

$base = 'https://test.luoteng.top';
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--base=')) $base = rtrim(substr($a, 7), '/');
}
$jar  = '/tmp/_rl_test_cookies.txt';

/**
 * 候选客户端 IP。
 *
 * 为什么需要：限流文件按「动作 + IP」哈希命名，而 CLI 里 $_SERVER['REMOTE_ADDR']
 * 不存在（回落 127.0.0.1），Web 请求里却是真实客户端 IP。若测试按 CLI 的 IP
 * 去清理文件，就会清错对象、读到 0 而误判「配额没被消耗」。
 * （本脚本首版就踩了这个坑，务必保留此逻辑。）
 */
function candidate_ips(): array {
    $ips = ['127.0.0.1'];

    // 本机网卡地址：curl 经环回时 REMOTE_ADDR 常是其中之一
    $out = (string)@shell_exec('hostname -I 2>/dev/null');
    foreach (preg_split('/\s+/', trim($out)) as $x) {
        if ($x !== '') $ips[] = $x;
    }

    // 站点域名解析出的地址：curl 出站再回环时，nginx 看到的来源常为此
    $host = (string)parse_url((string)($GLOBALS['base'] ?? ''), PHP_URL_HOST);
    if ($host !== '') {
        $resolved = gethostbyname($host);
        if (filter_var($resolved, FILTER_VALIDATE_IP)) $ips[] = $resolved;
    }

    // 仅扫「luoteng 相关站点」的访问日志，避免把其他站点/真实用户的配额一并清掉
    foreach (glob('/www/wwwlogs/*luoteng*.log') ?: [] as $lg) {
        $lines = @file($lg);
        if (!$lines) continue;
        foreach (array_slice($lines, -300) as $l) {
            if (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3})/', (string)$l, $m)) $ips[] = $m[1];
        }
    }
    return array_values(array_unique($ips));
}

/** 某 IP + 动作 对应的限流文件路径 */
function rl_path(string $action, string $ip): string {
    $key = 'rl_' . $action . '_' . str_replace([':', '.'], '_', $ip);
    return sys_get_temp_dir() . '/rl_' . md5($key) . '.txt';
}

/** 读取限流计数（跨所有候选 IP，取最大值） */
function rl_count(string $action): int {
    $max = 0;
    foreach (candidate_ips() as $ip) {
        $f = rl_path($action, $ip);
        if (!is_file($f)) continue;
        $d = @json_decode((string)file_get_contents($f), true);
        if (is_array($d) && isset($d['count'])) $max = max($max, (int)$d['count']);
    }
    return $max;
}

/** 清除所有候选 IP 的限流文件 */
function clear_rl(): int {
    $n = 0;
    foreach (candidate_ips() as $ip) {
        foreach (['forgot_password_attempt', 'forgot_password'] as $act) {
            $f = rl_path($act, $ip);
            if (is_file($f)) { @unlink($f); $n++; }
        }
    }
    return $n;
}

clear_rl();
@unlink($jar);

$passed = 0; $failed = 0;
function check(string $label, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) { $passed++; line("  ✅ {$label}" . ($detail !== '' ? "  {$detail}" : '')); }
    else     { $failed++; line("  ❌ {$label}" . ($detail !== '' ? "  {$detail}" : '')); }
}

function req(string $url, array $o = []): array {
    global $jar;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_CUSTOMREQUEST => $o['method'] ?? 'GET',
    ]);
    $headers = [];
    if (!empty($o['json'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($o['json']));
        $headers[] = 'Content-Type: application/json';
    }
    if (!empty($o['csrf'])) $headers[] = 'X-CSRF-Token: ' . $o['csrf'];
    if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hs   = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $head = substr((string)$raw, 0, $hs);
    return ['status' => $code, 'body' => substr((string)$raw, $hs), 'headers' => $head];
}

/** 从 session 文件读出验证码答案（仅服务端可做，用于驱动测试） */
function read_captcha(): string {
    global $jar;
    $sid = '';
    if (is_file($jar)) {
        foreach (file($jar) as $l) {
            if (str_contains($l, 'PHPSESSID')) { $p = preg_split('/\s+/', trim($l)); $sid = end($p); }
        }
    }
    if ($sid === '') return '';
    $sp = ini_get('session.save_path') ?: '/tmp';
    $sp = preg_replace('/^\d+;/', '', $sp);
    $f = rtrim($sp, '/') . '/sess_' . $sid;
    if (!is_file($f)) return '';
    $c = (string)file_get_contents($f);
    return preg_match('/captcha\|s:\d+:"(.*?)";/', $c, $m) ? $m[1] : '';
}

/** 取一次新验证码并返回答案 */
function fresh_captcha(): string {
    global $base;
    req($base . '/api/captcha.php');
    return read_captcha();
}

line(str_repeat('=', 68));
line('忘记密码 · 两级限流验证');
line(str_repeat('=', 68));
line('站点: ' . $base . '   （限流文件按候选来源 IP 集合定位）');
line();

// 取会话
$s = req($base . '/api/check_session.php');
$csrf = (string)(json_decode($s['body'], true)['csrf_token'] ?? '');
if ($csrf === '') { line('❌ 无法取得 CSRF，已中止'); exit(1); }

$EMAIL = 'rl-test-nobody@example.invalid';  // 不存在 → 不会真发信，但配额照常消耗

// ============================================================
line('【1】填错验证码：不应消耗发信配额');
hr();
$wrongCount = 0;
for ($i = 1; $i <= 10; $i++) {
    req($base . '/api/captcha.php');   // 每次都要拿新验证码（旧的一次性销毁）
    $r = req($base . '/api/forgot_password.php', [
        'method' => 'POST', 'csrf' => $csrf,
        'json'   => ['email' => $EMAIL, 'captcha' => 'ZZZZ'],
    ]);
    $j = json_decode($r['body'], true);
    if ($r['status'] === 400 && ($j['code'] ?? '') === 'captcha') $wrongCount++;
}
check('10 次错误验证码均返回 400 + code=captcha', $wrongCount === 10, "命中 {$wrongCount}/10");

// 检查发信配额是否被消耗（跨候选 IP 取最大值，应为 0）
$sendCount = rl_count('forgot_password');
check('发信配额未被消耗', $sendCount === 0, 'count=' . $sendCount);
line();

// ============================================================
line('【2】正确验证码：消耗配额，且前 5 次应成功');
hr();
$okCount = 0;
for ($i = 1; $i <= 5; $i++) {
    $ans = fresh_captcha();
    $r = req($base . '/api/forgot_password.php', [
        'method' => 'POST', 'csrf' => $csrf,
        'json'   => ['email' => $EMAIL, 'captcha' => $ans],
    ]);
    if ($r['status'] === 200) $okCount++;
}
check('前 5 次均成功（上限 5/小时）', $okCount === 5, "成功 {$okCount}/5");

$sendCount = rl_count('forgot_password');
check('发信配额已计数', $sendCount === 5, 'count=' . $sendCount);
line();

// ============================================================
line('【3】超出配额：429 且带 code/retry_after，可指导前端倒计时');
hr();
$ans = fresh_captcha();
$r = req($base . '/api/forgot_password.php', [
    'method' => 'POST', 'csrf' => $csrf,
    'json'   => ['email' => $EMAIL, 'captcha' => $ans],
]);
$j = json_decode($r['body'], true);
check('返回 429', $r['status'] === 429, 'status=' . $r['status']);
check("code = 'rate_limited'", ($j['code'] ?? '') === 'rate_limited', 'code=' . ($j['code'] ?? '?'));
check('retry_after 为正整数', is_int($j['retry_after'] ?? null) && $j['retry_after'] > 0,
    'retry_after=' . ($j['retry_after'] ?? '?'));
check('携带 Retry-After 响应头',
    preg_match('/^Retry-After:\s*\d+/mi', $r['headers']) === 1);
check('提示文案说明可重试时间',
    str_contains((string)($j['msg'] ?? ''), '后可重试'), 'msg=' . ($j['msg'] ?? ''));
line();

// ============================================================
line('【4】尝试次数上限（防验证码爆破）独立生效');
hr();
// 当前 attempt 计数 = 10(错误) + 5(成功) + 1(超限那次已在校验前计数) ≈ 16
// 继续用错误验证码推进到 30 上限
$hitAttemptLimit = false;
for ($i = 0; $i < 20; $i++) {
    req($base . '/api/captcha.php');
    $r = req($base . '/api/forgot_password.php', [
        'method' => 'POST', 'csrf' => $csrf,
        'json'   => ['email' => $EMAIL, 'captcha' => 'ZZZZ'],
    ]);
    $j = json_decode($r['body'], true);
    if ($r['status'] === 429 && ($j['code'] ?? '') === 'rate_limited') { $hitAttemptLimit = true; break; }
}
check('尝试次数达到上限后被拦（429）', $hitAttemptLimit);
$atCount = rl_count('forgot_password_attempt');
check('尝试计数达到上限', $atCount >= 30, 'count=' . $atCount . '（上限 30）');
line();

// ============================================================
// 清理测试产生的限流文件（跨所有候选 IP）
$cleared = clear_rl();
@unlink($jar);

line(str_repeat('=', 68));
line("结果：通过 {$passed} / " . ($passed + $failed) . "，失败 {$failed}");
line("（已清理候选 IP 的限流文件 {$cleared} 个）");
line(str_repeat('=', 68));
exit($failed > 0 ? 1 : 0);
