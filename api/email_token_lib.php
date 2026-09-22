<?php
/**
 * api/email_token_lib.php —— 邮箱令牌库（邮箱验证 / 重置密码 共用）
 *
 * 安全设计（对齐业界通行做法）：
 *  - 双段式：selector 明文存库用于索引查找，token 只存 SHA-256 哈希
 *  - 明文 token 仅出现在邮件链接中，即便数据库泄露也无法直接利用
 *  - 单次使用：消费后立即标记 used_at，不可重放
 *  - 有效期 1 小时，过期即失效
 *  - 同用途旧令牌在签发新令牌时作废，避免多链接同时有效
 *
 * 依赖：api/config.php（db()）
 */

// 令牌有效期（分钟）
const EMAIL_TOKEN_TTL_MINUTES = 60;

/** 允许的用途 */
const EMAIL_TOKEN_PURPOSES = ['verify', 'reset'];

/** 生成新的 selector（32 位十六进制，明文入库用于索引） */
function email_token_new_selector(): string {
    return bin2hex(random_bytes(16));
}

/** 生成新的 token 明文（64 位十六进制，仅进邮件链接） */
function email_token_new_token(): string {
    return bin2hex(random_bytes(32));
}

/** 取客户端 IP（仅入库留痕，不参与安全判定） */
function email_token_client_ip(): ?string {
    // 统一走 lib/client_ip.php，接入 CDN 后仍能记录真实客户端 IP
    $ip = client_ip();
    if ($ip === '') return null;
    return substr((string)$ip, 0, 45);
}

/**
 * 签发令牌
 *
 * @param int    $userId  用户 ID
 * @param string $email   目标邮箱（校验用户是否已改邮箱）
 * @param string $purpose 'verify' | 'reset'
 * @return array{selector:string, token:string}|null 失败返回 null
 */
function email_token_issue(int $userId, string $email, string $purpose): ?array {
    if ($userId <= 0 || !in_array($purpose, EMAIL_TOKEN_PURPOSES, true)) {
        return null;
    }

    $pdo = db();

    // 作废该用户同用途的旧令牌：只保留最新一封邮件有效
    $pdo->prepare('DELETE FROM email_tokens WHERE user_id = ? AND purpose = ?')
        ->execute([$userId, $purpose]);

    $selector = email_token_new_selector();
    $token    = email_token_new_token();
    $hash     = hash('sha256', $token);

    $stmt = $pdo->prepare(
        'INSERT INTO email_tokens (user_id, email, selector, token_hash, purpose, expires_at, ip)
         VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), ?)'
    );
    $stmt->execute([
        $userId, $email, $selector, $hash, $purpose,
        EMAIL_TOKEN_TTL_MINUTES, email_token_client_ip(),
    ]);

    return ['selector' => $selector, 'token' => $token];
}

/**
 * 校验令牌
 *
 * @return array{ok:bool, reason:string, row:?array}
 *         reason: ok | not_found | used | expired | mismatch
 */
function email_token_check(string $selector, string $token, string $purpose): array {
    $fail = static function (string $reason): array {
        return ['ok' => false, 'reason' => $reason, 'row' => null];
    };

    // 格式预检：selector 32 位、token 64 位十六进制
    if (!preg_match('/^[0-9a-f]{32}$/i', $selector) || !preg_match('/^[0-9a-f]{64}$/i', $token)) {
        return $fail('not_found');
    }
    if (!in_array($purpose, EMAIL_TOKEN_PURPOSES, true)) {
        return $fail('not_found');
    }

    $pdo = db();
    // 过期判断交给 MySQL 侧完成：expires_at 本身由 MySQL NOW() 生成，
    // 若改由 PHP 用 strtotime() 解析再与 time() 比较，
    // 一旦 PHP 与 MySQL 时区不一致就会把有效期算错（曾出现 1 小时变约 9 小时）。
    $stmt = $pdo->prepare(
        'SELECT id, user_id, email, selector, token_hash, purpose, expires_at, used_at,
                (expires_at <= NOW()) AS is_expired
         FROM email_tokens WHERE selector = ? AND purpose = ? LIMIT 1'
    );
    $stmt->execute([$selector, $purpose]);
    $row = $stmt->fetch();

    if (!$row) {
        return $fail('not_found');
    }
    if (!empty($row['used_at'])) {
        return $fail('used');
    }
    if ((int)$row['is_expired'] === 1) {
        return $fail('expired');
    }
    // 恒定时间比对，避免时序侧信道
    if (!hash_equals((string)$row['token_hash'], hash('sha256', $token))) {
        return $fail('mismatch');
    }

    return ['ok' => true, 'reason' => 'ok', 'row' => $row];
}

/** 标记令牌已消费（单次使用） */
function email_token_consume(int $id): void {
    if ($id <= 0) return;
    db()->prepare('UPDATE email_tokens SET used_at = NOW() WHERE id = ? AND used_at IS NULL')
        ->execute([$id]);
}

/** 作废某用户某用途的全部令牌 */
function email_token_invalidate(int $userId, string $purpose): void {
    if ($userId <= 0) return;
    db()->prepare('DELETE FROM email_tokens WHERE user_id = ? AND purpose = ?')
        ->execute([$userId, $purpose]);
}

/**
 * 是否已有「未使用且未过期」的令牌
 * 用于登录懒验证时避免重复发信（同一次未完成验证的会话只发一封）
 */
function email_token_has_active(int $userId, string $purpose): bool {
    if ($userId <= 0) return false;
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM email_tokens
         WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()'
    );
    $stmt->execute([$userId, $purpose]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * 清理过期令牌
 *
 * @param int $keepDays 过期后保留天数（便于排查，默认 7 天）
 * @return int 清理行数
 */
function email_token_purge_expired(int $keepDays = 7): int {
    $keepDays = max(0, $keepDays);
    $stmt = db()->prepare(
        'DELETE FROM email_tokens
         WHERE expires_at < DATE_SUB(NOW(), INTERVAL ? DAY)'
    );
    $stmt->execute([$keepDays]);
    return $stmt->rowCount();
}

/** 校验码失败原因 → 面向用户的中文提示 */
function email_token_reason_text(string $reason, string $purpose = 'verify'): string {
    $isReset = ($purpose === 'reset');
    switch ($reason) {
        case 'used':
            return $isReset
                ? '该重置链接已被使用，请重新发起找回密码'
                : '该验证链接已被使用，如需重新验证请到个人中心重新发送';
        case 'expired':
            return $isReset
                ? '该重置链接已过期（有效期 1 小时），请重新发起找回密码'
                : '该验证链接已过期（有效期 1 小时），请重新发送验证邮件';
        case 'mismatch':
        case 'not_found':
        default:
            return '链接无效或已失效，请重新获取';
    }
}
