<?php
/**
 * api/admin/asset_submissions.php —— 后台「素材投稿」审核
 *
 * GET    ?status=&q=&page=          列表 + 状态统计
 * GET    ?id=                       单条详情
 * PATCH  { id, verdict, reason? }   approved / rejected
 * DELETE ?id=                       删除投稿（已入库素材同时下架）
 *
 * 权限：GET require_backend()（观察者只读）；写操作 require_admin() + verify_csrf()
 */
require __DIR__ . '/../config.php';
require __DIR__ . '/../../crawler/lib/asset_topics.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];
$isRead = $method === 'GET';

if ($isRead) {
    require_backend();
} else {
    require_admin();
    verify_csrf();
}

/** 用户站内通知（与 moderation_notify 同结构，避免仅为通知引入整包审核库） */
function asset_submission_notify(PDO $pdo, int $userId, string $title, string $content, string $link): void
{
    try {
        $pdo->prepare('INSERT INTO notifications (user_id, kind, title, content, link, is_read) VALUES (?, ?, ?, ?, ?, 0)')
            ->execute([
                $userId,
                'submission',
                mb_strimwidth($title, 0, 100, '', 'UTF-8'),
                mb_strimwidth($content, 0, 500, '', 'UTF-8'),
                mb_strimwidth($link, 0, 300, '', 'UTF-8'),
            ]);
    } catch (Throwable $e) {
        error_log('[ASSET_SUB_NOTIFY] ' . $e->getMessage());
    }
}

/* ================= GET ================= */
if ($isRead) {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare(
            'SELECT s.*, u.username, u.nickname, u.avatar, l.name AS license_name
             FROM asset_submissions s
             LEFT JOIN users u ON u.id = s.user_id
             LEFT JOIN licenses l ON l.code = s.license_code
             WHERE s.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
        json_out(['ok' => true, 'item' => $row]);
    }

    $status = (string)($_GET['status'] ?? '');
    $q      = trim((string)($_GET['q'] ?? ''));
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $per    = 20;

    $conds  = [];
    $params = [];
    if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
        $conds[]  = 's.status = ?';
        $params[] = $status;
    }
    if ($q !== '') {
        $conds[]  = '(s.title LIKE ? OR s.author LIKE ? OR u.nickname LIKE ? OR u.username LIKE ?)';
        $kw       = "%{$q}%";
        $params[] = $kw;
        $params[] = $kw;
        $params[] = $kw;
        $params[] = $kw;
    }
    $where = $conds ? ' WHERE ' . implode(' AND ', $conds) : '';

    $totalStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM asset_submissions s LEFT JOIN users u ON u.id = s.user_id' . $where
    );
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT s.id, s.user_id, s.title, s.kind, s.license_code, s.author, s.source_url,
                s.file_path, s.width, s.height, s.bytes, s.status, s.review_note, s.asset_id,
                s.created_at, s.reviewed_at, u.nickname, u.username, l.name AS license_name
         FROM asset_submissions s
         LEFT JOIN users u ON u.id = s.user_id
         LEFT JOIN licenses l ON l.code = s.license_code'
        . $where
        . ' ORDER BY s.id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per
    );
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'waiting' => 0];
    $cs = $pdo->query('SELECT status, COUNT(*) c FROM asset_submissions GROUP BY status');
    foreach ($cs as $c) {
        if (isset($counts[$c['status']])) $counts[$c['status']] = (int)$c['c'];
    }
    $counts['waiting'] = $counts['pending'];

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

/* ================= PATCH 审核判定 ================= */
if ($method === 'PATCH') {
    $data    = get_post();
    $id      = (int)($data['id'] ?? 0);
    $verdict = (string)($data['verdict'] ?? '');
    $reason  = mb_strimwidth(trim((string)($data['reason'] ?? '')), 0, 300, '', 'UTF-8');
    $reviewer = (int)$_SESSION['user_id'];

    if ($id <= 0) json_out(['ok' => false, 'msg' => '投稿ID无效'], 400);
    if (!in_array($verdict, ['approved', 'rejected'], true)) {
        json_out(['ok' => false, 'msg' => '判定结果无效'], 400);
    }
    if ($verdict === 'rejected' && $reason === '') {
        json_out(['ok' => false, 'msg' => '驳回时请填写原因（将展示给投稿人）'], 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM asset_submissions WHERE id = ?');
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);

    if ($verdict === 'approved') {
        if (!empty($sub['asset_id'])) {
            json_out(['ok' => false, 'msg' => '该投稿已入库，无需重复审核'], 400);
        }
        $fileAbs = __DIR__ . '/../../' . ltrim((string)$sub['file_path'], '/');
        if (!is_file($fileAbs)) {
            json_out(['ok' => false, 'msg' => '投稿文件缺失，无法入库'], 400);
        }
        $srcStmt = $pdo->prepare("SELECT id FROM sources WHERE code = 'user_submission' LIMIT 1");
        $srcStmt->execute();
        $sourceId = (int)$srcStmt->fetchColumn();
        if ($sourceId <= 0) {
            json_out(['ok' => false, 'msg' => '缺少 user_submission 来源，请先执行迁移脚本'], 500);
        }

        $format = strtolower(pathinfo((string)$sub['file_path'], PATHINFO_EXTENSION));
        $sourceUrl = trim((string)$sub['source_url']);
        if ($sourceUrl === '') $sourceUrl = '/assets';

        try {
            $pdo->beginTransaction();

            $pdo->prepare(
                'INSERT INTO assets
                    (source_id, source_asset_id, kind, title, author, license_code, source_url,
                     original_url, thumb_path, width, height, bytes, mime, status, reviewed_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $sourceId,
                'sub-' . $id,
                $sub['kind'],
                $sub['title'],
                $sub['author'],
                $sub['license_code'],
                $sourceUrl,
                $sub['file_path'],
                $sub['file_path'],
                $sub['width'],
                $sub['height'],
                $sub['bytes'],
                $sub['mime'],
                'published',
                $reviewer,
            ]);
            $assetId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO asset_files (asset_id, variant, format, width, height, bytes, path)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $assetId,
                'original',
                $format,
                $sub['width'],
                $sub['height'],
                $sub['bytes'],
                $sub['file_path'],
            ]);

            // 投稿按标题 + 补充说明推断唯一题材；证据不足归 other
            $topic = asset_topic_infer([
                'title'       => (string)$sub['title'],
                'description' => (string)($sub['description'] ?? ''),
            ]);
            asset_topic_assign($pdo, $assetId, $topic);

            $pdo->prepare(
                "UPDATE asset_submissions
                 SET status = 'approved', review_note = NULL, reviewer_id = ?, reviewed_at = NOW(), asset_id = ?
                 WHERE id = ?"
            )->execute([$reviewer, $assetId, $id]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[ASSET_SUB_APPROVE] ' . $e->getMessage());
            json_out(['ok' => false, 'msg' => '入库失败，请稍后重试'], 500);
        }

        asset_submission_notify(
            $pdo,
            (int)$sub['user_id'],
            '素材投稿已通过',
            '你的素材「' . $sub['title'] . '」已通过审核，现已出现在素材库。',
            '/assets/' . $assetId
        );
        admin_log('approve_asset_submission', json_encode(['id' => $id, 'asset_id' => $assetId, 'reviewer' => $reviewer]));
        json_out(['ok' => true, 'asset_id' => $assetId, 'msg' => '已通过并加入素材库']);
    }

    // ---- 驳回 ----
    try {
        $pdo->beginTransaction();

        // 已入库的投稿被驳回 = 同时下架对应素材，避免线上仍可见
        if (!empty($sub['asset_id'])) {
            $pdo->prepare("UPDATE assets SET status = 'taken_down' WHERE id = ?")
                ->execute([(int)$sub['asset_id']]);
        }
        $pdo->prepare(
            "UPDATE asset_submissions
             SET status = 'rejected', review_note = ?, reviewer_id = ?, reviewed_at = NOW()
             WHERE id = ?"
        )->execute([$reason, $reviewer, $id]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[ASSET_SUB_REJECT] ' . $e->getMessage());
        json_out(['ok' => false, 'msg' => '驳回失败，请稍后重试'], 500);
    }

    asset_submission_notify(
        $pdo,
        (int)$sub['user_id'],
        '素材投稿未通过',
        '你的素材「' . $sub['title'] . '」未通过审核：' . $reason,
        '/assets/submit'
    );
    admin_log('reject_asset_submission', json_encode(['id' => $id, 'reviewer' => $reviewer]));
    json_out(['ok' => true, 'msg' => '已驳回']);
}

/* ================= DELETE ================= */
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => '投稿ID无效'], 400);

    $stmt = $pdo->prepare('SELECT user_id, title, asset_id, file_path FROM asset_submissions WHERE id = ?');
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);

    try {
        $pdo->beginTransaction();
        if (!empty($sub['asset_id'])) {
            $pdo->prepare("UPDATE assets SET status = 'taken_down' WHERE id = ?")
                ->execute([(int)$sub['asset_id']]);
        }
        $pdo->prepare('DELETE FROM asset_submissions WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[ASSET_SUB_DELETE] ' . $e->getMessage());
        json_out(['ok' => false, 'msg' => '删除失败，请稍后重试'], 500);
    }

    admin_log('delete_asset_submission', json_encode(['id' => $id, 'asset_id' => $sub['asset_id']]));

    // 未入库的投稿：记录删除后文件已无引用，一并清理；已入库素材只下架，保留文件
    if (empty($sub['asset_id']) && !empty($sub['file_path'])) {
        $fileAbs = __DIR__ . '/../../' . ltrim((string)$sub['file_path'], '/');
        if (is_file($fileAbs)) {
            @unlink($fileAbs);
        }
    }

    json_out(['ok' => true, 'msg' => !empty($sub['asset_id']) ? '投稿已删除，关联素材已下架' : '投稿已删除']);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
