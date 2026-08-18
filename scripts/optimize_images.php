<?php
/**
 * 存量图片批量压缩脚本（仅 CLI 运行）
 *
 * 用法：
 *   php scripts/optimize_images.php           预览模式（只统计，不修改文件）
 *   php scripts/optimize_images.php --apply   实际执行压缩
 *
 * 范围：仅处理 uploads/images/ 目录（作品图）。
 *       uploads/files/（附件）与 uploads/avatars/（头像）不处理。
 * 建议：执行 --apply 前先备份目录。
 */

if (php_sapi_name() !== 'cli') {
    exit("仅限命令行运行\n");
}

require_once __DIR__ . '/../lib/image_utils.php';

$apply     = in_array('--apply', $argv, true);
$imagesDir = __DIR__ . '/../uploads/images';

// === GD 环境诊断 ===
echo '=== GD 环境诊断 ===' . "\n";
echo 'PHP 版本: ' . PHP_VERSION . "\n";
echo 'extension_loaded(gd): ' . (extension_loaded('gd') ? 'YES' : 'NO') . "\n";
echo 'imagecreatetruecolor: ' . (function_exists('imagecreatetruecolor') ? 'YES' : 'NO') . "\n";
echo 'imagecreatefromjpeg: ' . (function_exists('imagecreatefromjpeg') ? 'YES' : 'NO') . "\n";
echo 'imagecreatefrompng: ' . (function_exists('imagecreatefrompng') ? 'YES' : 'NO') . "\n";
echo 'imagecreatefromwebp: ' . (function_exists('imagecreatefromwebp') ? 'YES' : 'NO') . "\n";
if (function_exists('gd_info')) {
    $gd = gd_info();
    echo 'GD Version: ' . ($gd['GD Version'] ?? 'unknown') . "\n";
}
echo "\n";

function formatBytes($bytes): string {
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)     return round($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}

if (!is_dir($imagesDir)) {
    exit("目录不存在：$imagesDir\n");
}

// 若 GD 不可用，直接终止，给出修复提示
if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) {
    exit(
        "\n[致命] 当前命令行 PHP 未加载 GD 扩展，无法处理图片。\n" .
        "修复方法：\n" .
        "  1. 查看宝塔 PHP 版本路径：ls /www/server/php/\n" .
        "  2. 用带 GD 的 PHP 执行，例如：\n" .
        "     /www/server/php/82/bin/php scripts/optimize_images.php --apply\n" .
        "  3. 或在宝塔「软件商店 → PHP 8.2 → 设置 → 安装扩展」中确认 gd 已安装，\n" .
        "     并确认命令行 php 指向该版本：which php && php -v\n"
    );
}

// 递归收集图片（跳过 GIF，GD 会丢失动画）
$exts  = ['jpg', 'jpeg', 'png', 'webp'];
$files = [];
$it    = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($imagesDir, FilesystemIterator::SKIP_DOTS)
);
foreach ($it as $file) {
    if ($file->isFile() && in_array(strtolower($file->getExtension()), $exts, true)) {
        $files[] = $file->getPathname();
    }
}

$total       = count($files);
$processed   = 0;
$skipped     = 0;
$failed      = 0;
$beforeBytes = 0;
$afterBytes  = 0;

echo '=== 图片批量压缩' . ($apply ? '（执行模式）' : '（预览模式）') . " ===\n";
echo "扫描目录：$imagesDir\n";
echo "发现可处理图片：$total 张\n\n";

if ($total === 0) {
    exit("没有需要处理的图片\n");
}

foreach ($files as $path) {
    clearstatcache(true, $path);
    $before = @filesize($path);
    $beforeBytes += $before;

    if ($apply) {
        $result = image_shrink_to_width($path, IMG_MAX_WIDTH, JPG_QUALITY);

        if ($result === 'failed') {
            $failed++;
            $afterBytes += $before;
            echo '[失败] ' . basename($path) . "\n";
            continue;
        }

        if ($result === 'skipped') {
            $skipped++;
            $afterBytes += $before;
            echo '[跳过] ' . basename($path) . "（压缩后未变小，保留原图）\n";
            continue;
        }

        clearstatcache(true, $path);
        $after = @filesize($path);
        $afterBytes += $after;
        $processed++;

        $saved = $before - $after;
        echo sprintf(
            "[已处理] %-40s %s → %s  %s\n",
            basename($path),
            formatBytes($before),
            formatBytes($after),
            $saved >= 0 ? '(-' . formatBytes($saved) . ')' : '(+' . formatBytes(-$saved) . ')'
        );
    } else {
        $processed++;
        echo sprintf("[待处理] %-40s %s\n", basename($path), formatBytes($before));
    }
}

echo "\n=== 汇总 ===\n";
echo "图片总数：$total\n";
echo "处理成功：$processed\n";
if ($apply) {
    echo "跳过保留：$skipped\n";
    echo "处理失败：$failed\n";
}

if ($apply) {
    $savedTotal = $beforeBytes - $afterBytes;
    $pct = $beforeBytes > 0 ? round($savedTotal / $beforeBytes * 100, 1) : 0;
    echo "处理前总大小：" . formatBytes($beforeBytes) . "\n";
    echo "处理后总大小：" . formatBytes($afterBytes) . "\n";
    echo "节省空间：" . formatBytes($savedTotal) . " ($pct%)\n";
} else {
    echo "当前总大小：" . formatBytes($beforeBytes) . "\n\n";
    echo "当前为预览模式，未修改任何文件。\n";
    echo "执行前请先备份：\n";
    echo "  cd /www/wwwroot/luoteng.top\n";
    echo "  tar czf uploads_images_backup.tar.gz uploads/images\n\n";
    echo "确认无误后执行：\n";
    echo "  php scripts/optimize_images.php --apply\n";
}
