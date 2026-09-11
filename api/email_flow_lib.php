<?php
/**
 * api/email_flow_lib.php —— 邮件业务流程（邮箱验证 / 重置密码 公共发送逻辑）
 *
 * 依赖：api/mailer.php（发信）、api/email_token_lib.php（令牌）
 */

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_token_lib.php';

/** 邮件主题前缀用的站点署名 */
function email_site_name(): string {
    $cfg = mail_config();
    return $cfg['from_name'] !== '' ? $cfg['from_name'] : '陆筒工作室';
}

/**
 * 发送邮箱验证邮件
 *
 * @return array{ok:bool, msg:string}
 */
function email_send_verification(int $userId, string $email): array {
    if (!mail_is_configured()) {
        error_log('[EMAIL_FLOW] 邮件服务未配置，跳过验证邮件: uid=' . $userId);
        return ['ok' => false, 'msg' => '邮件服务暂不可用，请稍后重试'];
    }

    $issued = email_token_issue($userId, $email, 'verify');
    if ($issued === null) {
        error_log('[EMAIL_FLOW] 验证令牌签发失败: uid=' . $userId);
        return ['ok' => false, 'msg' => '验证邮件生成失败，请稍后重试'];
    }

    $url  = mail_verify_url($issued['selector'], $issued['token']);
    $html = render_verify_email($url);
    $subject = '验证你的邮箱 - ' . email_site_name();

    if (!send_mail($email, $subject, $html)) {
        return ['ok' => false, 'msg' => '验证邮件发送失败，请稍后重试'];
    }
    return ['ok' => true, 'msg' => '验证邮件已发送，请查收（含垃圾箱）'];
}

/**
 * 发送重置密码邮件（M4 使用，此处一并定义便于复用）
 *
 * @return array{ok:bool, msg:string}
 */
function email_send_reset(int $userId, string $email): array {
    if (!mail_is_configured()) {
        error_log('[EMAIL_FLOW] 邮件服务未配置，跳过重置邮件: uid=' . $userId);
        return ['ok' => false, 'msg' => '邮件服务暂不可用，请稍后重试'];
    }

    $issued = email_token_issue($userId, $email, 'reset');
    if ($issued === null) {
        error_log('[EMAIL_FLOW] 重置令牌签发失败: uid=' . $userId);
        return ['ok' => false, 'msg' => '重置邮件生成失败，请稍后重试'];
    }

    $url  = mail_reset_url($issued['selector'], $issued['token']);
    $html = render_reset_email($url);
    $subject = '重置密码 - ' . email_site_name();

    if (!send_mail($email, $subject, $html)) {
        return ['ok' => false, 'msg' => '重置邮件发送失败，请稍后重试'];
    }
    return ['ok' => true, 'msg' => '如果该邮箱已注册，我们已发送重置邮件'];
}
