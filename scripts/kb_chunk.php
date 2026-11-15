<?php
/**
 * W7 · 知识库切片重建
 *
 * 用法（站点根目录）：
 *   php scripts/kb_chunk.php --all --dry-run      # 预览所有 active 文档会切成多少片
 *   php scripts/kb_chunk.php --all --yes          # 重建全部
 *   php scripts/kb_chunk.php --doc=12 --yes       # 只重建单篇
 *
 * 行为：
 *   - 按 kb_docs.content 重新切片，先删该 doc 的旧片再写入，保证重复执行结果一致；
 *   - 切片参数固定 500–800 字、重叠 15%（与方案 §9.3 一致）；
 *   - 空正文的文档跳过并提示，不写入空片。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/kb_chunk_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$docId  = 0;
$all    = false;
$dryRun = false;
$doYes  = false;
$limit  = 0;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--doc=')) {
        $docId = (int)substr($arg, 6);
    } elseif (str_starts_with($arg, '--limit=')) {
        $limit = max(0, (int)substr($arg, 8));
    } elseif ($arg === '--all') {
        $all = true;
    } elseif ($arg === '--dry-run') {
        $dryRun = true;
    } elseif ($arg === '--yes' || $arg === '-y') {
        $doYes = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "用法: php scripts/kb_chunk.php (--all | --doc=ID) [--limit=N] [--dry-run|--yes]\n";
        exit(0);
    } else {
        echo "未知参数: {$arg}\n";
        exit(1);
    }
}

if (!$all && $docId <= 0) {
    echo "必须指定 --all 或 --doc=ID\n";
    exit(1);
}
if ($all && $docId > 0) {
    echo "--all 与 --doc 不能同时使用\n";
    exit(1);
}
if ($dryRun && $doYes) {
    echo "--dry-run 与 --yes 不能同时使用\n";
    exit(1);
}

$pdo = db();

$sql = 'SELECT id, title, content FROM kb_docs WHERE status = ?';
$params = ['active'];
if ($docId > 0) {
    $sql .= ' AND id = ?';
    $params[] = $docId;
}
$sql .= ' ORDER BY id ASC';
if ($limit > 0) {
    $sql .= ' LIMIT ' . $limit;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$docs = $stmt->fetchAll();

if ($docs === []) {
    echo "没有可处理的文档\n";
    exit(0);
}

$insert = $pdo->prepare(
    'INSERT INTO kb_chunks (doc_id, seq, heading, anchor, content, char_count)
     VALUES (?, ?, ?, ?, ?, ?)'
);
$delete = $pdo->prepare('DELETE FROM kb_chunks WHERE doc_id = ?');

$totalDocs = 0;
$totalChunks = 0;
$skipped = 0;

foreach ($docs as $doc) {
    $id = (int)$doc['id'];
    $chunks = kb_chunk_split((string)$doc['content']);

    if ($chunks === []) {
        echo "跳过 doc={$id}：正文为空\n";
        $skipped++;
        continue;
    }

    $totalDocs++;
    $totalChunks += count($chunks);
    echo "doc={$id} 「{$doc['title']}」 → " . count($chunks) . " 片\n";

    if ($dryRun || !$doYes) {
        continue;
    }

    try {
        $pdo->beginTransaction();
        $delete->execute([$id]);
        foreach ($chunks as $i => $chunk) {
            $insert->execute([
                $id,
                $i + 1,
                $chunk['heading'],
                $chunk['anchor'],
                $chunk['content'],
                $chunk['char_count'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo "doc={$id} 重建失败：" . $e->getMessage() . "\n";
        exit(1);
    }
}

echo str_repeat('-', 56) . "\n";
echo "文档 {$totalDocs} 篇 / 切片 {$totalChunks} 片";
if ($skipped > 0) {
    echo " / 跳过 {$skipped} 篇";
}
if ($dryRun) {
    echo "（预览，未写入）";
} elseif (!$doYes) {
    echo "（未写入，加 --yes 执行）";
}
echo "\n";
