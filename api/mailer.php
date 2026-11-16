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
        'from_name'  => defined('MAIL_FROM_NAME') ? (string)MAIL_FROM_NAME : '陆筒分享',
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
    return 'https://www.luoteng.top';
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
 * @param string      $to      收件地址
 * @param string      $subject 邮件主题（UTF-8）
 * @param string      $html    邮件 HTML 正文
 * @param array|null &$meta    出参：发信结果摘要，便于上层埋点。结构：
 *                             ['ok'=>bool, 'response'=>string, 'error'=>string]
 *                             不传该参数时行为与旧版完全一致（向后兼容）
 * @return bool 成功返回 true；未配置 / 地址非法 / SMTP 异常均返回 false 并写日志
 */
function send_mail(string $to, string $subject, string $html, ?array &$meta = null): bool {
    // 默认先置失败，任何提前返回的分支都不会留下脏值
    $meta = ['ok' => false, 'response' => '', 'error' => ''];

    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('[MAIL] 收件地址非法，已跳过：' . $subject);
        $meta['error'] = '收件地址非法';
        return false;
    }

    $cfg = mail_config();
    if ($cfg['host'] === '' || $cfg['user'] === '' || $cfg['pass'] === '') {
        error_log('[MAIL] 未配置 SMTP（缺少 api/mail_config.local.php），已跳过：' . $subject);
        $meta['error'] = 'SMTP 未配置';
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

        // ---- SMTP 应答采集 ----
        //
        // 为什么必须开 DEBUG 才能拿到有意义的应答：
        // getLastReply() 返回「最后一次」应答，而发信成功后 PHPMailer 会发 QUIT，
        // 服务端回「221 Bye」——直接用它会让邮件日志里永远只看到 221 Bye，
        // 看不到真正有价值的「250 Data Ok: queued as ...」（已实测确认）。
        //
        // 故开启 DEBUG_SERVER 并挂 Debugoutput 回调截留服务端应答：
        //  - 回调接管输出后不再 echo，Web 请求的 JSON 响应不会被污染
        //  - 只保留 SERVER -> CLIENT 行；CLIENT 行一律丢弃，
        //    从源头避免任何客户端凭据进入邮件日志
        //    （PHPMailer 本身已把密码打印为 [credentials hidden]，这里再兜一层）
        //  - CLI 调试模式（scripts/test_mail.php 等排查场景）额外回显完整会话
        $smtpReplies = [];
        $echoTrace   = ($cfg['debug'] && PHP_SAPI === 'cli');
        $mail->SMTPDebug  = SMTP::DEBUG_SERVER;
        $mail->Debugoutput = function ($str, $level) use (&$smtpReplies, $echoTrace): void {
            $str = (string)$str;
            if (preg_match('/SERVER -> CLIENT:\s*(\d{3}[^\r\n]*)/i', $str, $m)) {
                $smtpReplies[] = trim($m[1]);
            }
            if ($echoTrace) {
                echo $str, "\n";
            }
        };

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

        // 取 DATA 阶段的服务端应答（「250 Data Ok: queued as ...」）。
        // 取最后一个 250：EHLO / MAIL FROM / RCPT TO 的 250 会被后面的覆盖，
        // 而 QUIT 的 221 不以 250 开头，天然排除。
        $reply = '';
        foreach ($smtpReplies as $r) {
            if (str_starts_with($r, '250')) {
                $reply = $r;
            }
        }
        // 回退：极端情况下未捕获到（如连接中途异常），退回 getLastReply()。
        // 取不到就保持空串，绝不伪造成 '250 OK'。
        if ($reply === '') {
            try {
                $smtp = $mail->getSMTPInstance();
                if (is_object($smtp) && method_exists($smtp, 'getLastReply')) {
                    $reply = trim((string)$smtp->getLastReply());
                }
            } catch (\Throwable $e2) {
                $reply = '';
            }
        }
        $meta = ['ok' => true, 'response' => $reply, 'error' => ''];
        return true;
    } catch (MailException $e) {
        error_log('[MAIL] 发送失败：' . $e->getMessage() . ' | to=' . $to . ' | subject=' . $subject);
        // 失败原因仅入库 / 写日志，绝不向调用方回显 SMTP 原始报错
        $meta = ['ok' => false, 'response' => '', 'error' => $e->getMessage()];
        return false;
    } catch (\Throwable $e) {
        error_log('[MAIL] 发送异常：' . $e->getMessage() . ' | to=' . $to);
        $meta = ['ok' => false, 'response' => '', 'error' => $e->getMessage()];
        return false;
    }
}

/**
 * 邮件正文外壳（内联样式 + table 布局，兼容老版邮箱客户端）
 *
 * @param string $title      主标题
 * @param string $bodyHtml   正文段落（内部 HTML）
 * @param string $dangerNote 红色风险提示，空串则不渲染
 * @param string $toEmail    收件邮箱，非空时在标题下渲染「本邮件发送至 …」一行，
 *                           帮助多邮箱用户确认邮件去向
 */
function mail_layout(string $title, string $bodyHtml, string $dangerNote = '', string $toEmail = ''): string {
    $titleEsc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $dangerBlock = '';
    if ($dangerNote !== '') {
        $dangerBlock = '<p style="margin:0 0 8px;color:#c0392b;font-size:14px;line-height:1.7;">'
            . htmlspecialchars($dangerNote, ENT_QUOTES, 'UTF-8') . '</p>';
    }
    $toLine = '';
    $titleMargin = 'margin:0 0 18px;';
    if ($toEmail !== '') {
        $titleMargin = 'margin:0 0 8px;';
        $toLine = '<p style="margin:0 0 18px;color:#9a9a9a;font-size:13px;line-height:1.6;">'
            . '本邮件发送至 ' . htmlspecialchars($toEmail, ENT_QUOTES, 'UTF-8') . '</p>';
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
        . '<h1 style="' . $titleMargin . 'font-size:20px;line-height:1.4;color:#1a1a1a;font-weight:700;">'
        . $titleEsc . '</h1>'
        . $toLine
        . $bodyHtml
        . $dangerBlock
        . '<hr style="border:none;border-top:1px solid #ececec;margin:26px 0 16px;">'
        . '<p style="margin:0;color:#9a9a9a;font-size:12px;line-height:1.6;">'
        . '陆筒工作室 · 此邮件由系统自动发送，请勿直接回复。<br>'
        . '如对本次操作有疑问，请联系 '
        . htmlspecialchars(mail_config()['reply_to'] ?: 'support@luoteng.top', ENT_QUOTES, 'UTF-8')
        . '</p>'
        . '</td></tr></table>'
        . '</td></tr></table>'
        . '</body></html>';
}

/**
 * 按钮 + 备用链接（按钮无法点击时用户仍可复制）
 *
 * @param string $url    目标链接
 * @param string $btnText 按钮文字
 * @param string $note   夹注：渲染在按钮与备用链接之间（如「该链接 1 小时内有效」），
 *                       让有效期说明紧跟行动引导，而不是被长 URL 隔开
 */
function mail_button_block(string $url, string $btnText, string $note = ''): string {
    $urlEsc = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $btnEsc = htmlspecialchars($btnText, ENT_QUOTES, 'UTF-8');
    $noteBlock = '';
    $btnMargin = 'margin:0 0 26px;';
    if ($note !== '') {
        $btnMargin = 'margin:0 0 14px;';
        $noteBlock = '<p style="margin:0 0 18px;color:#8a8a8a;font-size:14px;line-height:1.6;">'
            . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    return '<p style="' . $btnMargin . '">'
        . '<a href="' . $urlEsc . '" target="_blank" rel="noopener noreferrer" '
        . 'style="display:inline-block;padding:13px 30px;background:#8cb4c5;color:#101418;'
        . 'text-decoration:none;border-radius:8px;font-weight:600;font-size:16px;">'
        . $btnEsc . '</a></p>'
        . $noteBlock
        . '<p style="margin:0 0 8px;color:#8a8a8a;font-size:14px;">'
        . '按钮无法点击？请复制以下链接到浏览器打开：</p>'
        . '<p style="margin:0 0 24px;color:#4a4a4a;font-size:13px;word-break:break-all;">'
        . $urlEsc . '</p>';
}

/**
 * 邮箱验证邮件正文
 *
 * 该模板被多个场景共用（注册 / 登录补发 / 换绑邮箱 / 重发），因此开头一句由
 * $intro 按场景传入；不传时用中性的默认句，不再写死「感谢注册」。
 *
 * @param string $url    验证链接（含 selector + token）
 * @param string $email  收件邮箱，用于外壳的收件行
 * @param string $intro  场景首句，空串用默认
 */
function render_verify_email(string $url, string $email = '', string $intro = ''): string {
    $first = $intro !== '' ? $intro : '你的陆筒分享账号尚未完成邮箱验证。';
    $body = '<p style="margin:0 0 16px;color:#4a4a4a;">'
        . htmlspecialchars($first, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p style="margin:0 0 24px;color:#4a4a4a;">'
        . '请点击下方按钮完成邮箱验证，验证通过后即可正常投稿、评论与互动。</p>'
        . mail_button_block($url, '验证邮箱', '该链接 1 小时内有效，且只能使用一次。')
        . '<p style="margin:0;color:#8a8a8a;font-size:14px;">'
        . '若非本人操作，请忽略本邮件，你的账号不会有任何变化。</p>';

    return mail_layout('验证你的邮箱', $body, '', $email);
}

/**
 * 重置密码邮件正文
 *
 * 提示语保持中性：收件人正是「登不进去」的用户，不出现
 * 「建议尽快登录并修改密码」这类自相矛盾的引导。
 *
 * @param string $url   重置链接（含 selector + token）
 * @param string $email 收件邮箱，用于外壳的收件行
 */
function render_reset_email(string $url, string $email = ''): string {
    $body = '<p style="margin:0 0 16px;color:#4a4a4a;">'
        . '你（或使用你账号的人）请求了重置密码。</p>'
        . '<p style="margin:0 0 24px;color:#4a4a4a;">'
        . '点击下方按钮设置新密码；重置成功后，原密码将立即失效。</p>'
        . mail_button_block($url, '重置密码', '该链接 1 小时内有效，且只能使用一次。')
        . '<p style="margin:0;color:#8a8a8a;font-size:14px;">'
        . '若非本人操作，可忽略本邮件；在你点击上方链接并设置新密码之前，原密码不会被更改。</p>';

    return mail_layout('重置密码', $body, '', $email);
}
