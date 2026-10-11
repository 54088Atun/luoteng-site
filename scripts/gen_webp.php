<?php
/**
 * 存量图片批量生成 WebP 变体（仅 CLI 运行）
 *
 * 用法：
 *   php scripts/gen_webp.php           预览模式（只统计，不写文件）
 *   php scripts/gen_webp.php --apply   实际生成 *.webp
 *
 * 范围：uploads/images/（作品图、Banner 等）。头像/附件不处理。
 * 产物：与原图同目录、同名追加 .webp（如 foo.jpg → foo.jpg.webp）。
 *       前端 <picture> 优先加载 webp，缺失自动回退原图，故可安全增量生成。
 */

if (php_sapi_name() !== 'cli') {
    exit("仅限命令行运行\n");
}

require_once __DIR__ . '/../lib/image_utils.php';

// 大图（横幅/高清作品）解码峰值内存较高，批量处理时放宽限制，避免 128M 中断
@ini_set('memory_limit', '512M');

$apply     = in_array('--apply', $argv, true);
$imagesDir = __DIR__ . '/../uploads/images';

function fmt($bytes): string {
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)     return round($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}

if (!extension_loaded('gd') || !function_exists('imagewebp')) {
    exit("当前 PHP 不支持 GD/WebP（imagewebp），请在宝塔安装 gd 扩展后重试。\n");
}
if (!is_dir($imagesDir)) {
    exit("目录不存在：$imagesDir\n");
}

$exts  = ['jpg', 'jpeg', 'png'];
$files = [];
$it    = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($imagesDir, FilesystemIterator::SKIP_DOTS)
);
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $name = $file->getFilename();
    // 跳过已生成的 webp 产物本身
    if (strtolower($file->getExtension()) === 'webp') continue;
    if (!in_array(strtolower($file->getExtension()), $exts, true)) continue;
    $files[] = $file->getPathname();
}

$total = count($files);
echo '=== 批量生成 WebP' . ($apply ? '（执行模式）' : '（预览模式）') . " ===\n";
echo "扫描目录：$imagesDir\n可处理图片：$total 张\n\n";
if ($total === 0) exit("没有需要处理的图片\n");

$done = $skip = $fail = 0;
$beforeBytes = $afterBytes = 0;

foreach ($files as $path) {
    clearstatcache(true, $path);
    $before = @filesize($path) ?: 0;
    $beforeBytes += $before;

    // 已存在 webp 则计入已生成体积
    $webp = $path . '.webp';
    if (is_file($webp)) {
        $afterBytes += @filesize($webp) ?: $before;
        $skip++;
        if (!$apply) echo '[已存在] ' . basename($path) . "\n";
        continue;
    }

    if (!$apply) {
        echo '[待生成] ' . basename($path) . '  ' . fmt($before) . "\n";
        $afterBytes += $before;
        continue;
    }

    $r = image_generate_webp($path, WEBP_QUALITY);
    if ($r === 'ok') {
        $done++;
        $sz = @filesize($webp) ?: $before;
        $afterBytes += $sz;
        echo sprintf("[生成] %-45s %s → %s\n", basename($path), fmt($before), fmt($sz));
    } elseif ($r === 'skipped') {
        $skip++; $afterBytes += $before;
        echo '[跳过] ' . basename($path) . "（webp 未更小/GIF/已处理）\n";
    } else {
        $fail++; $afterBytes += $before;
        echo '[失败] ' . basename($path) . "\n";
    }
}

echo "\n=== 汇总 ===\n";
echo "图片总数：$total\n";
if ($apply) {
    echo "新生成：$done / 跳过：$skip / 失败：$fail\n";
    $saved = $beforeBytes - $afterBytes;
    $pct = $beforeBytes > 0 ? round($saved / $beforeBytes * 100, 1) : 0;
    echo "原图总体积：" . fmt($beforeBytes) . "\n";
    echo "WebP 总体积：" . fmt($afterBytes) . "\n";
    echo "预计节省：" . fmt(max($saved, 0)) . " ($pct%)\n";
} else {
    echo "当前为预览模式，未写文件。确认后执行：php scripts/gen_webp.php --apply\n";
}
