<?php
/**
 * W2 契约冻结 · 一致性自测（文档冻结段 ↔ 代码实现）
 *
 * 背景（优化方案 §4.3）：
 *   W2 结束时把 SSE 与工具调用契约冻结进 output/API接口文档.md，作为 W3 及后续
 *   （前端联调、审核接入、回归自测）的唯一权威口径。但「文档」与「代码」是两份
 *   独立的产物，任何一边单独改动都会让契约静默漂移 —— 前端照着文档写解析器、
 *   后端悄悄改了帧结构，问题只会在联调时以「一直转圈」的形式暴露，很难定位。
 *
 * 本脚本把两边钉在一起，双向校验：
 *   1. 文档冻结段必须存在、8 个小节齐全、目录锚点指向它；
 *   2. 生成器里的 FROZEN_VERSION 必须等于文档标注的冻结基线短 hash；
 *   3. SSE 事件名：代码 chat_stream_send() 的字面量 ↔ 文档第 3 节表格，双向相等；
 *   4. done 帧字段：代码收尾处的 payload ↔ 文档第 4 节三种形态的字段清单；
 *   5. 错误码：代码里所有静态错误码 ↔ 文档第 5 节表格（逐个覆盖）；
 *   6. 工具清单：ai_tools_definitions() 的工具名 ↔ 文档第 6 节表格，双向相等；
 *   7. dispatch 返回结构：$result 初始化键 ↔ 文档返回结构表，双向相等；
 *   8. 上限常量数值：代码 define() 的值 ↔ 文档中 `常量 = 值` 的写法；
 *   9. 顶部契约注释：两个 api 文件必须保留「改动需同步文档」的显式提示。
 *
 * 为什么用「读源码」而不是 require：
 *   api/chatbot_stream.php 是入口脚本（顶层就会发 header、跑主流程、exit），
 *   require 它等于真的发起一次流式对话；api/ai_tools_lib.php 会 require config.php，
 *   带出 CORS 头与全局兜底等副作用。因此本脚本只做**源码静态断言**，不加载这两个文件，
 *   不连数据库、不发网络请求、不写任何文件。
 *
 * 用法：
 *   php scripts/ai_contract_selftest.php
 *   php scripts/ai_contract_selftest.php --verbose
 *
 * 推荐工作流（改契约时）：
 *   1) 改代码（chatbot_stream.php / ai_tools_lib.php 的契约注释与实现）
 *   2) 改 scripts/gen_api_doc.js 的 frozen 段与 FROZEN_VERSION
 *   3) node scripts/gen_api_doc.js      # 重生成文档，确认冻结段未被覆盖
 *   4) php scripts/ai_contract_selftest.php   # 本脚本：确认两边一致
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

$ROOT     = dirname(__DIR__);
$VERBOSE  = in_array('--verbose', array_slice($argv, 1), true);

$F_DOC    = $ROOT . '/output/API接口文档.md';
$F_STREAM = $ROOT . '/api/chatbot_stream.php';
$F_TOOLS  = $ROOT . '/api/ai_tools_lib.php';
$F_GEN    = $ROOT . '/scripts/gen_api_doc.js';

/* ---------- 断言框架（与 moderation_schema_selftest.php 同款） ---------- */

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
    l("  [FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : ''));
}

/* ---------- 取片段辅助 ---------- */

/** 取 $from 之后、$to 之前的一段（$to 为 '' 表示取到结尾） */
function region(string $src, string $from, string $to = ''): string {
    $p = strpos($src, $from);
    if ($p === false) return '';
    $p += strlen($from);
    if ($to === '') return substr($src, $p);
    $q = strpos($src, $to, $p);
    return $q === false ? substr($src, $p) : substr($src, $p, $q - $p);
}

/** 抽出形如 `'key' => ...` 的键名（保持出现顺序，去重） */
function keys_of(string $block): array {
    preg_match_all("/'([A-Za-z_][A-Za-z0-9_]*)'\s*=>/", $block, $m);
    return array_values(array_unique($m[1]));
}

/** 抽出 Markdown 表格每行**第一个单元格**里被反引号包住的标识符 */
function table_first_cell(string $block): array {
    preg_match_all('/^\|\s*`([A-Za-z_][A-Za-z0-9_]*)`\s*\|/m', $block, $m);
    return array_values(array_unique($m[1]));
}

/**
 * 文档某处是否列出了字段 $key。
 * 冻结段里字段有两种写法：表格用 `key`，行内清单用 `key:值`（如 `ok:true`），
 * 两种都算「列出了」，避免因排版风格差异误报。
 */
function doc_lists_key(string $block, string $key): bool {
    return str_contains($block, "`{$key}`") || str_contains($block, "`{$key}:");
}

/** 从工具定义段里切出单个工具的区块（到下一个工具名标记为止） */
function tool_block(string $defBlock, string $toolName, array $allNames): string {
    $start = strpos($defBlock, "'name'        => '{$toolName}'");
    if ($start === false) return '';
    $next = null;
    foreach ($allNames as $n) {
        $p = strpos($defBlock, "'name'        => '{$n}'", $start + 1);
        if ($p !== false && ($next === null || $p < $next)) $next = $p;
    }
    return $next === null ? substr($defBlock, $start) : substr($defBlock, $start, $next - $start);
}

/** 集合比较：排序后比较，附带缺失/多余明细 */
function same_set(string $name, array $actual, array $expected): void {
    $a = $actual; $e = $expected;
    sort($a); sort($e);
    if ($a === $e) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l("  [ok] {$name}（" . count($e) . ' 项）');
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    $missing = array_values(array_diff($e, $a));   // 文档有、代码没有
    $extra   = array_values(array_diff($a, $e));   // 代码有、文档没写
    l("  [FAIL] {$name}");
    if ($missing) l('         文档有但代码缺失: ' . implode(', ', $missing));
    if ($extra)   l('         代码有但文档未写: ' . implode(', ', $extra));
}

/* ---------- 读文件 ---------- */

l('');
l('W2 契约冻结 · 一致性自测  (PHP ' . PHP_VERSION . ')');
hr();

foreach ([$F_DOC => 'output/API接口文档.md', $F_STREAM => 'api/chatbot_stream.php',
          $F_TOOLS => 'api/ai_tools_lib.php', $F_GEN => 'scripts/gen_api_doc.js'] as $f => $label) {
    if (!is_file($f)) {
        l("文件缺失：{$label}");
        exit(1);
    }
}

$doc    = (string)file_get_contents($F_DOC);
$stream = (string)file_get_contents($F_STREAM);
$tools  = (string)file_get_contents($F_TOOLS);
$gen    = (string)file_get_contents($F_GEN);

/* ============ 1. 文档冻结段可定位、结构齐全 ============ */

l('[1] 文档冻结段定位与结构');

const FROZEN_H = '## AI 流式接口契约（W2 冻结）';

check_true('文档含冻结段标题', str_contains($doc, FROZEN_H));

// 取到下一个同级（## ）标题为止
$frozenStart = strpos($doc, FROZEN_H);
check_true('冻结段标题可定位', $frozenStart !== false);
$frozen = '';
if ($frozenStart !== false) {
    $tail = substr($doc, $frozenStart);
    $next = strpos($tail, "\n## ", 4);
    $frozen = $next === false ? $tail : substr($tail, 0, $next);
}

check_true('冻结段非空', strlen($frozen) > 1000, '实际长度 ' . strlen($frozen));

$subs = [
    '### 1. 端点',
    '### 2. 帧格式',
    '### 3. 事件类型',
    '### 4. 收尾序列与 done 的三种形态',
    '### 5. 错误码',
    '### 6. 工具调用契约',
    '### 7. 前端消费要点',
    '### 8. 契约自测',
];
foreach ($subs as $h) {
    check_true("冻结段含小节 {$h}", str_contains($frozen, $h));
}

check_true('目录含冻结段锚点', str_contains($doc, '(#ai-流式接口契约w2-冻结)'));

/* ============ 2. 冻结基线短 hash：文档 ↔ 生成器 ============ */

l('');
l('[2] 冻结基线短 hash');

$docBase = '';
if (preg_match('/冻结基线：`([0-9a-f]{7,40})`/u', $doc, $m)) $docBase = $m[1];
$genBase = '';
if (preg_match("/FROZEN_VERSION\s*=\s*'([0-9a-f]{7,40})'/", $gen, $m)) $genBase = $m[1];

check_true('文档标注了冻结基线短 hash', $docBase !== '', '未匹配到「冻结基线：`xxxxxxx`」');
check_true('生成器声明了 FROZEN_VERSION', $genBase !== '', '未匹配到 const FROZEN_VERSION');
check('文档基线 = 生成器 FROZEN_VERSION', $docBase, $genBase);

// 生成器必须把 frozen 段真的追加进去（否则重跑就会丢段）
check_true('生成器定义了 frozen 段数组', str_contains($gen, 'const frozen = ['));
check_true('生成器把 frozen 段追加到输出', str_contains($gen, 'for (const line of frozen) lines.push(line);'));

/* ============ 3. SSE 事件名：代码 ↔ 文档，双向相等 ============ */

l('');
l('[3] SSE 事件名（chat_stream_send 字面量 ↔ 文档事件表）');

preg_match_all("/chat_stream_send\(\s*'([a-z_]+)'/", $stream, $m);
$codeEvents = array_values(array_unique($m[1]));
$docEvents  = table_first_cell(region($frozen, '### 3. 事件类型', '保活帧'));

l('    代码事件: ' . implode(', ', $codeEvents));
l('    文档事件: ' . implode(', ', $docEvents));
same_set('事件名集合双向一致', $codeEvents, $docEvents);
check_true('代码事件名数量为 6', count($codeEvents) === 6, '实际 ' . count($codeEvents));

// 保活帧：两边都要有
check_true('代码含保活帧 ": ping"', str_contains($stream, '": ping'));
check_true('文档说明保活帧 ": ping"', str_contains($frozen, ': ping'));

// done 必须是最后一帧：代码里 done 的发送顺序不能出现在任何 chat_stream_send 之后
$lastDone = strrpos(region($stream, '/* ---- 4.7 收尾 ---- */', 'ai_usage_record(['), "chat_stream_send('done'");
check_true('4.7 收尾段以 done 帧结束业务输出', $lastDone !== false);

/* ============ 4. done 帧字段：代码 payload ↔ 文档三种形态 ============ */

l('');
l('[4] done 帧字段（代码收尾 payload ↔ 文档第 4 节）');

// 4.1 正常回答（成功帧）
$seg47 = region($stream, '/* ---- 4.7 收尾 ---- */', 'chat_stream_mark_closed();');
$doneBlock = region($seg47, "chat_stream_send('done', [", ']);');
$doneKeys = keys_of($doneBlock);
$sec4 = region($frozen, '### 4. 收尾序列与 done 的三种形态', '### 5.');

l('    成功帧字段: ' . implode(', ', $doneKeys));
check_true('成功帧字段数量为 11', count($doneKeys) === 11, '实际 ' . count($doneKeys));

$okRow = '';
if (preg_match('/^\| 正常回答 \|.*$/mu', $sec4, $m)) $okRow = $m[0];
check_true('文档含「正常回答」行', $okRow !== '');
foreach ($doneKeys as $k) {
    check_true("文档「正常回答」列出了 {$k}", doc_lists_key($okRow, $k));
}

// 4.2 未配置密钥（降级帧）
$noKeyBlock = region($stream, "if (empty(\$ds['apiKey']) || empty(\$ds['endpoint'])) {", 'exit;');
$noKeyKeys = keys_of(region($noKeyBlock, "chat_stream_send('done', [", ']);'));
$noKeyRow = '';
if (preg_match('/^\| 未配置上游密钥.*$/mu', $sec4, $m)) $noKeyRow = $m[0];
check_true('文档含「未配置上游密钥」行', $noKeyRow !== '');
foreach ($noKeyKeys as $k) {
    check_true("文档「未配置密钥」行列出了 {$k}", doc_lists_key($noKeyRow, $k));
}

// 4.3 失败帧：必须 ok=false + fallback=true
$failBlock = region($stream, 'function chat_stream_fail(', 'chat_stream_mark_closed();');
check_true('失败收尾帧固定 ok=false', str_contains($failBlock, "'ok' => false"));
check_true('失败收尾帧固定 fallback=true', str_contains($failBlock, "'fallback' => true"));

// 4.4 前端消费要点：fallback 语义
check_true('文档 §7 说明 fallback 不挂 AI 标记', str_contains($frozen, 'done.fallback === true'));

/* ============ 5. 错误码：代码静态码 ↔ 文档第 5 节 ============ */

l('');
l('[5] 错误码覆盖');

preg_match_all("/chat_stream_fail\(\s*'([a-z_]+)'/", $stream, $m1);
preg_match_all("/'code'\s*=>\s*'([a-z_]+)'/", $stream, $m2);
$codeErrs = array_values(array_unique(array_merge($m1[1], $m2[1])));
sort($codeErrs);
l('    代码错误码: ' . implode(', ', $codeErrs));

// 动态分支（上游/网络类）在代码里由 ai_usage_err_code() 归一，此处只断言接线存在
check_true('代码用 ai_usage_err_code() 归一上游错误', str_contains($stream, 'ai_usage_err_code('));

$sec5 = region($frozen, '### 5. 错误码', '### 6.');
foreach ($codeErrs as $code) {
    check_true("文档第 5 节列出 {$code}", str_contains($sec5, "`{$code}`"));
}
check_true('文档第 5 节说明其余走 ai_usage_err_code()', str_contains($sec5, 'ai_usage_err_code()'));

/* ============ 6. 工具清单：ai_tools_definitions() ↔ 文档第 6 节，双向相等 ============ */

l('');
l('[6] 工具清单（ai_tools_definitions ↔ 文档工具表）');

$defBlock = region($tools, 'function ai_tools_definitions(): array {', 'function ai_tools_names(): array {');
preg_match_all("/'name'\s*=>\s*'([a-z_]+)'/", $defBlock, $m);
$codeTools = array_values(array_unique($m[1]));

$toolTable = region($frozen, '### 6. 工具调用契约', '调度入口');
$docTools = table_first_cell($toolTable);

l('    代码工具: ' . implode(', ', $codeTools));
l('    文档工具: ' . implode(', ', $docTools));
check_true('代码定义了 5 个工具', count($codeTools) === 5, '实际 ' . count($codeTools));
same_set('工具名集合双向一致', $codeTools, $docTools);

// 必填参数也要对得上：切出单个工具区块后，精确比对 required 数组内容
// （不能用 region(..., '],') 粗切 —— 会被 properties 里第一层数组的 '],' 提前截断）
foreach ([
    'get_artwork_detail'        => "'id'",
    'check_mahjong_room_status' => "'room_id'",
    'list_rankings'             => "'type'",
] as $toolName => $requiredKey) {
    $fnBlock = tool_block($defBlock, $toolName, $codeTools);
    check_true("{$toolName} 工具区块可切分", $fnBlock !== '');
    preg_match("/'required'\s*=>\s*\[([^\]]*)\]/", $fnBlock, $rm);
    $req = isset($rm[1]) ? trim($rm[1]) : '(未找到 required)';
    check("{$toolName} 的 required 恰为 [{$requiredKey}]", $req, $requiredKey);
}
foreach (['search_artworks', 'get_announcements'] as $toolName) {
    $fnBlock = tool_block($defBlock, $toolName, $codeTools);
    check_true("{$toolName} 工具区块可切分", $fnBlock !== '');
    preg_match("/'required'\s*=>\s*\[([^\]]*)\]/", $fnBlock, $rm);
    $req = isset($rm[1]) ? trim($rm[1]) : '(未找到 required)';
    check("{$toolName} 无必填参数（required 为空）", $req, '');
}

/* ============ 7. dispatch 返回结构：$result 初始化键 ↔ 文档返回结构表 ============ */

l('');
l('[7] dispatch 返回结构');

$resultBlock = region($tools, 'function ai_tools_dispatch', 'if (!in_array($name');
$resultKeys = keys_of(region($resultBlock, '$result = [', '];'));
$docResultKeys = table_first_cell(region($frozen, '调度入口', '硬约束：'));

l('    代码返回字段: ' . implode(', ', $resultKeys));
l('    文档返回字段: ' . implode(', ', $docResultKeys));
same_set('dispatch 返回字段双向一致', $resultKeys, $docResultKeys);

// dispatch 绝不抛异常：文档要写、代码要真做。
// 注意 region() 的起点必须用 $tools（而不是上面只切到白名单之前的 $resultBlock），
// 否则 from 串根本不在片段里、切分直接返回空串。
check_true('文档声明 dispatch 绝不抛异常', str_contains(region($frozen, '硬约束：', ''), '绝不抛异常'));

$dispatchFn = region($tools, 'function ai_tools_dispatch', "\n}\n");
check_true('dispatch 函数体可切分', $dispatchFn !== '');
check_true('dispatch 函数体内不出现 throw（异常只 catch 不外抛）', !str_contains($dispatchFn, 'throw '));

$wlBlock = region($dispatchFn, "if (!in_array(\$name, ai_tools_names(), true)) {", '}');
check_true('dispatch 白名单分支可切分', trim($wlBlock) !== '');
check_true('dispatch 白名单未命中时 return 而非 throw', str_contains($wlBlock, 'return $result;'));

/* ============ 8. 上限常量数值：define() ↔ 文档 ============ */

l('');
l('[8] 上限常量数值');

$consts = [
    'CHAT_STREAM_MAX_ROUNDS' => $stream,
    'AI_TOOL_DEFAULT_ITEMS'  => $tools,
    'AI_TOOL_MAX_ITEMS'      => $tools,
    'AI_TOOL_TEXT_LIMIT'     => $tools,
    'AI_TOOL_MAX_CHARS'      => $tools,
];
foreach ($consts as $name => $src) {
    $val = null;
    if (preg_match("/define\('{$name}',\s*(\d+)\)/", $src, $m)) $val = (int)$m[1];
    check_true("代码定义了常量 {$name}", $val !== null);
    if ($val === null) continue;
    $hit = (bool)preg_match('/' . $name . '\s*=\s*' . $val . '\b/', $frozen);
    check_true("文档写出 {$name} = {$val}", $hit, '文档未出现该「常量 = 值」写法');
}

// 工具条目上限的另一处口径：文档表格里的「默认 6，上限 20」要与常量一致
check_true('文档工具表声明默认 6 / 上限 20',
    (bool)preg_match('/默认 6，上限 20/u', $frozen), '未匹配到「默认 6，上限 20」');

/* ============ 9. 顶部契约注释块（三处同步的第一处） ============ */

l('');
l('[9] chatbot_stream.php 顶部契约注释');

check_true('源文件顶部标注 SSE 事件契约（W2 冻结）', str_contains($stream, 'SSE 事件契约（W2 冻结'));
check_true('顶部注释声明改动需同步文档', str_contains($stream, 'output/API接口文档.md'));
check_true('ai_tools_lib.php 顶部标注数据边界', str_contains($tools, '数据边界'));
// P1-11 生成式 UI：块由工具结果转换，前端只按白名单 type 渲染 —— 两端白名单必须一致
check_true('ai_tools_lib.php 提供 ai_tool_ui_blocks()', str_contains($tools, 'function ai_tool_ui_blocks('));
check_true(
    'UI 块类型白名单齐备（artwork_cards / ranking_list / announcement_list）',
    str_contains($tools, "'artwork_cards'") && str_contains($tools, "'ranking_list'") && str_contains($tools, "'announcement_list'")
);
check_true('done 帧契约注释含 ui 字段', str_contains($stream, '"ui":array') || str_contains($stream, 'ui:'));

/* ---------- 汇总 ---------- */

l('');
hr();
$total = Result::$pass + Result::$fail;
if (Result::$fail === 0) {
    l("全部通过：{$total} 项断言");
} else {
    l('失败 ' . Result::$fail . " / {$total} 项断言：");
    foreach (Result::$failed as $f) l('  - ' . $f);
    l('');
    l('提示：契约漂移时按下面三处同步修正后再重跑本脚本 ——');
    l('  1) output/API接口文档.md 的冻结段（实际由 scripts/gen_api_doc.js 的 frozen 段生成）');
    l('  2) api/chatbot_stream.php 顶部契约注释与实现');
    l('  3) api/ai_tools_lib.php 的 ai_tools_definitions() / ai_tools_dispatch()');
    l('  改完执行：node scripts/gen_api_doc.js && php scripts/ai_contract_selftest.php');
}
hr();
l('');

exit(Result::$fail === 0 ? 0 : 1);
