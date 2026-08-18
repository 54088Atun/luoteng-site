<?php
/**
 * 麻将管理后台 API
 */
require __DIR__ . '/../config.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_backend();
    $action = $_GET['action'] ?? 'overview';
    $pdo = db();

    switch ($action) {
        case 'overview':
            $total  = $pdo->query("SELECT COUNT(*) AS c FROM game_mj_rooms")->fetch()['c'];
            $active = $pdo->query("SELECT COUNT(*) AS c FROM game_mj_rooms WHERE status IN ('waiting','playing')")->fetch()['c'];
            $games  = $pdo->query("SELECT COUNT(*) AS c FROM game_mj_games")->fetch()['c'];
            $users  = $pdo->query("SELECT COUNT(*) AS c FROM game_mj_users")->fetch()['c'];
            $avg    = $pdo->query("SELECT COALESCE(AVG(beans),0) AS a FROM game_mj_users")->fetch()['a'];
            json_out(['ok' => true, 'overview' => [
                'rooms_total'  => (int)$total,
                'rooms_active' => (int)$active,
                'games_total'  => (int)$games,
                'users_total'  => (int)$users,
                'beans_avg'    => round((float)$avg, 1),
            ]]);
            break;

        case 'rooms':
            $page   = max(1, (int)($_GET['page'] ?? 1));
            $per    = 20;
            $offset = ($page - 1) * $per;
            $status = $_GET['status'] ?? '';
            $type   = $_GET['type']   ?? '';

            $where  = [];
            $params = [];
            if ($status) { $where[] = "r.status = ?";   $params[] = $status; }
            if ($type)   { $where[] = "r.game_type = ?"; $params[] = $type; }

            $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

            $countRow = $pdo->prepare("SELECT COUNT(*) AS c FROM game_mj_rooms r $whereSql");
            $countRow->execute($params);
            $total = (int)$countRow->fetch()['c'];

            $stmt = $pdo->prepare("SELECT r.*, u.nickname as owner_name
                FROM game_mj_rooms r
                LEFT JOIN users u ON r.owner_uid = u.id
                $whereSql
                ORDER BY r.created_at DESC
                LIMIT $per OFFSET $offset");
            $stmt->execute($params);
            $rooms = $stmt->fetchAll();

            json_out(['ok' => true, 'rooms' => $rooms, 'total' => $total, 'pages' => ceil($total / $per)]);
            break;

        case 'players':
            $roomId = $_GET['room_id'] ?? '';
            if (!$roomId) { json_out(['ok' => false, 'msg' => '缺少房间ID'], 400); }
            $stmt = $pdo->prepare("SELECT * FROM game_mj_players WHERE room_id = ? ORDER BY position");
            $stmt->execute([$roomId]);
            json_out(['ok' => true, 'players' => $stmt->fetchAll()]);
            break;

        case 'games':
            $page   = max(1, (int)($_GET['page'] ?? 1));
            $per    = 20;
            $offset = ($page - 1) * $per;

            $count = (int)$pdo->query("SELECT COUNT(*) AS c FROM game_mj_games")->fetch()['c'];
            $stmt  = $pdo->prepare("SELECT * FROM game_mj_games ORDER BY created_at DESC LIMIT $per OFFSET $offset");
            $stmt->execute();
            $games = $stmt->fetchAll();

            json_out(['ok' => true, 'games' => $games, 'total' => $count, 'pages' => ceil($count / $per)]);
            break;

        case 'users':
            $page   = max(1, (int)($_GET['page'] ?? 1));
            $per    = 30;
            $offset = ($page - 1) * $per;

            $count = (int)$pdo->query("SELECT COUNT(*) AS c FROM game_mj_users")->fetch()['c'];
            $stmt  = $pdo->prepare("
                SELECT u.*, us.nickname, us.username
                FROM game_mj_users u
                LEFT JOIN users us ON u.uid = us.id
                ORDER BY u.beans DESC
                LIMIT $per OFFSET $offset
            ");
            $stmt->execute();
            $users = $stmt->fetchAll();

            json_out(['ok' => true, 'users' => $users, 'total' => $count, 'pages' => ceil($count / $per)]);
            break;

        default:
            json_out(['ok' => false, 'msg' => '未知操作'], 400);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();
    $body   = get_post();
    $action = $body['action'] ?? '';
    $pdo    = db();

    switch ($action) {
        case 'close_room':
            $roomId = $body['room_id'] ?? '';
            if (!$roomId) { json_out(['ok' => false, 'msg' => '缺少房间ID'], 400); }
            $stmt = $pdo->prepare("UPDATE game_mj_rooms SET status='finished' WHERE id=?");
            $stmt->execute([$roomId]);
            admin_log('mj_close_room', '房间 ' . $roomId . ' 强制关闭');
            json_out(['ok' => true, 'msg' => '房间已关闭']);
            break;

        case 'reset_beans':
            $uid   = (int)($body['uid'] ?? 0);
            $beans = (int)($body['beans'] ?? 500);
            if (!$uid) { json_out(['ok' => false, 'msg' => '缺少用户ID'], 400); }

            $pdo->prepare("INSERT INTO game_mj_users (uid, beans, last_reset_time)
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE beans=?, last_reset_time=NOW()")
                ->execute([$uid, $beans, $beans]);
            admin_log('mj_reset_beans', '用户 ' . $uid . ' 豆子重置为 ' . $beans);
            json_out(['ok' => true, 'msg' => '豆子已重置为 ' . $beans]);
            break;

        default:
            json_out(['ok' => false, 'msg' => '未知操作'], 400);
    }
}