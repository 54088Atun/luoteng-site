<?php
/**
 * P0-8（2026-10-15 升级）：站内图片 → 多模态 image_url 部件。
 *
 * 为什么单独成 lib 而不是写在 ai_writer.php 里：这是一个**安全边界**（路径穿越 / SSRF），
 * 必须能被 scripts/image_vision_selftest.php 直接断言；端点脚本一 include 就会跑鉴权与 SSE，
 * 无法做单元级负向用例覆盖。
 *
 * 为什么不接受任意 URL：一旦允许外部地址，调用方立刻变成 SSRF 跳板。
 * 这里只认站内 /uploads/ 相对路径，读**本地文件**再转 data URL，不发起任何外部请求。
 *
 * 安全口径（逐条都要有）：
 *   - 前缀必须是 /uploads/，且路径中不得出现 ..（挡目录穿越）
 *   - 扩展名白名单 jpg/jpeg/png/gif/webp
 *   - realpath 必须落在 <站点根>/uploads 之内（挡符号链接与编码绕过）
 *   - 单文件 ≤ 4MB
 *   - 优先取 1280x 缩略图（上传管线 THUMB_WIDTHS=[640,1280] 产物），控制 base64 体积
 */

/** 单张图片的体积上限：base64 会放大约 1/3，4MB 原图约 5.3MB 请求体 */
const IMAGE_VISION_MAX_BYTES = 4194304;

/** 允许的图片扩展名 → MIME */
const IMAGE_VISION_MIMES = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
];

/**
 * 把站内图片地址转成 OpenAI 兼容的多模态部件。
 *
 * @param string   $url  站内相对地址，如 /uploads/images/abc.png
 * @param string|null $siteRoot 站点根目录；默认按本文件位置推断（api/ 的上一级）
 * @return array|null ['type'=>'image_url','image_url'=>['url'=>'data:...']]；不满足条件返回 null
 */
function image_vision_part(string $url, ?string $siteRoot = null): ?array
{
    $url = trim($url);
    if ($url === '' || strpos($url, '/uploads/') !== 0 || strpos($url, '..') !== false) {
        return null;
    }
    // 只取 path，丢掉 query/host；再确认一次前缀（挡 "//host/uploads/..." 之类）
    $path = parse_url($url, PHP_URL_PATH);
    if (!is_string($path) || $path === '' || strpos($path, '/uploads/') !== 0) {
        return null;
    }

    $root    = realpath($siteRoot ?? dirname(__DIR__)); // api/image_vision_lib.php → 站点根
    $uploads = realpath(($root === false ? '' : $root) . '/uploads');
    if ($root === false || $uploads === false) {
        return null;
    }

    $full = realpath($root . $path);
    if ($full === false || strpos($full, $uploads . DIRECTORY_SEPARATOR) !== 0) {
        return null;
    }

    $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
    if (!isset(IMAGE_VISION_MIMES[$ext])) {
        return null;
    }

    $pi    = pathinfo($full);
    $thumb = $pi['dirname'] . '/' . $pi['filename'] . '.1280x.' . $pi['extension'];
    $use   = is_file($thumb) ? $thumb : $full;
    if (!is_file($use) || filesize($use) > IMAGE_VISION_MAX_BYTES) {
        return null;
    }

    $bin = @file_get_contents($use);
    if ($bin === false || $bin === '') {
        return null;
    }
    $mime = IMAGE_VISION_MIMES[strtolower(pathinfo($use, PATHINFO_EXTENSION))] ?? IMAGE_VISION_MIMES[$ext];

    return ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode($bin)]];
}
