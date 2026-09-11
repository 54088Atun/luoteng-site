<?php
/**
 * M2 接口层自测 · 令牌生命周期
 *
 * 目的：绕开「收邮件 → 点链接」的人工环节，在接口层把令牌的
 *       不存在 / 篡改 / 过期 / 已消费 / 邮箱变更 / 正常闭环 六类分支全部断言一遍。
 *       邮件投递本身不在本脚本范围（已由 scripts/test_mail.php 与真机收信覆盖：
 *       test5 → lt3232762850@163.com 于 2026-09-11 21:05 验证成功）。
 *
 * 为什么需要它：
 *   令牌是双段式设计（selector 明文入库、token 只存 SHA-256，明文仅存在于邮件），
 *   数据库里拿不到可用链接，人工测必须等邮件 + 等 1 小时过期，成本极高。
 *   本脚本直接调用 api/email_token_lib.php 签发已知令牌，再以 HTTP 请求真实接口断言响应。
 *
 * 覆盖用例（9 项）：
 *   A1 not_found       伪造 selector
 *   A2 mismatch        真实 selector + 错误 token
 *   A3 expired         expires_at 回填到过去
 *   A4 expired 优先级  过期行配错误 token，仍应返回 expired（校验顺序：used → expired → hash）
 *   A5 used            used_at 已被置位
 *   B1 email_changed   令牌邮箱与账号当前邮箱不一致
 *   C1 verify 正常闭环  成功置 email_verified=1
 *   C2 verify 重放      成功后原链接再点 → 令牌已被清理 → not_found（真实用户所见）
 *   D1 reset 正常闭环   重置成功且新密码可通过 password_verify
 *   D2 reset 重放       成功后原链接再点 → not_found
 *
 * 安全性：
 *   - 仅 CLI 可执行；默认 dry-run，必须显式 --run 才真正发起请求
 *   - 自动创建独立的临时账号（__m2_selftest_xxx），结束后无论成败一律清理（含其令牌）
 *   - 不读取、不修改任何真实用户数据
 *
 * 用法（⚠️ 必须用与站点同版本、且带 curl 的 PHP，见下方「PHP 版本」）：
 *   php scripts/m2_selftest.php                        # 预览（不发请求、不建账号）
 *   php scripts/m2_selftest.php --run                  # 执行
 *   php scripts/m2_selftest.php --run --url=https://test.luoteng.top
 *   php scripts/m2_selftest.php --run --keep           # 保留临时账号，便于排查
 *
 * ⚠️ PHP 版本（宝塔环境实测，务必注意）
 *   本机默认的 /usr/bin/php 是 8.3 CLI，其 ini 未启用 curl 扩展，
 *   且时区为 UTC —— 与站点运行的 PHP 8.2（php-fpm）不是同一个安装。
 *   若用默认 php 执行，HTTP 请求会全部失败，导致 10 条断言**假红**。
 *
 *   请显式指定站点同版本的 PHP：
 *     /www/server/php/82/bin/php scripts/m2_selftest.php --run
 *
 *   本脚本已内置两层防护：
 *     1. 启动时打印 SAPI / PHP 版本 / php.ini 路径 / HTTP 传输方式，便于当场核对
 *     2. 先做 HTTP 能力自检：curl 缺失时自动回退到 stream（需 allow_url_fopen=On）；
 *        两者都不可用则**直接中止**，不会产生假红结论
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/email_token_lib.php';
require_once __DIR__ . '/../api/mailer.php';   // 复用 mail_site_url()（读取 MAIL_SITE_URL）

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

// ---------- 参数 ----------
$doRun   = false;
$doKeep  = false;
$baseUrl = '';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--run') {
        $doRun = true;
    } elseif ($arg === '--keep') {
        $doKeep = true;
    } elseif (strpos($arg, '--url=') === 0) {
        $baseUrl = rtrim(substr($arg, 6), '/');
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "用法: php scripts/m2_selftest.php [--run] [--url=<站点根地址>] [--keep]\n";
        echo "  （无参数）    = 预览，不发请求、不建账号\n";
        echo "  --run         = 正式执行（会临时建号并在结束时清理）\n";
        echo "  --url=<地址>  = 指定站点根地址，默认取 MAIL_SITE_URL\n";
        echo "  --keep        = 保留临时账号（默认清理）\n";
        echo "\n";
        echo "⚠️ 必须用与站点同版本、且带 curl 的 PHP：\n";
        echo "     /www/server/php/82/bin/php scripts/m2_selftest.php --run\n";
        echo "   （默认的 /usr/bin/php 是 8.3 CLI，无 curl，会导致断言假红）\n";
        exit(0);
    } else {
        echo "未知参数: {$arg}（用 --help 查看用法）\n";
        exit(1);
    }
}

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 72)); }

// ---------- 结果收集 ----------
$results = [];
function record(string $id, string $name, bool $ok, string $detail = ''): void {
    global $results;
    $results[] = ['id' => $id, 'name' => $name, 'ok' => $ok, 'detail' => $detail];
    printf("  %s [%s] %s%s\n", $ok ? '✅' : '❌', $id, $name, $detail !== '' ? ' —— ' . $detail : '');
}

// ---------- HTTP 传输能力 ----------
/**
 * 返回可用的传输方式：'curl' | 'stream' | ''（不可用）
 * 优先级 curl > stream。stream 需要 allow_url_fopen=On。
 */
function http_transport(): string {
    if (function_exists('curl_init')) return 'curl';
    if (ini_get('allow_url_fopen')) return 'stream';
    return '';
}

/**
 * POST JSON。
 * 不强制依赖 curl：缺 curl 时回退到 stream context（allow_url_fopen=On）。
 * 4xx/5xx 也要拿到响应体（接口的失败分支正是断言对象）。
 */
function http_post_json(string $url, array $payload): array {
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
        ]);
        $raw  = curl_exec($ch);
        $err  = (string)curl_error($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'http' => $http,
            'json' => is_string($raw) ? json_decode($raw, true) : null,
            'raw'  => is_string($raw) ? $raw : '',
            'err'  => $err,
        ];
    }

    // 回退：stream context
    if (!ini_get('allow_url_fopen')) {
        return ['http' => 0, 'json' => null, 'raw' => '', 'err' => '无 curl 且 allow_url_fopen=Off'];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => $body,
            'timeout'       => 15,
            'ignore_errors' => true,   // 关键：4xx/5xx 仍需读取响应体
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    $raw  = @file_get_contents($url, false, $ctx);
    $http = 0;
    if (isset($http_response_header[0])
        && preg_match('#\s(\d{3})\s#', (string)$http_response_header[0], $m)) {
        $http = (int)$m[1];
    }

    return [
        'http' => $http,
        'json' => is_string($raw) ? json_decode($raw, true) : null,
        'raw'  => is_string($raw) ? $raw : '',
        'err'  => $raw === false ? 'stream 请求失败（网络或 TLS 错误）' : '',
    ];
}

// ---------- 站点地址 ----------
if ($baseUrl === '') {
    $baseUrl = mail_site_url();
}
$verifyUrl = $baseUrl . '/api/verify_email.php';
$resetUrl  = $baseUrl . '/api/reset_password.php';

$transport = http_transport();

line(str_repeat('=', 72));
line('M2 接口层自测 · 令牌生命周期');
line(str_repeat('=', 72));
line('PHP 版本   : ' . PHP_VERSION . '  (SAPI: ' . PHP_SAPI . ')');
line('php.ini    : ' . (php_ini_loaded_file() ?: '(无)'));
line('时区       : ' . date_default_timezone_get() . '  (' . date('Y-m-d H:i:s') . ')');
line('HTTP 传输  : ' . ($transport !== '' ? $transport : '❌ 不可用'));
line('站点地址   : ' . $baseUrl);
line('验证接口   : ' . $verifyUrl);
line('重置接口   : ' . $resetUrl);
line('执行模式   : ' . ($doRun ? '正式执行' : '预览（不发请求、不建账号）'));
line('清理策略   : ' . ($doKeep ? '保留临时账号' : '结束时清理'));
line();

if ($baseUrl === '' || strpos($baseUrl, 'http') !== 0) {
    line('❌ 站点地址无效。请用 --url=https://your-site 指定。');
    exit(1);
}
if (stripos($baseUrl, 'luoteng.top') !== false && stripos($baseUrl, 'test.') === false) {
    line('⚠️ 站点地址看起来像【生产站】（不含 test.）。本脚本会临时建号并删号。');
    line('   生产环境请勿执行；若确需执行，请自行确认后重跑。');
    exit(1);
}

// HTTP 能力自检（仅正式执行时需要；预览不发请求，任意环境可跑）
if ($doRun && $transport === '') {
    line('❌ 当前 PHP 无法发起 HTTP 请求：既没有 curl 扩展，allow_url_fopen 也是 Off。');
    line('   若强行执行，10 条断言会全部判红 —— 那是环境问题，不是代码问题。');
    line();
    line('   请改用站点同版本的 PHP（宝塔环境实测可用）：');
    line('     /www/server/php/82/bin/php scripts/m2_selftest.php --run');
    line();
    line('   本机差异说明：/usr/bin/php 为 8.3 CLI（无 curl、tz=UTC），');
    line('   站点 php-fpm 为 8.2（含 curl、tz=PRC）—— 两者不是同一个 PHP 安装。');
    exit(1);
}

if (!$doRun) {
    line('将执行以下 10 项断言（预览模式，未发起任何请求）：');
    hr();
    line('  A1 not_found        伪造 selector');
    line('  A2 mismatch         真实 selector + 错误 token');
    line('  A3 expired          expires_at 回填到过去');
    line('  A4 expired 优先级    过期行 + 错误 token，仍应 expired（证明先判过期再比哈希）');
    line('  A5 used             used_at 已置位');
    line('  B1 email_changed    令牌邮箱 ≠ 账号当前邮箱');
    line('  C1 verify 闭环       成功且 email_verified 置 1');
    line('  C2 verify 重放       成功后原链接再点 → not_found');
    line('  D1 reset 闭环        重置成功且新密码可通过 password_verify');
    line('  D2 reset 重放        成功后原链接再点 → not_found');
    line();
    line('确认站点地址无误后执行：');
    line('  php scripts/m2_selftest.php --run');
    line();
    exit(0);
}

// ---------- 连接数据库 ----------
try {
    $pdo = db();
} catch (Throwable $e) {
    line('❌ 数据库连接失败：' . $e->getMessage());
    exit(1);
}

// 前置：确认迁移已执行
$hasCol = (int)$pdo->query(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email_verified'"
)->fetchColumn() > 0;
$hasTokens = (int)$pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_tokens'"
)->fetchColumn() > 0;
if (!$hasCol || !$hasTokens) {
    line('❌ 迁移尚未执行（缺 email_verified 列或 email_tokens 表），无法自测。');
    line('   请先执行：php scripts/m2_migrate.php --yes');
    exit(1);
}

// ---------- 创建临时账号 ----------
$suffix   = bin2hex(random_bytes(4));
$username = '__m2_selftest_' . $suffix;
$nickname = '自测账号' . random_int(1000, 9999);
$emailA   = 'selftest_' . $suffix . '@example.com';   // 主邮箱
$emailB   = 'selftest_' . $suffix . '_b@example.com'; // 变更后的邮箱
$password = 'Selftest#' . random_int(100000, 999999) . 'Aa';
$newPass  = 'ResetNew#' . random_int(100000, 999999) . 'Bb';

$tempUserId = 0;

// 无论成功失败都清理，避免留下测试数据
$cleanup = function () use ($pdo, &$tempUserId, $doKeep): void {
    if ($tempUserId <= 0) return;
    if ($doKeep) {
        line();
        line("ℹ️ 已保留临时账号（--keep）：id={$tempUserId} username=__m2_selftest_*");
        line('   清理命令：');
        line("     DELETE FROM email_tokens WHERE user_id = {$tempUserId};");
        line("     DELETE FROM users WHERE id = {$tempUserId};");
        return;
    }

    // 每步独立 try：任何一步失败都不阻断后续，确保 users 行一定被删掉
    $failures = [];
    $tryDelete = function (string $label, string $sql) use ($pdo, &$tempUserId, &$failures): void {
        try {
            $pdo->prepare($sql)->execute([$tempUserId]);
        } catch (Throwable $e) {
            $failures[] = $label . '：' . $e->getMessage();
        }
    };

    $tryDelete('email_tokens', 'DELETE FROM email_tokens WHERE user_id = ?');
    // notifications 表由 moderation_lib 幂等创建，此处可能尚不存在 —— 失败可忽略
    $tryDelete('notifications', 'DELETE FROM notifications WHERE user_id = ?');
    $tryDelete('users', 'DELETE FROM users WHERE id = ?');

    line();
    // 确认 users 行确实已删除
    $left = 0;
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ?');
        $stmt->execute([$tempUserId]);
        $left = (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        $left = -1;
    }

    if ($left === 0) {
        line("🧹 已清理临时账号 id={$tempUserId} 及其关联数据");
        if ($failures) {
            line('   （其中以下步骤报错但不影响清理，可忽略：' . implode('；', $failures) . '）');
        }
    } else {
        line("⚠️ 临时账号 id={$tempUserId} 可能未被清理，请手动确认：");
        foreach ($failures as $f) {
            line('   ' . $f);
        }
        line("     DELETE FROM email_tokens WHERE user_id = {$tempUserId};");
        line("     DELETE FROM users WHERE id = {$tempUserId};");
    }
};
register_shutdown_function($cleanup);

/** 签发令牌；失败则直接中止（避免后续以 null 取下标） */
function issue_or_die(int $userId, string $email, string $purpose): array {
    $t = email_token_issue($userId, $email, $purpose);
    if (!is_array($t) || empty($t['selector']) || empty($t['token'])) {
        line("❌ 令牌签发失败（purpose={$purpose}）—— 请检查 email_tokens 表结构是否与迁移脚本一致。");
        exit(1);
    }
    return $t;
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (username, nickname, password_hash, phone, email, role)
         VALUES (?, ?, ?, NULL, ?, ?)'
    );
    $stmt->execute([$username, $nickname, password_hash($password, PASSWORD_BCRYPT), $emailA, 'user']);
    $tempUserId = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    line('❌ 创建临时账号失败：' . $e->getMessage());
    $tempUserId = 0;
    exit(1);
}

line("临时账号   : id={$tempUserId} username={$username}");
line("             email={$emailA}");
line();
line('开始执行断言…');
hr();

/** 取该用户当前 email_verified */
$isVerified = function () use ($pdo, &$tempUserId): int {
    $stmt = $pdo->prepare('SELECT email_verified FROM users WHERE id = ?');
    $stmt->execute([$tempUserId]);
    return (int)$stmt->fetchColumn();
};

// ============ A 组：失败分支（均不应消费令牌）============

// A1 伪造 selector
$fake = http_post_json($verifyUrl, [
    'selector' => bin2hex(random_bytes(16)),
    'token'    => bin2hex(random_bytes(32)),
]);
record('A1', 'not_found（伪造 selector）',
    ($fake['json']['code'] ?? '') === 'not_found',
    'HTTP ' . $fake['http'] . ' / code=' . ($fake['json']['code'] ?? '?') . ' / msg=' . ($fake['json']['msg'] ?? '?'));

// A2 真实 selector + 错误 token
$tokA2 = issue_or_die($tempUserId, $emailA, 'verify');
$wrong = http_post_json($verifyUrl, [
    'selector' => $tokA2['selector'],
    'token'    => bin2hex(random_bytes(32)),   // 长度合法但内容错误
]);
record('A2', 'mismatch（真实 selector + 错误 token）',
    ($wrong['json']['code'] ?? '') === 'mismatch',
    'HTTP ' . $wrong['http'] . ' / code=' . ($wrong['json']['code'] ?? '?') . ' / msg=' . ($wrong['json']['msg'] ?? '?'));

// A3 过期（回填 expires_at 到过去）
$tokA3 = issue_or_die($tempUserId, $emailA, 'verify');
$pdo->prepare('UPDATE email_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE selector = ?')
    ->execute([$tokA3['selector']]);
$exp = http_post_json($verifyUrl, [
    'selector' => $tokA3['selector'],
    'token'    => $tokA3['token'],
]);
record('A3', 'expired（expires_at 回填到过去）',
    ($exp['json']['code'] ?? '') === 'expired',
    'HTTP ' . $exp['http'] . ' / code=' . ($exp['json']['code'] ?? '?') . ' / msg=' . ($exp['json']['msg'] ?? '?'));

// A4 过期优先级：过期行 + 错误 token，仍应 expired（证明先判过期，再比哈希）
$expWrong = http_post_json($verifyUrl, [
    'selector' => $tokA3['selector'],
    'token'    => bin2hex(random_bytes(32)),
]);
record('A4', 'expired 优先级（过期行 + 错误 token 仍返回 expired）',
    ($expWrong['json']['code'] ?? '') === 'expired',
    'code=' . ($expWrong['json']['code'] ?? '?') . '（若为 mismatch 则说明判定顺序被改动）');

// A5 已消费
$tokA5 = issue_or_die($tempUserId, $emailA, 'verify');
$pdo->prepare('UPDATE email_tokens SET used_at = NOW() WHERE selector = ?')->execute([$tokA5['selector']]);
$used = http_post_json($verifyUrl, [
    'selector' => $tokA5['selector'],
    'token'    => $tokA5['token'],
]);
record('A5', 'used（used_at 已置位）',
    ($used['json']['code'] ?? '') === 'used',
    'code=' . ($used['json']['code'] ?? '?') . ' / msg=' . ($used['json']['msg'] ?? '?'));

// ============ B 组：邮箱变更 ============

// B1 令牌邮箱 ≠ 账号当前邮箱
$tokB1 = issue_or_die($tempUserId, $emailA, 'verify');
$pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$emailB, $tempUserId]);
$changed = http_post_json($verifyUrl, [
    'selector' => $tokB1['selector'],
    'token'    => $tokB1['token'],
]);
record('B1', 'email_changed（令牌邮箱 ≠ 账号当前邮箱）',
    ($changed['json']['code'] ?? '') === 'email_changed',
    'code=' . ($changed['json']['code'] ?? '?') . ' / msg=' . ($changed['json']['msg'] ?? '?'));
// 还原邮箱，避免影响后续用例
$pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$emailA, $tempUserId]);

// ============ C 组：verify 正常闭环 + 重放 ============

$tokC1 = issue_or_die($tempUserId, $emailA, 'verify');
$ok = http_post_json($verifyUrl, [
    'selector' => $tokC1['selector'],
    'token'    => $tokC1['token'],
]);
$vAfter = $isVerified();
record('C1', 'verify 正常闭环（成功且 email_verified 置 1）',
    ($ok['json']['ok'] ?? false) === true && $vAfter === 1,
    'HTTP ' . $ok['http'] . ' / ok=' . var_export($ok['json']['ok'] ?? null, true)
        . ' / email_verified=' . $vAfter . ' / email=' . ($ok['json']['email'] ?? '?'));

// C2 重放（成功会清空该用户全部 verify 令牌 → 旧链接应为 not_found）
$replay = http_post_json($verifyUrl, [
    'selector' => $tokC1['selector'],
    'token'    => $tokC1['token'],
]);
record('C2', 'verify 重放（成功后原链接再点 → not_found）',
    ($replay['json']['code'] ?? '') === 'not_found',
    'code=' . ($replay['json']['code'] ?? '?') . ' / msg=' . ($replay['json']['msg'] ?? '?'));

// ============ D 组：reset 正常闭环 + 重放 ============

$tokD1 = issue_or_die($tempUserId, $emailA, 'reset');
$rst = http_post_json($resetUrl, [
    'selector'         => $tokD1['selector'],
    'token'            => $tokD1['token'],
    'new_password'     => $newPass,
    'confirm_password' => $newPass,
]);

// 断言：接口返回 ok，且新密码真的能通过 password_verify
$stmt = $pdo->prepare('SELECT password_hash, legacy_6digit FROM users WHERE id = ?');
$stmt->execute([$tempUserId]);
$row = $stmt->fetch();
$newHashOk = $row && password_verify($newPass, (string)$row['password_hash']);
$oldHashFail = $row && !password_verify($password, (string)$row['password_hash']);

record('D1', 'reset 正常闭环（重置成功且新密码生效）',
    ($rst['json']['ok'] ?? false) === true && $newHashOk && $oldHashFail,
    'HTTP ' . $rst['http'] . ' / ok=' . var_export($rst['json']['ok'] ?? null, true)
        . ' / 新密码校验=' . ($newHashOk ? '通过' : '失败')
        . ' / 旧密码已失效=' . ($oldHashFail ? '是' : '否')
        . ' / legacy_6digit=' . (string)($row['legacy_6digit'] ?? '?'));

$rstReplay = http_post_json($resetUrl, [
    'selector'         => $tokD1['selector'],
    'token'            => $tokD1['token'],
    'new_password'     => $newPass . 'x',
    'confirm_password' => $newPass . 'x',
]);
record('D2', 'reset 重放（成功后原链接再点 → not_found）',
    ($rstReplay['json']['code'] ?? '') === 'not_found',
    'code=' . ($rstReplay['json']['code'] ?? '?') . ' / msg=' . ($rstReplay['json']['msg'] ?? '?'));

// ============ 汇总 ============
$pass = 0;
$fail = 0;
foreach ($results as $r) {
    $r['ok'] ? $pass++ : $fail++;
}

line();
line(str_repeat('=', 72));
printf("自测结果：通过 %d / %d，失败 %d\n", $pass, count($results), $fail);
line(str_repeat('=', 72));

if ($fail > 0) {
    line('失败明细：');
    foreach ($results as $r) {
        if (!$r['ok']) {
            line(sprintf('  ❌ [%s] %s —— %s', $r['id'], $r['name'], $r['detail']));
        }
    }
    line();
    line('排查建议：');
    line('  1. 确认站点地址正确（--url），且该站已部署最新代码');
    line('  2. 查看站点 PHP 错误日志中 [EMAIL_VERIFY] / [RESET_PASSWORD] 相关行');
    line('  3. 若 A4 返回 mismatch，说明 email_token_check() 的判定顺序被改动');
    line();
    exit(1);
}

line('全部通过。说明令牌的签发、消费、重放拦截、过期判定、邮箱变更保护均符合预期。');
line();
line('仍需人工在浏览器完成的部分（本脚本无法覆盖）：');
line('  7.12 观察者 test1 登录 → 被引导到 /bind-email → 点邮件链接 → 回跳后台');
line();
exit(0);
