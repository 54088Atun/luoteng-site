<?php
require __DIR__ . '/../config.php';

require_backend();

$pdo = db();

$method = $_SERVER['REQUEST_METHOD'];

// A-03：幂等确保 artworks.tags 列存在
$ensureTags = function (PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM artworks LIKE 'tags'");
        if ($stmt->fetch() === false) {
            $pdo->exec("ALTER TABLE artworks ADD COLUMN tags TEXT NULL AFTER category");
        }
    } catch (\Exception $e) {
        // 静默降级
    }
};
$ensureTags($pdo);

/**
 * 将前端传入的 tags（数组或逗号分隔字符串）规范化为 JSON 数组字符串
 */
function normalize_tags($input): string {
    if (is_string($input)) {
        $input = preg_split('/[,，、]/u', $input);
    }
    if (!is_array($input)) return '[]';
    $out = [];
    foreach ($input as $t) {
        $t = trim((string)$t);
        if ($t !== '' && mb_strlen($t, 'UTF-8') <= 20 && !in_array($t, $out, true)) {
            $out[] = $t;
        }
    }
    return json_encode(array_slice($out, 0, 20), JSON_UNESCAPED_UNICODE);
}

if ($method === 'GET') {
    $id = (int)($_GET['id'] ?? 0);

    // 单条查询（含 images）
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, title, description, content, image_url, file_url, category, tags, status, sort_order, created_at FROM artworks WHERE id = ?');
        $stmt->execute([$id]);
        $artwork = $stmt->fetch();
        if (!$artwork) {
            json_out(['ok' => false, 'msg' => '作品不存在'], 404);
        }
        $tagList = [];
        if (!empty($artwork['tags'])) {
            $decoded = json_decode($artwork['tags'], true);
            if (is_array($decoded)) $tagList = $decoded;
        }
        $artwork['tags'] = $tagList;

        $stmt = $pdo->prepare('SELECT id, image_url, sort_order FROM artwork_images WHERE artwork_id = ? ORDER BY sort_order ASC');
        $stmt->execute([$id]);
        $artwork['images'] = $stmt->fetchAll();

        // 附件关联反查：从 artwork_images 映射为 uploads 结构
        $uploadRows = [];
        foreach ($artwork['images'] as $img) {
            $physPath = __DIR__ . '/../../' . ltrim($img['image_url'], '/');
            $uploadRows[] = [
                'file_name'   => basename($img['image_url']),
                'file_path'   => $img['image_url'],
                'file_size'   => file_exists($physPath) ? filesize($physPath) : 0,
                'uploaded_at' => file_exists($physPath) ? date('Y-m-d H:i:s', filemtime($physPath)) : null,
            ];
        }
        $artwork['uploads'] = $uploadRows;

        json_out(['ok' => true, 'artwork' => $artwork]);
    }

    // 列表查询
    $page = max(1, (int)($_GET['page'] ?? 1));
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? '';

    $baseSql = 'SELECT id, title, description, content, image_url, file_url, category, tags, status, sort_order, created_at FROM artworks';
    $conditions = [];
    $params = [];

    if (!empty($status)) {
        $conditions[] = "status = ?";
        $params[] = $status;
    }
    if (!empty($search)) {
        $conditions[] = "(title LIKE ? OR description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    if (!empty($conditions)) {
        $where = ' WHERE ' . implode(' AND ', $conditions);
        $baseSql .= $where;
    }
    $baseSql .= ' ORDER BY sort_order ASC, created_at DESC';

    $result = db_paginate($baseSql, $params, $page, 12);
    $artworks = $result['rows'];

    foreach ($artworks as &$row) {
        $tagList = [];
        if (!empty($row['tags'])) {
            $decoded = json_decode($row['tags'], true);
            if (is_array($decoded)) $tagList = $decoded;
        }
        $row['tags'] = $tagList;
    }
    unset($row);

    json_out(['ok' => true, 'artworks' => $artworks, 'total' => $result['total'], 'page' => $result['page'], 'per_page' => $result['per_page']]);
}

elseif ($method === 'POST') {
    require_admin();
    verify_csrf();
    $data = get_post();

    // 排序操作：上移/下移
    if (($data['action'] ?? '') === 'reorder') {
        $id = (int)($data['id'] ?? 0);
        $direction = $data['direction'] ?? '';
        if ($id <= 0 || !in_array($direction, ['up', 'down'])) {
            json_out(['ok' => false, 'msg' => '参数无效'], 400);
        }

        // 获取当前作品的 sort_order
        $stmt = $pdo->prepare('SELECT sort_order FROM artworks WHERE id = ?');
        $stmt->execute([$id]);
        $current = $stmt->fetch();
        if (!$current) json_out(['ok' => false, 'msg' => '作品不存在'], 404);

        $currentOrder = (int)$current['sort_order'];

        if ($direction === 'up') {
            // 找上一个（sort_order 最大的那个 小于 当前值）
            $stmt = $pdo->prepare('SELECT id, sort_order FROM artworks WHERE sort_order < ? ORDER BY sort_order DESC LIMIT 1');
            $stmt->execute([$currentOrder]);
            $prev = $stmt->fetch();
            if (!$prev) json_out(['ok' => false, 'msg' => '已经是第一个'], 400);
            $pdo->prepare('UPDATE artworks SET sort_order = ? WHERE id = ?')->execute([$prev['sort_order'], $id]);
            $pdo->prepare('UPDATE artworks SET sort_order = ? WHERE id = ?')->execute([$currentOrder, $prev['id']]);
        } else {
            // 找下一个（sort_order 最小的那个 大于 当前值）
            $stmt = $pdo->prepare('SELECT id, sort_order FROM artworks WHERE sort_order > ? ORDER BY sort_order ASC LIMIT 1');
            $stmt->execute([$currentOrder]);
            $next = $stmt->fetch();
            if (!$next) json_out(['ok' => false, 'msg' => '已经是最后一个'], 400);
            $pdo->prepare('UPDATE artworks SET sort_order = ? WHERE id = ?')->execute([$next['sort_order'], $id]);
            $pdo->prepare('UPDATE artworks SET sort_order = ? WHERE id = ?')->execute([$currentOrder, $next['id']]);
        }
        json_out(['ok' => true, 'msg' => '排序已更新']);
    }

    $title = trim($data['title'] ?? '');
    if (empty($title)) json_out(['ok' => false, 'msg' => '标题不能为空'], 400);

    // 新作品 sort_order：优先使用传入值，否则设为当前最大值 + 1
    $sortOrder = isset($data['sort_order']) ? (int)$data['sort_order'] : null;
    if ($sortOrder === null) {
        $stmt = $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_order FROM artworks');
        $sortOrder = (int)$stmt->fetchColumn();
    }

    $tagsJson = normalize_tags($data['tags'] ?? []);

    $stmt = $pdo->prepare('INSERT INTO artworks (title, description, content, image_url, file_url, category, tags, status, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $title,
        $data['description'] ?? '',
        $data['content'] ?? '',
        $data['image_url'] ?? '',
        $data['file_url'] ?? '',
        $data['category'] ?? '插画',
        $tagsJson,
        $data['status'] ?? 'published',
        $sortOrder
    ]);
    $id = $pdo->lastInsertId();
    cache_delete_prefix('artworks:');
    admin_log('save_artwork', json_encode(['id' => (int)$id, 'title' => $title]));
    json_out(['ok' => true, 'id' => (int)$id, 'msg' => '创建成功']);
}

elseif ($method === 'PUT') {
    require_admin();
    verify_csrf();
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);

    $tagsJson = normalize_tags($data['tags'] ?? []);

    $stmt = $pdo->prepare('UPDATE artworks SET title=?, description=?, content=?, image_url=?, file_url=?, category=?, tags=?, status=?, sort_order=? WHERE id=?');
    $stmt->execute([
        $data['title'] ?? '',
        $data['description'] ?? '',
        $data['content'] ?? '',
        $data['image_url'] ?? '',
        $data['file_url'] ?? '',
        $data['category'] ?? '插画',
        $tagsJson,
        $data['status'] ?? 'published',
        (int)($data['sort_order'] ?? 0),
        $id
    ]);
    cache_delete_prefix('artworks:');
    admin_log('update_artwork', json_encode(['id' => $id, 'title' => $data['title'] ?? '']));
    json_out(['ok' => true, 'msg' => '更新成功']);
}

elseif ($method === 'PATCH') {
    require_admin();
    verify_csrf();
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    $status = $data['status'] ?? '';
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    if (!in_array($status, ['draft', 'published', 'hidden'])) json_out(['ok' => false, 'msg' => '状态无效'], 400);

    $stmt = $pdo->prepare('UPDATE artworks SET status=? WHERE id=?');
    $stmt->execute([$status, $id]);
    json_out(['ok' => true, 'msg' => '状态已更新']);
}

elseif ($method === 'DELETE') {
    require_admin();
    verify_csrf();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);

    try {
        $pdo->beginTransaction();

        // 先查出所有关联图片路径，用于删除物理文件
        $stmt = $pdo->prepare('SELECT image_url FROM artwork_images WHERE artwork_id = ?');
        $stmt->execute([$id]);
        $imageUrls = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // 删除 artwork_images 记录
        $stmt = $pdo->prepare('DELETE FROM artwork_images WHERE artwork_id = ?');
        $stmt->execute([$id]);

        // 删除作品
        $stmt = $pdo->prepare('DELETE FROM artworks WHERE id = ?');
        $stmt->execute([$id]);

        // 删除服务器上的图片文件
        foreach ($imageUrls as $url) {
            $physPath = __DIR__ . '/../../' . ltrim($url, '/');
            if (file_exists($physPath)) {
                @unlink($physPath);
            }
        }

        // 重新编排 ID：将 id > 被删id 的记录 id 减 1（按 id 升序处理避免唯一键冲突）
        $stmt = $pdo->prepare('UPDATE artworks SET id = id - 1 WHERE id > ? ORDER BY id ASC');
        $stmt->execute([$id]);

        // 同步更新 artwork_images 中的 artwork_id
        $stmt = $pdo->prepare('UPDATE artwork_images SET artwork_id = artwork_id - 1 WHERE artwork_id > ? ORDER BY artwork_id ASC');
        $stmt->execute([$id]);

        // 先提交 DML 事务（删除 + ID 重排原子生效）
        $pdo->commit();

        // 重置 AUTO_INCREMENT —— DDL 会隐式提交事务，必须移到事务外执行
        $stmt = $pdo->query('SELECT MAX(id) FROM artworks');
        $maxId = (int)$stmt->fetchColumn();
        $newAutoIncrement = $maxId + 1;
        $pdo->exec("ALTER TABLE artworks AUTO_INCREMENT = $newAutoIncrement");

        admin_log('delete_artwork', json_encode(['id' => $id]));
        json_out(['ok' => true, 'msg' => '已删除']);
    } catch (\Exception $e) {
        // 防止无活跃事务（如 DDL 隐式提交后）rollBack 再次触发 FATAL
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_out(['ok' => false, 'msg' => '删除失败: ' . $e->getMessage()], 500);
    }
}

else {
    json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
}
