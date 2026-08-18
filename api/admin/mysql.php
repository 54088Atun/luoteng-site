<?php
require __DIR__ . '/../config.php';
require_admin();

// 获取表列表及行数
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'tables';
    if ($action === 'tables') {
        $tables = [];
        $pdo = db();
        $result = $pdo->query("SHOW TABLE STATUS")->fetchAll();
        foreach ($result as $row) {
            $tables[] = [
                'name' => $row['Name'],
                'rows' => (int)($row['Rows'] ?? 0),
                'engine' => $row['Engine'] ?? '',
                'size_mb' => round((int)($row['Data_length'] ?? 0) / 1048576 + (int)($row['Index_length'] ?? 0) / 1048576, 2),
            ];
        }
        json_out(['ok' => true, 'tables' => $tables]);
    } elseif ($action === 'columns') {
        $table = $_GET['table'] ?? '';
        if (empty($table)) {
            json_out(['ok' => false, 'msg' => '缺少表名'], 400);
        }
        // 防止注入：只允许字母数字下划线
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            json_out(['ok' => false, 'msg' => '无效表名'], 400);
        }
        $pdo = db();
        $columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll();
        $cols = [];
        foreach ($columns as $col) {
            $cols[] = [
                'field' => $col['Field'],
                'type' => $col['Type'],
                'null' => $col['Null'],
                'key' => $col['Key'],
                'default' => $col['Default'],
                'extra' => $col['Extra'],
            ];
        }
        json_out(['ok' => true, 'table' => $table, 'columns' => $cols]);
    } else {
        json_out(['ok' => false, 'msg' => '未知操作'], 400);
    }
    exit;
}

// 执行 SQL 查询（仅超级管理员）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($_SESSION['role'] !== 'super_admin') {
        json_out(['ok' => false, 'msg' => '仅超级管理员可执行 SQL'], 403);
    }
    $body = get_post();
    $sql = trim($body['sql'] ?? '');

    if (empty($sql)) {
        json_out(['ok' => false, 'msg' => '请输入 SQL 语句'], 400);
    }

    // 安全检查：仅允许只读语句
    $firstWord = strtoupper(strtok($sql, " \t\n\r\0\x0B("));
    $allowed = ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN'];
    if (!in_array($firstWord, $allowed, true)) {
        json_out(['ok' => false, 'msg' => '仅允许 SELECT / SHOW / DESCRIBE / EXPLAIN 查询'], 400);
    }

    // 防止多语句注入
    if (preg_match('/;\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE|REPLACE|GRANT|REVOKE|SET|FLUSH)/i', $sql)) {
        json_out(['ok' => false, 'msg' => '禁止执行多条语句'], 400);
    }

    try {
        $start = microtime(true);
        $pdo = db();
        $stmt = $pdo->query($sql);
        $result = $stmt->fetchAll();
        $elapsed = round((microtime(true) - $start) * 1000, 2);

        // 记录审计日志
        logMysqlQuery($pdo, $sql, $elapsed);

        $rows = is_array($result) ? $result : [];
        $count = count($rows);

        // 限制返回行数
        if ($count > 1000) {
            $rows = array_slice($rows, 0, 1000);
            $truncated = true;
        } else {
            $truncated = false;
        }

        // 提取列名
        $columns = [];
        if ($count > 0 && is_array($rows[0])) {
            $columns = array_keys($rows[0]);
        }

        json_out([
            'ok' => true,
            'columns' => $columns,
            'rows' => $rows,
            'count' => $count,
            'truncated' => $truncated,
            'elapsed_ms' => $elapsed,
        ]);
    } catch (Exception $e) {
        json_out(['ok' => false, 'msg' => '查询错误: ' . $e->getMessage()], 500);
    }
}

function logMysqlQuery(PDO $pdo, string $sql, float $elapsed): void {
    try {
        $adminId = (int)($_SESSION['user_id'] ?? 0);
        $adminName = $_SESSION['username'] ?? '';
        if (empty($adminName) && $adminId > 0) {
            $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$adminId]);
            $adminName = $stmt->fetchColumn() ?: '';
        }
        $detail = json_encode([
            'sql' => mb_strimwidth($sql, 0, 2000, '...'),
            'elapsed_ms' => $elapsed,
        ], JSON_UNESCAPED_UNICODE);
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $stmt = $pdo->prepare('INSERT INTO admin_logs (admin_id, admin_name, action, detail, ip, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
        $stmt->execute([$adminId, $adminName, 'mysql_query', $detail, $ip]);
    } catch (Throwable $e) {
        // 审计日志记录失败不应影响主查询，仅静默忽略
        error_log('mysql.php 审计日志写入失败: ' . $e->getMessage());
    }
}
