<?php
/**
 * W11 · 素材质量分回填 / 重算
 *
 * 用法（站点根目录）：
 *   php scripts/recompute_quality.php             # 预览：分布 + 抽样，不改库
 *   php scripts/recompute_quality.php --yes       # 执行（分批 500，事务）
 *   php scripts/recompute_quality.php --yes --limit=200   # 只重算前 200 条（调试用）
 *
 * 口径：crawler/quality.php（分辨率 40% + 元数据 25% + 来源 20% + 许可 15%，0–5 分）。
 * 幂等：重复执行结果一致，只更新 quality_score 一列。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../crawler/quality.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$doExecute = false;
$limit     = 0;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--yes' || $arg === '-y') {
        $doExecute = true;
    } elseif (str_starts_with($arg, '--limit=')) {
        $limit = max(0, (int)substr($arg, 8));
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "用法: php scripts/recompute_quality.php [--yes] [--limit=N]\n";
        exit(0);
    } else {
        echo "未知参数: {$arg}\n";
        exit(1);
    }
}

$pdo = db();

$sql = 'SELECT a.id, a.kind, a.title, a.author, a.width, a.height, a.bytes, a.mime,
               a.source_url, a.license_url, a.license_code, s.tier AS source_tier
        FROM assets a JOIN sources s ON s.id = a.source_id
        WHERE a.id > ? ORDER BY a.id ASC LIMIT 500';

$lastId = 0;
$total  = 0;
$sum    = 0.0;
$min    = 5.0;
$max    = 0.0;
$buckets = ['<2' => 0, '2-3' => 0, '3-4' => 0, '4-5' => 0];
$sample  = [];

$upd = $pdo->prepare('UPDATE assets SET quality_score = ? WHERE id = ?');

while (true) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$lastId]);
    $rows = $stmt->fetchAll() ?: [];
    if (!$rows) break;

    if ($doExecute) $pdo->beginTransaction();
    foreach ($rows as $row) {
        $lastId = (int)$row['id'];
        $score  = crawler_quality_score($row);

        $total++;
        $sum += $score;
        $min  = min($min, $score);
        $max  = max($max, $score);
        if ($score < 2)      $buckets['<2']++;
        elseif ($score < 3)  $buckets['2-3']++;
        elseif ($score < 4)  $buckets['3-4']++;
        else                 $buckets['4-5']++;

        if (count($sample) < 5) {
            $sample[] = [
                'id'    => (int)$row['id'],
                'title' => mb_substr((string)$row['title'], 0, 24, 'UTF-8'),
                'kind'  => (string)$row['kind'],
                'px'    => (int)$row['width'] . 'x' . (int)$row['height'],
                'score' => $score,
            ];
        }

        if ($doExecute) $upd->execute([$score, $lastId]);
    }
    if ($doExecute) $pdo->commit();

    if ($limit > 0 && $total >= $limit) break;
}

echo $doExecute ? "已重算 {$total} 条\n" : "预览 {$total} 条（未写库，加 --yes 执行）\n";
if ($total > 0) {
    echo '分数区间：min=' . $min . ' max=' . $max . ' avg=' . round($sum / $total, 2) . "\n";
    echo '分布：<2=' . $buckets['<2'] . '  2-3=' . $buckets['2-3']
        . '  3-4=' . $buckets['3-4'] . '  4-5=' . $buckets['4-5'] . "\n";
    echo "抽样：\n";
    foreach ($sample as $s) {
        echo "  #{$s['id']} {$s['title']} [{$s['kind']} {$s['px']}] => {$s['score']}\n";
    }
}

exit(0);
