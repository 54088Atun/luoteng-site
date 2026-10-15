<?php
/**
 * W5 · Agent 循环库（P0-3 审核 Agent / P0-4 策展 Agent）自测
 *
 * 本脚本只做**纯函数调用 + 源码契约扫描**：不连库、不发网络、不起服务。
 *
 * 用法：
 *   php scripts/ai_agent_selftest.php
 *   php scripts/ai_agent_selftest.php --verbose
 *
 * 退出码：0 = 全部通过；1 = 有失败项。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

require_once __DIR__ . '/../api/ai_agent_lib.php';

$VERBOSE = in_array('--verbose', array_slice($argv, 1), true);

final class Result {
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $failed = [];
}

function l(string $s = ''): void { echo $s, "\n"; }
function hr(): void { l(str_repeat('-', 72)); }

function dump($v): string {
    if (is_bool($v))   return $v ? 'true' : 'false';
    if ($v === null)   return 'null';
    if (is_scalar($v)) return var_export($v, true);
    return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function check(string $name, $actual, $expected): void {
    if ($actual === $expected) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l('  ok   ' . $name . ' = ' . dump($actual));
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l('  FAIL ' . $name);
    l('       期望: ' . dump($expected));
    l('       实际: ' . dump($actual));
}

function check_true(string $name, bool $cond, string $detail = ''): void {
    if ($cond) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l('  ok   ' . $name . ($detail !== '' ? ' (' . $detail . ')' : ''));
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l('  FAIL ' . $name . ($detail !== '' ? ' — ' . $detail : ''));
}

/** 从工具定义数组提取 name，升序返回 */
function tool_names(array $tools): array {
    $names = [];
    foreach ($tools as $t) {
        $n = $t['function']['name'] ?? null;
        if (is_string($n) && $n !== '') $names[] = $n;
    }
    sort($names);
    return $names;
}

/** 去掉 PHP 注释后的源码：避免文档注释里的字面量（如 json_error()）造成误判 */
function code_without_comments(string $src): string {
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if ($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT) continue;
            $out .= $t[1];
        } else {
            $out .= $t;
        }
    }
    return $out;
}

hr();
l('W5 Agent 循环库自测（P0-3 审核 Agent / P0-4 策展 Agent）');
hr();

/* ================================================================== */
l('[1] 常量契约');
/* ================================================================== */
check('AI_AGENT_MAX_ROUNDS', AI_AGENT_MAX_ROUNDS, 3);
check('AI_AGENT_TOOL_MAX_CHARS', AI_AGENT_TOOL_MAX_CHARS, 2400);

/* ================================================================== */
l('[2] 工具集定义');
/* ================================================================== */
$modTools = ai_agent_moderation_tools();
$curTools = ai_agent_curation_tools();

$modNames = tool_names($modTools);
$curNames = tool_names($curTools);

check('审核 Agent 工具数', count($modTools), 6);
check('审核 Agent 工具名', $modNames, [
    'fetch_url', 'hash_blacklist', 'notify_admin',
    'ocr_image', 'site_digest_lookup', 'text_moderation',
]);

check('策展 Agent 工具数', count($curTools), 6);
check('策展 Agent 工具名', $curNames, [
    'generate_curation_copy', 'notify_admin', 'read_artwork_meta',
    'score_recommendation', 'site_digest_lookup', 'suggest_tags',
]);

// 每个工具结构完整：type=function，含 name/description/parameters
$structOk = true;
foreach (array_merge($modTools, $curTools) as $t) {
    $f = $t['function'] ?? null;
    if (($t['type'] ?? '') !== 'function'
        || !is_array($f)
        || !is_string($f['name'] ?? null) || $f['name'] === ''
        || !is_string($f['description'] ?? null) || $f['description'] === ''
        || !is_array($f['parameters'] ?? null)
        || ($f['parameters']['type'] ?? '') !== 'object') {
        $structOk = false;
        break;
    }
}
check_true('工具结构完整（type/name/description/parameters）', $structOk);

// 两套工具集的交集应恰好只有只读/免写库的公共助手
$shared = array_values(array_intersect($modNames, $curNames));
sort($shared);
check('两套工具集交集（仅只读公共助手）', $shared, ['notify_admin', 'site_digest_lookup']);

// 无重复工具名
check_true('审核工具无重名', count($modNames) === count(array_unique($modNames)));
check_true('策展工具无重名', count($curNames) === count(array_unique($curNames)));

/* ================================================================== */
l('[3] 工具调度：未知工具安全兜底');
/* ================================================================== */
$unknown = ai_agent_tool_dispatch('__not_a_tool__', [], []);
check('未知工具 ok', $unknown['ok'], false);
check('未知工具 error', $unknown['error'], '未知工具');
check('未知工具 name 回显', $unknown['name'], '__not_a_tool__');
check_true('未知工具 ms 为数值', is_numeric($unknown['ms']));

/* ================================================================== */
l('[4] 工具结果文本与摘要行');
/* ================================================================== */
$failText = ai_agent_tool_result_text(['ok' => false, 'name' => 'fetch_url', 'error' => '超时']);
check_true('失败结果含工具名', str_contains($failText, 'fetch_url'));
check_true('失败结果含错误信息', str_contains($failText, '超时'));

$okText = ai_agent_tool_result_text(['ok' => true, 'name' => 'x', 'payload' => ['a' => 1, 'b' => '中']]);
check('成功结果序列化 payload', $okText, '{"a":1,"b":"中"}');

$longText  = ai_agent_tool_result_text(['ok' => true, 'name' => 'x', 'payload' => ['s' => str_repeat('字', 5000)]]);
check_true('超长结果被截断', mb_strlen($longText, 'UTF-8') <= AI_AGENT_TOOL_MAX_CHARS + 1,
    'len=' . mb_strlen($longText, 'UTF-8'));

// 摘要行标签
$labelCases = [
    'fetch_url'              => '抓取外链',
    'ocr_image'              => '图片 OCR 预筛',
    'hash_blacklist'         => '图片黑名单比对',
    'text_moderation'        => '文本风险检测',
    'site_digest_lookup'     => '站点内容检索',
    'notify_admin'           => '生成通知',
    'read_artwork_meta'      => '读取作品元数据',
    'suggest_tags'           => '标签建议',
    'score_recommendation'   => '推荐评分',
    'generate_curation_copy' => '生成展陈文案',
];
$labelsOk = true;
foreach ($labelCases as $tool => $label) {
    $line = ai_agent_tool_summary_line($tool, [], ['ok' => true, 'payload' => []]);
    if (!str_contains($line, $label)) { $labelsOk = false; l('       缺标签: ' . $tool . ' -> ' . $line); }
}
check_true('全部工具摘要标签正确', $labelsOk);
check_true('未知工具摘要回落', str_contains(ai_agent_tool_summary_line('__x__', [], ['ok' => true]), '调用工具'));
check_true('失败摘要含"无结果"', str_contains(ai_agent_tool_summary_line('fetch_url', [], ['ok' => false]), '无结果'));
check_true('检索摘要含命中条数', str_contains(ai_agent_tool_summary_line('site_digest_lookup', [], ['ok' => true, 'payload' => ['matched' => 3]]), '3 条'));
check_true('黑名单摘要含命中项数', str_contains(ai_agent_tool_summary_line('hash_blacklist', [], ['ok' => true, 'payload' => ['hash_hits' => ['a', 'b']]]), '2 项命中'));
check_true('文本检测无命中文案', str_contains(ai_agent_tool_summary_line('text_moderation', [], ['ok' => true, 'payload' => ['hits' => []]]), '无命中'));

/* ================================================================== */
l('[5] 审核结果解析');
/* ================================================================== */
$ok = ai_agent_parse_moderation_final('{"verdict":"approved","confidence":0.9,"reasons":["清晰合规","无水印"],"notes":"ok"}');
check('合法输出 verdict', $ok['verdict'], 'approved');
check('合法输出 confidence', $ok['confidence'], 0.9);
check('合法输出 reasons', $ok['reasons'], ['清晰合规', '无水印']);
check('合法输出 notes', $ok['notes'], 'ok');

$bad = ai_agent_parse_moderation_final('这不是 JSON');
check('无法解析 → manual', $bad['verdict'], 'manual');
check('无法解析 → confidence 0', $bad['confidence'], 0.0);
check_true('无法解析 → 有兜底理由', count($bad['reasons']) >= 1);

$upper = ai_agent_parse_moderation_final('{"verdict":"APPROVED","confidence":0.5}');
check('verdict 大小写归一', $upper['verdict'], 'approved');

$invalid = ai_agent_parse_moderation_final('{"verdict":"xyz","confidence":0.5}');
check('非法 verdict → manual', $invalid['verdict'], 'manual');

$hi = ai_agent_parse_moderation_final('{"verdict":"approved","confidence":5}');
check('confidence 上溢钳制', $hi['confidence'], 1.0);
$lo = ai_agent_parse_moderation_final('{"verdict":"approved","confidence":-1}');
check('confidence 下溢钳制', $lo['confidence'], 0.0);

$many = ai_agent_parse_moderation_final('{"verdict":"rejected","confidence":0.8,"reasons":["1","2","3","4","5","6","7","8"]}');
check('reasons 上限 5', count($many['reasons']), 5);

$singular = ai_agent_parse_moderation_final('{"verdict":"manual","confidence":0.4,"reason":"单一理由"}');
check('reason 单数回落', $singular['reasons'], ['单一理由']);

/* ================================================================== */
l('[6] 策展结果解析');
/* ================================================================== */
$cur = ai_agent_parse_curation_final('{"theme":"春日手作","plan":[{"submission_id":1,"slot":1}],"notes":"编排"}');
check('策展 theme', $cur['theme'], '春日手作');
check('策展 plan 计数', count($cur['plan']), 1);
check('策展 notes', $cur['notes'], '编排');

// 无法解析时必须安全兜底：theme 为非空字符串、plan 为空数组（不抛异常）
$curBad = ai_agent_parse_curation_final('???');
check_true('策展无法解析 → theme 非空', is_string($curBad['theme']) && $curBad['theme'] !== '', $curBad['theme']);
check('策展无法解析 → plan 为空', $curBad['plan'], []);

// theme 缺省回落
$curDefault = ai_agent_parse_curation_final('{"plan":[]}');
check('策展 theme 缺省回落', $curDefault['theme'], '本期推荐');

/* ================================================================== */
l('[7] SSE 发射器');
/* ================================================================== */
// emitter 为 null 时必须静默（非流式调用）
ai_agent_emit('delta', ['text' => 'x'], null);
Result::$pass++;
if ($GLOBALS['VERBOSE']) l('  ok   emit(null) 静默无异常');

$frames = [];
$capture = function (string $event, array $data) use (&$frames): void { $frames[] = [$event, $data]; };
ai_agent_emit('thinking', ['phase' => 'analyze'], $capture);
check('emit 捕获帧数', count($frames), 1);
check('emit 捕获 event', $frames[0][0], 'thinking');
check('emit 捕获 data', $frames[0][1], ['phase' => 'analyze']);

// 可调用字符串形式
$frames2 = [];
function ai_agent_selftest_sink(string $event, array $data): void {
    $GLOBALS['__agent_frames'][] = $event;
}
$GLOBALS['__agent_frames'] = [];
ai_agent_emit('done', ['ok' => true], 'ai_agent_selftest_sink');
check('emit 字符串 emitter', $GLOBALS['__agent_frames'], ['done']);

/* ================================================================== */
l('[8] 系统提示词契约');
/* ================================================================== */
$modPrompt = ai_agent_moderation_system_prompt();
check_true('审核提示词含 verdict', str_contains($modPrompt, 'verdict'));
check_true('审核提示词含 confidence', str_contains($modPrompt, 'confidence'));
check_true('审核提示词含 reasons', str_contains($modPrompt, 'reasons'));
check_true('审核提示词声明禁止写库', str_contains($modPrompt, '禁止自动执行'));

$curPrompt = ai_agent_curation_system_prompt();
check_true('策展提示词含 theme', str_contains($curPrompt, 'theme'));
check_true('策展提示词含 plan', str_contains($curPrompt, 'plan'));
check_true('策展提示词声明禁止写库', str_contains($curPrompt, '禁止自动执行'));

/* ================================================================== */
l('[9] 源码契约扫描');
/* ================================================================== */
$src = (string)file_get_contents(__DIR__ . '/../api/ai_agent_lib.php');

// 9.1 SSE 事件白名单：只允许 meta/thinking/tool_call/delta/error/done
$whitelist = ['meta', 'thinking', 'tool_call', 'delta', 'error', 'done'];
preg_match_all("/ai_agent_emit\(\s*'([a-z_]+)'/", $src, $m);
$emitted = array_values(array_unique($m[1] ?? []));
sort($emitted);
$illegal = array_values(array_diff($emitted, $whitelist));
check_true('SSE 事件全部在冻结白名单内', $illegal === [], '出现非法事件: ' . implode(',', $illegal));
check_true('发射的事件非空', count($emitted) > 0, implode(',', $emitted));

// 9.2 无自动写库：源码不得出现写库 SQL 动词
$hasWrite = (bool)preg_match('/\b(INSERT\s+INTO|UPDATE\s+\w+\s+SET|DELETE\s+FROM|REPLACE\s+INTO|TRUNCATE\s+TABLE)\b/i', $src);
check_true('源码无写库 SQL（INSERT/UPDATE/DELETE）', !$hasWrite);

// 9.3 Agent 工具与全局 chatbot 工具隔离：不得 require/include ai_tools_lib.php
$requiresChatbotTools = (bool)preg_match('/\b(require|include)(_once)?\b[^;\n]*ai_tools_lib\.php/', $src);
check_true('未 require chatbot 工具库 ai_tools_lib.php', !$requiresChatbotTools);

// 9.4 SSE 收尾契约：流式入口正常返回后必须标记收尾。
//     若缺失，sse_shutdown_guard() 会在成功 done 之后误判未收尾，
//     在流尾部补发一对 error(server_error) + done(ok:false)，造成契约漂移。
check_true('源码调用 sse_mark_closed() 收尾', str_contains($src, 'sse_mark_closed()'));
foreach (['ai_agent_stream_moderation', 'ai_agent_stream_curation'] as $streamFn) {
    $fnPos = strpos($src, 'function ' . $streamFn . '(');
    $fnSeg = $fnPos !== false ? substr($src, $fnPos, 900) : '';
    check_true($streamFn . ' 正常返回后标记收尾', str_contains($fnSeg, 'sse_mark_closed()'));
}

/* ================================================================== */
l('[10] 管理端点契约扫描（api/admin/ai_agent.php）');
/* ================================================================== */
$epPath = __DIR__ . '/../api/admin/ai_agent.php';
check_true('管理端点文件存在', is_file($epPath));

$epCode = is_file($epPath) ? code_without_comments((string)file_get_contents($epPath)) : '';

// 10.1 依赖：必须 require Agent 库（不得 require 客服工具库）
check_true('端点 require ai_agent_lib.php', str_contains($epCode, 'ai_agent_lib.php'));
check_true('端点未 require ai_tools_lib.php', !str_contains($epCode, 'ai_tools_lib.php'));

// 10.2 守卫齐全
foreach (['sse_boot()', 'sse_require_admin(true)', 'sse_verify_csrf()', 'session_write_close()'] as $needle) {
    check_true('端点包含 ' . $needle, str_contains($epCode, $needle));
}
check_true("端点限流动作名为 'ai_agent'", str_contains($epCode, "sse_ratelimit_guard('ai_agent'"));

// 10.3 守卫顺序：sse_boot < sse_require_admin < sse_verify_csrf < session_write_close
$pBoot  = strpos($epCode, 'sse_boot()');
$pAdm   = strpos($epCode, 'sse_require_admin(true)');
$pCsrf  = strpos($epCode, 'sse_verify_csrf()');
$pClose = strpos($epCode, 'session_write_close()');
check_true('守卫顺序 boot→admin→csrf→close',
    $pBoot !== false && $pAdm !== false && $pCsrf !== false && $pClose !== false
    && $pBoot < $pAdm && $pAdm < $pCsrf && $pCsrf < $pClose);

// 10.4 事件流端点不得用 JSON 输出函数（会把 JSON 拼进事件流，症状=一直转圈）
$hasJsonOut = (bool)preg_match('/\b(json_out|json_error|json_success)\s*\(/', $epCode);
check_true('端点无 JSON 输出函数（仅 sse_* 帧）', !$hasJsonOut);

// 10.5 分发：审核与策展两个动作均调用库内流式入口
check_true('端点调用 ai_agent_stream_moderation', str_contains($epCode, 'ai_agent_stream_moderation('));
check_true('端点调用 ai_agent_stream_curation', str_contains($epCode, 'ai_agent_stream_curation('));
check_true("端点按 action 分发（moderation/curation）",
    str_contains($epCode, "'moderation'") && str_contains($epCode, "'curation'"));

// 10.6 模块门禁：config.php 把 ai_agent.php 映射到 review 模块
$cfg = (string)file_get_contents(__DIR__ . '/../api/config.php');
check_true('config.php 将 ai_agent.php 映射到 review 模块',
    (bool)preg_match("/'ai_agent\.php'\s*=>\s*'review'/", $cfg));

/* ---- 10.7 观察者只读放行（2026-10-15）----
   背景：评审专用测试账号用 observer 角色，方案要求「可投稿 + 后台只读 + 可体验策展 Agent」
   三者同时成立。观察者此前被 admin_gate() 一律拒绝，于是前端「Agent 审核」按钮可见却点不动。
   放行必须是**显式**的、且只对本端点生效，因此这里锁四件事：
     ① 本端点显式传 true；② 放行前提（库内无写语句）成立；③ 相邻端点没被顺手放开；
     ④ config.php 对观察者默认仍是 403（默认拒绝的语义没被改掉）。 ---- */
check_true('端点显式放行观察者只读（sse_require_admin(true)）',
    str_contains($epCode, 'sse_require_admin(true)'));

$libCode = code_without_comments((string)file_get_contents(__DIR__ . '/../api/ai_agent_lib.php'));
check_true('放行前提：Agent 库里确无写语句（无 INSERT/UPDATE/DELETE）',
    !preg_match('/\b(INSERT\s+INTO|UPDATE\s+\w+\s+SET|DELETE\s+FROM)\b/i', $libCode));

$writerCode = code_without_comments((string)file_get_contents(__DIR__ . '/../api/admin/ai_writer.php'));
check_true('相邻端点 ai_writer.php 未放行观察者（只开 Agent 这一口）',
    !str_contains($writerCode, 'sse_require_admin(true)'));

check_true('config.php：admin_gate 支持调用点声明（$allowObserverReadonly）',
    (bool)preg_match('/function\s+admin_gate\s*\(\s*bool\s+\$allowObserverReadonly/', $cfg));
check_true('config.php：观察者默认仍被拒绝（未被改成默认放行）',
    str_contains($cfg, '观察者无该操作权限'));

/* ================================================================== */
hr();
l(sprintf('通过 %d 项，失败 %d 项', Result::$pass, Result::$fail));
if (Result::$fail > 0) {
    l('失败项：' . implode(' / ', Result::$failed));
    hr();
    exit(1);
}
l('W5 Agent 循环库自测全部通过');
hr();
exit(0);
