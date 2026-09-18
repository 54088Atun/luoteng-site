<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/moderation_lib.php'; // 复用幂等建表：确保 notifications 表就绪

// 自动建表（新表含统计列；旧表由 ensureStatsColumns 惰性补齐）
try {
    $db = db();
    $db->exec("CREATE TABLE IF NOT EXISTS announcements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        content TEXT NOT NULL,
        is_active TINYINT DEFAULT 1,
        view_count INT NOT NULL DEFAULT 0,
        close_count INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {
    json_out(['success' => false, 'message' => '数据库初始化失败: ' . $e->getMessage()], 500);
}

// A-06：幂等补齐统计列（旧表升级用）
function ensureStatsColumns(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo = db();
        foreach (['view_count INT NOT NULL DEFAULT 0', 'close_count INT NOT NULL DEFAULT 0'] as $colDef) {
            $col = explode(' ', $colDef)[0];
            $stmt = $pdo->query("SHOW COLUMNS FROM announcements LIKE '{$col}'");
            if ($stmt->fetch() === false) {
                $pdo->exec("ALTER TABLE announcements ADD COLUMN {$colDef}");
            }
        }
    } catch (Exception $e) {
        // 静默降级，不影响公告主流程
    }
}

// 消息推送版本字段（站内消息）：send_msg=公告是否推送到用户消息；msg_sent=已推送标记
function ensureMsgColumns(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo = db();
        foreach (['send_msg TINYINT(1) NOT NULL DEFAULT 0', 'msg_sent TINYINT(1) NOT NULL DEFAULT 0'] as $colDef) {
            $col = explode(' ', $colDef)[0];
            $stmt = $pdo->query("SHOW COLUMNS FROM announcements LIKE '{$col}'");
            if ($stmt->fetch() === false) {
                $pdo->exec("ALTER TABLE announcements ADD COLUMN {$colDef}");
            }
        }
    } catch (Exception $e) {
        // 静默
    }
}

/**
 * AI 生成内容后台追溯列（P0-5）：幂等补齐 ai_assisted。
 * 语义为粘性标记：曾采纳过 AI 文案即保留为 1，仅内部可查、不在前台展示。
 */
function ensureAiAssistedColumn(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo = db();
        $stmt = $pdo->query("SHOW COLUMNS FROM announcements LIKE 'ai_assisted'");
        if ($stmt->fetch() === false) {
            $pdo->exec("ALTER TABLE announcements ADD COLUMN ai_assisted TINYINT(1) NOT NULL DEFAULT 0 COMMENT '文本是否曾采纳 AI 生成内容（1=是，粘性标记，不对外展示）'");
        }
    } catch (Exception $e) {
        // 静默降级，不影响公告主流程
    }
}

/**
 * 将公告广播为所有注册用户的站内消息（幂等：msg_sent 已置 1 则跳过）
 */
function announce_broadcast_msg(int $announceId): void {
    try {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT title, content, send_msg, msg_sent FROM announcements WHERE id = ?');
        $stmt->execute([$announceId]);
        $row = $stmt->fetch();
        if (!$row || !(int)$row['send_msg'] || (int)$row['msg_sent']) return;
        $title = trim((string)$row['title']);
        $content = trim((string)$row['content']);

        $users = $pdo->query('SELECT id FROM users')->fetchAll(PDO::FETCH_COLUMN);
        if (!$users) return;

        $pdo->beginTransaction();
        // 多行批量插入（公告不拆行，标题即摘要）
        $rows = [];
        foreach ($users as $uid) {
            $rows[] = '(' . (int)$uid . ', \'announcement\', ' . $pdo->quote(mb_strimwidth($title, 0, 100, '', 'UTF-8'))
                . ', ' . $pdo->quote(mb_strimwidth($content, 0, 500, '', 'UTF-8')) . ', \'\', 0, NOW())';
        }
        if ($rows) {
            $pdo->exec('INSERT INTO notifications (user_id, kind, title, content, link, is_read, created_at) VALUES ' . implode(',', $rows));
        }
        $pdo->prepare('UPDATE announcements SET msg_sent = 1 WHERE id = ?')->execute([$announceId]);
        $pdo->commit();
    } catch (Throwable $e) {
        error_log('[ANNOUNCE_BROADCAST] ' . $e->getMessage());
        try { $pdo->rollBack(); } catch (Throwable $e2) {}
    }
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

// GET 无参数 — 公开，获取当前激活公告
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === '') {
    $db = db();
    $stmt = $db->query("SELECT id, title, content, created_at FROM announcements WHERE is_active = 1 ORDER BY created_at DESC");
    $data = $stmt->fetchAll();
    json_out(['success' => true, 'data' => $data]);
}

// GET ?action=track — 公开埋点（A-06）：展示 / 关闭计数，带限流
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'track') {
    ratelimit('ann_track', 30, 60);
    $id = (int)($_GET['id'] ?? 0);
    $type = $_GET['type'] ?? '';
    if ($id <= 0 || !in_array($type, ['view', 'close'], true)) {
        json_out(['success' => false, 'message' => '参数无效'], 400);
    }
    ensureStatsColumns();
    $db = db();
    $col = $type === 'close' ? 'close_count' : 'view_count';
    $db->prepare("UPDATE announcements SET {$col} = {$col} + 1 WHERE id = ?")->execute([$id]);
    json_out(['success' => true, 'message' => 'ok']);
}

// GET ?action=all — 后台用户（含观察者），获取全部公告
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'all') {
    require_backend();
    ensureStatsColumns();
    ensureMsgColumns();
    ensureAiAssistedColumn();
    $db = db();
    $stmt = $db->query("SELECT * FROM announcements ORDER BY created_at DESC");
    $data = $stmt->fetchAll();
    json_out(['success' => true, 'data' => $data]);
}

// POST — 管理员，添加公告
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    $input = get_post();
    $title = trim($input['title'] ?? '');
    $content = trim($input['content'] ?? '');

    if (empty($title) || empty($content)) {
        json_out(['success' => false, 'message' => '标题和内容不能为空'], 400);
    }
    ensureMsgColumns();
    ensureAiAssistedColumn();
    // 发布位置：send_msg=1 表示同步推送到用户站内消息；is_active 仍由用户/开关控制弹窗
    $sendMsg = !empty($input['send_msg']) ? 1 : 0;
    // AI 参与痕迹（P0-5）：前端在「采纳 AI 建议」后置位，仅内部记录、不对外展示
    $aiAssisted = !empty($input['ai_assisted']) ? 1 : 0;

    $db = db();
    $stmt = $db->prepare("INSERT INTO announcements (title, content, send_msg, is_active, ai_assisted) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$title, $content, $sendMsg, isset($input['is_active']) ? (int)$input['is_active'] : 1, $aiAssisted]);
    $announceId = (int)$db->lastInsertId();
    if ($sendMsg) {
        announce_broadcast_msg($announceId);
    }
    json_out(['success' => true, 'message' => '公告已发布', 'id' => $announceId]);
}

// PUT — 管理员，更新公告
if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    require_admin();
    $input = get_post();
    $id = intval($input['id'] ?? 0);
    if ($id <= 0) {
        json_out(['success' => false, 'message' => '无效的ID'], 400);
    }

    $fields = [];
    $params = [];

    if (isset($input['title'])) {
        $fields[] = "title = ?";
        $params[] = trim($input['title']);
    }
    if (isset($input['content'])) {
        $fields[] = "content = ?";
        $params[] = trim($input['content']);
    }
    if (isset($input['is_active'])) {
        $fields[] = "is_active = ?";
        $params[] = intval($input['is_active']);
    }
    if (isset($input['send_msg'])) {
        ensureMsgColumns();
        $fields[] = "send_msg = ?";
        $params[] = !empty($input['send_msg']) ? 1 : 0;
    }
    // AI 参与痕迹（P0-5）：粘性标记 —— 曾采纳过 AI 文案即保留为 1，不被后续人工编辑清除。
    ensureAiAssistedColumn();
    if (!empty($input['ai_assisted'])) {
        $fields[] = "ai_assisted = 1";
    }

    if (empty($fields)) {
        json_out(['success' => false, 'message' => '没有需要更新的字段'], 400);
    }

    $params[] = $id;
    $db = db();
    $stmt = $db->prepare("UPDATE announcements SET " . implode(', ', $fields) . " WHERE id = ?");
    $stmt->execute($params);
    // 若本次更新把公告开启为「同步站内消息」，首次推送（msg_sent 门控）
    if (isset($input['send_msg']) && !empty($input['send_msg'])) {
        announce_broadcast_msg($id);
    }
    json_out(['success' => true, 'message' => '公告已更新']);
}

// DELETE — 管理员，删除公告
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    require_admin();
    verify_csrf();
    $input = get_post();
    $id = intval($input['id'] ?? 0);
    if ($id <= 0) {
        json_out(['success' => false, 'message' => '无效的ID'], 400);
    }

    $db = db();
    $stmt = $db->prepare("DELETE FROM announcements WHERE id = ?");
    $stmt->execute([$id]);
    json_out(['success' => true, 'message' => '公告已删除']);
}

// 未匹配到有效路由
json_out(['success' => false, 'message' => '无效的请求'], 400);
