<?php
/**
 * api/admin/sources.php —— 后台「采集源管理」
 *
 * GET    ?q=&enabled=     源列表（许可分层、限速、条款快照、素材数、最近采集）
 * PATCH  { id, enabled }  启停某个源（0=停采，1=恢复）
 *
 * 权限：GET require_backend()（观察者只读）；写操作 require_admin() + verify_csrf()
 * 说明：试采（触发 crawler）不在此接口，需单独确认执行方式后再加。
 */
require __DIR__ . '/../config.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];
$isRead = $method === 'GET';

if ($isRead) {
    require_backend();
} else {
    require_admin();
    verify_csrf();
}

/* ================= GET 列表 ================= */
if ($isRead) {
    $q       = trim((string)($_GET['q'] ?? ''));
    $enabled = trim((string)($_GET['enabled'] ?? ''));

    $conds  = [];
    $params = [];
    if ($q !== '') {
        $conds[]  = '(s.code LIKE ? OR s.name LIKE ?)';
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
    }
    if ($enabled === '0' || $enabled === '1') {
        $conds[]  = 's.enabled = ?';
        $params[] = (int)$enabled;
    }
    $where = $conds ? ' WHERE ' . implode(' AND ', $conds) : '';

    $stmt = $pdo->prepare(
        'SELECT s.id, s.code, s.name, s.homepage, s.default_license, s.tier,
                s.rate_per_sec, s.ua_required, s.tos_snapshot, s.enabled,
                s.last_cursor, s.last_run_at, s.fail_streak, s.note,
                l.name AS license_name, l.commercial_ok, l.attribution_required,
                (SELECT COUNT(*) FROM assets a WHERE a.source_id = s.id) AS asset_count,
                (SELECT COUNT(*) FROM assets a WHERE a.source_id = s.id AND a.status IN (\'license_checked\', \'published\')) AS public_count
         FROM sources s
         LEFT JOIN licenses l ON l.code = s.default_license'
        . $where
        . ' ORDER BY s.tier ASC, s.id ASC'
    );
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    foreach ($items as &$row) {
        $row['id']                 = (int)$row['id'];
        $row['tier']               = (int)$row['tier'];
        $row['rate_per_sec']       = (float)$row['rate_per_sec'];
        $row['ua_required']        = (bool)$row['ua_required'];
        $row['enabled']            = (bool)$row['enabled'];
        $row['fail_streak']        = (int)$row['fail_streak'];
        $row['commercial_ok']      = $row['commercial_ok'] === null ? null : (bool)$row['commercial_ok'];
        $row['attribution_required'] = $row['attribution_required'] === null ? null : (bool)$row['attribution_required'];
        $row['asset_count']        = (int)$row['asset_count'];
        $row['public_count']       = (int)$row['public_count'];
    }
    unset($row);

    json_out([
        'ok'    => true,
        'items' => $items,
        'total' => count($items),
    ]);
}

/* ================= PATCH 启停 ================= */
if ($method === 'PATCH') {
    $data    = get_post();
    $id      = (int)($data['id'] ?? 0);
    $enabled = $data['enabled'] ?? null;

    if ($id <= 0) json_out(['ok' => false, 'msg' => '源ID无效'], 400);
    if ($enabled !== 0 && $enabled !== 1 && $enabled !== '0' && $enabled !== '1' && $enabled !== true && $enabled !== false) {
        json_out(['ok' => false, 'msg' => 'enabled 只能为 0 或 1'], 400);
    }
    $next = ($enabled === 1 || $enabled === '1' || $enabled === true) ? 1 : 0;

    $stmt = $pdo->prepare('SELECT id, code, name FROM sources WHERE id = ?');
    $stmt->execute([$id]);
    $source = $stmt->fetch();
    if (!$source) json_out(['ok' => false, 'msg' => '源不存在'], 404);

    // 重新启用时清零连续失败计数，避免下次失败一条就触发自动停用
    if ($next === 1) {
        $pdo->prepare('UPDATE sources SET enabled = 1, fail_streak = 0 WHERE id = ?')->execute([$id]);
    } else {
        $pdo->prepare('UPDATE sources SET enabled = 0 WHERE id = ?')->execute([$id]);
    }

    admin_log('update_source_enabled', json_encode([
        'source_id' => $id,
        'code'      => $source['code'],
        'enabled'   => $next,
        'operator'  => (int)$_SESSION['user_id'],
    ]));

    json_out([
        'ok'      => true,
        'enabled' => (bool)$next,
        'msg'     => $next === 1 ? '已启用采集' : '已停用采集',
    ]);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
