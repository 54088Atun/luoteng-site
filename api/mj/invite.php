<?php
/**
 * 好友邀请 API
 * POST /api/mj/invite.php action=send&invitee_uid=N&room_id=XXXXXX
 *   — 发送邀请（60秒过期）
 * POST /api/mj/invite.php action=respond&invite_id=N&response=accept|reject&reason=...
 *   — 接受或拒绝邀请
 */
require_once __DIR__ . '/config.php';
$uid = auth();
$db = db();

define('TABLE_INVITES', 'game_mj_invites');

// 自动建表
$db->exec("CREATE TABLE IF NOT EXISTS " . TABLE_INVITES . " (
    id INT AUTO_INCREMENT PRIMARY KEY,
    inviter_uid INT NOT NULL,
    invitee_uid INT NOT NULL,
    room_id VARCHAR(10) NOT NULL,
    status ENUM('pending','accepted','rejected','expired') NOT NULL DEFAULT 'pending',
    reject_reason VARCHAR(100) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    INDEX idx_invitee_status (invitee_uid, status),
    INDEX idx_inviter (inviter_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$action = post('action', '');

// ---- 发送邀请 ----
if ($action === 'send') {
    $inviteeUid = (int)post('invitee_uid', 0);
    $roomId = trim(post('room_id', ''));

    if ($inviteeUid <= 0 || $inviteeUid === $uid) {
        json(['ok' => false, 'error' => '无效的好友']);
    }
    if (strlen($roomId) !== 6) {
        json(['ok' => false, 'error' => '无效的房间号']);
    }

    // 验证房间存在
    $room = $db->prepare("SELECT id FROM " . TABLE_ROOMS . " WHERE id = ? AND status = 'waiting'");
    $room->execute([$roomId]);
    if (!$room->fetch()) {
        json(['ok' => false, 'error' => '房间不存在或已开始游戏']);
    }

    // 清除旧的 pending 邀请（同两人之间）
    $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'expired'
        WHERE inviter_uid = ? AND invitee_uid = ? AND room_id = ? AND status = 'pending'")
        ->execute([$uid, $inviteeUid, $roomId]);

    // 创建邀请（60秒过期）
    $db->prepare("INSERT INTO " . TABLE_INVITES . " (inviter_uid, invitee_uid, room_id, expires_at)
        VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 60 SECOND))")
        ->execute([$uid, $inviteeUid, $roomId]);

    json(['ok' => true, 'invite_id' => $db->lastInsertId(), 'message' => '邀请已发送']);
    exit;
}

// ---- 响应邀请 ----
if ($action === 'respond') {
    $inviteId = (int)post('invite_id', 0);
    $response = post('response', ''); // accept / reject
    $reason = trim(post('reason', ''));

    if (!in_array($response, ['accept', 'reject'])) {
        json(['ok' => false, 'error' => '无效响应']);
    }

    $invite = $db->prepare("SELECT * FROM " . TABLE_INVITES . " WHERE id = ? AND invitee_uid = ? AND status = 'pending'");
    $invite->execute([$inviteId, $uid]);
    $invite = $invite->fetch();

    if (!$invite) {
        json(['ok' => false, 'error' => '邀请不存在或已过期']);
    }

    // 检查是否过期
    if (strtotime($invite['expires_at']) < time()) {
        $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'expired' WHERE id = ?")->execute([$inviteId]);
        json(['ok' => false, 'error' => '邀请已过期']);
    }

    if ($response === 'accept') {
        $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'accepted' WHERE id = ?")->execute([$inviteId]);
        json(['ok' => true, 'response' => 'accepted', 'room_id' => $invite['room_id']]);
    } else {
        $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'rejected', reject_reason = ? WHERE id = ?")
            ->execute([$reason ?: '拒绝邀请', $inviteId]);
        json(['ok' => true, 'response' => 'rejected', 'message' => '已拒绝邀请']);
    }
    exit;
}

json(['ok' => false, 'error' => '无效操作']);
