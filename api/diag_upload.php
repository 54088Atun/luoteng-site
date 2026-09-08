<?php
/**
 * api/diag_upload.php - 临时上传环境诊断（仅超管，定位后即删）
 * GET 返回：PHP 身份、uploads/images 与 uploads 是否存在/可写、能否在 images 下建文件
 */
require_once __DIR__ . '/config.php';

$who = (function () {
    if (empty($_SESSION['user_id'])) return null;
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $r = $stmt->fetch();
    return $r ? $r['role'] : null;
})();
if ($who !== 'super_admin') {
    json_out(['ok' => false, 'msg' => '仅超管'], 403);
}

$base = __DIR__ . '/../../uploads';
$dirs = ['images', ''];
$out = [
    'process_user' => function_exists('posix_geteuid') ? posix_geteuid() . ':' . (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : '?') : 'n/a',
    'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? 'n/a',
    'script_dir' => __DIR__,
];
foreach ($dirs as $d) {
    $path = $d === '' ? $base : $base . '/' . $d;
    $out['dir:' . ($d ?: 'uploads')] = [
        'exists' => is_dir($path),
        'writable' => is_writable($path),
        'perm' => @substr(sprintf('%o', fileperms($path)), -4),
        'owner' => function_exists('posix_getpwuid') && function_exists('fileowner') ? (posix_getpwuid(fileowner($path))['name'] ?? fileowner($path)) : 'n/a',
    ];
}
// 实际写文件测试
$testPath = $base . '/images/.wprobe_' . bin2hex(random_bytes(4));
$writeOk = @file_put_contents($testPath, '1') !== false;
$out['write_test_images'] = $writeOk;
if ($writeOk) @unlink($testPath);
json_out(['ok' => true, 'diag' => $out]);
