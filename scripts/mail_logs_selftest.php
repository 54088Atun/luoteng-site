<?php
/**
 * 邮件去向追踪 · 自测脚本
 *
 * 目标：绕开「等真实邮件 → 人工点击」的慢回路，把埋点链路的每个环节断言一遍：
 *   A 表结构就绪（列 / 索引）
 *   B 发送埋点：record(pending) → mark_sent → 字段正确
 *   C 发送失败埋点：mark_failed → status/error 正确
 *   D 点击埋点：click_count 累加、clicked_at 仅记首次、last_click_result 更新
 *   E 点击结果白名单兜底（非法值落 not_found）
 *   F 公开探针接口 email_token_peek.php（真实令牌 + HTTP）
 *   G 后台接口鉴权：未登录 401；临时管理员可读列表与统计
 *   H 用户管理接口返回 email_verified / email_verified_at 与 email_status 筛选
 *
 * 安全性：
 *   - 仅 CLI 可执行；默认 dry-run，必须显式 --run
 *   - 临时管理员（__mail_selftest_admin）与合成记录在结束时无论成败一律清理
 *   - 不读取、不修改任何真实用户数据
 *   - 默认不发真实邮件；需要时显式加 --send
 *   - 命中生产域名直接拒绝执行
 *
 * 用法（务必用站点同版本、且带 curl 的 PHP）：
 *   /www/server/php/82/bin/php scripts/mail_logs_selftest.php
 *   /www/server/php/82/bin/php scripts/mail_logs_selftest.php --run
 *   /www/server/php/82/bin/php scripts/mail_logs_selftest.php --run --send
 *   /www/server/php/82/bin/php scripts/mail_logs_selftest.php --run --keep
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/mail_log_lib.php';
require_once __DIR__ . '/../api/email_token_lib.php';
require_once __DIR__ . '/../api/mailer.php';
require_once __DIR__ . '/../api/email_flow_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 68)); }

$doRun  = false;
$doKeep = false;
$doSend = false;
$baseUrl = '';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--run')       $doRun = true;
    elseif ($arg === '--keep')  $doKeep = true;
    elseif ($arg === '--send')  $doSend = true;
    elseif (str_starts_with($arg, '--url=')) $baseUrl = rtrim(substr($arg, 6), '/');
}

$passed = 0;
$failed = 0;
$notes  = [];

/** 断言 */
function check(string $label, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) {
        $passed++;
        line("  ✅ {$label}" . ($detail !== '' ? "  {$detail}" : ''));
    } else {
        $failed++;
        line("  ❌ {$label}" . ($detail !== '' ? "  {$detail}" : ''));
    }
}

$tempUserId      = 0;
$tempUsername    = '__mail_selftest_admin';
$syntheticIds    = [];
$issuedSelector  = null;
$cookieJar       = sys_get_temp_dir() . '/mail_selftest_cookies.txt';

/** 清理：无论成败都执行，且每步独立 try，避免一处失败中断其余清理 */
function cleanup(): void {
    global $tempUserId, $tempUsername, $syntheticIds, $cookieJar;
    if (!$GLOBALS['doKeep']) {
        try {
            if ($tempUserId > 0) {
                db()->prepare('DELETE FROM email_tokens WHERE user_id = ?')->execute([$tempUserId]);
                db()->prepare('DELETE FROM users WHERE id = ?')->execute([$tempUserId]);
            }
            db()->prepare('DELETE FROM users WHERE username = ?')->execute([$tempUsername]);
        } catch (Throwable $e) {
            line('  ⚠️ 清理临时用户失败：' . $e->getMessage());
        }
        try {
            if ($syntheticIds) {
                $in = implode(',', array_fill(0, count($syntheticIds), '?'));
                db()->prepare("DELETE FROM mail_logs WHERE id IN ({$in})")->execute($syntheticIds);
            }
            // 兜底：按合成邮箱前缀清掉本轮可能残留的记录
            db()->prepare("DELETE FROM mail_logs WHERE email LIKE 'selftest+%@example.invalid'")->execute();
        } catch (Throwable $e) {
            line('  ⚠️ 清理合成记录失败：' . $e->getMessage());
        }
    }
    try { if (is_file($cookieJar)) @unlink($cookieJar); } catch (Throwable $e) {}
}
register_shutdown_function('cleanup');

/** HTTP 请求（返回 [status, body, error]） */
function http(string $method, string $url, array $opt = []): array {
    global $cookieJar;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if (!empty($opt['json'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opt['json'], JSON_UNESCAPED_UNICODE));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }
    if (!empty($opt['cookie'])) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    if (!empty($opt['csrf'])) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge(
            $opt['json'] ? ['Content-Type: application/json'] : [],
            ['X-CSRF-Token: ' . $opt['csrf']]
        ));
    }
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['status' => 0, 'body' => '', 'error' => $err];
    }
    return ['status' => $code, 'body' => substr((string)$raw, $hsize), 'error' => ''];
}

function jbody(array $r): array {
    $d = json_decode($r['body'], true);
    return is_array($d) ? $d : [];
}

// ============================================================
line(str_repeat('=', 68));
line('邮件去向追踪 · 自测');
line(str_repeat('=', 68));
line('PHP 版本   : ' . PHP_VERSION . '  (SAPI: ' . PHP_SAPI . ')');
line('php.ini    : ' . (php_ini_loaded_file() ?: '(无)'));
line('时区       : ' . date_default_timezone_get() . '  (' . date('Y-m-d H:i:s') . ')');
line('HTTP 传输  : ' . (function_exists('curl_init') ? 'curl' : '不可用'));
line('执行模式   : ' . ($doRun ? '正式执行' : '预览（不写库、不发请求）'));
if ($baseUrl === '') {
    $baseUrl = mail_site_url();
}
line('站点地址   : ' . $baseUrl);
line('真实发信   : ' . ($doSend ? '开（会真实发出邮件）' : '关（默认不发信）'));
line('清理策略   : ' . ($doKeep ? '保留临时数据' : '结束时清理'));
line();

if (!$doRun) {
    line('将执行以下断言（预览模式，未做任何事）：');
    hr();
    line('  A 表结构就绪（列 / 索引）');
    line('  B 发送埋点 record → mark_sent');
    line('  C 失败埋点 mark_failed');
    line('  D 点击埋点 click_count / clicked_at / last_click_result');
    line('  E 点击结果白名单兜底');
    line('  F 公开探针 email_token_peek.php（真实令牌 + HTTP）');
    line('  G 后台接口鉴权 + 列表/统计（临时管理员）');
    line('  H 用户管理接口 email_verified 字段与筛选');
    line();
    line('确认无误后执行：');
    line('  ' . PHP_BINARY . ' scripts/mail_logs_selftest.php --run');
    exit(0);
}

if (str_contains($baseUrl, 'luoteng.top') && !str_contains($baseUrl, 'test.')) {
    line('❌ 站点地址看起来像【生产站】（不含 test.）。本脚本会临时建号。');
    line('   生产环境请勿执行。');
    exit(1);
}
if ($baseUrl === '' || !str_starts_with($baseUrl, 'http')) {
    line('❌ 站点地址无效，请用 --url=https://your-site 指定。');
    exit(1);
}
if (!function_exists('curl_init')) {
    line('❌ 当前 PHP 无 curl 扩展，无法发起 HTTP 请求。');
    line('   请改用站点同版本 PHP：/www/server/php/82/bin/php scripts/mail_logs_selftest.php --run');
    exit(1);
}

$pdo = db();
$uid = (int)($_SESSION['user_id'] ?? 0); // CLI 下无会话，仅避免未定义告警

// ============================================================
// A 表结构
// ============================================================
line('【A】表结构就绪');
hr();
check('mail_logs 表存在', mail_logs_ready());
if (!mail_logs_ready()) {
    line('  表未迁移，后续断言无法进行。已中止。');
    exit(1);
}
$cols = $pdo->query('SHOW COLUMNS FROM mail_logs')->fetchAll(PDO::FETCH_COLUMN);
$expectCols = ['id','user_id','email','purpose','subject','status','error','smtp_response',
               'selector','sent_at','clicked_at','click_count','last_click_result','ip','created_at'];
$missingCols = array_diff($expectCols, $cols);
check('列清单完整（15 列）', $missingCols === [], $missingCols ? '缺少: ' . implode(',', $missingCols) : '');

$idx = $pdo->query('SHOW INDEX FROM mail_logs')->fetchAll(PDO::FETCH_ASSOC);
$idxNames = array_unique(array_column($idx, 'Key_name'));
$expectIdx = ['PRIMARY','idx_email','idx_user','idx_purpose','idx_status','idx_selector','idx_created'];
$missingIdx = array_diff($expectIdx, $idxNames);
check('索引清单完整（7 个）', $missingIdx === [], $missingIdx ? '缺少: ' . implode(',', $missingIdx) : '');
line();

// ============================================================
// B/C/D/E 埋点（纯 DB，不发信）
// ============================================================
line('【B】发送埋点：record → mark_sent');
hr();
$selector = bin2hex(random_bytes(16));
$logId = mail_log_record([
    'user_id'  => 0,
    'email'    => 'selftest+b@example.invalid',
    'purpose'  => 'test',
    'subject'  => '自测-发送成功',
    'selector' => $selector,
    'ip'       => '127.0.0.1',
]);
check('mail_log_record 返回自增 ID', is_int($logId) && $logId > 0, 'id=' . var_export($logId, true));
if ($logId) $syntheticIds[] = $logId;

$row = $pdo->prepare('SELECT * FROM mail_logs WHERE id = ?');
$row->execute([$logId]);
$r = $row->fetch();
check('初始 status = pending', ($r['status'] ?? '') === 'pending', 'status=' . ($r['status'] ?? '?'));
check('selector 正确落库', ($r['selector'] ?? '') === $selector);

mail_log_mark_sent((int)$logId, '250 Data Ok: queued as selftest ###envid=1');
$row->execute([$logId]);
$r = $row->fetch();
check('mark_sent 后 status = sent', ($r['status'] ?? '') === 'sent', 'status=' . ($r['status'] ?? '?'));
check('sent_at 已写入', !empty($r['sent_at']), (string)($r['sent_at'] ?? ''));
check('smtp_response 已写入', str_contains((string)$r['smtp_response'], '250 Data Ok'));
line();

line('【C】失败埋点：mark_failed');
hr();
$failId = mail_log_record([
    'user_id' => 0,
    'email'   => 'selftest+c@example.invalid',
    'purpose' => 'test',
    'subject' => '自测-发送失败',
]);
if ($failId) $syntheticIds[] = $failId;
mail_log_mark_failed((int)$failId, 'SMTP connect() failed: Connection refused');
$row->execute([$failId]);
$r = $row->fetch();
check('mark_failed 后 status = failed', ($r['status'] ?? '') === 'failed', 'status=' . ($r['status'] ?? '?'));
check('error 已写入', str_contains((string)$r['error'], 'Connection refused'));
line();

line('【D】点击埋点');
hr();
// 用 B 步那条记录（selector 相同）验证累加
mail_log_track_click($selector, 'ok');
$row->execute([$logId]);
$r = $row->fetch();
$firstClickAt = (string)$r['clicked_at'];
check('click_count = 1', (int)$r['click_count'] === 1, 'count=' . $r['click_count']);
check('clicked_at 已写入', $firstClickAt !== '');
check("last_click_result = 'ok'", ($r['last_click_result'] ?? '') === 'ok', 'got=' . ($r['last_click_result'] ?? '?'));

sleep(1);
mail_log_track_click($selector, 'expired');
$row->execute([$logId]);
$r = $row->fetch();
check('再次点击后 click_count = 2（累加）', (int)$r['click_count'] === 2, 'count=' . $r['click_count']);
check('clicked_at 保持首次时间（不覆盖）', (string)$r['clicked_at'] === $firstClickAt,
    'first=' . $firstClickAt . ' now=' . $r['clicked_at']);
check("last_click_result 更新为 'expired'", ($r['last_click_result'] ?? '') === 'expired');
line();

line('【E】点击结果白名单兜底');
hr();
mail_log_track_click($selector, 'not-a-valid-result');
$row->execute([$logId]);
$r = $row->fetch();
check("非法结果落 'not_found'", ($r['last_click_result'] ?? '') === 'not_found',
    'got=' . ($r['last_click_result'] ?? '?'));

$before = (int)$r['click_count'];
mail_log_track_click('not-a-selector', 'ok');
mail_log_track_click(null, 'ok');
$row->execute([$logId]);
$r = $row->fetch();
check('非法 selector 不计数', (int)$r['click_count'] === $before, 'count=' . $r['click_count']);
line();

// ============================================================
// F 公开探针接口
// ============================================================
line('【F】公开探针 email_token_peek.php');
hr();

// 建临时管理员（探针与后台接口都需要一个可登录的管理员账号）
// 密码用固定值：登录断言需要它，故不能随机
$tempPass = 'MailSelfTest#2026';
$ins = $pdo->prepare(
    "INSERT INTO users (username, nickname, email, password_hash, role, created_at)
     VALUES (?, ?, NULL, ?, 'admin', NOW())"
);
$ins->execute([$tempUsername, '邮件自测', password_hash($tempPass, PASSWORD_BCRYPT)]);
$tempUserId = (int)$pdo->lastInsertId();
check('临时管理员已创建', $tempUserId > 0, 'uid=' . $tempUserId);

$issued = email_token_issue($tempUserId, 'selftest+f@example.invalid', 'verify');
check('令牌签发成功', is_array($issued) && !empty($issued['selector']) && !empty($issued['token']));
$issuedSelector = $issued['selector'] ?? null;

$r1 = http('GET', $baseUrl . '/api/email_token_peek.php?selector=' . urlencode((string)($issued['selector'] ?? ''))
    . '&token=' . urlencode((string)($issued['token'] ?? '')) . '&purpose=verify');
$j1 = jbody($r1);
check('探针 HTTP 200', $r1['status'] === 200, 'status=' . $r1['status']);
check('有效令牌 valid=true', ($j1['valid'] ?? null) === true, 'code=' . ($j1['code'] ?? '?'));
check('返回掩码邮箱', isset($j1['email']) && str_contains((string)$j1['email'], '***'), 'email=' . ($j1['email'] ?? ''));

// 探针应记录点击
$q = $pdo->prepare('SELECT click_count, last_click_result FROM mail_logs WHERE selector = ?');
$q->execute([$issued['selector'] ?? '']);
$synth = $q->fetch();
if (!$synth) {
    // 该令牌没有对应 mail_logs 行（未发信），补一条合成记录再验一次
    $extraId = mail_log_record([
        'user_id' => $tempUserId, 'email' => 'selftest+f@example.invalid',
        'purpose' => 'verify', 'subject' => '自测-探针', 'selector' => $issued['selector'],
    ]);
    if ($extraId) $syntheticIds[] = $extraId;
    $r1b = http('GET', $baseUrl . '/api/email_token_peek.php?selector=' . urlencode($issued['selector'])
        . '&token=' . urlencode($issued['token']) . '&purpose=verify');
    $q->execute([$issued['selector']]);
    $synth = $q->fetch();
}
check('探针写入点击埋点', $synth && (int)$synth['click_count'] >= 1,
    'count=' . (int)($synth['click_count'] ?? 0) . ' result=' . ($synth['last_click_result'] ?? '?'));

// 非法参数
$r2 = http('GET', $baseUrl . '/api/email_token_peek.php?selector=bad&token=bad&purpose=verify');
check('非法参数返回 400', $r2['status'] === 400, 'status=' . $r2['status']);
line();

// ============================================================
// G 后台接口
// ============================================================
line('【G】后台接口鉴权与列表');
hr();

$rNoAuth = http('GET', $baseUrl . '/api/admin/mail_logs.php');
check('未登录访问被拒（401）', $rNoAuth['status'] === 401, 'status=' . $rNoAuth['status']);

// 登录拿会话（登录接口要求先取 CSRF，这里复用同一个 cookie jar）
http('GET', $baseUrl . '/api/check_session.php', ['cookie' => true]);
$pre = http('GET', $baseUrl . '/api/check_session.php', ['cookie' => true]);
$csrfLogin = (string)(jbody($pre)['csrf_token'] ?? '');

$login = http('POST', $baseUrl . '/api/login.php', [
    'json'   => ['account' => $tempUsername, 'password' => $tempPass],
    'cookie' => true,
    'csrf'   => $csrfLogin,
]);
$jl0 = jbody($login);
check('临时管理员登录成功', !empty($jl0['ok']), 'status=' . $login['status'] . ' msg=' . ($jl0['msg'] ?? ''));

// 登录成功后令牌会随会话重建，重新取一次
$loginSession = http('GET', $baseUrl . '/api/check_session.php', ['cookie' => true]);
$csrf = (string)(jbody($loginSession)['csrf_token'] ?? '');
check('取得 CSRF 令牌', $csrf !== '', 'len=' . strlen($csrf));
check('登录态已生效', (bool)(jbody($loginSession)['logged_in'] ?? false));

$list = http('GET', $baseUrl . '/api/admin/mail_logs.php?page=1&per_page=5&stats=1&list_purposes=1', ['cookie' => true]);
$jl = jbody($list);
check('列表接口 HTTP 200', $list['status'] === 200, 'status=' . $list['status'] . ' body=' . substr($list['body'], 0, 120));
check('返回 logs 数组', isset($jl['logs']) && is_array($jl['logs']));
check('返回分页字段 total/page/per_page',
    isset($jl['total'], $jl['page'], $jl['per_page']));
check('stats=1 返回 summary', isset($jl['summary']['total'], $jl['summary']['click_rate']),
    'summary=' . json_encode($jl['summary'] ?? null, JSON_UNESCAPED_UNICODE));
check('点击率不超过 100%', (float)($jl['summary']['click_rate'] ?? 0) <= 100,
    'rate=' . ($jl['summary']['click_rate'] ?? '?'));
check('list_purposes=1 返回 purposes', isset($jl['purposes']) && is_array($jl['purposes']));

// 行内应含中文标签
$firstLog = $jl['logs'][0] ?? null;
check('列表行含 purpose_label / status_label',
    $firstLog && isset($firstLog['purpose_label'], $firstLog['status_label']),
    $firstLog ? ('purpose=' . $firstLog['purpose_label'] . ' status=' . $firstLog['status_label']) : '');

// 筛选：clicked=1 应只返回有点击的
$fil = http('GET', $baseUrl . '/api/admin/mail_logs.php?clicked=1&page=1&per_page=50', ['cookie' => true]);
$jf = jbody($fil);
$allClicked = true;
foreach (($jf['logs'] ?? []) as $x) {
    if ((int)$x['click_count'] <= 0) { $allClicked = false; break; }
}
check('clicked=1 筛选只返回已点击的行', $allClicked,
    '共 ' . count($jf['logs'] ?? []) . ' 行');
line();

// ============================================================
// H 用户管理接口
// ============================================================
line('【H】用户管理接口：邮箱验证字段与筛选');
hr();
$u1 = http('GET', $baseUrl . '/api/admin/users.php?page=1&per_page=5', ['cookie' => true]);
$ju = jbody($u1);
check('用户列表 HTTP 200', $u1['status'] === 200, 'status=' . $u1['status']);
$u0 = $ju['users'][0] ?? null;
check('返回 email_verified 字段', $u0 !== null && array_key_exists('email_verified', $u0));
check('返回 email_verified_at 字段', $u0 !== null && array_key_exists('email_verified_at', $u0));

$u2 = http('GET', $baseUrl . '/api/admin/users.php?email_status=verified&page=1&per_page=50', ['cookie' => true]);
$jv = jbody($u2);
$allVerified = true;
foreach (($jv['users'] ?? []) as $x) {
    if ((int)$x['email_verified'] !== 1) { $allVerified = false; break; }
}
check('email_status=verified 筛选生效', $u2['status'] === 200 && $allVerified,
    '共 ' . count($jv['users'] ?? []) . ' 行');

$u3 = http('GET', $baseUrl . '/api/admin/users.php?email_status=none&page=1&per_page=50', ['cookie' => true]);
$jn = jbody($u3);
$allNone = true;
foreach (($jn['users'] ?? []) as $x) {
    if (!empty($x['email'])) { $allNone = false; break; }
}
check('email_status=none 筛选生效', $u3['status'] === 200 && $allNone,
    '共 ' . count($jn['users'] ?? []) . ' 行');
line();

// ============================================================
// 可选：真实发信 + 重发
// ============================================================
if ($doSend) {
    line('【I】真实发信（--send）');
    hr();
    $to = mail_config()['reply_to'] ?: '';
    if ($to === '') {
        check('配置中有可用收件地址（MAIL_REPLY_TO）', false);
    } else {
        $before = (int)$pdo->query("SELECT COUNT(*) FROM mail_logs WHERE purpose='verify'")->fetchColumn();
        $res = email_send_verification($tempUserId, $to);
        check('email_send_verification 成功', !empty($res['ok']), (string)($res['msg'] ?? ''));
        $stmt = $pdo->prepare("SELECT * FROM mail_logs WHERE user_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$tempUserId]);
        $last = $stmt->fetch();
        check('落库一条记录', (bool)$last, 'id=' . ($last['id'] ?? '?'));
        check('status = sent', ($last['status'] ?? '') === 'sent', 'status=' . ($last['status'] ?? '?'));
        // 关键：必须是 DATA 阶段的 250（含 queued/Ok），不能是 QUIT 的「221 Bye」。
        // 后者曾真实出现过——getLastReply() 拿的是最后一次应答，即 QUIT 的 221。
        $resp = (string)($last['smtp_response'] ?? '');
        check('smtp_response 是 DATA 阶段应答（非 221 Bye）',
            preg_match('/^250\b/', $resp) === 1 && stripos($resp, '221') === false,
            'resp=' . $resp);
        check('smtp_response 含 queued/Ok 语义',
            stripos($resp, 'queued') !== false || stripos($resp, 'ok') !== false,
            'resp=' . $resp);
        $after = (int)$pdo->query("SELECT COUNT(*) FROM mail_logs WHERE purpose='verify'")->fetchColumn();
        check('记录数 +1', $after === $before + 1, "before={$before} after={$after}");
    }
    line();
}

// ============================================================
line(str_repeat('=', 68));
line("自测结果：通过 {$passed} / " . ($passed + $failed) . "，失败 {$failed}");
line(str_repeat('=', 68));
if (!$doKeep) {
    line('（临时管理员与合成记录将在脚本退出时清理）');
} else {
    line('（--keep 已指定：临时数据保留。uid=' . $tempUserId . '，合成记录 id=' . implode(',', $syntheticIds) . '）');
}
exit($failed > 0 ? 1 : 0);
