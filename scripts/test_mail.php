<?php
/**
 * 邮件发送连通性测试脚本（一次性使用）
 *
 * 用法：
 *   php scripts/test_mail.php <收件邮箱>
 *
 * 说明：
 *   - 仅命令行执行，避免被 Web 直接访问
 *   - 会真实调用 SMTP 发信，请确认收件地址可收信
 *   - 输出 SMTP 调试信息（DEBUG_SERVER），便于排查认证 / 端口 / 域名验证问题
 *   - 若需跳过调试输出，将 api/mail_config.local.php 的 MAIL_DEBUG 置为 false
 */

if (PHP_SAPI !== 'cli') {
    exit("本脚本仅允许命令行执行\n");
}

$to = $argv[1] ?? '';
if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    exit("用法：php scripts/test_mail.php <收件邮箱>\n");
}

// 强制开启调试输出（本脚本为 CLI，mailer.php 仅在 CLI 下允许 DEBUG_SERVER）
$GLOBALS['__MAIL_DEBUG_OVERRIDE'] = true;

require_once __DIR__ . '/../api/mailer.php';

echo "=== 发信配置检查 ===\n";
$cfg = mail_config();
printf("SMTP 主机 : %s\n", $cfg['host']);
printf("端口/加密 : %d / %s\n", $cfg['port'], $cfg['secure']);
printf("发信地址  : %s\n", $cfg['user']);
printf("发件人    : %s <%s>\n", $cfg['from_name'], $cfg['from'] !== '' ? $cfg['from'] : $cfg['user']);
printf("回信地址  : %s\n", $cfg['reply_to'] !== '' ? $cfg['reply_to'] : '(未设置)');
printf("站点地址  : %s\n", mail_site_url());
printf("密码长度  : %d 位（不回显内容）\n", strlen($cfg['pass']));
echo "配置就绪  : " . (mail_is_configured() ? '是' : '否 —— 请检查 api/mail_config.local.php') . "\n";

echo "\n=== 预览邮件链接拼接 ===\n";
echo mail_verify_url('DEMOSELECTOR123', 'DEMOTOKEN456') . "\n";
echo mail_reset_url('DEMOSELECTOR123', 'DEMOTOKEN456') . "\n";

echo "\n=== 开始发送测试邮件到 {$to} ===\n";
$html = render_verify_email(mail_verify_url('DEMOSELECTOR123', 'DEMOTOKEN456'));
$ok = send_mail($to, '【测试】邮箱验证功能连通性测试 - 陆筒工作室', $html);

echo "\n=== 结果 ===\n";
if ($ok) {
    echo "✅ 发送成功，请检查收件箱（含垃圾箱）。\n";
    echo "   注意：测试邮件的验证按钮指向演示链接，点击无效属正常。\n";
    exit(0);
}

echo "❌ 发送失败，请查看上方 SMTP 调试信息与 PHP error_log。\n";
echo "   常见原因：\n";
echo "   1. 发信域名未验证通过 → 回控制台确认状态\n";
echo "   2. SMTP 密码错误 → 重新在发信地址处「设置 SMTP 密码」\n";
echo "   3. 出站 465 端口被拦截 → 在宝塔/安全组放行出站 465\n";
echo "   4. 发信地址类型为「批量邮件」→ 需改为「触发邮件」\n";
echo "   5. PHP 缺少 openssl 扩展 → 检查 php -m | grep openssl\n";
exit(1);
