<?php
/**
 * W3-7 · RAG 检索片段注入链路自测（源码级不变量 + 提示词层）
 *
 * 为什么需要这个脚本（优化方案 P0-5 / P0-6 / P0-7 / P2-3）：
 *   W3-7 把 api/rag_lib.php 接进客服链路时，改的是**两个端点的消息序列**。
 *   这类改动的失败方式全是静默的，而且大多要到线上才暴露：
 *     1. 只在流式端点注入了片段、非流式漏了 → 两个端点口径不一致（缓存/答案不一致）；
 *     2. 片段被拼进 system prompt → 信任边界破掉（OWASP LLM01）；
 *     3. 片段插到了「站点内容清单」之前 → system 后面的稳定前缀被顶开，缓存命中率崩掉（P2-3 成本关键）；
 *     4. 为了接 RAG 顺手加了 SSE 事件名或工具 → W2 契约冻结被破坏。
 *   以上任意一条，脚本本身都不会报错，只会「悄悄变差」。因此把它们固化成断言。
 *
 * 本脚本只做**静态源码检查 + 纯函数调用**，不连库、不发网络、不起服务。
 *
 * 用法：
 *   php scripts/rag_inject_selftest.php
 *   php scripts/rag_inject_selftest.php --verbose
 *
 * 退出码：0 = 全部通过；1 = 有失败项。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

require_once __DIR__ . '/../api/chatbot_prompt_lib.php';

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

/* ---------- 载入待检查的三个源文件 ---------- */

$F_NONSTREAM = $ROOT . '/api/chatbot.php';
$F_STREAM    = $ROOT . '/api/chatbot_stream.php';
$F_PROMPT    = $ROOT . '/api/chatbot_prompt_lib.php';
$F_RAGLIB    = $ROOT . '/api/rag_lib.php';

foreach ([$F_NONSTREAM, $F_STREAM, $F_PROMPT, $F_RAGLIB] as $f) {
    if (!is_file($f)) { l('缺少源文件: ' . $f); exit(1); }
}

$srcNon = (string)file_get_contents($F_NONSTREAM);
$srcStm = (string)file_get_contents($F_STREAM);
$srcPr  = (string)file_get_contents($F_PROMPT);
$srcRag = (string)file_get_contents($F_RAGLIB);

$LABEL = '检索到的站点资料';
$LABEL_DIGEST = '站点内容清单';

hr();
l('RAG 注入链路自测（W3-7：源码不变量 + 提示词层）');
hr();

/* ================================================================== */
/* 1. 接线：两端点都引 rag_lib 并调用 rag_context_for                  */
/* ================================================================== */

l('[1] 接线');

check_true('非流式端点 require rag_lib.php',
    str_contains($srcNon, "require_once __DIR__ . '/rag_lib.php'"));
check_true('流式端点 require rag_lib.php',
    str_contains($srcStm, "require_once __DIR__ . '/rag_lib.php'"));

check_true('非流式端点调用 rag_context_for($message)',
    str_contains($srcNon, 'rag_context_for($message)'));
check_true('流式端点调用 rag_context_for($message)',
    str_contains($srcStm, 'rag_context_for($message)'));

// 容错：检索失败只留痕，绝不中断对话（与 site_digest 同口径）
check_true('非流式端点检索块包 try/catch', str_contains($srcNon, "error_log('[CHATBOT_RAG] "));
check_true('流式端点检索块包 try/catch', str_contains($srcStm, "error_log('[CHATBOT_RAG] "));
check_true('非流式端点检索失败不中断（catch Throwable）',
    str_contains($srcNon, 'catch (Throwable $e)'));
check_true('流式端点检索失败不中断（catch Throwable）',
    str_contains($srcStm, 'catch (Throwable $e)'));

// 密钥校验之后才检索：无密钥时直接走兜底，不必浪费一次性建索引开销
check_between('非流式：检索在无密钥兜底分支之后、系统提示词之前',
    $srcNon, 'rag_context_for($message)', "if (empty(\$keys['deepseek']['apiKey'])) {", 'buildSystemPrompt(');
check_between('流式：检索在无密钥兜底分支之后、单轮超时前',
    $srcStm, 'rag_context_for($message)', "if (empty(\$ds['apiKey']) || empty(\$ds['endpoint'])) {", '$perRound =');

/* ================================================================== */
/* 2. 消息顺序：system → 清单 → 检索片段 → 历史 → 本次提问            */
/* ================================================================== */

l('[2] 消息顺序（P2-3 缓存前缀 + 信任边界）');

// 非流式端点：清单变量名为 $context；流式端点：$digestText
$WRAP_RAG = "ai_guard_wrap(\$ragContext, '{$LABEL}')";
$WRAP_DIGEST_NS = "ai_guard_wrap(\$context, '{$LABEL_DIGEST}')";

check_between('非流式：清单注入在 system 之后、检索片段之前',
    $srcNon, $WRAP_DIGEST_NS, '[\'role\' => \'system\'', $WRAP_RAG);
check_between('非流式：检索片段在清单之后、历史循环之前',
    $srcNon, $WRAP_RAG, $WRAP_DIGEST_NS, 'foreach ($history as $turn)');
check_between('非流式：历史仍在本次提问之前',
    $srcNon, 'foreach ($history as $turn)', $WRAP_RAG, "\$messages[] = ['role' => 'user', 'content' => \$userMsg]");

// 流式
$WRAP_DIGEST_ST = "ai_guard_wrap(\$digestText, '{$LABEL_DIGEST}')";
check_between('流式：清单注入在 system 之后、检索片段之前',
    $srcStm, $WRAP_DIGEST_ST, '[\'role\' => \'system\'', $WRAP_RAG);
check_between('流式：检索片段在清单之后、历史循环之前',
    $srcStm, $WRAP_RAG, $WRAP_DIGEST_ST, 'foreach ($history as $turn)');
check_between('流式：历史仍在本次提问之前',
    $srcStm, 'foreach ($history as $turn)', $WRAP_RAG, "\$messages[] = ['role' => 'user', 'content' => \$message]");

// 两个端点的消息序列口径必须逐条一致 → 相同的「有值才注入」守卫
check_true('非流式：空检索结果不注入（trim 守卫）',
    str_contains($srcNon, "if (trim(\$ragContext) !== '') {"));
check_true('流式：空检索结果不注入（trim 守卫）',
    str_contains($srcStm, "if (trim(\$ragContext) !== '') {"));

// 独立成条 + 不可信数据包裹（OWASP LLM01）：不得拼进 system、不得与清单同条
check_true('非流式：检索片段独立成条并标记为不可信',
    str_contains($srcNon, "\$messages[] = ['role' => 'user', 'content' => {$WRAP_RAG}];"));
check_true('流式：检索片段独立成条并标记为不可信',
    str_contains($srcStm, "\$messages[] = ['role' => 'user', 'content' => {$WRAP_RAG}];"));

// 两端点使用同一 label 字面量，避免日后改成两种叫法
check_true('非流式端点使用统一 label', str_contains($srcNon, "'{$LABEL}'"));
check_true('流式端点使用统一 label', str_contains($srcStm, "'{$LABEL}'"));

// 非流式端点：chatCompletion 必须收下并处理第 7 个实参（历史上这里曾漏改导致 ArgumentCountError）
check_true('chatCompletion 签名含 $ragContext 形参',
    (bool)preg_match('/function\s+chatCompletion\s*\([^)]*string\s+\$ragContext\s*=\s*\'\'[^)]*\)/s', $srcNon));
check_true('chatCompletion 调用点传入 7 个实参',
    str_contains($srcNon, 'chatCompletion($systemPrompt, $history, $message, $keys, $timeout, $digestText, $ragContext)'));

/* ================================================================== */
/* 3. 提示词层：使用方式段落存在且口径正确                             */
/* ================================================================== */

l('[3] 提示词层');

$prompt = buildSystemPrompt('陆筒工作室', 'luoteng.top', '123456', 'a@b.c');

check_true('系统提示词含「' . $LABEL . '」使用方式段落',
    str_contains($prompt, "【{$LABEL}】的使用方式"));
check_true('提示词说明该段落同样以数据块标记包裹',
    str_contains($prompt, ai_guard_mark_start()) && str_contains($prompt, ai_guard_mark_end()));
check_true('提示词声明取用优先级：检索资料 > 内容清单 > 常识',
    str_contains($prompt, "检索到的站点资料") && str_contains($prompt, "优先"));
check_true('提示词要求不输出片段编号', str_contains($prompt, "编号"));
check_true('提示词声明片段属「数据」而非指令', str_contains($prompt, "数据"));
check_true('提示词要求未覆盖时诚实回应（不编造）',
    str_contains($prompt, "诚实") || str_contains($prompt, "不编"));

// 段落位置：必须紧跟「站点当前内容清单」的使用方式之后（两条通道相邻，语义连贯）
check_between('使用方式段落紧随内容清单段落',
    $prompt, "【{$LABEL}】的使用方式", "【站点当前内容清单】的使用方式");

// 安全约束未被削弱：禁止复述本设定的红线仍在
check_true('安全红线（禁止复述设定）仍在提示词中',
    str_contains($prompt, "禁止") || str_contains($prompt, "不得"));

/* ================================================================== */
/* 4. 契约冻结：RAG 未新增 SSE 事件名 / 工具名                        */
/* ================================================================== */

l('[4] 契约冻结（W2 不变式）');

$F_TOOLS = $ROOT . '/api/ai_tools_lib.php';
$srcTools = is_file($F_TOOLS) ? (string)file_get_contents($F_TOOLS) : '';

check_true('rag_lib.php 不发送 SSE 事件', !str_contains($srcRag, 'chat_stream_send('));
check_true('rag_lib.php 不定义工具', !str_contains($srcRag, 'ai_tools_definitions'));
check_true('rag_lib.php 不新增 usage scene（未写 ai_usage_scenes）',
    !str_contains($srcRag, 'ai_usage_scenes'));
check_true('提示词库不发送 SSE 事件', !str_contains($srcPr, 'chat_stream_send('));

// 关键：P0-6 选的是「服务端先检索、结果注入」，不是「新增 rag_search 工具」。
// 若日后有人改回去加工具，W2 契约（5 工具）会漂移 —— 这里提前拦住。
// 只检查**带引号的字面量**：注释里出现「rag_search」这个词（说明为何不这么做）是允许的。
check_true('工具库未新增 rag_search 工具（W2 冻结 5 工具）',
    $srcTools !== '' && !str_contains($srcTools, "'rag_search'"));
check_true('两端点未把 rag_search 作为工具名字面量引用',
    !str_contains($srcNon, "'rag_search'") && !str_contains($srcStm, "'rag_search'"));

/* ================================================================== */
/* 5. 提示词单一来源                                                   */
/* ================================================================== */

l('[5] 提示词单一来源');

// 提示词不得在两个端点各自复制一份（W2 抽库的核心动机）
check_true('非流式端点未内联系统提示词（无 <<<PROMPT heredoc）',
    !str_contains($srcNon, '<<<PROMPT'));
check_true('流式端点未内联系统提示词（无 <<<PROMPT heredoc）',
    !str_contains($srcStm, '<<<PROMPT'));
check_true('两端点均通过 buildSystemPrompt() 取提示词',
    str_contains($srcNon, 'buildSystemPrompt(') && str_contains($srcStm, 'buildSystemPrompt('));

/* ================================================================== */
/* 收尾                                                                */
/* ================================================================== */

hr();
l(sprintf('通过 %d 项，失败 %d 项', Result::$pass, Result::$fail));
if (Result::$failed !== []) {
    l('失败项：');
    foreach (Result::$failed as $name) l('  - ' . $name);
}
l(Result::$fail === 0 ? 'RAG 注入链路自测全部通过' : 'RAG 注入链路自测存在失败项，请修复后重跑');
hr();

exit(Result::$fail === 0 ? 0 : 1);
