<?php
/**
 * AI 代理接口
 * 前端不再直接调用 DeepSeek / Gemini，统一由后端代理
 * POST /api/ai-proxy.php
 * 参数: prompt, provider(可选), temperature(可选), scene(可选)
 *
 * 防护与可观测性：
 *   - 需登录；按用户维度限流（P0-1），防止单账号无上限刷上游；
 *   - 每次上游调用记录用量到 ai_usage（P0-2，仅度量指标，不含对话正文）。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ai_usage_lib.php';
require_once __DIR__ . '/ai_cache_lib.php';   // P2-4：L1 短文案精确匹配缓存

// 可选：要求登录，防止接口被滥用
if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}

$body = get_post();
$prompt = trim($body['prompt'] ?? '');
$provider = strtolower($body['provider'] ?? 'deepseek');
$temperature = (float)($body['temperature'] ?? 0.3);
// 调用场景：用于用量统计分账（前台哪个小页面在消耗额度）。白名单外归一为 generic。
$scene = ai_usage_normalize_scene($body['scene'] ?? null);

if (empty($prompt)) {
    json_out(['ok' => false, 'msg' => '缺少 prompt'], 400);
}

if (!in_array($provider, ['deepseek', 'gemini', 'auto'], true)) {
    json_out(['ok' => false, 'msg' => '不支持的 provider'], 400);
}

// P0-1 限流：放在**入参校验之后**，使配额只统计「合法的 AI 请求尝试」，
// 而不是把用户的无效请求（缺 prompt / provider 非法）也算进去。
//
// 按用户维度计数（而非 IP）：接口已要求登录，用 user_id 可避免同网段用户互相挤占，
// 也与 comments.php / toggle_like.php 的既有写法保持一致。
// 说明：ratelimit() 会立即记数并直接 json_out(429)，因此调用它即代表本次请求已计数。
ratelimit('ai_proxy_u' . (int)$_SESSION['user_id'], 12, 60);

// 读取本地密钥配置
$keysFile = __DIR__ . '/ai-keys.local.php';
if (!file_exists($keysFile)) {
    json_out(['ok' => false, 'msg' => 'AI 密钥未配置'], 500);
}
$keys = require $keysFile;

$defaultProvider = $keys['default'] ?? 'deepseek';
$timeout = (int)($keys['timeout'] ?? 10);

if ($provider === 'auto') {
    $provider = $defaultProvider;
}

// 当前仅配置 DeepSeek：其它 provider 直接拒绝
if (!isset($keys[$provider]['apiKey']) || $keys[$provider]['apiKey'] === '') {
    json_out(['ok' => false, 'msg' => "未配置 {$provider} 密钥，请检查 api/ai-keys.local.php"], 500);
}

$promptChars = mb_strlen($prompt, 'UTF-8');

/**
 * 按场景给出输出上限（max_tokens）。
 *
 * 【先澄清一个常见误解】max_tokens 是**生成上限**，不是「预留额度」——
 * 上游只按实际生成的 token 计费，未用满的部分不计费、不产生浪费。
 * 因此本函数的作用是**兜底护栏**（防止个别请求跑出超长回复，白耗延迟与费用），
 * 而**不是**成本优化的主要手段；真正影响账单的是输入侧（见 chatbot.php 的消息顺序说明）。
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
    ];
    // 白名单外的场景已在入口归一为 generic，此处再兜一层，确保永不返回 0
    return $map[$scene] ?? 500;
}

/**
 * 统一的上游调用 + 用量记录。
 *
 * 每次**上游尝试**记一行（失败也记），这样失败重试的成本也能被看到；
 * 若走备用 provider 降级，会产生第二行，属预期行为。
 *
 * @param array|null $meta 出参：由调用函数回填 model 与上游 usage
 */
function ai_proxy_invoke(string $prov, array $cfg, string $prompt, float $temperature, int $timeout, int $promptChars, string $scene, ?array &$meta): string {
    $t0 = ai_usage_now_ms();
    $maxTokens = ai_proxy_max_tokens($scene);
    try {
        if ($prov === 'deepseek') {
            $reply = callDeepSeek($prompt, $temperature, $cfg, $timeout, $maxTokens, $meta);
        } else {
            $reply = callGemini($prompt, $temperature, $cfg, $timeout, $maxTokens, $meta);
        }
    } catch (Throwable $e) {
        ai_proxy_record($scene, $prov, $meta, $promptChars, 0, (int)round(ai_usage_now_ms() - $t0), false, $e->getMessage());
        throw $e;
    }
    ai_proxy_record($scene, $prov, $meta, $promptChars, mb_strlen($reply, 'UTF-8'), (int)round(ai_usage_now_ms() - $t0), true, '');
    return $reply;
}

/** 落一条用量记录（度量为辅、异常不外泄，见 ai_usage_lib.php 的隐私约束） */
function ai_proxy_record(string $scene, string $prov, ?array $meta, int $promptChars, int $replyChars, int $latencyMs, bool $ok, string $errMsg, bool $cacheHit = false): void {
    [$pt, $rt, $cached] = ai_usage_extract_tokens($meta['payload'] ?? null);
    ai_usage_record([
        'scene'                => $scene,
        'provider'             => $prov,
        'model'                => (string)($meta['model'] ?? ''),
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

// ============ P2-4：L1 短文案的精确匹配缓存 ============
//
// 命中条件：scene 在 ai_cache_lib.php 的白名单内，且 scene+provider+temperature+prompt
// 完全相同（精确匹配，不做语义近似）。命中时**直接返回本地缓存、完全不调用上游**，
// 这是本项目里唯一能让「一次重复请求」成本归零的机制。
//
// 位置说明：放在限流与密钥校验**之后**。
//   - 限流仍在缓存之前：缓存命中虽然不花钱，但它同样是「一次请求」，
//     保留计数可避免接口被高频轮询（命中缓存的请求若完全不计限，等于开了个无限刷的口子）。
//   - 放在密钥校验之后：密钥缺失时本就不该产生回复，无需查缓存；也让「未配置密钥」的
//     报错行为不因缓存而改变。
$cacheKey = ai_cache_make_key($scene, $provider, $temperature, $prompt);
if ($cacheKey !== null) {
    $cached = ai_cache_get($cacheKey);
    if ($cached !== null) {
        $ct0 = ai_usage_now_ms();
        // 缓存命中也要记录：否则无法回答「缓存到底省了多少」。
        // token 一律记 null（未调用上游），故 SUM(prompt_tokens) 仍等于真实上游用量。
        ai_proxy_record($scene, $provider, null, $promptChars, mb_strlen($cached, 'UTF-8'),
            (int)round(ai_usage_now_ms() - $ct0), true, '', true);
        json_out(['ok' => true, 'reply' => $cached, 'cached' => true]);
    }
}

$meta = null;
try {
    $reply = ai_proxy_invoke($provider, $keys[$provider], $prompt, $temperature, $timeout, $promptChars, $scene, $meta);
    // 仅缓存**成功且非降级**的结果：失败或降级结果若写入缓存，
    // 会把一次偶发故障固化成接下来数分钟的稳定回应。
    if ($cacheKey !== null) {
        ai_cache_set($cacheKey, $reply);
        ai_cache_purge_expired();
    }
    json_out(['ok' => true, 'reply' => $reply]);
} catch (Exception $e) {
    // 如果 DeepSeek 失败且默认不是 gemini，尝试降级
    if ($provider === 'deepseek' && $defaultProvider !== 'deepseek' && isset($keys['gemini'])) {
        try {
            $meta2 = null;
            $reply = ai_proxy_invoke('gemini', $keys['gemini'], $prompt, $temperature, $timeout, $promptChars, $scene, $meta2);
            json_out(['ok' => true, 'reply' => $reply, 'fallback' => true]);
        } catch (Exception $e2) {
            json_out(['ok' => false, 'msg' => $e2->getMessage()], 502);
        }
    }
    json_out(['ok' => false, 'msg' => $e->getMessage()], 502);
}

/**
 * 调用 DeepSeek。
 * @param array|null $meta 出参：回填 model 与原始响应（供提取 usage token）
 */
function callDeepSeek(string $prompt, float $temperature, array $cfg, int $timeout, int $maxTokens, ?array &$meta = null): string {
    $model = $cfg['model'] ?? 'deepseek-chat';
    $payload = json_encode([
        'model'       => $model,
        'messages'    => [['role' => 'user', 'content' => $prompt]],
        'temperature' => $temperature,
        'max_tokens'  => $maxTokens,
    ], JSON_UNESCAPED_UNICODE);
    $meta = ['model' => $model];

    $ch = curl_init($cfg['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $cfg['apiKey'],
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $response = curl_exec($ch);
    $err = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) {
        throw new Exception('DeepSeek 请求失败: ' . $err);
    }
    if ($httpCode !== 200) {
        throw new Exception('DeepSeek HTTP ' . $httpCode . ': ' . mb_strimwidth((string)$response, 0, 200));
    }

    $data = json_decode((string)$response, true);
    // 上游 usage 是 token 计费的唯一可信来源（不自行估算）
    $meta['payload'] = is_array($data) ? $data : null;
    if (empty($data['choices'][0]['message']['content'])) {
        throw new Exception('DeepSeek 返回异常');
    }
    return trim($data['choices'][0]['message']['content']);
}

/**
 * 调用 Gemini。
 * @param array|null $meta 出参：回填 model 与原始响应（供提取 usage token）
 */
function callGemini(string $prompt, float $temperature, array $cfg, int $timeout, int $maxTokens, ?array &$meta = null): string {
    $model = $cfg['model'] ?? 'gemini';
    $url = $cfg['endpoint'] . '?key=' . urlencode($cfg['apiKey']);
    $payload = json_encode([
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [
            'temperature'     => $temperature,
            'maxOutputTokens' => $maxTokens,
        ],
    ], JSON_UNESCAPED_UNICODE);
    $meta = ['model' => $model];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $response = curl_exec($ch);
    $err = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) {
        throw new Exception('Gemini 请求失败: ' . $err);
    }
    if ($httpCode !== 200) {
        throw new Exception('Gemini HTTP ' . $httpCode . ': ' . mb_strimwidth((string)$response, 0, 200));
    }

    $data = json_decode((string)$response, true);
    $meta['payload'] = is_array($data) ? $data : null;
    if (empty($data['candidates'][0]['content']['parts'][0]['text'])) {
        throw new Exception('Gemini 返回异常');
    }
    return trim($data['candidates'][0]['content']['parts'][0]['text']);
}
