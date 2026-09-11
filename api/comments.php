<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

match ($method) {
    'GET' => (function () {
        $artwork_id = (int)($_GET['artwork_id'] ?? 0);
        if ($artwork_id <= 0) json_out(data: ['ok' => false, 'msg' => '缺少作品ID'], code: 400);

        $cacheKey = "comments:{$artwork_id}";
        $cached   = cache_get($cacheKey);
        if ($cached !== null) {
            json_out(data: $cached);
        }

        $pdo = db();
        $stmt = $pdo->prepare('
            SELECT c.id, c.artwork_id, c.user_id, c.parent_id, c.content, c.created_at,
                   u.nickname, u.avatar
            FROM comments c
            JOIN users u ON u.id = c.user_id
            WHERE c.artwork_id = ?
            ORDER BY c.created_at ASC
        ');
        $stmt->execute([$artwork_id]);
        $comments = $stmt->fetchAll();

        foreach ($comments as &$c) {
            $c['content']  = h($c['content']);
            $c['nickname'] = h($c['nickname']);
            // 头像路径补全：兼容三种DB存储格式
            if (!empty($c['avatar'])) {
                if (strpos($c['avatar'], '/') === 0 || strpos($c['avatar'], 'http') === 0) {
                    // 绝对路径或完整URL，不变
                } elseif (strpos($c['avatar'], '/') !== false) {
                    // 相对路径如 uploads/avatars/xxx.jpg，补 /
                    $c['avatar'] = '/' . $c['avatar'];
                } else {
                    // 裸文件名，补完整前缀
                    $c['avatar'] = '/uploads/avatars/' . $c['avatar'];
                }
            }
        }
        unset($c);

        $result = ['ok' => true, 'comments' => $comments];
        cache_set($cacheKey, $result, ttl: 120);
        json_out(data: $result);
    })(),

    'POST' => (function () {
        if (!isset($_SESSION['user_id'])) json_out(data: ['ok' => false, 'msg' => '请先登录'], code: 401);
        // 邮箱验证门禁（D3）：评论属写操作
        require_verified_email();

        // 防垃圾：每用户每 60 秒最多 10 条评论
        ratelimit('comment_u' . (int)$_SESSION['user_id'], 10, 60);

        $data       = get_post();
        $artwork_id = (int)($data['artwork_id'] ?? 0);
        $content    = trim($data['content'] ?? '');
        $parent_id  = isset($data['parent_id']) ? (int)$data['parent_id'] : null;

        if ($artwork_id <= 0) json_out(data: ['ok' => false, 'msg' => '缺少作品ID'], code: 400);
        if ($content === '') json_out(data: ['ok' => false, 'msg' => '评论内容不能为空'], code: 400);
        if (sensitive_words($content)) json_out(data: ['ok' => false, 'msg' => '内容包含不当词汇'], code: 400);

        $pdo = db();

        $stmt = $pdo->prepare('SELECT id FROM artworks WHERE id = ?');
        $stmt->execute([$artwork_id]);
        if (!$stmt->fetch()) json_out(data: ['ok' => false, 'msg' => '作品不存在'], code: 404);

        if ($parent_id) {
            $stmt = $pdo->prepare('SELECT id FROM comments WHERE id = ? AND artwork_id = ?');
            $stmt->execute([$parent_id, $artwork_id]);
            if (!$stmt->fetch()) json_out(data: ['ok' => false, 'msg' => '父评论不存在'], code: 404);
        }

        $stmt = $pdo->prepare('INSERT INTO comments (artwork_id, user_id, parent_id, content) VALUES (?, ?, ?, ?)');
        $stmt->execute([$artwork_id, $_SESSION['user_id'], $parent_id, $content]);

        cache_delete("comments:{$artwork_id}");
        cache_delete_prefix('artworks:');

        json_out(data: ['ok' => true, 'id' => $pdo->lastInsertId()]);
    })(),

    'DELETE' => (function () {
        if (!isset($_SESSION['user_id'])) json_out(data: ['ok' => false, 'msg' => '请先登录'], code: 401);
        verify_csrf();

        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) json_out(data: ['ok' => false, 'msg' => '缺少评论ID'], code: 400);

        $pdo = db();

        $stmt = $pdo->prepare('SELECT user_id, artwork_id FROM comments WHERE id = ?');
        $stmt->execute([$id]);
        $comment = $stmt->fetch();
        if (!$comment) json_out(data: ['ok' => false, 'msg' => '评论不存在'], code: 404);

        $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $user    = $stmt->fetch();
        $isAdmin = $user && in_array($user['role'], ['admin', 'super_admin']);

        if ($comment['user_id'] != $_SESSION['user_id'] && !$isAdmin) {
            json_out(data: ['ok' => false, 'msg' => '无权删除'], code: 403);
        }

        $stmt = $pdo->prepare('DELETE FROM comments WHERE id = ?');
        $stmt->execute([$id]);

        if ($isAdmin) {
            admin_log('delete_comment', json_encode(['comment_id' => $id, 'artwork_id' => $comment['artwork_id']]));
        }

        cache_delete("comments:{$comment['artwork_id']}");
        cache_delete_prefix('artworks:');

        json_out(data: ['ok' => true]);
    })(),

    default => json_out(data: ['ok' => false, 'msg' => '无效请求'], code: 405),
};
