<?php
/**
 * 好友系统 API
 * GET  /api/mj/friends.php                        — 好友列表 + 待处理请求
 * POST /api/mj/friends.php action=search&nickname=xxx — 搜索用户
 * POST /api/mj/friends.php action=request&target_uid=N  — 发送好友申请
 * POST /api/mj/friends.php action=accept&requester_uid=N — 接受申请
 * POST /api/mj/friends.php action=reject&requester_uid=N — 拒绝申请
 * POST /api/mj/friends.php action=remove&friend_uid=N    — 删除好友
 */
require_once __DIR__ . '/config.php';
$uid = auth();
$db = db();

define('TABLE_FRIENDS', 'game_mj_friends');
define('TABLE_SITE_USERS', 'users');

// 更新当前用户最后活跃时间
$db->prepare("UPDATE " . TABLE_SITE_USERS . " SET last_active = NOW() WHERE id = ?")->execute([$uid]);

// 辅助函数：判断在线状态（5分钟内活跃视为在线）
function isOnline($lastActive) {
    if (!$lastActive) return false;
    return (time() - strtotime($lastActive)) <= 300;
}

// 自动建表
$db->exec("CREATE TABLE IF NOT EXISTS " . TABLE_FRIENDS . " (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uid INT NOT NULL,
    friend_uid INT NOT NULL,
    status ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY idx_pair (uid, friend_uid),
    INDEX idx_friend_uid (friend_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ---- GET：好友列表 + 待处理请求 ----
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // 已接受的好友（双向查询，统一返回 friend_id）
    $stmt = $db->prepare(
        "SELECT f.friend_uid AS friend_id, u.nickname, u.last_active, f.created_at
         FROM " . TABLE_FRIENDS . " f
         JOIN " . TABLE_SITE_USERS . " u ON u.id = f.friend_uid
         WHERE f.uid = ? AND f.status = 'accepted'
         UNION
         SELECT f.uid AS friend_id, u.nickname, u.last_active, f.created_at
         FROM " . TABLE_FRIENDS . " f
         JOIN " . TABLE_SITE_USERS . " u ON u.id = f.uid
         WHERE f.friend_uid = ? AND f.status = 'accepted'
         ORDER BY nickname"
    );
    $stmt->execute([$uid, $uid]);
    $friends = $stmt->fetchAll();

    // 为每个好友计算在线状态
    foreach ($friends as &$f) {
        $f['is_online'] = isOnline($f['last_active'] ?? null);
    }
    unset($f);

    // 我发出的待处理请求
    $stmt2 = $db->prepare(
        "SELECT f.friend_uid AS target_uid, u.nickname, f.created_at
         FROM " . TABLE_FRIENDS . " f
         JOIN " . TABLE_SITE_USERS . " u ON u.id = f.friend_uid
         WHERE f.uid = ? AND f.status = 'pending'
         ORDER BY f.created_at DESC"
    );
    $stmt2->execute([$uid]);
    $outgoing = $stmt2->fetchAll();

    // 发给我的待处理请求
    $stmt3 = $db->prepare(
        "SELECT f.uid AS requester_uid, u.nickname, f.created_at
         FROM " . TABLE_FRIENDS . " f
         JOIN " . TABLE_SITE_USERS . " u ON u.id = f.uid
         WHERE f.friend_uid = ? AND f.status = 'pending'
         ORDER BY f.created_at DESC"
    );
    $stmt3->execute([$uid]);
    $incoming = $stmt3->fetchAll();

    json([
        'ok'        => true,
        'friends'   => $friends,
        'outgoing'  => $outgoing,
        'incoming'  => $incoming,
    ]);
    exit;
}

// ---- POST ----
$action = post('action', '');

// ---- 搜索用户 ----
if ($action === 'search') {
    $nickname = trim(post('nickname', ''));
    if (mb_strlen($nickname) < 1) {
        json(['ok' => false, 'error' => '请输入昵称']);
    }

    // 排除自己
    $stmt = $db->prepare(
        "SELECT id, nickname FROM " . TABLE_SITE_USERS .
        " WHERE nickname LIKE ? AND id != ? LIMIT 20"
    );
    $stmt->execute(['%' . $nickname . '%', $uid]);
    $results = $stmt->fetchAll();

    // 标记是否已经是好友 / 已有待处理关系
    foreach ($results as &$r) {
        $rel = $db->prepare(
            "SELECT status FROM " . TABLE_FRIENDS .
            " WHERE (uid = ? AND friend_uid = ?) OR (uid = ? AND friend_uid = ?)"
        );
        $rel->execute([$uid, $r['id'], $r['id'], $uid]);
        $row = $rel->fetch();
        $r['relation'] = $row ? $row['status'] : 'none'; // none / pending / accepted / rejected
    }

    json(['ok' => true, 'results' => $results]);
    exit;
}

// ---- 发送好友申请 ----
if ($action === 'request') {
    $targetUid = (int)post('target_uid', 0);
    if ($targetUid <= 0 || $targetUid === $uid) {
        json(['ok' => false, 'error' => '无效目标']);
    }

    // 检查是否已有关系
    $check = $db->prepare(
        "SELECT id, uid, friend_uid, status FROM " . TABLE_FRIENDS .
        " WHERE (uid = ? AND friend_uid = ?) OR (uid = ? AND friend_uid = ?)"
    );
    $check->execute([$uid, $targetUid, $targetUid, $uid]);
    $existing = $check->fetch();

    if ($existing) {
        if ($existing['status'] === 'accepted') {
            json(['ok' => false, 'error' => '已经是好友']);
        }
        if ($existing['status'] === 'pending') {
            if ((int)$existing['uid'] === $uid) {
                json(['ok' => false, 'error' => '已发送过申请']);
            } else {
                // 对方已向我发申请 → 直接接受
                $db->prepare(
                    "UPDATE " . TABLE_FRIENDS . " SET status = 'accepted', updated_at = NOW() WHERE id = ?"
                )->execute([$existing['id']]);
                json(['ok' => true, 'auto_accepted' => true, 'message' => '对方已向你发送申请，已自动成为好友']);
            }
        }
        if ($existing['status'] === 'rejected') {
            // 曾被拒绝，允许重新申请
            $db->prepare("DELETE FROM " . TABLE_FRIENDS . " WHERE id = ?")->execute([$existing['id']]);
        }
    }

    $db->prepare(
        "INSERT INTO " . TABLE_FRIENDS . " (uid, friend_uid, status) VALUES (?, ?, 'pending')"
    )->execute([$uid, $targetUid]);

    json(['ok' => true, 'message' => '好友申请已发送']);
    exit;
}

// ---- 接受申请 ----
if ($action === 'accept') {
    $requesterUid = (int)post('requester_uid', 0);

    $check = $db->prepare(
        "SELECT id FROM " . TABLE_FRIENDS .
        " WHERE uid = ? AND friend_uid = ? AND status = 'pending'"
    );
    $check->execute([$requesterUid, $uid]);
    $row = $check->fetch();

    if (!$row) {
        json(['ok' => false, 'error' => '未找到该申请']);
    }

    $db->prepare(
        "UPDATE " . TABLE_FRIENDS . " SET status = 'accepted', updated_at = NOW() WHERE id = ?"
    )->execute([$row['id']]);

    json(['ok' => true, 'message' => '已添加为好友']);
    exit;
}

// ---- 拒绝申请 ----
if ($action === 'reject') {
    $requesterUid = (int)post('requester_uid', 0);

    $check = $db->prepare(
        "SELECT id FROM " . TABLE_FRIENDS .
        " WHERE uid = ? AND friend_uid = ? AND status = 'pending'"
    );
    $check->execute([$requesterUid, $uid]);
    $row = $check->fetch();

    if (!$row) {
        json(['ok' => false, 'error' => '未找到该申请']);
    }

    $db->prepare(
        "UPDATE " . TABLE_FRIENDS . " SET status = 'rejected', updated_at = NOW() WHERE id = ?"
    )->execute([$row['id']]);

    json(['ok' => true, 'message' => '已拒绝']);
    exit;
}

// ---- 删除好友 ----
if ($action === 'remove') {
    $friendUid = (int)post('friend_uid', 0);

    $stmt = $db->prepare(
        "DELETE FROM " . TABLE_FRIENDS .
        " WHERE ((uid = ? AND friend_uid = ?) OR (uid = ? AND friend_uid = ?)) AND status = 'accepted'"
    );
    $stmt->execute([$uid, $friendUid, $friendUid, $uid]);

    if ($stmt->rowCount() === 0) {
        json(['ok' => false, 'error' => '未找到该好友关系']);
    }

    json(['ok' => true, 'message' => '已删除好友']);
    exit;
}

json(['ok' => false, 'error' => '无效操作']);
