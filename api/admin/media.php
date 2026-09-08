<?php
/**
 * 文件 / 媒体库（A-07）
 * GET    /api/admin/media.php?type=images|files   列出上传目录文件（含引用状态）
 * DELETE /api/admin/media.php?url=...             删除单个文件（被引用时拒绝）
 * DELETE /api/admin/media.php?urls=a,b,c          批量删除（被引用项自动跳过并提示）
 * 说明：上传仍复用 /api/admin/upload.php；本模块负责浏览、检索与安全删除。
 */
require __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_backend();
    $type = ($_GET['type'] ?? 'images') === 'files' ? 'files' : 'images';
    $dir = __DIR__ . '/../../uploads/' . $type . '/';
    $files = [];

    if (is_dir($dir)) {
        $items = scandir($dir);
        if ($items !== false) {
            foreach ($items as $name) {
                if ($name[0] === '.') continue;
                $full = $dir . $name;
                if (!is_file($full)) continue;
                $url = '/uploads/' . $type . '/' . $name;
                $files[] = [
                    'name'      => $name,
                    'url'       => $url,
                    'size'      => filesize($full),
                    'mtime'     => date('Y-m-d H:i:s', filemtime($full)),
                    'refs'      => mediaRefs($url),
                    'referenced' => mediaRefs($url) > 0,
                ];
            }
        }
    }

    usort($files, fn($a, $b) => strcmp($b['mtime'], $a['mtime']));
    json_success(['type' => $type, 'files' => $files, 'dir' => '/uploads/' . $type . '/']);
}

if ($method === 'DELETE') {
    require_admin();
    verify_csrf();

    // 兼容单个 url 与批量 urls（逗号/竖线分隔均可）
    $raw = trim((string)($_GET['url'] ?? ''));
    if ($raw === '') {
        $raw = trim((string)($_GET['urls'] ?? ''));
    }
    $urls = preg_split('/[,|]/', $raw, -1, PREG_SPLIT_NO_EMPTY);
    $urls = array_values(array_filter(array_map('trim', $urls)));
    if ($urls === []) {
        json_error('无效的文件地址');
    }
    $valid = function ($u) {
        return (bool)preg_match('#^/uploads/(images|files)/[A-Za-z0-9._-]+$#', $u);
    };

    // 单个删除：保持原有明确报错语义
    if (count($urls) === 1) {
        $url = $urls[0];
        if (!$valid($url)) json_error('无效的文件地址');
        if (mediaRefs($url) > 0) {
            json_error('该文件正被引用，请先在对应内容中移除引用后再删除');
        }
        $phys = __DIR__ . '/../../' . ltrim($url, '/');
        if (!file_exists($phys)) json_error('文件不存在');
        if (!@unlink($phys)) json_error('删除失败，请检查文件权限');
        admin_log('media_delete', '删除媒体文件：' . $url);
        json_success(null, '文件已删除');
    }

    // 批量删除：逐项删除，被引用/不存在的跳过并汇总提示
    $deleted = 0;
    $skipped = [];
    foreach ($urls as $url) {
        if (!$valid($url)) { $skipped[] = basename($url) ?: $url; continue; }
        if (mediaRefs($url) > 0) { $skipped[] = basename($url); continue; }
        $phys = __DIR__ . '/../../' . ltrim($url, '/');
        if (file_exists($phys) && @unlink($phys)) {
            $deleted++;
            admin_log('media_delete', '删除媒体文件：' . $url);
        } else {
            $skipped[] = basename($url);
        }
    }
    if ($deleted === 0 && $skipped !== []) {
        json_error('所选文件均无法删除（被引用或不存在）：' . implode('、', array_slice($skipped, 0, 5)));
    }
    $msg = "已删除 {$deleted} 个文件";
    if ($skipped !== []) {
        $msg .= '；跳过：' . implode('、', array_slice($skipped, 0, 5));
    }
    json_success(null, $msg);
}

json_error('请求方式不支持', null, 405);

/**
 * 统计某上传 URL 在内容中的引用次数。
 * 覆盖：作品封面/附件、作品多图、公告正文（文本内嵌）。
 */
function mediaRefs(string $url): int {
    try {
        $pdo = db();
        $count = 0;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM artworks WHERE image_url = ? OR file_url = ?");
        $stmt->execute([$url, $url]);
        $count += (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM artwork_images WHERE image_url = ?");
        $stmt->execute([$url]);
        $count += (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM announcements WHERE content LIKE ?");
        $stmt->execute(["%{$url}%"]);
        $count += (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM changelog WHERE content LIKE ?");
        $stmt->execute(["%{$url}%"]);
        $count += (int)$stmt->fetchColumn();

        return $count;
    } catch (\Throwable $e) {
        return 0;
    }
}
