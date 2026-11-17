<?php
/**
 * server.php - WebSocket 服务入口 (Workerman)
 * 
 * 启动命令: php server.php [start|stop|restart|status]
 * 监听地址: websocket://0.0.0.0:8282
 * 
 * 前置要求: composer require workerman/workerman
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Connection.php';
require_once __DIR__ . '/RoomManager.php';
require_once __DIR__ . '/BotTrigger.php';
require_once __DIR__ . '/MessageHandler.php';

use Workerman\Worker;
use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http\Request;

// === 日志目录（不存在则自动创建） ===
if (!is_dir(__DIR__ . '/../logs')) {
    @mkdir(__DIR__ . '/../logs', 0755, true);
}

// === 进程管理配置 ===
// pidFile：start/stop/reload/status 命令据此管理进程
// logFile：Workerman 自身日志（启动/停止/错误）
// stdoutFile：daemon 模式下 echo 输出重定向
Worker::$pidFile    = __DIR__ . '/../logs/mj_ws.pid';
Worker::$logFile    = __DIR__ . '/../logs/mj_ws.log';
Worker::$stdoutFile = __DIR__ . '/../logs/mj_ws_stdout.log';

// === 全局异常处理（避免进程退出） ===
Worker::$onMasterReload = function () {
    // 平滑重启时清理
};

// === 创建 WebSocket Worker ===
// 监听端口：默认 8282（生产实例）。
// 同一台机器需要跑第二个实例时，用环境变量 MJ_WS_PORT 指定独立端口（如 8283），
// 并确保该实例与对应站点的 API 使用同一数据库；各站 nginx 的 /ws 必须指向
// 「与本站 API 同库同服」的那个端口，否则会出现"房间不存在"（房间建在别的库）。
$wsPort = (int)(getenv('MJ_WS_PORT') ?: 8282);
if ($wsPort <= 0 || $wsPort > 65535) {
    $wsPort = 8282;
}
$wsWorker = new Worker("websocket://0.0.0.0:{$wsPort}");

// 单进程（count=1），确保 RoomManager 内存状态一致
$wsWorker->count = 1;
$wsWorker->name = 'MJ_WebSocket';

// === 全局对象 ===
$roomManager = new RoomManager();
$botTrigger = new BotTrigger($roomManager);
$messageHandler = new MessageHandler($roomManager, $botTrigger);

// === 连接建立 ===
$wsWorker->onConnect = function (TcpConnection $rawConnection) {
    $conn = new Connection($rawConnection);
    $rawConnection->mjConn = $conn; // 挂载到原生连接上，便于 onMessage/onClose 获取
};

// === 消息处理 ===
$wsWorker->onMessage = function (TcpConnection $rawConnection, $data) use ($messageHandler) {
    /** @var Connection $conn */
    $conn = $rawConnection->mjConn ?? null;
    if (!$conn) return;

    // 任何消息都视为心跳活跃
    $conn->touch();

    try {
        // 解析 JSON
        $msg = json_decode($data, true);
        if (!is_array($msg)) {
            $conn->send(['type' => 'error', 'code' => 400, 'message' => '消息格式错误']);
            return;
        }

        $messageHandler->handle($conn, $msg);
    } catch (\Throwable $e) {
        // 异常兜底：打印到终端，并把真实错误回给客户端，避免静默无响应
        echo sprintf(
            "[ERROR] %s %s: %s @ %s:%d\n",
            date('Y-m-d H:i:s'),
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        );
        try {
            $conn->send([
                'type'    => 'error',
                'code'    => 500,
                'message' => $e->getMessage(),
                'detail'  => get_class($e) . ' @ ' . $e->getFile() . ':' . $e->getLine(),
            ]);
        } catch (\Throwable $e2) {
            // 连接可能已断开，忽略
        }
    }
};

// === 连接关闭 ===
$wsWorker->onClose = function (TcpConnection $rawConnection) use ($roomManager) {
    /** @var Connection $conn */
    $conn = $rawConnection->mjConn ?? null;
    if (!$conn) return;

    // 已被新连接替换的旧连接，不再触发离线/离开逻辑
    if ($conn->isReplaced()) {
        return;
    }

    // 先标记离线（保留重连窗口）
    $roomManager->setPlayerOffline($conn);

    // 按房间状态安排掉线清理：对局中宽限 180s（重连即续跑），等待房 30s
    $roomManager->scheduleOfflineCleanup($conn);
};

// === Worker 启动回调 ===
$wsWorker->onWorkerStart = function (Worker $worker) use ($roomManager, $botTrigger, $wsPort) {
    // 预载"对局中"房间：进程重启后玩家重连可恢复未结束的对局
    $roomManager->preloadPlayingRooms();

    echo sprintf(
        "[%s] WebSocket 服务已启动，监听 websocket://0.0.0.0:%d (PID: %d)，恢复对局 %d 间\n",
        date('Y-m-d H:i:s'),
        $wsPort,
        getmypid(),
        count($roomManager->getRestoredRoomIds())
    );

    // 定时任务：每 60 秒清理空房间
    \Workerman\Timer::add(60, function () use ($roomManager) {
        $roomManager->cleanEmptyRooms();
    });

    // 定时任务：每 45 秒探活数据库连接。
    // 长驻进程里的 PDO 会被 MySQL 按 wait_timeout 回收（MySQL 重启/长时间空闲），
    // 一旦失效后续所有查询持续报 2006 "server has gone away"，
    // 麻将 join_room 会直接 500、连接永远"未在任何房间"。
    // db() 内部在空闲≥30s 时会自动探活并按需重连，这里定期触发以保证连接始终可用。
    \Workerman\Timer::add(45, function () {
        try {
            db()->query('SELECT 1');
        } catch (\Throwable $e) {
            error_log('[WS] 数据库探活失败: ' . $e->getMessage());
        }
    });

    // 定时任务：每 30 秒检测心跳超时连接（90 秒无消息则关闭）
    \Workerman\Timer::add(30, function () use ($roomManager) {
        $roomManager->closeIdleConnections(90);
    });

    // 定时任务：每 60 秒扫描"恢复后无人接管"的停滞对局并自动收敛
    \Workerman\Timer::add(60, function () use ($roomManager) {
        $roomManager->sweepStalledRooms();
    });

    // 服务端主动心跳：每 25 秒向所有已认证连接发送 ping 探测
    // 作用：识别 NAT 超时/断网等"半开连接"（客户端已消失但 TCP 未断开），
    //       避免僵尸连接长期占用资源；Workerman 4.1 无内置 pingInterval，手动实现。
    \Workerman\Timer::add(25, function () use ($roomManager) {
        foreach ($roomManager->getAllConnections() as $conn) {
            if ($conn->isReplaced() || $conn->isReconnecting()) {
                continue;
            }
            try {
                $conn->send(['type' => 'ping', 'ts' => time()]);
            } catch (\Throwable $e) {
                // 发送失败：连接已失效，交给 closeIdleConnections 兜底清理
            }
        }
    });

    // AI 回合停滞守护：每 15 秒巡检一次"进行中"房间。
    // BotTrigger 依赖动作链式触发；一旦某次递归/广播漏调，AI 回合会永久卡死
    // （表现为"打一会就中断"）。此处对超 25s 无推进且轮到 AI 的房间强制补触发。
    \Workerman\Timer::add(15, function () use ($roomManager, $botTrigger) {
        $now = time();
        foreach ($roomManager->getActiveRooms() as $roomId) {
            $status = $roomManager->getRoomStatus($roomId);
            $state = $roomManager->getRoomState($roomId);
            if ($status !== 'playing' || !$state || !empty($state['settled'])) {
                continue;
            }
            $cp = (int)($state['currentPlayer'] ?? -1);
            $updatedAt = (int)($state['updatedAt'] ?? 0);
            $stale = $now - $updatedAt;

            // 判断是否有"需要 AI 推进"的环节：
            // - 有等待响应的动作：其中至少一个响应者是 AI（真人响应仍由客户端按钮决定，不代劳）
            // - 无等待动作：当前回合轮到 AI
            $needsAi = false;
            if (!empty($state['activeActions'])) {
                foreach ($state['activeActions'] as $act) {
                    $pi = (int)($act['player'] ?? -1);
                    if ($pi >= 0 && $roomManager->isBot($roomId, $pi)) {
                        $needsAi = true;
                        break;
                    }
                }
            } else {
                $needsAi = $cp >= 0 && $roomManager->isBot($roomId, $cp);
            }

            if ($stale > 25 && $needsAi) {
                echo sprintf(
                    "[Guard] 房间 %s AI 推进停滞 %ds，强制补触发\n",
                    $roomId,
                    $stale
                );
                try {
                    $botTrigger->checkAndTrigger($roomId);
                } catch (\Throwable $e) {
                    error_log('[Guard] 补触发异常 room=' . $roomId . ': ' . $e->getMessage());
                }
            }
        }
    });
};

// === Worker 停止回调（平滑重启前落盘 + 通知在线用户） ===
$wsWorker->onWorkerStop = function (Worker $worker) use ($roomManager) {
    echo sprintf("[%s] WebSocket 服务正在停止 (PID: %d)\n", date('Y-m-d H:i:s'), getmypid());

    // 平滑重启前：把所有房间最新状态立即写回 DB，重启后可恢复对局
    try {
        $roomManager->persistAllRooms();
        echo "[RoomManager] 已将所有房间状态写回数据库\n";
    } catch (\Throwable $e) {
        echo "[RoomManager] 停止时落盘失败: " . $e->getMessage() . "\n";
    }

    // 向所有在线用户广播服务重启提示，客户端可提示"房间即将刷新"
    foreach ($roomManager->getAllConnections() as $conn) {
        try {
            $conn->send(['type' => 'server_restart', 'message' => '服务器升级中，即将自动重连']);
        } catch (\Throwable $e) {
            // 忽略已断开的连接
        }
    }
};

// === 运行 ===
Worker::runAll();
