<?php
/**
 * 数据备份 / 导出（A-08）
 * GET /api/admin/backup.php?type=json|sql&tables=users,artworks,...
 * 需管理员权限。备份核心业务表（用户/作品/评论/公告/告白/心情/反馈/访问/日志/更新日志）。
 */
require __DIR__ . '/../config.php';
require_admin();

$type   = $_GET['type'] ?? 'json';
$tables = $_GET['tables'] ?? '';

if (!in_array($type, ['json', 'sql'], true)) {
    json_error('type 仅支持 json 或 sql', null, 400);
}

// 允许备份的表白名单（防止通过参数探测任意表）
$ALLOWED = [
    'users'        => '用户',
    'artworks'     => '作品',
    'artwork_images' => '作品图片',
    'comments'     => '评论',
    'announcements' => '公告',
    'confessions'  => '告白',
    'moods'        => '心情',
    'feedback'     => '反馈',
    'page_visits'  => '页面访问',
    'admin_logs'   => '操作日志',
    'changelog'    => '更新日志',
];

$selected = $tables === '' ? array_keys($ALLOWED) : array_filter(array_map('trim', explode(',', $tables)));
$selected = array_values(array_intersect($selected, array_keys($ALLOWED)));
if ($selected === []) {
    json_error('未选择有效的备份表', null, 400);
}

$pdo = db();
$stamp = date('Ymd_His');

/**
 * 逐表读取数据（容错）：表不存在/读取失败时跳过并在 $skipped 记录。
 */
$skipped = [];

if ($type === 'json') {
    // ===== JSON 备份：每表一个顶层 key =====
    $metaTables = [];
    $payload = ['meta' => [
        'exported_at' => date('Y-m-d H:i:s'),
        'site'        => 'luoteng.top',
    ]];
    foreach ($selected as $table) {
        try {
            $stmt = $pdo->query("SELECT * FROM `{$table}`");
            $payload[$table] = $stmt->fetchAll();
            $metaTables[$table] = $ALLOWED[$table];
        } catch (\Throwable $e) {
            $skipped[] = $table;
        }
    }
    $payload['meta']['tables'] = $metaTables;
    if ($skipped !== []) {
        $payload['meta']['skipped'] = $skipped;
        $payload['meta']['warning'] = '以下表不存在或不可读，已跳过：' . implode('、', array_map(fn($t) => $ALLOWED[$t] ?? $t, $skipped));
    }

    header('Content-Type: application/json; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"backup_{$stamp}.json\"");
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// ===== SQL 备份：CREATE TABLE IF NOT EXISTS + INSERT 语句 =====
header('Content-Type: application/sql; charset=utf-8');
header("Content-Disposition: attachment; filename=\"backup_{$stamp}.sql\"");
header('Cache-Control: no-store');

echo "-- LuoTeng 数据备份 {$stamp}\n";
echo "-- 生成时间: " . date('Y-m-d H:i:s') . "\nSET NAMES utf8mb4;\n\n";

foreach ($selected as $table) {
    try {
        // 表结构
        $stmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
        $row = $stmt->fetch(PDO::FETCH_NUM);
        $createSql = $row[1] ?? '';
        // 幂等化：替换为 IF NOT EXISTS
        $createSql = preg_replace('/^CREATE TABLE /i', 'CREATE TABLE IF NOT EXISTS ', $createSql);
        echo "-- ---------- 表: {$table} ({$ALLOWED[$table]}) ----------\n";
        echo "DROP TABLE IF EXISTS `{$table}`;\n";
        echo $createSql . ";\n\n";

        // 行数据（逐行 INSERT，避免超长 SQL）
        $stmt = $pdo->query("SELECT * FROM `{$table}`");
        $rows = $stmt->fetchAll();
        if ($rows === []) {
            echo "-- (空表，无数据)\n\n";
            continue;
        }
        foreach ($rows as $r) {
            $cols = array_map(fn($c) => '`' . $c . '`', array_keys($r));
            $vals = array_map(function ($v) {
                if ($v === null) return 'NULL';
                return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$v) . "'";
            }, array_values($r));
            echo "INSERT INTO `{$table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        echo "\n";
    } catch (\Throwable $e) {
        $skipped[] = $table;
        echo "-- (跳过: 表 {$table} 不存在或不可读)\n\n";
    }
}

if ($skipped !== []) {
    echo "-- 注意：以下表不存在或不可读，已跳过：" . implode('、', $skipped) . "\n";
}

echo "-- 备份完成\n";
exit;
