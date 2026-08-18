<?php
/**
 * 轮询检查邀请通知
 * GET /api/mj/check_invite.php
 * 返回当前用户的 pending 邀请 + 已发送邀请的状态变化
 */
require_once __DIR__ . '/config.php';
$uid = auth();
$db = db();

// 先清理已过期的
$db->prepare("UPDATE game_mj_invites SET status = 'expired'
    WHERE status = 'pending' AND expires_at < NOW()")->execute();

// 查询 pending 邀请（被邀请方）
$stmt = $db->prepare(
    "SELECT i.id, i.inviter_uid, i.room_id, i.expires_at,
            u.nickname AS inviter_nickname
     FROM game_mj_invites i
     JOIN users u ON u.id = i.inviter_uid
     WHERE i.invitee_uid = ? AND i.status = 'pending'
     ORDER BY i.created_at DESC
     LIMIT 5"
);
$stmt->execute([$uid]);
$invites = $stmt->fetchAll();

// 计算剩余秒数
foreach ($invites as &$inv) {
    $inv['remaining_seconds'] = max(0, strtotime($inv['expires_at']) - time());
}
unset($inv);

// 查询已发送邀请中最近被回应（accepted/rejected）的（邀请方视角，60秒内）
$sentStmt = $db->prepare(
    "SELECT i.id, i.invitee_uid, i.room_id, i.status, i.reject_reason,
            i.created_at, i.expires_at,
            u.nickname AS invitee_nickname
     FROM game_mj_invites i
     JOIN users u ON u.id = i.invitee_uid
     WHERE i.inviter_uid = ? AND i.status IN ('accepted', 'rejected')
       AND i.created_at > DATE_SUB(NOW(), INTERVAL 120 SECOND)
     ORDER BY i.created_at DESC
     LIMIT 10"
);
$sentStmt->execute([$uid]);
$sentInvites = $sentStmt->fetchAll();

json(['ok' => true, 'invites' => $invites, 'sent_invites' => $sentInvites]);
