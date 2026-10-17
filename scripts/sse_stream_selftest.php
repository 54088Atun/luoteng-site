<?php
/**
 * P0-17 · 流式端点自测（SSE 契约不变量 + 前置校验「SSE 化」）
 *
 * 为什么需要这个脚本：
 *   P0-17 把流式从「仅客服」扩到「客服 + 文案助手 + 写签解签」，抽出了 api/sse_stream_lib.php。
 *   抽共享基建的好处是「一处修、处处对」，代价是**改坏的失败方式全是静默的**：
 *     1. 某个端点漏调 sse_boot() → config.php 的 JSON 响应头还在，前端解析器直接崩（只报转圈）；
 *     2. 前置校验顺手写了 json_out()/json_error() → 一截 JSON 拼进流尾部当坏帧丢掉（症状同上，极难查）；
 *     3. 限流写了 ratelimit() 而不是 sse_ratelimit_guard() → 超限时吐出 JSON 而非 error 帧；
 *     4. 为了「顺手」新增了 SSE 事件名 → W2 冻结契约漂移，前端解析器不认，静默丢帧；
 *     5. 超时护栏仍沿用「短 JSON 时代」的 10 秒 → 流式下会在一句话说到一半时切断连接。
 *   以上任意一条，PHP 都不报错、lint 也过，只有真实用户会看到。故把它们固化为断言。
 *
 * 本脚本只做**静态源码检查 + 纯函数调用**，不连库、不发网络、不起服务。
 *
 * 用法：
 *   php scripts/sse_stream_selftest.php
 *   php scripts/sse_stream_selftest.php --verbose
 *
 * 退出码：0 = 全部通过；1 = 有失败项。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

// 只定义常量与函数，require 本身无副作用（不会 boot、不会输出）
require_once __DIR__ . '/../api/sse_stream_lib.php';

$ROOT    = dirname(__DIR__);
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

/** 取 needle 在 haystack 中的字节位置；-1 表示不存在（注意：不可命名为 pos()，PHP 已有同名内置函数） */
function src_pos(string $haystack, string $needle): int {
    $p = strpos($haystack, $needle);
    return $p === false ? -1 : $p;
}

/** 断言 needle 出现且位置严格落在 (after, before) 之间；锚点自身必须先被找到，否则断言视为失败 */
function check_between(string $name, string $hay, string $needle, string $after = '', string $before = ''): void {
    $p  = src_pos($hay, $needle);
    $pa = $after  === '' ? -1 : src_pos($hay, $after);
    $pb = $before === '' ? -1 : src_pos($hay, $before);

    if ($p < 0)  { check_true($name, false, "未找到: {$needle}"); return; }
    if ($after !== ''  && $pa < 0) { check_true($name, false, "后锚点缺失: {$after}"); return; }
    if ($before !== '' && $pb < 0) { check_true($name, false, "前锚点缺失: {$before}"); return; }
    if ($after !== ''  && $pa >= $p) { check_true($name, false, "“{$needle}”未出现在“{$after}”之后"); return; }
    if ($before !== '' && $p >= $pb) { check_true($name, false, "“{$needle}”未出现在“{$before}”之前"); return; }
    check_true($name, true);
}

/**
 * 去掉 PHP 注释后再做「不得出现 json_out()」这类检查。
 * 原因：本文件的注释里**刻意**写了 json_out() 来解释为什么不能用它，
 * 若直接 str_contains，注释会把断言判成失败（反过来，也不能靠注释误判通过）。
 */
function strip_php_comments(string $src): string {
    $out = '';
    foreach (@token_get_all($src) as $t) {
        if (is_array($t)) {
            if ($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT) continue;
            $out .= $t[1];
            continue;
        }
        $out .= $t;
    }
    return $out;
}

/** JS/Vue 粗粒度去注释（保留 `://` 之前的 `//`，避免砍掉 URL 所在行的后半句） */
function strip_js_comments(string $src): string {
    $src = (string)preg_replace('#/\*.*?\*/#s', '', $src);
    return (string)preg_replace('#(?<!:)//[^\n]*#', '', $src);
}

/**
 * 取 .vue 里的 script 区块。
 * 原因：模板/样式里的注释起止符并不是 JS 注释语法，直接对整文件做剥离会被成对误配
 * （模板文本里一个注释起止符与几百行后的收尾符配成一条「注释」），把 script 段落整块吞掉，
 * 于是后面所有 str_contains 断言都会莫名失败。只取 script 区块即可根除这类误伤。
 */
function sfc_script_block(string $src): string {
    $start = strpos($src, '<script');
    if ($start === false) return $src;
    $gt = strpos($src, '>', $start);
    if ($gt === false) return $src;
    $end = strpos($src, '</script>', $gt);
    return $end === false ? substr($src, $gt + 1) : substr($src, $gt + 1, $end - $gt - 1);
}

/**
 * 取出 done 帧的整个调用原文（sse_send 的第一个参数为 done）；找不到返回空串。
 * 不能用「非右方括号」式的字符类：数组里常出现 $round 的下标写法，
 * 里面的右方括号会让匹配提前失败，负向断言因此恒真（等于空跑）。
 * 这里用「直到右方括号紧跟右圆括号才收尾」的写法，可安全跨越嵌套下标。
 */
function done_frame_args(string $code): string {
    $re = '/sse_send\(\s*\'done\'\s*,\s*\[(?:(?!\]\s*\))[\s\S])*?\]\s*\)/';
    return preg_match($re, $code, $m) === 1 ? $m[0] : '';
}

/** 取源码中作为字面量传给某发送函数的事件名集合（去重后排序） */
function literal_events(string $code, string $fn): array {
    preg_match_all('/' . preg_quote($fn, '/') . '\(\s*\'([a-z_]+)\'/', $code, $m);
    $set = array_values(array_unique($m[1] ?? []));
    sort($set);
    return $set;
}

/* ---------- 载入待检查的源文件 ---------- */

$F_LIB     = $ROOT . '/api/sse_stream_lib.php';
$F_PROXY   = $ROOT . '/api/ai-proxy.php';
$F_WRITER  = $ROOT . '/api/admin/ai_writer.php';
$F_CHAT    = $ROOT . '/api/chatbot_stream.php';
$F_TOOLS   = $ROOT . '/api/ai_tools_lib.php';
$F_USEAI   = $ROOT . '/frontend/src/composables/useAi.js';
$F_BAR     = $ROOT . '/frontend/src/components/admin/AiWriterBar.vue';
$F_ARTVIEW = $ROOT . '/frontend/src/views/admin/AdminArtworksView.vue';
// P0-17 续：6 个前台视图经 useAi().ask() 消费 SSE（传输层已流式），
// 但「逐字渲染」要求各自挂 onDelta —— 只改传输层不挂 onDelta 仍是「转圈→一次性出全文」
$F_FORTUNE = $ROOT . '/frontend/src/views/FortuneView.vue';
$F_LUCK    = $ROOT . '/frontend/src/views/LuckMeterView.vue';
$F_COUNT   = $ROOT . '/frontend/src/views/MahjongCountdownView.vue';
$F_RAIN    = $ROOT . '/frontend/src/views/RainView.vue';
$F_SECRET  = $ROOT . '/frontend/src/views/SecretView.vue';
// P0-32：回答里的链接化（AiStreamText / AiSourceList）+ 拟态宠物球（ChatBot）
// + 让链接「按实际出现」的提示词指引
$F_STREAM  = $ROOT . '/frontend/src/components/AiStreamText.vue';
$F_SOURCE  = $ROOT . '/frontend/src/components/AiSourceList.vue';
$F_CHATBOT = $ROOT . '/frontend/src/components/ChatBot.vue';
$F_PROMPT  = $ROOT . '/api/chatbot_prompt_lib.php';
// 拟态 token 定义处（明暗两套都在这里，需断言两者不同）
$F_STYLES  = $ROOT . '/frontend/src/styles/main.css';

foreach ([$F_LIB, $F_PROXY, $F_WRITER, $F_CHAT, $F_TOOLS, $F_USEAI, $F_BAR, $F_ARTVIEW,
          $F_FORTUNE, $F_LUCK, $F_COUNT, $F_RAIN, $F_SECRET,
          $F_STREAM, $F_SOURCE, $F_CHATBOT, $F_PROMPT, $F_STYLES] as $f) {
    if (!is_file($f)) { l('缺少源文件: ' . $f); exit(1); }
}

$srcLib     = (string)file_get_contents($F_LIB);
$srcProxy   = (string)file_get_contents($F_PROXY);
$srcWriter  = (string)file_get_contents($F_WRITER);
$srcChat    = (string)file_get_contents($F_CHAT);
$srcTools   = (string)file_get_contents($F_TOOLS);
$srcUseAi   = (string)file_get_contents($F_USEAI);
$srcBar     = (string)file_get_contents($F_BAR);
$srcArtView = (string)file_get_contents($F_ARTVIEW);
$srcFortune = (string)file_get_contents($F_FORTUNE);
$srcLuck    = (string)file_get_contents($F_LUCK);
$srcCount   = (string)file_get_contents($F_COUNT);
$srcRain    = (string)file_get_contents($F_RAIN);
$srcSecret  = (string)file_get_contents($F_SECRET);
$srcStream  = (string)file_get_contents($F_STREAM);
$srcSource  = (string)file_get_contents($F_SOURCE);
$srcChatbot = (string)file_get_contents($F_CHATBOT);
$srcPrompt  = (string)file_get_contents($F_PROMPT);
$srcStyles  = (string)file_get_contents($F_STYLES);

$codeProxy  = strip_php_comments($srcProxy);
$codeWriter = strip_php_comments($srcWriter);
$codeLib    = strip_php_comments($srcLib);

$ALLOWED = ['meta', 'thinking', 'tool_call', 'delta', 'error', 'done'];

hr();
l('P0-17 流式端点自测（SSE 契约不变量）');
hr();

/* ================================================================== */
/* 1. 基建契约：事件名白名单恰为 6 个                                  */
/* ================================================================== */

l('[1] 基建契约（sse_stream_lib.php）');

check_true('SSE_STREAM_EVENTS 常量存在', defined('SSE_STREAM_EVENTS'));
check('SSE 事件名数量为 6', count(SSE_STREAM_EVENTS), 6);
check('SSE 事件名集合与顺序符合 W2 冻结契约',
    implode(',', SSE_STREAM_EVENTS), implode(',', $ALLOWED));
check('sse_events() 与常量一致（唯一来源）', sse_events(), SSE_STREAM_EVENTS);

// 白名单是**强制**的：非白名单事件名应被拦截且不产生任何输出
// （这次调用会刻意触发一次 [SSE_EVENT_REJECTED] 日志，临时关掉 error log 以保持输出干净）
ini_set('log_errors', '0');
ob_start();
sse_send('delta_extra', ['text' => '不应出现']);
$leak = (string)ob_get_clean();
ini_restore('log_errors');
check('白名单外的事件名被拦截（零输出）', $leak, '');

// 帧格式本身就是契约：`event: x` + `data: <UTF-8 JSON>` + 空行。
// 用双层缓冲兜住 sse_flush() 的 ob_flush()（内层被刷到外层，故两处都取一次）。
ob_start();
ob_start();
sse_send('delta', ['text' => '你好/世界']);
$capInner = (string)ob_get_clean();
$capOuter = (string)ob_get_clean();
$frame = $capInner . $capOuter;
check_true('帧以 `event: delta` 起头', str_starts_with($frame, "event: delta\n"), $frame === '' ? '(无输出)' : '');
check_true('帧以空行结尾', str_ends_with($frame, "\n\n"));
check_true('帧内 JSON 不转义中文（UTF-8 原样）', str_contains($frame, '"text":"你好/世界"'));

check_true('sse_boot() 覆盖 JSON Content-Type',
    str_contains($codeLib, "header('Content-Type: text/event-stream; charset=utf-8')"));
check_true('sse_boot() 关闭 nginx 缓冲（X-Accel-Buffering: no）',
    str_contains($codeLib, "header('X-Accel-Buffering: no')"));
check_true('sse_boot() 幂等（__sse_stream_booted 守卫）',
    str_contains($codeLib, "\$GLOBALS['__sse_stream_booted']"));
check_true('致命错误守卫只发收尾帧、不发 JSON',
    str_contains($codeLib, 'function sse_shutdown_guard') && !str_contains($codeLib, 'json_error('));
check_true('sse_fail() 固定以 error + done 收尾',
    preg_match('/function sse_fail\(.*?sse_send\(\'error\'.*?sse_send\(\'done\'/s', $codeLib) === 1);
check_true('CSRF 失败码固定为 csrf（前端据此刷新后重试一次）',
    str_contains($codeLib, "sse_fail('csrf'"));
check_true('限流失败走 error 帧而非 json_out（不用 ratelimit()）',
    str_contains($codeLib, "sse_fail('rate_limited'"));
check_true('限流为 peek + hit 原子封装（调用即计数）',
    str_contains($codeLib, 'ratelimit_peek(') && str_contains($codeLib, 'ratelimit_hit('));
check_true('上游调用强制 stream: true', str_contains($codeLib, "\$payload['stream']         = true;"));
check_true('上游调用强制 include_usage（否则 token 统计整段丢失）',
    str_contains($codeLib, "['include_usage' => true]"));
check_true('上游 SSL 校验未被弱化（与既有端点一致）',
    str_contains($codeLib, 'CURLOPT_SSL_VERIFYPEER => true') && str_contains($codeLib, 'CURLOPT_SSL_VERIFYHOST => 2'));
check_true('不转发 reasoning_content（不向访客暴露模型内部推理）',
    !str_contains($codeLib, "sse_send('delta', ['text' => \$delta['reasoning_content']"));

/* ================================================================== */
/* 2. ai-proxy.php：事件名子集 + 前置校验「SSE 化」                     */
/* ================================================================== */

l('[2] api/ai-proxy.php');

check_true('已 require sse_stream_lib.php', str_contains($codeProxy, "require_once __DIR__ . '/sse_stream_lib.php'"));
check_true('调用 sse_boot()', str_contains($codeProxy, 'sse_boot();'));

check('只发白名单内的 3 种事件（meta/delta/done）',
    implode(',', literal_events($codeProxy, 'sse_send')), 'delta,done,meta');
check_true('未使用 thinking / tool_call（无工具、无多轮）',
    !str_contains($codeProxy, "sse_send('thinking'") && !str_contains($codeProxy, "sse_send('tool_call'"));

check_true('前置校验改走 sse_require_login()', str_contains($codeProxy, 'sse_require_login()'));
check_true('限流改走 sse_ratelimit_guard()', str_contains($codeProxy, "sse_ratelimit_guard('ai_proxy_u'"));
check_true('错误收尾改走 sse_fail()', str_contains($codeProxy, 'sse_fail('));
check_true('收尾标记 sse_mark_closed()', str_contains($codeProxy, 'sse_mark_closed();'));

// 关键：任何一个 json_*/ratelimit/require_* 直接调用都会往流尾部塞 JSON 或提前 exit
foreach ([
    'json_out('      => '会 echo JSON 并 exit',
    'json_error('    => '会 echo JSON 并 exit',
    'json_success('  => '会 echo JSON 并 exit',
    'ratelimit('     => '超限时输出 JSON 体',
    'require_login(' => '失败时输出 JSON',
    'require_admin(' => '失败时输出 JSON',
    'verify_csrf('   => '失败时输出 JSON',
] as $needle => $why) {
    check_true("未直接调用 {$needle}（{$why}）",
        preg_match('/(?<![\w\\\\])' . preg_quote($needle, '/') . '/', $codeProxy) !== 1);
}

check_between('sse_boot() 最先执行', $codeProxy, 'sse_boot();', '', 'if (!sse_require_login())');
check_between('登录校验在 session_write_close() 之前',
    $codeProxy, 'if (!sse_require_login())', 'sse_boot();', 'session_write_close();');
check_between('限流位置不变：入参校验之后、读密钥之前',
    $codeProxy, "sse_ratelimit_guard('ai_proxy_u'", 'if (empty($prompt))', '$keysFile =');
check_between('上游调用在限流之后',
    $codeProxy, 'sse_upstream_round($keys[$provider]', "sse_ratelimit_guard('ai_proxy_u'");

check_true('超时护栏设 30 秒下限（流式须覆盖整段生成）',
    str_contains($codeProxy, 'if ($timeout < 30) $timeout = 30;'));

// done 帧不带 text：正文只能靠 delta 累积（前端不得依赖一次性回填）
$proxyDone = done_frame_args($codeProxy);
check_true('定位到 ai-proxy 的 done 帧（否则下面的断言会空跑）', $proxyDone !== '');
check_true('done 帧不带完整 text（前端只能累积 delta）',
    $proxyDone !== '' && !str_contains($proxyDone, "'text'"));

// 既有能力不得回归
check_true('P2-4 缓存命中仍以 meta+delta+done 下发',
    str_contains($codeProxy, "sse_send('meta', ['cached' => true, 'scene' => \$scene])")
    && str_contains($codeProxy, "sse_send('delta', ['text' => \$cached])"));
check_true('P0-2 用量两路（成功 / 缓存命中）仍记账', substr_count($codeProxy, 'ai_proxy_record(') >= 5);
check_true('错误经 ai_usage_err_code() 归类，不外泄原始报错',
    str_contains($codeProxy, 'ai_usage_err_code($errMsg)')
    && str_contains($codeProxy, "sse_fail('upstream_error', 'AI 服务暂时不可用，请稍后重试')"));
check_true('访客断开不记成功、不发收尾帧',
    str_contains($codeProxy, "if (!empty(\$round['aborted']))"));
check_true('token 口径复用 sse_usage_tokens()', str_contains($codeProxy, 'sse_usage_tokens($usage)'));

/* ================================================================== */
/* 3. api/admin/ai_writer.php：事件名子集 + CSRF + done.text            */
/* ================================================================== */

l('[3] api/admin/ai_writer.php');

check_true('已 require sse_stream_lib.php', str_contains($codeWriter, "require_once __DIR__ . '/../sse_stream_lib.php'"));
check_true('调用 sse_boot()', str_contains($codeWriter, 'sse_boot();'));

// ai_writer 不自己发 delta：正文由共享库 sse_upstream_round() 逐片下发（一处实现、处处一致），
// 端点自身只负责 done 收尾。故这里断言「直发事件 ⊆ {delta,done}」，并单独锁住 delta 的来源，
// 而不是要求端点源码里同时出现两个字面量（那会把「复用共享库」误判成缺陷）。
$writerEvents = literal_events($codeWriter, 'sse_send');
check('ai_writer 直发的事件名 ⊆ {delta,done}（未新增 meta/thinking/tool_call）',
    implode(',', array_diff($writerEvents, ['delta', 'done'])), '');
check_true('ai_writer 自带 done 收尾，且正文 delta 由共享库统一发出',
    in_array('done', $writerEvents, true)
    && str_contains($codeWriter, 'sse_upstream_round(')
    && str_contains($codeLib, "sse_send('delta'"));

check_true('前置校验改走 sse_require_admin()', str_contains($codeWriter, 'sse_require_admin()'));
check_true('CSRF 改走 sse_verify_csrf()', str_contains($codeWriter, 'sse_verify_csrf()'));
check_true('限流改走 sse_ratelimit_guard()', str_contains($codeWriter, "sse_ratelimit_guard('ai_writer'"));
check_true('错误收尾改走 sse_fail()', str_contains($codeWriter, 'sse_fail('));
check_true('收尾标记 sse_mark_closed()', str_contains($codeWriter, 'sse_mark_closed();'));

foreach ([
    'json_out('      => '会 echo JSON 并 exit',
    'json_error('    => '会 echo JSON 并 exit',
    'json_success('  => '会 echo JSON 并 exit',
    'ratelimit('     => '超限时输出 JSON 体',
    'require_admin(' => '失败时输出 JSON',
    'verify_csrf('   => '失败时输出 JSON',
] as $needle => $why) {
    check_true("未直接调用 {$needle}（{$why}）",
        preg_match('/(?<![\w\\\\])' . preg_quote($needle, '/') . '/', $codeWriter) !== 1);
}

check_between('sse_boot() 最先执行', $codeWriter, 'sse_boot();', '', 'if (!sse_require_admin())');
check_between('管理员校验在 CSRF 之前（顺序与原实现一致）',
    $codeWriter, 'if (!sse_require_admin())', 'sse_boot();', 'if (!sse_verify_csrf())');
check_between('CSRF 在限流之前',
    $codeWriter, 'if (!sse_verify_csrf())', 'if (!sse_require_admin())', "sse_ratelimit_guard('ai_writer'");
check_between('限流位置不变：鉴权之后、入参校验之前',
    $codeWriter, "sse_ratelimit_guard('ai_writer'", 'if (!sse_verify_csrf())', '$body = get_post();');
// P0-1：ai_writer 已接入多供应商候选链，调用点改为 $keys[$prov]；
// 只要仍在限流之后、仍走 sse_upstream_round()，路由语义不变。
check_between('上游调用在限流之后',
    $codeWriter, 'sse_upstream_round($keys[$prov]', "sse_ratelimit_guard('ai_writer'");

check_true('超时护栏设 30 秒下限（文案类任务更长）',
    str_contains($codeWriter, 'if ($timeout < 30) $timeout = 30;'));

$writerDone = done_frame_args($codeWriter);
check_true('定位到 ai_writer 的 done 帧（否则下面的断言会空跑）', $writerDone !== '');
check_true('done 帧带完整 text（前端可直接采用，无需拼增量）',
    $writerDone !== '' && str_contains($writerDone, "'text'") && str_contains($writerDone, '$reply'));

// 既有能力不得回归
check_true('6 个 action 白名单仍在', substr_count($codeWriter, "'polish'") >= 1 && str_contains($codeWriter, "'extract_tags'"));
check_true('文案长度上限 2000 字仍在', str_contains($codeWriter, "mb_strlen(\$text, 'UTF-8') > 2000"));
check_true('P0-2 用量记录仍在（含失败分支）', substr_count($codeWriter, 'ai_usage_record(') >= 3);
check_true('token 口径复用 sse_usage_tokens()', str_contains($codeWriter, 'sse_usage_tokens($round[\'usage\']'));
check_true('后台操作留痕 admin_log 仍在', str_contains($codeWriter, "admin_log('ai_writer'"));
check_true('管理员断开不记成功、不发收尾帧',
    str_contains($codeWriter, "if (!empty(\$round['aborted']))"));

/* ================================================================== */
/* 4. 契约冻结：全 api/ 目录无新增事件名；chatbot_stream.php 未被改写   */
/* ================================================================== */

l('[4] 契约冻结（W2 不变式）');

$scanned = [];
foreach (array_merge(glob($ROOT . '/api/*.php') ?: [], glob($ROOT . '/api/admin/*.php') ?: []) as $f) {
    $code = strip_php_comments((string)file_get_contents($f));
    foreach (array_merge(literal_events($code, 'sse_send'), literal_events($code, 'chat_stream_send')) as $ev) {
        $scanned[$ev] = basename($f);
    }
}
$extra = array_diff(array_keys($scanned), $ALLOWED);
check('整个 api/ 目录使用的事件名都在白名单内', implode(',', $extra), '');
check_true('全站仍在用的事件名集合非空（扫描确实生效）', $scanned !== [], '发现 ' . count($scanned) . ' 个');

// chatbot_stream.php 是 W2 冻结的契约参考实现，本文件刻意不重构它
check_true('chatbot_stream.php 未被迁移到 sse_stream_lib（仍自带 chat_stream_*）',
    !str_contains($srcChat, 'sse_stream_lib') && str_contains($srcChat, 'function chat_stream_send'));
check_true('chatbot_stream.php 仍直接发送帧（未被静默停用）',
    substr_count($srcChat, 'chat_stream_send(') >= 10);

/* ================================================================== */
/* 5. 工具契约未漂移：仍是冻结的 5 个                                  */
/* ================================================================== */

l('[5] 工具契约（W2 冻结 5 工具）');

preg_match_all('/\'name\'\s*=>\s*\'([a-z_]+)\'/', $srcTools, $mNames);
$toolNames = array_values(array_unique($mNames[1] ?? []));
sort($toolNames);
$expectedTools = ['check_mahjong_room_status', 'get_announcements', 'get_artwork_detail', 'list_rankings', 'search_artworks'];

check('工具名字面量恰为冻结的 5 个', implode(',', $toolNames), implode(',', $expectedTools));
check_true('未新增 rag_search 工具（RAG 走服务端注入，不加工具）',
    !str_contains($srcTools, "'rag_search'")
    && !str_contains($codeProxy, "'rag_search'") && !str_contains($codeWriter, "'rag_search'"));

/* ================================================================== */
/* 6. 前端消费方：流式客户端已接线、旧 JSON 路径已移除                  */
/* ================================================================== */

l('[6] 前端消费方');

check_true('useAi.js 提供通用流式客户端 streamAiRequest(path, body, opts)',
    (bool)preg_match('/export\s+function\s+streamAiRequest\s*\(\s*path\s*,\s*body\s*,\s*opts/', $srcUseAi));
check_true('useAi.js 对外导出 streamAiRequest', str_contains($srcUseAi, 'return { ask, streamChat, streamAiRequest }'));
check_true('ask() 走 /ai-proxy.php 的 SSE', str_contains($srcUseAi, "'/ai-proxy.php'"));
check_true('流式客户端支持中断（promise 挂 .cancel）', str_contains($srcUseAi, '.cancel'));

// 只取 <script> 区块再剥注释：模板/样式里的 `/*`、`//` 不是 JS 注释，整文件剥离会误吞 script 段落
$codeBar     = strip_js_comments(sfc_script_block($srcBar));
$codeArtView = strip_js_comments(sfc_script_block($srcArtView));

check_true('AiWriterBar.vue 改用 streamAiRequest',
    str_contains($codeBar, "import { streamAiRequest } from '@/composables/useAi.js'")
    && str_contains($codeBar, "streamAiRequest(") && str_contains($codeBar, "'/admin/ai_writer.php'"));
check_true('AiWriterBar.vue 已不再使用 useApi（会把流当 JSON 解析）',
    !preg_match('/\buseApi\b/', $codeBar));

check_true('AdminArtworksView.vue 改用 streamAiRequest',
    str_contains($codeArtView, "import { streamAiRequest } from '@/composables/useAi.js'")
    && str_contains($codeArtView, "streamAiRequest('/admin/ai_writer.php'"));
check_true('AdminArtworksView.vue 已不再使用 useApi / aiPost',
    !preg_match('/\buseApi\b/', $codeArtView) && !preg_match('/\baiPost\b/', $codeArtView));

// P0-17 续：前台视图的「逐字渲染」接线（传输层流式已在 [4] 覆盖，这里只查渲染侧）
$viewsOnDelta = [
    'FortuneView（写签/解签）'      => $srcFortune,
    'LuckMeterView（牌运）'        => $srcLuck,
    'MahjongCountdownView（祝福）' => $srcCount,
    'RainView（听雨）'             => $srcRain,
    'SecretView（隐藏页）'         => $srcSecret,
];
foreach ($viewsOnDelta as $label => $srcView) {
    $codeView = strip_js_comments(sfc_script_block($srcView));
    check_true($label . ' 已挂 onDelta（逐字渲染）',
        (bool)preg_match('/onDelta\s*:\s*\(d\)\s*=>/', $codeView));
    // 仍以 done 帧文本兜底：onDelta 只是过程，收尾须对齐最终文本
    check_true($label . ' 收尾仍以返回值赋最终文本', str_contains($codeView, '.value = res.text')
        || str_contains($codeView, '.value = r.text'));
}
// RainView 有场景切换会清空文本，onDelta 必须带 seq 守卫，否则旧流的增量会串写进新请求
check_true('RainView onDelta 带 seq 守卫（防切场景串写）',
    (bool)preg_match('/onDelta\s*:\s*\(d\)\s*=>\s*\{[^}]*seq\s*!==\s*aiSeq/s',
        strip_js_comments(sfc_script_block($srcRain))));

/* ================================================================== */
/* P0-32 回答里的链接化 + 拟态宠物球                                    */
/* ================================================================== */

$codeStream  = strip_js_comments(sfc_script_block($srcStream));
$codeChatbot = strip_js_comments(sfc_script_block($srcChatbot));

// 链接化安全口径：靠模板插值渲染，绝不把模型输出拼进 HTML。
// 注意断言的是「指令用法」（v-html=），而不是字符串是否出现 ——
// 文件里的说明注释本身就会写到 v-html 这个词。
check_true('AiStreamText 未使用 v-html（链接化不做 HTML 拼接）',
    !preg_match('/\bv-html\s*=/', $srcStream));
check_true('AiStreamText 站内路径走 router-link（SPA 内跳，不整页重载）',
    str_contains($srcStream, ':to="seg.href"'));
check_true('AiStreamText 外链新标签打开且带 noopener noreferrer',
    str_contains($srcStream, 'target="_blank"') && str_contains($srcStream, 'rel="noopener noreferrer"'));
check_true('AiStreamText 站内路径过白名单（编造的路径不会变成可点链接）',
    str_contains($codeStream, 'INTERNAL_PATHS') && str_contains($codeStream, 'isInternalPath'));
// 半截 URL 会随 token 逐个补全，生成中链接化会让文字反复重排（闪一下）
check_true('AiStreamText 生成中按纯文本渲染（不闪）',
    (bool)preg_match("/streaming\s*\?\s*\[\{\s*kind:\s*'text'/s", $codeStream));

// 来源列表：此前一律用 <a href>，点「依据」会整页重载
check_true('AiSourceList 站内来源走 router-link', str_contains($srcSource, ':to="s.href"'));

// 拟态宠物球
$petStates = ['idle', 'think', 'speak', 'happy', 'confused', 'error', 'surprised', 'sleepy'];
preg_match('/type\s+PetState\s*=([^;]+);/s', $codeChatbot, $mStates);
$stateDecl = $mStates[1] ?? '';
$missingStates = array_values(array_filter($petStates, fn($s) => !str_contains($stateDecl, "'{$s}'")));
check_true('ChatBot 表情状态类型声明含全部 8 态', $stateDecl !== '' && $missingStates === [],
    '缺少: ' . implode(',', $missingStates));
// 每个名字都要在 CSS 里真的有对应规则，否则是「声明了但没接线」的空表情
foreach ($petStates as $petSt) {
    check_true("ChatBot 有 .is-{$petSt} 状态规则（表情真的接线了）", str_contains($srcChatbot, "is-{$petSt}"));
}
// 优先级顺序是有语义的，不能随手调换：
//   1. busy 早于 error —— 否则出一次错之后，后续每次提问的整个等待过程都卡在「出错」脸；
//   2. error 早于 happy —— 失败结束时 happyOn 也会置位，靠优先级把「开心」压下去。
$pBusy  = strpos($codeChatbot, 'if (busy.value) return streamingText.value');
$pErr   = strpos($codeChatbot, "if (ans && ans.failed) return 'error'");
$pConf  = strpos($codeChatbot, "ans.fallback && !ans.streaming");
$pHappy = strpos($codeChatbot, 'if (happyOn.value)');
check_true('ChatBot 表情优先级：busy 早于 error（否则报错后看不到思考中）',
    $pBusy !== false && $pErr !== false && $pBusy < $pErr);
check_true('ChatBot 表情优先级：error 早于 happy（否则刚报错还在笑）',
    $pErr !== false && $pHappy !== false && $pErr < $pHappy);
check_true('ChatBot 表情优先级：confused 早于 happy（兜底时不该庆祝）',
    $pConf !== false && $pHappy !== false && $pConf < $pHappy);
check_true('ChatBot 表情随 busy 联动', str_contains($codeChatbot, 'watch(busy,'));
check_true('ChatBot 打盹由 pokePet 定时驱动（会被交互重置）',
    str_contains($codeChatbot, 'function pokePet') && str_contains($codeChatbot, 'SLEEPY_MS'));
// 困惑 / 出错 / 惊讶都读真实信号：FAQ 兜底 flag、failed、输入框草稿
check_true('ChatBot 用显式 fallback 标记驱动「困惑」（不看 ai=false，欢迎语也是它）',
    str_contains($codeChatbot, 'bot.fallback = done.fallback === true'));
check_true('ChatBot 拖动能力保留（位置记忆 + 拖动阈值）',
    str_contains($codeChatbot, 'FAB_STORAGE_KEY') && str_contains($codeChatbot, 'DRAG_THRESHOLD'));
check_true('ChatBot 已移除旧圆形悬浮球（.chat-fab 样式）',
    !preg_match('/\.chat-fab\b/', $srcChatbot));
// 一个元素只能有一个 transform：探头 / 眼珠 / 眨眼 / 状态动效必须各占一层，
// 合并任意两层都会互相覆盖（症状是「某个状态下的动效静默失效」，很难查）
foreach (['pet__lean', 'pet__mood', 'pet__form', 'pet__look', 'pet__gaze', 'pet__blink'] as $fnLayer) {
    check_true('ChatBot 动效分层存在：' . $fnLayer, str_contains($srcChatbot, $fnLayer));
}
check_true('ChatBot 拟态阴影走全站 token（明暗两套）',
    str_contains($srcChatbot, 'var(--neu-light)') && str_contains($srcChatbot, 'var(--neu-dark)'));
// 暗色是站点默认主题，而 --surface(#1a1815) 与 --bg(#12100e) 明度极近：
// 球体填充若照搬 --surface，宠物在默认主题下几乎看不出轮廓。
// 这里锁住「球体填充另有一套、且明暗取值必须不同」。
check_true('ChatBot 球体填充走专属 token --neu-surface', str_contains($srcChatbot, 'var(--neu-surface)'));
preg_match('/:root\s*\{[^}]*?--neu-surface:\s*([^;]+);/s', $srcStyles, $mLight);
preg_match('/\[data-theme="dark"\]\s*\{[^}]*?--neu-surface:\s*([^;]+);/s', $srcStyles, $mDark);
$neuLight = trim($mLight[1] ?? '');
$neuDark  = trim($mDark[1] ?? '');
check_true('主样式中 --neu-surface 明暗两套都已定义', $neuLight !== '' && $neuDark !== '');
check_true('--neu-surface 明暗取值不同（暗色下球体才不会糊在底色里）',
    $neuLight !== '' && $neuDark !== '' && $neuLight !== $neuDark,
    "light={$neuLight} dark={$neuDark}");
// 头像与悬浮球必须是同一个形象：以前头像是一枚麻将牌 emoji，与外面的团子本体对不上。
// 这里断言「头像槽位里第一个子节点就是团子 SVG」，不依赖 emoji 码点。
check_true('ChatBot 头部头像已换成团子 SVG（不再是麻将牌 emoji）',
    (bool)preg_match('/<span class="chat-avatar"[^>]*>\s*<svg class="avatar-pet"/', $srcChatbot));

// 链接要「按实际出现」，靠的是提示词让模型把站内路径写进句子；
// 少了这条，前端 linkify 写得再好也没有东西可链接化。
check_true('提示词已要求写站内路径（否则链接永远不会出现）',
    str_contains($srcPrompt, '系统会自动把它渲染成可点击的链接')
    && str_contains($srcPrompt, '不要自己拼'));

/* ================================================================== */
/* 收尾                                                                */
/* ================================================================== */

hr();
l(sprintf('通过 %d 项，失败 %d 项', Result::$pass, Result::$fail));
if (Result::$failed !== []) {
    l('失败项：');
    foreach (Result::$failed as $name) l('  - ' . $name);
}
l(Result::$fail === 0 ? '流式端点自测全部通过' : '流式端点自测存在失败项，请修复后重跑');
hr();

exit(Result::$fail === 0 ? 0 : 1);
