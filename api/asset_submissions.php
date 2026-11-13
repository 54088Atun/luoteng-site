<?php
/**
 * api/asset_submissions.php —— 素材投稿（用户侧）
 *
 * GET  ?action=list[&page=]    我的投稿列表 + 状态统计（需登录）
 * POST multipart/form-data     提交投稿（需登录 + 邮箱已验证 + CSRF）
 *      file, title, kind, license_code, author, source_url?, description?, declaration=1
 *
 * 规则：
 * - 仅接受 JPG / PNG / GIF / WebP，单文件 ≤ 10MB（当前小筒素材库以静态图为主）
 * - 落盘 uploads/share/submissions/，记录待审；审核通过后由后台写入 assets
 * - 许可只能从 cc0 / pd / by / by-sa 中声明（可商用且允许再分发的四类）
 * - 必须先勾选原创/授权声明（declaration=1），否则拒绝入库
 */
require_once __DIR__ . '/config.php';

if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}

$pdo    = db();
$uid    = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

/** 允许投稿的许可：与 licenses 表一致，只放开可商用/可再分发的四类 */
const ASSET_SUBMIT_LICENSES = ['cc0', 'pd', 'by', 'by-sa'];
const ASSET_SUBMIT_KINDS    = ['photo', 'illustration', 'icon', 'texture', 'other'];

/* ---------------- GET 我的投稿 ---------------- */
if ($method === 'GET') {
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per  = 20;

    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM asset_submissions WHERE user_id = ?');
    $totalStmt->execute([$uid]);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT s.id, s.title, s.description, s.kind, s.license_code, s.author, s.source_url,
                s.file_path, s.width, s.height, s.bytes, s.mime, s.status, s.review_note,
                s.asset_id, s.created_at, s.reviewed_at, l.name AS license_name
         FROM asset_submissions s
         LEFT JOIN licenses l ON l.code = s.license_code
         WHERE s.user_id = ?
         ORDER BY s.id DESC
         LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per
    );
    $stmt->execute([$uid]);
    $items = $stmt->fetchAll();

    foreach ($items as &$r) {
        $r['id']      = (int)$r['id'];
        $r['asset_id'] = $r['asset_id'] === null ? null : (int)$r['asset_id'];
        $r['width']   = $r['width'] === null ? null : (int)$r['width'];
        $r['height']  = $r['height'] === null ? null : (int)$r['height'];
        $r['bytes']   = $r['bytes'] === null ? null : (int)$r['bytes'];
    }
    unset($r);

    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    $cs = $pdo->prepare('SELECT status, COUNT(*) c FROM asset_submissions WHERE user_id = ? GROUP BY status');
    $cs->execute([$uid]);
    foreach ($cs as $c) {
        if (isset($counts[$c['status']])) $counts[$c['status']] = (int)$c['c'];
    }

    json_out([
        'ok'         => true,
        'items'      => $items,
        'counts'     => $counts,
        'total'      => $total,
        'page'       => $page,
        'per_page'   => $per,
        'totalPages' => (int)ceil($total / $per),
    ]);
}

/* ---------------- POST 提交投稿 ---------------- */
if ($method === 'POST') {
    require_verified_email();
    verify_csrf();
    ratelimit('asset_submit_u' . $uid, 5, 3600); // 每人每小时 5 次

    $title       = mb_strimwidth(trim((string)($_POST['title'] ?? '')), 0, 120, '', 'UTF-8');
    $description = mb_strimwidth(trim((string)($_POST['description'] ?? '')), 0, 500, '', 'UTF-8');
    $kind        = (string)($_POST['kind'] ?? 'photo');
    $license     = (string)($_POST['license_code'] ?? '');
    $author      = mb_strimwidth(trim((string)($_POST['author'] ?? '')), 0, 128, '', 'UTF-8');
    $sourceUrl   = trim((string)($_POST['source_url'] ?? ''));
    $declaration = (string)($_POST['declaration'] ?? '');

    if ($title === '') json_out(['ok' => false, 'msg' => '素材标题不能为空'], 400);
    if (!in_array($kind, ASSET_SUBMIT_KINDS, true)) json_out(['ok' => false, 'msg' => '素材类型无效'], 400);
    if (!in_array($license, ASSET_SUBMIT_LICENSES, true)) {
        json_out(['ok' => false, 'msg' => '请选择可商用的开放许可（CC0 / 公有领域 / CC BY / CC BY-SA）'], 400);
    }
    if ($author === '') json_out(['ok' => false, 'msg' => '请填写作者或权利人署名'], 400);
    if ($sourceUrl !== '') {
        if (!preg_match('#^https?://#i', $sourceUrl) || mb_strlen($sourceUrl) > 255) {
            json_out(['ok' => false, 'msg' => '来源链接需为 http(s) 地址'], 400);
        }
    }
    if (!in_array($declaration, ['1', 'true', 'on'], true)) {
        json_out(['ok' => false, 'msg' => '请先确认素材版权/授权声明'], 400);
    }
    if (sensitive_words($title) || ($description !== '' && sensitive_words($description))) {
        json_out(['ok' => false, 'msg' => '内容包含不当词汇，请修改后重试'], 400);
    }

    if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $err = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
        $msg = $err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE ? '文件过大，请压缩后再传' : '请选择要上传的素材文件';
        json_out(['ok' => false, 'msg' => $msg], 400);
    }

    $file   = $_FILES['file'];
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    $info = @getimagesize($file['tmp_name']);
    if (!$info || empty($info['mime']) || !isset($allowed[$info['mime']])) {
        json_out(['ok' => false, 'msg' => '仅支持 JPG / PNG / GIF / WebP 图片'], 400);
    }
    if ($file['size'] > 10 * 1024 * 1024) {
        json_out(['ok' => false, 'msg' => '图片不能超过 10MB'], 400);
    }
    $ext = $allowed[$info['mime']];

    $dir = __DIR__ . '/../uploads/share/submissions/';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('[ASSET_SUBMIT] mkdir failed: ' . $dir);
        json_out(['ok' => false, 'msg' => '文件目录不可用，请联系管理员'], 500);
    }
    if (!is_writable($dir)) {
        error_log('[ASSET_SUBMIT] dir not writable: ' . $dir);
        json_out(['ok' => false, 'msg' => '文件目录不可写，请联系管理员'], 500);
    }

    $name = 'sub_' . $uid . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
    $dest = $dir . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        error_log('[ASSET_SUBMIT] move_uploaded_file failed');
        json_out(['ok' => false, 'msg' => '文件保存失败，请重试'], 500);
    }
    @chmod($dest, 0644);

    $relPath = '/uploads/share/submissions/' . $name;
    $pdo->prepare(
        'INSERT INTO asset_submissions
            (user_id, title, description, kind, license_code, author, source_url, file_path, width, height, bytes, mime, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $uid,
        $title,
        $description !== '' ? $description : null,
        $kind,
        $license,
        $author,
        $sourceUrl !== '' ? $sourceUrl : null,
        $relPath,
        (int)$info[0],
        (int)$info[1],
        (int)$file['size'],
        $info['mime'],
        'pending',
    ]);

    json_out([
        'ok'     => true,
        'id'     => (int)$pdo->lastInsertId(),
        'status' => 'pending',
        'msg'    => '已提交，审核通过后会出现在素材库',
    ]);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
