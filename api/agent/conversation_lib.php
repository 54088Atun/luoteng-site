<?php
/**
 * api/agent/conversation_lib.php —— 小筒会话历史（仅登录用户）
 *
 * 口径：
 *   - 匿名对话不落库（延续隐私承诺）；登录用户可选择保存并在「小筒助手」页查看历史。
 *   - 会话只属于创建者，读写都带 user_id 条件，越权一律当作不存在。
 *   - 保留期 90 天，由 scripts/purge_agent_runs.php 统一清理（先删消息再删会话）。
 *
 * 表结构见 sql/2026_11_18_agent_conversations.sql。
 */

require_once __DIR__ . '/../config.php';

/** 列表标题长度：取首条用户消息截断，便于识别 */
const AGENT_CONVERSATION_TITLE_CHARS = 30;

/** 单次读取消息上限，防止一条异常长会话拖垮渲染 */
const AGENT_CONVERSATION_MESSAGE_LIMIT = 200;

/** 会话与消息的保留天数 */
const AGENT_CONVERSATION_RETENTION_DAYS = 90;

/** 单条消息入库上限（字符） */
const AGENT_MESSAGE_MAX_CHARS = 8000;

/** 标题清洗：压缩空白并按字符截断 */
function agent_conversation_title(string $text): string
{
    $t = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    return mb_substr($t, 0, AGENT_CONVERSATION_TITLE_CHARS, 'UTF-8');
}

/** 新建会话，返回 id；标题可为空，首轮追加时自动补 */
function agent_conversation_create(PDO $pdo, int $userId, string $title = ''): int
{
    $stmt = $pdo->prepare('INSERT INTO agent_conversations (user_id, title) VALUES (?, ?)');
    $stmt->execute([$userId, agent_conversation_title($title)]);
    return (int)$pdo->lastInsertId();
}

/** 该会话是否属于该用户 */
function agent_conversation_owned(PDO $pdo, int $userId, int $conversationId): bool
{
    if ($userId <= 0 || $conversationId <= 0) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM agent_conversations WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$conversationId, $userId]);
    return $stmt->fetchColumn() !== false;
}

/** 追加一条消息（内部方法，调用方需先确认归属） */
function agent_conversation_append(
    PDO $pdo,
    int $conversationId,
    string $role,
    string $content,
    ?int $runId = null,
    array $sources = []
): void {
    if ($role !== 'user' && $role !== 'assistant') {
        return;
    }
    $text = mb_substr(trim($content), 0, AGENT_MESSAGE_MAX_CHARS, 'UTF-8');
    if ($text === '') {
        return;
    }
    $stmt = $pdo->prepare(
        'INSERT INTO agent_messages (conversation_id, role, content, run_id, sources_json) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $conversationId,
        $role,
        $text,
        $runId !== null && $runId > 0 ? $runId : null,
        $sources !== [] ? json_encode($sources, JSON_UNESCAPED_UNICODE) : null,
    ]);
}

/**
 * 追加完整一轮（用户问题 + 助手回答），并刷新标题、计数与更新时间。
 * 两处写入放在同一事务里，避免只落半轮。
 */
function agent_conversation_append_turn(
    PDO $pdo,
    int $conversationId,
    string $userText,
    string $answerText,
    ?int $runId = null,
    array $sources = []
): void {
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        agent_conversation_append($pdo, $conversationId, 'user', $userText);
        agent_conversation_append($pdo, $conversationId, 'assistant', $answerText, $runId, $sources);

        // 标题只在为空时由首条用户消息补上；计数以实际消息数为准，避免长期漂移
        $stmt = $pdo->prepare(
            "UPDATE agent_conversations c
             SET c.message_count = (SELECT COUNT(*) FROM agent_messages m WHERE m.conversation_id = c.id),
                 c.title = IF(c.title = '', ?, c.title),
                 c.updated_at = NOW()
             WHERE c.id = ?"
        );
        $stmt->execute([agent_conversation_title($userText), $conversationId]);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * 会话列表（按最近更新倒序）。
 *
 * @return array<int,array{id:int,title:string,message_count:int,created_at:string,updated_at:string}>
 */
function agent_conversation_list(PDO $pdo, int $userId, int $limit = 30): array
{
    $limit = min(50, max(1, $limit));
    $stmt = $pdo->prepare(
        'SELECT id, title, message_count, created_at, updated_at
         FROM agent_conversations WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT ' . $limit
    );
    $stmt->execute([$userId]);

    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $out[] = [
            'id'            => (int)$r['id'],
            'title'         => (string)$r['title'],
            'message_count' => (int)$r['message_count'],
            'created_at'    => (string)$r['created_at'],
            'updated_at'    => (string)$r['updated_at'],
        ];
    }
    return $out;
}

/**
 * 读取会话与消息；不存在或不属于该用户时返回 null。
 *
 * @return array{conversation:array,messages:array}|null
 */
function agent_conversation_get(PDO $pdo, int $userId, int $conversationId): ?array
{
    if (!agent_conversation_owned($pdo, $userId, $conversationId)) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, title, message_count, created_at, updated_at
         FROM agent_conversations WHERE id = ? AND user_id = ? LIMIT 1'
    );
    $stmt->execute([$conversationId, $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, role, content, run_id, sources_json, created_at
         FROM agent_messages WHERE conversation_id = ? ORDER BY id ASC LIMIT ' . AGENT_CONVERSATION_MESSAGE_LIMIT
    );
    $stmt->execute([$conversationId]);

    $messages = [];
    foreach ($stmt->fetchAll() as $m) {
        $sources = json_decode((string)($m['sources_json'] ?? 'null'), true);
        $messages[] = [
            'id'         => (int)$m['id'],
            'role'       => (string)$m['role'],
            'content'    => (string)$m['content'],
            'run_id'     => $m['run_id'] === null ? null : (int)$m['run_id'],
            'sources'    => is_array($sources) ? $sources : [],
            'created_at' => (string)$m['created_at'],
        ];
    }

    return [
        'conversation' => [
            'id'            => (int)$row['id'],
            'title'         => (string)$row['title'],
            'message_count' => (int)$row['message_count'],
            'created_at'    => (string)$row['created_at'],
            'updated_at'    => (string)$row['updated_at'],
        ],
        'messages' => $messages,
    ];
}

/** 改名；不存在或不属于该用户时返回 false */
function agent_conversation_rename(PDO $pdo, int $userId, int $conversationId, string $title): bool
{
    if (!agent_conversation_owned($pdo, $userId, $conversationId)) {
        return false;
    }
    $title = agent_conversation_title($title);
    if ($title === '') {
        return false;
    }
    $stmt = $pdo->prepare('UPDATE agent_conversations SET title = ?, updated_at = NOW() WHERE id = ? AND user_id = ?');
    $stmt->execute([$title, $conversationId, $userId]);
    return true;
}

/** 删除会话及其消息；不存在或不属于该用户时返回 false */
function agent_conversation_delete(PDO $pdo, int $userId, int $conversationId): bool
{
    if (!agent_conversation_owned($pdo, $userId, $conversationId)) {
        return false;
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        // 无外键级联：先删消息，再删会话
        $stmt = $pdo->prepare('DELETE FROM agent_messages WHERE conversation_id = ?');
        $stmt->execute([$conversationId]);
        $stmt = $pdo->prepare('DELETE FROM agent_conversations WHERE id = ? AND user_id = ?');
        $stmt->execute([$conversationId, $userId]);
        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return true;
}

/**
 * 清理超过保留期的会话与消息（默认只看，不删）。
 *
 * @return array{conversations:int,messages:int,applied:bool}
 */
function agent_conversations_purge(PDO $pdo, bool $apply = false): array
{
    $cutoff = 'updated_at < DATE_SUB(NOW(), INTERVAL ' . AGENT_CONVERSATION_RETENTION_DAYS . ' DAY)';
    $conversations = (int)$pdo->query("SELECT COUNT(*) FROM agent_conversations WHERE {$cutoff}")->fetchColumn();
    $messages = (int)$pdo->query(
        "SELECT COUNT(*) FROM agent_messages m
         JOIN agent_conversations c ON c.id = m.conversation_id
         WHERE c.{$cutoff}"
    )->fetchColumn();

    if ($apply) {
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $pdo->exec(
                "DELETE m FROM agent_messages m
                 JOIN agent_conversations c ON c.id = m.conversation_id
                 WHERE c.{$cutoff}"
            );
            $pdo->exec("DELETE FROM agent_conversations WHERE {$cutoff}");
            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    return ['conversations' => $conversations, 'messages' => $messages, 'applied' => $apply];
}
