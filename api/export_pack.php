<?php
/**
 * api/export_pack.php —— 素材打包导出（ZIP + 授权清单）（W6）
 *
 * POST { asset_ids: [1,2,3] }
 *
 * 门禁与额度（口径见 tasks/2026-11-14-w6-export-quota.md）：
 * - 未登录 401；邮箱未验证 403 email_unverified；CSRF 缺失 403 csrf
 * - 免费档：1 包/自然日、单包 ≤ 6 张、仅 preview 档、仅 tier=0 许可
 * - 超张数 422 too_many_items；许可不允许 422 license_not_exportable
 * - 超体积 413 pack_too_large；当日超额 429 quota_exceeded（带 retry_after）
 * - 距上次导出不足 min_interval 秒 429 too_frequent
 *
 * 清单同时给 HTML（浏览器可直接打印成 PDF）与 TXT 两份，
 * 原因见 api/export_lib.php 的 export_manifest_html() 注释。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/export_lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_out(['ok' => false, 'code' => 'method_not_allowed', 'msg' => '仅支持 POST'], 405);
}

$pdo = db();
$uid = (int)($_SESSION['user_id'] ?? 0);
if ($uid <= 0) {
    json_out(['ok' => false, 'code' => 'login_required', 'msg' => '请先登录后再导出'], 401);
}

// 邮箱验证门禁：老库未加列时跳过，避免误伤（与 require_verified_email 的灰度开关一致）
if (users_has_email_verified() && !current_user_email_verified()) {
    json_out(['ok' => false, 'code' => 'email_unverified', 'msg' => '请先完成邮箱验证后再导出'], 403);
}

verify_csrf();

$body = get_post();
$rawIds = $body['asset_ids'] ?? [];
if (is_string($rawIds)) {
    $rawIds = explode(',', $rawIds);
}
if (!is_array($rawIds)) {
    json_out(['ok' => false, 'code' => 'invalid_items', 'msg' => '素材参数格式不正确'], 422);
}

$ids = [];
foreach ($rawIds as $raw) {
    $id = (int)$raw;
    if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
}

$plan  = export_plan_for_user($uid);
$quota = export_quota($plan);

if (!$ids) {
    json_out(['ok' => false, 'code' => 'no_items', 'msg' => '请至少选择 1 件素材'], 422);
}
if (count($ids) > (int)$quota['items_per_pack']) {
    json_out([
        'ok'    => false,
        'code'  => 'too_many_items',
        'msg'   => '单次最多打包 ' . (int)$quota['items_per_pack'] . ' 件素材',
        'limit' => (int)$quota['items_per_pack'],
    ], 422);
}

// 频率与日额度：按用户而非 IP，避免同一出口下的多人互相误伤
$lastTs = export_pack_last_ts($pdo, $uid);
$interval = (int)$quota['min_interval'];
if ($lastTs > 0 && (time() - $lastTs) < $interval) {
    json_out([
        'ok'          => false,
        'code'        => 'too_frequent',
        'msg'         => '操作太频繁，请稍后再试',
        'retry_after' => max(1, $interval - (time() - $lastTs)),
    ], 429);
}

$used = export_pack_day_count($pdo, $uid);
if ($used >= (int)$quota['packs_per_day']) {
    json_out([
        'ok'          => false,
        'code'        => 'quota_exceeded',
        'msg'         => '今日免费额度 ' . (int)$quota['packs_per_day'] . ' 个导出包已用完，明天 00:00 重置',
        'retry_after' => export_retry_after(),
        'limit'       => (int)$quota['packs_per_day'],
        'used'        => $used,
    ], 429);
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare(
    "SELECT a.id, a.title, a.author, a.kind, a.source_url, a.license_url, a.mime,
            s.name AS source_name, s.code AS source_code,
            l.code AS license_code, l.name AS license_name, l.tier, l.commercial_ok,
            l.attribution_required
     FROM assets a
     JOIN sources s ON s.id = a.source_id
     JOIN licenses l ON l.code = a.license_code
     WHERE a.id IN ($placeholders) AND a.status IN ('license_checked','published')"
);
$stmt->execute($ids);
$rows = $stmt->fetchAll();

if (count($rows) !== count($ids)) {
    $found = array_map(static fn($r) => (int)$r['id'], $rows);
    $missing = array_values(array_diff($ids, $found));
    json_out([
        'ok'      => false,
        'code'    => 'asset_unavailable',
        'msg'     => '部分素材不存在或未公开，请刷新后重试',
        'missing' => $missing,
    ], 422);
}

// 取 preview 档文件（免费额度只导出该档）
$stmt = $pdo->prepare(
    "SELECT asset_id, variant, path, bytes FROM asset_files
     WHERE asset_id IN ($placeholders) AND variant = 'preview'
     ORDER BY width DESC"
);
$stmt->execute($ids);
$files = [];
foreach ($stmt->fetchAll() as $f) {
    $aid = (int)$f['asset_id'];
    if (!isset($files[$aid])) $files[$aid] = $f; // 同档取最大宽度
}

$root = dirname(__DIR__);
foreach ($rows as &$row) {
    $aid = (int)$row['id'];
    $file = $files[$aid] ?? null;
    if (!$file) {
        json_out([
            'ok'       => false,
            'code'     => 'preview_unavailable',
            'msg'      => '该素材暂无预览档文件，无法打包',
            'asset_id' => $aid,
        ], 422);
    }
    $abs = $root . '/' . ltrim((string)$file['path'], '/');
    if (!is_file($abs)) {
        json_out([
            'ok'       => false,
            'code'     => 'file_missing',
            'msg'      => '素材文件缺失，已跳过本次打包',
            'asset_id' => $aid,
        ], 422);
    }
    $row['file_path']  = (string)$file['path'];
    $row['file_abs']   = $abs;
    $row['file_bytes'] = (int)$file['bytes'];
}
unset($row);

$invalid = export_validate_pack($rows, $quota);
if ($invalid !== null) {
    json_out($invalid['body'], $invalid['status']);
}

$generatedAt = date('Y-m-d H:i:s');
$tmp = tempnam(sys_get_temp_dir(), 'ltoexp_');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    @unlink($tmp);
    safe_error('export_pack: 无法创建 ZIP 临时文件', '打包服务暂时不可用，请稍后重试');
}

foreach ($rows as $row) {
    $ext = pathinfo((string)$row['file_path'], PATHINFO_EXTENSION) ?: 'bin';
    $zip->addFile((string)$row['file_abs'], 'assets/' . export_safe_filename((string)$row['title'], (int)$row['id'], $ext));
}
$zip->addFromString('licenses.html', export_manifest_html($rows, $generatedAt, $plan));
$zip->addFromString('licenses.txt', export_manifest_text($rows, $generatedAt, $plan));
$zip->close();

$zipBytes = (int)@filesize($tmp);
if ($zipBytes <= 0) {
    @unlink($tmp);
    safe_error('export_pack: ZIP 生成结果为空', '打包失败，请稍后重试');
}

$stmt = $pdo->prepare(
    "INSERT INTO export_packs (user_id, plan, item_count, bytes, status) VALUES (?, ?, ?, ?, 'done')"
);
$stmt->execute([$uid, $plan, count($rows), $zipBytes]);

$filename = 'luto-assets-' . date('Ymd-His') . '.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . $zipBytes);
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
exit;
