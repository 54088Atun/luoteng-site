<?php
/**
 * api/submission_upload.php - 用户投稿图片上传（登录用户）
 * 用途：作品投稿图 / 小页面图标。图片暂存 uploads/submissions/ 待审，
 *       审核通过后由 moderation_lib 迁移至正式目录；驳回/删除时清理。
 *
 * 安全：登录 + CSRF + getimagesize MIME 白名单 + 大小限制 + 频率限制
 * POST multipart/form-data：file 字段
 */
require_once __DIR__ . '/config.php';

if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}
verify_csrf();
ratelimit('sub_upload', 40, 600); // 每 IP 10 分钟 40 次

if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $msg = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE
        ? '文件过大，请压缩后再传' : '未收到文件';
    json_out(['ok' => false, 'msg' => $msg], 400);
}

$file = $_FILES['file'];
$allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$info = @getimagesize($file['tmp_name']);
if (!$info || !in_array($info['mime'], $allowed, true)) {
    json_out(['ok' => false, 'msg' => '仅支持 JPG / PNG / GIF / WebP 图片'], 400);
}
if ($file['size'] > 8 * 1024 * 1024) {
    json_out(['ok' => false, 'msg' => '图片不能超过 8MB'], 400);
}
// GIF 动图不做尺寸压缩；其余图片压缩至站内作品宽度上限
$extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
$ext = $extMap[$info['mime']];

$dir = __DIR__ . '/../../uploads/submissions/';
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    json_out(['ok' => false, 'msg' => '上传目录不可写'], 500);
}

$name = 's' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
$dest = $dir . $name;
if (!move_uploaded_file($file['tmp_name'], $dest)) {
    json_out(['ok' => false, 'msg' => '保存失败，请重试'], 500);
}

// 压缩（GIF 跳过），失败静默降级保留原图
if ($ext !== 'gif' && function_exists('image_shrink_to_width')) {
    try {
        @image_shrink_to_width($dest, 1600, 82);
    } catch (Throwable $e) {
        // 静默
    }
}

json_out(['ok' => true, 'url' => '/uploads/submissions/' . $name, 'msg' => '上传成功']);
