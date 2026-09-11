<?php
require __DIR__ . '/config.php';

ratelimit('login', 10, 60);  // 每分钟最多 10 次登录尝试
check_login_lock();           // 5 分钟内失败 5 次则锁定 15 分钟

$data = get_post();
$account = trim($data['account'] ?? '');
$password = $data['password'] ?? '';

if ($account === '' || $password === '') {
    json_out(['ok' => false, 'msg' => '账号或密码不能为空'], 400);
}

// 密码规则：新密码为 8-20 位不含空格的任意字符（数字/字母/特殊字符均可）
// 兼容旧 6 位数字密码：6 位输入时自动在末尾补两个 0，并标记为 legacy_6digit
$isSixDigit = preg_match('/^\d{6}$/', $password);
$isNewFormat = preg_match('/^\S{8,20}$/', $password);
if (!$isNewFormat && !$isSixDigit) {
    json_out(['ok' => false, 'msg' => '密码为 6 位旧数字密码，或 8-20 位不含空格的任意字符'], 400);
}

$pdo = db();

// 自动识别：手机号 / 邮箱 / 用户名
// 注意：$field 必须来自白名单，禁止直接拼接用户输入
if (preg_match('/^1[3-9]\d{9}$/', $account)) {
    $field = 'phone';
} elseif (filter_var($account, FILTER_VALIDATE_EMAIL)) {
    $field = 'email';
} else {
    $field = 'username';
}
// 纵深防御：显式白名单校验，防止未来改动引入注入
if (!in_array($field, ['phone', 'email', 'username'], true)) {
    json_out(['ok' => false, 'msg' => '无效的登录方式'], 400);
}

$stmt = $pdo->prepare("SELECT id, username, nickname, role, password_hash, legacy_6digit, email FROM users WHERE $field = ?");
$stmt->execute([$account]);
$user = $stmt->fetch();

$verified = false;
$legacyPrompt = false;
$upgradeHash = false;

if ($user) {
    // 1. 按输入原样验证（8 位新密码 / 6 位旧密码原始 hash）
    if (password_verify($password, $user['password_hash'])) {
        $verified = true;
        // 若 6 位密码直接命中旧 hash，说明是未迁移的旧用户
        if ($isSixDigit) {
            $legacyPrompt = true;
            $upgradeHash = true;
        }
    }
    // 2. 6 位输入且原样失败：尝试末尾补 00 后验证（已迁移的旧用户）
    elseif ($isSixDigit && password_verify($password . '00', $user['password_hash'])) {
        $verified = true;
        $legacyPrompt = true;
    }
}

if (!$verified) {
    record_login_fail();
    json_out(['ok' => false, 'msg' => '账号或密码错误'], 401);
}

// 登录成功，清理失败记录
clear_login_fail();

// 旧 6 位用户首次登录：将 hash 升级为 "原密码 + 00" 并标记
if ($upgradeHash) {
    $newHash = password_hash($password . '00', PASSWORD_BCRYPT);
    $pdo->prepare('UPDATE users SET password_hash = ?, legacy_6digit = 1 WHERE id = ?')
        ->execute([$newHash, $user['id']]);
}

$pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);

// 会话固定防护：登录成功后重新生成 session ID（销毁旧会话文件）
session_regenerate_id(true);

$_SESSION['user_id'] = $user['id'];
$_SESSION['username'] = $user['username'];
$_SESSION['role'] = $user['role'];

// 管理员登录记录日志
if (in_array($user['role'], ['super_admin', 'admin', 'observer'])) {
    admin_log('login', json_encode(['nickname' => $user['nickname'], 'role' => $user['role']]));
}

$response = ['ok' => true, 'msg' => '登录成功', 'user' => [
    'id' => (int)$user['id'],
    'username' => $user['username'],
    'nickname' => $user['nickname'],
    'role' => $user['role']
]];

// 原 6 位密码用户登录后给出提示
if ($legacyPrompt || $user['legacy_6digit']) {
    $response['legacy_6digit'] = true;
    $response['msg'] = '登录成功。您的账户仍使用原 6 位密码，系统已自动在末尾补两个 0 以兼容新规则，建议尽快修改密码。';
}

// ===== 邮箱验证状态（D4 懒验证）=====
// 登录不因未验证被拦截（验证状态交由前端守卫引导），仅在需要时补发一封验证邮件。
$userEmail = trim((string)($user['email'] ?? ''));
$hasEmailVerifiedCol = function_exists('users_has_email_verified') && users_has_email_verified();
$isExemptRole = in_array((string)$user['role'], ['super_admin', 'admin'], true);

$emailVerified = false;
if ($hasEmailVerifiedCol && !$isExemptRole && $userEmail !== '') {
    $stmt = $pdo->prepare('SELECT email_verified FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $emailVerified = ((int)$stmt->fetchColumn() === 1);
}

$response['user']['email'] = $userEmail !== '' ? $userEmail : null;
$response['user']['email_verified'] = $isExemptRole ? 1 : ($emailVerified ? 1 : 0);
if ($isExemptRole) {
    $response['user']['email_verify_exempt'] = 1;
}

// 懒验证：未验证且邮箱非空时补发一封；已有未过期令牌则不重复发（避免每次登录都发信）
if ($hasEmailVerifiedCol && !$isExemptRole && $userEmail !== '' && !$emailVerified) {
    try {
        require_once __DIR__ . '/email_flow_lib.php';
        if (!email_token_has_active((int)$user['id'], 'verify')) {
            $sent = email_send_verification((int)$user['id'], $userEmail);
            if (!empty($sent['ok'])) {
                $response['user']['email_verify_sent'] = 1;
            }
        } else {
            $response['user']['email_verify_pending'] = 1;
        }
    } catch (Throwable $e) {
        // 发信失败不影响登录
        error_log('[LOGIN] 验证邮件补发失败: ' . $e->getMessage());
    }
}

json_out($response);
