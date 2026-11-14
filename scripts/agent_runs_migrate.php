<?php
/**
 * scripts/agent_runs_migrate.php - 建立 agent_runs / agent_steps（W8）
 *
 * 用法：php scripts/agent_runs_migrate.php
 * 幂等：SQL 内均为 CREATE TABLE IF NOT EXISTS，可重复执行。
 */
require_once __DIR__ . '/../api/config.php';

$sqlFile = __DIR__ . '/../sql/2026_11_15_agent_runs.sql';
if (!is_file($sqlFile)) {
    fwrite(STDERR, "找不到 $sqlFile\n");
    exit(1);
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

$pdo = db();
$count = 0;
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

echo "agent_runs 迁移完成，执行 {$count} 条语句\n";
