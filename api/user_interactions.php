<?php
/**
 * api/user_interactions.php - 作品/小页面 点赞 & 收藏（统一入口）
 *
 * 点赞沿用 likes 表（多态 target_type: artwork/mini），收藏使用 favorites 表。
 * 兼容旧库：首次调用自动建 favorites 表并将 likes.target_type 扩展支持 mini。
 *
 * 请求：
 *   POST { action: 'like'|'favorite'|'unlike'|'unfavorite', target_type: 'artwork'|'mini', target_id }
 *      target_id: artwork → artworks.id；mini → extra_pages.key
 *   GET  ?action=states&target_type=&target_id[]=… （批量查询我的状态，未登录返回空）
 *
 * 返回：{ ok, liked/favorited: bool, like_count/favorite_count: int }
 */
require_once __DIR__ . '/config.php';

$pdo = db();

// ---- 幂等结构升级 ----
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS favorites (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        target_type ENUM('artwork','mini') NOT NULL COMMENT '收藏目标类型',
        target_id VARCHAR(40) NOT NULL COMMENT 'artwork.id / extra_pages.key',
        user_id INT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fav (target_type, target_id, user_id),
        KEY idx_user (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='用户收藏'");
    // likes.target_type 扩 mini；target_id 兼容字符串 key
    $stmt = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='likes' AND COLUMN_NAME='target_type'");
    $colType = (string)$stmt->fetchColumn();
    if ($colType !== '' && strpos($colType, 'mini') === false) {
        $pdo->exec("ALTER TABLE likes MODIFY COLUMN target_type ENUM('confession','mood','artwork','mini') NOT NULL");
    }
    $stmt = $pdo->query("SELECT DATA_TYPE FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='likes' AND COLUMN_NAME='target_id'");
    if ((string)$stmt->fetchColumn() !== 'varchar') {
        $pdo->exec("ALTER TABLE likes MODIFY COLUMN target_id VARCHAR(40) NOT NULL");
    }
} catch (Throwable $e) {
    error_log('[INTERACTION_SCHEMA] ' . $e->getMessage());
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // 批量查询当前用户对目标的状态（画廊/列表用）
    $type = $_GET['target_type'] ?? '';
    if (!in_array($type, ['artwork', 'mini'], true)) {
        json_out(['ok' => false, 'msg' => 'target_type 无效'], 400);
    }
    $ids = array_values(array_filter(array_map('strval', (array)($_GET['target_id'] ?? []))));
    $ids = array_slice($ids, 0, 100);
    if (empty($ids)) json_out(['ok' => true, 'states' => []]);

    $out = ['ok' => true, 'states' => []];
    if (empty($_SESSION['user_id'])) {
        json_out(data: $out);
    }
    $uid = (int)$_SESSION['user_id'];
    $ph = implode(',', array_fill(0, count($ids), '?'));

    if ($type === 'artwork') {
        $stmt = $pdo->prepare("SELECT target_id FROM likes WHERE target_type='artwork' AND user_id=? AND target_id IN ($ph)");
        $stmt->execute(array_merge([$uid], array_map('intval', $ids)));
    } else {
        $stmt = $pdo->prepare("SELECT target_id FROM likes WHERE target_type='mini' AND user_id=? AND target_id IN ($ph)");
        $stmt->execute(array_merge([$uid], $ids));
    }
    $liked = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    if ($type === 'artwork') {
        $stmt = $pdo->prepare("SELECT target_id FROM favorites WHERE target_type='artwork' AND user_id=? AND target_id IN ($ph)");
        $stmt->execute(array_merge([$uid], array_map('intval', $ids)));
    } else {
        $stmt = $pdo->prepare("SELECT target_id FROM favorites WHERE target_type='mini' AND user_id=? AND target_id IN ($ph)");
        $stmt->execute(array_merge([$uid], $ids));
    }
    $favs = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    foreach ($ids as $id) {
        $out['states'][$id] = [
            'liked'     => in_array((string)$id, $liked, true),
            'favorited' => in_array((string)$id, $favs, true),
        ];
    }
    json_out(data: $out);
}

/* ================= POST 点赞 / 收藏切换 ================= */
if ($method === 'POST') {
    if (empty($_SESSION['user_id'])) {
        json_out(['ok' => false, 'msg' => '请先登录后再操作'], 401);
    }
    verify_csrf();
    ratelimit('interact_u' . (int)$_SESSION['user_id'], 20, 30);

    $data = get_post();
    $action = $data['action'] ?? '';
    $type = $data['target_type'] ?? '';
    $rawId = trim((string)($data['target_id'] ?? ''));

    if (!in_array($type, ['artwork', 'mini'], true) || $rawId === '') {
        json_out(['ok' => false, 'msg' => '参数错误'], 400);
    }
    if (!in_array($action, ['like', 'unlike', 'favorite', 'unfavorite'], true)) {
        json_out(['ok' => false, 'msg' => '操作无效'], 400);
    }

    $uid = (int)$_SESSION['user_id'];
    $isArt = $type === 'artwork';
    $targetId = $isArt ? (int)$rawId : $rawId;
    if ($isArt && $targetId <= 0) json_out(['ok' => false, 'msg' => '参数错误'], 400);

    // 校验目标存在且公开
    if ($isArt) {
        $stmt = $pdo->prepare("SELECT id FROM artworks WHERE id = ? AND status='published'");
        $stmt->execute([$targetId]);
        if (!$stmt->fetch()) json_out(['ok' => false, 'msg' => '作品不存在或已下架'], 404);
    } else {
        if (!preg_match('/^[A-Za-z0-9_]{1,40}$/', $targetId)) {
            json_out(['ok' => false, 'msg' => '目标不存在'], 404);
        }
        $stmt = $pdo->prepare("SELECT `key` FROM extra_pages WHERE `key` = ? AND is_active = 1");
        $stmt->execute([$targetId]);
        if (!$stmt->fetch()) json_out(['ok' => false, 'msg' => '小页面不存在或已下架'], 404);
    }

    $isLikeAction = in_array($action, ['like', 'unlike'], true);
    $table = $isLikeAction ? 'likes' : 'favorites';
    $want = $isLikeAction ? ($action === 'like') : ($action === 'favorite');
    $tid = $isArt ? (string)$targetId : $targetId;

    // 最终状态以落库为准（INSERT IGNORE / DELETE + 唯一索引兜底）
    if ($want) {
        $pdo->prepare("INSERT IGNORE INTO `$table` (target_type, target_id, user_id) VALUES (?, ?, ?)")
            ->execute([$type, $tid, $uid]);
    } else {
        $pdo->prepare("DELETE FROM `$table` WHERE target_type = ? AND target_id = ? AND user_id = ?")
            ->execute([$type, $tid, $uid]);
    }

    $stateKey = $isLikeAction ? 'liked' : 'favorited';
    $countKey = $isLikeAction ? 'like_count' : 'favorite_count';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE target_type = ? AND target_id = ?");
    $stmt->execute([$type, $tid]);
    $count = (int)$stmt->fetchColumn();

    json_out(['ok' => true, $stateKey => $want, $countKey => $count]);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
