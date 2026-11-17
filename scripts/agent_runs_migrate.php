<?php
/**
 * scripts/agent_runs_migrate.php - 建立 agent_runs / agent_steps（W8）
 *
 * 用法：php scripts/agent_runs_migrate.php
 * 幂等：SQL 内均为 CREATE TABLE IF NOT EXISTS，可重复执行。
 */
require_once __DIR__ . '/../api/config.php';

$sqlFiles = [
    __DIR__ . '/../sql/2026_11_15_agent_runs.sql',
    __DIR__ . '/../sql/2026_11_17_agent_ip_hash.sql',
    __DIR__ . '/../sql/2026_11_17_agent_fallback_reason.sql',
    __DIR__ . '/../sql/2026_11_18_agent_conversations.sql',
];

/** 迁移文件 → 目标列：MySQL 8 的 ADD COLUMN 没有 IF NOT EXISTS，按列存在性跳过 */
$guards = [
    '2026_11_17_agent_ip_hash.sql'        => 'ip_hash',
    '2026_11_17_agent_fallback_reason.sql' => 'fallback_reason',
];

$pdo = db();
$count = 0;
foreach ($sqlFiles as $sqlFile) {
    if (!is_file($sqlFile)) {
        fwrite(STDERR, "找不到 $sqlFile\n");
        exit(1);
    }

    $base = basename($sqlFile);
    if (isset($guards[$base])
        && $pdo->query("SHOW COLUMNS FROM agent_runs LIKE " . $pdo->quote($guards[$base]))->fetch() !== false) {
        echo "跳过已应用迁移：{$base}\n";
        continue;
    }

    $sql = (string)file_get_contents($sqlFile);
    // 只按真正的换行符切行：不能用 preg_split('/\R/')，它在未加 /u 时会把
    // UTF-8 多字节里的 0x85（NEL，例如「全」= E5 85 A8 的第二个字节）当成换行，
    // 把中文注释从中间劈开，残余片段会混进第一条 SQL 导致 1064。
    $lines = array_filter(
        preg_split('/\r\n|\n|\r/', $sql) ?: [],
        static fn(string $line): bool => !str_starts_with(ltrim($line), '--')
    );
    $sql = implode("\n", $lines);

    foreach (explode(';', $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }
        // 只执行语句关键字开头的段，注释残余（如孤立标点）一律丢弃
        if (!preg_match('/^(CREATE|INSERT|UPDATE|DELETE|ALTER|DROP)\b/i', $stmt)) {
            continue;
        }
        $pdo->exec($stmt);
        $count++;
    }
}

echo "agent_runs 迁移完成，执行 {$count} 条语句\n";
