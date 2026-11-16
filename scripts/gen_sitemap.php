<?php
/**
 * W11 · 生成 sitemap.xml
 *
 * 用法（站点根目录）：
 *   php scripts/gen_sitemap.php                      # 写入 frontend/dist/sitemap.xml
 *   php scripts/gen_sitemap.php --out=/path/sitemap.xml
 *   php scripts/gen_sitemap.php --base=https://www.luoteng.top
 *   php scripts/gen_sitemap.php --stdout             # 只输出到终端，不写文件
 *   php scripts/gen_sitemap.php --limit=1000         # 只取前 N 条素材（调试）
 *
 * 说明：
 * - 素材与知识条目是动态数据，sitemap 不进仓库；构建后跑一次，线上由计划任务每日重建；
 * - 只收录公开状态（license_checked / published）的素材与已发布条目；
 * - 单文件最多 5 万条 URL，本脚本对素材默认截到 30000 条。
 */

require_once __DIR__ . '/../config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$root = dirname(__DIR__);
$out  = $root . '/frontend/dist/sitemap.xml';
$base = 'https://www.luoteng.top';
$toStdout = false;
$limit = 30000;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    } elseif (str_starts_with($arg, '--base=')) {
        $base = rtrim(substr($arg, 7), '/');
    } elseif (str_starts_with($arg, '--limit=')) {
        $limit = max(1, (int)substr($arg, 8));
    } elseif ($arg === '--stdout') {
        $toStdout = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "用法: php scripts/gen_sitemap.php [--out=path] [--base=url] [--limit=N] [--stdout]\n";
        exit(0);
    } else {
        echo "未知参数: {$arg}\n";
        exit(1);
    }
}

if (!preg_match('#^https?://#i', $base)) {
    echo "base 必须是 http(s) 绝对地址\n";
    exit(1);
}

/** XML 文本转义 */
function sitemap_esc(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/** 一条 url 节点 */
function sitemap_url(string $loc, ?string $lastmod, string $changefreq, float $priority): string
{
    $xml  = "  <url>\n";
    $xml .= '    <loc>' . sitemap_esc($loc) . "</loc>\n";
    if ($lastmod !== null && $lastmod !== '') {
        $xml .= '    <lastmod>' . sitemap_esc(substr($lastmod, 0, 10)) . "</lastmod>\n";
    }
    $xml .= '    <changefreq>' . $changefreq . "</changefreq>\n";
    $xml .= '    <priority>' . number_format($priority, 1) . "</priority>\n";
    $xml .= "  </url>\n";
    return $xml;
}

$pdo = db();

$staticRoutes = [
    ['/', 1.0, 'daily'],
    ['/assets', 0.9, 'daily'],
    ['/kb', 0.8, 'weekly'],
    ['/assistant', 0.6, 'weekly'],
    ['/pricing', 0.6, 'monthly'],
    ['/complaint', 0.3, 'yearly'],
    ['/contact', 0.4, 'yearly'],
    ['/changelog', 0.4, 'monthly'],
    ['/extras', 0.4, 'monthly'],
];

$urls = [];
foreach ($staticRoutes as [$path, $priority, $freq]) {
    $urls[] = sitemap_url($base . $path, null, $freq, $priority);
}

$assetCount = 0;
$lastId     = 0;
while ($assetCount < $limit) {
    $stmt = $pdo->prepare(
        "SELECT id, updated_at FROM assets
         WHERE status IN ('license_checked','published') AND id > ?
         ORDER BY id ASC LIMIT 500"
    );
    $stmt->execute([$lastId]);
    $rows = $stmt->fetchAll() ?: [];
    if (!$rows) break;

    foreach ($rows as $row) {
        $lastId = (int)$row['id'];
        $urls[] = sitemap_url($base . '/assets/' . $lastId, (string)$row['updated_at'], 'weekly', 0.6);
        $assetCount++;
        if ($assetCount >= $limit) break 2;
    }
}

$kbCount = 0;
try {
    $rows = $pdo->query(
        "SELECT id, COALESCE(published_at, created_at) AS lm
         FROM kb_entries WHERE status = 'published' ORDER BY id ASC LIMIT 10000"
    )->fetchAll() ?: [];
    foreach ($rows as $row) {
        $urls[] = sitemap_url($base . '/kb/' . (int)$row['id'], (string)$row['lm'], 'monthly', 0.7);
        $kbCount++;
    }
} catch (Throwable $e) {
    // kb_entries 未迁移时只出素材与静态页
    error_log('[SITEMAP_KB] ' . $e->getMessage());
}

$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
     . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
     . implode('', $urls)
     . "</urlset>\n";

if ($toStdout) {
    echo $xml;
    echo "\n[stats] static=" . count($staticRoutes) . " assets={$assetCount} kb={$kbCount}\n";
    exit(0);
}

$dir = dirname($out);
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    echo "无法创建目录：{$dir}\n";
    exit(1);
}

$tmp = $out . '.tmp';
if (file_put_contents($tmp, $xml) === false) {
    echo "写入失败：{$tmp}\n";
    exit(1);
}
@chmod($tmp, 0644);
if (!rename($tmp, $out)) {
    @unlink($tmp);
    echo "替换失败：{$out}\n";
    exit(1);
}

echo '已生成 ' . $out . "\n";
echo '静态页 ' . count($staticRoutes) . " 条，素材 {$assetCount} 条，知识条目 {$kbCount} 条，共 " . count($urls) . " 条 URL\n";
exit(0);
