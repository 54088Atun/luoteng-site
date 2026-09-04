<?php
require __DIR__ . '/config.php';

$pdo = db();

$ALLOWED_GAMES = ['snake', 'tetris', 'minesweeper', 'flappybird', 'spaceshooter',
    'racer', 'fruitcatcher', 'whackamole', 'tictactoe', 'chess',
    'mahjong', '2048', 'bubbles', 'breakout', 'memory', 'puzzle', 'pacman'];

function validate_game(string $game): bool {
    global $ALLOWED_GAMES;
    return in_array($game, $ALLOWED_GAMES, true);
}

$pdo->exec("CREATE TABLE IF NOT EXISTS game_leaderboard (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    username VARCHAR(50) NOT NULL,
    game VARCHAR(30) NOT NULL,
    score INT NOT NULL,
    month_key VARCHAR(7) NOT NULL COMMENT 'YYYY-MM',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_game_month (game, month_key, score DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

match ($_SERVER['REQUEST_METHOD']) {
    'GET' => (function () use ($pdo) {
        $game  = trim($_GET['game'] ?? '');
        $month = trim($_GET['month'] ?? '');
        if ($month === '') {
            $month = date('Y-m');
        }

        if ($game === '') {
            json_out(data: ['success' => false, 'message' => '缺少游戏名称'], code: 400);
        }
        if (!validate_game($game)) {
            json_out(data: ['success' => false, 'message' => '无效的游戏名称'], code: 400);
        }

        $cacheKey = "lb:{$game}:{$month}";
        $cached   = cache_get($cacheKey);
        if ($cached !== null) {
            json_out(data: $cached);
        }

        $stmt = $pdo->prepare(
            'SELECT u.nickname, lb.score, lb.user_id
             FROM game_leaderboard lb
             JOIN users u ON lb.user_id = u.id
             WHERE lb.game = ? AND lb.month_key = ?
             ORDER BY lb.score DESC
             LIMIT 20'
        );
        $stmt->execute([$game, $month]);
        $rows = $stmt->fetchAll();

        $data  = [];
        $rank  = 1;
        $currentUserId = $_SESSION['user_id'] ?? null;

        foreach ($rows as $row) {
            $data[] = [
                'rank'     => $rank++,
                'username' => $row['nickname'],
                'score'    => (int)$row['score'],
                'is_me'    => ($currentUserId !== null && (int)$row['user_id'] === (int)$currentUserId),
            ];
        }

        $my_rank = null;
        if ($currentUserId !== null) {
            $foundInTop = array_reduce($data, fn($carry, $entry) => $carry || $entry['is_me'], false);

            if ($foundInTop) {
                foreach ($data as $entry) {
                    if ($entry['is_me']) { $my_rank = $entry['rank']; break; }
                }
            } else {
                $stmt2 = $pdo->prepare(
                    'SELECT score FROM game_leaderboard
                     WHERE game = ? AND month_key = ? AND user_id = ?'
                );
                $stmt2->execute([$game, $month, $currentUserId]);
                $myScore = $stmt2->fetchColumn();

                if ($myScore !== false) {
                    $stmt3 = $pdo->prepare(
                        'SELECT COUNT(*) + 1 FROM game_leaderboard
                         WHERE game = ? AND month_key = ? AND score > ?'
                    );
                    $stmt3->execute([$game, $month, (int)$myScore]);
                    $my_rank = (int)$stmt3->fetchColumn();
                }
            }
        }

        $result = ['success' => true, 'data' => $data, 'my_rank' => $my_rank];
        cache_set($cacheKey, $result, ttl: 60);
        json_out(data: $result);
    })(),

    'POST' => (function () use ($pdo) {
        if (!isset($_SESSION['user_id'])) {
            json_out(data: ['success' => false, 'message' => '请先登录'], code: 401);
        }

        $body  = get_post();
        $game  = trim($body['game'] ?? '');
        $score = (int)($body['score'] ?? 0);

        if ($game === '') {
            json_out(data: ['success' => false, 'message' => '缺少游戏名称'], code: 400);
        }
        if (!validate_game($game)) {
            json_out(data: ['success' => false, 'message' => '无效的游戏名称'], code: 400);
        }

        $userId    = (int)$_SESSION['user_id'];
        $monthKey  = date('Y-m');
        $username  = $_SESSION['nickname'] ?? ($_SESSION['username'] ?? '');

        $stmt = $pdo->prepare(
            'SELECT id, score FROM game_leaderboard
             WHERE user_id = ? AND game = ? AND month_key = ?'
        );
        $stmt->execute([$userId, $game, $monthKey]);
        $existing = $stmt->fetch();

        if ($existing) {
            if ($score > (int)$existing['score']) {
                $pdo->prepare(
                    'UPDATE game_leaderboard SET score = ?, created_at = NOW()
                     WHERE id = ?'
                )->execute([$score, $existing['id']]);
            }
        } else {
            $pdo->prepare(
                'INSERT INTO game_leaderboard (user_id, username, game, score, month_key)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$userId, $username, $game, $score, $monthKey]);
        }

        // 分数变更 → 清理该游戏当月排行榜缓存
        cache_delete("lb:{$game}:{$monthKey}");

        json_out(data: ['success' => true]);
    })(),

    default => json_out(data: ['success' => false, 'message' => '不支持的请求方法'], code: 405),
};
