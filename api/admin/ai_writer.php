<?php
/**
 * AI 文案助手（AI-02）—— SSE 流式
 * POST /api/admin/ai_writer.php
 * 参数: { action: 'polish'|'expand'|'simplify'|'translate_en'|'translate_ja'|'extract_tags'|'image_meta', text: string, context?: string }
 * 响应: text/event-stream，事件名仅限 delta / error / done（契约见 api/sse_stream_lib.php）
 * 需管理员登录，结果由管理员确认后再发布（前端不自动替换，需点击采纳）。
 *
 * ==================== P0-17：为什么改成流式 ====================
 * 改造前本接口要等上游整段生成完才 json_success，而润色/扩写这类几百字的任务
 * 在后台会卡 5~15 秒、期间只是一个转圈。改流式后文字边生成边显示，管理员能立刻
 * 看出「跑偏了」并中止重试，感知延迟与「小筒」客服（chatbot_stream.php）一致。
 *
 * 传输层细节（覆盖 JSON 头 / 关缓冲 / 守卫 / 帧推送 / 上游流式调用）全部在
 * api/sse_stream_lib.php，本文件只保留业务逻辑，避免与其它端点出现
 * 「一个端点记得关缓冲、另一个忘了」这类只在生产才暴露的差异。
 *
 * ==================== 注意：json_error 不可用于前置校验 ====================
 * 本端点响应头已是 text/event-stream，而 json_error() 会 echo 一段 JSON 再 exit，
 * 那截 JSON 会拼进事件流尾部被前端解析器当坏帧丢弃 —— 症状是「一直转圈」。
 * 因此鉴权 / CSRF / 限流一律走 sse_* 版本（见下方各 sse_ 调用）。
 *
 * ==================== 保留的既有能力（不得回归） ====================
 *   - 模块级权限：current_admin_module() 把 ai_writer.php 映射到 ai 模块；
 *   - P0-1 限流：每管理员每分钟 8 次，防批量刷 token；
 *   - P0-2 用量记录：scene 直接用 action，便于区分润色/扩写/翻译各自的消耗；
 *   - 错误语义：失败码经 ai_usage_err_code() 归类，不给管理员看原始报错（OWASP LLM07）。
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai_usage_lib.php'; // P0-2 用量记录（仅度量指标，不含文案正文）
require_once __DIR__ . '/../sse_stream_lib.php';
require_once __DIR__ . '/../ai_provider_lib.php'; // P0-1：多供应商路由与降级
require_once __DIR__ . '/../image_vision_lib.php'; // P0-8：站内图片 → 多模态部件（安全边界，独立成 lib 便于自测）

// 越早越好：必须在任何输出之前覆盖 config.php 的 JSON 响应头
sse_boot();

// ---- 鉴权：顺序与原实现一致（先管理员 + 模块权限，再 CSRF）----
// 失败时走 error+done 帧；未登录的 done 帧带 need_login=true（等价于改造前的 HTTP 401）
if (!sse_require_admin()) {
    exit;
}
if (!sse_verify_csrf()) {
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sse_fail('method_not_allowed', '请求方式不支持', ['status' => 405]);
    exit;
}

// 会话数据已取完（后续只有 admin_log 会读 $_SESSION，读权限在 session_write_close 后仍然有效）：
// 尽早释放 session 锁，否则管理员在另一个标签页的请求会一直排队等这段流跑完。
session_write_close();

// 限流：每管理员每分钟 8 次，防止批量刷 token。
// 位置与原实现一致：鉴权之后、入参校验之前 —— 「先限流后校验」保证配额口径不变
// （否则非法入参不再消耗配额，攻击者可用畸形请求绕过计数）。
// sse_ratelimit_guard() = peek + hit 原子封装，调用即计数，语义等价于 ratelimit()。
if (!sse_ratelimit_guard('ai_writer', 8, 60, '操作')) {
    exit;
}

$body = get_post();
$action = $body['action'] ?? '';
$text = trim((string)($body['text'] ?? ''));
$context = trim((string)($body['context'] ?? ''));

// P0-8：可选的多模态输入（站内图片地址数组）。仅 image_meta 消费，其它动作忽略。
$rawImageUrls = $body['image_urls'] ?? [];
if (!is_array($rawImageUrls)) {
    $rawImageUrls = [];
}

$allowed = ['polish', 'expand', 'simplify', 'translate_en', 'translate_ja', 'extract_tags', 'image_meta'];
if (!in_array($action, $allowed, true)) {
    sse_fail('bad_request', '不支持的操作', ['status' => 400]);
    exit;
}
if ($text === '') {
    sse_fail('bad_request', '请先输入文案内容', ['status' => 400]);
    exit;
}
if (mb_strlen($text, 'UTF-8') > 2000) {
    sse_fail('bad_request', '文案过长，请控制在 2000 字以内', ['status' => 400]);
    exit;
}

$keysFile = __DIR__ . '/../ai-keys.local.php';
if (!file_exists($keysFile)) {
    sse_fail('not_configured', 'AI 密钥未配置：请在服务器 api/ai-keys.local.php 填入 DeepSeek API Key', ['status' => 400]);
    exit;
}
$keys = require $keysFile;

// P0-1：候选链中至少有一个已配置密钥即可（主供应商可能被熔断，但备用可用）
$firstAvailable = ai_provider_first_available($keys);
if ($firstAvailable === null) {
    sse_fail('not_configured', 'AI 密钥未配置：请在服务器 api/ai-keys.local.php 中填入至少一个供应商 API Key', ['status' => 400]);
    exit;
}

/**
 * 流式会把连接保持到**整段生成结束**，超时护栏必须覆盖完整生成过程，
 * 而不是只覆盖首字节。文案类任务（扩写最长可到 2000 字）明显长于前台短文案，
 * 故设 30 秒下限：原 20 秒是给「一次性返回的短 JSON」定的，
 * 流式下它会在一句话说到一半时切断连接。
 */
$timeout = (int)($keys['timeout'] ?? 20);
if ($timeout < 30) $timeout = 30;

$instructions = [
    'polish'        => '请润色下面的文案：修正语病、优化表达、让语气更自然流畅，保持原意和篇幅基本不变，不要增加事实。',
    'expand'        => '请扩写下面的文案：在保持原意的基础上补充细节、让内容更丰满有吸引力，篇幅可增加 50%~100%，不要编造不实信息。',
    'simplify'      => '请精简下面的文案：去掉冗余、提炼重点，让表达更简洁清晰，保留核心信息，篇幅缩短到原文的一半以内。',
    'translate_en'  => '请把下面的文案翻译成地道、自然的英文：保持原意、语气与分段/换行结构，不增删事实，不生硬直译。只输出译文正文。',
    'translate_ja'  => '请把下面的文案翻译成地道、自然的日文：保持原意、语气与分段/换行结构，不增删事实，不生硬直译。只输出译文正文。',
    'extract_tags'  => "请从下面的作品文案中提取标签与摘要：标签 3~6 个，每个 2~5 个汉字或常见英文词，避免作品名、避免“插画/作品/设计”这类空泛词；摘要为一句不超过 30 字的中文。必须严格按以下两行输出：\n标签：标签A、标签B、标签C\n摘要：一句话摘要",
    // P0-8：投稿图片 → 简介/标签建议。**无图可用**时的保守版指令：只依据「线索」
    // （图片 OCR 摘要 + 投稿元数据）推断，严禁臆测画面。有图可用时改用下方 $imageMetaVisionInstruction。
    'image_meta'    => "下面是一个投稿作品的可用线索（图片识别文字、标题、类别、作者标签/简介等）。请据此生成：①一条不超过 60 字的中文简介（描述作品内容或主旨）；②标签 3~6 个，每个 2~5 个汉字或常见英文词，避免作品名、避免“插画/作品/设计”这类空泛词。\n【硬性约束】只能依据给定线索推断，不得编造线索中不存在的画面元素；若线索不足以判断画面内容（例如未识别到任何文字），请如实写出保守简介并说明“图片文字线索有限”。",
];

// P0-8（2026-10-15 升级）：能取到站内图片时的「真视觉」指令与人设。
// 实测依据：站内 deepseek 通道按 OpenAI 多模态格式传 image_url 可正常读图
// （94x94 蓝底白圆、560x160 随机数字图 9515-3871 均被准确读出），故不再走「只有文字线索」的保守路线。
$imageMetaVisionInstruction = "下面给出一个投稿作品的**作品图片**与其线索（标题、类别、作者标签/简介、图片上的文字）。请先看图，再据此生成：①一条不超过 60 字的中文简介（描述画面内容或主旨）；②标签 3~6 个，每个 2~5 个汉字或常见英文词，避免作品名、避免“插画/作品/设计”这类空泛词。\n【硬性约束】只描述你**实际看到**的画面，不得编造图中不存在的元素；若图片确实无法辨认（严重模糊、纯色空白等），如实说明。";
$imageMetaVisionSystem = '你是内容编辑助手，能看图并据实描述画面，为作品生成简介与标签；绝不编造图中不存在的内容，严格遵循输出格式。';

$contextLine = $context !== '' ? "使用场景：{$context}\n" : '';
// P0-8：image_meta 的输入是「线索」而非原文，输出规则也要求固定两行 —— 这两处按动作区分，
// 其它动作（润色/扩写/翻译…）不受影响。
$subjectLabel = $action === 'image_meta' ? '线索' : '原文';
$outputRule = $action === 'image_meta'
    ? '只输出「描述：」与「标签：」两行，不要任何解释、前后缀或 Markdown 标记。'
    : '只输出修改后的文案本身，不要任何解释、前后缀或 Markdown 标记。';

// P0-8：尝试把站内图片转成多模态部件（最多 3 张）。取不到就退守原「只有线索」的保守路径，
// 两种路径都不会编造画面 —— 区别只在于「能不能真看」。
$imageParts = [];
if ($action === 'image_meta') {
    foreach (array_slice($rawImageUrls, 0, 3) as $rawUrl) {
        if (!is_string($rawUrl)) {
            continue;
        }
        $part = image_vision_part($rawUrl);
        if ($part !== null) {
            $imageParts[] = $part;
        }
    }
}
// P0-8：识图要用「视觉候选序列」（可指定 visionModel，例如 qwen 的 qwen3-vl-plus）。
// 若一个识图供应商都没配，则**不启用视觉**、退回纯文本兜底 —— 而不是让图片理解整体报错。
$visionAttempts = $action === 'image_meta' ? ai_provider_vision_attempts($keys) : [];
$visionEnabled  = $imageParts !== [] && $visionAttempts !== [];
if ($visionEnabled) {
    $instructions['image_meta'] = $imageMetaVisionInstruction;
}

$prompt = $instructions[$action] . "\n"
    . $contextLine
    . $outputRule . "\n\n"
    . $subjectLabel . "：\n" . $text;

// 按动作选择助手人设：翻译类用对应语言的译者，抽取类用结构化写作助手
$systemLine = match ($action) {
    'translate_en' => '你是一名中译英专业译者，译文自然地道、忠实原意，只返回译文正文。',
    'translate_ja' => '你是一名中译日专业译者，译文自然地道、忠实原意，只返回译文正文。',
    'extract_tags' => '你是内容编辑助手，负责从文案中提取结构化标签与摘要，必须严格遵循用户要求的输出格式。',
    // P0-8：无图可用时明确「不得编造未提供的信息」；能取到站内图片时改用「能看图」的视觉人设
    'image_meta'   => $visionEnabled
        ? $imageMetaVisionSystem
        : '你是内容编辑助手，负责依据给定线索为作品生成简介与标签，绝不编造线索中未提供的信息，严格遵循输出格式。',
    default        => '你是一个中文文案编辑助手，擅长让文字更通顺、更有吸引力。只返回修改后的正文。',
};

// P0-1：按候选链调用，主供应商连续失败自动降级到备用供应商。
// 尝试序列统一由 ai_provider_attempts() 给出（已配置密钥 → 熔断过滤 → 单供应商 fail-open），
// 与 ai-proxy.php 消费同一份逻辑，避免两处判断漂移。
$chain = ai_provider_attempts($keys);
$prov = $chain[0] ?? 'deepseek';
$model = (string)(ai_provider_cfg($keys, $prov)['model'] ?? 'deepseek-chat');

// P0-8：有图时把 user 消息改为多模态 parts（文本 + 图片）；无图时保持纯字符串，
// 使其它动作与「无图兜底」两条路径的消息结构与本改造前完全一致（契约零漂移）。
$userContent = $prompt;
if ($visionEnabled) {
    $parts = [['type' => 'text', 'text' => $prompt]];
    foreach ($imageParts as $imagePart) {
        $parts[] = $imagePart;
    }
    $userContent = $parts;
}

$messages = [
    ['role' => 'system', 'content' => $systemLine],
    ['role' => 'user', 'content' => $userContent],
];

// P0-2：记录用量（scene 直接用 action，便于区分润色/扩写/翻译等各功能的消耗）。
// 放在 try 之前求值，使 catch 分支也能拿到 $promptChars / $t0，不必做存在性判断。
$promptChars = ai_usage_prompt_chars($messages);
$t0 = ai_usage_now_ms();

try {
    $round = null;
    $fallbackUsed = false;
    $lastException = null;

    // P0-8：识图走视觉候选序列（供应商 + visionModel），文本调用维持原候选链。
    $attempts = [];
    if ($visionEnabled) {
        $attempts = $visionAttempts;
    } else {
        foreach ($chain as $candidate) {
            $attempts[] = ['provider' => $candidate, 'model' => null];
        }
    }

    foreach ($attempts as $idx => $attempt) {
        // P0-1：selftest 原本锁定 $keys['deepseek']；改为变量 $prov 后同步更新 selftest:349
        $prov = (string)$attempt['provider'];
        // 模型名必须在下面覆盖 $keys[$prov] 之前取出 —— ai_provider_cfg() 的返回里不含 visionModel
        $visionModel = trim((string)($attempt['model'] ?? ''));
        $keys[$prov] = ai_provider_cfg($keys, $prov);
        $model = $visionModel !== '' ? $visionModel : (string)($keys[$prov]['model'] ?? 'deepseek-chat');
        // sse_upstream_round() 用 $cfg['model'] 作为 payload.model 的缺省值，故这里要落到配置上
        $keys[$prov]['model'] = $model;

        try {
            $round = sse_upstream_round($keys[$prov], [
                'messages'    => $messages,
                'temperature' => 0.6,
                'max_tokens'  => 1200,
            ], $timeout);
            $model = (string)($round['model'] ?? $model);
            $fallbackUsed = $idx > 0;
            ai_provider_record_success($prov);
            break;
        } catch (Throwable $e) {
            ai_provider_record_failure($prov);
            ai_usage_record([
                'scene'        => $action,
                'provider'     => $prov,
                'model'        => $model,
                'prompt_chars' => $promptChars,
                'latency_ms'   => (int)round(ai_usage_now_ms() - $t0),
                'ok'           => false,
                'err_code'     => ai_usage_err_code($e->getMessage()),
            ]);
            $lastException = $e;
        }
    }

    if ($round === null) {
        error_log('[ai_writer] 无可用 AI 供应商');
        sse_fail('upstream_error', 'AI 服务暂时不可用，请稍后重试');
        exit;
    }

    $latencyMs = (int)round(ai_usage_now_ms() - $t0);

    // 管理员关掉页面 / 断网：不值得为没人看的内容记账，也无需收尾帧
    // （连接已死，写出去的帧只会进 error_log）。这里直接结束。
    if (!empty($round['aborted'])) {
        ai_usage_record([
            'scene'        => $action,
            'provider'     => $prov,
            'model'        => (string)($round['model'] ?? $model),
            'prompt_chars' => $promptChars,
            'latency_ms'   => $latencyMs,
            'ok'           => false,
            'err_code'     => ai_usage_err_code('client aborted'),
        ]);
        exit;
    }

    $reply = trim((string)$round['text']);

    // 上游 200 但正文为空：归类为 bad_response（与原实现一致）。
    // 此刻尚未发过任何 delta（正文为空），补 error 帧不会与已发内容冲突。
    if ($reply === '') {
        ai_usage_record([
            'scene'        => $action,
            'provider'     => $prov,
            'model'        => (string)($round['model'] ?? $model),
            'prompt_chars' => $promptChars,
            'latency_ms'   => $latencyMs,
            'ok'           => false,
            'err_code'     => 'bad_response',
        ]);
        sse_fail('bad_response', 'AI 返回为空，请稍后重试');
        exit;
    }

    $replyChars = mb_strlen($reply, 'UTF-8');

    // token 取自上游真实 usage（stream_options.include_usage），经 sse_usage_tokens()
    // 复用 ai_usage_extract_tokens() 的解析口径 —— 全站计费口径只此一处定义。
    [$pt, $rt, $cached] = sse_usage_tokens($round['usage'] ?? null);
    ai_usage_record([
        'scene'                => $action,
        'provider'             => $prov,
        'model'                => $model,
        'prompt_chars'         => $promptChars,
        'reply_chars'          => $replyChars,
        'prompt_tokens'        => $pt,
        'prompt_cached_tokens' => $cached,
        'reply_tokens'         => $rt,
        'latency_ms'           => $latencyMs,
        'ok'                   => true,
    ]);

    admin_log('ai_writer', 'AI 文案助手：' . $action);

    // 正文已通过 delta 逐片下发；done 里再带一份完整文本，前端可直接采用，
    // 不必自行拼接增量 —— 少一个「漏拼最后一片」的出错点。
    // 其余字段与 chatbot_stream.php / ai-proxy.php 的收尾口径保持同构。
    sse_send('done', [
        'ok'          => true,
        'fallback'    => $fallbackUsed,
        'model'       => $model,
        'reply_chars' => $replyChars,
        'text'        => $reply,
    ]);
    sse_mark_closed();
} catch (Throwable $e) {
    ai_usage_record([
        'scene'        => $action,
        'provider'     => $prov,
        'model'        => $model,
        'prompt_chars' => $promptChars,
        'latency_ms'   => (int)round(ai_usage_now_ms() - $t0),
        'ok'           => false,
        'err_code'     => ai_usage_err_code($e->getMessage()),
    ]);

    // 不把上游原始报错透给管理员（可能含端点、配额、账号线索，见 OWASP LLM07）；
    // 真实原因已进 ai_usage.err_code 供后台查。
    error_log('[ai_writer] ' . $e->getMessage());
    sse_fail('upstream_error', 'AI 服务暂时不可用，请稍后重试');
}
