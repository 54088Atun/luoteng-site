<?php
/**
 * RoomManager - 房间管理器
 * 
 * 内存维护所有活跃房间状态，负责加入/离开/广播/状态同步。
 * 数据库连接通过 require ../api/mj/config.php 获取 db() 函数。
 */

require_once __DIR__ . '/../api/mj/config.php';
require_once __DIR__ . '/../api/mj/GameEngine.php';

/** 常量：整场状态对局的超时阈值（秒） */
const MJ_ROOM_ACTIVE_TIMEOUT = 1800; // 30 分钟
/** 常量：无任何真人连接的对局自动收敛阈值（秒） */
const MJ_ROOM_ABANDON_TIMEOUT = 300; // 5 分钟
/** 常量：房间等级锁的键名前缀（Redis 可选） */
const MJ_ROOM_RESTORE_KEY = 'mj_ws_room_restore';
/** 常量：等待房断线保留宽限（秒），超时后清座离桌 */
const MJ_ROOM_RECONNECT_GRACE_WAITING = 30;
/** 常量：对局中断线保留宽限（秒）。宽限内重连即续跑原局，
 *  避免轻度网络抖动 / 移动端切后台即中止整场对局 */
const MJ_ROOM_RECONNECT_GRACE_PLAYING = 180;

class RoomManager
{
    /** @var array 房间内存表：roomId => ['connections' => [uid => Connection], 'state' => array] */
    private array $rooms = [];

    /** @var array 全局在线连接：uid => Connection */
    private array $connections = [];

    /** @var array 玩家展示信息缓存：roomId => [player, ...] */
    private array $playerInfoCache = [];

    /** @var array 房间内好友关系缓存：roomId => [relation, ...] */
    private array $friendRelationCache = [];

    /** @var array 状态持久化定时器：roomId => timer_id */
    private array $stateWriteTimers = [];

    /** @var array 启动时已通过预载进入内存的房间 id 集合 */
    private array $restoredRoomIds = [];

    /** @var int 启动时间戳 */
    private int $startTime;

    public function __construct()
    {
        $this->startTime = time();
    }

    public function getStartTime(): int
    {
        return $this->startTime;
    }

    /**
     * 预载所有"正在对局"且仍有效的房间到内存
     * - 状态直接复用 DB 落盘值，避免重启后玩家重连时对局丢档
     * - 超过 MJ_ROOM_ACTIVE_TIMEOUT 的"半途房间"标记为中断，不再续跑
     * 需在服务启动、Worker 运行后调用（内部会用到 Timer）
     */
    public function preloadPlayingRooms(): void
    {
        try {
            $db = db();
            $stmt = $db->query(
                "SELECT id, owner_uid, room_type, game_type, status, settings, state_json, updated_at "
                . "FROM " . TABLE_ROOMS . " WHERE status = 'playing'"
            );
            $rows = $stmt->fetchAll();
        } catch (\Exception $e) {
            error_log('[RoomManager] 预载对局房间失败: ' . $e->getMessage());
            return;
        }

        $now = time();
        foreach ($rows as $room) {
            $roomId = (string)$room['id'];
            $stateRaw = $room['state_json'] ? json_decode($room['state_json'], true) : [];
            $state = is_array($stateRaw) ? normalizeGameState($stateRaw) : [];

            // 状态缺失或已结算：交给正常重连逻辑处理，不纳入续跑
            if (empty($state) || !empty($state['settled'])) {
                continue;
            }

            // 距上次落盘超过阈值：判定为中断对局，允许玩家重连查看并终止
            $updatedAt = strtotime((string)$room['updated_at']);
            $stale = $updatedAt !== false && ($now - $updatedAt) > MJ_ROOM_ACTIVE_TIMEOUT;

            $this->rooms[$roomId] = [
                'connections'  => [],
                'state'        => $state,
                'owner_uid'    => (int)($room['owner_uid'] ?? 0),
                'room_type'    => $room['room_type'] ?? 'private',
                'game_type'    => $room['game_type'] ?? 'guizhou',
                'status'       => 'playing',
                'last_persist' => $updatedAt !== false ? $updatedAt : $now,
            ];

            if ($stale) {
                // 超时房间：不回写、不续跑；玩家重连时由 RoomManager 自动收敛
                $this->rooms[$roomId]['interrupted'] = true;
                echo "[RoomManager] 预载房间 {$roomId}（超时中断，等待玩家重连收敛）\n";
                continue;
            }

            $this->restoredRoomIds[$roomId] = true;
            $this->rooms[$roomId]['restored'] = true;
            echo "[RoomManager] 预载对局房间 {$roomId}（可恢复，等待玩家重连续跑）\n";
        }
    }

    /**
     * 返回本次启动时恢复的对局房间 ID 列表
     * @return string[]
     */
    public function getRestoredRoomIds(): array
    {
        return array_keys($this->restoredRoomIds);
    }

    /**
     * 判断房间是否为本次启动恢复的对局
     */
    public function isRestoredRoom(string $roomId): bool
    {
        return !empty($this->rooms[$roomId]['restored']);
    }

    /**
     * 判断房间是否被标记为中断（超时无人续跑）
     */
    public function isInterruptedRoom(string $roomId): bool
    {
        return !empty($this->rooms[$roomId]['interrupted']);
    }

    /**
     * 标记房间中断并广播终止，供超时房间重连时收敛
     */
    public function settleInterruptedRoom(string $roomId, string $reason = '对局超时中断'): void
    {
        if (!isset($this->rooms[$roomId])) return;
        $state = $this->rooms[$roomId]['state'] ?? [];
        $state['settled'] = true;
        $state['settlement'] = $state['settlement'] ?? ['type' => 'draw', 'interrupted' => true, 'reason' => $reason];
        $state['activeActions'] = null;
        $state['interrupted'] = true;
        $this->rooms[$roomId]['state'] = $state;
        unset($this->rooms[$roomId]['interrupted'], $this->rooms[$roomId]['restored']);
        $this->updateRoomStatus($roomId, 'finished');
        // 立即回写，保证任何重连者拿到收敛结果
        $this->persistStateNow($roomId);
        $players = $this->getEnrichedPlayers($roomId);
        $this->broadcastStateSync($roomId, $state, $players, 'finished');
        echo "[RoomManager] 房间 {$roomId} 已收敛为中断结束\n";
    }

    /**
     * 扫描停滞对局（由外部定时器周期性调用）
     * - 恢复/中断房间：超时（30 分钟）无人接管 → 自动收敛结束
     * - 普通对局房间：无任何真人连接且超时（5 分钟）无状态进展 → 自动收敛结束（防"卡死房"）
     */
    public function sweepStalledRooms(): void
    {
        $now = time();
        foreach (array_keys($this->rooms) as $roomId) {
            $room = $this->rooms[$roomId] ?? null;
            if (!$room) continue;
            if (($room['status'] ?? '') !== 'playing') continue;
            if (!empty($room['state']['settled'])) continue;

            $lastPersist = (int)($room['last_persist'] ?? $now);
            $hasActiveHuman = false;
            foreach ($room['connections'] as $conn) {
                if ($conn->isAuthed() && !$conn->isReconnecting()) {
                    $hasActiveHuman = true;
                    break;
                }
            }

            if (!empty($room['restored']) || !empty($room['interrupted'])) {
                // 恢复/中断房间：只等正式接管或超时
                if (($now - $lastPersist) > MJ_ROOM_ACTIVE_TIMEOUT) {
                    $this->settleInterruptedRoom($roomId, '对局长时间无进展，已自动结束');
                }
                continue;
            }

            // 普通房间：有真人连接说明仍可能行动（客户端 20s 自动出牌会刷新进度）；
            // 无真人连接且无进展超过阈值 → 判定废弃，收敛结束
            if (!$hasActiveHuman && ($now - $lastPersist) > MJ_ROOM_ABANDON_TIMEOUT) {
                $this->settleInterruptedRoom($roomId, '房间长时间无人操作，已自动结束');
            }
        }
    }

    /**
     * 注册全局在线连接（认证成功后调用）
     */
    public function registerConnection(Connection $conn): void
    {
        $uid = $conn->getUid();
        if ($uid === null) return;
        $this->connections[$uid] = $conn;
    }

    /**
     * 注销全局在线连接
     */
    public function unregisterConnection(Connection $conn): void
    {
        $uid = $conn->getUid();
        if ($uid === null) return;
        if (isset($this->connections[$uid]) && $this->connections[$uid] === $conn) {
            unset($this->connections[$uid]);
        }
    }

    /**
     * 向指定用户发送消息（支持跨房间/大厅）
     */
    public function sendToUser(int $uid, array $msg): bool
    {
        if (!isset($this->connections[$uid])) return false;
        try {
            $this->connections[$uid]->send($msg);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 玩家加入房间
     * @param string     $roomId 房间号
     * @param Connection $conn   连接对象
     * @return array|null 包含 players 列表的房间数据，失败返回 null
     */
    public function joinRoom(string $roomId, Connection $conn): ?array
    {
        $uid = $conn->getUid();
        if ($uid === null) return null;

        // 检查房间是否存在于 DB
        $db = db();
        $stmt = $db->prepare('SELECT * FROM ' . TABLE_ROOMS . ' WHERE id = ?');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();

        if (!$room) return null;

        // 内存中未加载：按当前 DB 状态装载（新进程启动后的首次进入 / 老进程内存被清）
        if (!isset($this->rooms[$roomId])) {
            $state = $room['state_json'] ? json_decode($room['state_json'], true) : [];
            $state = is_array($state) ? normalizeGameState($state) : [];
            $status = $room['status'] ?? 'waiting';
            $this->rooms[$roomId] = [
                'connections' => [],
                'state'       => $state,
                'owner_uid'   => (int)($room['owner_uid'] ?? 0),
                'room_type'   => $room['room_type'] ?? 'private',
                'game_type'   => $room['game_type'] ?? 'guizhou',
                'status'      => $status,
                'last_persist' => time(),
            ];

            // 状态显示为 playing 且落盘未结算 → 说明是进程重启后首个访问者，
            // 视为"恢复的对局"：允许回放并在首个真人进入时接管续跑
            if ($status === 'playing' && !empty($state) && empty($state['settled'])) {
                $this->rooms[$roomId]['restored'] = true;
                $this->restoredRoomIds[$roomId] = true;
                echo "[RoomManager] 房间 {$roomId} 首次访问触发装载（视为恢复对局）\n";
            }
        }

        // 先检查旧连接，如有则替换（重连场景）
        $reconnected = false;
        $existing = $this->rooms[$roomId]['connections'][$uid] ?? null;
        if ($existing) {
            $existing->markReplaced();
            $existing->close();
            $reconnected = true;
        }

        // 注册连接
        $this->rooms[$roomId]['connections'][$uid] = $conn;
        $conn->setRoom($roomId);

        // 房间人员变化，清空展示信息缓存
        $this->invalidateRoomCache($roomId);

        // 查询带昵称/头像/在线状态的玩家列表
        $players = $this->getEnrichedPlayers($roomId);

        // 恢复对局的当前房态（DB 可能滞后于内存，统一以内存为准）
        $roomStatus = $this->rooms[$roomId]['status'] ?? $room['status'];
        $roomState  = $roomStatus === 'playing' ? ($this->rooms[$roomId]['state'] ?? null) : null;

        return [
            'room_id'    => $roomId,
            'players'    => $players,
            'settings'   => $room['settings'] ? json_decode($room['settings'], true) : [],
            'status'     => $roomStatus,
            'owner_uid'  => (int)($room['owner_uid'] ?? 0),
            'game_state' => $roomState,
            'reconnected' => $reconnected,
        ];
    }

    /**
     * 获取带展示信息的玩家列表（uid/position/is_bot/nickname/avatar/is_online）
     * @param string $roomId
     * @return array
     */
    public function getEnrichedPlayers(string $roomId): array
    {
        $base = $this->playerInfoCache[$roomId] ?? null;
        if ($base === null) {
            $base = $this->loadEnrichedPlayers($roomId);
            $this->playerInfoCache[$roomId] = $base;
        }

        // 在线状态实时覆盖（不缓存，因为连接状态变化频繁）
        $list = [];
        foreach ($base as $p) {
            $copy = $p;
            if (!$copy['is_bot']) {
                $uid = $copy['uid'];
                $isOnline = false;
                if (isset($this->rooms[$roomId]['connections'][$uid])) {
                    $c = $this->rooms[$roomId]['connections'][$uid];
                    $isOnline = $c && !$c->isReconnecting();
                }
                $copy['is_online'] = $isOnline;
            }
            $list[] = $copy;
        }
        return $list;
    }

    /**
     * 从数据库加载玩家展示信息（内部缓存用）
     */
    private function loadEnrichedPlayers(string $roomId): array
    {
        try {
            $db = db();
            $stmt = $db->prepare(
                'SELECT p.uid, p.`position`, p.is_bot, p.nickname AS p_nickname, '
                . 'u.nickname AS u_nickname, u.avatar '
                . 'FROM ' . TABLE_PLAYERS . ' p '
                . 'LEFT JOIN users u ON p.uid = u.id '
                . 'WHERE p.room_id = ? ORDER BY p.`position`'
            );
            $stmt->execute([$roomId]);
            $rows = $stmt->fetchAll();
        } catch (\Exception $e) {
            return [];
        }

        $windNames = ['东家', '南家', '西家', '北家'];
        $list = [];
        foreach ($rows as $r) {
            $isBot = (bool)($r['is_bot'] ?? 0);
            $pos   = (int)$r['position'];

            if ($isBot) {
                $nickname = !empty($r['p_nickname']) ? $r['p_nickname'] : ('AI-' . ($windNames[$pos] ?? ''));
                $avatar   = '';
            } else {
                $nickname = !empty($r['u_nickname']) ? $r['u_nickname'] : (!empty($r['p_nickname']) ? $r['p_nickname'] : '玩家');
                $rawAvatar = $r['avatar'] ?? '';
                $avatar = '';
                if ($rawAvatar) {
                    $avatar = (strpos($rawAvatar, 'http') === 0 || strpos($rawAvatar, '/') === 0)
                        ? $rawAvatar
                        : ('/' . $rawAvatar);
                }
            }

            $list[] = [
                'uid'       => (int)$r['uid'],
                'position'  => $pos,
                'is_bot'    => $isBot,
                'nickname'  => $nickname,
                'avatar'    => $avatar,
                'is_online' => $isBot,
            ];
        }
        return $list;
    }

    /**
     * 玩家离开房间
     * @param Connection $conn
     */
    public function leaveRoom(Connection $conn): void
    {
        $uid = $conn->getUid();
        $roomId = $conn->getRoomId();

        // 确保从全局连接中移除
        $this->unregisterConnection($conn);

        if ($uid === null || $roomId === null) return;
        if (!isset($this->rooms[$roomId])) return;

        // 只有连接对象与当前存储的一致时才移除（防止重连后旧连接 timer 误踢新连接）
        if (isset($this->rooms[$roomId]['connections'][$uid])
            && $this->rooms[$roomId]['connections'][$uid] === $conn) {
            unset($this->rooms[$roomId]['connections'][$uid]);
            $this->invalidateRoomCache($roomId);
        }
        $conn->leaveRoom();

        // 广播 player_leave
        $this->broadcastToRoom($roomId, [
            'type' => 'player_leave',
            'uid'  => $uid,
        ]);

        // 进行中的对局：玩家正式离桌会破坏 4 人座次，整局安全中止（不做赔付）
        $isPlaying = ($this->rooms[$roomId]['status'] ?? '') === 'playing';
        $state = $this->rooms[$roomId]['state'] ?? [];
        if ($isPlaying && !empty($state) && empty($state['settled'])) {
            $state['settled'] = true;
            $state['activeActions'] = null;
            $state['interrupted'] = true;
            $state['settlement'] = [
                'type'        => 'abort',
                'reason'      => '对局中止（有玩家离开）',
                'scoreDeltas' => array_fill(0, 4, 0),
                'scores'      => array_fill(0, 4, 0),
            ];
            $this->rooms[$roomId]['state'] = $state;
            $this->updateRoomStatus($roomId, 'finished');
            $this->persistStateNow($roomId);
            echo "[RoomManager] 房间 {$roomId} 因玩家离开而中止对局\n";
        }

        // 同步最新房间状态给剩余玩家
        if (!empty($this->rooms[$roomId]['connections'])) {
            $players = $this->getEnrichedPlayers($roomId);
            $this->broadcastStateSync($roomId, $state, $players, $this->rooms[$roomId]['status'] ?? null);
        }

        // 如果没有活跃连接，清理房间
        if (empty($this->rooms[$roomId]['connections'])) {
            unset($this->rooms[$roomId]);
        }
    }

    /**
     * 获取房间内存状态
     * @param string $roomId
     * @return array|null
     */
    public function getRoomState(string $roomId): ?array
    {
        return $this->rooms[$roomId]['state'] ?? null;
    }

    /**
     * 获取房间内存中的实时状态（playing/waiting/finished）
     */
    public function getRoomStatus(string $roomId): ?string
    {
        return $this->rooms[$roomId]['status'] ?? null;
    }

    /**
     * 更新房间状态（内存 + DB）
     * @param string $roomId
     * @param array  $state
     */
    public function updateRoomState(string $roomId, array $state): void
    {
        if (!isset($this->rooms[$roomId])) return;

        $state['updatedAt'] = time(); // 每步状态戳：用于恢复判断对局活跃
        $this->rooms[$roomId]['state'] = $state;
        $this->rooms[$roomId]['pending_state'] = $state;

        // 延迟 1 秒落盘，合并高频操作（摸牌、出牌）的多次状态变更
        $this->scheduleStatePersist($roomId);
    }

    /**
     * 立即将内存状态写回 DB（结算/中断收敛/平滑退出前调用）
     */
    public function persistStateNow(string $roomId): void
    {
        if (!isset($this->rooms[$roomId])) return;

        $state = $this->rooms[$roomId]['pending_state'] ?? $this->rooms[$roomId]['state'] ?? [];
        if (empty($state)) return;

        try {
            $db = db();
            $stmt = $db->prepare('UPDATE ' . TABLE_ROOMS . " SET state_json = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
            $this->rooms[$roomId]['last_persist'] = time();
        } catch (\Exception $e) {
            error_log('[RoomManager] 状态立即落盘失败 room=' . $roomId . ': ' . $e->getMessage());
        }
    }

    /**
     * 同步内存房态字段到指定值（写库由外部调用方负责）
     */
    public function setRoomStatus(string $roomId, string $status): void
    {
        if (isset($this->rooms[$roomId])) {
            $this->rooms[$roomId]['status'] = $status;
        }
    }

    /**
     * 延迟持久化房间状态到数据库
     */
    private function scheduleStatePersist(string $roomId): void
    {
        if (isset($this->stateWriteTimers[$roomId])) {
            return;
        }

        $this->stateWriteTimers[$roomId] = \Workerman\Timer::add(1, function () use ($roomId) {
            unset($this->stateWriteTimers[$roomId]);
            if (!isset($this->rooms[$roomId])) return;

            $state = $this->rooms[$roomId]['pending_state'] ?? ($this->rooms[$roomId]['state'] ?? []);
            if (empty($state)) return;

            try {
                $db = db();
                $stmt = $db->prepare('UPDATE ' . TABLE_ROOMS . " SET state_json = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([json_encode($state, JSON_UNESCAPED_UNICODE), $roomId]);
                $this->rooms[$roomId]['last_persist'] = time();
            } catch (\Exception $e) {
                error_log('[RoomManager] 状态落盘失败 room=' . $roomId . ': ' . $e->getMessage());
            }
        }, [], false);
    }

    /**
     * 更新房间状态字段（status）
     * @param string $roomId
     * @param string $status 如 playing / finished
     */
    public function updateRoomStatus(string $roomId, string $status): void
    {
        $db = db();
        $stmt = $db->prepare('UPDATE ' . TABLE_ROOMS . ' SET status = ? WHERE id = ?');
        $stmt->execute([$status, $roomId]);
        $this->setRoomStatus($roomId, $status);
    }

    /**
     * 对所有恢复的对局房间执行状态写回（服务停止/重启前调用）
     */
    public function persistAllRooms(): void
    {
        foreach (array_keys($this->rooms) as $roomId) {
            $this->persistStateNow($roomId);
        }
    }

    /**
     * 清理状态写回与恢复相关标记（房间移除或正式接管续跑时调用）
     */
    public function clearRoomStateFlags(string $roomId): void
    {
        unset($this->restoredRoomIds[$roomId]);
        if (isset($this->rooms[$roomId])) {
            unset($this->rooms[$roomId]['restored']);
            unset($this->rooms[$roomId]['interrupted']);
        }
    }

    /**
     * 按玩家视角广播脱敏后的 state_sync
     * 每个玩家的手牌独立过滤（非本人只显示 count），保证不泄露对手牌
     * @param string      $roomId
     * @param array       $state   完整（未脱敏）状态
     * @param array       $players 玩家列表（含 uid/position）
     * @param string|null $status  可选，附带房间状态（如 hu 后 finished）
     */
    public function broadcastStateSync(string $roomId, array $state, array $players, ?string $status = null): void
    {
        if (!isset($this->rooms[$roomId])) return;

        // 确保广播里带上昵称/头像等展示信息
        if (empty($players) || !isset($players[0]['nickname'])) {
            $players = $this->getEnrichedPlayers($roomId);
        }

        $ownerUid = $this->rooms[$roomId]['owner_uid'] ?? 0;
        $friendMap = $this->loadFriendRelationsForRoom($roomId, $players);

        // 规范化 state，确保核心字段类型符合前后端契约
        $state = normalizeGameState($state);

        // 把完整状态先序列化一次，每个玩家视角再反序列化，避免每人重复 encode
        $stateJson = $state ? json_encode($state, JSON_UNESCAPED_UNICODE) : '';
        foreach ($this->rooms[$roomId]['connections'] as $uid => $conn) {
            if (!$conn->isAuthed()) continue;
            if ($conn->isReconnecting()) continue;

            // 深拷贝，避免各玩家视角过滤互相污染
            $view = $stateJson ? json_decode($stateJson, true) : [];
            if (!empty($view['hands'])) {
                filterHands($view, $players, $uid);
            }

            $viewPlayers = $this->attachFriendStatus($players, $uid, $friendMap);

            // 计算当前玩家的听牌张，用于前端正确显示"报听"按钮
            if (!empty($view['hands'])) {
                $myPos = -1;
                foreach ($viewPlayers as $p) {
                    if ((int)($p['uid'] ?? 0) === $uid) {
                        $myPos = (int)($p['position'] ?? -1);
                        break;
                    }
                }
                if ($myPos >= 0 && isset($view['hands'][$myPos]) && is_array($view['hands'][$myPos])) {
                    $engine = new GameEngine($view);
                    $view['tingTiles'] = [];
                    $view['tingTiles'][$myPos] = $engine->getTingTiles($myPos);
                }
            }

            $msg = [
                'type'      => 'state_sync',
                'room_id'   => $roomId,
                'players'   => $viewPlayers,
                'owner_uid' => $ownerUid,
                'state'     => $view,
                'room_type' => $this->rooms[$roomId]['room_type'] ?? 'private',
                'game_type' => $this->rooms[$roomId]['game_type'] ?? 'guizhou',
            ];
            if ($status !== null) {
                $msg['status'] = $status;
            }
            try {
                $conn->send($msg);
            } catch (\Throwable $e) {
                $conn->setReconnecting(true);
            }
        }
    }

    /**
     * 加载房间内所有真实玩家间的好友关系
     */
    private function loadFriendRelationsForRoom(string $roomId, array $players): array
    {
        if (isset($this->friendRelationCache[$roomId])) {
            return $this->friendRelationCache[$roomId];
        }

        $uids = [];
        foreach ($players as $p) {
            if (empty($p['is_bot']) && !empty($p['uid'])) {
                $uids[] = (int)$p['uid'];
            }
        }
        if (empty($uids)) return [];

        try {
            $db = db();
            $in = implode(',', array_fill(0, count($uids), '?'));
            $stmt = $db->prepare(
                'SELECT uid, friend_uid, status FROM ' . TABLE_FRIENDS
                . ' WHERE uid IN (' . $in . ') AND friend_uid IN (' . $in . ')'
            );
            $stmt->execute(array_merge($uids, $uids));
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->friendRelationCache[$roomId] = $rows;
            return $rows;
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * 为每个玩家附加相对于 viewer 的好友状态
     */
    private function attachFriendStatus(array $players, int $viewerUid, array $relations): array
    {
        $indexed = [];
        foreach ($relations as $r) {
            $a = (int)$r['uid'];
            $b = (int)$r['friend_uid'];
            $key = $a < $b ? "$a:$b" : "$b:$a";
            $indexed[$key] = $r;
        }

        foreach ($players as &$p) {
            if (!empty($p['is_bot']) || empty($p['uid'])) {
                $p['friend_status'] = 'none';
                continue;
            }
            $targetUid = (int)$p['uid'];
            if ($targetUid === $viewerUid) {
                $p['friend_status'] = 'self';
                continue;
            }
            $key = $viewerUid < $targetUid ? "$viewerUid:$targetUid" : "$targetUid:$viewerUid";
            if (!isset($indexed[$key])) {
                $p['friend_status'] = 'none';
                continue;
            }
            $r = $indexed[$key];
            if ($r['status'] === 'accepted') {
                $p['friend_status'] = 'friend';
            } elseif ($r['status'] === 'pending') {
                $p['friend_status'] = ((int)$r['uid'] === $viewerUid) ? 'pending_sent' : 'pending_received';
            } else {
                $p['friend_status'] = 'none';
            }
        }
        unset($p);
        return $players;
    }

    /**
     * 广播消息到房间内所有连接
     * @param string   $roomId
     * @param array    $msg
     * @param int|null $excludeUid 排除的用户 ID
     */
    public function broadcastToRoom(string $roomId, array $msg, ?int $excludeUid = null): void
    {
        if (!isset($this->rooms[$roomId])) return;

        foreach ($this->rooms[$roomId]['connections'] as $uid => $conn) {
            if ($uid === $excludeUid) continue;
            if (!$conn->isAuthed()) continue;
            if ($conn->isReconnecting()) continue;
            try {
                $conn->send($msg);
            } catch (\Throwable $e) {
                // 发送失败时标记为重连，避免继续向已断连对象广播
                $conn->setReconnecting(true);
            }
        }
    }

    /**
     * 获取房间内玩家 UID 列表
     * @param string $roomId
     * @return int[]
     */
    public function getRoomPlayers(string $roomId): array
    {
        if (!isset($this->rooms[$roomId])) return [];

        return array_keys($this->rooms[$roomId]['connections']);
    }

    /**
     * 获取房间完整玩家列表（从 DB 查权威数据）
     * @param string $roomId
     * @return array [{uid, position, is_bot}, ...] 按 position 排序
     */
    public function getPlayers(string $roomId): array
    {
        try {
            $db = db();
            $stmt = $db->prepare('SELECT uid, `position`, is_bot FROM ' . TABLE_PLAYERS . ' WHERE room_id = ? ORDER BY `position`');
            $stmt->execute([$roomId]);
            return $stmt->fetchAll();
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * 获取玩家座位号（0-3）
     * @param string $roomId
     * @param int    $uid
     * @return int|null
     */
    public function getPlayerIndex(string $roomId, int $uid): ?int
    {
        try {
            $db = db();
            $stmt = $db->prepare('SELECT `position` FROM ' . TABLE_PLAYERS . ' WHERE room_id = ? AND uid = ?');
            $stmt->execute([$roomId, $uid]);
            $row = $stmt->fetch();
            return $row ? (int)$row['position'] : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 根据座位号获取玩家 UID
     * @param string $roomId
     * @param int    $playerIndex 座位号 0-3
     * @return int|null
     */
    public function getUidByIndex(string $roomId, int $playerIndex): ?int
    {
        try {
            $db = db();
            $stmt = $db->prepare('SELECT uid FROM ' . TABLE_PLAYERS . ' WHERE room_id = ? AND `position` = ?');
            $stmt->execute([$roomId, $playerIndex]);
            $row = $stmt->fetch();
            return $row ? (int)$row['uid'] : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 判断玩家是否在房间
     * @param string $roomId
     * @param int    $uid
     * @return bool
     */
    public function isPlayerInRoom(string $roomId, int $uid): bool
    {
        return isset($this->rooms[$roomId]['connections'][$uid]);
    }

    /**
     * 检查指定座位是否是机器人
     * @param string $roomId
     * @param int    $playerIndex 座位号 0-3
     * @return bool
     */
    public function isBot(string $roomId, int $playerIndex): bool
    {
        try {
            $db = db();
            $stmt = $db->prepare('SELECT is_bot FROM ' . TABLE_PLAYERS . ' WHERE room_id = ? AND `position` = ?');
            $stmt->execute([$roomId, $playerIndex]);
            $row = $stmt->fetch();
            return $row ? (bool)$row['is_bot'] : false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * 重连：替换旧连接
     * @param string     $roomId
     * @param Connection $conn 新连接
     * @return bool 是否成功
     */
    public function reconnectPlayer(string $roomId, Connection $conn): bool
    {
        $uid = $conn->getUid();
        if ($uid === null) return false;
        if (!isset($this->rooms[$roomId])) return false;

        // 关闭旧连接
        $oldConn = $this->rooms[$roomId]['connections'][$uid] ?? null;
        if ($oldConn) {
            $oldConn->close();
        }

        // 绑定新连接
        $this->rooms[$roomId]['connections'][$uid] = $conn;
        $conn->setRoom($roomId);

        return true;
    }

    /**
     * 标记玩家离线（不立即移除，等待重连窗口）
     * @param Connection $conn
     */
    public function setPlayerOffline(Connection $conn): void
    {
        // 已被新连接替换的旧连接不再处理离线
        if ($conn->isReplaced()) {
            return;
        }

        $uid = $conn->getUid();
        $roomId = $conn->getRoomId();

        // 从全局在线连接中移除（重连后会重新注册）
        $this->unregisterConnection($conn);

        if ($uid === null || $roomId === null) return;
        if (!isset($this->rooms[$roomId])) return;

        $conn->setReconnecting(true);

        $this->broadcastToRoom($roomId, [
            'type' => 'player_offline',
            'uid'  => $uid,
        ]);
    }

    /**
     * 清理空房间（关闭所有空房间中的残留连接）
     * 预载恢复/中断的房间在正式接管或自动收敛前不视为空房，防止重启后立刻被误清
     */
    public function cleanEmptyRooms(): void
    {
        $emptyRooms = [];

        foreach ($this->rooms as $roomId => $room) {
            // 恢复/中断中的对局房间：等待玩家接管或超时扫描，不在此清理
            if (!empty($room['restored']) || !empty($room['interrupted'])) {
                continue;
            }
            $activeCount = 0;
            foreach ($room['connections'] as $uid => $conn) {
                if ($conn->isAuthed() && !$conn->isReconnecting()) {
                    $activeCount++;
                }
            }
            if ($activeCount === 0) {
                $emptyRooms[] = $roomId;
            }
        }

        foreach ($emptyRooms as $roomId) {
            $this->clearRoomStateFlags($roomId);
            unset($this->rooms[$roomId]);
            $this->invalidateRoomCache($roomId);
        }
    }

    /**
     * 清空房间相关缓存
     */
    private function invalidateRoomCache(string $roomId): void
    {
        unset($this->playerInfoCache[$roomId]);
        unset($this->friendRelationCache[$roomId]);
    }

    /**
     * 刷新指定房间的玩家信息缓存（添加/移除玩家后调用）
     */
    public function refreshPlayerCache(string $roomId): void
    {
        $this->invalidateRoomCache($roomId);
    }

    /**
     * 获取所有活跃房间 ID
     * @return string[]
     */
    public function getActiveRooms(): array
    {
        return array_keys($this->rooms);
    }

    /**
     * 获取所有全局在线连接
     * @return array<int, Connection>
     */
    public function getAllConnections(): array
    {
        return $this->connections;
    }

    /**
     * 关闭超过指定秒数未活跃的连接
     * @param int $maxIdleSeconds
     */
    public function closeIdleConnections(int $maxIdleSeconds): void
    {
        $now = time();
        foreach ($this->connections as $conn) {
            if ($conn->isReplaced() || $conn->isReconnecting()) {
                continue;
            }
            if ($now - $conn->getLastActive() > $maxIdleSeconds) {
                try {
                    $conn->close();
                } catch (\Throwable $e) {
                    // 忽略已关闭连接
                }
            }
        }
    }

    /**
     * 安排掉线清理：按房间状态给予不同重连宽限。
     * - 对局中（playing 且未结算）：宽限 180s，重连即续跑原局，
     *   避免短暂断网/切后台即整局中止。
     * - 等待房/其它：短宽限后清座离桌，防止僵尸座位。
     */
    public function scheduleOfflineCleanup(Connection $conn): void
    {
        $roomId = $conn->getRoomId();
        $isPlaying = false;
        if ($roomId !== null && isset($this->rooms[$roomId])) {
            $st = $this->rooms[$roomId]['state'] ?? [];
            $isPlaying = ($this->rooms[$roomId]['status'] ?? '') === 'playing'
                && !empty($st) && empty($st['settled']);
        }
        $grace = $isPlaying ? MJ_ROOM_RECONNECT_GRACE_PLAYING : MJ_ROOM_RECONNECT_GRACE_WAITING;

        \Workerman\Timer::add($grace, function () use ($conn) {
            // 已由新连接接管（重连成功）或已主动离开：无需清理
            if ($conn->isReplaced() || !$conn->isReconnecting()) {
                return;
            }
            $this->leaveRoom($conn);
        }, [], false);
    }
}
