<?php
/**
 * AI 文案助手（AI-02）
 * POST /api/admin/ai_writer.php
 * 参数: { action: 'polish'|'expand'|'simplify', text: string, context?: string }
 * 需管理员登录，结果由管理员确认后再发布（前端不自动替换，需点击采纳）。
 */
require __DIR__ . '/../config.php';

require_admin();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('请求方式不支持', null, 405);
}

// 限流：每管理员每分钟 8 次，防止批量刷 token
ratelimit('ai_writer', 8, 60);

$body = get_post();
$action = $body['action'] ?? '';
$text = trim((string)($body['text'] ?? ''));
$context = trim((string)($body['context'] ?? ''));

$allowed = ['polish', 'expand', 'simplify'];
if (!in_array($action, $allowed, true)) {
    json_error('不支持的操作');
}
if ($text === '') {
    json_error('请先输入文案内容');
}
if (mb_strlen($text, 'UTF-8') > 2000) {
    json_error('文案过长，请控制在 2000 字以内');
}

$keysFile = __DIR__ . '/../ai-keys.local.php';
if (!file_exists($keysFile)) {
    json_error('AI 密钥未配置：请在服务器 api/ai-keys.local.php 填入 DeepSeek API Key');
}
$keys = require $keysFile;
if (empty($keys['deepseek']['apiKey'])) {
    json_error('AI 密钥未配置：请在服务器 api/ai-keys.local.php 的 deepseek.apiKey 填入真实 Key');
}
$defaultProvider = $keys['default'] ?? 'deepseek';
$timeout = (int)($keys['timeout'] ?? 20);

$instructions = [
    'polish'   => '请润色下面的文案：修正语病、优化表达、让语气更自然流畅，保持原意和篇幅基本不变，不要增加事实。',
    'expand'   => '请扩写下面的文案：在保持原意的基础上补充细节、让内容更丰满有吸引力，篇幅可增加 50%~100%，不要编造不实信息。',
    'simplify' => '请精简下面的文案：去掉冗余、提炼重点，让表达更简洁清晰，保留核心信息，篇幅缩短到原文的一半以内。',
];

$contextLine = $context !== '' ? "使用场景：{$context}\n" : '';
$prompt = $instructions[$action] . "\n"
    . $contextLine
    . "只输出修改后的文案本身，不要任何解释、前后缀或 Markdown 标记。\n\n"
    . "原文：\n" . $text;

try {
    $messages = [
        ['role' => 'system', 'content' => '你是一个中文文案编辑助手，擅长让文字更通顺、更有吸引力。只返回修改后的正文。'],
        ['role' => 'user', 'content' => $prompt],
    ];

    $reply = null;
    if ($defaultProvider === 'gemini' && isset($keys['gemini'])) {
        $reply = callGeminiWrite($messages, $keys['gemini'], $timeout);
    } elseif (isset($keys['deepseek'])) {
        $reply = callDeepSeekWrite($messages, $keys['deepseek'], $timeout);
    } elseif (isset($keys['gemini'])) {
        $reply = callGeminiWrite($messages, $keys['gemini'], $timeout);
    }

    if ($reply === null || trim($reply) === '') {
        json_error('AI 返回为空，请稍后重试');
    }

    admin_log('ai_writer', 'AI 文案助手：' . $action);
    json_success(['text' => trim($reply)]);
} catch (Exception $e) {
    error_log('[ai_writer] ' . $e->getMessage());
    json_error('AI 服务暂时不可用，请稍后重试');
}

function callDeepSeekWrite(array $messages, array $cfg, int $timeout): string {
    $payload = json_encode([
        'model'       => $cfg['model'] ?? 'deepseek-chat',
        'messages'    => $messages,
        'temperature' => 0.6,
        'max_tokens'  => 1200,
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

    if ($err) throw new Exception('DeepSeek 请求失败: ' . $err);
    if ($httpCode !== 200) throw new Exception('DeepSeek HTTP ' . $httpCode);

    $data = json_decode($response, true);
    return trim($data['choices'][0]['message']['content'] ?? '');
}

function callGeminiWrite(array $messages, array $cfg, int $timeout): string {
    $contents = [];
    foreach ($messages as $m) {
        $role = $m['role'] === 'assistant' ? 'model' : 'user';
        $contents[] = ['role' => $role, 'parts' => [['text' => $m['content']]]];
    }
    $payload = json_encode([
        'contents'         => $contents,
        'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 1200],
    ], JSON_UNESCAPED_UNICODE);

    $url = $cfg['endpoint'] . '?key=' . urlencode($cfg['apiKey']);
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

    if ($err) throw new Exception('Gemini 请求失败: ' . $err);
    if ($httpCode !== 200) throw new Exception('Gemini HTTP ' . $httpCode);

    $data = json_decode($response, true);
    return trim($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
}
