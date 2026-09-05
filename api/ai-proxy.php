<?php
/**
 * AI 代理接口
 * 前端不再直接调用 DeepSeek / Gemini，统一由后端代理
 * POST /api/ai-proxy.php
 * 参数: prompt, provider(可选), temperature(可选)
 */
require_once __DIR__ . '/config.php';

// 可选：要求登录，防止接口被滥用
if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}

$body = get_post();
$prompt = trim($body['prompt'] ?? '');
$provider = strtolower($body['provider'] ?? 'deepseek');
$temperature = (float)($body['temperature'] ?? 0.3);

if (empty($prompt)) {
    json_out(['ok' => false, 'msg' => '缺少 prompt'], 400);
}

if (!in_array($provider, ['deepseek', 'gemini', 'auto'], true)) {
    json_out(['ok' => false, 'msg' => '不支持的 provider'], 400);
}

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

try {
    if ($provider === 'deepseek') {
        $reply = callDeepSeek($prompt, $temperature, $keys['deepseek'], $timeout);
    } else {
        $reply = callGemini($prompt, $temperature, $keys['gemini'], $timeout);
    }
    json_out(['ok' => true, 'reply' => $reply]);
} catch (Exception $e) {
    // 如果 DeepSeek 失败且默认不是 gemini，尝试降级
    if ($provider === 'deepseek' && $defaultProvider !== 'deepseek' && isset($keys['gemini'])) {
        try {
            $reply = callGemini($prompt, $temperature, $keys['gemini'], $timeout);
            json_out(['ok' => true, 'reply' => $reply, 'fallback' => true]);
        } catch (Exception $e2) {
            json_out(['ok' => false, 'msg' => $e2->getMessage()], 502);
        }
    }
    json_out(['ok' => false, 'msg' => $e->getMessage()], 502);
}

function callDeepSeek(string $prompt, float $temperature, array $cfg, int $timeout): string {
    $payload = json_encode([
        'model'       => $cfg['model'] ?? 'deepseek-chat',
        'messages'    => [['role' => 'user', 'content' => $prompt]],
        'temperature' => $temperature,
        'max_tokens'  => 500,
    ], JSON_UNESCAPED_UNICODE);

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
        throw new Exception('DeepSeek HTTP ' . $httpCode . ': ' . mb_strimwidth($response, 0, 200));
    }

    $data = json_decode($response, true);
    if (empty($data['choices'][0]['message']['content'])) {
        throw new Exception('DeepSeek 返回异常');
    }
    return trim($data['choices'][0]['message']['content']);
}

function callGemini(string $prompt, float $temperature, array $cfg, int $timeout): string {
    $url = $cfg['endpoint'] . '?key=' . urlencode($cfg['apiKey']);
    $payload = json_encode([
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [
            'temperature'     => $temperature,
            'maxOutputTokens' => 500,
        ],
    ], JSON_UNESCAPED_UNICODE);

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
        throw new Exception('Gemini HTTP ' . $httpCode . ': ' . mb_strimwidth($response, 0, 200));
    }

    $data = json_decode($response, true);
    if (empty($data['candidates'][0]['content']['parts'][0]['text'])) {
        throw new Exception('Gemini 返回异常');
    }
    return trim($data['candidates'][0]['content']['parts'][0]['text']);
}
