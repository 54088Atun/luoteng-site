<?php
/**
 * api/submissions.php - 用户投稿（作品 / 外链小页面）
 *
 * POST   提交投稿 → 敏感词预检 + AI 自动审核（黄赌毒）→ 立即返回结果
 * GET    我的投稿列表 / 单条详情
 * DELETE 删除未上架投稿（pending / manual / rejected，本人）
 *
 * 审核落库（approved → artworks / extra_pages）在 api/admin/submissions.php
 * 由后台或自动审核触发，公共逻辑见 moderation_lib.php。
 */
require_once __DIR__ . '/moderation_lib.php';

if (empty($_SESSION['user_id'])) {
    json_out(['ok' => false, 'msg' => '请先登录'], 401);
}

$pdo = db();
$uid = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

/* ================= GET 我的投稿 ================= */
if ($method === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, type, title, payload, status, ai_result, review_reason, created_at, reviewed_at FROM submissions WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $uid]);
        $row = $stmt->fetch();
        if (!$row) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);
        $row['payload'] = json_decode((string)$row['payload'], true);
        $row['ai_result'] = $row['ai_result'] ? json_decode($row['ai_result'], true) : null;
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

    $base = 'SELECT id, type, title, payload, status, review_reason, trashed_at, created_at, reviewed_at FROM submissions WHERE ' . implode(' AND ', $conds);
    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM submissions WHERE ' . implode(' AND ', $conds));
    $totalStmt->execute($params);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare($base . ' ORDER BY id DESC LIMIT ' . (int)(($page - 1) * $per) . ', ' . $per);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    foreach ($items as &$r) {
        $pl = json_decode((string)$r['payload'], true) ?: [];
        $r['cover'] = $pl['image_urls'][0] ?? ($pl['icon'] ?? '');
        unset($r['payload']);
    }
    unset($r);

    // 状态统计（个人中心徽标；draft=草稿/回收站合并进 reviewing 侧）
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

/* ================= 动作请求（POST 携带 id/action 或 DELETE）= 删除 / 恢复 / 彻底清除 ================= */
// 注意：必须在「POST 提交投稿」之前分流，否则 purge/restore 会被创建分支拦截（type 校验失败 400 且误耗限流 → 429）
if ($method === 'DELETE' || ($method === 'POST' && ((int)($_GET['id'] ?? ($_POST['id'] ?? 0)) > 0 || !empty($_POST['action']) || !empty($_GET['action'])))) {
    verify_csrf();
    $id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
    $action = $_GET['action'] ?? ($_POST['action'] ?? 'delete');
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);

    $stmt = $pdo->prepare('SELECT status FROM submissions WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);
    $row = $stmt->fetch();
    if (!$row) json_out(['ok' => false, 'msg' => '投稿不存在'], 404);

    // 恢复草稿（回收站 → 待审核，随后进入编辑重投）
    if ($action === 'restore') {
        $res = moderation_restore($pdo, $id);
        json_out($res);
    }

    // 彻底删除（草稿/回收站/被驳回，清理记录与物理文件）
    if ($action === 'purge') {
        if (!in_array($row['status'], ['draft', 'rejected'], true)) {
            json_out(['ok' => false, 'msg' => '仅回收站草稿与被驳回的投稿可彻底删除'], 400);
        }
        $res = moderation_purge($pdo, $id);
        json_out($res);
    }

    // 作者删除（默认路径）：已上架 → 下架并回收（作品从线上消失）；其余 → 回收站草稿
    $res = moderation_trash($pdo, $id, 'P15D');
    if ($res['ok']) {
        $res['msg'] = '已移入回收站草稿，15 天内可恢复重新编辑；超期将自动清除';
    }
    json_out($res);
}

/* ================= POST 提交投稿 ================= */
if ($method === 'POST') {
    verify_csrf();
    ratelimit('user_submit', 20, 3600); // 每 IP 每小时 20 次，防刷
    $data = get_post();
    $type = $data['type'] ?? '';
    if (!in_array($type, ['artwork', 'mini'], true)) {
        json_out(['ok' => false, 'msg' => '投稿类型无效'], 400);
    }

    $payload = [];
    $title = '';
    if ($type === 'artwork') {
        $title = mb_strimwidth(trim((string)($data['title'] ?? '')), 0, 100, '', 'UTF-8');
        if ($title === '') json_out(['ok' => false, 'msg' => '作品标题不能为空'], 400);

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

        // 图片：新上传仅接受本站待审目录 URL（防外链注入）；复用图需来自本人已上架作品，最多 6 张
        $imgs = [];
        foreach ((array)($data['image_urls'] ?? []) as $u) {
            $u = trim((string)$u);
            if (preg_match('#^/uploads/images/sub_[A-Za-z0-9_]+\.(jpg|jpeg|png|gif|webp)$#i', $u) && count($imgs) < 6) {
                $imgs[] = $u;
            }
        }
        $reuseUrls = [];
        if ($imgs === []) {
            // 编辑重投场景：可沿用「本人已上架作品」或「本人历史稿件（含回收站草稿）」中曾使用的图片
            $owned = [];
            $stmtA = $pdo->prepare("SELECT image_url FROM artwork_images ai JOIN artworks a ON a.id = ai.artwork_id
                                     WHERE a.author_id = ? AND a.status = 'published'");
            $stmtA->execute([$uid]);
            foreach ($stmtA->fetchAll(PDO::FETCH_COLUMN) as $u) {
                $owned[(string)$u] = true;
            }
            // 本人历史稿件中记录的图片（draft/rejected 等，含曾上架后回写的 u_ 路径）
            $stmtB = $pdo->prepare("SELECT payload FROM submissions WHERE user_id = ? AND type = 'artwork' ORDER BY id DESC LIMIT 100");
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

        // 附件 zip（可选）：本站待审 subz_ 或本人此前上架的 ufile_ 附件均可继续引用
        $fileUrl = trim((string)($data['file_url'] ?? ''));
        if ($fileUrl !== '') {
            if (!preg_match('#^/uploads/files/(?:subz_|ufile_)[A-Za-z0-9_]+\.zip$#', $fileUrl)) {
                json_out(['ok' => false, 'msg' => '附件仅支持本站上传的 zip 压缩包'], 400);
            }
            $physFile = __DIR__ . '/../uploads/files/' . basename($fileUrl);
            if (!is_file($physFile)) {
                json_out(['ok' => false, 'msg' => '附件文件不存在，请重新上传'], 400);
            }
            $payload['file_url'] = $fileUrl;
        }
    } else {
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
        // 图标若是投稿/已上架上传图（sub_ 或 u_ 前缀且文件存在），允许；否则视为 emoji/文字并限长
        if (preg_match('#^/uploads/images/(?:sub_|u_)[A-Za-z0-9_]+\.(jpg|jpeg|png|gif|webp)$#i', $icon)) {
            $iconPath = __DIR__ . '/../uploads/images/' . basename($icon);
            if (!is_file($iconPath)) {
                json_out(['ok' => false, 'msg' => '图标文件不存在，请重新上传'], 400);
            }
        } elseif (!preg_match('/^https?:\/\//i', $icon)) {
            $icon = mb_substr($icon, 0, 8, 'UTF-8'); // 纯文字/emoji 限制长度
        } else {
            json_out(['ok' => false, 'msg' => '图标请使用上传或 emoji 形式'], 400);
        }

        $title = $name;
        $payload = [
            'name' => $name,
            'description' => mb_strimwidth(trim((string)($data['description'] ?? '')), 0, 120, '', 'UTF-8'),
            'url' => $url,
            'icon' => $icon,
        ];
    }

    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($payloadJson === false) {
        json_out(['ok' => false, 'msg' => '投稿内容格式错误'], 400);
    }

    $pdo->prepare('INSERT INTO submissions (user_id, type, title, payload, status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $type, $title, $payloadJson, 'pending']);
    $subId = (int)$pdo->lastInsertId();

    // 自动审核（敏感词 → AI）并回写
    $result = moderation_auto_review($pdo, $subId);

    // 自动判定通过（仅纯文本可走到）→ 立即落库上架（artwork 含图必转 manual，不会走到）
    if ($result['status'] === 'approved') {
        $ap = moderation_approve($pdo, $subId, (int)$_SESSION['user_id']);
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
