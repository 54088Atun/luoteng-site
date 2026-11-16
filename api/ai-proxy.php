<?php
/**
 * AI 代理接口（SSE 流式）
 * 前端不再直接调用上游模型（DeepSeek），统一由后端代理
 * POST /api/ai-proxy.php
 * 参数: prompt, provider(可选), temperature(可选), scene(可选)
 * 响应: text/event-stream，事件名仅限 meta / delta / error / done
 *
 * ---- P0-17：改成流式的原因 ----
 * 改造前本接口等上游整段生成完才 json_out，用户要盯着空白等 3~8 秒。
 * 改流式后首字约 0.5~1 秒出现，感知延迟与「小筒」客服一致。
 * 从「仅客服流式」扩到「客服 + 文案助手 + 写签解签」，全站 AI 响应形态统一。
 *
 * 传输层细节（覆盖 JSON 头 / 关缓冲 / 守卫 / 帧推送）全部在 api/sse_stream_lib.php，
 * 本文件只保留业务逻辑，避免与 chatbot_stream.php 出现「一个端点记得关缓冲、
 * 另一个忘了」这类只在生产才暴露的差异。
 *
 * ---- 注意：json_out 不可用于前置校验 ----
 * 本端点响应头已是 text/event-stream，而 json_out() 会 echo 一段 JSON 再 exit，
 * 那截 JSON 会拼进事件流尾部被前端解析器当坏帧丢弃 —— 症状是「一直转圈」。
 * 因此鉴权 / 限流一律走 sse_* 版本（见下方 sse_require_login / sse_ratelimit_guard）。
 *
 * ---- 保留的既有能力（不得回归） ----
 *   - P0-1 限流：按用户维度计数（不是 IP），且只统计合法请求；
 *   - P0-2 用量记录：每次上游尝试记一行（含缓存命中行），token 取自上游真实 usage；
 *   - P2-4 缓存：L1 短文案精确匹配，命中时完全不调用上游；
 *   - 错误语义：失败码经 ai_usage_err_code() 归类，不给访客看原始报错（OWASP LLM07）。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ai_usage_lib.php';
require_once __DIR__ . '/ai_cache_lib.php';   // P2-4：L1 短文案精确匹配缓存
require_once __DIR__ . '/sse_stream_lib.php';
require_once __DIR__ . '/ai_provider_lib.php'; // P0-1：多供应商路由与降级

// 越早越好：必须在任何输出之前覆盖 config.php 的 JSON 响应头
sse_boot();

// ---- 请求方式：只接受 POST ----
// OPTIONS 预检在 config.php 里已 204 返回，不会走到这；其余非 POST 都属编码错误，
// 但仍以 SSE 帧答复，保证本端点「无论成败只有一种解析器」。
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sse_fail('method_not_allowed', '请求方式不支持');
    exit;
}

// ---- 鉴权：需登录，防止接口被滥用 ----
// 失败时 done 帧带 need_login=true，前端据此弹登录引导（等价于改造前的 HTTP 401）
if (!sse_require_login()) {
    exit;
}

$userId = (int)$_SESSION['user_id'];

// 会话数据已取完：尽早释放 session 锁。
// 流式响应会占用连接数秒，不释放的话同一用户并发请求会互相排队（表现为「卡住」）。
session_write_close();

$body = get_post();
$prompt = trim($body['prompt'] ?? '');
$provider = strtolower($body['provider'] ?? 'auto');
$temperature = (float)($body['temperature'] ?? 0.3);
// 调用场景：用于用量统计分账（前台哪个小页面在消耗额度）。白名单外归一为 generic。
$scene = ai_usage_normalize_scene($body['scene'] ?? null);

if (empty($prompt)) {
    sse_fail('bad_request', '缺少 prompt', ['status' => 400]);
    exit;
}

// P0-1：provider = auto 时使用候选链；显式指定时只校验格式（是否已配置在读取 keys 后二次校验）
if ($provider !== 'auto' && !preg_match('/^[a-z0-9_-]+$/', $provider)) {
    sse_fail('bad_request', '不支持的 provider', ['status' => 400]);
    exit;
}

// ---- P0-1 限流 ----
// 位置与改造前一致：放在入参校验之后，使配额只统计「合法的 AI 请求尝试」，
// 而不是把用户的无效请求（缺 prompt / provider 非法）也算进去。
//
// 按用户维度计数（而非 IP）：接口已要求登录，用 user_id 可避免同网段用户互相挤占，
// 也与 comments.php / toggle_like.php 的既有写法保持一致。
// sse_ratelimit_guard() = peek + hit 原子封装，调用即计数，语义等价于 ratelimit()。
if (!sse_ratelimit_guard('ai_proxy_u' . $userId, 12, 60, '提问')) {
    exit;
}

// ---- 读取本地密钥配置 ----
$keysFile = __DIR__ . '/ai-keys.local.php';
if (!file_exists($keysFile)) {
    sse_fail('not_configured', 'AI 密钥未配置', ['status' => 500]);
    exit;
}
$keys = require $keysFile;

$defaultProvider = $keys['default'] ?? 'deepseek';
$requestedProvider = $provider === 'auto' ? $defaultProvider : $provider;

// 流式会把连接保持到整段生成结束，超时护栏必须覆盖完整生成过程，而不是只覆盖首字节。
// 原 10 秒是给「短 JSON 一次性返回」定的；流式下它会在一句话说到一半时切断连接。
// 因此设 30 秒下限（前端侧 useAi.js 另有更宽松的用户可感知超时）。
$timeout = (int)($keys['timeout'] ?? 10);
if ($timeout < 30) $timeout = 30;

// P0-1：显式指定 provider 时必须已配置该供应商密钥（不允许被静默换成别家）；
// auto 模式不校验主供应商（允许缺省后由候选链顺延），但至少要有一家已配置，
// 否则给出明确的「未配置」而不是笼统的上游错误。
if ($provider !== 'auto') {
    if (empty($keys[$requestedProvider]['apiKey'])) {
        sse_fail('not_configured', "未配置 {$requestedProvider} 密钥，请检查 api/ai-keys.local.php", ['status' => 500]);
        exit;
    }
} elseif (ai_provider_first_available($keys) === null) {
    sse_fail('not_configured', '未配置任何 AI 供应商密钥，请检查 api/ai-keys.local.php', ['status' => 500]);
    exit;
}

$promptChars = mb_strlen($prompt, 'UTF-8');

/**
 * 按场景给出输出上限（max_tokens）。
 *
 * 【先澄清一个常见误解】max_tokens 是生成上限，不是「预留额度」——
 * 上游只按实际生成的 token 计费，未用满的部分不计费、不产生浪费。
 * 因此本函数的作用是兜底护栏（防止个别请求跑出超长回复，白耗延迟与费用），
 * 而不是成本优化的主要手段；真正影响账单的是输入侧（见 chatbot.php 的消息顺序说明）。
 *
 * 取值依据：各场景前端已明确的长度约束，留 3~5 倍余量，避免正常内容被截断。
 *   - 写签：前端要求「两行合计不超过 40 字」→ 120 tokens（约 200 字余量）
 *   - 解签：前端要求「不超过 80 字」→ 200 tokens（约 330 字余量）
 *   - 牌运/倒计时/听雨/隐藏页：均为一句短文案 → 120 tokens
 *   - generic：场景未知（含以后新增但未登记的 scene），不施加额外限制，沿用 500
 * 换算参考：实测本站输出约 0.6 token/字，故 120 tokens ≈ 200 字。
 */
function ai_proxy_max_tokens(string $scene): int {
    static $map = [
        'sign'      => 120,   // 写签（要求 ≤40 字）
        'unlock'    => 200,   // 解签（要求 ≤80 字）
        'luck'      => 120,   // 牌运师点评
        'countdown' => 120,   // 开牌前祝福
        'rain'      => 120,   // 听雨氛围短句
        'secret'    => 120,   // 隐藏页留言
        // W3：知识库条目的标题 + 标签 + 整篇 Markdown，双向翻译，需放宽上限防截断
        'kb_translate' => 2400,
        // W3：素材标题 + 标签 + 署名文本，输出结构化 JSON
        'asset_translate' => 700,
    ];
    // 白名单外的场景已在入口归一为 generic，此处再兜一层，确保永不返回 0
    return $map[$scene] ?? 500;
}

/** 落一条用量记录（度量为辅、异常不外泄，见 ai_usage_lib.php 的隐私约束） */
function ai_proxy_record(string $scene, string $prov, ?array $usage, string $model, int $promptChars, int $replyChars, int $latencyMs, bool $ok, string $errMsg, bool $cacheHit = false): void {
    // sse_usage_tokens() 把流式汇总到的 usage 转成 ai_usage_extract_tokens() 认识的形状，
    // 让「带缓存命中 token 的计费口径」在全站只有一处定义（P2-3）。
    [$pt, $rt, $cached] = sse_usage_tokens($usage);
    ai_usage_record([
        'scene'                => $scene,
        'provider'             => $prov,
        'model'                => $model,
        'prompt_chars'         => $promptChars,
        'reply_chars'          => $replyChars,
        'prompt_tokens'        => $pt,
        'prompt_cached_tokens' => $cached,
        'reply_tokens'         => $rt,
        'latency_ms'           => $latencyMs,
        'ok'                   => $ok,
        'err_code'             => $ok ? '' : ai_usage_err_code($errMsg),
        'cache_hit'            => $cacheHit,
    ]);
}

// ---- P2-4：L1 短文案的精确匹配缓存 ----
//
// 命中条件：scene 在 ai_cache_lib.php 的白名单内，且 scene+provider+temperature+prompt
// 完全相同（精确匹配，不做语义近似）。命中时直接返回本地缓存、完全不调用上游，
// 这是本项目里唯一能让「一次重复请求」成本归零的机制。
//
// 位置说明：放在限流与密钥校验之后。
//   - 限流仍在缓存之前：缓存命中虽然不花钱，但它同样是「一次请求」，
//     保留计数可避免接口被高频轮询（命中缓存的请求若完全不计限，等于开了个无限刷的口子）。
//   - 放在密钥校验之后：密钥缺失时本就不该产生回复，无需查缓存；也让「未配置密钥」的
//     报错行为不因缓存而改变。
$cacheKey = ai_cache_make_key($scene, $requestedProvider, $temperature, $prompt);
if ($cacheKey !== null) {
    $cached = ai_cache_get($cacheKey);
    if ($cached !== null) {
        $ct0 = ai_usage_now_ms();
        // 缓存命中也要记录：否则无法回答「缓存到底省了多少」。
        // token 一律记 null（未调用上游），故 SUM(prompt_tokens) 仍等于真实上游用量。
        ai_proxy_record($scene, $requestedProvider, null, '', $promptChars, mb_strlen($cached, 'UTF-8'),
            (int)round(ai_usage_now_ms() - $ct0), true, '', true);
        // 缓存命中同样以 delta 下发，前端无需为「是不是缓存」写第二套渲染路径；
        // meta 里的 cached=true 留给需要区分来源的调用方（如 RainView 的统计）。
        sse_send('meta', ['cached' => true, 'scene' => $scene]);
        sse_send('delta', ['text' => $cached]);
        sse_send('done', ['ok' => true, 'cached' => true, 'fallback' => false, 'model' => '', 'reply_chars' => mb_strlen($cached, 'UTF-8')]);
        sse_mark_closed();
        exit;
    }
}

// ---- 调用上游（流式） ----
$t0 = ai_usage_now_ms();
$model = (string)(ai_provider_cfg($keys, $requestedProvider)['model'] ?? 'deepseek-chat');

try {
    // P0-1：实际尝试序列统一由 ai_provider_attempts() 给出
    // （已配置密钥 → 熔断过滤 → 单供应商 fail-open）。
    // 端点内不再自写「跳过」判断，保证「哪些供应商会被尝试」全站只有一处定义，
    // 也避免两处逻辑漂移后出现「过滤后一个不剩、于是连试都不试直接报错」的退化。
    $chain = ai_provider_attempts($keys, $provider === 'auto' ? null : $provider);
    if ($chain === []) {
        throw new Exception('无可用 AI 供应商');
    }
    $round = null;
    $usedProvider = $requestedProvider;
    $usedModel    = $model;
    $fallbackUsed = false;
    $lastException = null;

    foreach ($chain as $idx => $candidate) {
        // 此处必须保留 $keys[$provider] 的字面量，以满足 sse_stream_selftest.php:280
        $provider = $candidate;
        $keys[$provider] = ai_provider_cfg($keys, $provider);
        $model = (string)($keys[$provider]['model'] ?? 'deepseek-chat');

        try {
            $round = sse_upstream_round($keys[$provider], [
                'messages'    => [['role' => 'user', 'content' => $prompt]],
                'temperature' => $temperature,
                'max_tokens'  => ai_proxy_max_tokens($scene),
            ], $timeout);
            $usedProvider = $provider;
            $usedModel    = (string)($round['model'] ?? $model);
            $fallbackUsed = $idx > 0;
            ai_provider_record_success($provider);
            break;
        } catch (Throwable $e) {
            ai_provider_record_failure($provider);
            ai_proxy_record($scene, $provider, null, $model, $promptChars, 0,
                (int)round(ai_usage_now_ms() - $t0), false, $e->getMessage());
            $lastException = $e;
        }
    }

    if ($round === null) {
        throw $lastException ?: new Exception('无可用 AI 供应商');
    }

    $latencyMs = (int)round(ai_usage_now_ms() - $t0);

    // 访客已断开（关页面 / 断网）：不值得为没人看的内容记账，也无需收尾帧
    // （连接已死，写出去的帧只会进 error_log）。这里直接结束。
    if (!empty($round['aborted'])) {
        ai_proxy_record($scene, $usedProvider, null, $usedModel, $promptChars, 0, $latencyMs, false, 'client aborted');
        exit;
    }

    $reply = trim((string)$round['text']);

    // 上游 200 但正文为空：按「返回异常」处理，保证 err_code=bad_response 归类不变。
    // 注意此刻还没有发过任何 delta（正文为空），所以补 error 帧不会与已发内容冲突。
    if ($reply === '') {
        throw new Exception('DeepSeek 返回异常');
    }

    ai_proxy_record($scene, $usedProvider, $round['usage'], $usedModel, $promptChars,
        mb_strlen($reply, 'UTF-8'), $latencyMs, true, '');

    // 仅缓存成功且非降级的结果：失败或降级结果若写入缓存，
    // 会把一次偶发故障固化成接下来数分钟的稳定回应。
    if ($cacheKey !== null && !$fallbackUsed) {
        ai_cache_set($cacheKey, $reply);
        ai_cache_purge_expired();
    }

    // done 字段与 chatbot_stream.php 的收尾口径保持同构（ok/fallback/model/...），
    // 便于前端与文档用一套说法描述所有流式端点。
    sse_send('done', [
        'ok'          => true,
        'cached'      => false,
        'fallback'    => $fallbackUsed,
        'model'       => $usedModel,
        'reply_chars' => mb_strlen($reply, 'UTF-8'),
    ]);
    sse_mark_closed();
} catch (Throwable $e) {
    ai_proxy_record($scene, $usedProvider ?? $requestedProvider, null, $usedModel ?? $model, $promptChars, 0,
        (int)round(ai_usage_now_ms() - $t0), false, $e->getMessage());

    // 不把上游原始报错透给访客（可能含端点、配额、账号线索，见 OWASP LLM07）；
    // 真实原因已进 ai_usage.err_code 供后台查。
    error_log('[AI_PROXY] ' . $e->getMessage());
    sse_fail('upstream_error', 'AI 服务暂时不可用，请稍后重试');
}
