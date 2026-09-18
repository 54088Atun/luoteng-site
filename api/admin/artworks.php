<?php
require __DIR__ . '/../config.php';
// 复用投稿审核库：幂等补齐 artworks.author_id / notifications 表，并提供 moderation_notify
require_once __DIR__ . '/../moderation_lib.php';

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

// 幂等确保 artworks.ai_assisted 列存在（AI 生成内容后台追溯，P0-5）
// 与 $ensureTags 同模式：老库自动补列，失败静默降级不阻断作品管理。
$ensureAiAssisted = function (PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM artworks LIKE 'ai_assisted'");
        if ($stmt->fetch() === false) {
            $pdo->exec("ALTER TABLE artworks ADD COLUMN ai_assisted TINYINT(1) NOT NULL DEFAULT 0 COMMENT '文本是否曾采纳 AI 生成内容（1=是，粘性标记，不对外展示）' AFTER sort_order");
        }
    } catch (\Exception $e) {
        // 静默降级
    }
};
$ensureAiAssisted($pdo);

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

    // 单条查询（含 images 与作者归属）
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.tags, a.status, a.sort_order, a.ai_assisted, a.created_at,
                                      a.author_id, u.nickname AS author_name, u.username AS author_username
                               FROM artworks a LEFT JOIN users u ON u.id = a.author_id
                               WHERE a.id = ?');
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
        // 归属标记：author_id 有值即为用户投稿，后台必须保留归属、不得改动
        $artwork['is_user'] = !empty($artwork['author_id']);
        // AI 参与痕迹：统一为布尔，前端据此展示提示（仅后台可见）
        $artwork['ai_assisted'] = !empty($artwork['ai_assisted']);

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

    $baseSql = 'SELECT a.id, a.title, a.description, a.content, a.image_url, a.file_url, a.category, a.tags, a.status, a.sort_order, a.ai_assisted, a.created_at,
                       a.author_id, u.nickname AS author_name, u.username AS author_username
                FROM artworks a LEFT JOIN users u ON u.id = a.author_id';
    $conditions = [];
    $params = [];

    if (!empty($status)) {
        $conditions[] = "a.status = ?";
        $params[] = $status;
    }
    if (!empty($search)) {
        $conditions[] = "(a.title LIKE ? OR a.description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    if (!empty($conditions)) {
        $where = ' WHERE ' . implode(' AND ', $conditions);
        $baseSql .= $where;
    }
    $baseSql .= ' ORDER BY a.sort_order ASC, a.created_at DESC';

    $result = db_paginate($baseSql, $params, $page, 12);
    $artworks = $result['rows'];

    foreach ($artworks as &$row) {
        $tagList = [];
        if (!empty($row['tags'])) {
            $decoded = json_decode($row['tags'], true);
            if (is_array($decoded)) $tagList = $decoded;
        }
        $row['tags'] = $tagList;
        $row['is_user'] = !empty($row['author_id']);
        $row['ai_assisted'] = !empty($row['ai_assisted']);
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

    // AI 参与痕迹（P0-5）：由前端在「采纳 AI 建议」后置位，仅内部记录、不对外展示
    $aiAssisted = !empty($data['ai_assisted']) ? 1 : 0;

    $stmt = $pdo->prepare('INSERT INTO artworks (title, description, content, image_url, file_url, category, tags, status, sort_order, ai_assisted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $title,
        $data['description'] ?? '',
        $data['content'] ?? '',
        $data['image_url'] ?? '',
        $data['file_url'] ?? '',
        $data['category'] ?? '插画',
        $tagsJson,
        $data['status'] ?? 'published',
        $sortOrder,
        $aiAssisted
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

    // 先取原行：本次未提交的字段沿用原值（避免后台表单漏传时被重置为空/默认值），
    // 同时取出 author_id —— 归属只读，任何后台编辑都不得改动。
    $stmt = $pdo->prepare('SELECT id, title, description, content, image_url, file_url, category, tags, status, sort_order, ai_assisted, author_id FROM artworks WHERE id = ?');
    $stmt->execute([$id]);
    $old = $stmt->fetch();
    if (!$old) json_out(['ok' => false, 'msg' => '作品不存在'], 404);

    $pick = function (string $key, string $fallback) use ($data): string {
        return array_key_exists($key, $data) ? trim((string)$data[$key]) : $fallback;
    };
    $provided = function (string $key) use ($data): bool {
        return array_key_exists($key, $data);
    };

    $title = $pick('title', (string)$old['title']);
    if ($title === '') json_out(['ok' => false, 'msg' => '标题不能为空'], 400);
    $description = $pick('description', (string)$old['description']);
    $content     = $pick('content', (string)$old['content']);
    $imageUrl    = $pick('image_url', (string)$old['image_url']);
    $fileUrl     = $pick('file_url', (string)$old['file_url']);
    $category    = $pick('category', (string)$old['category']);
    if ($category === '') $category = '插画';

    $tagsJson = $provided('tags') ? normalize_tags($data['tags']) : (string)$old['tags'];

    // 状态只接受白名单值，缺省沿用原状态
    $status = $provided('status') ? (string)$data['status'] : (string)$old['status'];
    if (!in_array($status, ['draft', 'published', 'hidden'], true)) {
        json_out(['ok' => false, 'msg' => '状态无效'], 400);
    }

    $sortOrder = $provided('sort_order') ? (int)$data['sort_order'] : (int)$old['sort_order'];

    // 改动检测：只在内容真的变了时才通知作者，避免保存一次就发一条无意义消息
    $changed = [];
    if ($title !== (string)$old['title']) $changed[] = '标题';
    if ($description !== (string)$old['description']) $changed[] = '简介';
    if ($content !== (string)$old['content']) $changed[] = '内容';
    if ($category !== (string)$old['category']) $changed[] = '分类';
    if ($tagsJson !== (string)$old['tags']) $changed[] = '标签';
    if ($status !== (string)$old['status']) $changed[] = '状态';
    if ($imageUrl !== (string)$old['image_url']) $changed[] = '封面';
    if ($fileUrl !== (string)$old['file_url']) $changed[] = '附件';

    // AI 参与痕迹（P0-5）：粘性标记 —— 曾采纳过 AI 文本就保留为 1，不被后续人工编辑清除。
    // 理由：AI 参与过的文本可能只被部分改写，保留痕迹比误清更安全；前端也不负责清除。
    $aiAssisted = (!empty($old['ai_assisted']) || !empty($data['ai_assisted'])) ? 1 : 0;

    // author_id 不在 UPDATE 列表内：归属不随后台编辑变化
    $stmt = $pdo->prepare('UPDATE artworks SET title=?, description=?, content=?, image_url=?, file_url=?, category=?, tags=?, status=?, sort_order=?, ai_assisted=? WHERE id=?');
    $stmt->execute([$title, $description, $content, $imageUrl, $fileUrl, $category, $tagsJson, $status, $sortOrder, $aiAssisted, $id]);
    cache_delete_prefix('artworks:');
    admin_log('update_artwork', json_encode(['id' => $id, 'title' => $title, 'author_id' => $old['author_id'] ?? null, 'changed' => $changed, 'ai_assisted' => $aiAssisted], JSON_UNESCAPED_UNICODE));

    // 用户投稿被管理员编辑 → 通知作者（管理员自己的作品 author_id 为空，不发）
    if ($changed !== [] && !empty($old['author_id'])) {
        $statusLabel = ['published' => '已上架', 'hidden' => '已下架', 'draft' => '草稿'][$status] ?? $status;
        $parts = $changed;
        if (in_array('状态', $parts, true)) {
            $parts = array_values(array_diff($parts, ['状态']));
            $parts[] = '状态（现为' . $statusLabel . '）';
        }
        moderation_notify(
            $pdo,
            (int)$old['author_id'],
            '你的作品已被管理员调整',
            '作品「' . $title . '」的' . implode('、', $parts) . '已被管理员调整，作者归属仍为你本人。',
            '/artwork/' . $id,
            'submission'
        );
    }
    json_out(['ok' => true, 'msg' => '更新成功']);
}

elseif ($method === 'PATCH') {
    require_admin();
    verify_csrf();
    $data = get_post();
    $id = (int)($data['id'] ?? 0);
    $status = $data['status'] ?? '';
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);
    if (!in_array($status, ['draft', 'published', 'hidden'], true)) json_out(['ok' => false, 'msg' => '状态无效'], 400);

    $stmt = $pdo->prepare('SELECT title, status, author_id FROM artworks WHERE id = ?');
    $stmt->execute([$id]);
    $art = $stmt->fetch();
    if (!$art) json_out(['ok' => false, 'msg' => '作品不存在'], 404);

    $stmt = $pdo->prepare('UPDATE artworks SET status=? WHERE id=?');
    $stmt->execute([$status, $id]);
    cache_delete_prefix('artworks:');
    admin_log('patch_artwork_status', json_encode(['id' => $id, 'status' => $status, 'author_id' => $art['author_id'] ?? null]));

    // 上下架属于对用户作品的实质改动，同样要告知作者（归属不变）
    if ($status !== (string)$art['status'] && !empty($art['author_id'])) {
        $label = ['published' => '已重新上架', 'hidden' => '已下架', 'draft' => '已转为草稿'][$status] ?? $status;
        moderation_notify(
            $pdo,
            (int)$art['author_id'],
            '你的作品状态已变更',
            '作品「' . $art['title'] . '」' . $label . '（由管理员操作），作者归属仍为你本人。',
            '/artwork/' . $id,
            'submission'
        );
    }
    json_out(['ok' => true, 'msg' => '状态已更新']);
}

elseif ($method === 'DELETE') {
    require_admin();
    verify_csrf();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => 'ID无效'], 400);

    $stmt = $pdo->prepare('SELECT id, title, author_id FROM artworks WHERE id = ?');
    $stmt->execute([$id]);
    $art = $stmt->fetch();
    if (!$art) json_out(['ok' => false, 'msg' => '作品不存在'], 404);

    try {
        // 先查出所有关联图片路径，用于删除物理文件
        $stmt = $pdo->prepare('SELECT image_url FROM artwork_images WHERE artwork_id = ?');
        $stmt->execute([$id]);
        $imageUrls = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $pdo->beginTransaction();

        // 关联数据一并清理，避免留下指向已删作品的孤儿记录
        $pdo->prepare('DELETE FROM artwork_images WHERE artwork_id = ?')->execute([$id]);
        foreach ([
            ['comments', 'artwork_id'],
            ['artwork_views', 'artwork_id'],
        ] as [$table, $col]) {
            try {
                $pdo->prepare("DELETE FROM `$table` WHERE `$col` = ?")->execute([$id]);
            } catch (Throwable $e) {
                error_log("[ARTWORK_DELETE] $table 清理失败: " . $e->getMessage());
            }
        }
        // 点赞 / 收藏是多态引用（target_type + target_id）
        foreach (['likes', 'favorites'] as $table) {
            try {
                $pdo->prepare("DELETE FROM `$table` WHERE target_type = 'artwork' AND target_id = ?")->execute([(string)$id]);
            } catch (Throwable $e) {
                error_log("[ARTWORK_DELETE] $table 清理失败: " . $e->getMessage());
            }
        }

        $stmt = $pdo->prepare('DELETE FROM artworks WHERE id = ?');
        $stmt->execute([$id]);

        $pdo->commit();

        // 注意：这里刻意不再做「id 重排」（原实现把 id > 被删 id 的行整体 -1）。
        // 作品 ID 被 likes/favorites/comments/artwork_views/submissions.payload.result_id
        // 多处引用，重排会让这些引用集体错位：用户的投稿会指向别人的作品，
        // 重投时作者校验失败 → 再 INSERT 一份 → 线上出现两个一样的作品。
        // 保留自增空洞没有任何副作用，引用稳定性优先。

        // 删除服务器上的图片文件
        foreach ($imageUrls as $url) {
            $physPath = __DIR__ . '/../../' . ltrim($url, '/');
            if (file_exists($physPath)) {
                @unlink($physPath);
            }
        }

        // 投稿记录里指向该作品的 result_id / image_urls 必须同步清理：
        // 否则用户「重新编辑并提交审核」会带着断链的 result_id 走一遍，
        // 审核通过时 INSERT 出第二个作品（重复作品的另一半根因）。
        $clearedSubs = 0;
        try {
            $stmt = $pdo->query("SELECT id, payload FROM submissions WHERE type = 'artwork' AND payload IS NOT NULL");
            $upd = $pdo->prepare('UPDATE submissions SET payload = ? WHERE id = ?');
            foreach ($stmt->fetchAll() as $sub) {
                $pl = json_decode((string)$sub['payload'], true);
                if (!is_array($pl) || (int)($pl['result_id'] ?? 0) !== $id) continue;
                unset($pl['result_id'], $pl['result_ref']);
                // 原作品图片已随作品删除，清空待复用的图片列表，避免重投后引用到不存在的文件
                $pl['image_urls'] = [];
                $upd->execute([json_encode($pl, JSON_UNESCAPED_UNICODE), $sub['id']]);
                $clearedSubs++;
            }
        } catch (Throwable $e) {
            error_log('[ARTWORK_DELETE] 投稿引用清理失败: ' . $e->getMessage());
        }

        cache_delete_prefix('artworks:');
        admin_log('delete_artwork', json_encode(['id' => $id, 'author_id' => $art['author_id'] ?? null, 'cleared_subs' => $clearedSubs]));

        if (!empty($art['author_id'])) {
            moderation_notify(
                $pdo,
                (int)$art['author_id'],
                '你的作品已被管理员删除',
                '作品「' . $art['title'] . '」已被管理员删除。如需重新发布，请在个人中心重新投稿并上传图片。',
                '/profile',
                'submission'
            );
        }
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
