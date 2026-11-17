<?php
/**
 * M1 · 素材许可与疑似重复只读审计
 *
 * 用法（站点根目录）：php scripts/asset_audit.php
 * 仅允许连接由 LUOTENG_AUDIT_DB 指定的库；只执行 SELECT，不回写状态或 duplicate_of。
 * pHash 与标题作者结果均为人工复核候选，不代表确认重复。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../crawler/lib/asset_audit_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$auditDb = (string)(getenv('LUOTENG_AUDIT_DB') ?: '');
if (!defined('DB_NAME') || $auditDb === '' || DB_NAME !== $auditDb) {
    fwrite(STDERR, "拒绝执行：请通过 LUOTENG_AUDIT_DB 指定要审计的库名\n");
    exit(1);
}

$pdo = db();
$actualDatabase = $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($actualDatabase !== $auditDb) {
    fwrite(STDERR, "拒绝执行：实际连接数据库与 LUOTENG_AUDIT_DB 不一致\n");
    exit(1);
}

$sql = 'SELECT a.id, a.source_id, s.code AS source_code,
               a.title, a.author, a.license_code, a.license_url, a.source_url,
               a.phash, a.duplicate_of, a.status, a.reject_reason
        FROM assets a LEFT JOIN sources s ON s.id = a.source_id
        WHERE a.id > ? ORDER BY a.id ASC LIMIT 500';

$total = 0;
$duplicateOfCount = 0;
$statusCounts = [];
$licenseIssues = [];
$statusIssues = [];
$phashCounts = ['valid' => 0, 'missing' => 0, 'invalid' => 0];
$validPhashes = [];
$titleAuthorGroups = [];
$lastId = 0;

while (true) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$lastId]);
    $rows = $stmt->fetchAll() ?: [];
    if (!$rows) break;

    foreach ($rows as $row) {
        $lastId = (int)$row['id'];
        $total++;
        $status = (string)$row['status'];
        $source = (string)($row['source_code'] ?? $row['source_id']);
        $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
        if ($row['duplicate_of'] !== null) $duplicateOfCount++;

        $issues = asset_audit_license_issues($row);
        if (in_array($status, ['license_checked', 'published'], true) && $issues) {
            $licenseIssues[] = [
                'id' => $lastId, 'source' => $source, 'status' => $status, 'issues' => $issues,
            ];
            $statusIssues[] = [
                'id' => $lastId,
                'source' => $source,
                'status' => $status,
                'reasons' => [$status . '_license_incomplete'],
            ];
        }

        $rejectReason = $row['reject_reason'] ?? null;
        if ($status === 'blocked' && (!is_scalar($rejectReason) || trim((string)$rejectReason) === '')) {
            $statusIssues[] = [
                'id' => $lastId,
                'source' => $source,
                'status' => $status,
                'reasons' => ['blocked_missing_reason'],
            ];
        }

        $rawPhash = $row['phash'];
        if (!is_scalar($rawPhash) || trim((string)$rawPhash) === '') {
            $phashCounts['missing']++;
        } else {
            $phash = asset_audit_normalize_phash($rawPhash);
            if ($phash === null) {
                $phashCounts['invalid']++;
            } else {
                $phashCounts['valid']++;
                $validPhashes[] = ['id' => $lastId, 'source' => $source, 'phash' => $phash];
            }
        }

        $key = asset_audit_title_author_key($row);
        if ($key !== null) {
            $titleAuthorGroups[$key][] = ['id' => $lastId, 'source' => $source];
        }
    }
}

ksort($statusCounts);
$licenseReasonCount = 0;
foreach ($licenseIssues as $issue) $licenseReasonCount += count($issue['issues']);

echo "素材只读审计（数据库={$actualDatabase}，未执行数据回写）\n";
echo "素材总数：{$total}；duplicate_of 非空：{$duplicateOfCount}\n";
echo "状态分布：\n";
foreach ($statusCounts as $status => $count) echo "  {$status}={$count}\n";
echo "许可审计：问题素材=" . count($licenseIssues)
    . " 条，缺失原因={$licenseReasonCount} 个（范围=license_checked,published）\n";
echo "状态异常：" . count($statusIssues) . " 条\n";
echo "pHash 覆盖：有效={$phashCounts['valid']}，缺失={$phashCounts['missing']}"
    . "，非法={$phashCounts['invalid']}；非法与缺失值不参与距离计算\n";

echo "\n[许可问题明细]\n";
if (!$licenseIssues) echo "  无（许可缺失=0 条）\n";
foreach ($licenseIssues as $issue) {
    echo "  #{$issue['id']} source={$issue['source']} status={$issue['status']} reasons="
        . implode(',', $issue['issues']) . "\n";
}

echo "\n[状态异常明细]\n";
if (!$statusIssues) echo "  无\n";
foreach ($statusIssues as $issue) {
    echo "  #{$issue['id']} source={$issue['source']} status={$issue['status']} reasons="
        . implode(',', $issue['reasons']) . "\n";
}

echo "\n[pHash 疑似同图候选（汉明距离<=6）]\n";
$phashCandidateCount = 0;
$phashTotal = count($validPhashes);
for ($i = 0; $i < $phashTotal; $i++) {
    for ($j = $i + 1; $j < $phashTotal; $j++) {
        $left = $validPhashes[$i];
        $right = $validPhashes[$j];
        $distance = asset_audit_phash_distance($left['phash'], $right['phash']);
        if ($distance === null || $distance > 6) continue;
        $phashCandidateCount++;
        echo "  #{$left['id']}({$left['source']}) <-> #{$right['id']}({$right['source']})"
            . " distance={$distance} reason=phash_distance_lte_6\n";
    }
}
if ($phashCandidateCount === 0) echo "  无\n";

echo "\n[标题作者归一化候选]\n";
$titleAuthorGroupCount = 0;
$titleAuthorPairCount = 0;
foreach ($titleAuthorGroups as $key => $group) {
    $groupSize = count($group);
    if ($groupSize < 2) continue;
    $titleAuthorGroupCount++;
    $titleAuthorPairCount += intdiv($groupSize * ($groupSize - 1), 2);
    $ids = array_map(static fn(array $item): int => $item['id'], $group);
    echo "  ids=" . implode(',', $ids) . " key={$key} reason=title_author_normalized_match\n";
}
if ($titleAuthorGroupCount === 0) echo "  无\n";

echo "\n疑似重复候选汇总：pHash={$phashCandidateCount} 对；"
    . "标题作者={$titleAuthorGroupCount} 组 / {$titleAuthorPairCount} 对\n";
echo "以上候选仅供人工复核，未修改 status 或 duplicate_of。\n";
exit(0);
