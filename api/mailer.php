<?php
/**
 * api/mailer.php —— 统一邮件发送封装
 *
 * 设计要点：
 *  - 配置读取优先级：api/mail_config.local.php → 常量缺失则视为未配置，静默返回 false
 *  - 发信失败只写 error_log，绝不向调用方回显 SMTP 原始报错（防信息泄露）
 *  - 邮件正文 HTML 在本文件内渲染，不使用阿里云控制台模板
 *    （控制台模板需 1-3 个工作日审核，且要求带退订链接，与事务性邮件语义冲突）
 *  - 链接由调用方按用户动态拼接（含真实 selector + token），本文件只负责渲染
 *  - SMTP 接口无法自动获取控制台回信地址，必须显式 addReplyTo
 *
 * 依赖：lib/PHPMailer/（v6.9.3，已内联入库，无需服务器安装 composer）
 */

require_once __DIR__ . '/../lib/PHPMailer/Exception.php';
require_once __DIR__ . '/../lib/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../lib/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailException;

/**
 * 读取发信配置（静态缓存，单次请求只加载一次本地配置）
 */
function mail_config(): array {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $local = __DIR__ . '/mail_config.local.php';
    if (is_file($local)) {
        require_once $local;
    }

    $cfg = [
        'host'       => defined('MAIL_HOST') ? (string)MAIL_HOST : '',
        'port'       => defined('MAIL_PORT') ? (int)MAIL_PORT : 465,
        'secure'     => defined('MAIL_SECURE') ? (string)MAIL_SECURE : 'ssl',
        'user'       => defined('MAIL_USER') ? (string)MAIL_USER : '',
        'pass'       => defined('MAIL_PASS') ? (string)MAIL_PASS : '',
        'from'       => defined('MAIL_FROM') ? (string)MAIL_FROM : '',
        'from_name'  => defined('MAIL_FROM_NAME') ? (string)MAIL_FROM_NAME : '陆筒工作室',
        'reply_to'   => defined('MAIL_REPLY_TO') ? (string)MAIL_REPLY_TO : '',
        'site_url'   => defined('MAIL_SITE_URL') ? rtrim((string)MAIL_SITE_URL, '/') : '',
        // 允许测试脚本通过 $GLOBALS['__MAIL_DEBUG_OVERRIDE'] 强制开启调试输出
        'debug'      => array_key_exists('__MAIL_DEBUG_OVERRIDE', $GLOBALS)
            ? (bool)$GLOBALS['__MAIL_DEBUG_OVERRIDE']
            : (defined('MAIL_DEBUG') ? (bool)MAIL_DEBUG : false),
    ];
    return $cfg;
}

/** 发信能力是否已就绪（未配置时业务侧可跳过发信而不报错） */
function mail_is_configured(): bool {
    $cfg = mail_config();
    return $cfg['host'] !== '' && $cfg['user'] !== '' && $cfg['pass'] !== '';
}

/** 站点根地址：优先取配置；缺失时按当前请求推断（CLI 下回退生产域名） */
function mail_site_url(): string {
    $cfg = mail_config();
    if ($cfg['site_url'] !== '') {
        return $cfg['site_url'];
    }
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host !== '' && preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        return ($https ? 'https' : 'http') . '://' . $host;
    }
    return 'https://luoteng.top';
}

/** 邮箱验证链接 */
function mail_verify_url(string $selector, string $token): string {
    return mail_site_url() . '/verify-email?selector=' . rawurlencode($selector)
        . '&token=' . rawurlencode($token);
}

/** 重置密码链接 */
function mail_reset_url(string $selector, string $token): string {
    return mail_site_url() . '/reset-password?selector=' . rawurlencode($selector)
        . '&token=' . rawurlencode($token);
}

/**
 * 发送邮件
 *
 * @param string $to      收件地址
 * @param string $subject 邮件主题（UTF-8）
 * @param string $html    邮件 HTML 正文
 * @return bool 成功返回 true；未配置 / 地址非法 / SMTP 异常均返回 false 并写日志
 */
function send_mail(string $to, string $subject, string $html): bool {
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('[MAIL] 收件地址非法，已跳过：' . $subject);
        return false;
    }

    $cfg = mail_config();
    if ($cfg['host'] === '' || $cfg['user'] === '' || $cfg['pass'] === '') {
        error_log('[MAIL] 未配置 SMTP（缺少 api/mail_config.local.php），已跳过：' . $subject);
        return false;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->CharSet  = 'UTF-8';
        $mail->Encoding = 'base64';

        $mail->Host       = $cfg['host'];
        $mail->Port       = $cfg['port'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['user'];
        $mail->Password   = $cfg['pass'];
        $mail->SMTPSecure = ($cfg['secure'] === 'tls')
            ? PHPMailer::ENCRYPTION_STARTTLS
            : PHPMailer::ENCRYPTION_SMTPS;
        $mail->Timeout    = 15;
        // 调试输出会直接 echo，Web 请求下必须强制关闭以免污染 JSON 响应
        $mail->SMTPDebug  = ($cfg['debug'] && PHP_SAPI === 'cli')
            ? SMTP::DEBUG_SERVER
            : SMTP::DEBUG_OFF;

        $from = $cfg['from'] !== '' ? $cfg['from'] : $cfg['user'];
        $mail->setFrom($from, $cfg['from_name']);
        if ($cfg['reply_to'] !== '' && filter_var($cfg['reply_to'], FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($cfg['reply_to']);
        }

        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        // msgHTML 会同时生成纯文本备选，提升非 HTML 客户端可读性与反垃圾评分
        $mail->msgHTML($html);

        $mail->send();
        return true;
    } catch (MailException $e) {
        error_log('[MAIL] 发送失败：' . $e->getMessage() . ' | to=' . $to . ' | subject=' . $subject);
        return false;
    } catch (\Throwable $e) {
        error_log('[MAIL] 发送异常：' . $e->getMessage() . ' | to=' . $to);
        return false;
    }
}

/**
 * 邮件正文外壳（内联样式 + table 布局，兼容老版邮箱客户端）
 *
 * @param string $title      主标题
 * @param string $bodyHtml   正文段落（内部 HTML）
 * @param string $dangerNote 红色风险提示，空串则不渲染
 */
function mail_layout(string $title, string $bodyHtml, string $dangerNote = ''): string {
    $titleEsc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $dangerBlock = '';
    if ($dangerNote !== '') {
        $dangerBlock = '<p style="margin:0 0 8px;color:#c0392b;font-size:14px;line-height:1.7;">'
            . htmlspecialchars($dangerNote, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    return '<!DOCTYPE html>'
        . '<html lang="zh-CN"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . $titleEsc . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f5f3f0;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" '
        . 'style="background:#f5f3f0;padding:24px 12px;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" '
        . 'style="max-width:560px;background:#ffffff;border-radius:14px;'
        . 'border:1px solid #e8e4de;padding:28px 26px;'
        . 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,\'PingFang SC\','
        . '\'Microsoft YaHei\',sans-serif;font-size:16px;line-height:1.7;color:#1a1a1a;">'
        . '<tr><td>'
        . '<h1 style="margin:0 0 18px;font-size:20px;line-height:1.4;color:#1a1a1a;font-weight:700;">'
        . $titleEsc . '</h1>'
        . $bodyHtml
        . $dangerBlock
        . '<hr style="border:none;border-top:1px solid #ececec;margin:26px 0 16px;">'
        . '<p style="margin:0;color:#9a9a9a;font-size:12px;line-height:1.6;">'
        . '陆筒工作室 · 此邮件由系统自动发送，请勿直接回复。<br>'
        . '如需帮助或不再接收此类邮件，请联系 '
        . htmlspecialchars(mail_config()['reply_to'] ?: 'support@luoteng.top', ENT_QUOTES, 'UTF-8')
        . '</p>'
        . '</td></tr></table>'
        . '</td></tr></table>'
        . '</body></html>';
}

/** 按钮 + 备用链接（按钮无法点击时用户仍可复制） */
function mail_button_block(string $url, string $btnText): string {
    $urlEsc = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $btnEsc = htmlspecialchars($btnText, ENT_QUOTES, 'UTF-8');

    return '<p style="margin:0 0 26px;">'
        . '<a href="' . $urlEsc . '" target="_blank" rel="noopener noreferrer" '
        . 'style="display:inline-block;padding:13px 30px;background:#8cb4c5;color:#101418;'
        . 'text-decoration:none;border-radius:8px;font-weight:600;font-size:16px;">'
        . $btnEsc . '</a></p>'
        . '<p style="margin:0 0 8px;color:#8a8a8a;font-size:14px;">'
        . '按钮无法点击？请复制以下链接到浏览器打开：</p>'
        . '<p style="margin:0 0 24px;color:#4a4a4a;font-size:13px;word-break:break-all;">'
        . $urlEsc . '</p>';
}

/** 邮箱验证邮件正文 */
function render_verify_email(string $url): string {
    $body = '<p style="margin:0 0 16px;color:#4a4a4a;">你好！感谢注册陆筒工作室。</p>'
        . '<p style="margin:0 0 24px;color:#4a4a4a;">'
        . '请点击下方按钮完成邮箱验证，验证通过后即可正常投稿、评论与互动。</p>'
        . mail_button_block($url, '验证邮箱')
        . '<p style="margin:0 0 8px;color:#8a8a8a;font-size:14px;">该链接 1 小时内有效。</p>'
        . '<p style="margin:0;color:#8a8a8a;font-size:14px;">'
        . '若非本人操作，请忽略本邮件，你的账号不会有任何变化。</p>';

    return mail_layout('验证你的邮箱', $body);
}

/** 重置密码邮件正文 */
function render_reset_email(string $url): string {
    $body = '<p style="margin:0 0 16px;color:#4a4a4a;">你好！我们收到了你的密码重置请求。</p>'
        . '<p style="margin:0 0 24px;color:#4a4a4a;">'
        . '请点击下方按钮前往设置新密码。为保障账号安全，重置后原密码将立即失效。</p>'
        . mail_button_block($url, '重置密码')
        . '<p style="margin:0 0 8px;color:#8a8a8a;font-size:14px;">'
        . '该链接 1 小时内有效，且只能使用一次。</p>';

    return mail_layout(
        '重置密码',
        $body,
        '若非本人操作，请立即忽略本邮件；若担心账号安全，建议尽快登录并修改密码。'
    );
}
