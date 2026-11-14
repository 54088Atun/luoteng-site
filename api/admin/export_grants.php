<?php
/**
 * api/admin/export_grants.php —— 素材导出「限免」授权（后台）
 *
 * GET  ?status=active|upcoming|expired   授权列表（含被授权人与操作人）
 * POST { action:'grant', user_id, starts_at, expires_at, note? }
 * POST { action:'revoke', id }
 *
 * 权限：require_admin()。超管天然放行；普通管理员需在「用户管理」里勾选
 * 「导出限免」模块权限（ADMIN_MODULES 的 export）。
 * 管理员角色本身永久免额度，因此不允许给 admin / super_admin 发限免。
 */
require_once __DIR__ . '/../config.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

require_admin();

/** 授权状态：按 Asia/Shanghai 与起止时间比较 */
function export_grant_status(string $starts, string $expires): string
{
    $now = (new DateTime('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s');
    if ($now < $starts) return 'upcoming';
    if ($now > $expires) return 'expired';
    return 'active';
}

/** 接受 datetime-local（2026-11-14T18:30）与常规（2026-11-14 18:30）两种写法 */
function export_grant_normalize_time(string $raw): ?string
{
    $raw = trim(str_replace('T', ' ', $raw));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $raw)) return null;
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', strlen($raw) === 16 ? $raw . ':00' : $raw);
    return $dt ? $dt->format('Y-m-d H:i:s') : null;
}

/* ---------------- 列表 ---------------- */
if ($method === 'GET') {
    $filter = trim((string)($_GET['status'] ?? ''));
    $rows = $pdo->query(
        "SELECT g.id, g.user_id, g.starts_at, g.expires_at, g.note, g.created_at,
                u.username, u.nickname, u.role,
                a.username AS granted_by_name
         FROM export_quota_grants g
         JOIN users u ON u.id = g.user_id
         LEFT JOIN users a ON a.id = g.granted_by
         ORDER BY g.id DESC
         LIMIT 200"
    )->fetchAll();

    $list = [];
    foreach ($rows as $r) {
        $status = export_grant_status((string)$r['starts_at'], (string)$r['expires_at']);
        if ($filter !== '' && $filter !== $status) continue;
        $list[] = [
            'id'              => (int)$r['id'],
            'user_id'         => (int)$r['user_id'],
            'username'        => (string)$r['username'],
            'nickname'        => (string)($r['nickname'] ?? ''),
            'role'            => (string)$r['role'],
            'starts_at'       => (string)$r['starts_at'],
            'expires_at'      => (string)$r['expires_at'],
            'note'            => (string)($r['note'] ?? ''),
            'granted_by_name' => (string)($r['granted_by_name'] ?? ''),
            'created_at'      => (string)$r['created_at'],
            'status'          => $status,
        ];
    }

    json_out(['ok' => true, 'grants' => $list]);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'msg' => '不支持的方法'], 405);
}

verify_csrf();
$body   = get_post();
$action = (string)($body['action'] ?? 'grant');

/* ---------------- 撤销 ---------------- */
if ($action === 'revoke') {
    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) json_out(['ok' => false, 'msg' => '缺少授权ID'], 422);

    $stmt = $pdo->prepare('SELECT id, user_id FROM export_quota_grants WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) json_out(['ok' => false, 'msg' => '授权不存在'], 404);

    $pdo->prepare('DELETE FROM export_quota_grants WHERE id = ?')->execute([$id]);
    admin_log('export_grant_revoke', json_encode(['grant_id' => $id, 'user_id' => (int)$row['user_id']]));
    json_out(['ok' => true, 'msg' => '已撤销']);
}

/* ---------------- 新增 ---------------- */
$userId  = (int)($body['user_id'] ?? 0);
$starts  = export_grant_normalize_time((string)($body['starts_at'] ?? ''));
$expires = export_grant_normalize_time((string)($body['expires_at'] ?? ''));
$note    = trim((string)($body['note'] ?? ''));

if ($userId <= 0) json_out(['ok' => false, 'msg' => '请选择用户'], 422);
if ($starts === null || $expires === null) json_out(['ok' => false, 'msg' => '时间格式不正确'], 422);
if ($expires <= $starts) json_out(['ok' => false, 'msg' => '结束时间必须晚于开始时间'], 422);
if (mb_strlen($note, 'UTF-8') > 100) json_out(['ok' => false, 'msg' => '备注最多 100 字'], 422);

$stmt = $pdo->prepare('SELECT id, username, role FROM users WHERE id = ?');
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) json_out(['ok' => false, 'msg' => '用户不存在'], 404);
if (in_array((string)$user['role'], ['admin', 'super_admin'], true)) {
    json_out(['ok' => false, 'msg' => '管理员默认永久免额度，无需限免'], 422);
}

$now = (new DateTime('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s');
if ($expires <= $now) {
    json_out(['ok' => false, 'msg' => '结束时间已过，请重新选择'], 422);
}

// 同一用户已有覆盖当前时间的授权时直接顺延，避免列表里堆一堆重叠记录
$stmt = $pdo->prepare(
    'SELECT id FROM export_quota_grants WHERE user_id = ? AND starts_at <= ? AND expires_at >= ? ORDER BY id DESC LIMIT 1'
);
$stmt->execute([$userId, $now, $now]);
$active = $stmt->fetch();

if ($active) {
    $pdo->prepare('UPDATE export_quota_grants SET starts_at = ?, expires_at = ?, note = ?, granted_by = ? WHERE id = ?')
        ->execute([$starts, $expires, $note !== '' ? $note : null, (int)$_SESSION['user_id'], (int)$active['id']]);
    $grantId = (int)$active['id'];
    admin_log('export_grant_update', json_encode([
        'grant_id' => $grantId,
        'user_id'  => $userId,
        'starts'   => $starts,
        'expires'  => $expires,
    ]));
} else {
    $pdo->prepare(
        'INSERT INTO export_quota_grants (user_id, granted_by, starts_at, expires_at, note) VALUES (?, ?, ?, ?, ?)'
    )->execute([$userId, (int)$_SESSION['user_id'], $starts, $expires, $note !== '' ? $note : null]);
    $grantId = (int)$pdo->lastInsertId();
    admin_log('export_grant_create', json_encode([
        'grant_id' => $grantId,
        'user_id'  => $userId,
        'starts'   => $starts,
        'expires'  => $expires,
    ]));
}

json_out([
    'ok'       => true,
    'id'       => $grantId,
    'status'   => export_grant_status($starts, $expires),
    'msg'      => '已保存',
]);
