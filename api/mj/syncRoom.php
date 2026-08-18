<?php
/**
 * 房间轮询同步
 * GET /api/mj/syncRoom.php?room_id=XXXXXX
 * 前端每 1.5s 轮询
 */
require_once __DIR__ . '/config.php';
$uid = auth();

$roomId = $_GET['room_id'] ?? '';

$db = db();

$room = $db->prepare("SELECT * FROM " . TABLE_ROOMS . " WHERE id = ?");
$room->execute([$roomId]);
$room = $room->fetch();

if (!$room) json(['ok' => false, 'error' => '房间不存在']);

// 获取玩家列表
$players = $db->prepare("SELECT * FROM " . TABLE_PLAYERS . " WHERE room_id = ? ORDER BY position");
$players->execute([$roomId]);
$players = $players->fetchAll();

// 获取用户昵称/头像/在线状态
$playerList = [];
foreach ($players as $p) {
    if ($p['is_bot']) {
        $nickname = 'AI-' . ['东家','南家','西家','北家'][$p['position']];
        $avatar = '';
        $isOnline = true; // AI默认为在线
        $friendStatus = 'none';
    } else {
        $userStmt = $db->prepare("SELECT nickname, avatar, last_active FROM users WHERE id = ?");
        $userStmt->execute([$p['uid']]);
        $userRow = $userStmt->fetch();
        $nickname = ($userRow && $userRow['nickname']) ? $userRow['nickname'] : '玩家';
        $rawAvatar = ($userRow && !empty($userRow['avatar'])) ? $userRow['avatar'] : '';
        // 归一化头像路径为绝对路径（/开头），防止相对路径拼接导致404
        $avatar = '';
        if ($rawAvatar) {
            if (strpos($rawAvatar, 'http') === 0 || strpos($rawAvatar, '/') === 0) {
                $avatar = $rawAvatar;
            } else {
                $avatar = '/' . $rawAvatar;
            }
        }
        $lastActive = ($userRow && $userRow['last_active']) ? $userRow['last_active'] : null;

        // 在线判定（5分钟内活跃）
        $isOnline = $lastActive ? (time() - strtotime($lastActive) <= 300) : false;

        // 好友关系
        if ((int)$p['uid'] === $uid) {
            $friendStatus = 'self';
        } else {
            $rel = $db->prepare(
                "SELECT uid, status FROM game_mj_friends
                 WHERE (uid = ? AND friend_uid = ?) OR (uid = ? AND friend_uid = ?)"
            );
            $rel->execute([$uid, $p['uid'], $p['uid'], $uid]);
            $row = $rel->fetch();
            if ($row) {
                if ($row['status'] === 'accepted') $friendStatus = 'friend';
                elseif ($row['status'] === 'pending') {
                    $friendStatus = ((int)$row['uid'] === $uid) ? 'pending_sent' : 'pending_received';
                } else $friendStatus = 'none';
            } else {
                $friendStatus = 'none';
            }
        }
    }
    $playerList[] = [
        'uid' => (int)$p['uid'],
        'position' => (int)$p['position'],
        'nickname' => $nickname,
        'avatar' => $avatar,
        'is_bot' => (bool)$p['is_bot'],
        'is_ready' => (bool)$p['is_ready'],
        'is_online' => $isOnline,
        'friend_status' => $friendStatus,
    ];
}

// P1a: 过滤 state_json 手牌，仅当前玩家看到自己手牌
$stateJson = json_decode($room['state_json'], true);
if ($stateJson && isset($stateJson['hands'])) {
    filterHands($stateJson, $players, $uid);
    $room['state_json'] = json_encode($stateJson, JSON_UNESCAPED_UNICODE);
}

json([
    'ok' => true,
    'room' => [
        'id' => $room['id'],
        'game_type' => $room['game_type'],
        'status' => $room['status'],
        'room_type' => $room['room_type'],
        'owner_uid' => (int)$room['owner_uid'],
        'player_count' => (int)$room['player_count'],
        'max_players' => (int)$room['max_players'],
        'settings' => json_decode($room['settings'], true) ?: [],
        'state_json' => $room['state_json']
    ],
    'players' => $playerList,
    'you' => ['uid' => $uid]
]);
