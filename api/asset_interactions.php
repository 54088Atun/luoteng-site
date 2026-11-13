<?php
/**
 * api/asset_interactions.php —— 素材互动（点赞 / 收藏 / 评论）
 *
 * GET  ?asset_id=1&action=state        点赞/收藏/评论计数 + 当前用户状态
 * GET  ?asset_id=1&action=comments     已审核评论列表
 * GET  ?action=my&type=favorites|likes 我的收藏 / 我的点赞（需登录）
 * POST { action: like|favorite|comment, asset_id, content? }
 *
 * 规则：
 * - 点赞/收藏/评论均要求登录 + 邮箱已验证（写操作门禁与全站一致）
 * - 点赞/收藏为 toggle，唯一索引兜底并发
 * - 评论默认 pending，经后台「素材评论」审核后才在前台展示
 */
require_once __DIR__ . '/config.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];
$uid    = (int)($_SESSION['user_id'] ?? 0);

/** 仅允许对公开状态素材互动 */
function asset_public_exists(PDO $pdo, int $id): bool
{
    $stmt = $pdo->prepare(
        "SELECT id FROM assets WHERE id = ? AND status IN ('license_checked','published') LIMIT 1"
    );
    $stmt->execute([$id]);
    return (bool)$stmt->fetch();
}

function asset_counts(PDO $pdo, int $assetId): array
{
    $out = ['like_count' => 0, 'favorite_count' => 0, 'comment_count' => 0];

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM asset_likes WHERE asset_id = ?');
    $stmt->execute([$assetId]);
    $out['like_count'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM asset_favorites WHERE asset_id = ?');
    $stmt->execute([$assetId]);
    $out['favorite_count'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM asset_comments WHERE asset_id = ? AND status = 'approved'");
    $stmt->execute([$assetId]);
    $out['comment_count'] = (int)$stmt->fetchColumn();

    return $out;
}

function avatar_url(?string $avatar): string
{
    if (!$avatar) return '';
    if (strpos($avatar, '/') === 0 || strpos($avatar, 'http') === 0) return $avatar;
    if (strpos($avatar, '/') !== false) return '/' . $avatar;
    return '/uploads/avatars/' . $avatar;
}

/* ---------------- GET ---------------- */
if ($method === 'GET') {
    $action  = (string)($_GET['action'] ?? 'state');
    $assetId = (int)($_GET['asset_id'] ?? 0);

    if ($action === 'comments') {
        if ($assetId <= 0) json_out(['ok' => false, 'msg' => '缺少素材ID'], 400);
        $stmt = $pdo->prepare(
            "SELECT c.id, c.content, c.created_at, u.nickname, u.avatar
             FROM asset_comments c
             JOIN users u ON u.id = c.user_id
             WHERE c.asset_id = ? AND c.status = 'approved'
             ORDER BY c.created_at DESC
             LIMIT 100"
        );
        $stmt->execute([$assetId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['id']       = (int)$r['id'];
            $r['content']  = h($r['content']);
            $r['nickname'] = h($r['nickname']);
            $r['avatar']   = avatar_url($r['avatar'] ?? null);
        }
        unset($r);
        json_out(['ok' => true, 'comments' => $rows]);
    }

    if ($action === 'my') {
        if ($uid <= 0) json_out(['ok' => false, 'msg' => '请先登录'], 401);
        $type = (string)($_GET['type'] ?? 'favorites');
        $table = $type === 'likes' ? 'asset_likes' : 'asset_favorites';
        $stmt = $pdo->prepare(
            "SELECT a.id, a.title, a.author, a.kind, a.thumb_path, a.original_url, a.mime, a.created_at,
                    s.name AS source_name, l.name AS license_name
             FROM `{$table}` t
             JOIN assets a ON a.id = t.asset_id
             JOIN sources s ON s.id = a.source_id
             JOIN licenses l ON l.code = a.license_code
             WHERE t.user_id = ? AND a.status IN ('license_checked','published')
             ORDER BY t.created_at DESC
             LIMIT 100"
        );
        $stmt->execute([$uid]);
        json_out(['ok' => true, 'list' => $stmt->fetchAll()]);
    }

    // 默认 state
    if ($assetId <= 0) json_out(['ok' => false, 'msg' => '缺少素材ID'], 400);
    $state = asset_counts($pdo, $assetId);
    $state['liked'] = false;
    $state['favorited'] = false;
    if ($uid > 0) {
        $stmt = $pdo->prepare('SELECT id FROM asset_likes WHERE asset_id = ? AND user_id = ?');
        $stmt->execute([$assetId, $uid]);
        $state['liked'] = (bool)$stmt->fetch();

        $stmt = $pdo->prepare('SELECT id FROM asset_favorites WHERE asset_id = ? AND user_id = ?');
        $stmt->execute([$assetId, $uid]);
        $state['favorited'] = (bool)$stmt->fetch();
    }
    json_out(['ok' => true, 'state' => $state]);
}

/* ---------------- POST ---------------- */
if ($method === 'POST') {
    if ($uid <= 0) json_out(['ok' => false, 'msg' => '请先登录'], 401);
    require_verified_email();
    verify_csrf();

    $data    = get_post();
    $action  = (string)($data['action'] ?? '');
    $assetId = (int)($data['asset_id'] ?? 0);

    if ($assetId <= 0 || !asset_public_exists($pdo, $assetId)) {
        json_out(['ok' => false, 'msg' => '素材不存在或未公开'], 404);
    }

    if ($action === 'like' || $action === 'favorite') {
        ratelimit('asset_' . $action . '_u' . $uid, 20, 30);
        $table = $action === 'like' ? 'asset_likes' : 'asset_favorites';

        $stmt = $pdo->prepare("SELECT id FROM `{$table}` WHERE asset_id = ? AND user_id = ?");
        $stmt->execute([$assetId, $uid]);
        $exists = $stmt->fetch();

        if ($exists) {
            $stmt = $pdo->prepare("DELETE FROM `{$table}` WHERE id = ?");
            $stmt->execute([$exists['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT IGNORE INTO `{$table}` (asset_id, user_id) VALUES (?, ?)");
            $stmt->execute([$assetId, $uid]);
        }

        // 以最终落库状态为准
        $stmt = $pdo->prepare("SELECT id FROM `{$table}` WHERE asset_id = ? AND user_id = ?");
        $stmt->execute([$assetId, $uid]);
        $active = (bool)$stmt->fetch();

        $state = asset_counts($pdo, $assetId);
        json_out([
            'ok'    => true,
            'active' => $active,
            'state' => $state,
        ]);
    }

    if ($action === 'comment') {
        ratelimit('asset_comment_u' . $uid, 10, 60);
        $content = trim((string)($data['content'] ?? ''));
        if ($content === '') json_out(['ok' => false, 'msg' => '评论内容不能为空'], 400);
        if (mb_strlen($content, 'UTF-8') > 500) {
            json_out(['ok' => false, 'msg' => '评论最多 500 字'], 400);
        }
        if (sensitive_words($content)) {
            json_out(['ok' => false, 'msg' => '内容包含不当词汇'], 400);
        }

        $stmt = $pdo->prepare("INSERT INTO asset_comments (asset_id, user_id, content) VALUES (?, ?, ?)");
        $stmt->execute([$assetId, $uid, $content]);

        json_out([
            'ok'      => true,
            'id'      => (int)$pdo->lastInsertId(),
            'pending' => true,
            'msg'     => '评论已提交，审核通过后展示',
        ]);
    }

    json_out(['ok' => false, 'msg' => '不支持的操作'], 400);
}

json_out(['ok' => false, 'msg' => '无效请求'], 405);
