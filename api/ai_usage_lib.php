<?php
/**
 * api/ai_usage_lib.php - AI 调用用量记录库（P0-2）
 *
 * 目的：为全站 AI 调用建立可观测性 —— 记调用次数、耗时、字符量与上游 token 消耗，
 *       使成本可度量、异常可排查（此前只能靠 error_log 捞异常，成本完全不可见）。
 *
 * ================== 隐私约束（硬性，改动前必读） ==================
 * 本库**只记录度量指标，绝不落库对话正文**：
 *   [记录] scene / user_id / provider / model / 字符数 / token 数 / 耗时 / 成败 / 错误码 / 会话号
 *   [禁止] prompt 文本、回复文本、用户输入内容、任何可还原对话正文的字段
 * 原因：ai_usage 会长期留存，一旦落库正文即等同于建立「用户对话内容库」，
 *       与 site_digest_lib.php 的隐私边界、以及合规要求自相矛盾。
 * 新增字段前请自问：这个字段能否反推出用户说了什么？能，就不要加。
 *
 * 关于 session_id（2026-10-14 新增，P0-26 实验二）：它是前端随机生成的不透明标识，
 * 仅为把同一会话的多次调用聚合起来（用于算「客服一轮解决率」）。它**不含**用户身份、
 * 也不含任何输入内容；入库前经 ai_usage_normalize_session() 白名单过滤，防止有人把正文塞进来。
 * ==================================================================
 *
 * 容错约定：所有函数**绝不抛异常**。记录失败只写 error_log，
 * 因为记录是旁路功能，不能因它失败而影响 AI 回复返回给用户。
 */

require_once __DIR__ . '/config.php';

/**
 * 允许的调用场景白名单。
 *
 * 由前端传入的 scene 必须落在此表内，否则归一为 'generic' ——
 * 避免客户端传任意值把统计口径打散（scene 会进 GROUP BY 做报表）。
 */
function ai_usage_scenes(): array {
    return [
        // 客服（公开接口）
        'chatbot',
        // 前台小页面（L1 短文案，经 ai-proxy.php）
        'sign', 'unlock', 'luck', 'countdown', 'rain', 'secret',
        // 后台文案助手（ai_writer.php 的各 action）
        'polish', 'expand', 'simplify', 'translate_en', 'translate_ja', 'extract_tags',
        // P0-8：投稿图片 → 简介/标签建议（有图直读画面，无图退回 OCR + 元数据）
        'image_meta',
        // 投稿自动审核
        'moderation',
        // W2：流式客服的「工具调用」（一次工具执行记一行，tool_name 记工具名）
        'tool_call',
        // W2：为智能体/多步流程预留（当前流式客服未使用，先入白名单避免日后
        // 用新场景名记录时被静默归一成 generic，导致报表口径被污染）
        'agent_step',
        // 未识别场景的兜底
        'generic',
    ];
}

/** 归一化场景名（白名单外的值一律归为 generic） */
function ai_usage_normalize_scene(?string $scene): string {
    $s = strtolower(trim((string)$scene));
    return in_array($s, ai_usage_scenes(), true) ? $s : 'generic';
}

/**
 * 归一化会话号（P0-26 实验二）。
 *
 * 只保留 [A-Za-z0-9_-]，其余字符丢弃并截断到 64。前端生成的是随机不透明标识
 * （形如 2026-10-14-<uuid>），本身不承载任何内容；这层白名单是**防注入**——
 * 避免有人把对话正文塞进这个字段，绕过「ai_usage 不落正文」的硬约束。
 * 缺失或全非法字符 → 记空串（不影响其它字段记录）。
 */
function ai_usage_normalize_session(?string $s): string {
    $s = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$s);
    return substr((string)$s, 0, 64);
}

/**
 * 设置「当前请求的会话号」上下文。
 *
 * 与 user_id 的「不传则取当前会话登录用户」是同一套**上下文默认值**约定：
 * 入口处调用一次，本请求内所有未显式传 session_id 的 ai_usage_record() 都会带上它。
 * 这样深层函数（如 chatbot.php 里发起上游调用的那个）无需为其加参数就能记录会话号。
 */
function ai_usage_set_session(?string $s): void {
    $GLOBALS['__ai_usage_session'] = ai_usage_normalize_session($s);
}

/**
 * 幂等建表（惰性执行）。
 *
 * 不在文件加载时建表：避免「未调用 AI 的请求」也承担一次 information_schema 查询。
 * 首次真正记录用量时才检查并创建，之后由 static 标记短路。
 */
function ai_usage_ensure_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_usage (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scene VARCHAR(32) NOT NULL DEFAULT 'generic' COMMENT '调用场景',
            user_id INT UNSIGNED DEFAULT NULL COMMENT '触发用户；未登录为 NULL',
            provider VARCHAR(16) NOT NULL DEFAULT 'deepseek' COMMENT '服务商',
            model VARCHAR(48) NOT NULL DEFAULT '' COMMENT '模型名',
            prompt_chars INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '提示词字符数（非正文）',
            reply_chars INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '回复字符数（非正文）',
            prompt_tokens INT UNSIGNED DEFAULT NULL COMMENT '取自上游 usage，缺失为 NULL',
            prompt_cached_tokens INT UNSIGNED DEFAULT NULL COMMENT '其中命中上下文缓存的部分（P2-3）',
            reply_tokens INT UNSIGNED DEFAULT NULL COMMENT '取自上游 usage，缺失为 NULL',
            latency_ms INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '上游耗时（毫秒）；cache_hit=1 时为本地读取耗时',
            ok TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=成功 0=失败',
            err_code VARCHAR(64) NOT NULL DEFAULT '' COMMENT '失败归类，如 http_429 / timeout',
            tool_name VARCHAR(32) NOT NULL DEFAULT '' COMMENT '工具名（scene=tool_call 时），如 search_artworks',
            prompt_version VARCHAR(24) NOT NULL DEFAULT '' COMMENT '预留：配合 prompt 版本管理做效果对比',
            cache_hit TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1=本地 L1 缓存命中，未调用上游（P2-4）；token 记 0',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_scene_time (scene, created_at),
            KEY idx_user_time (user_id, created_at),
            KEY idx_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI 调用用量（不含对话正文）'");

        // 老表补列。
        // 用「查 information_schema 再决定」而不是「直接 ALTER 吞异常」，
        // 这样既能幂等，也不会掩盖其它真实的结构错误。
        $addColumn = static function (PDO $pdo, string $col, string $ddl): void {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ai_usage'
                                     AND COLUMN_NAME = ?");
            $stmt->execute([$col]);
            if ((int)$stmt->fetchColumn() === 0) {
                $pdo->exec($ddl);
            }
        };

        // P2-3：上下文缓存命中额
        $addColumn($pdo, 'prompt_cached_tokens',
            "ALTER TABLE ai_usage
             ADD COLUMN prompt_cached_tokens INT UNSIGNED DEFAULT NULL
             COMMENT '其中命中上下文缓存的部分（P2-3）' AFTER prompt_tokens");

        // P2-4：本地 L1 缓存命中标记
        $addColumn($pdo, 'cache_hit',
            "ALTER TABLE ai_usage
             ADD COLUMN cache_hit TINYINT(1) NOT NULL DEFAULT 0
             COMMENT '1=本地 L1 缓存命中，未调用上游（P2-4）；token 记 0' AFTER prompt_version");

        // W2：工具调用可观测（scene='tool_call' 时记录具体工具名）
        $addColumn($pdo, 'tool_name',
            "ALTER TABLE ai_usage
             ADD COLUMN tool_name VARCHAR(32) NOT NULL DEFAULT ''
             COMMENT '工具名（scene=tool_call 时），如 search_artworks' AFTER err_code");

        // P0-26 实验二：会话号（前端随机不透明标识，用于聚合「客服一轮解决率」）
        $addColumn($pdo, 'session_id',
            "ALTER TABLE ai_usage
             ADD COLUMN session_id VARCHAR(64) NOT NULL DEFAULT ''
             COMMENT '会话号（前端随机标识，非用户身份、不含正文）；P0-26 实验二' AFTER tool_name");
    } catch (Throwable $e) {
        error_log('[AI_USAGE_SCHEMA] ' . $e->getMessage());
    }
}

/**
 * 记录一次 AI 调用。
 *
 * @param array $data {
 *   scene        string   调用场景（白名单外归一为 generic）
 *   provider     string   服务商
 *   model        string   模型名
 *   prompt_chars int      提示词字符数（**不是提示词本身**）
 *   reply_chars  int      回复字符数（**不是回复本身**）
 *   prompt_tokens/reply_tokens int|null  上游返回的 token，取不到传 null
 *   prompt_cached_tokens int|null        prompt_tokens 中命中上下文缓存的部分（P2-3），取不到传 null
 *   cache_hit    bool     true 表示本地 L1 缓存命中、**未调用上游**（P2-4）；
 *                         此时 prompt_tokens/reply_tokens 应传 null 或 0，避免虚增上游用量
 *   latency_ms   int      耗时
 *   ok           bool     成败
 *   err_code     string   失败归类
 *   tool_name    string   工具名（scene='tool_call' 时填，其它场景留空）
 *   session_id   string   会话号（前端随机不透明标识，P0-26 实验二）；不传则记空串
 *   user_id      int|null 触发用户；不传则取当前会话登录用户（无则 NULL）
 * }
 */
function ai_usage_record(array $data): void {
    try {
        $pdo = db();
        ai_usage_ensure_schema($pdo);

        $scene = ai_usage_normalize_scene($data['scene'] ?? null);

        // user_id 显式优先；未提供时取会话登录用户（公开接口如客服可能已登录）
        if (array_key_exists('user_id', $data)) {
            $userId = $data['user_id'];
            $userId = ($userId === null || (int)$userId <= 0) ? null : (int)$userId;
        } else {
            $uid = $_SESSION['user_id'] ?? null;
            $userId = ($uid === null || (int)$uid <= 0) ? null : (int)$uid;
        }

        $intOrNull = static function ($v): ?int {
            return ($v === null || $v === '') ? null : max(0, (int)$v);
        };

        // 会话号：显式传入优先，否则取本请求的上下文默认值（见 ai_usage_set_session）
        $sessionId = array_key_exists('session_id', $data)
            ? ai_usage_normalize_session($data['session_id'])
            : (string)($GLOBALS['__ai_usage_session'] ?? '');

        $stmt = $pdo->prepare(
            'INSERT INTO ai_usage
               (scene, user_id, provider, model, prompt_chars, reply_chars,
                prompt_tokens, prompt_cached_tokens, reply_tokens, latency_ms, ok, err_code,
                tool_name, session_id, prompt_version, cache_hit)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $scene,
            $userId,
            mb_substr((string)($data['provider'] ?? 'deepseek'), 0, 16),
            mb_substr((string)($data['model'] ?? ''), 0, 48),
            max(0, (int)($data['prompt_chars'] ?? 0)),
            max(0, (int)($data['reply_chars'] ?? 0)),
            $intOrNull($data['prompt_tokens'] ?? null),
            $intOrNull($data['prompt_cached_tokens'] ?? null),
            $intOrNull($data['reply_tokens'] ?? null),
            max(0, (int)($data['latency_ms'] ?? 0)),
            !empty($data['ok']) ? 1 : 0,
            mb_substr((string)($data['err_code'] ?? ''), 0, 64),
            mb_substr((string)($data['tool_name'] ?? ''), 0, 32),
            $sessionId,
            mb_substr((string)($data['prompt_version'] ?? ''), 0, 24),
            !empty($data['cache_hit']) ? 1 : 0,
        ]);
    } catch (Throwable $e) {
        // 旁路功能：记录失败绝不影响主流程
        error_log('[AI_USAGE] ' . $e->getMessage());
    }
}

/**
 * 估算消息数组的提示词字符数（只返回数字，不返回内容）。
 * @param array $messages OpenAI 格式的消息数组
 */
function ai_usage_prompt_chars(array $messages): int {
    $n = 0;
    foreach ($messages as $m) {
        $content = $m['content'] ?? '';
        // P0-8：多模态消息的 content 是 parts 数组（text + image_url）。
        // 这里只累计文本字数 —— 把 base64 图片算进来会让「提示词字数」这个口径彻底失真。
        if (is_array($content)) {
            foreach ($content as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'text') {
                    $n += mb_strlen((string)($part['text'] ?? ''), 'UTF-8');
                }
            }
            continue;
        }
        $n += mb_strlen((string)$content, 'UTF-8');
    }
    return $n;
}

/**
 * 从上游响应提取 token 用量。
 *
 * 上游为 DeepSeek/OpenAI 格式：usage.prompt_tokens / usage.completion_tokens
 *   —— 缓存命中额依次尝试 prompt_cache_hit_tokens、prompt_tokens_details.cached_tokens
 * 取不到一律返回 null —— **不伪造估算值**，否则报表会失真。
 * （原 Gemini 分支的 usageMetadata 解析随 Gemini 下线一并移除。）
 *
 * 关于 cached 的意义（P2-3）：DeepSeek 缓存命中价约为未命中的 1/10，
 * 因此「花了多少」要看 prompt_tokens - cached_tokens 这部分；
 * 只有 prompt_tokens 无法判断成本结构（命中率高时账单远低于字数推测值）。
 *
 * @return array{0:?int,1:?int,2:?int} [prompt_tokens, reply_tokens, cached_tokens]
 *         第 3 项为后加字段；沿用 [$pt, $rt] 解构的旧调用点不受影响。
 */
function ai_usage_extract_tokens(?array $payload): array {
    if (!is_array($payload)) return [null, null, null];

    $u = $payload['usage'] ?? null;
    if (is_array($u)) {
        $cached = null;
        if (isset($u['prompt_cache_hit_tokens'])) {
            $cached = (int)$u['prompt_cache_hit_tokens'];
        } elseif (isset($u['prompt_tokens_details']['cached_tokens'])) {
            $cached = (int)$u['prompt_tokens_details']['cached_tokens'];
        }
        return [
            isset($u['prompt_tokens']) ? (int)$u['prompt_tokens'] : null,
            isset($u['completion_tokens']) ? (int)$u['completion_tokens'] : null,
            $cached,
        ];
    }

    return [null, null, null];
}

/**
 * 把异常信息归类为稳定的错误码（便于统计与告警，避免把原始报错写进库）。
 */
function ai_usage_err_code(string $msg): string {
    $m = strtolower($msg);
    if (str_contains($m, 'timeout') || str_contains($m, 'timed out')) return 'timeout';
    if (preg_match('/http\s+(\d{3})/', $m, $mm)) return 'http_' . $mm[1];
    if (str_contains($m, '密钥未配置')) return 'not_configured';
    if (str_contains($m, '请求失败')) return 'network';
    if (str_contains($m, '返回异常') || str_contains($m, '返回为空')) return 'bad_response';
    return 'unknown';
}

/**
 * 计时辅助：返回毫秒时间戳，用于计算 latency_ms。
 */
function ai_usage_now_ms(): float {
    return microtime(true) * 1000;
}
