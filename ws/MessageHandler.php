<?php
/**
 * MessageHandler - 消息路由处理器
 * 
 * 按 type 字段分发 WebSocket 消息，处理认证、房间操作、心跳等。
 */

require_once __DIR__ . '/../api/mj/config.php';
require_once __DIR__ . '/../api/mj/GameEngine.php';
require_once __DIR__ . '/BotTrigger.php';

class MessageHandler
{
    /** @var RoomManager */
    private RoomManager $roomManager;

    /** @var BotTrigger */
    private BotTrigger $botTrigger;

    public function __construct(RoomManager $roomManager, BotTrigger $botTrigger)
    {
        $this->roomManager = $roomManager;
        $this->botTrigger = $botTrigger;
    }

    /**
     * 入口：处理一条 JSON 消息
     * @param Connection $conn
     * @param array      $msg 已解析的 JSON 消息
     * @return bool 是否成功处理
     */
    public function handle(Connection $conn, array $msg): bool
    {
        // 任何合法消息都刷新活跃时间（心跳保活）
        $conn->touch();

        $type = $msg['type'] ?? '';

        // 首条消息必须是 auth
        if (!$conn->isAuthed() && $type !== 'auth') {
            $conn->send(['type' => 'error', 'code' => 401, 'message' => '请先认证']);
            $conn->close();
            return false;
        }

        switch ($type) {
            case 'auth':
                return $this->handleAuth($conn, $msg);
            case 'join_room':
                return $this->handleJoinRoom($conn, $msg);
            case 'leave_room':
                return $this->handleLeaveRoom($conn, $msg);
            case 'add_bot':
                return $this->handleAddBot($conn, $msg);
            case 'send_invite':
                return $this->handleSendInvite($conn, $msg);
            case 'respond_invite':
                return $this->handleRespondInvite($conn, $msg);
            case 'player_action':
                return $this->handlePlayerAction($conn, $msg);
            case 'start_game':
                return $this->handleStartGame($conn, $msg);
            case 'chat':
                return $this->handleChat($conn, $msg);
            case 'ping':
                return $this->handlePing($conn);
            default:
                $conn->send(['type' => 'error', 'code' => 404, 'message' => '未知消息类型']);
                return false;
        }
    }

    /**
     * 认证：验证 JWT 并绑定 uid
     */
    private function handleAuth(Connection $conn, array $msg): bool
    {
        $token = $msg['token'] ?? '';

        if (empty($token)) {
            $conn->send(['type' => 'auth', 'ok' => false, 'error' => '缺少 token']);
            return false;
        }

        $payload = verifyJWT($token);

        if (!$payload || empty($payload['uid'])) {
            $conn->send(['type' => 'auth', 'ok' => false, 'error' => 'token 无效或已过期']);
            return false;
        }

        $uid = (int)$payload['uid'];
        $conn->auth($uid);

        // 注册到全局在线连接表，支持跨房间私信（如邀请通知）
        $this->roomManager->registerConnection($conn);

        $conn->send(['type' => 'auth', 'ok' => true, 'uid' => $uid]);
        return true;
    }

    /**
     * 加入房间
     */
    private function handleJoinRoom(Connection $conn, array $msg): bool
    {
        $roomId = $msg['room_id'] ?? '';

        if (empty($roomId)) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '缺少 room_id']);
            return false;
        }

        // 如果已在一个房间，先离开
        if ($conn->getRoomId() !== null) {
            $this->roomManager->leaveRoom($conn);
        }

        $roomData = $this->roomManager->joinRoom($roomId, $conn);
        if ($roomData === null) {
            $conn->send(['type' => 'error', 'code' => 404, 'message' => '房间不存在']);
            return false;
        }

        // 发送脱敏后的 state_sync
        $state = $roomData['game_state'] ?: [];
        $players = $roomData['players'];
        $currentUid = $conn->getUid();

        // 恢复/中断的对局：玩家重连进入即接管（恢复→续跑；中断→收敛结束）
        if ($this->roomManager->isRestoredRoom($roomId) || $this->roomManager->isInterruptedRoom($roomId)) {
            $this->resumeRestoredGame($roomId);
            // 接管动作可能直接推进/结算状态，重取最新房态与玩家给加入者
            $state = $this->roomManager->getRoomState($roomId) ?? $state;
            $players = $this->roomManager->getEnrichedPlayers($roomId);
        }

        // 实时房态（接管可能已把房间切到 finished）
        $currentStatus = $this->roomManager->getRoomStatus($roomId) ?? $roomData['status'];

        // 规范化 state，确保核心字段类型符合前后端契约
        $state = normalizeGameState($state);

        // 保留未脱敏副本，供广播时按各玩家视角重新过滤
        $rawState = $state ? json_decode(json_encode($state, JSON_UNESCAPED_UNICODE), true) : [];

        // 过滤手牌：非当前玩家的手牌替换为等长占位数组
        if (!empty($state['hands'])) {
            filterHands($state, $players, $currentUid);
        }

        $conn->send([
            'type'      => 'state_sync',
            'room_id'   => $roomId,
            'players'   => $players,
            'settings'  => $roomData['settings'],
            'status'    => $currentStatus,
            'owner_uid' => $roomData['owner_uid'] ?? null,
            'state'     => $state,
        ]);

        // 重连广播 player_online，首次加入广播 player_joined
        if (!empty($roomData['reconnected'])) {
            $this->roomManager->broadcastToRoom($roomId, [
                'type' => 'player_online',
                'uid'  => $currentUid,
            ], $currentUid);
        } else {
            $this->roomManager->broadcastToRoom($roomId, [
                'type' => 'player_joined',
                'uid'  => $currentUid,
            ], $currentUid);
        }

        // 同步最新房间状态给所有玩家（含新加入者，避免房间页状态不一致）
        $this->roomManager->broadcastStateSync($roomId, $rawState, $players, $currentStatus);

        // 加入后立即检查当前回合是否轮到 AI，触发 BotTrigger 出牌（否则 AI 回合会卡住）
        $this->botTrigger->checkAndTrigger($roomId);

        return true;
    }

    /**
     * 恢复对局（进程重启后首个玩家进入时接管续跑）
     * - 中断房间：收敛为"中断结束"并广播
     * - 恢复房间：取消恢复标记，修正异常回合标记后继续推进
     */
    private function resumeRestoredGame(string $roomId): void
    {
        // 中断房间：不再续跑，直接收敛结束（保留当前局面供回放）
        if ($this->roomManager->isInterruptedRoom($roomId)) {
            $this->roomManager->settleInterruptedRoom($roomId, '对局超时中断');
            return;
        }

        $state = $this->roomManager->getRoomState($roomId);

        // 无状态或已结算：无可续跑内容，直接收敛为 finished 并复位标记
        if (!$state || !empty($state['settled'])) {
            if ($state && !empty($state['settled'])) {
                $this->roomManager->updateRoomStatus($roomId, 'finished');
                $this->roomManager->persistStateNow($roomId);
            }
            $this->roomManager->clearRoomStateFlags($roomId);
            return;
        }

        // 复位"恢复"标记，正式接管本房间
        $this->roomManager->clearRoomStateFlags($roomId);

        $players = $this->roomManager->getPlayers($roomId);

        // 1) activeActions 残留清理：无对应 lastDiscard 的响应动作视为脏数据
        if (!empty($state['activeActions']) && empty($state['lastDiscard'])) {
            $state['activeActions'] = null;
        }
        // 2) 报听后系统指定出牌与手牌校验：若 mustDiscardTile 对应的牌已不在手牌则清除
        if (!empty($state['mustDiscardTile']) && is_array($state['mustDiscardTile'])) {
            $pos = (int)$state['mustDiscardTile']['player'];
            $tile = (int)$state['mustDiscardTile']['tile'];
            $hand = $state['hands'][$pos] ?? [];
            if (!in_array($tile, $hand, true)) {
                unset($state['mustDiscardTile']);
            }
        }
        // 3) 未处于"已摸牌"阶段却残留 lastDrawnTile：清掉避免画布显示陈旧摸牌标记
        if (!empty($state['lastDrawnTile']) && empty($state['turnDrawn'])) {
            $state['lastDrawnTile'] = null;
        }

        // 回写并刷新持久化时间，避免恢复后立刻被超时扫描误判
        $this->roomManager->updateRoomState($roomId, $state);

        // 轮到 AI：立即续跑推进对局
        $this->botTrigger->checkAndTrigger($roomId);
    }

    /**
     * 开始/续局游戏（WS 路径）
     * 仅房主可操作；支持 waiting 首局与 finished 续局。
     */
    private function handleStartGame(Connection $conn, array $msg): bool
    {
        $roomId = $conn->getRoomId();
        if ($roomId === null) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '未在任何房间']);
            return false;
        }

        $uid = $conn->getUid();
        if ($uid === null) {
            $conn->send(['type' => 'error', 'code' => 401, 'message' => '未认证']);
            return false;
        }

        $db = db();
        $stmt = $db->prepare('SELECT * FROM ' . TABLE_ROOMS . ' WHERE id = ?');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room) {
            $conn->send(['type' => 'error', 'code' => 404, 'message' => '房间不存在']);
            return false;
        }
        if ((int)$room['owner_uid'] !== $uid) {
            $conn->send(['type' => 'error', 'code' => 403, 'message' => '只有房主可以开始']);
            return false;
        }
        if ($room['status'] !== 'waiting' && $room['status'] !== 'finished') {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '游戏已开始']);
            return false;
        }

        $players = $this->roomManager->getPlayers($roomId);
        $roomType = (string)($room['room_type'] ?? 'private');
        // 快速匹配房：允许房主 1 人直接开局，服务端自动补 AI；
        // 私人房保持至少 2 人（房主可先「添加人机」凑齐）
        if (count($players) < 2 && $roomType !== 'match') {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '至少需要2名玩家，可添加人机凑齐']);
            return false;
        }

        // 不够4人用 AI 补齐（按空位插入，避免 position 冲突）
        $posStmt = $db->prepare('SELECT `position` FROM ' . TABLE_PLAYERS . ' WHERE room_id = ?');
        $posStmt->execute([$roomId]);
        $takenPos = $posStmt->fetchAll(PDO::FETCH_COLUMN);
        $maxP = (int)($room['max_players'] ?? 4);
        if ($maxP <= 0) $maxP = 4;
        $pos = 0;
        while (count($takenPos) < $maxP && $pos < $maxP) {
            if (!in_array($pos, $takenPos, true)) {
                $botUid = 10000 + $pos;
                $db->prepare('INSERT INTO ' . TABLE_PLAYERS . ' (room_id, uid, position, nickname, is_bot, is_ready) VALUES (?, ?, ?, ?, 1, 1)')
                    ->execute([$roomId, $botUid, $pos, 'AI-' . ['东家', '南家', '西家', '北家'][$pos]]);
                $takenPos[] = $pos;
            }
            $pos++;
        }
        $players = $this->roomManager->getPlayers($roomId);

        $settings = json_decode($room['settings'], true) ?: [];
        $prevState = null;
        if ($room['status'] === 'finished' && !empty($room['state_json'])) {
            $prevState = json_decode($room['state_json'], true);
        }

        $state = GameEngine::initNewGame($players, $settings, $prevState);

        $db->prepare('UPDATE ' . TABLE_ROOMS . " SET status = 'playing', state_json = ?, updated_at = NOW() WHERE id = ?")
            ->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);

        $this->roomManager->setRoomStatus($roomId, 'playing');
        $this->roomManager->updateRoomState($roomId, $state);

        $players = $this->roomManager->getEnrichedPlayers($roomId);
        $this->roomManager->broadcastStateSync($roomId, $state, $players, 'playing');

        // 首局庄家出牌
        $this->botTrigger->checkAndTrigger($roomId);

        return true;
    }

    /**
     * 离开房间
     */
    private function handleLeaveRoom(Connection $conn, array $msg): bool
    {
        if ($conn->getRoomId() === null) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '未在任何房间']);
            return false;
        }

        $roomId = $conn->getRoomId();
        $this->roomManager->leaveRoom($conn);

        $conn->send(['type' => 'leave_room', 'ok' => true, 'room_id' => $roomId]);
        return true;
    }

/**
     * 添加人机（WS 路径）
     * 消息字段: position(可选)
     */
    private function handleAddBot(Connection $conn, array $msg): bool
    {
        $roomId = $conn->getRoomId();
        if ($roomId === null) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '未在任何房间']);
            return false;
        }

        $uid = $conn->getUid();
        $db = db();
        $stmt = $db->prepare('SELECT * FROM ' . TABLE_ROOMS . ' WHERE id = ?');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room) {
            $conn->send(['type' => 'error', 'code' => 404, 'message' => '房间不存在']);
            return false;
        }
        if ((int)$room['owner_uid'] !== $uid) {
            $conn->send(['type' => 'error', 'code' => 403, 'message' => '只有房主可以添加人机']);
            return false;
        }
        if ($room['status'] !== 'waiting') {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '游戏已开始']);
            return false;
        }

        $maxPlayers = (int)($room['max_players'] ?? 4);
        if ($maxPlayers <= 0) $maxPlayers = 4;

        $position = isset($msg['position']) ? (int)$msg['position'] : -1;
        $takenStmt = $db->prepare('SELECT `position` FROM ' . TABLE_PLAYERS . ' WHERE room_id = ?');
        $takenStmt->execute([$roomId]);
        $taken = $takenStmt->fetchAll(PDO::FETCH_COLUMN);

        if ($position >= 0) {
            if ($position >= $maxPlayers) {
                $conn->send(['type' => 'error', 'code' => 400, 'message' => '无效座位']);
                return false;
            }
            if (in_array($position, $taken, true)) {
                $conn->send(['type' => 'error', 'code' => 400, 'message' => '该座位已有人']);
                return false;
            }
        } else {
            $position = -1;
            for ($i = 0; $i < $maxPlayers; $i++) {
                if (!in_array($i, $taken, true)) {
                    $position = $i;
                    break;
                }
            }
            if ($position < 0) {
                $conn->send(['type' => 'error', 'code' => 400, 'message' => '房间已满']);
                return false;
            }
        }

        $windNames = ['东家', '南家', '西家', '北家'];
        $nickname = 'AI-' . ($windNames[$position] ?? '');
        $botUid = -(1000 + $position);

        try {
            $db->prepare('INSERT INTO ' . TABLE_PLAYERS . ' (room_id, uid, `position`, nickname, is_bot, is_ready) VALUES (?, ?, ?, ?, 1, 1)')
                ->execute([$roomId, $botUid, $position, $nickname]);
        } catch (PDOException $e) {
            $conn->send(['type' => 'error', 'code' => 500, 'message' => '添加人机失败：' . $e->getMessage()]);
            return false;
        }

        $db->prepare('UPDATE ' . TABLE_ROOMS . ' SET player_count = player_count + 1 WHERE id = ?')
            ->execute([$roomId]);

        $conn->send(['type' => 'add_bot', 'ok' => true, 'position' => $position, 'nickname' => $nickname]);

        // 广播最新房间状态
        $this->roomManager->refreshPlayerCache($roomId);
        $players = $this->roomManager->getEnrichedPlayers($roomId);
        $state = $this->roomManager->getRoomState($roomId) ?? [];
        $this->roomManager->broadcastStateSync($roomId, $state, $players, 'waiting');
        return true;
    }

    /**
     * 发送好友邀请（WS 路径）
     * 消息字段: invitee_uid
     */
    private function handleSendInvite(Connection $conn, array $msg): bool
    {
        $uid = $conn->getUid();
        if ($uid === null) {
            $conn->send(['type' => 'send_invite', 'ok' => false, 'error' => '未认证']);
            return false;
        }

        $roomId = $conn->getRoomId();
        if ($roomId === null) {
            $conn->send(['type' => 'send_invite', 'ok' => false, 'error' => '未在任何房间']);
            return false;
        }

        $inviteeUid = (int)($msg['invitee_uid'] ?? 0);
        if ($inviteeUid <= 0 || $inviteeUid === $uid) {
            $conn->send(['type' => 'send_invite', 'ok' => false, 'error' => '无效的好友']);
            return false;
        }

        $db = db();

        // 确保邀请表存在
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

        // 验证房间存在且未开始
        $room = $db->prepare('SELECT id FROM ' . TABLE_ROOMS . ' WHERE id = ? AND status = \'waiting\'');
        $room->execute([$roomId]);
        if (!$room->fetch()) {
            $conn->send(['type' => 'send_invite', 'ok' => false, 'error' => '房间不存在或已开始游戏']);
            return false;
        }

        // 清除旧的 pending 邀请
        $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'expired'
            WHERE inviter_uid = ? AND invitee_uid = ? AND room_id = ? AND status = 'pending'")
            ->execute([$uid, $inviteeUid, $roomId]);

        // 创建邀请（60 秒过期）
        $db->prepare("INSERT INTO " . TABLE_INVITES . " (inviter_uid, invitee_uid, room_id, expires_at)
            VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 60 SECOND))")
            ->execute([$uid, $inviteeUid, $roomId]);

        $inviteId = (int)$db->lastInsertId();

        // 查询邀请者昵称
        $inviterStmt = $db->prepare('SELECT nickname FROM ' . TABLE_USERS . ' WHERE id = ?');
        $inviterStmt->execute([$uid]);
        $inviterRow = $inviterStmt->fetch();
        $inviterNickname = $inviterRow['nickname'] ?? '玩家';

        $conn->send(['type' => 'send_invite', 'ok' => true, 'invite_id' => $inviteId, 'message' => '邀请已发送']);

        // 如果好友在线，实时推送邀请通知
        $remaining = 60;
        $this->roomManager->sendToUser($inviteeUid, [
            'type'              => 'invite_notify',
            'invite_id'         => $inviteId,
            'inviter_uid'       => $uid,
            'inviter_nickname'  => $inviterNickname,
            'room_id'           => $roomId,
            'remaining_seconds' => $remaining,
        ]);

        return true;
    }

    /**
     * 响应好友邀请（WS 路径）
     * 消息字段: invite_id, response(accept|reject), reason(可选)
     */
    private function handleRespondInvite(Connection $conn, array $msg): bool
    {
        $uid = $conn->getUid();
        $inviteId = (int)($msg['invite_id'] ?? 0);

        if ($uid === null) {
            $conn->send(['type' => 'respond_invite', 'ok' => false, 'invite_id' => $inviteId, 'error' => '未认证']);
            return false;
        }

        $response = $msg['response'] ?? '';
        $reason = trim($msg['reason'] ?? '');

        if (!in_array($response, ['accept', 'reject'], true)) {
            $conn->send(['type' => 'respond_invite', 'ok' => false, 'invite_id' => $inviteId, 'error' => '无效响应']);
            return false;
        }

        $db = db();
        $invite = $db->prepare('SELECT * FROM ' . TABLE_INVITES . ' WHERE id = ? AND invitee_uid = ? AND status = \'pending\'');
        $invite->execute([$inviteId, $uid]);
        $invite = $invite->fetch();

        if (!$invite) {
            $conn->send(['type' => 'respond_invite', 'ok' => false, 'invite_id' => $inviteId, 'error' => '邀请不存在或已过期']);
            return false;
        }

        if (strtotime($invite['expires_at']) < time()) {
            $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'expired' WHERE id = ?")
                ->execute([$inviteId]);
            $conn->send(['type' => 'respond_invite', 'ok' => false, 'invite_id' => $inviteId, 'error' => '邀请已过期']);
            return false;
        }

        $inviterUid = (int)$invite['inviter_uid'];
        $roomId = $invite['room_id'];

        // 查询被邀请者昵称
        $inviteeStmt = $db->prepare('SELECT nickname FROM ' . TABLE_USERS . ' WHERE id = ?');
        $inviteeStmt->execute([$uid]);
        $inviteeRow = $inviteeStmt->fetch();
        $inviteeNickname = $inviteeRow['nickname'] ?? '玩家';

        if ($response === 'accept') {
            $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'accepted' WHERE id = ?")
                ->execute([$inviteId]);
        } else {
            $db->prepare("UPDATE " . TABLE_INVITES . " SET status = 'rejected', reject_reason = ? WHERE id = ?")
                ->execute([$reason ?: '拒绝邀请', $inviteId]);
        }

        $conn->send([
            'type'      => 'respond_invite',
            'ok'        => true,
            'invite_id' => $inviteId,
            'response'  => $response,
            'room_id'   => $roomId,
        ]);

        // 实时推送回应给邀请者
        $this->roomManager->sendToUser($inviterUid, [
            'type'               => 'invite_response',
            'invite_id'          => $inviteId,
            'invitee_uid'        => $uid,
            'invitee_nickname'   => $inviteeNickname,
            'response'           => $response,
            'reject_reason'      => $reason ?: '',
        ]);

        return true;
    }

    /**
     * 玩家游戏操作：draw / discard / peng / gang / hu / pass
     * 消息字段: action, tile(可选)
     * 处理逻辑与 HTTP 端 gameAction.php 对齐，完成后按玩家视角广播脱敏 state_sync。
     */
    private function handlePlayerAction(Connection $conn, array $msg): bool
    {
        $roomId = $conn->getRoomId();
        if ($roomId === null) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '未在任何房间']);
            return false;
        }

        $uid = $conn->getUid();
        if ($uid === null) {
            $conn->send(['type' => 'error', 'code' => 401, 'message' => '未认证']);
            return false;
        }

        $action = $msg['action'] ?? '';
        $tile = (int)($msg['tile'] ?? 0);

        $db = db();

        $stmt = $db->prepare('SELECT * FROM ' . TABLE_ROOMS . ' WHERE id = ?');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room || $room['status'] !== 'playing') {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '游戏未在进行中']);
            return false;
        }

        $players = $this->roomManager->getPlayers($roomId);

        $myPos = -1;
        foreach ($players as $p) {
            if ((int)$p['uid'] === $uid) { $myPos = (int)$p['position']; break; }
        }
        if ($myPos === -1) {
            $conn->send(['type' => 'error', 'code' => 403, 'message' => '不在房间']);
            return false;
        }

        $state = $this->roomManager->getRoomState($roomId);
        if ($state === null) {
            $state = $room['state_json'] ? json_decode($room['state_json'], true) : [];
        }

        $engine = new GameEngine($state);
        $err = null;
        $gameOver = false;

        switch ($action) {
            case 'draw':
                if ($state['currentPlayer'] !== $myPos) { $err = '还没到你'; break; }

                // 报听后已锁定手牌，不能主动摸牌替换（摸牌动作由系统代为完成）
                if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
                    $err = '报听后请等待系统自动摸打';
                    break;
                }

                // 牌墙已空：触发荒庄结算（B1）
                if ($engine->settleIfExhausted($players)) {
                    $settlement = $state['settlement'];
                    $gameOver = true;

                    $db->prepare("INSERT INTO " . TABLE_GAMES . " (room_id, winner_uid, winner_name, fan_type, fan_multiplier, chicken_count, chicken_multiplier, golden_chicken, full_house, is_self_draw, score_details) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                        ->execute([
                            $roomId, 0, '荒庄', '荒庄', 0,
                            0, 0.0,
                            $settlement['dealerContinue'] ? 1 : 0, 0,
                            0, json_encode($settlement, JSON_UNESCAPED_UNICODE)
                        ]);

                    foreach ($settlement['scores'] as $pos => $score) {
                        $score = (int)$score;
                        if ($score === 0) continue;
                        $targetUid = $this->roomManager->getUidByIndex($roomId, $pos);
                        if ($targetUid === null) continue;
                        $db->prepare("INSERT INTO " . TABLE_USERS . " (uid, beans) VALUES (?, ?) ON DUPLICATE KEY UPDATE beans = beans + ?")
                            ->execute([$targetUid, $score, $score]);
                    }

                    $this->roomManager->updateRoomStatus($roomId, 'finished');
                    break;
                }

                $drawnTile = (int)$state['deck'][$state['drawIndex']];
                $state['hands'][$myPos][] = $drawnTile;
                $state['drawIndex']++;
                sort($state['hands'][$myPos]);
                $state['lastDrawnTile'] = ['player' => $myPos, 'tile' => $drawnTile];
                $state['turnCount']++;
                $state['turnDrawn'] = true; // 标记本回合已摸牌

                // 报听后摸到非胡牌必须打出
                if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
                    $tingTiles = $state['tingTiles'][$myPos] ?? [];
                    if (in_array($drawnTile, $tingTiles, true)) {
                        $state['canSelfDrawHu'] = ['player' => $myPos, 'tile' => $drawnTile];
                    } else {
                        $state['mustDiscardTile'] = ['player' => $myPos, 'tile' => $drawnTile];
                    }
                    break;
                }

                // 自摸胡检测
                $fullHand = $state['hands'][$myPos];
                foreach ($state['melds'][$myPos] as $m) {
                    $fullHand = array_merge($fullHand, $m['tiles']);
                }
                if ($engine->canHu($fullHand)) {
                    $state['canSelfDrawHu'] = ['player' => $myPos, 'tile' => $drawnTile];
                }
                break;

            case 'discard':
                if ($state['currentPlayer'] !== $myPos) { $err = '还没到你'; break; }
                if (!in_array($tile, $state['hands'][$myPos], true)) { $err = '手牌中没有此牌'; break; }

                // 报听后只能打系统指定的摸到的牌
                $mustDiscard = $state['mustDiscardTile'] ?? null;
                if ($mustDiscard && $mustDiscard['player'] === $myPos && $tile !== $mustDiscard['tile']) {
                    $err = '报听后只能打出刚摸到的牌';
                    break;
                }

                // 出牌视为放弃本回合自摸机会
                if (!empty($state['canSelfDrawHu']) && $state['canSelfDrawHu']['player'] === $myPos) {
                    unset($state['canSelfDrawHu']);
                }

                $idx = array_search($tile, $state['hands'][$myPos], true);
                array_splice($state['hands'][$myPos], $idx, 1);
                $state['discards'][$myPos][] = $tile;
                $state['lastDiscard'] = ['tile' => $tile, 'player' => $myPos];
                $state['lastDrawnTile'] = null;
                unset($state['mustDiscardTile']);

                // 仅杠后立即出牌保留 lastGang（热炮），否则清除
                $lastGang = $state['lastGang'] ?? null;
                if (!$lastGang || (int)$lastGang['player'] !== $myPos) {
                    $state['lastGang'] = null;
                }

                $fixedChickens = [301, 208];
                if (!$state['firstDiscardTracked'][$myPos] && in_array($tile, $fixedChickens, true)) {
                    $state['firstDiscardTracked'][$myPos] = true;
                    $state['rushChickens'][$myPos][] = $tile;
                }

                $state['activeActions'] = $engine->checkActions($myPos, $players);
                $state['turnDrawn'] = false; // 出牌后轮到下一玩家摸牌
                break;

            case 'peng':
                $last = $state['lastDiscard'];
                if (!$last || $last['player'] === $myPos) { $err = '无法碰'; break; }
                if ($tile !== $last['tile']) { $err = '碰的牌不匹配'; break; }
                $same = array_filter($state['hands'][$myPos], fn($t) => $t === $tile);
                if (count($same) < 2) { $err = '手牌不足两张'; break; }
                $removed = 0;
                for ($i = count($state['hands'][$myPos]) - 1; $i >= 0 && $removed < 2; $i--) {
                    if ($state['hands'][$myPos][$i] === $tile) {
                        array_splice($state['hands'][$myPos], $i, 1);
                        $removed++;
                    }
                }
                $state['melds'][$myPos][] = ['type' => 'pong', 'tiles' => [$tile, $tile, $tile], 'from' => $last['player']];
                $state['lastDiscard'] = null;
                $state['lastDrawnTile'] = null;
                $state['currentPlayer'] = $myPos;
                $state['activeActions'] = null;
                $state['turnDrawn'] = true; // 碰后直接进入出牌阶段
                break;

            case 'gang':
                $last = $state['lastDiscard'];
                if (!$last || $last['player'] === $myPos) { $err = '无法杠'; break; }
                if ($tile !== $last['tile']) { $err = '杠的牌不匹配'; break; }
                $same = array_filter($state['hands'][$myPos], fn($t) => $t === $tile);
                if (count($same) < 3) { $err = '手牌不足三张'; break; }
                $removed = 0;
                for ($i = count($state['hands'][$myPos]) - 1; $i >= 0 && $removed < 3; $i--) {
                    if ($state['hands'][$myPos][$i] === $tile) {
                        array_splice($state['hands'][$myPos], $i, 1);
                        $removed++;
                    }
                }
                $state['melds'][$myPos][] = ['type' => 'gang', 'tiles' => [$tile, $tile, $tile, $tile], 'from' => (int)$last['player']];
                $state['lastDiscard'] = null;
                $state['currentPlayer'] = $myPos;
                $state['activeActions'] = null;
                $state['lastGang'] = ['player' => $myPos, 'tile' => $tile, 'type' => 'ming'];

                // 记录杠牌鸡
                $engine->recordGangChicken($myPos, $tile);

                if ($state['drawIndex'] < count($state['deck'])) {
                    $replacementTile = (int)$state['deck'][$state['drawIndex']];
                    $state['hands'][$myPos][] = $replacementTile;
                    $state['drawIndex']++;
                    sort($state['hands'][$myPos]);
                    $state['lastDrawnTile'] = ['player' => $myPos, 'tile' => $replacementTile];
                }
                $state['turnDrawn'] = true; // 杠后补牌，进入出牌阶段
                break;

            case 'bugang':
                if ($state['currentPlayer'] !== $myPos) { $err = '还没到你'; break; }
                if (empty($state['turnDrawn'])) { $err = '请先摸牌'; break; }
                if (!in_array($tile, $state['hands'][$myPos], true)) { $err = '手牌中没有此牌'; break; }

                // 报听后不能补杠
                if (in_array($myPos, $state['tingPlayers'] ?? [], true)) {
                    $err = '报听后不能杠牌';
                    break;
                }

                // 查找已有的碰副露
                $pongIdx = -1;
                foreach (($state['melds'][$myPos] ?? []) as $idx => $m) {
                    if (($m['type'] ?? '') === 'pong' && count($m['tiles'] ?? []) === 3 && $m['tiles'][0] === $tile) {
                        $pongIdx = $idx;
                        break;
                    }
                }
                if ($pongIdx < 0) { $err = '没有该牌的碰副露，无法补杠'; break; }

                // 移除手牌中一张
                $hand = &$state['hands'][$myPos];
                for ($i = count($hand) - 1; $i >= 0; $i--) {
                    if ($hand[$i] === $tile) { array_splice($hand, $i, 1); break; }
                }

                // 升级副露为杠
                $state['melds'][$myPos][$pongIdx] = ['type' => 'gang', 'tiles' => [$tile, $tile, $tile, $tile], 'from' => ($state['melds'][$myPos][$pongIdx]['from'] ?? null)];
                $state['lastDiscard'] = null;
                $state['lastGang'] = ['player' => $myPos, 'tile' => $tile, 'type' => 'bugang'];
                $state['currentPlayer'] = $myPos;

                // 记录杠牌鸡
                $engine->recordGangChicken($myPos, $tile);

                // 补杠后从牌墙末尾补牌
                if ($state['drawIndex'] < count($state['deck'])) {
                    $replacementTile = (int)$state['deck'][$state['drawIndex']];
                    $state['hands'][$myPos][] = $replacementTile;
                    $state['drawIndex']++;
                    sort($state['hands'][$myPos]);
                    $state['lastDrawnTile'] = ['player' => $myPos, 'tile' => $replacementTile];
                }
                $state['turnDrawn'] = true;

                // 抢杠胡检查
                $state['activeActions'] = $engine->checkRobGangActions($myPos, $tile, $players);
                break;

            case 'ting':
                if ($state['currentPlayer'] !== $myPos) { $err = '还没到你'; break; }
                if (in_array($myPos, $state['tingPlayers'] ?? [], true)) { $err = '已经报听'; break; }
                if (!$engine->isPlayerTing($myPos)) { $err = '当前未听牌，不能报听'; break; }

                $tingTiles = $engine->getTingTiles($myPos);
                if (empty($tingTiles)) { $err = '当前未听牌，不能报听'; break; }

                $state['tingPlayers'][] = $myPos;
                $state['tingTiles'][$myPos] = $tingTiles;
                // 报听后若已摸到非胡牌，必须打出
                $lastDrawn = null;
                if (!empty($state['hands'][$myPos])) {
                    $lastDrawn = $state['hands'][$myPos][count($state['hands'][$myPos]) - 1];
                }
                if ($lastDrawn !== null && !in_array($lastDrawn, $tingTiles, true)) {
                    $state['mustDiscardTile'] = ['player' => $myPos, 'tile' => $lastDrawn];
                }
                break;

            case 'hu':
                $isSelfDraw = false;
                $winningTile = null;
                $isKillTing = false;
                $tingPlayer = null;
                $isHotPao = false;
                $isRobGang = false;
                $hotPaoPlayer = null;
                $robbedPlayer = null;

                if (!empty($state['canSelfDrawHu']) && $state['canSelfDrawHu']['player'] === $myPos) {
                    $isSelfDraw = true;
                    $winningTile = (int)$state['canSelfDrawHu']['tile'];
                    unset($state['canSelfDrawHu']);
                } else {
                    $last = $state['lastDiscard'];
                    $lastGang = $state['lastGang'] ?? null;

                    // 抢杠胡：最后动作是补杠
                    if ($lastGang && ($lastGang['type'] ?? '') === 'bugang') {
                        $isRobGang = true;
                        $robbedPlayer = (int)$lastGang['player'];
                        $winningTile = (int)$lastGang['tile'];
                    } elseif ($last && $lastGang && (int)$lastGang['player'] === (int)$last['player']) {
                        // 热炮：杠后立即出牌被胡
                        $isHotPao = true;
                        $hotPaoPlayer = (int)$last['player'];
                        $winningTile = (int)$last['tile'];
                    } elseif ($last) {
                        $winningTile = (int)$last['tile'];
                    } else {
                        $err = '无法胡牌';
                        break;
                    }

                    // 无豆必须自摸校验（热炮、抢杠胡除外）
                    if (!$isHotPao && !$isRobGang) {
                        $settings = $engine->getSettings();
                        if (!empty($settings['rules']['requireMeldForDiscardHu']) && !$engine->hasMeld($myPos)) {
                            $err = '无豆不能胡点炮';
                            break;
                        }
                    }

                    // 杀报：普通点炮者已报听，按报听番数结算（热炮/抢杠胡不算杀报）
                    if (!$isHotPao && !$isRobGang && $last) {
                        $discarder = (int)$last['player'];
                        if (in_array($discarder, $state['tingPlayers'] ?? [], true)) {
                            $isKillTing = true;
                            $tingPlayer = $discarder;
                        }
                    }
                }

                $state['settled'] = true;
                $state['winner'] = $myPos;
                $state['winningTile'] = $winningTile;
                $state['isSelfDraw'] = $isSelfDraw || $isRobGang;
                $state['activeActions'] = null;
                $state['lastDrawnTile'] = null;

                // 结算计算
                if ($isRobGang && $robbedPlayer !== null) {
                    $settlement = $engine->buildRobGangSettlement($myPos, $robbedPlayer, $winningTile);
                } elseif ($isHotPao && $hotPaoPlayer !== null) {
                    $settlement = $engine->buildHotPaoSettlement($myPos, $hotPaoPlayer, $winningTile);
                } elseif ($isKillTing && $tingPlayer !== null) {
                    $settlement = $engine->buildKillTingSettlement($tingPlayer, $myPos, $winningTile);
                    if ($settlement === null) {
                        // 异常兜底：按正常胡牌结算
                        $settlement = $engine->calculateSettlement($myPos, $winningTile);
                        $isKillTing = false;
                    }
                } else {
                    $settlement = $engine->calculateSettlement($myPos, $winningTile);
                }
                $state['settlement'] = $settlement;

                $db->prepare("INSERT INTO " . TABLE_GAMES . " (room_id, winner_uid, winner_name, fan_type, fan_multiplier, chicken_count, chicken_multiplier, golden_chicken, full_house, is_self_draw, score_details) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([
                        $roomId, $uid, '玩家', $settlement['fanType'], $settlement['fanMultiplier'],
                        $settlement['chickenCount'], $settlement['chickenMultiplierReal'],
                        $settlement['goldenChicken'] ? 1 : 0, $settlement['fullHouseChicken'] ? 1 : 0,
                        $settlement['isSelfDraw'] ? 1 : 0, json_encode($settlement, JSON_UNESCAPED_UNICODE)
                    ]);

                // 按 scoreDeltas 赔付所有玩家
                $scoreDeltas = $settlement['scoreDeltas'] ?? [];
                foreach ($scoreDeltas as $pos => $delta) {
                    $delta = (int)$delta;
                    if ($delta === 0) continue;
                    $targetUid = $this->roomManager->getUidByIndex($roomId, $pos);
                    if ($targetUid === null) continue;
                    $db->prepare("INSERT INTO " . TABLE_USERS . " (uid, beans) VALUES (?, ?) ON DUPLICATE KEY UPDATE beans = beans + ?")
                        ->execute([$targetUid, $delta, $delta]);
                }

                $this->roomManager->updateRoomStatus($roomId, 'finished');
                break;

            case 'pass':
                $state['activeActions'] = null;
                $engine->advanceTurn($players);
                $state['turnDrawn'] = false; // 过牌后下一玩家需摸牌
                break;

            default:
                $err = '未知操作';
        }

        if ($err !== null) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => $err]);
            return false;
        }

        $this->roomManager->updateRoomState($roomId, $state);

        $this->roomManager->broadcastStateSync($roomId, $state, $players, $gameOver ? 'finished' : null);

        // AI 触发器：检查是否有 AI 需要自动行动
        $this->botTrigger->checkAndTrigger($roomId);

        return true;
    }

    /**
     * 房间聊天（占位）
     */
    private function handleChat(Connection $conn, array $msg): bool
    {
        $roomId = $conn->getRoomId();
        if ($roomId === null) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '未在任何房间']);
            return false;
        }

        $text = $msg['text'] ?? '';
        if (empty($text)) return false;

        $uid = $conn->getUid();
        $this->roomManager->broadcastToRoom($roomId, [
            'type' => 'chat',
            'uid'  => $uid,
            'text' => $text,
        ]);
        return true;
    }

    /**
     * 心跳 ping → pong
     */
    private function handlePing(Connection $conn): bool
    {
        $conn->send(['type' => 'pong']);
        return true;
    }
}
