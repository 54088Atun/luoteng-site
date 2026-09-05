<?php
/**
 * AI 智能客服（AI-01）
 * POST /api/chatbot.php
 * 参数: { message: string, history?: array }
 * 公开接口（无需登录），带限流；密钥不暴露给前端。
 */
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('请求方式不支持', null, 405);
}

// 公开接口限流：每 IP 每分钟 10 条
ratelimit('chatbot', 10, 60);

$body = get_post();
$message = trim((string)($body['message'] ?? ''));
if ($message === '') {
    json_error('请输入问题');
}
if (mb_strlen($message, 'UTF-8') > 500) {
    json_error('问题过长，请控制在 500 字以内');
}

$history = $body['history'] ?? [];
if (!is_array($history)) {
    $history = [];
}
// 只保留最近 6 轮，控制 token
$history = array_slice($history, -12);

$keysFile = __DIR__ . '/ai-keys.local.php';
if (!file_exists($keysFile)) {
    // 未配置 AI 密钥：返回 FAQ 兜底回复
    json_success([
        'reply'      => faqFallback($message),
        'fallback'   => true,
        'configured' => false,
    ]);
}

$keys = require $keysFile;
// 仅保留 DeepSeek：无可用 Key 时走 FAQ 兜底（不报错，客服窗口始终可用）
if (empty($keys['deepseek']['apiKey'])) {
    json_success([
        'reply'      => faqFallback($message),
        'fallback'   => true,
        'configured' => false,
    ]);
}
$defaultProvider = $keys['default'] ?? 'deepseek';
$timeout = (int)($keys['timeout'] ?? 12);

// 加载站点配置，构建系统提示词
$cfg = require __DIR__ . '/../config/site_config.php';
$settingsFile = __DIR__ . '/../site_settings.json';
if (file_exists($settingsFile)) {
    $s = json_decode(file_get_contents($settingsFile), true);
    if (is_array($s)) {
        $cfg = array_merge($cfg, $s);
    }
}

$studioName = $cfg['sub_title'] ?? '陆筒工作室';
$domain = $cfg['domain'] ?? 'luoteng.top';
$contactQq = $cfg['contact_qq_group'] ?? ($cfg['contact']['qq_group'] ?? '');
$contactEmail = $cfg['contact_email'] ?? '';

$systemPrompt = buildSystemPrompt($studioName, $domain, $contactQq, $contactEmail);

try {
    $reply = chatCompletion($systemPrompt, $history, $message, $keys, $defaultProvider, $timeout);
    json_success(['reply' => $reply, 'configured' => true]);
} catch (Exception $e) {
    // 模型失败时兜底 FAQ，保证客服窗口始终可用
    json_success([
        'reply'      => faqFallback($message),
        'fallback'   => true,
        'configured' => true,
        'error'      => $e->getMessage(),
    ]);
}

function buildSystemPrompt(string $studio, string $domain, string $qq, string $email): string {
    $contact = [];
    if ($qq) $contact[] = "QQ 群：{$qq}";
    if ($email) $contact[] = "联系邮箱：{$email}";
    $contactLine = $contact ? implode('；', $contact) : '可通过站点底部备案信息或留言板联系站长';

    return <<<PROMPT
你是「{$studio}」官网（{$domain}）的智能客服「小筒」。

【你的职责】
1. 回答访客关于网站内容、作品、小页面、小游戏的问题。
2. 语气亲切、简洁、口语化，像朋友聊天，回复控制在 150 字以内。
3. 只回答与本站相关的问题；与本站无关的问题，礼貌引导回站点内容。

【网站已知信息】
- 站点定位：{$studio} 是一处收纳设计、网页实验与零碎灵感的数字自留地，含作品集、互动小页面（每日一筒、告白墙、心情板、牌运测试等）、经典小游戏合集、一键麻将。
- 作品集：/gallery，展示插画、设计、漫画等分类作品。
- 小页面入口：/extras；小游戏合集：/games；麻将大厅：/games/mahjong（需登录）。
- 联系方式：{$contactLine}。
- 登录/注册：点击右上角「登录」「注册」；忘记登录态可重新登录。
- 内容无法访问：可能站长正在维护或作品已下架，可稍后再试。

【规则】
- 不要编造不存在的功能或链接。
- 不知道的问题，诚实说「这个我还不太清楚」，并建议访客通过联系方式找站长。
- 不要输出 Markdown 标题、代码块或长段落，用短句即可。
PROMPT;
}

function chatCompletion(string $system, array $history, string $userMsg, array $keys, string $provider, int $timeout): string {
    $messages = [['role' => 'system', 'content' => $system]];
    foreach ($history as $turn) {
        $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
        $content = trim((string)($turn['content'] ?? ''));
        if ($content !== '') {
            $messages[] = ['role' => $role, 'content' => mb_substr($content, 0, 500)];
        }
    }
    $messages[] = ['role' => 'user', 'content' => $userMsg];

    if ($provider === 'gemini' && isset($keys['gemini'])) {
        return callGeminiChat($messages, $keys['gemini'], $timeout);
    }
    if (isset($keys['deepseek'])) {
        return callDeepSeekChat($messages, $keys['deepseek'], $timeout);
    }
    if (isset($keys['gemini'])) {
        return callGeminiChat($messages, $keys['gemini'], $timeout);
    }
    throw new Exception('未配置可用的 AI 提供商');
}

function callDeepSeekChat(array $messages, array $cfg, int $timeout): string {
    $payload = json_encode([
        'model'       => $cfg['model'] ?? 'deepseek-chat',
        'messages'    => $messages,
        'temperature' => 0.5,
        'max_tokens'  => 400,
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
    $reply = $data['choices'][0]['message']['content'] ?? '';
    if ($reply === '') throw new Exception('DeepSeek 返回异常');
    return trim($reply);
}

function callGeminiChat(array $messages, array $cfg, int $timeout): string {
    // 转换 OpenAI 消息格式为 Gemini contents
    $contents = [];
    $systemInstruction = null;
    foreach ($messages as $m) {
        if ($m['role'] === 'system') {
            $systemInstruction = ['parts' => [['text' => $m['content']]]];
        } else {
            $role = $m['role'] === 'assistant' ? 'model' : 'user';
            $contents[] = ['role' => $role, 'parts' => [['text' => $m['content']]]];
        }
    }
    $payloadArr = [
        'contents'         => $contents,
        'generationConfig' => [
            'temperature'     => 0.5,
            'maxOutputTokens' => 400,
        ],
    ];
    if ($systemInstruction) {
        $payloadArr['systemInstruction'] = $systemInstruction;
    }

    $url = $cfg['endpoint'] . '?key=' . urlencode($cfg['apiKey']);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payloadArr, JSON_UNESCAPED_UNICODE),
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
    $reply = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if ($reply === '') throw new Exception('Gemini 返回异常');
    return trim($reply);
}

/**
 * 未配置 AI 或调用失败时的关键词 FAQ 兜底
 */
function faqFallback(string $msg): string {
    $kw = [
        ['作品', '画廊', 'gallery', '插画', '设计'],
        ['游戏', '小游戏', 'game', '玩'],
        ['麻将', 'mahjong'],
        ['登录', '注册', '账号', '密码'],
        ['联系', '邮箱', 'qq', '反馈', '站长'],
        ['告白', '心情', '小页面', '每日一筒', '牌运'],
        ['你好', 'hi', 'hello', '在吗'],
    ];
    $answers = [
        '作品集在「作品集」页面（/gallery），可以浏览插画、设计等作品，点进去看详情哦～',
        '小游戏合集在 /games，有贪吃蛇、俄罗斯方块等经典小游戏；互动小页面在 /extras。',
        '一键麻将在 /games/mahjong，需要先登录账号才能进入大厅和朋友联机。',
        '登录/注册点右上角按钮就行。如果登录后仍提示未登录，可能是会话过期，刷新页面重新登录试试。',
        '联系站长可以通过站点底部的邮箱，或在告白墙/反馈处留言，站长会看到的～',
        '互动小页面都在 /extras，包括每日一筒、告白墙、心情板、牌运测试等，欢迎去玩玩！',
        '你好呀！我是小筒，陆筒工作室的智能客服。有什么想了解的可以问我，比如作品、小游戏、怎么登录等。',
    ];
    $lower = mb_strtolower($msg);
    foreach ($kw as $i => $words) {
        foreach ($words as $w) {
            if (mb_strpos($lower, mb_strtolower($w)) !== false) {
                return $answers[$i];
            }
        }
    }
    return '这个我还不太清楚呢～你可以问问我关于作品集、小游戏、麻将、登录或者联系站长的问题，也可以在站点留言找站长。';
}
