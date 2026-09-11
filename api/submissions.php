<?php
/**
 * api/submissions.php - 用户投稿（作品 / 外链小页面）
 *
 * GET           我的投稿列表 / 单条详情（列表带 live/offline 展示态）
 * POST(无 action)  提交新投稿 → 敏感词 + AI 审核
 * POST action=resubmit 编辑重投：复用原 submission，内容更新后重新进入审核，
 *                 审核通过时 UPDATE 原作品（不产生第二个作品/投稿记录）
 * POST action=takedown  用户下架已上架投稿（作品保留为隐藏，可免审重新上架）
 * POST action=republish 已下架投稿免审重新上架
 * DELETE / POST action=delete → 移入回收站草稿（15 天内可恢复/重新编辑，超期自动清理）
 * POST action=purge   彻底删除（连同物理文件）
 *
 * 审核落库（approved → artworks / extra_pages）见 api/admin/submissions.php
 * 公共逻辑见 moderation_lib.php。
 */
require_once __DIR__ . '/moderation_lib.php';

if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}

// 邮箱验证门禁（D3）：写操作需已验证；GET 列表/详情为浏览行为，不受限
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    require_verified_email();
}

$pdo = db();
$uid = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

// 全文件统一：探测 submissions.trashed_at 列（旧库可能缺失，避免 SELECT/UPDATE 500）
$hasTrash = (function () use ($pdo): bool {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'submissions' AND COLUMN_NAME = 'trashed_at'");
        $stmt->execute();
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return true; // 查询不了按已存在处理
    }
})();

/**
 * 汇总并校验投稿字段（作品 / 小页面）
 * 校验失败直接 json_out 退出。
 * @return array{title:string,payload:array}
 */
function submission_collect_fields(PDO $pdo, int $uid, string $type, array $data): array {
    if ($type === 'artwork') {
        $title = mb_strimwidth(trim((string)($data['title'] ?? '')), 0, 100, '', 'UTF-8');
        if ($title === '') json_out(['ok' => false, 'msg' => '作品标题不能为空'], 400);

        $payload = [];
        $payload['title'] = $title;
        $payload['description'] = mb_strimwidth(trim((string)($data['description'] ?? '')), 0, 2000, '', 'UTF-8');
        $payload['content'] = mb_strimwidth(trim((string)($data['content'] ?? '')), 0, 20000, '', 'UTF-8');
        $payload['category'] = mb_strimwidth(trim((string)($data['category'] ?? '插画')), 0, 30, '', 'UTF-8');
        if ($payload['category'] === '') $payload['category'] = '插画';

        $tags = [];
        foreach ((array)($data['tags'] ?? []) as $t) {
            $t = trim((string)$t);
            if ($t !== '' && mb_strlen($t) <= 20 && !in_array($t, $tags, true)) {
                $tags[] = $t;
            }
        }
        $payload['tags'] = array_slice($tags, 0, 20);

        // 图片：新上传仅接受 sub_ 待审；编辑可沿用本人既有内容（含 hidden/回收站）里的 u_/sub_ 文件
        $imgs = [];
        foreach ((array)($data['image_urls'] ?? []) as $u) {
            $u = trim((string)$u);
            if (preg_match('#^/uploads/images/sub_[A-Za-z0-9_]+\.(jpg|jpeg|png|gif|webp)$#i', $u) && count($imgs) < 6) {
                $imgs[] = $u;
            }
        }
        $reuseUrls = [];
        if ($imgs === []) {
            $owned = [];
            $stmtA = $pdo->prepare("SELECT ai.image_url FROM artwork_images ai JOIN artworks a ON a.id = ai.artwork_id
                                     WHERE a.author_id = ? AND a.status IN ('published','hidden')");
            $stmtA->execute([$uid]);
            foreach ($stmtA->fetchAll(PDO::FETCH_COLUMN) as $u) {
                $owned[(string)$u] = true;
            }
            $stmtB = $pdo->prepare("SELECT payload FROM submissions WHERE user_id = ? AND type = 'artwork' ORDER BY id DESC LIMIT 200");
            $stmtB->execute([$uid]);
            foreach ($stmtB->fetchAll(PDO::FETCH_COLUMN) as $raw) {
                $pl = json_decode((string)$raw, true);
                if (!is_array($pl)) continue;
                foreach ((array)($pl['image_urls'] ?? []) as $u) {
                    $u = trim((string)$u);
                    if (preg_match('#^/uploads/images/(?:u_|sub_)[A-Za-z0-9_]+\.(jpg|jpeg|png|gif|webp)$#', $u)) {
                        $owned[$u] = true;
                    }
                }
            }
            foreach ((array)($data['reuse_urls'] ?? []) as $u) {
                $u = trim((string)$u);
                if (isset($owned[$u]) && count($reuseUrls) < 6) {
                    $reuseUrls[] = $u;
                }
            }
            if ($reuseUrls === []) {
                json_out(['ok' => false, 'msg' => '请至少上传一张作品图片'], 400);
            }
            $payload['image_urls'] = $reuseUrls;
        } else {
            $payload['image_urls'] = $imgs;
        }

        // 附件 zip：subz_ 待审或 ufile_（编辑沿用旧附件）均可
        $fileUrl = trim((string)($data['file_url'] ?? ''));
        if ($fileUrl !== '') {
            if (!preg_match('#^/uploads/files/(?:subz_|ufile_)[A-Za-z0-9_]+\.zip$#', $fileUrl)) {
                json_out(['ok' => false, 'msg' => '附件仅支持本站上传的 zip 压缩包'], 400);
            }
            if (!is_file(__DIR__ . '/../uploads/files/' . basename($fileUrl))) {
                json_out(['ok' => false, 'msg' => '附件文件不存在，请重新上传'], 400);
            }
            $payload['file_url'] = $fileUrl;
        }
        return ['title' => $title, 'payload' => $payload];
    }

    // ---- mini ----
    $name = mb_strimwidth(trim((string)($data['name'] ?? '')), 0, 50, '', 'UTF-8');
    if ($name === '') json_out(['ok' => false, 'msg' => '小页面名称不能为空'], 400);
    $url = trim((string)($data['url'] ?? ''));
    if (!preg_match('#^https?://#i', $url) || mb_strlen($url) > 500) {
        json_out(['ok' => false, 'msg' => '请填写有效的 http(s) 外链地址'], 400);
    }
    $icon = trim((string)($data['icon'] ?? ''));
    if ($icon === '') $icon = '🔗';
    if (mb_strlen($icon) > 500) {
        json_out(['ok' => false, 'msg' => '图标内容过长'], 400);
    }
    if (preg_match('#^/uploads/images/(?:sub_|u_)[A-Za-z0-9_]+\.(jpg|jpeg|png|gif|webp)$#i', $icon)) {
        if (!is_file(__DIR__ . '/../uploads/images/' . basename($icon))) {
            json_out(['ok' => false, 'msg' => '图标文件不存在，请重新上传'], 400);
        }
    } elseif (!preg_match('/^https?:\/\//i', $icon)) {
        $icon = mb_substr($icon, 0, 8, 'UTF-8'); // 纯文字/emoji 限制长度
    } else {
        json_out(['ok' => false, 'msg' => '图标请使用上传或 emoji 形式'], 400);
    }
    $payload = [
        'name' => $name,
        'description' => mb_strimwidth(trim((string)($data['description'] ?? '')), 0, 120, '', 'UTF-8'),
        'url' => $url,
        'icon' => $icon,
    ];
    return ['title' => $name, 'payload' => $payload];
}

/* ================= GET 我的投稿 ================= */
if ($method === 'GET') {
    $trashSel = $hasTrash ? ', trashed_at' : '';

    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        try {
            $stmt = $pdo->prepare("SELECT id, type, title, payload, status, ai_result, review_reason, created_at, reviewed_at{$trashSel} FROM submissions WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $uid]);
            $row = $stmt->fetch();
        } catch (Throwable $e) {
            // 记录真实异常并返回给前端，便于定位（而不是裸 500）
            error_log('[SUB_GET_DETAIL] ' . $e->getMessage());
            try {
                $stmt = $pdo->prepare('SELECT id, type, title, payload, status, review_reason, created_at, reviewed_at FROM submissions WHERE id = ? AND user_id = ?');
                $stmt->execute([$id, $uid]);
                $row = $stmt->fetch();
                if ($row) {
                    $row['ai_result'] = null;
                    $row['trashed_at'] = null;
                }
            } catch (Throwable $e2) {
                json_out(['ok' => false, 'msg' => '查询投稿失败：' . $e2->getMessage()], 500);
            }
        }
        if (!$row) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
        if (!isset($row['trashed_at'])) $row['trashed_at'] = null;
        $row['payload'] = json_decode((string)$row['payload'], true);
        $row['ai_result'] = !empty($row['ai_result']) ? json_decode($row['ai_result'], true) : null;
        json_out(['ok' => true, 'item' => $row]);
    }

    $type = $_GET['type'] ?? '';
    $status = $_GET['status'] ?? '';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = min(20, max(1, (int)($_GET['per_page'] ?? 10)));

    $conds = ['user_id = ?'];
    $params = [$uid];
    if (in_array($type, ['artwork', 'mini'], true)) { $conds[] = 'type = ?'; $params[] = $type; }
    if (in_array($status, ['pending', 'approved', 'rejected', 'manual', 'draft'], true)) { $conds[] = 'status = ?'; $params[] = $status; }

    $base = 'SELECT id, type, title, payload, status, review_reason' . $trashSel . ', created_at, reviewed_at FROM submissions WHERE ' . implode(' AND ', $conds);
    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM submissions WHERE ' . implode(' AND ', $conds));
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare($base . ' ORDER BY id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    if (!$hasTrash) {
        // 旧库无 trashed_at：列表行统一补默认值（回收站提示信息不展示即可）
        foreach ($items as &$rr) $rr['trashed_at'] = null;
        unset($rr);
    }

    // 计算每条展示状态（approved 稿件还要区分 上架中/已下架）
    $artIds = [];
    $miniKeys = [];
    foreach ($items as &$r) {
        $pl = json_decode((string)$r['payload'], true) ?: [];
        $r['cover'] = $pl['image_urls'][0] ?? ($pl['icon'] ?? '');
        $r['result_ref'] = $pl['result_ref'] ?? null;
        $r['result_id'] = $pl['result_id'] ?? null;
        $r['offline'] = false;
        if ($r['status'] === 'approved' && !empty($r['result_id'])) {
            if ($r['result_ref'] === 'artwork') $artIds[] = (int)$r['result_id'];
            else $miniKeys[] = (string)$r['result_id'];
        }
        unset($r['payload']);
    }
    unset($r);

    // 批量探测上架内容当前是否可见（用户下架 = 作品行隐藏/小页面停用）
    if ($artIds !== []) {
        $ph = implode(',', array_fill(0, count($artIds), '?'));
        $chk = $pdo->prepare("SELECT id, status FROM artworks WHERE id IN ($ph)");
        $chk->execute($artIds);
        $liveArt = [];
        foreach ($chk->fetchAll() as $w) {
            $liveArt[(int)$w['id']] = $w['status'];
        }
        foreach ($items as &$r) {
            if ($r['status'] === 'approved' && $r['result_ref'] === 'artwork' && $r['result_id']) {
                $r['offline'] = !isset($liveArt[(int)$r['result_id']]) || $liveArt[(int)$r['result_id']] !== 'published';
            }
        }
        unset($r);
    }
    if ($miniKeys !== []) {
        $ph = implode(',', array_fill(0, count($miniKeys), '?'));
        $chk = $pdo->prepare("SELECT `key`, is_active FROM extra_pages WHERE `key` IN ($ph)");
        $chk->execute($miniKeys);
        $liveMini = [];
        foreach ($chk->fetchAll() as $m) {
            $liveMini[$m['key']] = (int)$m['is_active'];
        }
        foreach ($items as &$r) {
            if ($r['status'] === 'approved' && $r['result_ref'] === 'mini' && $r['result_id']) {
                $r['offline'] = !isset($liveMini[$r['result_id']]) || $liveMini[$r['result_id']] !== 1;
            }
        }
        unset($r);
    }

    // 状态统计（个人中心徽标）
    $counts = ['all' => 0, 'approved' => 0, 'reviewing' => 0, 'rejected' => 0, 'draft' => 0];
    $cs = $pdo->prepare('SELECT status, COUNT(*) c FROM submissions WHERE user_id = ? GROUP BY status');
    $cs->execute([$uid]);
    foreach ($cs as $c) {
        $key = $c['status'] === 'rejected' ? 'rejected' : (in_array($c['status'], ['approved'], true) ? 'approved' : (in_array($c['status'], ['draft'], true) ? 'draft' : 'reviewing'));
        $counts[$key] = (int)$c['c'];
        $counts['all'] += (int)$c['c'];
    }

    json_out(['ok' => true, 'items' => $items, 'counts' => $counts, 'total' => $total, 'page' => $page]);
}

/* ============ 动作：DELETE / POST(id+action)：下架/重新上架/删除/彻底删除/恢复/编辑重投 ============ */
if ($method === 'DELETE' || ($method === 'POST' && ((int)($_GET['id'] ?? 0) > 0 || !empty($_GET['action']) || !empty($_POST['action']) || !empty($_POST['id'])))) {
    verify_csrf();
    $body = get_post();
    $body = is_array($body) ? $body : [];
    $id = (int)($_GET['id'] ?? ($body['id'] ?? ($_POST['id'] ?? 0)));
    $action = $_GET['action'] ?? ($body['action'] ?? ($_POST['action'] ?? 'delete'));
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);

    $stmt = $pdo->prepare('SELECT type, status, title, payload FROM submissions WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);
    $row = $stmt->fetch();
    if (!$row) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
    $pl = json_decode((string)$row['payload'], true);
    if (!is_array($pl)) $pl = [];

    /* ---- 下架（仅已通过且在架内容）：隐藏作品行/停用小页面，保留记录可免审重新上架 ---- */
    if ($action === 'takedown') {
        if ($row['status'] !== 'approved') json_out(['ok' => false, 'msg' => '仅上架中的内容可下架'], 400);
        if (empty($pl['result_id'])) json_out(['ok' => false, 'msg' => '投稿尚未关联上架内容'], 400);
        if ($row['type'] === 'artwork') {
            $aff = $pdo->prepare("UPDATE artworks SET status='hidden' WHERE id=? AND author_id=? AND status='published'");
            $aff->execute([(int)$pl['result_id'], $uid]);
            cache_delete_prefix('artworks:');
        } else {
            $aff = $pdo->prepare('UPDATE extra_pages SET is_active=0 WHERE `key`=? AND author_id=? AND is_active=1');
            $aff->execute([(string)$pl['result_id'], $uid]);
        }
        json_out(['ok' => true, 'msg' => '已下架，可随时重新上架或编辑后再投审核']);
    }

    /* ---- 重新上架（已下架内容免审恢复） ---- */
    if ($action === 'republish') {
        if ($row['status'] !== 'approved') json_out(['ok' => false, 'msg' => '仅已通过的内容可重新上架'], 400);
        if (empty($pl['result_id'])) json_out(['ok' => false, 'msg' => '投稿尚未关联上架内容'], 400);
        if ($row['type'] === 'artwork') {
            $aff = $pdo->prepare("UPDATE artworks SET status='published' WHERE id=? AND author_id=? AND status='hidden'");
            $aff->execute([(int)$pl['result_id'], $uid]);
            cache_delete_prefix('artworks:');
        } else {
            $aff = $pdo->prepare('UPDATE extra_pages SET is_active=1 WHERE `key`=? AND author_id=? AND is_active=0');
            $aff->execute([(string)$pl['result_id'], $uid]);
        }
        if ($aff->rowCount() === 0) json_out(['ok' => false, 'msg' => '重新上架失败：内容已被删除或正在审核'], 400);
        json_out(['ok' => true, 'msg' => '已重新上架']);
    }

    /* ---- 编辑重投：同一投稿记录更新内容，重新进入审核（不产生新投稿/新作品） ---- */
    if ($action === 'resubmit') {
        if (in_array($row['status'], ['pending', 'manual'], true)) {
            json_out(['ok' => false, 'msg' => '该投稿正在审核中，请等待结果后再编辑'], 400);
        }
        $data = $body; // 复用本次请求已解析的 JSON body
        $type = $data['type'] ?? $row['type'];
        if ($type !== $row['type']) json_out(['ok' => false, 'msg' => '投稿类型不可变更'], 400);
        try {
            $built = submission_collect_fields($pdo, $uid, $type, $data);
        } catch (Throwable $e) {
            error_log('[SUB_RESUBMIT] collect: ' . $e->getMessage());
            json_out(['ok' => false, 'msg' => '投稿内容处理失败：' . $e->getMessage()], 400);
        }
        // 保留原有关联的上架结果（若作品行还在，审核通过后将原地 UPDATE）
        if (!empty($pl['result_id']) && !empty($pl['result_ref'])) {
            $built['payload']['result_id'] = $pl['result_id'];
            $built['payload']['result_ref'] = $pl['result_ref'];
        }
        $payloadJson = json_encode($built['payload'], JSON_UNESCAPED_UNICODE);
        if ($payloadJson === false) json_out(['ok' => false, 'msg' => '投稿内容格式错误'], 400);
        // trashed_at 列存在时顺带清除回收站标记（列缺失的旧库不影响本次更新）
        $resetCols = $hasTrash
            ? "title=?, payload=?, status='pending', review_reason='', ai_result=NULL, reviewed_at=NULL, trashed_at=NULL"
            : "title=?, payload=?, status='pending', review_reason='', ai_result=NULL, reviewed_at=NULL";
        try {
            $pdo->prepare("UPDATE submissions SET {$resetCols} WHERE id=? AND user_id=?")
                ->execute([$built['title'], $payloadJson, $id, $uid]);
        } catch (Throwable $e) {
            error_log('[SUB_RESUBMIT] update: ' . $e->getMessage());
            json_out(['ok' => false, 'msg' => '保存投稿失败：' . $e->getMessage()], 500);
        }

        try {
            $result = moderation_auto_review($pdo, $id);
        } catch (Throwable $e) {
            error_log('[SUB_RESUBMIT] ai: ' . $e->getMessage());
            // AI 异常不阻断：落成人工审核，用户仍可继续
            $pdo->prepare("UPDATE submissions SET status='manual', review_reason=? WHERE id=?")
                ->execute(['自动审核暂不可用，等待人工审核', $id]);
            $result = ['status' => 'manual', 'reason' => '自动审核暂不可用，等待人工审核'];
        }
        if ($result['status'] === 'approved') {
            $ap = moderation_approve($pdo, $id, $uid);
            if (!$ap['ok']) {
                $pdo->prepare("UPDATE submissions SET status='manual', review_reason=? WHERE id=?")
                    ->execute(['自动通过但上架失败，已转人工处理', $id]);
                $result['status'] = 'manual';
                $result['reason'] = '自动通过但上架失败，已转人工处理';
            }
        }
        json_out([
            'ok' => true, 'id' => $id, 'status' => $result['status'], 'reason' => $result['reason'],
            'msg' => $result['status'] === 'approved' ? '更新已通过并同步到作品' : '已提交更新，等待审核',
        ]);
    }

    /* ---- 恢复（历史兼容：等价于重新提交等待审核的入口，前端一般用 resubmit） ---- */
    if ($action === 'restore') {
        $res = moderation_restore($pdo, $id);
        json_out($res);
    }

    /* ---- 彻底删除（回收站/被驳回；立即清除记录与文件） ---- */
    if ($action === 'purge') {
        if (!in_array($row['status'], ['draft', 'rejected'], true)) {
            json_out(['ok' => false, 'msg' => '仅回收站草稿与被驳回的投稿可彻底删除'], 400);
        }
        $res = moderation_purge($pdo, $id);
        json_out($res);
    }

    /* ---- 删除（默认）：移入回收站草稿，15 天内可恢复/重新编辑，超期自动清除 ---- */
    $res = moderation_trash($pdo, $id, 'P15D', '', false);
    if ($res['ok']) {
        $res['msg'] = '已移入回收站草稿；可在个人中心重新编辑并提交审核，或彻底删除';
    }
    json_out($res);
}

/* ================= POST 提交新投稿 ================= */
if ($method === 'POST') {
    verify_csrf();
    ratelimit('user_submit', 20, 3600);
    $data = get_post();
    $type = $data['type'] ?? '';
    if (!in_array($type, ['artwork', 'mini'], true)) {
        json_out(['ok' => false, 'msg' => '投稿类型无效'], 400);
    }

    $built = submission_collect_fields($pdo, $uid, $type, $data);
    $payloadJson = json_encode($built['payload'], JSON_UNESCAPED_UNICODE);
    if ($payloadJson === false) {
        json_out(['ok' => false, 'msg' => '投稿内容格式错误'], 400);
    }

    $pdo->prepare('INSERT INTO submissions (user_id, type, title, payload, status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $type, $built['title'], $payloadJson, 'pending']);
    $subId = (int)$pdo->lastInsertId();

    // 自动审核（敏感词 → AI）并回写
    $result = moderation_auto_review($pdo, $subId);

    // 自动判定通过 → 立即落库上架（含图作品会转 manual，不会走到）
    if ($result['status'] === 'approved') {
        $ap = moderation_approve($pdo, $subId, $uid);
        if (!$ap['ok']) {
            $result['status'] = 'manual';
            $result['reason'] = '自动通过但上架失败，已转人工处理';
            $pdo->prepare('UPDATE submissions SET status=?, review_reason=? WHERE id=?')
                ->execute(['manual', $result['reason'], $subId]);
        }
    }

    json_out([
        'ok'     => true,
        'id'     => $subId,
        'status' => $result['status'],
        'reason' => $result['reason'],
        'msg'    => match ($result['status']) {
            'approved' => '审核通过，内容已发布',
            'rejected' => '未通过审核：' . $result['reason'],
            default    => '已提交，等待审核',
        },
    ]);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
