<?php
/**
 * api/sse_stream_lib.php - 共享 SSE 流式基建（P0-17）
 *
 * 为什么要有这个文件：
 *   流式化最初只落在客服（api/chatbot_stream.php）。P0-17 要把「文案助手 / 写签解签」
 *   一类同样「用户等一句话」的接口也流式化，如果每个端点各抄一份 SSE 样板，
 *   迟早会出现「一个端点记得覆盖 Content-Type、另一个忘了」这类只在生产才暴露的差异。
 *   故把与业务无关的传输层细节集中到这里：
 *     1. 响应头 / 输出缓冲 / 压缩的覆盖（.boot）
 *     2. 帧推送与收尾（send / flush / keepalive / fail / closed）
 *     3. 致命错误守卫（shutdown）
 *     4. 鉴权 / CSRF / 限流的「SSE 化」前置校验（失败也走帧，而不是 JSON）
 *     5. 单轮上游流式调用 + 上游 SSE 行解析（sse_upstream_round）
 *
 * ==================== 与 chatbot_stream.php 的关系（重要） ====================
 * api/chatbot_stream.php 是 W2 冻结的契约参考实现，本文件**刻意不重构它**
 * （它的 chat_stream_* 函数与 $GLOBALS['__chat_stream_closed'] 保持原样）。
 * 为避免将来它改为 require 本文件时发生「重复定义 → Fatal」，
 * 本文件所有函数统一 sse_ 前缀、全局键统一 __sse_ 前缀，两者互不冲突。
 *
 * ==================== SSE 事件契约（W2 冻结，改动需同步 output/API接口文档.md）====================
 * 可用事件名**只有 6 个**：meta / thinking / tool_call / delta / error / done。
 * 本文件用白名单强制这一点（见 sse_send）：多出一个事件名 = 前端解析器不认 = 静默丢帧，
 * 且会让契约自测失败。新增端点不得新增事件名，也不得新增工具。
 *
 * 帧格式统一为 `event: <名>\ndata: <JSON>\n\n`，JSON 以 UTF-8 原样编码（不转义中文）。
 * 无论成功、降级还是失败，响应体都以此序列收尾（error 可选，done 必有）。
 *
 * ==================== 为什么本文件处处「自己兜」 ====================
 * 根 config.php 的兜底是**为 JSON 接口设计的**：
 *   - 全局设了 `Content-Type: application/json`，流式端点必须在 require 之后覆盖；
 *   - 未捕获异常处理器会 echo 一段 JSON 并 exit，异常逃逸到那里就会把 JSON 拼到
 *     已发出的 SSE 流尾部，前端解析器当坏帧丢弃 —— 表现为「一直转圈」；
 *   - 致命错误由 shutdown 函数补 JSON，同样会污染流。
 * 所以：sse_boot() 覆盖响应头，并注册只发收尾帧、不发 JSON 的守卫。
 * 另外 json_out() / json_error() 会 echo JSON 并 exit —— 因此鉴权、CSRF、限流这三类
 * 前置校验**不能**直接调用 require_admin() / verify_csrf() / ratelimit()，
 * 必须走本文件的 sse_require_admin() / sse_verify_csrf() / sse_ratelimit_guard()。
 *
 * 使用顺序（缺一不可）：
 *   require_once __DIR__ . '/config.php';
 *   require_once __DIR__ . '/ai_usage_lib.php';
 *   require_once __DIR__ . '/sse_stream_lib.php';
 *   sse_boot();                                  // 越早越好，必须在任何输出前
 *   try { ... } catch (Throwable $e) { sse_fail(...); }
 */

/* ------------------------------------------------------------------ */
/* 0. 契约常量                                                          */
/* ------------------------------------------------------------------ */

/** W2 冻结的 SSE 事件名白名单（6 个，只读） */
const SSE_STREAM_EVENTS = ['meta', 'thinking', 'tool_call', 'delta', 'error', 'done'];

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
 * 既不在上面 6 个事件白名单内（不污染契约），前端解析器也天然不会当数据帧处理。
 */
const SSE_KEEPALIVE_SECONDS = 15;

/* ------------------------------------------------------------------ */
/* 1. 启动：响应头 / 缓冲 / 守卫                                         */
/* ------------------------------------------------------------------ */

/**
 * 进入流式模式：覆盖 JSON 响应头、关掉一切缓冲与压缩、注册致命错误守卫。
 *
 * 幂等：重复调用只生效一次（避免重复注册 shutdown 函数导致补两遍收尾帧）。
 * 必须在**任何输出之前**调用。
 */
function sse_boot(): void {
    if (!empty($GLOBALS['__sse_stream_booted'])) return;
    $GLOBALS['__sse_stream_booted'] = true;
    $GLOBALS['__sse_stream_closed'] = false;

    if (!headers_sent()) {
        // 覆盖 config.php 全局设置的 JSON Content-Type（同名 header 默认覆盖）
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Connection: keep-alive');
        // nginx 默认会缓冲上游响应，不关掉的话前端要等整段结束才看到内容，流式就白做了
        header('X-Accel-Buffering: no');
    }
    // zlib / 输出缓冲必须关掉，否则 flush 推不出去
    @ini_set('zlib.output_compression', '0');
    @ini_set('output_buffering', '0');
    @ini_set('implicit_flush', '1');
    // 温和地忽略客户端断开；真正的断开判断在 curl 写回调里（return 0 中止上游请求）
    @ignore_user_abort(true);
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }

    register_shutdown_function('sse_shutdown_guard');
}

/**
 * 致命错误守卫：只发收尾帧，绝不发 JSON。
 *
 * 与 config.php 的分工：
 *   - 响应还没开始（headers 未发）→ 交给 config.php 的全局 JSON 兜底，让前端从
 *     Content-Type 就能判断「这不是流式响应」，比半截 SSE 更好诊断；
 *   - 响应已经开始 → 由本守卫补一个 error + done，避免前端永久挂起。
 *
 * 注意：config.php 的 shutdown 兜底先于本守卫注册、因而先执行，它那一段 JSON
 * 会落在流尾部成为坏帧（无 event/data 前缀，前端解析器会丢弃）。这是与
 * chatbot_stream.php 一致的既有限制 —— 真出现时应去修那个 fatal，而不是靠挡输出。
 */
function sse_shutdown_guard(): void {
    if (sse_closed()) return;

    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        error_log('[SSE_FATAL] ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
    }
    if (!headers_sent()) return; // 交给 config.php 的 JSON 兜底

    sse_send('error', ['code' => 'server_error', 'msg' => '服务器内部错误']);
    sse_send('done', ['ok' => false, 'fallback' => true]);
    sse_mark_closed();
}

/* ------------------------------------------------------------------ */
/* 2. 帧推送与状态                                                      */
/* ------------------------------------------------------------------ */

/** 可用事件名列表（供自测与调用方断言契约） */
function sse_events(): array {
    return SSE_STREAM_EVENTS;
}

/**
 * 输出一个 SSE 帧并立即 flush。
 *
 * 事件名不在白名单内时**拦截并记日志**：宁可少发一帧，也不让契约漂移。
 * （多出的名字前端本来就不认，发出去只会让排错更难。）
 */
function sse_send(string $event, array $data): void {
    if (!in_array($event, SSE_STREAM_EVENTS, true)) {
        error_log('[SSE_EVENT_REJECTED] ' . $event);
        return;
    }
    echo 'event: ' . $event . "\n";
    // UNESCAPED_SLASHES：正文里的 /gallery 这类路径不要写成 \/gallery，
    // 解析后等价，但 `curl -N` 直接看原始帧时干净得多（契约排错时很省事）
    echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    sse_flush();
}

/** 尽力把已写入的内容推给客户端（有缓冲就刷缓冲，没有就直接 flush） */
function sse_flush(): void {
    if (ob_get_level() > 0) {
        @ob_flush();
    }
    @flush();
}

/** SSE 注释帧：用于长时间无内容时的保活（前端解析器会忽略它） */
function sse_keepalive(): void {
    echo ": ping\n\n";
    sse_flush();
}

/**
 * 静默够久就补一帧保活（由 curl 进度回调按 tick 调用）。
 *
 * 计时基准是 $state['last_flush']：每一次向前端方向写出字节（上游正文增量、
 * 或上一帧保活）都会刷新它，所以只有「连续静默满 SSE_KEEPALIVE_SECONDS」
 * 才会真的补帧，正常吐字时一帧都不会多发。
 *
 * @param array $state 按引用传入的本轮状态（见 sse_upstream_round）
 */
function sse_keepalive_tick(array &$state): void {
    $now = microtime(true);
    if ($now - (float)($state['last_flush'] ?? 0) < SSE_KEEPALIVE_SECONDS) return;
    $state['last_flush'] = $now;
    sse_keepalive();
}

/** 本次请求是否已经发过收尾帧（shutdown 守卫与正常流程共用） */
function sse_closed(): bool {
    return !empty($GLOBALS['__sse_stream_closed']);
}

/** 标记本次请求已收尾（发完 done 必须调用） */
function sse_mark_closed(): void {
    $GLOBALS['__sse_stream_closed'] = true;
}

/**
 * 以固定形状失败收尾：error + done，并标记结束。
 *
 * @param string $code  稳定错误码（不给访客看原始报错，见 OWASP LLM07）
 * @param string $msg   给访客看的一句话
 * @param array  $extra 附加字段（会同时并入 error 与 done 帧，如 retry_after）
 */
function sse_fail(string $code, string $msg, array $extra = []): void {
    sse_send('error', array_merge(['code' => $code, 'msg' => $msg], $extra));
    sse_send('done', array_merge(['ok' => false, 'fallback' => true], $extra));
    sse_mark_closed();
}

/* ------------------------------------------------------------------ */
/* 3. 前置校验的「SSE 化」版本（失败也走帧，而不是 JSON）                 */
/* ------------------------------------------------------------------ */

/** 已登录才能用（前台接口，如 ai-proxy）。失败发 error+done(done.need_login=true) */
function sse_require_login(): bool {
    if (!empty($_SESSION['user_id'])) return true;
    sse_fail('unauthorized', '请先登录', ['need_login' => true]);
    return false;
}

/**
 * 管理员 + 模块级权限（后台接口）。
 * 判定口径复用 api/config.php 的 admin_gate()，保证与 require_admin() 完全一致。
 *
 * @param bool $allowObserverReadonly 仅当调用端点确实只读时传 true（当前只有 ai_agent.php）。
 *   观察者默认拒绝；详细理由与不变量见 config.php 里 admin_gate() 的注释。
 */
function sse_require_admin(bool $allowObserverReadonly = false): bool {
    if (!function_exists('admin_gate')) {
        // 说明调用方漏 require api/config.php —— 编码错误，但不该把白屏丢给用户
        error_log('[SSE_ADMIN] admin_gate() 不可用，请先 require api/config.php');
        sse_fail('server_error', '服务器内部错误');
        return false;
    }
    $gate = admin_gate($allowObserverReadonly);
    if ($gate === null) return true; // 放行

    $extra = [];
    if ((int)($gate['status'] ?? 403) === 401) {
        $extra['need_login'] = true;
    }
    sse_fail((string)$gate['code'], (string)$gate['msg'], $extra);
    return false;
}

/**
 * CSRF 校验。判定口径复用根 config.php 的 csrf_ok()。
 * 失败码固定为 csrf（前端据此刷新令牌后重试一次，与 useApi.js 的非流式逻辑一致）。
 */
function sse_verify_csrf(): bool {
    if (!function_exists('csrf_ok')) {
        error_log('[SSE_CSRF] csrf_ok() 不可用，请先 require config.php');
        sse_fail('server_error', '服务器内部错误');
        return false;
    }
    if (csrf_ok()) return true;
    sse_fail('csrf', '登录状态已更新，请重试');
    return false;
}

/**
 * 限流（peek + hit 原子封装）。
 *
 * 刻意**不用** config.php 的 ratelimit()：它超限时输出 JSON 体，而本端点响应头是
 * text/event-stream，前端的 SSE 解析器会把那一段当坏帧丢掉，表现为「一直转圈」。
 * 这里自己发 error 帧，前端才能显示倒计时。
 *
 * 语义与 ratelimit() 一致：调用即消耗一个配额（本函数把 peek 与 hit 放在一起，
 * 因此「调用点位置」等价于原 ratelimit() 的位置）。
 *
 * @param string $what 用于拼提示语的主语，如「提问」「AI 请求」
 */
function sse_ratelimit_guard(string $action, int $max, int $window = 60, string $what = '操作'): bool {
    $wait = ratelimit_peek($action, $max, $window);
    if ($wait > 0) {
        if (!headers_sent()) {
            header('Retry-After: ' . $wait);
        }
        sse_fail('rate_limited', $what . '太频繁啦，' . ratelimit_wait_text($wait) . '后再试～', [
            'retry_after' => $wait,
        ]);
        return false;
    }
    ratelimit_hit($action, $window);
    return true;
}

/* ------------------------------------------------------------------ */
/* 4. 单轮上游流式调用                                                  */
/* ------------------------------------------------------------------ */

/**
 * 发起一轮流式上游调用，边收边把正文增量推给前端。
 *
 * 与 chatbot_stream.php 的 chat_stream_round() 的区别：本函数**不带工具**
 * （带工具的多轮循环只有客服端点需要，且工具契约已冻结在那边）。
 *
 * 自动补上 `stream: true` 与 `stream_options.include_usage`：
 * 不开启 include_usage 时流式响应**不会**返回 usage，token 统计会整段丢失（P0-2 依赖它）。
 *
 * @param array $cfg     上游配置（endpoint / apiKey / model）
 * @param array $payload 请求体（messages / temperature / max_tokens 等）
 * @param int   $timeout 秒
 * @return array{text:string,usage:?array,finish:string,model:string,aborted:bool}
 *         调用方须先判 aborted（访客已断开，不该再记成功用量）
 * @throws Exception 上游网络错误或非 200
 */
function sse_upstream_round(array $cfg, array $payload, int $timeout): array {
    $model = (string)($cfg['model'] ?? 'deepseek-chat');

    $payload['model']          = $payload['model'] ?? $model;
    $payload['stream']         = true;
    // 逐片返回的 SSE 默认不带 usage；不显式要求就永远拿不到 token（P0-2）
    $payload['stream_options'] = ['include_usage' => true];

    $state = [
        'buf'     => '',
        'text'    => '',
        'usage'   => null,
        'finish'  => '',
        'model'   => $model,
        'aborted' => false,
        // 静默计时基准：上一次「有字节流向访客」的时刻（见 sse_keepalive_tick）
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
            sse_upstream_consume_line($line, $state);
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
        sse_keepalive_tick($state);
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
    // 报错文案保持与改造前一致，ai_usage_err_code() 才能正确归类
    if ($errMsg) throw new Exception('DeepSeek 请求失败: ' . $errMsg);
    if ($httpCode !== 200) throw new Exception('DeepSeek HTTP ' . $httpCode);

    return $state;
}

/**
 * 解析上游 SSE 的一行，并把正文增量推给前端。
 *
 * @param array $state 按引用传入的本轮状态（见 sse_upstream_round）
 */
function sse_upstream_consume_line(string $line, array &$state): void {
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
        sse_send('delta', ['text' => $piece]);
    }

    // 推理模型（deepseek-reasoner）会额外给 reasoning_content。
    // 刻意不转发、不入正文：那是模型的内部推理过程，不该展示给访客
    // （与 buildSystemPrompt 里「不透露内部机制」的约束保持一致）。
}

/**
 * 把流式拿到的 usage 包成 ai_usage_extract_tokens() 认识的形状。
 *
 * 复用既有解析器（而非在新端点里另写一套 token 提取）是为了让
 * 「带缓存命中 token 的计费口径」在全站只有一处定义。
 *
 * @return array{0:?int,1:?int,2:?int} [prompt_tokens, reply_tokens, cached_tokens]
 */
function sse_usage_tokens(?array $usage): array {
    if (!function_exists('ai_usage_extract_tokens')) {
        return [null, null, null];
    }
    return ai_usage_extract_tokens(is_array($usage) ? ['usage' => $usage] : null);
}
