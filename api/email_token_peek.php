<?php
/**
 * api/email_token_peek.php —— 邮件链接「只校验不消费」探针 + 点击埋点
 *
 * 用途：前端打开验证 / 重置页时，先探一次链接是否有效，用于即时提示
 *      「链接过期 / 已被使用」等，而不消耗令牌（真正消费仍在 verify_email / reset_password）。
 *
 * 入参（GET，亦兼容 POST body）：
 *   selector  32 位十六进制
 *   token     64 位十六进制
 *   purpose   verify | reset
 *
 * 响应：
 *   { ok:true, valid:bool, code:'ok'|'not_found'|'used'|'expired'|'mismatch',
 *     msg:中文提示, purpose:string, email:掩码后的邮箱 }
 *   非法入参 400；迁移未就绪 503。无需登录。
 *
 * 限流：每 IP 每小时 30 次
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/email_token_lib.php';
require_once __DIR__ . '/mail_log_lib.php';

/**
 * 邮箱掩码：本地部分保留首字符，其余以 *** 代替。
 * 例：l***@163.com / liu@gmail.com → l***@gmail.com
 */
function email_token_peek_mask(string $email): string {
    $email = trim($email);
    if ($email === '') return '';
    $at = strpos($email, '@');
    if ($at === false) {
        return mb_substr($email, 0, 1, 'UTF-8') . '***';
    }
    $local  = substr($email, 0, $at);
    $domain = substr($email, $at); // 含 '@'
    $head   = $local === '' ? '' : mb_substr($local, 0, 1, 'UTF-8');
    return $head . '***' . $domain;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['ok' => false, 'msg' => '请求方式错误'], 405);
}

ratelimit('email_token_peek', 30, 3600);

$data = get_post();
$selector = trim((string)($data['selector'] ?? $_GET['selector'] ?? ''));
$token    = trim((string)($data['token']    ?? $_GET['token']    ?? ''));
$purpose  = trim((string)($data['purpose']  ?? $_GET['purpose']  ?? ''));

// 非法入参一律 400：格式不符直接拒绝，避免无意义查询
if (!preg_match('/^[0-9a-f]{32}$/i', $selector)
    || !preg_match('/^[0-9a-f]{64}$/i', $token)
    || !in_array($purpose, EMAIL_TOKEN_PURPOSES, true)) {
    json_out(['ok' => false, 'msg' => '参数不合法，请从邮件中的链接进入'], 400);
}

// 迁移未执行时该功能尚未开放（此期间不存在任何有效令牌，此处兜底防止 500）
if (!email_auth_ready()) {
    json_out(['ok' => false, 'msg' => '邮箱验证服务暂未开放，请稍后再试'], 503);
}

// 只校验不消费
$check = email_token_check($selector, $token, $purpose);
$code = $check['ok'] ? 'ok' : (string)$check['reason'];

// 点击埋点：无论有效与否都记录一次点击结果
mail_log_track_click($selector, $code);

$msg = $check['ok'] ? '链接有效，可继续操作' : email_token_reason_text($code, $purpose);

$email = '';
if ($check['ok'] && !empty($check['row']['email'])) {
    $email = email_token_peek_mask((string)$check['row']['email']);
}

json_out([
    'ok'      => true,
    'valid'   => $check['ok'],
    'code'    => $code,
    'msg'     => $msg,
    'purpose' => $purpose,
    'email'   => $email,
]);
