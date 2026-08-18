<?php
define('AVATAR_MAX_SIZE', 2 * 1024 * 1024);   // 2MB
define('AVATAR_ALLOWED', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
define('AVATAR_DIR', __DIR__ . '/../uploads/avatars/');

require __DIR__ . '/config.php';

try {
    if (!isset($_SESSION['user_id'])) {
        json_out(['ok' => false, 'msg' => '请先登录'], 401);
    }

    // 只接受 POST 上传
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_out(['ok' => false, 'msg' => '无效请求'], 405);
    }

    $file = $_FILES['avatar'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $msg = '文件上传失败';
        if ($file && $file['error'] === UPLOAD_ERR_INI_SIZE) $msg = '文件过大';
        if ($file && $file['error'] === UPLOAD_ERR_FORM_SIZE) $msg = '文件超过表单限制';
        json_out(['ok' => false, 'msg' => $msg], 400);
    }

    // 类型校验（用 getimagesize，兼容无 fileinfo 扩展的环境）
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info['mime'], AVATAR_ALLOWED)) {
        json_out(['ok' => false, 'msg' => '仅支持 JPG / PNG / GIF / WebP 格式'], 400);
    }
    $mime = $info['mime'];

    // 大小校验
    if ($file['size'] > AVATAR_MAX_SIZE) {
        json_out(['ok' => false, 'msg' => '文件不能超过 2MB'], 400);
    }

    $pdo = db();

    // 读取旧头像路径，列不存在则自动建表
    try {
        $stmt = $pdo->prepare('SELECT avatar FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch();
        $old = $row ? $row['avatar'] : null;
    } catch (\PDOException $e) {
        if (str_contains($e->getMessage(), 'Unknown column')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN avatar VARCHAR(255) DEFAULT NULL");
            $old = null;
        } else {
            throw $e;
        }
    }

    // 确保目录存在
    if (!is_dir(AVATAR_DIR)) {
        if (!mkdir(AVATAR_DIR, 0755, true)) {
            json_out(['ok' => false, 'msg' => '无法创建上传目录，请检查服务器权限'], 500);
        }
    }

    // 生成文件名（加密强度随机，避免可预测/碰撞）
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $ext = $extMap[$mime];
    $filename = 'user_' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = AVATAR_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        json_out(['ok' => false, 'msg' => '文件保存失败'], 500);
    }

    // 头像压缩 + 居中裁剪为正方形（400×400）
    // 失败静默降级，图片原样保留，不影响上传流程
    @image_process_avatar($dest, AVATAR_SIZE, JPG_QUALITY);

    // 更新数据库
    $avatarPath = 'uploads/avatars/' . $filename;
    $stmt = $pdo->prepare('UPDATE users SET avatar = ? WHERE id = ?');
    $stmt->execute([$avatarPath, $_SESSION['user_id']]);

    // 删除旧文件
    if ($old && $old !== $avatarPath) {
        $oldFile = __DIR__ . '/../' . $old;
        if (file_exists($oldFile)) {
            @unlink($oldFile);
        }
    }

    json_out(['ok' => true, 'avatar' => $avatarPath]);

} catch (\Throwable $e) {
    error_log('[upload_avatar] ' . $e->getMessage());
    json_out(['ok' => false, 'msg' => '服务器内部错误'], 500);
}
