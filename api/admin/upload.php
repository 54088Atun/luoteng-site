<?php
try {
    require __DIR__ . '/../config.php';

    /**
     * 统一上传响应（阶段 B）
     * 同时返回 {success,data,message} 新格式与 {ok,msg,code} 旧格式，兼容老后台 JS。
     */
    function upload_error(string $msg, string $code = 'UPLOAD_ERROR', int $http = 400): void {
        json_out([
            'ok'      => false,
            'success' => false,
            'msg'     => $msg,
            'message' => $msg,
            'code'    => $code,
            'data'    => ['code' => $code],
        ], $http);
    }

    function upload_success(array $data, string $msg = '上传成功'): void {
        json_out(array_merge([
            'ok'      => true,
            'success' => true,
            'msg'     => $msg,
            'message' => $msg,
        ], $data), 200);
    }

    require_admin();
    verify_csrf();

    if (empty($_FILES['file'])) {
        // post_max_size / 请求体超限时 PHP 会清空 $_POST 与 $_FILES（此时非 413 而是空请求）
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > 0 && empty($_POST)) {
            upload_error('文件过大，超过服务器请求体限制（需调大 post_max_size / client_max_body_size）', 'REQUEST_TOO_LARGE');
        }
        upload_error('未收到文件', 'NO_FILE');
    }

    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errInfo = match ($file['error']) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => ['文件过大，超出服务器上传限制（upload_max_filesize）', 'FILE_TOO_LARGE'],
            UPLOAD_ERR_PARTIAL => ['文件上传不完整', 'UPLOAD_PARTIAL'],
            UPLOAD_ERR_NO_FILE => ['未选择文件', 'NO_FILE'],
            UPLOAD_ERR_NO_TMP_DIR => ['服务器临时目录缺失', 'NO_TMP_DIR'],
            default => ['上传异常（错误码 ' . $file['error'] . '）', 'UPLOAD_ERROR'],
        };
        upload_error($errInfo[0], $errInfo[1]);
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowedImages = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowedFiles = ['zip'];

    // 大小限制（显式校验，不依赖 PHP ini 默认值）
    $maxImageSize = 15 * 1024 * 1024;   // 图片 15MB
    $maxFileSize  = 50 * 1024 * 1024;   // zip 附件 50MB

    if (in_array($ext, $allowedImages)) {
        $subdir = 'images';
        if ($file['size'] > $maxImageSize) {
            upload_error('图片不能超过 15MB', 'FILE_TOO_LARGE');
        }
        // MIME 校验：防止扩展名伪造
        $info = @getimagesize($file['tmp_name']);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!$info || !in_array($info['mime'], $allowedMimes)) {
            upload_error('文件内容不是有效图片', 'INVALID_IMAGE');
        }
    } elseif (in_array($ext, $allowedFiles)) {
        $subdir = 'files';
        if ($file['size'] > $maxFileSize) {
            upload_error('压缩包不能超过 50MB', 'FILE_TOO_LARGE');
        }
        // ZIP 魔数校验：防止扩展名伪造（PK 头）
        $fh = @fopen($file['tmp_name'], 'rb');
        $head = $fh ? fread($fh, 4) : '';
        if ($fh) fclose($fh);
        if ($head !== "PK\x03\x04" && $head !== "PK\x05\x06") {
            upload_error('文件内容不是有效 ZIP 压缩包', 'INVALID_ZIP');
        }
    } else {
        upload_error('不支持的文件类型', 'INVALID_TYPE');
    }

    $uploadDir = __DIR__ . '/../../uploads/' . $subdir . '/';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            upload_error('无法创建上传目录', 'DIR_CREATE_FAILED', 500);
        }
    }

    // 加密强度随机文件名，避免可预测/碰撞（uniqid 基于时间戳，随机性不足）
    $newName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $uploadDir . $newName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        upload_error('文件保存失败（磁盘权限/容量）', 'SAVE_FAILED', 500);
    }

    // 图片压缩 + 尺寸限制（仅 images 子目录；files 附件不处理）
    // 失败静默降级，图片原样保留，不影响上传流程
    if ($subdir === 'images') {
        @image_shrink_to_width($destPath, IMG_MAX_WIDTH, JPG_QUALITY);
        // 生成 WebP 变体（同名 .webp），供前端 <picture> 优先加载；失败静默降级
        @image_generate_webp($destPath, WEBP_QUALITY);
        // 生成响应式缩略图各档（foo.640x.jpg / foo.1280x.jpg 及其 .webp），供列表按 srcset 选用
        foreach (THUMB_WIDTHS as $tw) {
            @image_generate_thumb($destPath, $tw, JPG_QUALITY);
        }
    }

    $url = '/uploads/' . $subdir . '/' . $newName;

    // 如果传了 artwork_id 且是图片，写入 artwork_images 表
    $imageId = null;
    $nextOrder = null;
    $artworkId = isset($_POST['artwork_id']) ? (int)$_POST['artwork_id'] : 0;
    if ($artworkId > 0 && $subdir === 'images') {
        $pdo = db();
        // 计算当前最大 sort_order
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) FROM artwork_images WHERE artwork_id = ?');
        $stmt->execute([$artworkId]);
        $nextOrder = (int)$stmt->fetchColumn() + 1;

        $stmt = $pdo->prepare('INSERT INTO artwork_images (artwork_id, image_url, sort_order) VALUES (?, ?, ?)');
        $stmt->execute([$artworkId, $url, $nextOrder]);
        $imageId = (int)$pdo->lastInsertId();
    }

    $data = [
        'url'        => $url,
        'path'       => $url,
        'name'       => $file['name'],
        'filename'   => $file['name'],
        'image_id'   => $imageId,
        'sort_order' => $nextOrder,
    ];
    upload_success($data);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'success' => false,
        'msg'     => '服务器内部错误',
        'message' => '服务器内部错误',
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}