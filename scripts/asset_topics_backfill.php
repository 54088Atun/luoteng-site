<?php
/**
 * 素材受控题材存量补标（幂等、可重跑）
 *
 * 用法（测试站站点根目录）：
 *   php scripts/asset_topics_backfill.php            # dry-run，只统计不写库
 *   php scripts/asset_topics_backfill.php --apply    # 写入题材标签
 *   生产库（luoteng）必须额外加 --allow-prod
 *
 * 规则：每条素材有且仅有一个 topic-* 题材；无法可靠判断时归入 other。
 * 普通标签不删除、不覆盖；重复执行只会刷新题材关联。
 * 允许库：luoteng_test（默认）、luoteng（需 --allow-prod）。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../crawler/lib/asset_topics.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

if (!defined('DB_NAME') || !in_array(DB_NAME, ['luoteng_test', 'luoteng'], true)) {
    fwrite(STDERR, "拒绝执行：当前数据库不在允许列表（luoteng_test / luoteng）\n");
    exit(1);
}

$apply = false;
$allowProd = false;
$batchSize = 500;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--allow-prod') {
        $allowProd = true;
    } elseif (preg_match('/^--batch=(\d+)$/', $arg, $m)) {
        $batchSize = max(1, min(2000, (int)$m[1]));
    } else {
        fwrite(STDERR, "未知参数：{$arg}\n");
        exit(1);
    }
}

if (DB_NAME === 'luoteng' && !$allowProd) {
    fwrite(STDERR, "拒绝执行：生产库需显式加 --allow-prod\n");
    exit(1);
}

$pdo = db();
$actualDatabase = $pdo->query('SELECT DATABASE()')->fetchColumn();
if (!in_array($actualDatabase, ['luoteng_test', 'luoteng'], true)) {
    fwrite(STDERR, "拒绝执行：实际连接数据库不在允许列表\n");
    exit(1);
}
if ($actualDatabase === 'luoteng' && !$allowProd) {
    fwrite(STDERR, "拒绝执行：实际连接生产库需显式加 --allow-prod\n");
    exit(1);
}

/** 当前题材覆盖统计 */
function topic_coverage(PDO $pdo): array {
    $total = (int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();
    $missing = (int)$pdo->query(
        "SELECT COUNT(*) FROM assets a
          WHERE NOT EXISTS (
            SELECT 1 FROM asset_tags at
            JOIN tags t ON t.id = at.tag_id
            WHERE at.asset_id = a.id AND t.slug LIKE 'topic-%'
          )"
    )->fetchColumn();
    $multi = (int)$pdo->query(
        "SELECT COUNT(*) FROM (
            SELECT at.asset_id FROM asset_tags at
            JOIN tags t ON t.id = at.tag_id
            WHERE t.slug LIKE 'topic-%'
            GROUP BY at.asset_id HAVING COUNT(*) > 1
         ) x"
    )->fetchColumn();
    return ['total' => $total, 'missing' => $missing, 'multi' => $multi];
}

echo ($apply ? "模式：写入（--apply）\n" : "模式：dry-run（不写库，加 --apply 才写入）\n");
$before = topic_coverage($pdo);
echo "补标前：素材 {$before['total']} 条，无题材 {$before['missing']} 条，多题材 {$before['multi']} 条\n";

$definitions = asset_topic_definitions();
$counts = array_fill_keys(array_keys($definitions), 0);
$sql = "SELECT id, title FROM assets WHERE id > ? ORDER BY id ASC LIMIT {$batchSize}";

$lastId = 0;
$processed = 0;
$applied = 0;

while (true) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$lastId]);
    $rows = $stmt->fetchAll() ?: [];
    if (!$rows) break;

    $ids = array_map(static fn(array $r): int => (int)$r['id'], $rows);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $tagStmt = $pdo->prepare(
        "SELECT at.asset_id, t.name FROM asset_tags at
          JOIN tags t ON t.id = at.tag_id
          WHERE at.asset_id IN ({$in})"
    );
    $tagStmt->execute($ids);
    $tagMap = [];
    foreach ($tagStmt->fetchAll() ?: [] as $tagRow) {
        $tagMap[(int)$tagRow['asset_id']][] = (string)$tagRow['name'];
    }

    if ($apply) $pdo->beginTransaction();
    foreach ($rows as $row) {
        $assetId = (int)$row['id'];
        $lastId = $assetId;
        $processed++;
        $topic = asset_topic_infer(['title' => (string)$row['title']], $tagMap[$assetId] ?? []);
        $counts[$topic] = ($counts[$topic] ?? 0) + 1;
        if ($apply) {
            asset_topic_assign($pdo, $assetId, $topic);
            $applied++;
        }
    }
    if ($apply) $pdo->commit();
}

echo "处理素材：{$processed} 条" . ($apply ? "，写入 {$applied} 条" : "") . "\n";
echo "题材分布：\n";
foreach ($definitions as $topic => $label) {
    echo "  {$topic}（{$label}）={$counts[$topic]}\n";
}
$otherRate = $processed > 0 ? round($counts['other'] * 100 / $processed, 1) : 0.0;
echo "其他兜底：{$counts['other']} 条（{$otherRate}%）\n";

if ($apply) {
    $after = topic_coverage($pdo);
    echo "补标后：素材 {$after['total']} 条，无题材 {$after['missing']} 条，多题材 {$after['multi']} 条\n";
    echo $after['missing'] === 0 && $after['multi'] === 0
        ? "[PASS] 题材全覆盖，且每条素材仅一个题材\n"
        : "[FAIL] 题材覆盖不完整\n";
    exit($after['missing'] === 0 && $after['multi'] === 0 ? 0 : 1);
}

echo "dry-run 结束；确认分布后可加 --apply 写入\n";
