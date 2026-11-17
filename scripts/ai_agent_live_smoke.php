<?php
/**
 * P0-3 / P0-4 · Agent 端到端真实冒烟（审核 / 策展）
 *
 * 与 scripts/ai_agent_selftest.php 的分工：
 *   · ai_agent_selftest  ——「离线」自测：纯函数调用 + 源码契约扫描，不连库、不发网络、不起服务；
 *   · 本脚本             ——「在线」冒烟：以捕获式 emitter 直接驱动真实 Agent 循环，
 *                          验证「真读库 → 真上游 → 真工具 → 六事件帧序列 → 真落 ai_usage」整条链路。
 *
 * 两者互补：前者证明「我们的代码对」，后者证明「端到端真的跑得通」。
 * 离线自测无法替代本脚本 —— Agent 到底会调用哪些工具、会发出几帧、done 帧的
 * result 结构是否与前端约定一致，只有真跑一次才知道。
 *
 * 安全性（为什么这个脚本可以放在仓库里）：
 *   1. 只读密钥、只调 AI 边界与只读工具；Agent 的写库动作（审核落库/策展上架/通知发送）
 *      按设计只是「建议」，不会实际写 submissions / artworks / notifications；
 *      唯一的写动作是 ai_usage 追加若干条用量记录（scene=agent_step / tool_call）；
 *   2. 默认「干跑」：不加 --live 只解析候选投稿、打印将要驱动的帧契约与预期，不发网络；
 *   3. 再加一道闸：即便加了 --live，也要求环境变量 LUOTENG_SMOKE_ALLOW_LIVE=1 才真正外呼；
 *   4. 不打印 apiKey；上游原始内容只按帧截断打印到 stdout，不写入任何文件。
 *
 * 用法：
 *   php scripts/ai_agent_live_smoke.php                         # 干跑（默认）：不发网络
 *   php scripts/ai_agent_live_smoke.php --verbose               # 干跑 + 打印每条断言
 *   php scripts/ai_agent_live_smoke.php --id=12                 # 指定投稿 id 做审核冒烟
 *   LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/ai_agent_live_smoke.php --live
 *   LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/ai_agent_live_smoke.php --live --curation
 *   LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/ai_agent_live_smoke.php --live --curation --ids=1,2,3
 *
 * 退出码：0 = 全部断言通过；1 = 有断言失败（失败清单打印在末尾）。
 */

require_once __DIR__ . '/../api/ai_agent_lib.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

/* ---------- 参数 ---------- */

$LIVE     = in_array('--live', $argv, true);
$VERBOSE  = in_array('--verbose', $argv, true);
$CURATION = in_array('--curation', $argv, true);
$ID       = 0;
$IDS      = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--id=(\d+)$/', $a, $m)) {
        $ID = (int)$m[1];
    }
    if (preg_match('/^--ids=(.+)$/', $a, $m)) {
        $IDS = array_values(array_filter(array_map('intval', explode(',', $m[1]))));
    }
}
$ALLOW_LIVE = getenv('LUOTENG_SMOKE_ALLOW_LIVE') === '1';

/* ---------- 断言框架（与 moderation_json_live_smoke.php 同风格） ---------- */

final class Result {
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $failed = [];
}

function l(string $s = ''): void { echo $s, "\n"; }
function hr(): void { l(str_repeat('-', 72)); }

function dump($v): string {
    if (is_bool($v)) return $v ? 'true' : 'false';
    if (is_null($v)) return 'null';
    if (is_scalar($v)) return var_export($v, true);
    return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function short(string $s, int $max = 200): string {
    $s = str_replace(["\n", "\r", "\t"], ['\\n', '\\r', '\\t'], $s);
    return mb_strlen($s, 'UTF-8') > $max ? mb_substr($s, 0, $max, 'UTF-8') . '…' : $s;
}

function check(string $name, $actual, $expected): void {
    if ($actual === $expected) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l("  [ok] {$name}");
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l("  [FAIL] {$name}");
    l('         期望: ' . dump($expected));
    l('         实际: ' . dump($actual));
}

function check_true(string $name, bool $cond, string $detail = ''): void {
    if ($cond) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l("  [ok] {$name}");
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l("  [FAIL] {$name}" . ($detail !== '' ? '  —— ' . $detail : ''));
}

/* ---------- 事件契约 ---------- */

/** W2 冻结的 6 事件名（与 api/sse_stream_lib.php 的 SSE_STREAM_EVENTS 一致） */
function expected_events(): array {
    return ['meta', 'thinking', 'tool_call', 'delta', 'error', 'done'];
}

/** 候选投稿解析：优先 status ∈ pending|manual|draft，其次任意一条 */
function pick_candidates(PDO $pdo, int $limit = 3): array {
    $sql = "SELECT id, status, type FROM submissions
             WHERE status IN ('pending', 'manual', 'draft')
             ORDER BY id ASC LIMIT " . (int)$limit;
    $rows = $pdo->query($sql)->fetchAll();
    if ($rows !== []) {
        return $rows;
    }
    return $pdo->query("SELECT id, status, type FROM submissions ORDER BY id ASC LIMIT " . (int)$limit)->fetchAll();
}

/**
 * 构造捕获式 emitter：把每一帧按顺序追加进调用方传入的 $frames。
 *
 * 关键：必须由调用方持有 $frames 并以「引用」传入。
 * PHP 数组是值语义 —— 若在本函数内新建数组再 return，闭包后续 append
 * 只改动函数作用域内的副本，返回值仍是空数组（这正是此前
 * 「捕获到 0 帧」的根因：Agent 其实发了 meta/thinking/error/done，
 * 只是没被收集回来）。
 */
function make_emitter(array &$frames): callable {
    return function (string $event, array $data) use (&$frames): void {
        $frames[] = ['event' => $event, 'data' => $data];
    };
}

/* ---------- 开跑 ---------- */

l();
l('=== P0-3 / P0-4 · Agent 端到端真实冒烟 ===');
hr();

$keys  = ai_agent_load_keys();
$dsKey = is_string($keys['deepseek']['apiKey'] ?? null) && trim((string)$keys['deepseek']['apiKey']) !== '';
$endpoint = (string)($keys['deepseek']['endpoint'] ?? 'https://api.deepseek.com/chat/completions');
$model    = (string)($keys['deepseek']['model'] ?? 'deepseek-chat');
$timeout  = (int)($keys['timeout'] ?? 10);

$agentName = $CURATION ? 'curation' : 'moderation';

l('运行模式     : ' . ($LIVE ? '真实外呼（--live）' : '干跑（不发网络、不写库）'));
l('Agent 类型   : ' . $agentName);
l('目标数据库   : ' . (defined('DB_HOST') ? DB_HOST : '(未定义)') . ' / ' . (defined('DB_NAME') ? DB_NAME : '(未定义)'));
l('密钥来源     : api/ai-keys.local.php（' . ($keys === null ? '缺失' : '已加载') . '，apiKey ' . ($dsKey ? '已配置' : '为空') . '）');
l('上游端点     : ' . $endpoint);
l('模型 / 超时  : ' . $model . ' / ' . $timeout . 's（Agent 单轮超时 = min(40, max(20, ' . $timeout . '+10)) = ' . min(40, max(20, $timeout + 10)) . 's）');
l('最大轮次     : ' . AI_AGENT_MAX_ROUNDS . ' 轮（末轮强制关闭 tools，要求输出 JSON）');

check_true('密钥文件可加载（api/ai-keys.local.php）', $keys !== null, 'ai_agent_load_keys() 返回 null');
check_true('apiKey 非空', $dsKey, '无法外呼，请检查服务器上的 api/ai-keys.local.php');

/* ---------- [1] 候选对象解析（只读；干跑在此结束外呼段） ---------- */

l();
l('[1] 候选对象解析（只读）');
hr();

$pdo = null;
$candidates = [];
$dbErr = '';
try {
    $pdo = db();
} catch (Throwable $e) {
    $dbErr = $e->getMessage();
}

// ai_usage 由 api/ai_usage_lib.php 惰性幂等创建（CREATE TABLE IF NOT EXISTS + 补列）。
// 该函数随 ai_agent_lib.php -> ai_usage_lib.php 一并加载，这里主动调用一次，
// 保证后续 [3]/[6] 段查询 ai_usage 不会因缺表抛致命错误。
if ($pdo instanceof PDO && function_exists('ai_usage_ensure_schema')) {
    try {
        ai_usage_ensure_schema($pdo);
    } catch (Throwable $e) {
        l('（提示）ai_usage_ensure_schema() 调用异常：' . $e->getMessage());
    }
}

check_true('数据库可连接（db()）', $pdo instanceof PDO, $dbErr);

if ($pdo instanceof PDO) {
    if ($CURATION) {
        $candidates = pick_candidates($pdo, 3);
        l('候选策展作品（status ∈ pending|manual|draft）：');
    } else {
        if ($ID > 0) {
            $st = $pdo->prepare('SELECT id, status, type FROM submissions WHERE id = ?');
            $st->execute([$ID]);
            $row = $st->fetch();
            $candidates = $row ? [$row] : [];
        } else {
            $candidates = pick_candidates($pdo, 1);
        }
        l('候选审核投稿：');
    }
    foreach ($candidates as $c) {
        l(sprintf('   · id=%-5s status=%-8s type=%s', $c['id'], $c['status'], $c['type']));
    }
    check_true('解析到至少一个候选对象', $candidates !== [], '库内没有可用对象（策展仅接受 pending|manual|draft）');
} else {
    l('数据库不可连接，跳过候选解析。');
}

/* ---------- [2] 帧契约（离线即可静态断言） ---------- */

l();
l('[2] 帧契约（六事件白名单 + 时序约束）');
hr();

$expected = expected_events();
check('预期事件白名单 = W2 冻结的 6 个', $expected, ['meta', 'thinking', 'tool_call', 'delta', 'error', 'done']);

// 与 ai_agent_selftest.php [9.3] 同款正则：只匹配真实的 require/include 语句，
// 避免命中文件顶部注释里出现的同名文本（裸 str_contains 会误报）。
$agentSrc = (string)file_get_contents(__DIR__ . '/../api/ai_agent_lib.php');
$requiresChatbotTools = (bool)preg_match('/\b(require|include)(_once)?\b[^;\n]*ai_tools_lib\.php/', $agentSrc);
check_true('审核 Agent 库声明不 require ai_tools_lib.php（与客服工具隔离）',
    !$requiresChatbotTools,
    'ai_agent_lib.php 出现了对 ai_tools_lib.php 的 require/include 依赖，破坏分区提交前提');

if (!$LIVE) {
    l();
    l('[3] 真实驱动 —— 已跳过（干跑模式）');
    hr();
    l('要真正驱动一次 Agent 循环，请显式开启两道开关：');
    l('  LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/ai_agent_live_smoke.php --live [--id=N|--curation --ids=a,b,c]');
    l('干跑不会消耗额度，也不会写入 ai_usage。');
} elseif (!$ALLOW_LIVE) {
    l();
    l('[3] 真实驱动 —— 已拒绝');
    hr();
    l('检测到 --live，但未设置环境变量 LUOTENG_SMOKE_ALLOW_LIVE=1。');
    l('这是刻意设置的闸门：避免在未确认目标库的情况下误发真实请求。');
    l('确认上方「目标数据库」与目标站点一致后，再执行：');
    l('  LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/ai_agent_live_smoke.php --live');
} elseif ($pdo === null || $candidates === []) {
    l();
    l('[3] 真实驱动 —— 无法进行');
    hr();
    l($pdo === null ? '数据库不可连接。' : '没有可驱动的候选对象。');
} else {
    /* ---------- [3] 真实驱动 ---------- */

    l();
    l('[3] 真实驱动（捕获式 emitter，真上游 + 真工具 + 真读库）');
    hr();

    $beforeMax = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM ai_usage WHERE scene IN ('agent_step','tool_call')")->fetchColumn();
    l('驱动前 ai_usage(agent_step|tool_call) 最大 id = ' . $beforeMax);

    $frames = [];
    $emit = make_emitter($frames);

    $t0 = microtime(true);
    $err = '';
    $ret = null;
    try {
        if ($CURATION) {
            $runIds = $IDS !== [] ? $IDS : array_map('intval', array_column($candidates, 'id'));
            $ret = ai_agent_run_curation($runIds, $emit);
        } else {
            $ret = ai_agent_run_moderation((int)$candidates[0]['id'], $emit);
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
    $elapsedMs = (int)round((microtime(true) - $t0) * 1000);

    if ($err !== '') {
        l('    驱动异常: ' . short($err, 240) . '  (' . $elapsedMs . 'ms)');
    }

    /* 帧序列打印 */
    l();
    l('    捕获到 ' . count($frames) . ' 帧：');
    foreach ($frames as $i => $f) {
        $d = $f['data'];
        $extra = '';
        if ($f['event'] === 'thinking') {
            $extra = ($d['phase'] ?? '') . ' · ' . short((string)($d['text'] ?? ''), 80);
        } elseif ($f['event'] === 'tool_call') {
            $extra = ($d['name'] ?? '') . ' · ok=' . dump($d['ok'] ?? null) . ' · ' . short((string)($d['label'] ?? ''), 80);
        } elseif ($f['event'] === 'done') {
            $extra = 'ok=' . dump($d['ok'] ?? null) . ' · rounds=' . dump($d['rounds'] ?? null)
                   . ' · tool_calls=' . dump($d['tool_calls'] ?? null);
        } elseif ($f['event'] === 'error') {
            $extra = 'code=' . dump($d['code'] ?? null) . ' · ' . short((string)($d['msg'] ?? ''), 80);
        }
        l(sprintf('      #%02d event=%-10s %s', $i + 1, $f['event'], $extra));
    }

    /* ---------- [4] 帧序列断言 ---------- */

    l();
    l('[4] 帧序列断言');
    hr();

    check_true('驱动过程未抛异常', $err === '', '异常: ' . short($err, 160));

    $names = array_column($frames, 'event');
    check_true('捕获到帧数 >= 2（至少 meta + done）', count($frames) >= 2, '实际 ' . count($frames) . ' 帧');
    check_true('存在 done 帧', in_array('done', $names, true), '名称序列: ' . dump($names));
    check_true('首帧为 meta', ($names[0] ?? null) === 'meta', '实际首帧: ' . dump($names[0] ?? null));
    check_true('末帧为 done', ($names[count($names) - 1] ?? null) === 'done', '实际末帧: ' . dump($names[count($names) - 1] ?? null));

    $bad = array_values(array_diff(array_unique($names), $expected));
    check('所有帧名均在 6 事件白名单内', $bad, []);

    // 时序：meta 必须在最前；thinking 若出现须早于首个 tool_call；done 之后不得再有帧
    $doneIdx = array_search('done', $names, true);
    check_true('done 之后不再有帧', $doneIdx === count($names) - 1, 'done 位于 #' . ($doneIdx + 1) . '，共 ' . count($names) . ' 帧');
    $firstTool = array_search('tool_call', $names, true);
    if ($firstTool !== false) {
        $firstThinking = array_search('thinking', $names, true);
        check_true('thinking 早于首个 tool_call', $firstThinking !== false && $firstThinking < $firstTool,
            '首个 thinking=#' . dump($firstThinking) . '，首个 tool_call=#' . ($firstTool + 1));
    }
    check_true('meta 帧标注 agent 类型', ($frames[0]['data']['agent'] ?? null) === $agentName,
        '实际: ' . dump($frames[0]['data']['agent'] ?? null));

    /* ---------- [5] done 帧 result 结构断言 ---------- */

    l();
    l('[5] done 帧 result 结构断言');
    hr();

    $done = null;
    foreach ($frames as $f) {
        if ($f['event'] === 'done') { $done = $f['data']; }
    }

    check_true('done 帧存在且 ok=true（无降级）', is_array($done) && ($done['ok'] ?? false) === true,
        'done data: ' . dump($done));

    if (is_array($done) && ($done['ok'] ?? false) === true) {
        check('done.agent 与调用一致', $done['agent'] ?? null, $agentName);
        check_true('done.rounds >= 1', is_int($done['rounds'] ?? null) && $done['rounds'] >= 1, '实际: ' . dump($done['rounds'] ?? null));
        check_true('done.rounds <= AI_AGENT_MAX_ROUNDS', (int)($done['rounds'] ?? 0) <= AI_AGENT_MAX_ROUNDS, '实际: ' . dump($done['rounds'] ?? null));
        check_true('done.tool_calls 为非负整数', is_int($done['tool_calls'] ?? null) && $done['tool_calls'] >= 0, '实际: ' . dump($done['tool_calls'] ?? null));
        check_true('done 不含 text 字段（避免与 delta 重复）', !array_key_exists('text', $done), 'done 帧意外带上了 text');

        $result = $done['result'] ?? null;
        check_true('done.result 为数组', is_array($result), '实际: ' . dump($result));

        if (is_array($result)) {
            if ($CURATION) {
                check_true('策展 result.theme 非空', is_string($result['theme'] ?? null) && $result['theme'] !== '', '实际: ' . dump($result['theme'] ?? null));
                check_true('策展 result.plan 为数组', is_array($result['plan'] ?? null), '实际: ' . dump($result['plan'] ?? null));
                $plan = $result['plan'] ?? [];
                check_true('plan 非空（至少 1 件作品）', is_array($plan) && count($plan) >= 1, '实际 ' . (is_array($plan) ? count($plan) : 0) . ' 件');
                if (is_array($plan) && $plan !== []) {
                    $slots = [];
                    $wellFormed = true;
                    foreach ($plan as $p) {
                        if (!is_array($p) || !isset($p['submission_id'])) { $wellFormed = false; break; }
                        if (array_key_exists('slot', $p)) { $slots[] = (int)$p['slot']; }
                        if (isset($p['score']) && (!is_numeric($p['score']) || (float)$p['score'] < 0 || (float)$p['score'] > 100)) {
                            $wellFormed = false; break;
                        }
                    }
                    check_true('plan 每项含 submission_id', $wellFormed, '存在结构不完整的条目');
                    if ($slots !== []) {
                        $sorted = $slots;
                        sort($sorted);
                        check('plan 按 slot 升序排列', $slots, $sorted);
                    }
                }
            } else {
                check_true('审核 result.verdict ∈ {approved,rejected,manual}',
                    in_array($result['verdict'] ?? null, ['approved', 'rejected', 'manual'], true),
                    '实际: ' . dump($result['verdict'] ?? null));
                check_true('审核 result.confidence ∈ [0,1]',
                    is_float($result['confidence'] ?? null) && $result['confidence'] >= 0.0 && $result['confidence'] <= 1.0,
                    '实际: ' . dump($result['confidence'] ?? null));
                $reasons = $result['reasons'] ?? null;
                check_true('审核 result.reasons 为非空数组且 <= 5 条',
                    is_array($reasons) && count($reasons) >= 1 && count($reasons) <= 5,
                    '实际: ' . dump($reasons));
            }
        }
    }

    /* ---------- [6] 用量落库断言 ---------- */

    l();
    l('[6] 用量落库断言（scene ∈ agent_step|tool_call）');
    hr();

    $st = $pdo->prepare('SELECT id, scene, provider, model, prompt_chars, reply_chars, prompt_tokens, reply_tokens,
                                latency_ms, ok, err_code, tool_name
                           FROM ai_usage
                          WHERE scene IN (\'agent_step\',\'tool_call\') AND id > ?
                       ORDER BY id ASC');
    $st->execute([$beforeMax]);
    $rows = $st->fetchAll();

    $stepRows = array_values(array_filter($rows, fn($r) => $r['scene'] === 'agent_step'));
    $toolRows = array_values(array_filter($rows, fn($r) => $r['scene'] === 'tool_call'));

    check_true('新增 agent_step 记录 >= 1', count($stepRows) >= 1, '实际 ' . count($stepRows) . ' 条');
    if (is_array($done) && ($done['ok'] ?? false) === true) {
        check('agent_step 记录条数 = done.rounds', count($stepRows), (int)($done['rounds'] ?? -1));
    }
    if (is_array($done)) {
        check('tool_call 记录条数 = done.tool_calls', count($toolRows), (int)($done['tool_calls'] ?? -1));
    }

    $allStepOk = true;
    foreach ($stepRows as $r) {
        if ((int)$r['ok'] !== 1 || $r['err_code'] !== '') { $allStepOk = false; }
    }
    check_true('所有 agent_step 记录 ok=1 且 err_code 为空', $allStepOk, '存在失败的上游轮次');
    check_true('所有 agent_step 记录 model 非空', array_reduce($stepRows, fn($c, $r) => $c && $r['model'] !== '', true));

    $allToolNamed = true;
    foreach ($toolRows as $r) {
        if ($r['tool_name'] === '' || $r['provider'] !== 'site') { $allToolNamed = false; }
    }
    check_true('所有 tool_call 记录带 tool_name 且 provider=site', $allToolNamed && true);

    l();
    l('本次冒烟新增用量行：agent_step=' . count($stepRows) . ' 条，tool_call=' . count($toolRows) . ' 条');
    l('新增行 id：' . ($rows ? implode(', ', array_column($rows, 'id')) : '（无）'));
    l('如需清理：DELETE FROM ai_usage WHERE id IN (...) —— ai_usage 为纯指标表，不含正文，保留无隐私风险。');
    l('端到端耗时：' . $elapsedMs . 'ms');
}

/* ---------- 汇总 ---------- */

l();
hr();
if (Result::$fail === 0) {
    l(sprintf('全部通过：%d 项断言', Result::$pass));
    if (!$LIVE) {
        l('（干跑模式：仅覆盖 [1][2]，[3]-[6] 需 --live 才会执行）');
    }
    l();
    exit(0);
}
l(sprintf('失败 %d 项 / 共 %d 项', Result::$fail, Result::$pass + Result::$fail));
foreach (Result::$failed as $n) {
    l('  · ' . $n);
}
l();
exit(1);
