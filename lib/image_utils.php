<?php
/**
 * 图片压缩与尺寸优化工具
 * 依赖：PHP GD 扩展（宝塔 PHP 8.2 默认开启）
 *
 * 供上传入口（api/admin/upload.php、api/upload_avatar.php）
 * 和存量批量脚本（scripts/optimize_images.php）复用。
 */

// === 全局参数 ===
const IMG_MAX_WIDTH = 1600;   // 作品图最大宽度（等比缩宽）
const AVATAR_SIZE   = 400;    // 头像统一尺寸（居中裁剪为正方形）
const JPG_QUALITY   = 80;     // JPG 压缩质量（视觉几乎无损失）

/**
 * 按 MIME 类型加载图片资源
 * @return resource|false
 */
function img_load(string $path, int $type) {
    return match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
        IMAGETYPE_PNG  => @imagecreatefrompng($path),
        IMAGETYPE_GIF  => @imagecreatefromgif($path),
        IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        default        => false,
    };
}

/**
 * 保存图片资源到原路径
 * JPEG/WebP 用有损压缩，PNG 无损（最高压缩级别），GIF 原样重存。
 */
function img_save($img, string $path, int $type, int $quality = JPG_QUALITY): bool {
    return match ($type) {
        IMAGETYPE_JPEG => imagejpeg($img, $path, $quality),
        IMAGETYPE_PNG  => imagepng($img, $path, 9),
        IMAGETYPE_GIF  => imagegif($img, $path),
        IMAGETYPE_WEBP => imagewebp($img, $path, $quality),
        default        => false,
    };
}

/**
 * 创建带透明通道的目标画布（PNG/WebP 需要，避免透明变黑）
 */
function img_new_canvas(int $w, int $h, int $type) {
    $img = imagecreatetruecolor($w, $h);
    if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefilledrectangle($img, 0, 0, $w, $h, $transparent);
    }
    return $img;
}

/**
 * 作品图优化：等比缩宽 + 压缩
 * 策略：先写入临时文件，仅当新文件比原图小才覆盖（避免无谓劣化）
 * @param string $path     文件绝对路径
 * @param int    $maxWidth 最大宽度，0 表示不缩放
 * @param int    $quality  JPG 质量
 * @return string  'ok'=已覆盖；'skipped'=保留原图（GIF/无法识别/新文件更大）；
 *                 'failed'=处理失败（GD 不可用/加载失败/保存失败）
 */
function image_shrink_to_width(string $path, int $maxWidth = IMG_MAX_WIDTH, int $quality = JPG_QUALITY): string {
    if (!function_exists('imagecreatetruecolor')) return 'failed';

    $info = @getimagesize($path);
    if (!$info) return 'skipped';

    $w = (int)$info[0];
    $h = (int)$info[1];
    $type = (int)$info[2];

    // GIF 动图不处理（GD 会丢失动画帧）
    if ($type === IMAGETYPE_GIF) return 'skipped';

    $src = img_load($path, $type);
    if (!$src) return 'failed';

    // 计算目标尺寸：超过最大宽度才缩放，否则保持原尺寸（仅重压缩）
    $targetW = $w;
    $targetH = $h;
    if ($maxWidth > 0 && $w > $maxWidth) {
        $targetW = $maxWidth;
        $targetH = (int)round($h * $maxWidth / $w);
    }

    $dst = img_new_canvas($targetW, $targetH, $type);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $w, $h);

    // 写入临时文件，避免压缩失败或变大时破坏原图
    $tmp = $path . '.tmp_' . getmypid() . '_' . bin2hex(random_bytes(4));
    $ok  = img_save($dst, $tmp, $type, $quality);

    imagedestroy($src);
    imagedestroy($dst);

    if (!$ok) {
        @unlink($tmp);
        return 'failed';
    }

    clearstatcache(true, $path);
    clearstatcache(true, $tmp);
    $origSize = @filesize($path);
    $newSize  = @filesize($tmp);

    // 仅当新文件更小才覆盖；否则保留原图
    if ($newSize !== false && $origSize !== false && $newSize < $origSize) {
        if (@rename($tmp, $path)) {
            return 'ok';
        }
        @unlink($tmp);
        return 'failed';
    }

    @unlink($tmp);
    return 'skipped';
}

/**
 * 头像优化：居中裁剪为正方形 + 缩放
 * 策略：先写入临时文件，仅当新文件比原图小才覆盖
 * @param string $path  文件绝对路径
 * @param int    $size  目标边长（像素）
 * @param int    $quality JPG 质量
 * @return string  'ok'=已覆盖；'skipped'=保留原图；'failed'=处理失败
 */
function image_process_avatar(string $path, int $size = AVATAR_SIZE, int $quality = JPG_QUALITY): string {
    if (!function_exists('imagecreatetruecolor')) return 'failed';

    $info = @getimagesize($path);
    if (!$info) return 'skipped';

    $w = (int)$info[0];
    $h = (int)$info[1];
    $type = (int)$info[2];

    // GIF 动图不处理
    if ($type === IMAGETYPE_GIF) return 'skipped';

    $src = img_load($path, $type);
    if (!$src) return 'failed';

    // 居中裁剪正方形：取较短边，不放大（避免小图变糊）
    $crop = min($w, $h);
    $target = min($size, $crop);
    $srcX = (int)floor(($w - $crop) / 2);
    $srcY = (int)floor(($h - $crop) / 2);

    $dst = img_new_canvas($target, $target, $type);
    imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $target, $target, $crop, $crop);

    // 写入临时文件，避免压缩失败或变大时破坏原图
    $tmp = $path . '.tmp_' . getmypid() . '_' . bin2hex(random_bytes(4));
    $ok  = img_save($dst, $tmp, $type, $quality);

    imagedestroy($src);
    imagedestroy($dst);

    if (!$ok) {
        @unlink($tmp);
        return 'failed';
    }

    clearstatcache(true, $path);
    clearstatcache(true, $tmp);
    $origSize = @filesize($path);
    $newSize  = @filesize($tmp);

    // 仅当新文件更小才覆盖；否则保留原图
    if ($newSize !== false && $origSize !== false && $newSize < $origSize) {
        if (@rename($tmp, $path)) {
            return 'ok';
        }
        @unlink($tmp);
        return 'failed';
    }

    @unlink($tmp);
    return 'skipped';
}
