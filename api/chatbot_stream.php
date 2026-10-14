<?php
/**
 * AI 智能客服 · 流式版（P0-17 / P0-18 / P0-12）
 * POST /api/chatbot_stream.php
 * 参数: { message: string, history?: array }
 * 公开接口（无需登录），带限流；密钥不暴露给前端。
 *
 * 与 api/chatbot.php 的关系：
 *   两者共用同一份系统提示词与 FAQ 兜底（api/chatbot_prompt_lib.php）——
 *   提示词是安全边界的一部分，允许双份就会「一个端点收紧了、另一个还松着」。
 *   本端点额外开启两件非流式端点做不到的事：
 *     - 逐字流式输出（P0-17）：首字延迟从「等完整回复」降到「等首 token」；
 *     - Function Calling（P0-12）：模型按需调用站点数据工具，前端呈现为工具胶囊（P0-18）。
 *
 * ==================== SSE 事件契约（W2 冻结，改动需同步 output/API接口文档.md） ====================
 * 响应头：Content-Type: text/event-stream; charset=utf-8
 * 所有帧均为 `event: <名>\ndata: <JSON>\n\n`，JSON 用 UTF-8 原样编码（不转义中文）。
 *
 *   event: meta        {"stream":true,"configured":bool}                 — 连接建立后的首个帧
 *   event: thinking    {"phase":"analyze"|"tool"|"answer","text":string} — 思考态（可多次）
 *   event: tool_call   {"name":string,"label":string,"ok":bool,"ms":int}  — 工具胶囊；label 已本地化
 *   event: delta       {"text":string}                                   — 正文增量，前端按序累加
 *   event: error       {"code":string,"msg":string,"retry_after"?:int}    — 可恢复错误
 *   event: done        {"ok":bool,"fallback":bool,"sources":array,"ui":array,...} — 收尾帧，必定是最后一帧
 *                        sources: [{kind:"artwork"|"announcement",title,href,snippet}]，P0-7 回答依据
 *                        ui:      [{type:"artwork_cards"|"ranking_list"|"announcement_list",title,items}]，P1-11 生成式 UI
 *
 * 约定：
 *   1. 无论成功、降级还是失败，响应体都以此序列收尾（error 可选，done 必有）——
 *      前端只需一套解析逻辑，不必区分「限流 / 未配置密钥 / 上游抽风」。
 *   2. 出错时 **绝不** 把上游原始报错透给访客，只给稳定的错误码与一句兜底文案
 *      （OWASP LLM07：内部机制细节不外泄）。
 *   3. 已经流出去的正文无法收回；失败时前端应保留已显示内容并追加兜底提示。
 *
 * ==================== 为什么本文件处处「自己兜」 ====================
 * 根 config.php 的全局兜底是**为 JSON 接口**设计的：
 *   - 全局设了 `Content-Type: application/json`（line 19），本端点必须在 require 之后覆盖；
 *   - 未捕获异常处理器会 echo 一段 JSON 并 exit（line 72-80），若异常逃逸到那里，
 *     就会把 JSON 拼到已发出的 SSE 流尾部，前端解析器会当成坏帧丢弃 —— 表现为「一直转圈」；
 *   - 致命错误由 shutdown 函数补 JSON（line 84-94），同样会污染流。
 * 所以：主流程整体 try/catch(Throwable) 全包，另加一个 shutdown 守卫补发收尾帧。
 * =============================================================================================
 *
 * 提示词防护（P0-6 / OWASP LLM07）：安全约束与写入红线见 chatbot_prompt_lib.php 的
 * buildSystemPrompt() 注释；历史对话、站点清单、检索片段、工具返回结果四者都按
 * 「不可信数据」处理（ai_guard_neutralize / ai_guard_wrap），结构性隔离于 system 指令之外。
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/site_digest_lib.php';
require_once __DIR__ . '/ai_guard_lib.php';       // 提示注入防护：不可信内容包裹标记
require_once __DIR__ . '/ai_usage_lib.php';       // P0-2 用量记录（仅度量指标，不含对话正文）
require_once __DIR__ . '/ai_tools_lib.php';       // P0-12 站点数据工具层
require_once __DIR__ . '/rag_lib.php';            // P0-5/P0-6 检索增强（关键词 BM25，一期）
// 系统提示词与 FAQ 兜底必须与 api/chatbot.php 共用同一份（见 chatbot_prompt_lib.php 头注释）
require_once __DIR__ . '/chatbot_prompt_lib.php';

/* ------------------------------------------------------------------ */
/* 0. 响应头与输出缓冲                                                  */
/* ------------------------------------------------------------------ */

// 覆盖 config.php 全局设置的 JSON Content-Type（同名 header 默认覆盖）
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Connection: keep-alive');
// nginx 默认会缓冲上游响应，开启后前端要等整段结束才看到内容，流式就白做了
header('X-Accel-Buffering: no');
// 同理：zlib / 输出缓冲也必须关掉
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
@ini_set('implicit_flush', '1');
// 温和地忽略客户端断开，真正的断开判断在 curl 写回调里（return 0 中止上游请求）
@ignore_user_abort(true);
while (ob_get_level() > 0) {
    @ob_end_flush();
}

/** 一次对话里最多几轮上游往返（含工具轮），防止工具循环把成本放大 */
define('CHAT_STREAM_MAX_ROUNDS', 3);

/**
 * 上游静默多少秒就补一个 SSE 注释帧（保活）。
 *
 * 为什么需要它：模型在「思考 / 排队」阶段不吐任何 token，这段时间 HTTP 响应体
 * 一个字都没有。nginx 与 CDN 的回源空闲超时（ESA 回源规则默认 30s，本项目放宽到
 * 60s）会据此判定连接已死，直接回 524 —— 访客看到的是「请求失败」，
 * 而源站日志里甚至没有错误（php-fpm 还在跑，只是没东西可发）。
 *
 * 为什么取 15s：留一半余量。即使回源超时被改回 30s，15s 一次的字节流也足以
 * 让连接持续「活跃」。改小无益（只是多几个字节），改大到 20s 以上则余量不足。
 *
 * 为什么要用注释帧：`: ping` 以冒号开头，SSE 规范里就是「忽略这一行」，
 * 既不在 6 个事件白名单内（不污染契约），前端解析器也天然不会当数据帧处理。
 */
define('CHAT_STREAM_KEEPALIVE_SECONDS', 15);

/* ------------------------------------------------------------------ */
/* 1. 推送与收尾辅助                                                    */
/* ------------------------------------------------------------------ */

/** 输出一个 SSE 帧并立即 flush（header 已发过，此处只写 body） */
function chat_stream_send(string $event, array $data): void {
    echo 'event: ' . $event . "\n";
    // UNESCAPED_SLASHES：正文里的 /gallery 这类路径不要写成 \/gallery。
    // 解析后等价，但 `curl -N` 直接看原始帧时干净得多（契约排错时很省事）
    echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    chat_stream_flush();
}

/** 尽力把已写入的内容推给客户端（有缓冲就刷缓冲，没有就直接 flush） */
function chat_stream_flush(): void {
    if (ob_get_level() > 0) {
        @ob_flush();
    }
    @flush();
}

/** SSE 注释帧：用于长时间无内容时的保活（前端解析器会忽略它） */
function chat_stream_keepalive(): void {
    echo ": ping\n\n";
    chat_stream_flush();
}

/**
 * 静默够久就补一帧保活（由 curl 进度回调按 tick 调用）。
 *
 * 计时基准是 $state['last_flush']：每一次向前端方向写出字节（上游正文增量、
 * 或上一帧保活）都会刷新它，所以只有「连续静默满 CHAT_STREAM_KEEPALIVE_SECONDS」
 * 才会真的补帧，正常吐字时一帧都不会多发。
 *
 * @param array $state 按引用传入的本轮状态（见 chat_stream_round）
 */
function chat_stream_keepalive_tick(array &$state): void {
    $now = microtime(true);
    if ($now - (float)($state['last_flush'] ?? 0) < CHAT_STREAM_KEEPALIVE_SECONDS) return;
    $state['last_flush'] = $now;
    chat_stream_keepalive();
}

/** 本次对话是否已经发过收尾帧（shutdown 守卫与正常流程共用） */
function chat_stream_closed(): bool {
    return !empty($GLOBALS['__chat_stream_closed']);
}

/** 标记本次对话已收尾 */
function chat_stream_mark_closed(): void {
    $GLOBALS['__chat_stream_closed'] = true;
}

/**
 * 致命错误守卫。
 *
 * config.php 的 shutdown 兜底会输出 JSON，只适合非流式接口；本端点的 fatal
 * 若走那条路，就会在已发出的 SSE 流后面粘一段 JSON。这里补一个「只发收尾帧、
 * 不发 JSON」的守卫。
 *
 * 与 config.php 的分工：
 *   - 响应还没开始（headers 未发）→ 交给 config.php 的全局 JSON 兜底，让前端从
 *     Content-Type 就能判断「这不是流式响应」，比半截 SSE 更好诊断；
 *   - 响应已经开始 → 由本守卫补一个 error + done，避免前端永久挂起。
 */
$GLOBALS['__chat_stream_closed'] = false;
register_shutdown_function(function () {
    if (chat_stream_closed()) return;

    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        error_log('[CHAT_STREAM_FATAL] ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
    }
    if (!headers_sent()) return; // 交给 config.php 的 JSON 兜底

    chat_stream_send('error', ['code' => 'server_error', 'msg' => '服务器内部错误']);
    chat_stream_send('done', ['ok' => false, 'fallback' => true]);
    chat_stream_mark_closed();
});

/* ------------------------------------------------------------------ */
/* 2. 以固定形状收尾（正常结束 / 各类中断都走这里）                      */
/* ------------------------------------------------------------------ */

/**
 * 发送失败收尾帧并标记结束。
 * @param string $code   稳定错误码（不给访客看原始报错）
 * @param string $msg    给访客看的一句话
 */
function chat_stream_fail(string $code, string $msg, array $extra = []): void {
    chat_stream_send('error', array_merge(['code' => $code, 'msg' => $msg], $extra));
    chat_stream_send('done', array_merge(['ok' => false, 'fallback' => true], $extra));
    chat_stream_mark_closed();
}

/* ------------------------------------------------------------------ */
/* 3. 上游流式调用                                                      */
/* ------------------------------------------------------------------ */

/**
 * 发起一轮流式上游调用，边收边把正文增量推给前端。
 *
 * 返回本轮结果；工具调用按 index 增量拼接（上游会把 function.arguments 拆成多帧
 * 分片下发，必须累积成完整 JSON 字符串后才能 json_decode）。
 *
 * @param bool $useTools 是否携带 tools；最后一轮刻意关掉，强制模型给出正文
 * @return array{text:string,calls:array,usage:?array,finish:string,model:string,aborted:bool}
 */
function chat_stream_round(array $messages, array $cfg, int $timeout, bool $useTools): array {
    $model = (string)($cfg['model'] ?? 'deepseek-chat');

    $payload = [
        'model'       => $model,
        'messages'    => $messages,
        'temperature' => 0.5,
        // 带工具时参数本身也吃 token，比非流式的 400 放宽一些
        'max_tokens'  => 600,
        'stream'      => true,
        // 不带这项时流式响应**不会**返回 usage，token 统计会整段丢失（P0-2 依赖它）
        'stream_options' => ['include_usage' => true],
    ];
    if ($useTools) {
        $payload['tools'] = ai_tools_definitions();
        $payload['tool_choice'] = 'auto';
    }

    $state = [
        'buf'     => '',
        'text'    => '',
        'calls'   => [],   // index => ['id','name','args']
        'usage'   => null,
        'finish'  => '',
        'model'   => $model,
        'aborted' => false,
        // 静默计时基准：上一次「有字节流向访客」的时刻（见 chat_stream_keepalive_tick）
        'last_flush' => microtime(true),
    ];

    $write = function ($ch, string $chunk) use (&$state): int {
        // 访客关掉页面/断网：返回 0 让 curl 立刻中止，不再为没人看的内容付费
        if (connection_aborted()) {
            $state['aborted'] = true;
            return 0;
        }
        // 上游有字节到达即视为「连接活跃」，刷新静默计时，避免和保活帧重复发
        $state['last_flush'] = microtime(true);
        $state['buf'] .= $chunk;
        // 上游是 SSE：按行切；最后一段可能是不完整的行，留在 buf 里等下一片
        while (($pos = strpos($state['buf'], "\n")) !== false) {
            $line = substr($state['buf'], 0, $pos);
            $state['buf'] = substr($state['buf'], $pos + 1);
            chat_stream_consume_line($line, $state);
        }
        return strlen($chunk);
    };

    // 静默保活必须走**进度回调**，不能只靠 $write：写回调只在有字节到达时触发，
    // 而模型「思考 / 排队」期间上游一个字节都没有 —— 写回调根本不会被调用，
    // 这段时间恰恰是 nginx / CDN 判定回源连接已死（回 524）的时候。
    // libcurl 的进度回调「无论是否在传输数据都约每秒调用一次」，正好用来做静默计时。
    // 返回非 0 会中止传输（CURLE_ABORTED_BY_CALLBACK），下面按 aborted 处理。
    $progress = function ($ch, $dltotal, $dlnow, $ultotal, $ulnow) use (&$state): int {
        if ($state['aborted']) return 1;
        if (connection_aborted()) {
            $state['aborted'] = true;
            return 1;
        }
        chat_stream_keepalive_tick($state);
        return 0;
    };

    $ch = curl_init((string)$cfg['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $cfg['apiKey'],
        ],
        CURLOPT_WRITEFUNCTION  => $write,
        CURLOPT_NOPROGRESS       => false,
        CURLOPT_PROGRESSFUNCTION => $progress,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    curl_exec($ch);
    $errNo    = curl_errno($ch);
    $errMsg   = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // 写回调返回 0 会被 curl 判为 CURLE_WRITE_ERROR：这是「我们自己主动中止」，不是故障
    if ($state['aborted'] || $errNo === CURLE_WRITE_ERROR) {
        $state['aborted'] = true;
        return $state;
    }
    if ($errMsg) throw new Exception('DeepSeek 请求失败: ' . $errMsg);
    if ($httpCode !== 200) throw new Exception('DeepSeek HTTP ' . $httpCode);

    return $state;
}

/**
 * 解析上游 SSE 的一行，并把正文增量推给前端。
 *
 * @param array $state 按引用传入的本轮状态（见 chat_stream_round）
 */
function chat_stream_consume_line(string $line, array &$state): void {
    $line = rtrim($line, "\r");
    if ($line === '' || $line[0] === ':') return;   // 空行 / 上游心跳注释
    if (!str_starts_with($line, 'data:')) return;   // 只处理 data 帧

    $raw = trim(substr($line, 5));
    if ($raw === '' || $raw === '[DONE]') return;

    $chunk = json_decode($raw, true);
    if (!is_array($chunk)) return;

    if (isset($chunk['model'])) {
        $state['model'] = (string)$chunk['model'];
    }
    // usage 只在最后一片出现（由 stream_options.include_usage 触发）
    if (isset($chunk['usage']) && is_array($chunk['usage'])) {
        $state['usage'] = $chunk['usage'];
    }

    $choice = $chunk['choices'][0] ?? null;
    if (!is_array($choice)) return;

    if (!empty($choice['finish_reason'])) {
        $state['finish'] = (string)$choice['finish_reason'];
    }

    $delta = $choice['delta'] ?? null;
    if (!is_array($delta)) return;

    // ---- 正文增量：立刻转发（首字延迟的关键在这行） ----
    $piece = $delta['content'] ?? '';
    if (is_string($piece) && $piece !== '') {
        $state['text'] .= $piece;
        chat_stream_send('delta', ['text' => $piece]);
    }

    // 推理模型（deepseek-reasoner）会额外给 reasoning_content。
    // 刻意不转发、不入正文：那是模型的内部推理过程，不该展示给访客
    // （与 buildSystemPrompt 里「不透露内部机制」的约束保持一致）。

    // ---- 工具调用：按 index 增量拼接 ----
    $tcs = $delta['tool_calls'] ?? null;
    if (!is_array($tcs)) return;

    foreach ($tcs as $tc) {
        if (!is_array($tc)) continue;
        $idx = (int)($tc['index'] ?? 0);
        if (!isset($state['calls'][$idx])) {
            $state['calls'][$idx] = ['id' => '', 'name' => '', 'args' => ''];
        }

        // id 通常只在首帧给一次；给了就覆盖，避免拼接出重复 id
        if (isset($tc['id']) && is_string($tc['id']) && $tc['id'] !== '') {
            $state['calls'][$idx]['id'] = $tc['id'];
        }

        $fn = $tc['function'] ?? null;
        if (!is_array($fn)) continue;

        // name 一般整串出现一次。这里做去重拼接而不是无脑 .= ：
        // 若上游在后续帧重复下发同名（部分网关会），无脑拼接会得到
        // "search_artworkssearch_artworks"，白名单校验失败 → 工具直接报「未知工具」。
        if (isset($fn['name']) && is_string($fn['name'])) {
            $frag = $fn['name'];
            if ($frag !== '' && strpos($state['calls'][$idx]['name'], $frag) === false) {
                $state['calls'][$idx]['name'] .= $frag;
            }
        }
        // arguments 是 JSON 字符串，必须**严格按序累积**，不能去重
        if (isset($fn['arguments']) && is_string($fn['arguments'])) {
            $state['calls'][$idx]['args'] .= $fn['arguments'];
        }
    }
}

/* ------------------------------------------------------------------ */
/* 4. 主流程                                                            */
/* ------------------------------------------------------------------ */

$toolCallCount   = 0;   // 已执行的工具次数（catch 里也要用，先在 try 外初始化）
$sourcesAll      = [];  // P0-7：各轮工具命中的「回答依据」累计（去重后随收尾帧下发）
$uiBlocksAll     = [];  // P1-11 生成式 UI：各轮工具产出的结构化 UI 块（去重后随收尾帧下发）
$promptCharsSum  = 0;   // 各轮提示词字符数之和
$streamedText    = '';  // 已流给访客的正文合计
$upstreamRounds  = 0;
$aggModel        = '';
$aggPromptTokens = null;
$aggReplyTokens  = null;
$aggCachedTokens = null;
$uid             = null;
// 兜底初值：正常路径会在「发起上游调用前」重新赋值（口径与非流式端点一致，
// 只计上游耗时）。若异常发生在那之前，catch 里仍能算出一个合理的 latency_ms，
// 而不是拿未定义变量当 0 减出天文数字写进库。
$t0              = ai_usage_now_ms();
// 会话号兜底初值：正常路径在 4.1 赋值；异常发生在那之前时 catch 里仍可安全引用
$sessionId       = '';

try {
    /* ---- 4.1 请求方式与参数校验（错误也走 SSE 契约） ---- */
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        chat_stream_fail('method_not_allowed', '请求方式不支持');
        exit;
    }

    // 限流：刻意用 peek + hit，而不是 config.php 的 ratelimit()。
    // 原因：ratelimit() 超限时输出的是 **JSON 体**，而本端点响应头是
    // text/event-stream —— 前端的 SSE 解析器会把那一段当坏帧丢掉，
    // 表现为「一直转圈、没有任何提示」。这里自己发 error 帧，前端才能显示倒计时。
    $wait = ratelimit_peek('chatbot_stream', 10, 60);
    if ($wait > 0) {
        if (!headers_sent()) {
            header('Retry-After: ' . $wait);
        }
        chat_stream_fail('rate_limited', '提问太频繁啦，' . ratelimit_wait_text($wait) . '后再试～', [
            'retry_after' => $wait,
        ]);
        exit;
    }

    $body    = get_post();
    $message = trim((string)($body['message'] ?? ''));
    if ($message === '') {
        chat_stream_fail('empty_message', '请输入问题');
        exit;
    }
    if (mb_strlen($message, 'UTF-8') > 500) {
        chat_stream_fail('message_too_long', '问题过长，请控制在 500 字以内');
        exit;
    }

    // 会话号（P0-26 实验二）：前端随机生成的**不透明**标识，只为把同一会话的多次调用聚合起来，
    // 用于计算「客服一轮解决率」。归一化（白名单过滤）在 ai_usage_lib 内统一做；
    // 这里设一次上下文，本请求内所有 ai_usage_record() 都会自动带上（含 tool_call 行）。
    $sessionId = (string)($body['session_id'] ?? '');
    ai_usage_set_session($sessionId);

    // 客户端可控数据；真正的中和在入上下文时进行（见 4.4）
    $history = $body['history'] ?? [];
    if (!is_array($history)) {
        $history = [];
    }
    $history = array_slice($history, -12); // 最近 6 轮

    // 校验通过后才记数（peek 不消耗配额）
    ratelimit_hit('chatbot_stream', 60);

    // 本端点只读 $_SESSION['user_id']（工具层查麻将房间要用）。
    // 会话文件锁在整个请求期间都被持有 —— 流式请求动辄十几秒，会让同一用户的
    // 其它请求全部排队。读完就立刻释放锁。
    $uid = $_SESSION['user_id'] ?? null;
    session_write_close();

    /* ---- 4.2 站点公开内容摘要（失败不影响可用性） ---- */
    // $digest 必须先初始化为数组：faqFallback(array $digest) 的默认值只在**省略参数**时
    // 生效，显式传 null 会抛 TypeError（→ HTTP 500），偏偏在摘要故障时最容易踩到。
    $digest     = [];
    $digestText = '';
    try {
        $digest     = site_digest();
        $digestText = site_digest_prompt($digest);
    } catch (Throwable $e) {
        error_log('[CHATBOT_DIGEST] ' . $e->getMessage());
    }

    /* ---- 4.3 密钥校验：未配置则 FAQ 兜底（仍以 SSE 形状返回） ---- */
    $keysFile = __DIR__ . '/ai-keys.local.php';
    $keys = file_exists($keysFile) ? require $keysFile : [];
    if (!is_array($keys)) {
        $keys = [];
    }
    $ds = is_array($keys['deepseek'] ?? null) ? $keys['deepseek'] : [];

    if (empty($ds['apiKey']) || empty($ds['endpoint'])) {
        chat_stream_send('meta', ['stream' => true, 'configured' => false]);
        chat_stream_send('delta', ['text' => faqFallback($message, $digest)]);
        chat_stream_send('done', [
            'ok'         => true,
            'fallback'   => true,
            'configured' => false,
            'tool_calls' => 0,
        ]);
        chat_stream_mark_closed();
        exit;
    }

    /* ---- 4.3b 检索增强（RAG 一期，P0-5 / P0-6） ---- */
    // 按访客本次提问在站点公开内容上做一次关键词检索，命中片段随消息一起注入（见 4.4）。
    //
    // 为什么是「服务端先检索、结果自动注入」而不是让模型主动调工具：
    //   1. 工具契约已在 W2 冻结（5 个工具 / 6 个 SSE 事件名），新增 rag_search 会让
    //      前端解析器、文档冻结段与契约自测同时漂移；
    //   2. 检索是**每轮对话都要做**的固定动作，交给模型决策要多一次上游往返（成本 + 延迟），
    //      而本地 BM25 检索是毫秒级，直接做更划算；
    //   3. 模型拿不到「片段来自哪次检索」的时序信息也无妨 —— 片段与清单同属只读素材。
    //
    // 容错口径与 4.2 的 site_digest 完全一致：任何失败只记 error_log，绝不中断对话，
    // 检索不到（如打招呼这类无有效检索词的提问）则 $ragContext 保持空串、不注入。
    $ragContext = '';
    try {
        $rag        = rag_context_for($message);
        $ragContext = (string)($rag['context'] ?? '');
        if (!empty($rag['errors'])) {
            // 索引构建期的数据源失败会累积在 errors 里（不抛异常）；此处只留痕，不影响回答。
            // 注意：不发 per-request 的 info 级日志 —— 每次对话都写一行会把 error_log 灌满，
            // 真正需要看「检索了几条」时用 rag_stats() 或检索自测脚本即可。
            error_log('[CHATBOT_RAG] ' . implode(' | ', array_map('strval', (array)$rag['errors'])));
        }
    } catch (Throwable $e) {
        error_log('[CHATBOT_RAG] ' . $e->getMessage());
    }

    // 单轮超时：比非流式放宽（要多轮往返 + 工具执行）；
    // 整体上限按「轮数 × 单轮 + 余量」设，避免 PHP 在执行中被 max_execution_time 掐断
    $perRound = min(40, max(20, (int)($keys['timeout'] ?? 12) + 10));
    @set_time_limit(CHAT_STREAM_MAX_ROUNDS * $perRound + 15);

    /* ---- 4.4 组装消息（顺序与 api/chatbot.php 完全一致，保证前缀缓存口径相同） ---- */
    $cfgFile = __DIR__ . '/../config/site_config.php';
    $cfg = file_exists($cfgFile) ? require $cfgFile : [];
    if (!is_array($cfg)) {
        $cfg = [];
    }
    $settingsFile = __DIR__ . '/../site_settings.json';
    if (file_exists($settingsFile)) {
        $s = json_decode(file_get_contents($settingsFile), true);
        if (is_array($s)) {
            $cfg = array_merge($cfg, $s);
        }
    }

    $studioName  = $cfg['sub_title'] ?? '陆筒工作室';
    $domain      = $cfg['domain'] ?? 'luoteng.top';
    $contactQq   = $cfg['contact_qq_group'] ?? ($cfg['contact']['qq_group'] ?? '');
    $contactEmail = $cfg['contact_email'] ?? '';

    // 只有带 tools 的端点才拼工具说明（见 buildToolInstruction 注释）
    $systemPrompt = buildSystemPrompt($studioName, $domain, $contactQq, $contactEmail)
                  . buildToolInstruction();

    // 顺序固定：[system] → [站点内容清单] → [检索片段] → [历史对话] → [本次提问]
    // 「稳定内容」排在「变化内容」之前，让上下文缓存按前缀命中（详见 chatbot.php 内实测注释）。
    $messages = [['role' => 'system', 'content' => $systemPrompt]];

    if (trim($digestText) !== '') {
        // 不可信数据独立成条，不与 system 指令同处一条消息（OWASP LLM01）
        $messages[] = ['role' => 'user', 'content' => ai_guard_wrap($digestText, '站点内容清单')];
    }

    if (trim($ragContext) !== '') {
        // 检索片段紧跟在清单之后、历史之前，理由同 P2-3 的缓存顺序（见 chatbot.php）：
        //   - 清单在同一 TTL 窗口内对所有访客完全相同，必须紧贴 system 才能命中前缀缓存；
        //   - 检索片段随每次提问变化，本就不可能命中缓存，排在清单之后不会再额外破坏缓存。
        // 信任边界与清单一致：同样是**不可信数据**（片段含用户可控的作品标题/标签/昵称），
        // 因此独立成条 + ai_guard_wrap，绝不拼进 system 或与 system 同处一条消息。
        $messages[] = ['role' => 'user', 'content' => ai_guard_wrap($ragContext, '检索到的站点资料')];
    }

    foreach ($history as $turn) {
        // 历史由前端 localStorage 回传，客户端可任意伪造：
        // 伪造 assistant 轮次建立「伪先例」是多轮注入的常见手法，一律先中和
        $role    = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
        $content = trim((string)($turn['content'] ?? ''));
        if ($content !== '') {
            $messages[] = ['role' => $role, 'content' => ai_guard_neutralize($content, 500)];
        }
    }

    $messages[] = ['role' => 'user', 'content' => $message];

    /* ---- 4.5 开流：meta + 思考态 ---- */
    chat_stream_send('meta', ['stream' => true, 'configured' => true]);
    chat_stream_send('thinking', ['phase' => 'analyze', 'text' => '正在理解你的问题…']);

    $t0 = ai_usage_now_ms();

    /* ---- 4.6 多轮：模型 → 工具 → 模型 ---- */
    for ($round = 1; $round <= CHAT_STREAM_MAX_ROUNDS; $round++) {
        // 最后一轮不带工具，强制模型给正文（否则可能出现「查完数据却不回答」的空转）
        $useTools = $round < CHAT_STREAM_MAX_ROUNDS;

        $promptCharsSum += ai_usage_prompt_chars($messages);
        $res = chat_stream_round($messages, $ds, $perRound, $useTools);
        $upstreamRounds++;
        $aggModel = $res['model'] !== '' ? $res['model'] : $aggModel;

        // 上游 usage 是 token 计费的唯一可信来源；取不到留 null，**不伪造估算值**
        [$pt, $rt, $cached] = ai_usage_extract_tokens(
            $res['usage'] !== null ? ['usage' => $res['usage']] : null
        );
        $aggPromptTokens = ($aggPromptTokens === null && $pt === null) ? null : (int)$aggPromptTokens + (int)$pt;
        $aggReplyTokens  = ($aggReplyTokens  === null && $rt === null) ? null : (int)$aggReplyTokens  + (int)$rt;
        $aggCachedTokens = ($aggCachedTokens === null && $cached === null) ? null : (int)$aggCachedTokens + (int)$cached;

        $streamedText .= $res['text'];

        if ($res['aborted']) {
            // 访客已离开：不再继续多轮，也不再补收尾帧（没人收）
            chat_stream_mark_closed();
            exit;
        }

        if (!$res['calls']) {
            break; // 本轮没有工具调用 → 答案已经流完
        }

        // 回填 assistant 轮次：必须原样带上 tool_calls，
        // 否则下一轮上游会因为「tool 消息找不到对应的 tool_calls」而报错
        $assistantMsg = ['role' => 'assistant', 'content' => $res['text']];
        $assistantMsg['tool_calls'] = [];
        $callIds = [];
        foreach ($res['calls'] as $i => $call) {
            $callId = $call['id'] !== '' ? $call['id'] : ('call_stream_' . $round . '_' . $i);
            $callIds[$i] = $callId;
            $assistantMsg['tool_calls'][] = [
                'id'       => $callId,
                'type'     => 'function',
                'function' => [
                    'name'      => (string)$call['name'],
                    'arguments' => $call['args'] !== '' ? $call['args'] : '{}',
                ],
            ];
        }
        $messages[] = $assistantMsg;

        chat_stream_send('thinking', ['phase' => 'tool', 'text' => '正在查询站点数据…']);

        foreach ($res['calls'] as $i => $call) {
            $name = (string)$call['name'];
            // 模型给的参数是不可信的：先 try 解析，失败就按空参数交给工具（工具内部逐项钳制）
            $args = [];
            if (trim($call['args']) !== '') {
                $decoded = json_decode($call['args'], true);
                if (is_array($decoded)) {
                    $args = $decoded;
                }
            }

            // ai_tools_dispatch 绝不抛异常：失败只返回 ok=false，对话照常继续
            $r = ai_tools_dispatch($name, $args, ['user_id' => $uid]);
            $toolCallCount++;

            // P0-7：从工具结果抽取「回答依据」（作品/公告的标题级索引），供前端溯源展示
            foreach (ai_tool_sources($name, $r) as $src) {
                $sourcesAll[] = $src;
            }
            // P1-11 生成式 UI：把工具结果转成可渲染的结构化块（前端渲染成卡片/列表，而非纯文本）
            foreach (ai_tool_ui_blocks($name, $r) as $blk) {
                $uiBlocksAll[] = $blk;
            }

            // 前端工具胶囊（P0-18）：只给「做了什么、命中多少条」，不含被检出的正文
            chat_stream_send('tool_call', [
                'name'  => $name,
                'label' => ai_tools_summary_line($name, !empty($r['args']) ? $r['args'] : $args, $r),
                'ok'    => !empty($r['ok']),
                'ms'    => (int)($r['ms'] ?? 0),
            ]);

            // 一次工具执行记一行用量（P0-2 + W2），tool_name 记工具名便于按工具看命中率
            ai_usage_record([
                'scene'      => 'tool_call',
                'provider'   => 'site',
                'tool_name'  => $name,
                'latency_ms' => (int)($r['ms'] ?? 0),
                'ok'         => !empty($r['ok']),
                'err_code'   => empty($r['ok']) ? 'tool_failed' : '',
                'user_id'    => $uid,
            ]);

            // 工具结果同样是不可信数据（含用户投稿标题/标签），包裹后再入上下文。
            // 本次刻意把 label 写成「工具返回数据」，与非流式端点保持一致的数据/指令边界。
            $messages[] = [
                'role'         => 'tool',
                'tool_call_id' => $callIds[$i],
                'content'      => ai_guard_wrap(ai_tools_result_text($r), '工具返回数据'),
            ];
        }

        if ($round + 1 < CHAT_STREAM_MAX_ROUNDS) {
            chat_stream_send('thinking', ['phase' => 'answer', 'text' => '正在整理回答…']);
        }
    }

    /* ---- 4.7 收尾 ---- */
    // 上游没流出一句话（例如一直要求调工具）：用 FAQ 兜底，别让访客对着空气
    $fallback = false;
    if (trim($streamedText) === '') {
        $fallback = true;
        $fallbackText = faqFallback($message, $digest);
        $streamedText = $fallbackText;
        chat_stream_send('delta', ['text' => $fallbackText]);
    }

    // P0-7：来源按 href+title 去重并限量，避免多轮工具把同一个作品重复列出、
    // 或长会话堆成一大片；只保留下发所需字段。
    $sourcesOut = [];
    $seenSource = [];
    foreach ($sourcesAll as $src) {
        $key = (string)($src['href'] ?? '') . '|' . (string)($src['title'] ?? '');
        if (isset($seenSource[$key])) continue;
        $seenSource[$key] = true;
        $sourcesOut[] = $src;
        if (count($sourcesOut) >= 6) break;
    }

    // P1-11：UI 块按 type 去重（同类只保留第一块，避免多轮工具重复堆叠），最多 3 块
    $uiOut = [];
    $seenUiType = [];
    foreach ($uiBlocksAll as $blk) {
        $t = (string)($blk['type'] ?? '');
        if ($t === '' || isset($seenUiType[$t])) continue;
        $seenUiType[$t] = true;
        $uiOut[] = $blk;
        if (count($uiOut) >= 3) break;
    }

    chat_stream_send('done', [
        'ok'            => true,
        'fallback'      => $fallback,
        'model'         => $aggModel,
        'rounds'        => $upstreamRounds,
        'tool_calls'    => $toolCallCount,
        'reply_chars'   => mb_strlen($streamedText, 'UTF-8'),
        'prompt_tokens' => $aggPromptTokens,
        'reply_tokens'  => $aggReplyTokens,
        'cached_tokens' => $aggCachedTokens,
        'sources'       => $sourcesOut,   // P0-7：回答依据（可能为空数组）
        'ui'            => $uiOut,        // P1-11：生成式 UI 块（作品卡片/热度榜/公告列表；可能为空数组）
    ]);
    chat_stream_mark_closed();

    // 整段对话记一行（scene 与非流式端点一致，便于两端口径合并统计）
    ai_usage_record([
        'scene'                => 'chatbot',
        'provider'             => 'deepseek',
        'model'                => $aggModel,
        'prompt_chars'         => $promptCharsSum,
        'reply_chars'          => mb_strlen($streamedText, 'UTF-8'),
        'prompt_tokens'        => $aggPromptTokens,
        'prompt_cached_tokens' => $aggCachedTokens,
        'reply_tokens'         => $aggReplyTokens,
        'latency_ms'           => (int)round(ai_usage_now_ms() - $t0),
        'ok'                   => true,
        'user_id'              => $uid,
    ]);
} catch (Throwable $e) {
    // 任何异常都在这里终结，绝不让它逃逸到 config.php 的全局 JSON 处理器（那会污染流）。
    error_log('[CHAT_STREAM] ' . $e->getMessage());

    if (chat_stream_closed()) {
        exit;
    }

    // 给访客的只有一句话 + 稳定错误码；上游原始报错只进 error_log（OWASP LLM07）
    chat_stream_fail(ai_usage_err_code($e->getMessage()), '我这边刚才走神了，稍后再试试～');

    ai_usage_record([
        'scene'        => 'chatbot',
        'provider'     => 'deepseek',
        'model'        => $aggModel,
        'prompt_chars' => $promptCharsSum,
        'reply_chars'  => mb_strlen($streamedText, 'UTF-8'),
        'latency_ms'   => (int)round(ai_usage_now_ms() - $t0),
        'ok'           => false,
        'err_code'     => ai_usage_err_code($e->getMessage()),
        'user_id'      => $uid,
    ]);
}
