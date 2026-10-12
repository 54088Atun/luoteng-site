<?php
/**
 * api/admin/submissions.php - 后台投稿审核管理（作品 + 外链小页面）
 *
 * 权限：
 *   GET    → require_backend()                    （观察者只读可见）
 *   POST/PATCH/DELETE → require_admin() + verify_csrf()（模块 review）
 *
 * 支持：
 *   GET  列表（type / status / q 筛选分页）+ 状态统计 + 单条详情
 *   PATCH 人工判定：{id, verdict: approved|rejected|manual, reason}
 *   POST  {action:'re_ai', id} 重新执行 AI 审核
 *   DELETE 删除投稿（含清理待审图片）
 */
require_once __DIR__ . '/../moderation_lib.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$isRead = $method === 'GET';

// 观察者可读；写操作要求管理员 + CSRF（模块级权限由 current_admin_module 自动门禁）
if ($isRead) {
    require_backend();
} else {
    require_admin();
    verify_csrf();
}

/* ================= GET ================= */
if ($isRead) {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT s.id, s.user_id, s.type, s.title, s.payload, s.status, s.ai_result, s.review_reason, s.reviewer_id, s.reviewed_at, s.trashed_at, s.created_at,
                                      u.username, u.nickname, u.avatar
                               FROM submissions s LEFT JOIN users u ON u.id = s.user_id WHERE s.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
        $row['payload'] = json_decode((string)$row['payload'], true);
        $row['ai_result'] = $row['ai_result'] ? json_decode($row['ai_result'], true) : null;
        json_out(['ok' => true, 'item' => $row]);
    }

    $type = $_GET['type'] ?? '';
    $status = $_GET['status'] ?? '';
    $q = trim($_GET['q'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = min(50, max(1, (int)($_GET['per_page'] ?? 15)));

    $conds = [];
    $params = [];
    if (in_array($type, ['artwork', 'mini'], true)) { $conds[] = 's.type = ?'; $params[] = $type; }
    if (in_array($status, ['pending', 'approved', 'rejected', 'manual', 'draft'], true)) { $conds[] = 's.status = ?'; $params[] = $status; }
    if ($q !== '') { $conds[] = '(s.title LIKE ? OR u.username LIKE ? OR u.nickname LIKE ?)'; $kw = "%$q%"; $params[] = $kw; $params[] = $kw; $params[] = $kw; }
    $where = $conds === [] ? '' : ' WHERE ' . implode(' AND ', $conds);

    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM submissions s LEFT JOIN users u ON u.id = s.user_id' . $where);
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    // ai_result 用于列表直接展示「AI 图片预筛：可疑/正常/未检查」标记（P2-2）
    $stmt = $pdo->prepare('SELECT s.id, s.user_id, s.type, s.title, s.status, s.ai_result, s.review_reason, s.reviewed_at, s.trashed_at, s.created_at,
                                  u.username, u.nickname
                           FROM submissions s LEFT JOIN users u ON u.id = s.user_id' . $where . ' ORDER BY s.id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    foreach ($items as &$it) {
        $it['ai_result'] = !empty($it['ai_result']) ? json_decode((string)$it['ai_result'], true) : null;
    }
    unset($it);

    // 待处理数（后台徽标）：manual + pending；回收站单独计数
    $waiting = (int)$pdo->query("SELECT COUNT(*) FROM submissions WHERE status IN ('pending','manual')")->fetchColumn();
    $counts = ['pending' => 0, 'manual' => 0, 'approved' => 0, 'rejected' => 0, 'draft' => 0, 'waiting' => $waiting];
    $cs = $pdo->query('SELECT status, COUNT(*) c FROM submissions GROUP BY status');
    foreach ($cs as $c) {
        if (isset($counts[$c['status']])) $counts[$c['status']] = (int)$c['c'];
    }

    json_out(['ok' => true, 'items' => $items, 'counts' => $counts, 'total' => $total, 'page' => $page]);
}

/* ================= POST re_ai / 其它动作 ================= */
if ($method === 'POST') {
    $data = get_post();
    $action = $data['action'] ?? '';
    $id = (int)($data['id'] ?? 0);

    if ($action === 're_ai') {
        if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
        $res = moderation_auto_review($pdo, $id);
        // AI 复核后判定通过 → 立即落库（与投稿时自动通过行为一致）
        if ($res['status'] === 'approved') {
            $ap = moderation_approve($pdo, $id, (int)$_SESSION['user_id']);
            if (!$ap['ok']) {
                $pdo->prepare('UPDATE submissions SET status=?, review_reason=? WHERE id=?')
                    ->execute(['manual', '自动通过但上架失败，已转人工处理', $id]);
                $res['status'] = 'manual';
                $res['reason'] = '自动通过但上架失败，已转人工处理';
            }
        }
        json_out(['ok' => true, 'status' => $res['status'], 'reason' => $res['reason'], 'msg' => 'AI 复核完成']);
    }
    // P0-8：把「AI 图片理解」产出的简介/标签**人工采纳**写入投稿 payload。
    // 这是唯一由管理员显式点击触发的写路径；AI 自身不写库（LLM06 无过度代理）。
    if ($action === 'apply_meta') {
        if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
        $desc = trim((string)($data['description'] ?? ''));
        $tagsRaw = $data['tags'] ?? [];
        if (!is_array($tagsRaw)) $tagsRaw = [];
        // 归一：去空、去重、限长限量，避免把脏数据写进 payload
        $tags = [];
        foreach ($tagsRaw as $t) {
            $t = trim((string)$t);
            if ($t === '') continue;
            $t = mb_substr($t, 0, 20, 'UTF-8');
            if (!in_array($t, $tags, true)) $tags[] = $t;
            if (count($tags) >= 8) break;
        }
        if ($desc === '' && $tags === []) json_out(['ok' => false, 'msg' => '没有可采纳的内容'], 400);

        $stmt = $pdo->prepare('SELECT payload FROM submissions WHERE id = ?');
        $stmt->execute([$id]);
        $payloadRaw = $stmt->fetchColumn();
        if ($payloadRaw === false) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
        $payload = json_decode((string)$payloadRaw, true);
        if (!is_array($payload)) $payload = [];
        if ($desc !== '') $payload['description'] = mb_substr($desc, 0, 300, 'UTF-8');
        if ($tags !== []) $payload['tags'] = $tags;

        $pdo->prepare('UPDATE submissions SET payload = ? WHERE id = ?')
            ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), $id]);
        admin_log('review_submission', json_encode(['id' => $id, 'apply_meta' => true]));
        json_out(['ok' => true, 'msg' => '已采纳 AI 建议到投稿']);
    }

    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

/* ================= PATCH 人工判定 ================= */
if ($method === 'PATCH') {
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    $verdict = $data['verdict'] ?? '';
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    if (!in_array($verdict, ['approved', 'rejected', 'manual', 'takedown'], true)) {
        json_out(['ok' => false, 'msg' => '判定结果无效'], 400);
    }
    $reason = mb_strimwidth(trim((string)($data['reason'] ?? '')), 0, 300, '', 'UTF-8');
    $reviewer = (int)$_SESSION['user_id'];

    $stmt = $pdo->prepare('SELECT type, status, user_id, title, payload FROM submissions WHERE id = ?');
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);

    /**
     * 人工判定「违规」后，把该投稿的图片指纹收录进预筛黑名单（P2-2）。
     * 只在人工确认违规时增长，避免误伤正常图；收录失败不影响审核主流程。
     */
    $collect_blocklist = static function (string $reason) use ($pdo, $id, $sub): int {
        if (!function_exists('image_prescreen_blocklist_add_from_payload')) return 0;
        try {
            $payload = json_decode((string)($sub['payload'] ?? ''), true);
            if (!is_array($payload)) return 0;
            image_prescreen_ensure_schema($pdo);
            return image_prescreen_blocklist_add_from_payload(
                $pdo, $payload, $id, $reason !== '' ? $reason : '人工判定违规'
            );
        } catch (Throwable $e) {
            error_log('[IMG_PRESCREEN_BLOCK] ' . $e->getMessage());
            return 0;
        }
    };

    if ($verdict === 'approved') {
        $res = moderation_approve($pdo, $id, $reviewer);
        if (!$res['ok']) json_out(['ok' => false, 'msg' => $res['msg']], 500);
        // 通过通知（moderation_approve 内已按落库结果补发带链接消息）
        admin_log('approve_submission', json_encode(['id' => $id, 'reviewer' => $reviewer]));
        json_out(['ok' => true, 'msg' => $res['msg']]);
    }

    // 驳回「已上架」投稿 = 下架 + 回收站（作者可改后重投）
    if ($verdict === 'takedown') {
        $res = moderation_trash($pdo, $id);
        if (!$res['ok']) json_out(['ok' => false, 'msg' => $res['msg']], 404);
        admin_log('takedown_submission', json_encode(['id' => $id, 'reviewer' => $reviewer]));
        json_out(['ok' => true, 'msg' => $res['msg']]);
    }

    // 关键守卫：投稿已上架（approved）时，任何「驳回/转人工」都必须先把作品下架并转入回收站草稿，
    // 绝不能出现「作品还在线上、投稿却显示驳回」的矛盾状态。
    // 作品行仅隐藏保留（moderation_trash → hide），作者「重新编辑 → 审核通过」后原地恢复上架。
    if ($sub['status'] === 'approved') {
        $trashReason = $verdict === 'rejected'
            ? ($reason !== '' ? '审核驳回：' . $reason : '内容不符合规范，已被管理员下架')
            : '内容需重新整理，已被管理员下架';
        if ($verdict === 'rejected' && $reason === '') {
            json_out(['ok' => false, 'msg' => '驳回时请填写原因（将展示给投稿人）'], 400);
        }
        $res = moderation_trash($pdo, $id, 'P30D', $trashReason);
        if (!$res['ok']) json_out(['ok' => false, 'msg' => $res['msg']], 404);
        $blocked = $verdict === 'rejected' ? $collect_blocklist($reason) : 0;
        admin_log('review_submission', json_encode(['id' => $id, 'verdict' => $verdict, 'reviewer' => $reviewer, 'blocklist_added' => $blocked]));
        json_out(['ok' => true, 'msg' => $verdict === 'rejected' ? '已驳回并下架进入回收站草稿' : '已下架并转入回收站草稿']);
    }

    if ($verdict === 'rejected' && $reason === '') {
        json_out(['ok' => false, 'msg' => '驳回时请填写原因（将展示给投稿人）'], 400);
    }
    $pdo->prepare('UPDATE submissions SET status=?, review_reason=?, reviewer_id=?, reviewed_at=NOW() WHERE id=?')
        ->execute([$verdict, $reason, $reviewer, $id]);
    $blocked = $verdict === 'rejected' ? $collect_blocklist($reason) : 0;

    // 人工处理结果通知投稿人
    $titleMap = $sub['type'] === 'artwork' ? '作品投稿' : '小页面投稿';
    if ($verdict === 'rejected') {
        moderation_notify($pdo, (int)$sub['user_id'], $titleMap . '未通过', '很遗憾，你的投稿未通过审核：' . $reason, '/profile', 'submission');
    } elseif ($verdict === 'manual') {
        moderation_notify($pdo, (int)$sub['user_id'], $titleMap . '审核中', '投稿已转人工复核，请耐心等待结果。', '/profile', 'submission');
    }

    admin_log('review_submission', json_encode(['id' => $id, 'verdict' => $verdict, 'reviewer' => $reviewer, 'blocklist_added' => $blocked]));
    json_out(['ok' => true, 'msg' => $verdict === 'rejected' ? '已驳回' : '已转人工']);
}

/* ================= DELETE 删除投稿 =================
 * 按当前状态区分语义：
 *   - approved：下架回收（移入回收站并通知投稿人）
 *   - draft：   彻底删除回收站记录（连同物理文件）并通知投稿人
 *   - 其它：    直接删除投稿记录并通知投稿人
 */
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);

    $stmt = $pdo->prepare('SELECT type, status, user_id, title FROM submissions WHERE id = ?');
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
    $uid = (int)$sub['user_id'];
    $titleMap = $sub['type'] === 'artwork' ? '作品' : '小页面';
    $link = '/profile?tab=submissions&status=draft';

    if ($sub['status'] === 'approved') {
        // 已上架：回收（线上立即消失 + 作者收到下架通知）
        $res = moderation_trash($pdo, $id, 'P30D', '已被管理员下架回收');
    } elseif ($sub['status'] === 'draft') {
        // 回收站记录：彻底删除并通知投稿人
        $res = moderation_purge($pdo, $id);
        if ($res['ok']) {
            moderation_notify($pdo, $uid, '投稿已被管理员删除', '你被删除/驳回的' . $titleMap . '投稿「' . $sub['title'] . '」已被管理员彻底删除，无法再恢复。', '/profile', 'submission');
        }
    } else {
        // 未上架记录：删除 + 通知
        $res = moderation_remove($pdo, $id);
        if ($res['ok']) {
            moderation_notify($pdo, $uid, $titleMap . '投稿已被删除', '你的投稿「' . $sub['title'] . '」已被管理员删除，如对结果有疑问可重新投稿或联系管理员。', '/profile', 'submission');
        }
    }
    if (!$res['ok']) json_out($res, 404);
    admin_log('delete_submission', json_encode(['id' => $id, 'status' => $sub['status']]));
    json_out($res);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
