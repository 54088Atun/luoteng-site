<?php
/**
 * 存量图片批量生成响应式缩略图（仅 CLI 运行）
 *
 * 用法：
 *   php scripts/gen_thumbs.php           预览模式（只统计，不写文件）
 *   php scripts/gen_thumbs.php --apply   实际生成
 *
 * 产物：与原图同目录、命名 <name>.<width>x.<ext>（如 foo.jpg → foo.640x.jpg / foo.1280x.jpg），
 *       并顺带生成其 <name>.<width>x.<ext>.webp。
 * 档位由 image_utils.php 的 THUMB_WIDTHS 决定（640 卡片 / 1280 全宽 Banner）。
 * 说明：缩略图供列表/卡片按 srcset 选用；缺失时前端会回退原图，故可安全增量生成。
 */

if (php_sapi_name() !== 'cli') {
    exit("仅限命令行运行\n");
}

require_once __DIR__ . '/../lib/image_utils.php';

// 大图解码峰值内存较高，批量处理时放宽限制
@ini_set('memory_limit', '512M');

$apply     = in_array('--apply', $argv, true);
$imagesDir = __DIR__ . '/../uploads/images';

function fmt($bytes): string {
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)     return round($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}

if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) {
    exit("当前 PHP 不支持 GD，请在宝塔安装 gd 扩展后重试。\n");
}
if (!is_dir($imagesDir)) {
    exit("目录不存在：$imagesDir\n");
}

$widths = THUMB_WIDTHS;                     // 例：[640, 1280]
$widthsLabel = implode('/', $widths);

$exts  = ['jpg', 'jpeg', 'png'];
$files = [];
$it    = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($imagesDir, FilesystemIterator::SKIP_DOTS)
);
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $name = $file->getFilename();
    if (strtolower($file->getExtension()) === 'webp') continue;        // 跳过 webp 产物
    if (preg_match('/\.\d+x\./', $name)) continue;                     // 跳过已生成的缩略图
    if (!in_array(strtolower($file->getExtension()), $exts, true)) continue;
    $files[] = $file->getPathname();
}

$total = count($files);
echo '=== 批量生成 ' . $widthsLabel . 'px 缩略图' . ($apply ? '（执行模式）' : '（预览模式）') . " ===\n";
echo "扫描目录：$imagesDir\n可处理图片：$total 张\n\n";
if ($total === 0) exit("没有需要处理的图片\n");

$done = $skip = $fail = 0;
$srcBytes = $thumbBytes = 0;

foreach ($files as $path) {
    clearstatcache(true, $path);
    $srcSize = @filesize($path) ?: 0;
    $srcBytes += $srcSize;

    $pi   = pathinfo($path);
    $base = $pi['dirname'] . '/' . $pi['filename'];

    // 逐档处理；某档已存在则跳过该档
    $line = [];
    foreach ($widths as $w) {
        $thumb = $base . '.' . $w . 'x.' . $pi['extension'];

        if (is_file($thumb)) {
            $thumbBytes += @filesize($thumb) ?: 0;
            $skip++;
            if (!$apply) $line[] = "[{$w}已存在]";
            continue;
        }

        if (!$apply) {
            $line[] = '[待生成]';
            $thumbBytes += $srcSize;
            continue;
        }

        $r = image_generate_thumb($path, $w, JPG_QUALITY);
        if ($r === 'ok') {
            $done++;
            $ts = @filesize($thumb) ?: 0;
            $thumbBytes += $ts;
            $line[] = sprintf('[%dx 生成 %s]', $w, fmt($ts));
        } elseif ($r === 'skipped') {
            $skip++;
            $thumbBytes += $srcSize;
            $line[] = "[{$w}跳过]";
        } else {
            $fail++;
            $thumbBytes += $srcSize;
            $line[] = "[{$w}失败]";
        }
    }

    if ($apply || $line) {
        printf("%-42s %s  %s\n", basename($path), fmt($srcSize), implode(' ', $line));
    }
}

echo "\n=== 汇总 ===\n";
echo "图片总数：$total\n";
if ($apply) {
    echo "生成档次数：$done / 跳过：$skip / 失败：$fail\n";
    echo "原图总体积：" . fmt($srcBytes) . "\n";
    echo "缩略图总体积：" . fmt($thumbBytes) . "\n";
} else {
    echo "当前为预览模式，未写文件。确认后执行：php scripts/gen_thumbs.php --apply\n";
}
