<?php
/**
 * api/submission_upload.php - 用户投稿文件上传（登录用户）
 * 用途：作品投稿图 / 作品附件 zip / 小页面图标。
 *       - 图片：存 uploads/images/，sub_ 前缀待审；通过后去前缀 u_ 上架
 *       - zip： 存 uploads/files/， 前缀 subz_ 待审；通过后去前缀 ufile_ 上架
 * 驳回/删除时由 moderation_lib 清理 sub_/subz_ 文件。
 *
 * 安全：登录 + CSRF + MIME/魔数白名单 + 大小限制 + 频率限制
 * POST multipart/form-data：file 字段，kind=image|zip
 */
require_once __DIR__ . '/config.php';

try {
    if (empty($_SESSION['user_id'])) {
        json_out(['ok' => false, 'msg' => '请先登录'], 401);
    }
    // 邮箱验证门禁（D3）：投稿上传属写操作
    require_verified_email();
    verify_csrf();
    ratelimit('sub_upload', 40, 600); // 每 IP 10 分钟 40 次

    if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE
            ? '文件过大，请压缩后再传' : '未收到文件';
        json_out(['ok' => false, 'msg' => $msg], 400);
    }

    $file = $_FILES['file'];
    $kind = ($_POST['kind'] ?? 'image') === 'zip' ? 'zip' : 'image';
    $body = get_post(); // 兼容 JSON 传 kind

    if ($kind === 'zip') {
        // 仅接受 .zip + ZIP 魔数
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            json_out(['ok' => false, 'msg' => '附件仅支持 zip 格式'], 400);
        }
        $fh = @fopen($file['tmp_name'], 'rb');
        $head = $fh ? fread($fh, 4) : '';
        if ($fh) fclose($fh);
        if ($head !== "PK\x03\x04" && $head !== "PK\x05\x06") {
            json_out(['ok' => false, 'msg' => '文件内容不是有效 ZIP 压缩包'], 400);
        }
        if ($file['size'] > 50 * 1024 * 1024) {
            json_out(['ok' => false, 'msg' => '压缩包不能超过 50MB'], 400);
        }

        // 存 uploads/files/（正规附件目录，需服务器已建且可写）
        $dir = __DIR__ . '/../uploads/files/';
        if (!is_dir($dir) || !is_writable($dir)) {
            error_log('[SUB_UPLOAD] files dir unavailable: ' . $dir);
            json_out(['ok' => false, 'msg' => '附件目录不可用，请联系管理员确认 uploads/files 存在且可写'], 500);
        }
        $name = 'subz_' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(10)) . '.zip';
        $dest = $dir . $name;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            error_log('[SUB_UPLOAD] move zip failed');
            json_out(['ok' => false, 'msg' => '附件保存失败，请重试'], 500);
        }
        @chmod($dest, 0644);
        json_out(['ok' => true, 'url' => '/uploads/files/' . $name, 'msg' => '上传成功']);
    }

    // ===== 图片分支（原逻辑） =====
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

    $dir = __DIR__ . '/../uploads/images/';
    if (!is_dir($dir) || !is_writable($dir)) {
        error_log('[SUB_UPLOAD] images dir unavailable: ' . $dir);
        json_out(['ok' => false, 'msg' => '图片服务暂不可用，请联系管理员'], 500);
    }

    $name = 'sub_' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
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

    json_out(['ok' => true, 'url' => '/uploads/images/' . $name, 'msg' => '上传成功']);
} catch (Throwable $e) {
    error_log('[SUB_UPLOAD] ' . $e->getMessage());
    json_out(['ok' => false, 'msg' => '文件服务异常，请稍后再试'], 500);
}
