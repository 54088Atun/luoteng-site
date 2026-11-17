<?php
/**
 * scripts/agent_run_smoke.php —— 小筒端到端契约回归（Q8）
 *
 * 覆盖：
 *   1. 帧序：meta → plan → tool_call → observation → ui → delta → done
 *   2. done 字段：ok / fallback / fallback_reason / plan_cache_hit / run_id / cost / steps / sources
 *   3. quota_exceeded 分支：额度用尽时只发 error + done，不发 plan
 *
 * 零付费：子进程统一注入 LUOTENG_AI_AGENT_DISABLE_KEYS=1，规划走规则回退，
 * 不产生任何上游调用。脚本会先用免费探针确认该开关生效，未生效则立刻中止。
 *
 * 用法：php scripts/agent_run_smoke.php
 * 退出码：0=全部通过，1=有失败
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$isChild = in_array('--child', $argv, true);

/* ------------------------------------------------------------------ */
/* 子进程入口：直接执行一次小筒端点                                     */
/* ------------------------------------------------------------------ */
if ($isChild) {
    if (in_array('--probe', $argv, true)) {
        require_once __DIR__ . '/../api/ai_agent_lib.php';
        echo ai_agent_load_keys() === null ? 'null' : 'keys';
        exit;
    }

    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REMOTE_ADDR'] = (string)(getenv('SMOKE_IP') ?: '198.51.100.77');
    $_SERVER['HTTP_USER_AGENT'] = (string)(getenv('SMOKE_UA') ?: 'agent-smoke');
    $_POST['goal'] = (string)(getenv('SMOKE_GOAL') ?: '帮我找可商用 16:9 的素材');
    require __DIR__ . '/../api/agent/agent_run.php';
    exit;
}

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/agent/budget_lib.php';

$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "[PASS] {$name}\n";
        return;
    }
    $fail++;
    echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
}

/** 以子进程跑一次端点，返回 stdout / stderr / 退出码 */
function smoke_child(array $env, array $extraArgs = []): array
{
    foreach ($env as $k => $v) {
        putenv($k . '=' . $v);
    }
    $cmd = array_merge([PHP_BINARY, __FILE__, '--child'], $extraArgs);
    $desc = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $desc, $pipes, dirname(__DIR__));
    if (!is_resource($proc)) {
        return ['stdout' => '', 'stderr' => 'proc_open 失败', 'code' => -1];
    }
    $stdout = (string)stream_get_contents($pipes[1]);
    $stderr = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return ['stdout' => $stdout, 'stderr' => $stderr, 'code' => $code];
}

/** 把原始 SSE 文本解析为 [{event, data}] */
function smoke_frames(string $raw): array
{
    $frames = [];
    foreach (preg_split("/\r?\n\r?\n/", trim($raw)) ?: [] as $block) {
        $event = '';
        $data = '';
        foreach (preg_split("/\r?\n/", $block) ?: [] as $line) {
            if (str_starts_with($line, 'event: ')) {
                $event = substr($line, 7);
            } elseif (str_starts_with($line, 'data: ')) {
                $data = substr($line, 6);
            }
        }
        if ($event !== '') {
            $frames[] = ['event' => $event, 'data' => json_decode($data, true)];
        }
    }
    return $frames;
}

function first_frame(array $frames, string $event): int
{
    foreach ($frames as $i => $f) {
        if ($f['event'] === $event) return $i;
    }
    return -1;
}

/* ------------------------------------------------------------------ */
/* 0. 免费探针：确认关闭开关生效，否则中止，避免真实付费调用             */
/* ------------------------------------------------------------------ */
$probe = smoke_child([
    'LUOTENG_AI_AGENT_DISABLE_KEYS' => '1',
    'SMOKE_IP'  => '198.51.100.70',
    'SMOKE_UA'  => 'agent-smoke-probe',
], ['--probe']);
$probeOk = trim($probe['stdout']) === 'null';
check('关闭开关后不加载上游密钥（探针）', $probeOk, trim($probe['stdout'] . $probe['stderr']));
if (!$probeOk) {
    echo "\n中止：LUOTENG_AI_AGENT_DISABLE_KEYS 未生效，继续执行会触发真实上游调用。\n";
    echo "通过 {$pass} 项，失败 {$fail} 项\n";
    exit(1);
}

$pdo = db();

/* ------------------------------------------------------------------ */
/* 1. 正常链路：帧序 + done 字段                                        */
/* ------------------------------------------------------------------ */
$normalIp = '198.51.100.71';
$runId = 0;
$fixtureId = 0;
$fixtureOk = false;
try {
    // 造一条临时 published 素材，保证 search_assets 能产出 ui 帧（测完即删）
    $hasCc0 = $pdo->query("SELECT COUNT(*) FROM licenses WHERE code = 'cc0'")->fetchColumn();
    $hasSource = $pdo->query('SELECT COUNT(*) FROM sources WHERE id = 1')->fetchColumn();
    if ((int)$hasCc0 > 0 && (int)$hasSource > 0) {
        $pdo->prepare(
            "INSERT INTO assets (source_id, source_asset_id, kind, title, author, license_code, source_url, width, height, quality_score, status)
             VALUES (1, ?, 'photo', ?, 'smoke', 'cc0', 'https://example.invalid/smoke', 1600, 900, 0.01, 'published')"
        )->execute(['smoke-' . bin2hex(random_bytes(6)), '小筒契约自测素材']);
        $fixtureId = (int)$pdo->lastInsertId();
        $fixtureOk = true;
    }

    $normal = smoke_child([
        'LUOTENG_AI_AGENT_DISABLE_KEYS' => '1',
        'SMOKE_IP' => $normalIp,
        'SMOKE_UA' => 'agent-smoke-normal',
        'SMOKE_GOAL' => '帮我找素材',
    ]);
    $frames = smoke_frames($normal['stdout']);
    $events = array_column($frames, 'event');

    check('端点正常退出（无付费调用）', $normal['code'] === 0, 'code=' . $normal['code'] . ' ' . trim($normal['stderr']));
    check('首帧为 meta', ($events[0] ?? '') === 'meta', implode(',', $events));

    $order = ['plan', 'tool_call', 'observation', 'ui', 'delta', 'done'];
    $idx = [];
    foreach ($order as $name) {
        $idx[$name] = first_frame($frames, $name);
    }
    $missing = array_keys(array_filter($idx, static fn(int $i): bool => $i < 0));

    // 只有在无法造出素材夹具时才容忍缺 ui 帧；正常应严格断言
    if (!$fixtureOk && in_array('ui', $missing, true)) {
        echo "[SKIP] 无法准备素材夹具，本轮不校验 ui 帧\n";
        unset($idx['ui']);
        $missing = array_values(array_filter($missing, static fn(string $n): bool => $n !== 'ui'));
    }
    check('关键帧齐全（plan/tool_call/observation/ui/delta/done）', $missing === [], implode(',', $missing));

    $ordered = true;
    $prev = -1;
    foreach ($idx as $i) {
        if ($i < 0 || $i < $prev) { $ordered = false; break; }
        $prev = $i;
    }
    check('帧序为 meta→plan→tool_call→observation→ui→delta→done', $ordered, implode(',', $events));

    $done = null;
    foreach ($frames as $f) {
        if ($f['event'] === 'done') $done = $f['data'];
    }
    $done = is_array($done) ? $done : [];
    $runId = (int)($done['run_id'] ?? 0);

    check('done.ok 为 true 且带 run_id', ($done['ok'] ?? null) === true && $runId > 0, json_encode($done));
    check('done 带降级归因 no_keys', ($done['fallback'] ?? null) === true
        && ($done['fallback_reason'] ?? '') === 'no_keys', json_encode($done));
    check('done 带 plan_cache_hit 字段', array_key_exists('plan_cache_hit', $done)
        && $done['plan_cache_hit'] === false, json_encode($done));
    check('done 带 steps/tool_calls/cost/sources', (int)($done['steps'] ?? 0) >= 1
        && (int)($done['tool_calls'] ?? 0) >= 1 && is_numeric($done['cost'] ?? null)
        && is_array($done['sources'] ?? null), json_encode($done));

    // 正文里的【n】必须落在 sources 范围内，否则前端会点到空处
    $text = '';
    foreach ($frames as $f) {
        if ($f['event'] === 'delta' && is_array($f['data'])) {
            $text .= (string)($f['data']['text'] ?? '');
        }
    }
    $sourceCount = count((array)($done['sources'] ?? []));
    preg_match_all('/【(\d{1,2})】/u', $text, $m);
    $bad = array_values(array_filter(array_map('intval', $m[1]), static fn(int $n): bool => $n < 1 || $n > $sourceCount));
    check('正文引用编号均在 sources 范围内', $bad === [], implode(',', $bad));
} catch (Throwable $e) {
    check('正常链路', false, $e->getMessage());
} finally {
    if ($runId > 0) {
        $pdo->exec("DELETE FROM agent_steps WHERE run_id = {$runId}");
        $pdo->exec("DELETE FROM agent_runs WHERE id = {$runId}");
    }
    if ($fixtureId > 0) {
        $pdo->exec("DELETE FROM assets WHERE id = {$fixtureId}");
    }
}

/* ------------------------------------------------------------------ */
/* 2. 额度超限：只发 error + done(quota_exceeded)，不发 plan             */
/* ------------------------------------------------------------------ */
$quotaIp = '198.51.100.72';
$quotaUa = 'agent-smoke-quota';
$quotaKey = '';
try {
    $oldIp = $_SERVER['REMOTE_ADDR'] ?? null;
    $oldUa = $_SERVER['HTTP_USER_AGENT'] ?? null;
    $_SERVER['REMOTE_ADDR'] = $quotaIp;
    $_SERVER['HTTP_USER_AGENT'] = $quotaUa;
    $quotaKey = (string)(agent_identity()['anon_key'] ?? '');
    if ($oldIp === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $oldIp;
    if ($oldUa === null) unset($_SERVER['HTTP_USER_AGENT']); else $_SERVER['HTTP_USER_AGENT'] = $oldUa;

    $ins = $pdo->prepare("INSERT INTO agent_runs (user_id, anon_key, ip_hash, agent, goal, status) VALUES (NULL, ?, '', 'front', '额度自测', 'ok')");
    for ($i = 0; $i < AGENT_FREE_DAILY_RUNS; $i++) {
        $ins->execute([$quotaKey]);
    }

    $limited = smoke_child([
        'LUOTENG_AI_AGENT_DISABLE_KEYS' => '1',
        'SMOKE_IP' => $quotaIp,
        'SMOKE_UA' => $quotaUa,
        'SMOKE_GOAL' => '帮我找可商用 16:9 的素材',
    ]);
    $frames = smoke_frames($limited['stdout']);
    $events = array_column($frames, 'event');

    $error = null;
    $done = null;
    foreach ($frames as $f) {
        if ($f['event'] === 'error') $error = $f['data'];
        if ($f['event'] === 'done') $done = $f['data'];
    }
    check('额度超限返回 error.code=quota_exceeded', is_array($error)
        && ($error['code'] ?? '') === 'quota_exceeded', json_encode($error));
    check('额度超限 done.ok=false 且带 reason', is_array($done)
        && ($done['ok'] ?? null) === false && ($done['reason'] ?? '') === 'identity', json_encode($done));
    check('额度超限不发 plan / tool_call 帧', !in_array('plan', $events, true)
        && !in_array('tool_call', $events, true), implode(',', $events));
} catch (Throwable $e) {
    check('额度超限分支', false, $e->getMessage());
} finally {
    if ($quotaKey !== '') {
        $pdo->exec('DELETE FROM agent_runs WHERE anon_key = ' . $pdo->quote($quotaKey));
    }
}

echo "\n通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail === 0 ? 0 : 1);
