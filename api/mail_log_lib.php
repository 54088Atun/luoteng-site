<?php
/**
 * api/mail_log_lib.php —— 邮件去向追踪库（发送结果 + 链接点击埋点）
 *
 * 设计要点：
 *  - 平滑降级：mail_logs 表尚未迁移时，所有函数静默跳过，绝不抛异常、绝不影响主流程
 *  - 所有数据库操作内部 try/catch，异常仅写 error_log
 *  - selector 与 email_token_lib 对齐，形成「发出 → 点击」闭环追踪
 *  - 写入字段一律按列长截断，避免超长导致 SQL 报错
 *
 * 依赖：api/config.php（db()）
 */
require_once __DIR__ . '/config.php';

/** 允许的点击结果（与 last_click_result 语义一致） */
const MAIL_LOG_CLICK_RESULTS = ['ok', 'used', 'expired', 'mismatch', 'not_found'];

/**
 * mail_logs 表是否已创建（迁移执行前为 false，用于平滑降级）。
 * 与 users_has_email_verified() 同款 static 缓存写法，单次请求只探测一次。
 */
function mail_logs_ready(): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $stmt = db()->query("SHOW TABLES LIKE 'mail_logs'");
        $ready = ($stmt->fetch() !== false);
    } catch (Throwable $e) {
        $ready = false;
    }
    return $ready;
}

/** 邮件种类 → 面向用户的中文标签 */
function mail_log_purpose_label(string $purpose): string {
    return match ($purpose) {
        'verify' => '邮箱验证',
        'reset'  => '重置密码',
        'test'   => '连通性测试',
        'notify' => '系统通知',
        default  => '其他',
    };
}

/** 发送状态 → 面向用户的中文标签 */
function mail_log_status_label(string $status): string {
    return match ($status) {
        'pending' => '待发送',
        'sent'    => '已发出',
        'failed'  => '发送失败',
        default   => $status,
    };
}

/** 按码点安全截断（mbstring 缺失时回退字节截断，CLI 容错） */
function mail_log_cut(string $s, int $max): string {
    if ($max <= 0) return '';
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $max, 'UTF-8');
    }
    return substr($s, 0, $max);
}

/**
 * 落一条邮件发送记录（初始 status=pending）。
 *
 * @param array $data 支持字段：user_id, email, purpose, subject, selector, ip
 * @return int|null 自增 ID；表未就绪或写入失败返回 null
 */
function mail_log_record(array $data): ?int {
    if (!mail_logs_ready()) return null;

    // selector 仅接受 32 位十六进制，非法置 NULL（避免脏值占位）
    $selector = $data['selector'] ?? null;
    $selector = (is_string($selector) && preg_match('/^[0-9a-f]{32}$/i', $selector))
        ? strtolower($selector)
        : null;

    try {
        $pdo = db();
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (user_id, email, purpose, subject, selector, ip)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            max(0, (int)($data['user_id'] ?? 0)),
            mail_log_cut((string)($data['email'] ?? ''), 100),
            mail_log_cut((string)($data['purpose'] ?? 'other'), 20),
            mail_log_cut((string)($data['subject'] ?? ''), 255),
            $selector,
            mail_log_cut((string)($data['ip'] ?? ''), 45),
        ]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('[MAIL_LOG] 记录失败: ' . $e->getMessage());
        return null;
    }
}

/**
 * 标记邮件已发出。
 *
 * @param int    $id           记录 ID
 * @param string $smtpResponse SMTP 最后应答摘要（截断到 255，取不到时传空串）
 */
function mail_log_mark_sent(int $id, string $smtpResponse = ''): void {
    if ($id <= 0 || !mail_logs_ready()) return;
    try {
        db()->prepare(
            "UPDATE mail_logs
             SET status = 'sent', sent_at = NOW(), smtp_response = ?
             WHERE id = ?"
        )->execute([mail_log_cut($smtpResponse, 255), $id]);
    } catch (Throwable $e) {
        error_log('[MAIL_LOG] 标记已发送失败: ' . $e->getMessage());
    }
}

/**
 * 标记邮件发送失败。
 *
 * @param int    $id    记录 ID
 * @param string $error 失败原因（截断到 500，仅入库/日志，不回显给用户）
 */
function mail_log_mark_failed(int $id, string $error): void {
    if ($id <= 0 || !mail_logs_ready()) return;
    try {
        db()->prepare(
            "UPDATE mail_logs
             SET status = 'failed', error = ?
             WHERE id = ?"
        )->execute([mail_log_cut($error, 500), $id]);
    } catch (Throwable $e) {
        error_log('[MAIL_LOG] 标记发送失败失败: ' . $e->getMessage());
    }
}

/**
 * 记录一次邮件链接点击。
 *
 * 按 selector 匹配（同一 selector 可能对应多行历史，全部累加）：
 *   click_count + 1；首次点击写入 clicked_at；last_click_result 更新为本次结果。
 * selector 为空或非 32 位十六进制则直接返回。
 *
 * @param string|null $selector email_tokens.selector
 * @param string      $result   ok | used | expired | mismatch | not_found
 */
function mail_log_track_click(?string $selector, string $result): void {
    if (!is_string($selector) || !preg_match('/^[0-9a-f]{32}$/i', $selector)) {
        return;
    }
    if (!in_array($result, MAIL_LOG_CLICK_RESULTS, true)) {
        $result = 'not_found';
    }
    if (!mail_logs_ready()) return;
    try {
        db()->prepare(
            'UPDATE mail_logs
             SET click_count = click_count + 1,
                 clicked_at = IFNULL(clicked_at, NOW()),
                 last_click_result = ?
             WHERE selector = ?'
        )->execute([$result, strtolower($selector)]);
    } catch (Throwable $e) {
        error_log('[MAIL_LOG] 点击埋点失败: ' . $e->getMessage());
    }
}

/**
 * 清空全部邮件记录（含今天）。
 *
 * 与 mail_log_purge 的区别：按天数清理下限为 0 天仍会保留当日记录，
 * 本函数用于「彻底清空」场景，由前端二次输入确认后才调用。
 *
 * @return int 删除行数；表未就绪或失败返回 0
 */
function mail_log_purge_all(): int {
    if (!mail_logs_ready()) return 0;
    try {
        return db()->exec('DELETE FROM mail_logs');
    } catch (Throwable $e) {
        error_log('[MAIL_LOG] 清空失败: ' . $e->getMessage());
        return 0;
    }
}

/**
 * 清理历史邮件记录。
 *
 * @param int $keepDays 保留天数（默认 90）
 * @return int 删除行数；表未就绪或失败返回 0
 */
function mail_log_purge(int $keepDays = 90): int {
    if (!mail_logs_ready()) return 0;
    $keepDays = max(0, $keepDays);
    try {
        $stmt = db()->prepare(
            'DELETE FROM mail_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)'
        );
        $stmt->execute([$keepDays]);
        return $stmt->rowCount();
    } catch (Throwable $e) {
        error_log('[MAIL_LOG] 清理失败: ' . $e->getMessage());
        return 0;
    }
}
