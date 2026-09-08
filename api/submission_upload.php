<?php
/**
 * api/submission_upload.php - 用户投稿图片上传（登录用户）
 * 用途：作品投稿图 / 小页面图标。图片暂存 uploads/images/submissions/ 待审，
 *       审核通过后由 moderation_lib 迁移至 uploads/images/ 正式区；驳回/删除时清理。
 *
 * 安全：登录 + CSRF + getimagesize MIME 白名单 + 大小限制 + 频率限制
 * POST multipart/form-data：file 字段
 */
require_once __DIR__ . '/config.php';

try {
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
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $ext = $extMap[$info['mime']];

    // 暂存于 uploads/submissions/（审核通过后迁移到 images/；目录不存在时尝试创建，
    // 失败将给出可操作的提示 —— 需服务器对 uploads/ 开放运行用户写权限）
    $dir = __DIR__ . '/../../uploads/submissions/';
    if (!is_dir($dir)) {
        $ok = @mkdir($dir, 0755, true) || is_dir($dir);
        if (!$ok) {
            error_log('[SUB_UPLOAD] mkdir failed: ' . $dir);
            json_out(['ok' => false, 'msg' => '图片服务暂不可用：上传目录不可写，请联系管理员开通 uploads 目录写权限'], 500);
        }
    }
    if (!is_writable($dir)) {
        error_log('[SUB_UPLOAD] dir not writable: ' . $dir);
        json_out(['ok' => false, 'msg' => '图片服务暂不可用：上传目录不可写，请联系管理员开通 uploads 目录写权限'], 500);
    }

    $name = 's' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
    $dest = $dir . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        error_log('[SUB_UPLOAD] move_uploaded_file failed');
        json_out(['ok' => false, 'msg' => '保存失败，请重试'], 500);
    }
    @chmod($dest, 0644);

    // 压缩（GIF 跳过），失败静默降级保留原图
    if ($ext !== 'gif' && function_exists('image_shrink_to_width')) {
        try {
            @image_shrink_to_width($dest, 1600, 82);
        } catch (Throwable $e) {
            error_log('[SUB_UPLOAD] shrink skipped: ' . $e->getMessage());
        }
    }

    json_out(['ok' => true, 'url' => '/uploads/images/submissions/' . $name, 'msg' => '上传成功']);
} catch (Throwable $e) {
    error_log('[SUB_UPLOAD] ' . $e->getMessage());
    json_out(['ok' => false, 'msg' => '图片服务异常，请稍后再试'], 500);
}
