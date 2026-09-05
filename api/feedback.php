<?php
require_once __DIR__ . '/config.php';

// 自动建表
try {
    $db = db();
    $db->exec("CREATE TABLE IF NOT EXISTS feedback (
        id INT AUTO_INCREMENT PRIMARY KEY,
        content TEXT NOT NULL,
        contact VARCHAR(100) NOT NULL COMMENT '邮箱或手机号',
        user_id INT DEFAULT NULL,
        is_read TINYINT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {
    json_out(['success' => false, 'message' => '数据库初始化失败: ' . $e->getMessage()], 500);
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

// GET /api/feedback.php?action=list — 获取反馈列表
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'list') {
    require_backend();
    $db = db();
    $stmt = $db->query("SELECT * FROM feedback ORDER BY created_at DESC");
    $data = $stmt->fetchAll();
    // 输出转义防 XSS
    foreach ($data as &$r) {
        $r['content'] = h($r['content']);
        $r['contact'] = h($r['contact']);
        // 观察者仅查看：联系方式属隐私数据，按 **** 脱敏
        $r['contact'] = mask_privacy($r['contact']);
    }
    unset($r);
    json_out(['success' => true, 'data' => $data]);
}

// GET /api/feedback.php?action=unread_count — 获取未读反馈数
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'unread_count') {
    require_backend();
    $db = db();
    $stmt = $db->query("SELECT COUNT(*) FROM feedback WHERE is_read = 0");
    $count = (int)$stmt->fetchColumn();
    json_out(['success' => true, 'count' => $count]);
}

// POST /api/feedback.php?action=read — 标记已读
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'read') {
    require_admin();
    verify_csrf();
    $input = get_post();
    $id = intval($input['id'] ?? 0);
    if ($id <= 0) {
        json_out(['success' => false, 'message' => '无效的ID'], 400);
    }
    $db = db();
    $stmt = $db->prepare("UPDATE feedback SET is_read = 1 WHERE id = ?");
    $stmt->execute([$id]);
    json_out(['success' => true, 'message' => '已标记为已读']);
}

// POST /api/feedback.php — 提交反馈（无需 action 参数）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === '') {
    // 防垃圾：每 IP 每 60 秒最多 5 次
    ratelimit('feedback', 5, 60);

    $input = get_post();
    $content = trim($input['content'] ?? '');
    $contact = trim($input['contact'] ?? '');

    if (empty($content) || empty($contact)) {
        json_out(['success' => false, 'message' => '反馈内容和联系方式不能为空'], 400);
    }
    if (sensitive_words($content)) {
        json_out(['success' => false, 'message' => '内容包含不当词汇'], 400);
    }

    // 验证码校验（一次性，不区分大小写；5 分钟过期）
    $captcha = trim($input['captcha'] ?? '');
    $expected = $_SESSION['captcha'] ?? null;
    $captchaTs = $_SESSION['captcha_ts'] ?? 0;
    if ($captcha === '' || $expected === null || time() - $captchaTs > 300) {
        json_out(['success' => false, 'message' => '验证码已过期，请刷新后重试'], 400);
    }
    if (strcasecmp($captcha, (string)$expected) !== 0) {
        json_out(['success' => false, 'message' => '验证码错误'], 400);
    }
    unset($_SESSION['captcha'], $_SESSION['captcha_ts']);

    $user_id = $_SESSION['user_id'] ?? null;

    $db = db();
    $stmt = $db->prepare("INSERT INTO feedback (content, contact, user_id) VALUES (?, ?, ?)");
    $stmt->execute([$content, $contact, $user_id]);

    // 通知 — Server酱优先（复用 SERVERCHAN_KEY 环境变量），失败则 mail() 兜底并写日志
    $serverKey = getenv('SERVERCHAN_KEY') ?: '';
    $title = '【陆筒工作室】新反馈';
    $desp  = "反馈内容：{$content}\n联系方式：{$contact}\n用户ID：" . ($user_id ?: '游客') . "\n时间：" . date('Y-m-d H:i:s');
    $notified = false;

    if ($serverKey !== '') {
        $ctx = stream_context_create(['http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query(['title' => $title, 'desp' => $desp]),
            'timeout' => 10,
        ]]);
        $resp = @file_get_contents('https://sctapi.ftqq.com/' . $serverKey . '.send', false, $ctx);
        if ($resp !== false) $notified = true;
    }

    if (!$notified) {
        $to = 'your-email@example.com';
        $subject = $title;
        $mailSent = @mail($to, $subject, $desp, 'Content-Type: text/plain; charset=UTF-8');
        if (!$mailSent) {
            $logFile = __DIR__ . '/feedback_mails.log';
            $logEntry = sprintf("[%s] Contact: %s | Content: %s\n", date('Y-m-d H:i:s'), $contact, $content);
            file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
        }
    }

    json_out(['success' => true, 'message' => '反馈已提交']);
}

// 未匹配到有效路由
json_out(['success' => false, 'message' => '无效的请求'], 400);
